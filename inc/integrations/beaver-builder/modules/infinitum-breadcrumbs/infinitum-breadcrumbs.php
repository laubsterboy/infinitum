<?php

/**
 * @class Infinitum_Breadcrumbs_Module
 * 
 * @since 0.0.1
 */

namespace infinitum\inc\integrations\beaver_builder\modules\infinitum_breadcrumbs;


defined( 'ABSPATH' ) || exit;

class Infinitum_Breadcrumbs_Module extends \FLBuilderModule {
	protected readonly \infinitum\inc\Theme $theme;

	public function __construct() {
		$this->theme = \infinitum\inc\Theme::get_instance();

		parent::__construct(array(
			'name'				=> __('Breadcrumbs', $this->theme->get_textdomain()),
			'description'		=> __('Show the breadcrumbs for the current post or page.', $this->theme->get_textdomain()),
			'category'			=> __('Theme', $this->theme->get_textdomain()),
			'dir'				=> $this->theme->get_dir() . 'inc/theme/integrations/beaver-builder/modules/infinitum-breadcrumbs/',
			'url'				=> $this->theme->get_uri() . 'inc/theme/integrations/beaver-builder/modules/infinitum-breadcrumbs/',
			'partial_refresh'	=> true,
			'include_wrapper'	=> false
		));
	}



	public function render() {
		$separator = isset($this->settings->separator) ? $this->settings->separator : '';

		return $this->theme->breadcrumbs->render_breadcrumbs(sanitize_text_field((string) $separator));
	}



	public static function register($theme = null) {
		if (is_null($theme)) return false;

		\FLBuilder::register_module(__NAMESPACE__ . '\Infinitum_Breadcrumbs_Module', array(
			'general'		=> array(
				'title'			=> __('General', $theme->get_textdomain()),
				'sections'		=> array(
					'content'		=> array(
						'title'			=> __('Content', $theme->get_textdomain()),
						'fields'			=> array(
							'separator'		=> array(
								'type'			=> 'text',
								'label'			=> __('Separator', $theme->get_textdomain()),
								'default'		=> $theme->breadcrumbs->defaults['separator']
							)
						)
					)
				)
			)
		));
	}
}