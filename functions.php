<?php

/**
 * Infinitum
 *
 * @since 0.0.1
 */

defined( 'ABSPATH' ) || exit;

global $infinitum;

require_once get_theme_file_path( 'inc/theme.php' );

$infinitum = \infinitum\inc\Theme::get_instance();

$infinitum_updater_bootstrap = get_template_directory() . '/inc/updater/bootstrap.php';
if ( file_exists( $infinitum_updater_bootstrap ) ) {
	$infinitum_updater_register = require $infinitum_updater_bootstrap;
	if ( is_callable( $infinitum_updater_register ) ) {
		$infinitum_updater_register( require get_template_directory() . '/inc/updater-config.php' );
	}
}
