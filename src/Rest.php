<?php

declare(strict_types=1);

namespace WicketWP;

// No direct access
defined('ABSPATH') || exit;

/**
 * Class Rest
 * Instance-based encapsulation of REST routes and handlers for the Wicket plugin.
 */
class Rest
{
    /** @var Main|null */
    private $main;

    public function __construct(?Main $main = null)
    {
        $this->main = $main;
    }

    public function init(): void
    {
        add_action('rest_api_init', [$this, 'register_routes'], 8, 1);
    }

    public function register_routes(): void
    {
        $map = [
            ['search-orgs', 'search_orgs'],
            ['search-groups', 'search_groups'],
            ['terminate-relationship', 'terminate_relationship'],
            ['create-relationship', 'create_or_update_relationship'],
            ['organization-parent', 'organization_parent'],
            ['create-org', 'create_org'],
            ['flag-for-rm-access', 'flag_for_rm_access'],
            ['flag-for-org-editor-access', 'flag_for_org_editor_access'],
            ['clear-orgss-pending-grants', 'clear_orgss_pending_grants'],
            ['grant-org-editor', 'grant_org_editor'],
            ['wicket-component-do-action', 'component_do_action'],
            ['orgss-notify-owner', 'orgss_notify_owner'],
            ['orgss-notify-owner-roster-added', 'orgss_notify_owner_roster_added'],
            ['orgss-seat-summary', 'orgss_seat_summary'],
        ];

        foreach ($map as [$route, $handler]) {
            register_rest_route('wicket-base/v1', $route, [
                'methods'  => 'POST',
                'callback' => [$this, $handler],
                'permission_callback' => function () {
                    return is_user_logged_in();
                },
            ]);
        }
    }

    // --- Handlers (converted from procedural functions) ---

    public function search_orgs(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['searchTerm'])) {
            wp_send_json_error('Search term not provided');
        }

        $lang = $params['lang'] ?? 'en';
        $include_membership_summary = !isset($params['includeMembershipSummary']) || (bool) $params['includeMembershipSummary'];
        $include_location = !isset($params['includeLocation']) || (bool) $params['includeLocation'];

        if (isset($params['autocomplete']) && $params['autocomplete']) {
            if ($include_membership_summary) {
                $return = wicket_search_organizations_with_membership_details($params['searchTerm'], 'org_name', $params['orgType'], true, $lang);
            } else {
                $return = wicket_search_organizations($params['searchTerm'], 'org_name', $params['orgType'], true, $lang, false);
            }
            if (gettype($return) == 'boolean' && !$return) {
                wp_send_json_error('There was a problem searching orgs.');
            }
            wp_send_json_success($return);
        }

        if ($include_membership_summary) {
            $return = wicket_search_organizations_with_membership_details($params['searchTerm'], 'org_name', $params['orgType'], false, $lang);
        } else {
            $return = wicket_search_organizations($params['searchTerm'], 'org_name', $params['orgType'], false, $lang, false);
            $minimal = [];
            foreach ($return as $id => $result) {
                $minimal[$id] = [
                    'id' => $result['id'] ?? $id,
                    'name' => $result['name'] ?? '',
                    'type' => $result['type'] ?? '',
                    'type_name' => $result['type_name'] ?? '',
                ];
                if ($include_location) {
                    $minimal[$id]['address1'] = $result['address1'] ?? '';
                    $minimal[$id]['city'] = $result['city'] ?? '';
                    $minimal[$id]['zip_code'] = $result['zip_code'] ?? '';
                    $minimal[$id]['state_name'] = $result['state_name'] ?? '';
                    $minimal[$id]['country_code'] = $result['country_code'] ?? '';
                }
            }
            $return = $minimal;
        }
        if (gettype($return) == 'boolean' && !$return) {
            wp_send_json_error('There was a problem searching orgs.');
        }

        wp_send_json_success($return);
    }

    public function search_groups(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['searchTerm'])) {
            wp_send_json_error('Search term not provided');
        }
        if (!isset($params['lang'])) {
            wp_send_json_error('Language code not provided');
        }

        try {
            $client = wicket_api_client();
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }

        $search_term = $params['searchTerm'];
        $lang = $params['lang'];

        $args = [
            'sort' => 'name',
            'page_size' => 100,
            'page_number' => 1,
        ];

        $args['filter']['name_' . $lang . '_cont'] = $search_term;

        $args = preg_replace('/\%5B\d+\%5D/', '%5B%5D', http_build_query($args));

        try {
            $search_groups = $client->get('groups?' . $args);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }

        $results = [];

        if (!empty($search_groups['meta']['page']['total_items'])) {
            foreach ($search_groups['data'] as $result) {
                $results[$result['id']]['id'] = $result['id'];
                if (isset($result['attributes']["name_$lang"])) {
                    $results[$result['id']]['name'] = $result['attributes']["name_$lang"];
                } else {
                    $results[$result['id']]['name'] = $result['attributes']['name'];
                }
            }
        }

        wp_send_json_success($results);
    }

    public function terminate_relationship(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['connectionId']) || !is_string($params['connectionId']) || $params['connectionId'] === '') {
            wp_send_json_error('Connection ID not provided');
        }

        $this->assertSelfServiceSession();

        $connectionId = $params['connectionId'];
        $removeRelationship = $params['removeRelationship'] ?? false;
        $limitToRelationshipType = $params['relationshipType'] ?? false;

        if (!wp_is_uuid($connectionId)) {
            wp_send_json_error('Connection not found.');
        }
        $current_connection_info = wicket_get_connection_by_id($connectionId);

        if (empty($current_connection_info)) {
            wp_send_json_error('Connection not found.');
        }

        $currentPersonUuid = wicket_current_person_uuid();

        // The identical not-found wording keeps foreign callers from
        // distinguishing a real connection from a guessed id.
        if (
            $currentPersonUuid === null
            || $currentPersonUuid === ''
            || $this->connection_person_uuid($current_connection_info) !== $currentPersonUuid
        ) {
            wp_send_json_error('Connection not found.');
        }

        if ($limitToRelationshipType) {
            $attributes = $current_connection_info['data']['attributes'];
            $relationshipType = $attributes['type'];

            if ($relationshipType !== $limitToRelationshipType) {
                wp_send_json_error('Relationships do not match; cannot remove.');
            }
        }

        if ($removeRelationship) {
            if (wicket_remove_connection($connectionId)) {
                wp_send_json_success();
            }

            wp_send_json_error('Something went wrong removing the connection.');
        }

        $end_connection = wicket_end_connection($connectionId);
        if ($end_connection) {
            wp_send_json_success();
        }

        wp_send_json_error('Something wrong setting the end date of the connection.');
    }

    /**
     * Person-side uuid of a fetched connection row. The API has spelled the
     * person relationship both as `person` and as `from`/`to` over time, so
     * both shapes are checked; empty string when neither resolves.
     */
    private function connection_person_uuid(array $connection): string
    {
        $rels = $connection['data']['relationships'] ?? [];

        $direct = $rels['person']['data']['id'] ?? null;
        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        foreach (['from', 'to'] as $side) {
            $node = is_array($rels[$side]['data'] ?? null) ? $rels[$side]['data'] : [];
            $type = is_string($node['type'] ?? null) ? strtolower($node['type']) : '';
            $id = $node['id'] ?? null;

            if (in_array($type, ['people', 'person'], true) && is_string($id) && $id !== '') {
                return $id;
            }
        }

        return '';
    }

    public function create_or_update_relationship(\WP_REST_Request $request)
    {
        $log_source = 'wicket-orgss-relationship-debug';
        $trace_id = substr(md5((string) microtime(true) . '-' . (string) wp_rand()), 0, 12);
        $log_debug = function (string $message, array $context = []) use ($log_source, $trace_id): void {
            $payload = array_merge(['source' => $log_source, 'trace_id' => $trace_id], $context);
            \Wicket()->log()->debug($message, $payload);
        };

        $params = $request->get_json_params();
        $log_debug('create_or_update_relationship invoked', [
            'current_user_id' => get_current_user_id(),
            'from_uuid' => $params['fromUuid'] ?? null,
            'to_uuid' => $params['toUuid'] ?? null,
            'relationship_type' => $params['relationshipType'] ?? null,
            'roles_csv' => $params['userRoleInRelationship'] ?? null,
            'description_provided' => isset($params['description']) && $params['description'] !== '',
            'mdp_timezone_env' => $_ENV['WICKET_MSHIP_MDP_TIMEZONE'] ?? getenv('WICKET_MSHIP_MDP_TIMEZONE') ?: null,
            'wp_timezone_string' => wp_timezone_string(),
            'wp_option_timezone_string' => get_option('timezone_string'),
            'php_default_timezone' => date_default_timezone_get(),
            'current_iso8601_utc' => function_exists('wicket_time_get_current_iso8601_utc') ? wicket_time_get_current_iso8601_utc() : null,
            'mdp_day_start_iso8601_utc' => function_exists('wicket_time_get_mdp_day_start_iso8601_utc') ? wicket_time_get_mdp_day_start_iso8601_utc() : null,
            'mdp_day_end_iso8601_utc' => function_exists('wicket_time_get_mdp_day_end_iso8601_utc') ? wicket_time_get_mdp_day_end_iso8601_utc() : null,
        ]);

        if (!isset($params['fromUuid']) || !is_string($params['fromUuid']) || $params['fromUuid'] === '') {
            wp_send_json_error('fromUuid not provided');
        }
        if (!isset($params['toUuid']) || !is_string($params['toUuid']) || $params['toUuid'] === '') {
            wp_send_json_error('toUuid not provided');
        }
        if (!isset($params['relationshipType']) || !is_string($params['relationshipType']) || $params['relationshipType'] === '') {
            wp_send_json_error('relationshipType not provided');
        }
        if (!isset($params['userRoleInRelationship']) || !is_string($params['userRoleInRelationship']) || $params['userRoleInRelationship'] === '') {
            wp_send_json_error('userRoleInRelationship not provided');
        }

        $this->assertSelfServiceSession();

        $fromUuid = $params['fromUuid'];
        $toUuid = $params['toUuid'];

        if (!wp_is_uuid($fromUuid) || !wp_is_uuid($toUuid)) {
            wp_send_json_error('Relationship identifier is not a valid uuid.');
        }

        if ($params['relationshipType'] === 'organization_parent') {
            // This shape belongs to the organization-parent route; here it
            // built a people/<org-uuid> payload no caller could use.
            wp_send_json_error('Use the organization-parent route for parent links.');
        }

        // The component connects the viewing person; the shape must resolve
        // to the caller.
        $this->assertCallerIsPerson($fromUuid);

        $relationshipType = $params['relationshipType'];
        $userRoleInRelationship = $params['userRoleInRelationship'];
        $description = $params['description'] ?? null;
        $userRoleInRelationshipArray = explode(',', $userRoleInRelationship);

        $personProfile = null;
        try {
            $personProfile = wicket_current_person();
        } catch (\Throwable $e) {
            if (function_exists('Wicket')) {
                \Wicket()->log()->warning(
                    sprintf('create-relationship: unable to load current person profile (%s)', $e->getMessage()),
                    ['source' => 'wicket-base']
                );
            }
        }

        $jobTitle = null;
        if (is_object($personProfile)) {
            $jobTitle = $personProfile->job_title ?? null;
        } elseif (is_array($personProfile)) {
            $jobTitle = $personProfile['job_title']
                ?? ($personProfile['data']['attributes']['job_title'] ?? ($personProfile['attributes']['job_title'] ?? null));
        }

        if (empty($jobTitle) && !empty($fromUuid)) {
            $fallbackProfile = wicket_get_person_profile($fromUuid);

            if (is_object($fallbackProfile)) {
                $jobTitle = $fallbackProfile->job_title ?? null;
            } elseif (is_array($fallbackProfile)) {
                $jobTitle = $fallbackProfile['job_title']
                    ?? ($fallbackProfile['data']['attributes']['job_title'] ?? ($fallbackProfile['attributes']['job_title'] ?? null));
            }
        }

        if ($description === '' || $description === null) {
            $description = !empty($jobTitle) ? (string) $jobTitle : null;
        }

        if ($description === '') {
            $description = null;
        }

        $return = [];

        foreach ($userRoleInRelationshipArray as $userRoleInRelationship) {
            $roleSlug = trim($userRoleInRelationship);

            $existing_match = wicket_find_person_org_connection($fromUuid, $toUuid, $relationshipType, $roleSlug, true);
            $log_debug('Role evaluation started', [
                'role_slug' => $roleSlug,
                'existing_match_found' => (bool) $existing_match,
                'existing_connection_id' => $existing_match['id'] ?? null,
                'existing_starts_at' => $existing_match['attributes']['starts_at'] ?? null,
                'existing_ends_at' => $existing_match['attributes']['ends_at'] ?? null,
                'existing_active' => $existing_match['attributes']['active'] ?? null,
            ]);

            $payload = [
                'data' => [
                    'type' => 'connections',
                    'attributes' => [
                        'connection_type'   => $relationshipType,
                        'type'              => $roleSlug,
                        // Use actual action time to avoid date-shift artifacts across timezones.
                        'starts_at'         => wicket_time_get_current_iso8601_utc(),
                        'ends_at'           => null,
                        'description'       => $description,
                        'tags'              => [],
                    ],
                    'relationships' => [
                        'from' => [
                            'data' => [
                                'type' => 'people',
                                'id'   => $fromUuid,
                                'meta' => [
                                    'can_manage' => false,
                                    'can_update' => false,
                                ],
                            ],
                        ],
                        'to' => [
                            'data' => [
                                'type' => 'organizations',
                                'id'   => $toUuid,
                            ],
                        ],
                    ],
                ],
            ];
            $log_debug('Prepared create payload', [
                'role_slug' => $roleSlug,
                'payload_starts_at' => $payload['data']['attributes']['starts_at'] ?? null,
                'payload_ends_at' => $payload['data']['attributes']['ends_at'] ?? null,
            ]);

            if ($existing_match) {
                $connection_id = $existing_match['id'] ?? '';
                if ($connection_id === '') {
                    wp_send_json_error('Unable to determine existing connection ID for update.');
                }

                $updated = wicket_update_connection_attributes($connection_id, [
                    'description' => $description,
                    'ends_at' => null,
                ]);

                if ($updated === false) {
                    wp_send_json_error('Something went wrong updating the existing connection.');
                }

                $new_connection = $updated;
                $log_debug('Existing connection reopened/updated', [
                    'role_slug' => $roleSlug,
                    'connection_id' => $connection_id,
                    'result_starts_at' => $new_connection['data']['attributes']['starts_at'] ?? null,
                    'result_ends_at' => $new_connection['data']['attributes']['ends_at'] ?? null,
                    'result_active' => $new_connection['data']['attributes']['active'] ?? null,
                ]);
            } else {
                try {
                    $new_connection = wicket_create_connection($payload);
                    $log_debug('New connection created', [
                        'role_slug' => $roleSlug,
                        'connection_id' => $new_connection['data']['id'] ?? null,
                        'result_starts_at' => $new_connection['data']['attributes']['starts_at'] ?? null,
                        'result_ends_at' => $new_connection['data']['attributes']['ends_at'] ?? null,
                        'result_active' => $new_connection['data']['attributes']['active'] ?? null,
                    ]);
                } catch (\Exception $e) {
                    $log_debug('Connection creation exception', [
                        'role_slug' => $roleSlug,
                        'error_message' => $e->getMessage(),
                    ]);
                    wp_send_json_error($e->getMessage());
                }
            }

            $new_connection_id = '';
            if (isset($new_connection['data'])) {
                if (isset($new_connection['data']['id'])) {
                    $new_connection_id = $new_connection['data']['id'];
                }
            }

            $org_info = wicket_get_organization_basic_info($toUuid);

            $org_memberships = wicket_get_org_memberships($toUuid);
            $has_active_membership = false;
            if (!empty($org_memberships)) {
                foreach ($org_memberships as $membership) {
                    if (isset($membership['membership'])) {
                        if (isset($membership['membership']['attributes'])) {
                            if (isset($membership['membership']['attributes']['active'])) {
                                if ($membership['membership']['attributes']['active']) {
                                    $has_active_membership = true;
                                }
                            }
                        }
                    }
                }
            }

            $return[] = [
                'connection_id'     => $new_connection['data']['id'] ?? '',
                'connection_type'   => $relationshipType,
                'relationship_type' => $roleSlug,
                'starts_at'         => $new_connection['data']['attributes']['starts_at'] ?? '',
                'ends_at'           => $new_connection['data']['attributes']['ends_at'] ?? '',
                'tags'              => $new_connection['data']['attributes']['tags'] ?? '',
                'active_membership' => $has_active_membership,
                'active_connection' => $new_connection['data']['attributes']['active'],
                'org_id'            => $toUuid,
                'org_name'          => $org_info['org_name'],
                'org_description'   => $org_info['org_description'],
                'org_type'          => $org_info['org_type'],
                'org_status'        => $org_info['org_status'],
                'org_parent_id'     => $org_info['org_parent_id'],
                'org_parent_name'   => $org_info['org_parent_name'],
                'person_id'         => $fromUuid,
            ];
            $log_debug('Role evaluation completed', [
                'role_slug' => $roleSlug,
                'connection_id' => $new_connection['data']['id'] ?? '',
                'starts_at' => $new_connection['data']['attributes']['starts_at'] ?? '',
                'ends_at' => $new_connection['data']['attributes']['ends_at'] ?? '',
                'active_connection' => $new_connection['data']['attributes']['active'] ?? null,
            ]);
        }

        $log_debug('create_or_update_relationship completed', [
            'result_count' => count($return),
            'result_connection_ids' => array_map(
                static fn (array $row): string => (string) ($row['connection_id'] ?? ''),
                $return
            ),
            'result_starts_at' => array_map(
                static fn (array $row): string => (string) ($row['starts_at'] ?? ''),
                $return
            ),
            'result_ends_at' => array_map(
                static fn (array $row): string => (string) ($row['ends_at'] ?? ''),
                $return
            ),
        ]);

        wp_send_json_success($return);
    }

    public function create_org(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['orgName'])) {
            wp_send_json_error('Organization name not provided');
        }
        if (!isset($params['orgType'])) {
            wp_send_json_error('Organization type not provided');
        }

        $this->assertSelfServiceSession();

        if ($this->rateLimited('create_org', 10, HOUR_IN_SECONDS)) {
            wp_send_json_error('Too many organizations created recently. Please try again later.');
        }

        $org_name = trim(sanitize_text_field((string) $params['orgName']));
        $org_type = trim(sanitize_key((string) $params['orgType']));
        $no_duplicate = $params['noDuplicate'] ?? false;

        if ($org_name === '' || mb_strlen($org_name) > 200) {
            wp_send_json_error('Organization name is empty or too long.');
        }

        if ($org_type === '' || strlen($org_type) > 64) {
            wp_send_json_error('Organization type is empty or too long.');
        }

        if ($no_duplicate) {
            $org_name_lowercase = trim(strtolower($org_name));

            $search = wicket_search_organizations($org_name_lowercase, 'org_name', $org_type, true);

            $found = false;
            foreach ($search as $result) {
                if (!isset($result['name']) || !isset($result['type'])) {
                    break;
                }

                $result_name = trim(strtolower($result['name']));
                $result_type = trim(strtolower($result['type']));

                if ($result_name === $org_name_lowercase && $result_type == $org_type) {
                    $found = true;
                    break;
                }
            }

            if ($found) {
                wp_send_json_error('Duplicate org is not allowed.');
            }
        }

        $create_org_call = wicket_create_organization($org_name, $org_type);

        if (isset($create_org_call) && !empty($create_org_call)) {
            wp_send_json_success($create_org_call);
        } else {
            wp_send_json_error('Something went wrong creating the organization');
        }
    }

    public function flag_for_rm_access(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        $org_uuid = $this->assertOrgUuidParam($params);

        $this->assertSelfServiceSession();

        update_user_meta(get_current_user_id(), 'wicket_roster_man_org_to_grant', $org_uuid);

        wp_send_json_success();
    }

    public function flag_for_org_editor_access(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        $org_uuid = $this->assertOrgUuidParam($params);

        $this->assertSelfServiceSession();

        update_user_meta(get_current_user_id(), 'wicket_org_editor_org_to_grant', $org_uuid);

        wp_send_json_success();
    }

    public function clear_orgss_pending_grants(\WP_REST_Request $request)
    {
        $user_id = get_current_user_id();
        delete_user_meta($user_id, 'wicket_roster_man_org_to_grant');
        delete_user_meta($user_id, 'wicket_org_editor_org_to_grant');

        wp_send_json_success();
    }

    public function grant_org_editor(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['orgUuid'])) {
            wp_send_json_error('Organization uuid not provided');
        }
        if (!isset($params['personUuid']) || !is_string($params['personUuid'])) {
            wp_send_json_error('Person uuid not provided');
        }

        $this->assertSelfServiceSession();

        $org_uuid = $this->assertOrgUuidParam($params);
        $person_uuid = $params['personUuid'];

        // The component only ever grants to the viewer selecting the org;
        // anything else is another member (or a stranger) escalating.
        $this->assertCallerIsPerson($person_uuid);

        $result = wicket_assign_role($person_uuid, 'org_editor', $org_uuid);

        if ($result) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error('There was a problem assigning the org_editor role.');
        }
    }

    public function organization_parent(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['fromUuid'])) {
            wp_send_json_error('fromUuid not provided');
        }
        if (!isset($params['toUuid'])) {
            wp_send_json_error('toUuid not provided');
        }

        $this->assertSelfServiceSession();

        $fromUuid = $params['fromUuid'];
        $toUuid = $params['toUuid'];

        if (!wp_is_uuid($fromUuid) || !wp_is_uuid($toUuid)) {
            wp_send_json_error('Organization identifier is not a valid uuid.');
        }

        // JSON:API makes toUuid a CHILD of fromUuid here, so this guard
        // bounds only the parent side; authority over the picked org is a
        // product call (follow-up), leaving this route not fully closed.
        $this->assertCallerConnectedToOrg($fromUuid);

        try {
            $client = wicket_api_client();
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }

        $payload = [
            'data' => [
                'type' => 'organizations',
                'id'   => $toUuid,
                'relationships' => [
                    'parent_organization' => [
                        'data' => [
                            'type' => 'organizations',
                            'id'   => $fromUuid,
                        ],
                    ],
                ],
            ],
        ];

        try {
            $response = $client->patch('organizations/' . $toUuid, [
                'json' => $payload,
            ]);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }

        wp_send_json_success($response);
    }

    public function component_do_action(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();
        $action_name = $params['action_name'] ?? 'generic';
        $action_data = $params['action_data'] ?? [];

        $this->assertSelfServiceSession();

        if (
            !is_string($action_name)
            || preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $action_name) !== 1
            || !has_action('wicket_component_' . $action_name)
        ) {
            wp_send_json_error('Action not available.');
        }

        do_action('wicket_component_' . $action_name, $action_data);

        wp_send_json_success();
    }

    /**
     * Members self-service these routes, so a session acting as another
     * member must never pass: user switching and guest-payment sessions
     * both authenticate as the target member while meaning someone else.
     */
    private function assertSelfServiceSession(): void
    {
        if (class_exists('user_switching') && method_exists(\user_switching::class, 'get_old_user')) {
            if (\user_switching::get_old_user()) {
                wp_send_json_error('Not allowed.');
            }
        }

        if (class_exists(\Wicket\GuestPayment\WicketGuestPaymentCore::class)) {
            if ((new \Wicket\GuestPayment\WicketGuestPaymentCore())->is_guest_payment_session()) {
                wp_send_json_error('Not allowed.');
            }
        }
    }

    /**
     * The flagged uuid decides which org a later order grants roles on, so
     * only a well-formed uuid may reach user meta.
     */
    private function assertOrgUuidParam(array $params): string
    {
        if (!isset($params['orgUuid']) || !is_string($params['orgUuid'])) {
            wp_send_json_error('Organization uuid not provided');
        }

        $org_uuid = sanitize_text_field($params['orgUuid']);

        if (!wp_is_uuid($org_uuid)) {
            wp_send_json_error('Organization identifier is not a valid uuid.');
        }

        return $org_uuid;
    }

    private function assertCallerIsPerson(string $personUuid): void
    {
        $current = wicket_current_person_uuid();

        if ($current === null || $current === '' || $personUuid !== $current) {
            wp_send_json_error('Not allowed.');
        }
    }

    private function assertCallerConnectedToOrg(string $orgUuid): void
    {
        $current = wicket_current_person_uuid();

        if ($current === null || $current === '') {
            wp_send_json_error('Not allowed.');
        }

        $connections = wicket_get_active_person_org_connections($current, $orgUuid);

        if (is_wp_error($connections) || empty($connections)) {
            wp_send_json_error('Not allowed.');
        }
    }

    /**
     * Fixed-window per-user throttle over transients. Returns true when the
     * caller has spent this window's budget.
     */
    private function rateLimited(string $bucket, int $max, int $windowSeconds): bool
    {
        $userId = get_current_user_id();
        $windowId = (string) intdiv(time(), max($windowSeconds, 1));
        $key = 'orgss_rl_' . $bucket . '_' . $userId . '_' . $windowId;
        $count = get_transient($key);

        if ($count === false) {
            set_transient($key, 1, $windowSeconds);

            return false;
        }

        if ((int) $count >= $max) {
            return true;
        }

        set_transient($key, (int) $count + 1, $windowSeconds);

        return false;
    }

    public function orgss_seat_summary(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();

        if (!isset($params['orgUuid'])) {
            wp_send_json_error('Organization uuid not provided');
        }

        $org_uuid = sanitize_text_field($params['orgUuid']);

        $org_memberships = wicket_get_org_memberships($org_uuid);
        $seat_summary = function_exists('wicket_get_active_membership_seat_summary')
            ? wicket_get_active_membership_seat_summary($org_memberships)
            : [
                'has_active_membership' => false,
                'assigned'              => null,
                'max'                   => null,
                'unlimited'             => false,
                'has_available_seats'   => null,
            ];

        $active_membership = $seat_summary['has_active_membership'] ?? false;

        wp_send_json_success([
            'seat_summary' => $seat_summary,
            'active_membership' => $active_membership,
        ]);
    }

    public function orgss_notify_owner(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();
        $org_uuid = isset($params['orgUuid']) ? sanitize_text_field($params['orgUuid']) : '';
        $email_subject = isset($params['emailSubject']) ? sanitize_text_field($params['emailSubject']) : '';
        $email_body = isset($params['emailBody']) ? wp_kses_post($params['emailBody']) : '';

        if (empty($org_uuid)) {
            \Wicket()->log()->error('ORGSS notify owner missing org UUID.', ['source' => 'wicket-orgss']);
            wp_send_json_error(['message' => _x('Organization not provided.', 'message', 'wicket-base')]);
        }

        $current_person_uuid = function_exists('wicket_current_person_uuid') ? wicket_current_person_uuid() : '';
        $current_person_profile = function_exists('wicket_get_person_profile')
            ? wicket_get_person_profile($current_person_uuid ?: null)
            : null;
        $current_person_name = '';
        if (is_array($current_person_profile)) {
            $attributes = $current_person_profile['attributes'] ?? ($current_person_profile['data']['attributes'] ?? []);
            $given = $attributes['given_name'] ?? '';
            $family = $attributes['family_name'] ?? '';
            $current_person_name = trim($given . ' ' . $family);
        }

        if ($current_person_name === '') {
            $current_person_name = _x('A member', 'value placeholder', 'wicket-base');
        }

        $org_memberships = function_exists('wicket_get_org_memberships')
            ? wicket_get_org_memberships($org_uuid)
            : [];
        if (empty($org_memberships)) {
            \Wicket()->log()->error('ORGSS notify owner memberships not found.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid]);
            wp_send_json_error(['message' => __('Organization membership not found.', 'wicket-base')]);
        }

        $owner_uuid = '';
        foreach ($org_memberships as $membership) {
            $org_membership = $membership['membership'] ?? [];
            $org_attributes = $org_membership['attributes'] ?? [];
            $active = $org_attributes['active'] ?? false;
            if (!$active) {
                continue;
            }
            if (!empty($org_attributes['owner_uuid'])) {
                $owner_uuid = $org_attributes['owner_uuid'];
                break;
            }
            $relationships = $org_membership['relationships'] ?? [];
            if (isset($relationships['owner']['data']['id'])) {
                $owner_uuid = $relationships['owner']['data']['id'];
                break;
            }
        }

        if (empty($owner_uuid)) {
            \Wicket()->log()->error('ORGSS notify owner org owner not found.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid]);
            wp_send_json_error(['message' => __('Organization owner not found.', 'wicket-base')]);
        }

        $transient_key = 'orgss_notify_owner_' . md5($org_uuid);
        if (get_transient($transient_key)) {
            \Wicket()->log()->info('ORGSS notify owner throttled.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid]);
            wp_send_json_error([
                'message' => __('The organization owner was already notified recently. Please wait before trying again.', 'wicket-base'),
            ]);
        }

        $owner_profile = function_exists('wicket_get_person_profile')
            ? wicket_get_person_profile($owner_uuid)
            : null;
        $owner_email = '';
        if (is_array($owner_profile)) {
            $attributes = $owner_profile['attributes'] ?? ($owner_profile['data']['attributes'] ?? []);
            $owner_email = $attributes['primary_email_address'] ?? ($owner_profile['primary_email_address'] ?? '');
        }

        if (empty($owner_email) && function_exists('wicket_get_person_by_id')) {
            $owner_person = wicket_get_person_by_id($owner_uuid);
            if (is_object($owner_person) && isset($owner_person->primary_email_address)) {
                $owner_email = $owner_person->primary_email_address;
            }
        }

        $owner_email = sanitize_email($owner_email);
        if (empty($owner_email) || !is_email($owner_email)) {
            \Wicket()->log()->error('ORGSS notify owner email invalid.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid, 'owner_uuid' => $owner_uuid, 'owner_email' => $owner_email]);
            wp_send_json_error(['message' => __('Organization owner email not found.', 'wicket-base')]);
        }

        $subject = $email_subject !== '' ? $email_subject : _x('Roster update requested', 'email subject', 'wicket-base');
        $body = $email_body !== ''
            ? $email_body
            /* translators: %s: name of the person asking to join the roster. */
            : __('%s would like to be added to the organization roster. Please update the roster to make room or contact support for more seats.', 'wicket-base');

        $body = wpautop(sprintf($body, esc_html($current_person_name)));
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $sent = wp_mail($owner_email, $subject, $body, $headers);
        if (!$sent) {
            \Wicket()->log()->error('ORGSS notify owner email failed to send.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid, 'owner_email' => $owner_email]);
            wp_send_json_error(['message' => __('Email delivery is not configured on this environment. Please try again later.', 'wicket-base')]);
        }

        set_transient($transient_key, time(), HOUR_IN_SECONDS);
        \Wicket()->log()->info('ORGSS notify owner email sent.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid, 'owner_email' => $owner_email]);

        wp_send_json_success([
            'message' => __('Thanks, the organization owner has been notified.', 'wicket-base'),
        ]);
    }

    public function orgss_notify_owner_roster_added(\WP_REST_Request $request)
    {
        $params = $request->get_json_params();
        $org_uuid = isset($params['orgUuid']) ? sanitize_text_field($params['orgUuid']) : '';
        $email_subject = isset($params['emailSubject']) ? sanitize_text_field($params['emailSubject']) : '';
        $email_body = isset($params['emailBody']) ? wp_kses_post($params['emailBody']) : '';

        if (empty($org_uuid)) {
            \Wicket()->log()->error('ORGSS roster added missing org UUID.', ['source' => 'wicket-orgss']);
            wp_send_json_error(['message' => _x('Organization not provided.', 'message', 'wicket-base')]);
        }

        $current_person_uuid = function_exists('wicket_current_person_uuid') ? wicket_current_person_uuid() : '';
        $current_person_profile = function_exists('wicket_get_person_profile')
            ? wicket_get_person_profile($current_person_uuid ?: null)
            : null;
        $current_person_name = '';
        if (is_array($current_person_profile)) {
            $attributes = $current_person_profile['attributes'] ?? ($current_person_profile['data']['attributes'] ?? []);
            $given = $attributes['given_name'] ?? '';
            $family = $attributes['family_name'] ?? '';
            $current_person_name = trim($given . ' ' . $family);
        }

        if ($current_person_name === '') {
            $current_person_name = _x('A member', 'value placeholder', 'wicket-base');
        }

        $org_memberships = function_exists('wicket_get_org_memberships')
            ? wicket_get_org_memberships($org_uuid)
            : [];
        if (empty($org_memberships)) {
            \Wicket()->log()->error('ORGSS roster added memberships not found.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid]);
            wp_send_json_error(['message' => __('Organization membership not found.', 'wicket-base')]);
        }

        $owner_uuid = '';
        foreach ($org_memberships as $membership) {
            $org_membership = $membership['membership'] ?? [];
            $org_attributes = $org_membership['attributes'] ?? [];
            $active = $org_attributes['active'] ?? false;
            if (!$active) {
                continue;
            }
            if (!empty($org_attributes['owner_uuid'])) {
                $owner_uuid = $org_attributes['owner_uuid'];
                break;
            }
            $relationships = $org_membership['relationships'] ?? [];
            if (isset($relationships['owner']['data']['id'])) {
                $owner_uuid = $relationships['owner']['data']['id'];
                break;
            }
        }

        if (empty($owner_uuid)) {
            \Wicket()->log()->error('ORGSS roster added org owner not found.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid]);
            wp_send_json_error(['message' => __('Organization owner not found.', 'wicket-base')]);
        }

        $owner_profile = function_exists('wicket_get_person_profile')
            ? wicket_get_person_profile($owner_uuid)
            : null;
        $owner_email = '';
        if (is_array($owner_profile)) {
            $attributes = $owner_profile['attributes'] ?? ($owner_profile['data']['attributes'] ?? []);
            $owner_email = $attributes['primary_email_address'] ?? ($owner_profile['primary_email_address'] ?? '');
        }

        if (empty($owner_email) && function_exists('wicket_get_person_by_id')) {
            $owner_person = wicket_get_person_by_id($owner_uuid);
            if (is_object($owner_person) && isset($owner_person->primary_email_address)) {
                $owner_email = $owner_person->primary_email_address;
            }
        }

        $owner_email = sanitize_email($owner_email);
        if (empty($owner_email) || !is_email($owner_email)) {
            \Wicket()->log()->error('ORGSS roster added email invalid.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid, 'owner_uuid' => $owner_uuid, 'owner_email' => $owner_email]);
            wp_send_json_error(['message' => __('Organization owner email not found.', 'wicket-base')]);
        }

        $subject = $email_subject !== '' ? $email_subject : _x('Roster update notification', 'email subject', 'wicket-base');
        $body = $email_body !== ''
            ? $email_body
            /* translators: %1$s: name of the person added to the roster. */
            : __('%1$s has been added to your organization roster. No action is needed unless %1$s is not an employee. In that case, you can access the roster management tool and remove them. If %1$s is an employee, they can now access member benefits.', 'wicket-base');

        $body = wpautop(sprintf($body, esc_html($current_person_name)));
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $sent = wp_mail($owner_email, $subject, $body, $headers);
        if (!$sent) {
            \Wicket()->log()->error('ORGSS roster added email failed to send.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid, 'owner_email' => $owner_email]);
            wp_send_json_error(['message' => __('Email delivery is not configured on this environment. Please try again later.', 'wicket-base')]);
        }

        \Wicket()->log()->info('ORGSS roster added email sent.', ['source' => 'wicket-orgss', 'org_uuid' => $org_uuid, 'owner_email' => $owner_email]);
        wp_send_json_success([
            'message' => __('Thanks, the organization owner has been notified.', 'wicket-base'),
        ]);
    }
}
