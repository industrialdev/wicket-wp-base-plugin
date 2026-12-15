<?php

declare(strict_types=1);

namespace WicketWP;

// No direct access
defined('ABSPATH') || exit;

/**
 * Relays Breeze varnish purges to the real Varnish listener on Cloudways.
 *
 * On Cloudways, Breeze's auto-purge sends per-object URLPURGE requests to
 * http://127.0.0.1:80 (nginx), where each request boots full WordPress
 * (~2.5s with the Wicket stack), while the platform VCL rejects the
 * URLPURGE method with 405, so no cache object is ever banned. A save
 * fires ~28 of these at shutdown, stalling editor saves for 60-110s
 * (WWID-3151, diagnosed 2026-12-14).
 *
 * This relay converts each attempt into a PURGE on the varnish listener
 * (:8080), which answers in ~1ms and actually bans the cached object.
 * Raw curl is required because WP_Http forces the Host header from the
 * URL (and appends the port), while the VCL ban key needs the site Host
 * without a port plus an X-Forwarded-Proto header matching the cached
 * scheme.
 *
 * Gates, all positive:
 * - Cloudways host (ABSPATH contains .cloudwaysapps.com; verified on
 *   product-test-1 2026-12-14 — there is no branding signal in $_SERVER,
 *   so a behavioral/path check is the only reliable one). Off-platform
 *   sites with a working URLPURGE VCL keep their original behavior.
 * - Breeze varnish auto-purge enabled (breeze_varnish_cache option).
 * - Kill switch: {@see self::FILTER_ENABLED}.
 * - Varnish listener override: {@see self::FILTER_LISTENER}.
 *
 * Self-neutralizing: only URLPURGE to exactly 127.0.0.1:80 is intercepted.
 * If Cloudways fixes Breeze to issue PURGE directly to the listener, no
 * request matches this relay anymore. The first relay attempt doubles as
 * the listener probe: on transport failure the rest of the wave is skipped
 * (short timeouts, no repeated costs). Regex/wildcard purges (admin
 * "purge all") are not translated and stay no-ops on Cloudways.
 */
final class CloudwaysPurgeRelay
{
    /**
     * Kill switch. Return false to pass Breeze purges through untouched.
     */
    public const FILTER_ENABLED = 'wicket_cloudways_purge_relay_enabled';

    /**
     * Varnish listener URL the relay targets. Default matches the observed
     * Cloudways topology (varnishd -a :8080).
     */
    public const FILTER_LISTENER = 'wicket_cloudways_purge_relay_listener';

    private const DEFAULT_LISTENER = 'http://127.0.0.1:8080';
    private const BREEZE_VARNISH_OPTION = 'breeze_varnish_cache';
    private const BURST_WINDOW_SECONDS = 2.0;

    /**
     * Transports one PURGE. Returns [code, errno]; null transport = real curl.
     *
     * @var callable|null
     */
    private $transport;

    /**
     * Environment fact injected for tests; null = detect from ABSPATH.
     *
     * @var bool|null
     */
    private $cloudways_host;

    /**
     * Monotonic clock in seconds, injectable for burst-window tests.
     *
     * @var callable|null
     */
    private $clock;

    /**
     * @var array<string, array<string, mixed>|WP_Error> Ban key -> stored result of the first relay attempt.
     */
    private array $relayed = [];

    /** When the listener is unreachable, the rest of the wave is skipped. */
    private bool $listener_down = false;

    private ?float $burst_started_at = null;

    /**
     * @param callable|null $transport      Transport port: string $url, string $method, string[] $headers → array{code: int, errno: int}
     * @param bool|null     $cloudways_host Overrides host detection when set.
     * @param callable|null $clock          Monotonic clock in seconds; null = hrtime(true) / 1e9.
     */
    public function __construct(?callable $transport = null, ?bool $cloudways_host = null, ?callable $clock = null)
    {
        $this->transport = $transport;
        $this->cloudways_host = $cloudways_host;
        $this->clock = $clock;
    }

    /**
     * Clears per-burst dedupe and listener-down state.
     */
    public function reset(): void
    {
        $this->relayed = [];
        $this->listener_down = false;
        $this->burst_started_at = null;
    }

    /**
     * Registers the relay on the WP HTTP API.
     */
    public function init(): void
    {
        add_filter('pre_http_request', [$this, 'relay'], 10, 3);
    }

    /**
     * pre_http_request handler. Relays Breeze URLPURGE attempts, passes everything else through.
     *
     * @param mixed $pre   Short-circuit value; false means no plugin spoke yet.
     * @param mixed $args  WP_Http request args.
     * @param mixed $url   Requested URL.
     * @return mixed The given $pre to continue, or an array response / WP_Error to short-circuit.
     */
    public function relay(mixed $pre, mixed $args, mixed $url): mixed
    {
        if ($pre !== false) {
            return $pre;
        }

        if (!is_string($url) || !str_contains($url, '127.0.0.1')) {
            return $pre;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return $pre;
        }

        if (($parts['host'] ?? '') !== '127.0.0.1' || ($parts['port'] ?? 80) !== 80) {
            return $pre;
        }

        if (!is_array($args) || strtoupper((string) ($args['method'] ?? '')) !== 'URLPURGE') {
            return $pre;
        }

        if (!apply_filters(self::FILTER_ENABLED, true)) {
            return $pre;
        }

        if (!$this->is_cloudways_host()) {
            return $pre;
        }

        $breeze = get_option(self::BREEZE_VARNISH_OPTION);
        if (!is_array($breeze) || !in_array($breeze['auto-purge-varnish'] ?? null, ['1', 1, true], true)) {
            return $pre;
        }

        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $key = $path . $query;

        $headers = array_change_key_case((array) ($args['headers'] ?? []), CASE_LOWER);
        $purge_method = strtolower((string) ($headers['x-purge-method'] ?? ''));
        if ($purge_method === 'regex' || str_contains($key, '*')) {
            // Regex/wildcard bans cannot map to an exact PURGE; let Breeze retry as before.
            \Wicket()->log()->warning('Cloudways purge relay: wildcard URLPURGE not translated.', ['url' => $key]);

            return $pre;
        }

        $host = $this->resolve_host($headers);
        $scheme = parse_url(home_url(), PHP_URL_SCHEME) ?: 'https';
        $listener = (string) apply_filters(self::FILTER_LISTENER, self::DEFAULT_LISTENER);
        $ban_key = $host . $key;

        $now = $this->now();
        if ($this->burst_started_at === null || ($now - $this->burst_started_at) >= self::BURST_WINDOW_SECONDS) {
            $this->reset();
            $this->burst_started_at = $now;
        }

        if (array_key_exists($ban_key, $this->relayed)) {
            return $this->relayed[$ban_key];
        }

        if ($this->listener_down) {
            return new \WP_Error('wicket_purge_relay_unreachable', 'Varnish listener unreachable; remaining purges skipped.');
        }

        $result = ($this->transport ?? self::curl_transport())(
            $listener . $key,
            'PURGE',
            ['Host: ' . $host, 'X-Forwarded-Proto: ' . $scheme]
        );

        if (($result['errno'] ?? 1) !== 0) {
            $this->listener_down = true;
            \Wicket()->log()->error('Cloudways purge relay: varnish listener unreachable.', ['errno' => $result['errno'] ?? null, 'url' => $ban_key]);
            $error = new \WP_Error('wicket_purge_relay_unreachable', 'Varnish listener unreachable.');
            $this->relayed[$ban_key] = $error;

            return $error;
        }

        $code = (int) ($result['code'] ?? 0);
        if ($code === 404) {
            \Wicket()->log()->debug('Cloudways purge relay: object not cached on PURGE.', ['code' => $code, 'url' => $ban_key]);
        } elseif ($code !== 200) {
            \Wicket()->log()->warning('Cloudways purge relay: unexpected PURGE status.', ['code' => $code, 'url' => $ban_key]);
        }

        $response = $this->response($code);
        $this->relayed[$ban_key] = $response;

        return $response;
    }

    /**
     * Positive Cloudways check. The runtime document root carries the app
     * domain (/home/<id>.cloudwaysapps.com/<app>/public_html); there is no
     * Cloudways marker in $_SERVER or the environment.
     */
    public function is_cloudways_host(): bool
    {
        return $this->cloudways_host ?? str_contains((string) ABSPATH, '.cloudwaysapps.com');
    }

    /**
     * Ban Host header: Breeze's request header when present (multi-language
     * domains), else the site host. Control characters are stripped before
     * the value goes into a raw HTTP header.
     *
     * @param array<string, string> $headers Lowercased request headers.
     */
    private function resolve_host(array $headers): string
    {
        $host = (string) ($headers['host'] ?? '');
        if ($host === '') {
            $host = (string) parse_url(home_url(), PHP_URL_HOST);
        }

        return (string) preg_replace('/[\x00-\x1F\x7F]/', '', $host);
    }

    private function now(): float
    {
        return $this->clock !== null ? (float) ($this->clock)() : hrtime(true) / 1_000_000_000;
    }

    /**
     * Real curl transport. wp_remote_request cannot send a ban-matching
     * request: WP_Http overrides the Host header from the URL and appends
     * non-standard ports, and the VCL bans by Host + scheme. Handles free
     * themselves since PHP 8.0, so no curl_close().
     *
     * @return callable(string $url, string $method, array $headers): array{code: int, errno: int}
     */
    private static function curl_transport(): callable
    {
        return static function (string $url, string $method, array $headers): array {
            if (!function_exists('curl_init')) {
                return ['code' => 0, 'errno' => -1];
            }

            $ch = curl_init($url);
            if ($ch === false) {
                return ['code' => 0, 'errno' => -1];
            }

            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST     => $method,
                CURLOPT_HTTPHEADER        => $headers,
                CURLOPT_RETURNTRANSFER    => true,
                CURLOPT_NOSIGNAL          => true,
                CURLOPT_PROXY             => '',
                CURLOPT_CONNECTTIMEOUT_MS => 200,
                CURLOPT_TIMEOUT_MS        => 500,
            ]);
            curl_exec($ch);

            return [
                'code'  => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                'errno' => curl_errno($ch),
            ];
        };
    }

    /**
     * Synthetic WP_Http response so Breeze sees the call as answered and
     * skips its scheme-retry loop.
     *
     * @return array<string, mixed>
     */
    private function response(int $code): array
    {
        return [
            'headers'  => [],
            'body'     => '',
            'response' => ['code' => $code, 'message' => $code === 200 ? 'OK' : (string) $code],
            'cookies'  => [],
            'filename' => null,
        ];
    }
}
