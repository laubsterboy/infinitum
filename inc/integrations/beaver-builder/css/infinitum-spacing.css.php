<?php

defined( 'ABSPATH' ) || exit;

$directions = array('top', 'right', 'bottom', 'left');
$media_sizes = array('default', 'large', 'medium', 'responsive');
$default_spacing = array(
	'row' => array(
		'margin' => array(
			'default' => 0,
			'large' => 'inherit',
			'medium' => 'inherit',
			'responsive' => 'inherit'
		),
		'padding' => array(
			'default' => 0,
			'large' => 'inherit',
			'medium' => 'inherit',
			'responsive' => 'inherit'
		)
	),
	'column' => array(
		'margin' => array(
			'default' => 0,
			'large' => 'inherit',
			'medium' => 'inherit',
			'responsive' => 'inherit'
		),
		'padding' => array(
			'default' => 0,
			'large' => 'inherit',
			'medium' => 'inherit',
			'responsive' => 'inherit'
		)
	),
	'module' => array(
		'margin' => array(
			'default' => 1,
			'large' => 'inherit',
			'medium' => 'inherit',
			'responsive' => 'inherit'
		)
	)
);
$properties = array(
	'margin' => 'margins',
	'padding' => 'padding'
);
$infinitum_is_preset_slug = static function ($value): bool {
	return is_string($value) && preg_match('/^[a-z0-9-]+$/', $value) === 1;
};
$infinitum_css_token = static function ($value): string {
	$value = is_scalar($value) ? (string) $value : '';

	return preg_match('/^[a-z0-9-]+$/i', $value) === 1 ? $value : '';
};

foreach ($nodes as $node_types_key => $node_types) {
	if (!empty($node_types)) {
		foreach ($node_types as $key => $node) {
			$node_id = $infinitum_css_token(isset($node->node) ? $node->node : '');
			if ($node_id === '') {
				continue;
			}

			$node_selector = '.fl-node-' . $node_id;

			$selector = $node_selector . ' > ';
			
			if ($node->type === 'row') {
				$selector .= '.fl-row-content-wrap';
			} else if ($node->type === 'column') {
				$selector .= '.fl-col-content';
			} else if ($node->type === 'module') {
				$selector .= '.fl-module-content';

				if ($node->slug === 'box') {
					$selector = $node_selector;
				}
			}

			foreach ($media_sizes as $media_size) {
				foreach ($properties as $property_name_singular => $property_name_plural) {
					$setting_name = 'infinitum_advanced_' . $property_name_plural;

					if ($media_size !== 'default') {
						$setting_name .= '_' . $media_size;
					}

					if (isset($node->settings->{$setting_name}) && is_array($node->settings->{$setting_name})) {
						$node_settings = $node->settings->{$setting_name};

						foreach ($node_settings as $direction => $setting_value) {
							if (!in_array($direction, $directions, true)) {
								continue;
							}

							$setting_value = is_scalar($setting_value) ? (string) $setting_value : '';
							if (!$infinitum_is_preset_slug($setting_value)) {
								continue;
							}

							if ($setting_value != '' && isset($default_spacing[$node->type][$property_name_singular][$media_size]) && $setting_value != $default_spacing[$node->type][$property_name_singular][$media_size]) {
								\FLBuilderCSS::rule(array(
									'selector'					=> $selector,
									'media'						=> $media_size,
									'props'						=> array(
										$property_name_singular . '-' . $direction 	=> 'var(--wp--preset--spacing--' . $setting_value . ')'
									)
								));
							}
						}
					}
				}
			}
		}
	}
}

\FLBuilderCSS::render();