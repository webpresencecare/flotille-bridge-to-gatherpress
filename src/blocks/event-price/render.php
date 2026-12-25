<?php
/**
 * Event Price block: see Flotille\Bridge_To_GatherPress\Price::render().
 *
 * @package Flotille\Bridge_To_GatherPress
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      Block.
 */

defined( 'ABSPATH' ) || exit;

echo Flotille\Bridge_To_GatherPress\Price::render( $attributes, $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
