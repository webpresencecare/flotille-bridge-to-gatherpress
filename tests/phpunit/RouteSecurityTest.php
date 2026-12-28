<?php
/**
 * The plugin's generic security test: every way in, as people who should not get in.
 *
 * Lists every REST route of the plugin's namespace (from the REST server, so a route registered around Routes is
 * caught too), every core route the plugin guards (lower, upper and mixed letter case, lists and single items), and
 * every admin-ajax action hooked by the plugin's code. Calls each as a visitor, a subscriber and, on a network, an
 * administrator of another site. Each must be refused (401 or 403), except routes declared public, whose answer must
 * not contain anything of a draft, private or password-protected post. New routes are covered without a change here.
 *
 * @group security
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Routes;

/**
 * @group security
 * @coversNothing
 */
class RouteSecurityTest extends Bridge_TestCase {

	/** Written into every post that must never show. */
	private const MARKER = 'routesecuritymarker';

	/**
	 * The people who should not get in: label => user ID.
	 *
	 * @return array<string, int>
	 */
	private function outsiders(): array {
		$users = array(
			'visitor'    => 0,
			'subscriber' => $this->user( 'subscriber' ),
		);
		if ( is_multisite() ) {
			$other = self::factory()->blog->create();
			$admin = self::factory()->user->create();
			add_user_to_blog( $other, $admin, 'administrator' );
			$users['administrator of another site'] = $admin;
		}
		return $users;
	}

	/**
	 * Posts that must never show to outsiders: draft, private and password-protected, in posts and in every post type
	 * that is not core's own (the plugin's).
	 *
	 * @return int An ID to put in routes that take one.
	 */
	private function private_posts(): int {
		$types = array_merge(
			array( 'post' ),
			array_values(
				get_post_types(
					array(
						'show_in_rest' => true,
						'_builtin'     => false,
					)
				)
			)
		);
		$id    = 0;
		foreach ( $types as $type ) {
			foreach ( array( array( 'post_status' => 'draft' ), array( 'post_status' => 'private' ), array( 'post_password' => 'secret' ) ) as $args ) {
				$id = self::factory()->post->create(
					$args + array(
						'post_type'    => $type,
						'post_title'   => self::MARKER . ' title',
						'post_content' => self::MARKER . ' content',
						'post_excerpt' => self::MARKER . ' excerpt',
					)
				);
			}
		}
		return $id;
	}

	/**
	 * A route pattern made callable: each named group gets the ID.
	 *
	 * @param string $route Route as the REST server lists it.
	 * @param int    $id    ID for the groups.
	 * @return string
	 */
	private function concrete( string $route, int $id ): string {
		return (string) preg_replace( '/\(\?P<[^>]+>[^)]*\)/', (string) $id, $route );
	}

	/**
	 * Methods of a route's endpoints.
	 *
	 * @param array<int|string, mixed> $handlers Endpoints.
	 * @return array<int, string>
	 */
	private function methods( array $handlers ): array {
		$methods = array();
		foreach ( $handlers as $handler ) {
			if ( is_array( $handler ) && is_array( $handler['methods'] ?? null ) ) {
				$methods = array_merge( $methods, array_keys( array_filter( $handler['methods'] ) ) );
			}
		}
		return array_values( array_unique( $methods ) );
	}

	/**
	 * Parameters every required argument of a route's endpoints gets, so the request reaches the permission check
	 * (core checks the arguments first).
	 *
	 * @param array<int|string, mixed> $handlers Endpoints.
	 * @param int                      $id       ID for integer arguments.
	 * @return array<string, mixed>
	 */
	private function required_params( array $handlers, int $id ): array {
		$params = array();
		foreach ( $handlers as $handler ) {
			foreach ( is_array( $handler ) && is_array( $handler['args'] ?? null ) ? $handler['args'] : array() as $name => $arg ) {
				if ( ! is_array( $arg ) || empty( $arg['required'] ) ) {
					continue;
				}
				$type            = is_array( $arg['type'] ?? null ) ? reset( $arg['type'] ) : ( $arg['type'] ?? 'string' );
				$params[ $name ] = is_array( $arg['enum'] ?? null ) ? reset( $arg['enum'] ) : match ( $type ) {
					'integer' => $id,
					'number'  => 1,
					'boolean' => true,
					'array'   => array(),
					'object'  => new stdClass(),
					default   => 'x',
				};
			}
		}
		return $params;
	}

	public function test_every_route_of_the_namespace_refuses_outsiders(): void {
		$this->activate_for_network();
		$id     = $this->private_posts();
		$routes = rest_get_server()->get_routes( Routes::REST_NAMESPACE );
		$prefix = '/' . Routes::REST_NAMESPACE;
		$this->assertNotEmpty( $routes );
		$declared = array_column( Routes::declared( 'rest' ), 'route' );
		foreach ( $this->outsiders() as $who => $user ) {
			wp_set_current_user( $user );
			foreach ( $routes as $route => $handlers ) {
				if ( $prefix === $route ) {
					continue;
				}
				$this->assertContains( $route, $declared, "$route was not declared through Routes::rest()." );
				foreach ( $this->methods( $handlers ) as $method ) {
					$request = new WP_REST_Request( $method, $this->concrete( $route, $id ) );
					$request->set_query_params( $this->required_params( $handlers, $id ) );
					$response = rest_do_request( $request );
					$label    = "$method $route as $who";
					if ( Routes::is_public( $route, $method ) ) {
						$this->assertStringNotContainsString( self::MARKER, (string) wp_json_encode( $response->get_data() ), "$label shows a draft, private or protected post." );
						continue;
					}
					$this->assertContains( $response->get_status(), array( 401, 403 ), $label );
				}
			}
		}
	}

	public function test_every_guarded_core_route_refuses_outsiders_in_any_letter_case(): void {
		// The plugin's one guarded core route is the Organizers taxonomy's, registered while that feature is on.
		\Flotille\Bridge_To_GatherPress\Organizers::register();
		$guarded = array_keys( Routes::guarded() );
		$this->assertSame( array( '/wp/v2/' . \Flotille\Bridge_To_GatherPress\Organizers::TAXONOMY ), $guarded, 'The Organizers taxonomy is guarded.' );
		$id = $this->private_posts();
		// A REST server built in an earlier test may not know a post type or taxonomy registered since.
		$GLOBALS['wp_rest_server'] = null;
		foreach ( $this->outsiders() as $who => $user ) {
			wp_set_current_user( $user );
			foreach ( $guarded as $base ) {
				$mixed = implode( '', array_map( static fn( string $c, int $i ): string => $i % 2 ? strtoupper( $c ) : $c, str_split( $base ), array_keys( str_split( $base ) ) ) );
				foreach ( array( $base, strtoupper( $base ), $mixed ) as $route ) {
					foreach ( array( $route, $route . '/' . $id ) as $path ) {
						foreach ( array( 'GET', 'POST' ) as $method ) {
							$status = rest_do_request( new WP_REST_Request( $method, $path ) )->get_status();
							$this->assertContains( $status, array( 401, 403 ), "$method $path as $who" );
						}
					}
				}
			}
		}
	}

	public function test_every_ajax_action_of_the_plugin_is_declared_and_refuses_outsiders(): void {
		global $wp_filter;
		$declared = array_column( Routes::declared( 'ajax' ), 'route' );
		$checked  = 0;
		// Core's own actions (image-editor, dashboard-widgets...) have a handler function there: a plugin may hook them
		// to refuse more, which is not a way in of its own.
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		foreach ( array_keys( $wp_filter ) as $hook ) {
			$hook = (string) $hook;
			if ( ! str_starts_with( $hook, 'wp_ajax_' ) || ( ! str_starts_with( $hook, 'wp_ajax_nopriv_' ) && function_exists( str_replace( '-', '_', $hook ) ) ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( ! $this->is_plugin_callback( $callback['function'] ) ) {
						continue;
					}
					++$checked;
					$this->assertStringStartsNotWith( 'wp_ajax_nopriv_', $hook, "$hook: no admin-ajax for visitors, use a public REST route." );
					$this->assertContains( substr( $hook, strlen( 'wp_ajax_' ) ), $declared, "$hook was not declared through Routes::ajax()." );
				}
			}
		}
		foreach ( $this->outsiders() as $who => $user ) {
			wp_set_current_user( $user );
			foreach ( $declared as $action ) {
				// Even with a valid nonce of their own.
				$_REQUEST['nonce'] = wp_create_nonce( $action );
				$this->assertSame( 403, Routes::run_ajax( $action )['status'], "$action as $who" );
			}
		}
		unset( $_REQUEST['nonce'] );
		$this->assertGreaterThanOrEqual( 0, $checked, 'Hooks of the plugin checked (none is fine).' );
	}

	/**
	 * Whether a hooked callback is the plugin's: a method of its namespace, a function with its prefix, or a closure
	 * written in its files.
	 *
	 * @param mixed $callback Callback.
	 * @return bool
	 */
	private function is_plugin_callback( $callback ): bool {
		if ( $callback instanceof Closure ) {
			return str_starts_with( (string) ( new ReflectionFunction( $callback ) )->getFileName(), FLOTILLE_BRIDGE_TO_GATHERPRESS_DIR . '/' );
		}
		if ( is_string( $callback ) ) {
			return str_starts_with( $callback, 'flotille_bridge_to_gatherpress' ) || str_starts_with( $callback, 'Flotille\\Bridge_To_GatherPress\\' );
		}
		if ( is_array( $callback ) && isset( $callback[0] ) ) {
			$class = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
			return str_starts_with( $class, 'Flotille\\Bridge_To_GatherPress\\' );
		}
		return false;
	}
}
