<?php
/**
 * The part of FluentSMTP the plugin uses, for PHPStan.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

/**
 * FluentSMTP's settings (connections, mappings of sender addresses to connections, other settings).
 *
 * @param array<mixed> $defaults Returned when there are none.
 * @param bool         $cached   Use the copy read earlier in the request.
 * @return array<mixed>
 */
function fluentMailGetSettings( $defaults = array(), $cached = true ) {
	return $defaults;
}
