<?php
/**
 * A stand-in for FluentSMTP's settings helper, reading the same option as FluentSMTP (FluentSMTP itself is not loaded:
 * it replaces wp_mail()). FluentSMTP counts as active only when its main file is in the site's active plugins
 * (Bridge_TestCase::fluent_smtp()).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

if ( ! function_exists( 'fluentMailGetSettings' ) ) {
	/**
	 * FluentSMTP's settings.
	 *
	 * @param array<mixed> $defaults Returned when there are none.
	 * @param bool         $cached   Ignored.
	 * @return array<mixed>
	 */
	function fluentMailGetSettings( $defaults = array(), $cached = true ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- FluentSMTP's name.
		unset( $cached );
		$settings = get_option( 'fluentmail-settings' );
		return is_array( $settings ) ? $settings : $defaults;
	}
}
