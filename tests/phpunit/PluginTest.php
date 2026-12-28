<?php
/**
 * Headers, constants and what the plugin registers.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Routes;
use Flotille\Bridge_To_GatherPress\Gatherpress;
use Flotille\Bridge_To_GatherPress\Plugin;

/**
 * @coversNothing
 */
class PluginTest extends Bridge_TestCase {

	/**
	 * The main file's headers.
	 *
	 * @return array<string, string>
	 */
	private function headers(): array {
		return get_file_data(
			FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE,
			array(
				'Version'    => 'Version',
				'WP'         => 'Requires at least',
				'PHP'        => 'Requires PHP',
				'TextDomain' => 'Text Domain',
				'Network'    => 'Network',
				'UpdateURI'  => 'Update URI',
				'Requires'   => 'Requires Plugins',
			)
		);
	}

	public function test_headers_match_the_constants_and_the_conventions(): void {
		$headers = $this->headers();
		$slug    = basename( FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE, '.php' );
		$this->assertSame( FLOTILLE_BRIDGE_TO_GATHERPRESS_VERSION, $headers['Version'] );
		$this->assertSame( '7.2', $headers['WP'] );
		$this->assertSame( '8.4', $headers['PHP'] );
		$this->assertSame( $slug, $headers['TextDomain'] );
		$this->assertSame( 'https://github.com/webpresencecare/' . $slug, $headers['UpdateURI'], 'Always set, so wordpress.org never offers another plugin of the same name as an update.' );
	}

	public function test_site_by_site_and_needs_gatherpress(): void {
		$this->assertSame( '', $this->headers()['Network'], 'Site by site: no Network header.' );
		$this->assertSame( 'gatherpress', $this->headers()['Requires'], 'GatherPress only: FluentSMTP is optional.' );
	}

	public function test_gatherpress_names_match_gatherpress(): void {
		$this->assertTrue( Gatherpress::active() );
		$this->assertSame( \GatherPress\Core\Rsvp\Rsvp::COMMENT_TYPE, Gatherpress::COMMENT_TYPE );
		$this->assertSame( \GatherPress\Core\Rsvp\Response\Status::TAXONOMY, Gatherpress::STATUS_TAXONOMY );
		$this->assertSame( \GatherPress\Core\Rsvp\Response\Status::NO_STATUS->value, Gatherpress::NO_STATUS );
		$this->assertTrue( taxonomy_exists( Gatherpress::STATUS_TAXONOMY ) );
	}

	public function test_version_is_the_same_in_package_json_and_readme(): void {
		$package = json_decode( (string) file_get_contents( FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/package.json' ), true );
		$this->assertIsArray( $package );
		$this->assertSame( FLOTILLE_BRIDGE_TO_GATHERPRESS_VERSION, $package['version'] );
		$this->assertMatchesRegularExpression( '/^Stable tag: ' . preg_quote( FLOTILLE_BRIDGE_TO_GATHERPRESS_VERSION, '/' ) . '$/m', (string) file_get_contents( FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/readme.txt' ) );
	}

	public function test_registers_the_route_and_no_feature_by_default(): void {
		$this->assertArrayHasKey( '/' . Routes::REST_NAMESPACE . '/settings', rest_get_server()->get_routes() );
		$this->assertSame( array(), Plugin::features() );
	}

	public function test_each_switch_starts_its_feature(): void {
		\Flotille\Bridge_To_GatherPress\Settings::update(
			array(
				'price'           => true,
				'past_label'      => true,
				'organizers'      => true,
				'topic_colors'    => true,
				'calendar_filter' => true,
				'mec_import'      => true,
			)
		);
		$this->assertSame(
			array(
				\Flotille\Bridge_To_GatherPress\Price::class,
				\Flotille\Bridge_To_GatherPress\Past_Label::class,
				\Flotille\Bridge_To_GatherPress\Organizers::class,
				\Flotille\Bridge_To_GatherPress\Topic_Colors::class,
				\Flotille\Bridge_To_GatherPress\Calendar_Filter::class,
				\Flotille\Bridge_To_GatherPress\Mec_Import::class,
			),
			Plugin::features()
		);
	}
}
