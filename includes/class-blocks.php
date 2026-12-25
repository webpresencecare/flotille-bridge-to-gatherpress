<?php
/**
 * Blocks: the build writes every block into build/blocks/ (one folder per block, each with its block.json) and a
 * manifest (build/blocks/blocks-manifest.php), registered here as a metadata collection, so WordPress reads one PHP
 * file instead of a block.json per block. Each feature registers its own block only while it is on (register()).
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use WP_Block_Type;
use WP_Block_Type_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration.
 */
final class Blocks {

	/** Folder of the built blocks. */
	private const PATH = '/build/blocks';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'collection' ), 9 );
	}

	/**
	 * Registers the manifest of the built blocks.
	 *
	 * @return void
	 */
	public static function collection(): void {
		$path = FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . self::PATH;
		if ( is_readable( $path . '/blocks-manifest.php' ) ) {
			wp_register_block_metadata_collection( $path, $path . '/blocks-manifest.php' );
		}
	}

	/**
	 * Registers one block (its folder name in build/blocks) and its script translations.
	 *
	 * @param string $name Block folder, for example event-price.
	 * @return WP_Block_Type|null
	 */
	public static function register( string $name ): ?WP_Block_Type {
		$registered = WP_Block_Type_Registry::get_instance()->get_registered( 'flotille-bridge-to-gatherpress/' . $name );
		if ( null !== $registered ) {
			return $registered;
		}
		$block = register_block_type( FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . self::PATH . '/' . $name );
		if ( ! $block instanceof WP_Block_Type ) {
			return null;
		}
		// Core gives the editor scripts the text domain; the translations path is the plugin's own folder.
		foreach ( $block->editor_script_handles as $handle ) {
			wp_set_script_translations( $handle, 'flotille-bridge-to-gatherpress', FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/languages' );
		}
		return $block;
	}

	/**
	 * The event a block shows: the post of its context when it is a GatherPress event, otherwise 0.
	 *
	 * @param mixed $context Block context.
	 * @return int
	 */
	public static function event_id( $context ): int {
		$id = is_array( $context ) && is_numeric( $context['postId'] ?? null ) ? (int) $context['postId'] : (int) get_the_ID();
		return $id > 0 && Gatherpress::EVENT_TYPE === get_post_type( $id ) ? $id : 0;
	}
}
