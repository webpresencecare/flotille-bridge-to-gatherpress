<?php
/**
 * Routes: every route has a policy, routes without one are refused, guards match any letter case, ajax actions check
 * capability and nonce together.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Routes;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Routes
 */
class RoutesTest extends Bridge_TestCase {

	/**
	 * Declarations before the test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved = array();

	/** A post type for the tests only (the plugin has none). */
	private const TYPE = 'btg_test_item';

	public function set_up(): void {
		parent::set_up();
		register_post_type(
			self::TYPE,
			array(
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				// Only administrators, as a plugin's private items would be.
				'map_meta_cap' => false,
				'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts' ), 'manage_options' ),
			)
		);
		Routes::guard_type( self::TYPE, 'manage_options' );
		foreach ( array( 'declared', 'guards', 'ajax' ) as $property ) {
			$this->saved[ $property ] = ( new ReflectionProperty( Routes::class, $property ) )->getValue();
		}
	}

	public function tear_down(): void {
		unregister_post_type( self::TYPE );
		foreach ( $this->saved as $property => $value ) {
			( new ReflectionProperty( Routes::class, $property ) )->setValue( null, $value );
		}
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Registers routes on a fresh REST server.
	 *
	 * @param callable $register Registers the routes.
	 * @return array<string, mixed> Every route.
	 */
	private function with_routes( callable $register ): array {
		add_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null;
		$routes                    = rest_get_server()->get_routes();
		remove_action( 'rest_api_init', $register );
		return $routes;
	}

	private function get( string $route ): int {
		return rest_do_request( new WP_REST_Request( 'GET', $route ) )->get_status();
	}

	public function test_route_without_policy_is_not_registered(): void {
		$this->setExpectedIncorrectUsage( Routes::class . '::rest' );
		$routes = $this->with_routes(
			static fn() => Routes::rest(
				'/nopolicy',
				array(
					array(
						'methods'  => 'GET',
						'callback' => '__return_empty_array',
					),
				)
			)
		);
		$this->assertArrayNotHasKey( '/' . Routes::REST_NAMESPACE . '/nopolicy', $routes );
	}

	public function test_public_route_needs_a_reason(): void {
		$this->setExpectedIncorrectUsage( Routes::class . '::rest' );
		$routes = $this->with_routes(
			static fn() => Routes::rest(
				'/open',
				array(
					array(
						'methods'  => 'GET',
						'callback' => '__return_empty_array',
						'policy'   => 'public',
						'reason'   => ' ',
					),
				)
			)
		);
		$this->assertArrayNotHasKey( '/' . Routes::REST_NAMESPACE . '/open', $routes );
	}

	public function test_own_permission_callback_is_refused(): void {
		$this->setExpectedIncorrectUsage( Routes::class . '::rest' );
		$routes = $this->with_routes(
			static fn() => Routes::rest(
				'/own',
				array(
					array(
						'methods'             => 'GET',
						'callback'            => '__return_empty_array',
						'policy'              => 'public',
						'reason'              => 'Test.',
						'permission_callback' => '__return_true',
					),
				)
			)
		);
		$this->assertArrayNotHasKey( '/' . Routes::REST_NAMESPACE . '/own', $routes );
	}

	public function test_route_registered_around_routes_is_removed(): void {
		$this->setExpectedIncorrectUsage( Routes::class . '::drop_undeclared' );
		$routes = $this->with_routes(
			static fn() => register_rest_route(
				Routes::REST_NAMESPACE,
				'/sneaky',
				array(
					'methods'             => 'GET',
					'callback'            => '__return_empty_array',
					'permission_callback' => '__return_true',
				)
			)
		);
		$this->assertArrayNotHasKey( '/' . Routes::REST_NAMESPACE . '/sneaky', $routes );
		$this->assertSame( 404, $this->get( '/' . Routes::REST_NAMESPACE . '/sneaky' ) );
	}

	public function test_public_route_answers_and_is_listed_as_public(): void {
		$this->with_routes(
			static fn() => Routes::rest(
				'/hello',
				array(
					array(
						'methods'  => 'GET',
						'callback' => static fn() => array( 'hello' => true ),
						'policy'   => 'public',
						'reason'   => 'A test route.',
					),
				)
			)
		);
		wp_set_current_user( 0 );
		$this->assertSame( 200, $this->get( '/' . Routes::REST_NAMESPACE . '/hello' ) );
		$this->assertTrue( Routes::is_public( '/' . Routes::REST_NAMESPACE . '/hello', 'GET' ) );
		$this->assertFalse( Routes::is_public( '/' . Routes::REST_NAMESPACE . '/settings', 'GET' ) );
	}

	public function test_refine_only_narrows(): void {
		$this->with_routes(
			static fn() => Routes::rest(
				'/narrow',
				array(
					array(
						'methods'  => 'GET',
						'callback' => '__return_empty_array',
						'policy'   => 'public',
						'reason'   => 'A test route.',
						'refine'   => '__return_false',
					),
				),
			)
		);
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get( '/' . Routes::REST_NAMESPACE . '/narrow' ) );
		$request = new WP_REST_Request( 'GET', '/' );
		$this->assertFalse( Routes::allows( 'manage_site', $request, '', '__return_true' ), 'A refinement cannot allow what the policy refused.' );
	}

	public function test_edit_item_checks_the_item_and_its_type(): void {
		$this->with_routes(
			static fn() => Routes::rest(
				'/items/(?P<id>\d+)',
				array(
					array(
						'methods'  => 'GET',
						'callback' => '__return_empty_array',
						'policy'   => 'edit_item',
						'type'     => self::TYPE,
					),
				)
			)
		);
		$item  = self::factory()->post->create( array( 'post_type' => self::TYPE ) );
		$other = self::factory()->post->create();
		$route = '/' . Routes::REST_NAMESPACE . '/items/';
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertSame( 403, $this->get( $route . $item ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $other ) )->get_status(), 'The editor can edit that post through core.' );
		$this->assertSame( 403, $this->get( $route . $other ), 'A post of another type is not an item.' );
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 200, $this->get( $route . $item ) );
		$this->assertSame( 403, $this->get( $route . $other ) );
		$this->assertSame( 403, $this->get( $route . '999999' ) );
	}

	public function test_guard_matches_any_letter_case_and_repeated_slashes(): void {
		$item = self::factory()->post->create( array( 'post_type' => self::TYPE ) );
		$this->assertArrayHasKey( '/wp/v2/' . self::TYPE, Routes::guarded() );
		wp_set_current_user( $this->user( 'editor' ) );
		$mixed = implode( '', array_map( static fn( string $c, int $i ): string => $i % 2 ? strtoupper( $c ) : $c, str_split( self::TYPE ), array_keys( str_split( self::TYPE ) ) ) );
		foreach ( array( '/wp/v2/' . self::TYPE, '/WP/V2/' . strtoupper( self::TYPE ), '/wp/v2/' . $mixed . '/' . $item, '/wp//v2/' . self::TYPE ) as $route ) {
			$status = $this->get( $route );
			$this->assertContains( $status, array( 403, 404 ), $route );
		}
		$this->assertSame( 403, $this->get( '/wp/v2/' . $mixed . '/' . $item ) );
	}

	public function test_guard_on_a_taxonomy(): void {
		register_taxonomy(
			'test_rtag',
			self::TYPE,
			array(
				'show_in_rest' => true,
				'public'       => false,
			)
		);
		Routes::guard_taxonomy( 'test_rtag', 'manage_options' );
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get( '/wp/v2/test_rtag' ) );
		$this->assertSame( 401, $this->get( '/wp/v2/TEST_RTAG' ) );
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 200, $this->get( '/wp/v2/test_rtag' ) );
		unregister_taxonomy( 'test_rtag' );
	}

	public function test_ajax_checks_nonce_and_capability_together(): void {
		$this->assertTrue( Routes::ajax( 'ping', 'manage_options', static fn() => array( 'pong' => true ) ) );
		$this->assertTrue( Routes::declared( 'ajax' ) !== array() );
		$this->assertNotFalse( has_action( 'wp_ajax_' . Routes::AJAX_PREFIX . 'ping' ) );
		$this->assertFalse( has_action( 'wp_ajax_nopriv_' . Routes::AJAX_PREFIX . 'ping' ), 'Never for visitors.' );

		wp_set_current_user( $this->user( 'subscriber' ) );
		$_REQUEST['nonce'] = Routes::ajax_nonce( 'ping' );
		$this->assertSame( 403, Routes::run_ajax( Routes::AJAX_PREFIX . 'ping' )['status'], 'A valid nonce is not a permission.' );

		wp_set_current_user( $this->user( 'administrator' ) );
		$_REQUEST['nonce'] = 'wrong';
		$this->assertSame( 403, Routes::run_ajax( Routes::AJAX_PREFIX . 'ping' )['status'] );
		$_REQUEST['nonce'] = Routes::ajax_nonce( 'ping' );
		$this->assertSame(
			array(
				'status' => 200,
				'data'   => array( 'pong' => true ),
			),
			Routes::run_ajax( Routes::AJAX_PREFIX . 'ping' )
		);
		unset( $_REQUEST['nonce'] );
		remove_all_actions( 'wp_ajax_' . Routes::AJAX_PREFIX . 'ping' );
	}

	public function test_ajax_without_capability_is_refused(): void {
		$this->setExpectedIncorrectUsage( Routes::class . '::ajax' );
		$this->assertFalse( Routes::ajax( 'open', '', '__return_true' ) );
	}
}
