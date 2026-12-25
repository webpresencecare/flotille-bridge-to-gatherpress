<?php
/**
 * Calendar Filter block: see Flotille\Bridge_To_GatherPress\Calendar_Filter::render().
 *
 * @package Flotille\Bridge_To_GatherPress
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo Flotille\Bridge_To_GatherPress\Calendar_Filter::render( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
