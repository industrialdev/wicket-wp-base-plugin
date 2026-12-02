<?php
$defaults = [
    'classes'         => ['flex', 'gap-2', 'w-full'],
    'placeholder'     => _x('Search by Keyword', 'field placeholder', 'wicket-base'),
    'url-param'       => 'keyword',
    'button_reversed' => false,
];
$args = wp_parse_args($args, $defaults);
$classes = $args['classes'];
$placeholder = $args['placeholder'];
$url_param = $args['url-param'];
$button_reversed = $args['button_reversed'];

$classes[] = 'component-search-form form';
$button_variant = apply_filters('wicket_search_form_button_variant', 'primary');
?>

<div class="<?php echo implode(' ', $classes); ?>">
	<div class="relative w-full">
		<?php get_component('icon', [
		    'icon'    => 'fa fa-search',
		    'text'    => _x('Search', 'accessibility label', 'wicket-base'),
		    'classes' => [
		        'absolute',
		        'left-4',
		        'top-1/2',
		        '-translate-y-1/2',
		        'text-dark-100',
		        'text-lg',
		    ],
		]); ?>
		<input type="search" id="<?php echo esc_attr($url_param); ?>" name="<?php echo esc_attr($url_param); ?>"
			value="<?php echo esc_attr(sanitize_text_field(wp_unslash($_GET[$url_param] ?? ''))); ?>"
			placeholder="<?php echo esc_attr($placeholder); ?>" class="!pl-10 w-full h-full" />
	</div>

	<?php
        get_component('button', [
            'label'    => _x('Search', 'button label', 'wicket-base'),
            'variant'  => $button_variant,
            'reversed' => $button_reversed,
            'classes'  => ['button--clear'],
            'type'     => 'submit',
        ]);
?>
</div>