<?php
/**
 * The one way into the plugin from outside: every REST route, every guard on a core route, and every admin-ajax
 * action is declared here, with a named permission policy instead of a free callback.
 *
 * - Routes::rest() registers a route of the plugin's namespace. Each endpoint names its `policy`:
 *   `manage_site` (`manage_options` on the current site), `manage_network` (`manage_network_options`),
 *   `edit_item` (`edit_post` on the route's `id`, which must be a post of the endpoint's `type`), or `public` (with a
 *   `reason`, in words). An optional `refine` callback runs only after the policy allowed the request: it can refuse
 *   more, never allow more. A route with an endpoint without a known policy, a `public` one without a reason, or its own
 *   `permission_callback` is not registered at all, and WordPress reports it (_doing_it_wrong(), shown with
 *   WP_DEBUG). A route of the namespace registered around this class (register_rest_route() directly) is removed.
 * - Routes::guard_type() and Routes::guard_taxonomy() keep core's routes of the plugin's post types and taxonomies
 *   (`/wp/v2/<rest base>`, with every sub-route) to users with a capability. Core matches routes in any letter case and
 *   ignores repeated slashes in some setups, so the guard does too.
 * - Routes::ajax() registers an admin-ajax action for logged-in users with its capability and nonce, both always
 *   checked. Prefer a REST route; never an action for visitors (use a public REST route, with its reason).
 *
 * Routes::declared() and Routes::guarded() list what was declared, for the security test
 * (tests/phpunit/RouteSecurityTest.php), which calls every one as a visitor, a subscriber and an administrator of
 * another site.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_GatherPress;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declared routes, guards and actions.
 *
 * @phpstan-type Declared array{kind: string, route: string, methods: string, policy: string, reason: string}
 * @phpstan-type Guard array{kind: string, name: string, capability: string}
 */
final class Routes {

	/** The plugin's REST namespace. */
	public const REST_NAMESPACE = 'flotille-bridge-to-gatherpress/v1';

	/** Prefix of the plugin's admin-ajax actions. */
	public const AJAX_PREFIX = 'flotille_bridge_to_gatherpress_';

	/** Known policies. */
	public const POLICIES = array( 'manage_site', 'manage_network', 'edit_item', 'public' );

	/**
	 * Every route endpoint and ajax action declared.
	 *
	 * @var array<string, array<string, string>>
	 * @phpstan-var array<string, Declared>
	 */
	private static array $declared = array();

	/**
	 * Guarded post types and taxonomies.
	 *
	 * @var array<string, array<string, string>>
	 * @phpstan-var array<string, Guard>
	 */
	private static array $guards = array();

	/**
	 * Ajax handlers by full action name.
	 *
	 * @var array<string, array{capability: string, callback: callable}>
	 */
	private static array $ajax = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'rest_endpoints', array( __CLASS__, 'drop_undeclared' ) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'guard' ), 10, 3 );
	}

	/**
	 * Registers a route of the plugin's namespace (call on rest_api_init).
	 *
	 * Each endpoint: `methods`, `callback`, `policy`, and when needed `reason` (public), `type` (edit_item), `refine`
	 * (a callable taking the request, returning true, false or a WP_Error), `args`.
	 *
	 * @param string                           $route     Route after the namespace, for example `/settings`.
	 * @param array<int, array<string, mixed>> $endpoints Endpoints.
	 * @phpstan-param non-falsy-string $route
	 * @return bool Whether the route was registered.
	 */
	public static function rest( string $route, array $endpoints ): bool {
		$registered = array();
		$declared   = array();
		foreach ( $endpoints as $endpoint ) {
			$problem = self::problem( $endpoint );
			if ( '' !== $problem ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html(
						sprintf(
							/* translators: 1: REST route, 2: what is wrong. */
							__( 'The route %1$s is not registered: %2$s', 'flotille-bridge-to-gatherpress' ),
							'/' . self::REST_NAMESPACE . $route,
							$problem
						)
					),
					'0.1.0'
				);
				return false;
			}
			$policy  = (string) $endpoint['policy'];
			$reason  = 'public' === $policy ? trim( (string) $endpoint['reason'] ) : '';
			$type    = is_string( $endpoint['type'] ?? null ) ? $endpoint['type'] : '';
			$refine  = is_callable( $endpoint['refine'] ?? null ) ? $endpoint['refine'] : null;
			$methods = $endpoint['methods'] ?? 'GET';
			$methods = is_array( $methods ) ? implode( ', ', $methods ) : (string) $methods;
			unset( $endpoint['policy'], $endpoint['reason'], $endpoint['type'], $endpoint['refine'] );
			$endpoint['permission_callback'] = static fn( WP_REST_Request $request ) => self::allows( $policy, $request, $type, $refine );
			$registered[]                    = $endpoint;
			$declared[]                      = self::record( 'rest', '/' . self::REST_NAMESPACE . $route, $methods, $policy, $reason );
		}
		if ( ! $registered || ! register_rest_route( self::REST_NAMESPACE, $route, $registered ) ) {
			return false;
		}
		foreach ( $declared as $entry ) {
			// rest_api_init can run more than once (tests): one record per route and methods.
			self::$declared[ $entry['kind'] . ' ' . $entry['route'] . ' ' . $entry['methods'] ] = $entry;
		}
		return true;
	}

	/**
	 * What is wrong with an endpoint declaration, or an empty string.
	 *
	 * @param array<string, mixed> $endpoint Endpoint.
	 * @return string
	 */
	private static function problem( array $endpoint ): string {
		if ( isset( $endpoint['permission_callback'] ) ) {
			return __( 'give a policy, not a permission_callback.', 'flotille-bridge-to-gatherpress' );
		}
		$policy = $endpoint['policy'] ?? '';
		if ( ! is_string( $policy ) || ! in_array( $policy, self::POLICIES, true ) ) {
			return __( 'every endpoint needs a known policy.', 'flotille-bridge-to-gatherpress' );
		}
		if ( 'public' === $policy && '' === trim( (string) ( is_string( $endpoint['reason'] ?? null ) ? $endpoint['reason'] : '' ) ) ) {
			return __( 'a public endpoint needs a reason.', 'flotille-bridge-to-gatherpress' );
		}
		if ( 'edit_item' === $policy && ! post_type_exists( (string) ( is_string( $endpoint['type'] ?? null ) ? $endpoint['type'] : '' ) ) ) {
			return __( 'an edit_item endpoint needs the post type of its items.', 'flotille-bridge-to-gatherpress' );
		}
		if ( isset( $endpoint['refine'] ) && ! is_callable( $endpoint['refine'] ) ) {
			return __( 'refine must be callable.', 'flotille-bridge-to-gatherpress' );
		}
		return '';
	}

	/**
	 * A declaration record.
	 *
	 * @param string $kind    rest or ajax.
	 * @param string $route   Full route, or the ajax action.
	 * @param string $methods Methods.
	 * @param string $policy  Policy, or the ajax capability.
	 * @param string $reason  Reason of a public endpoint.
	 * @return array<string, string>
	 * @phpstan-return Declared
	 */
	private static function record( string $kind, string $route, string $methods, string $policy, string $reason ): array {
		return array(
			'kind'    => $kind,
			'route'   => $route,
			'methods' => $methods,
			'policy'  => $policy,
			'reason'  => $reason,
		);
	}

	/**
	 * Whether the current user passes a policy, then the endpoint's own refinement.
	 *
	 * @param string          $policy Policy.
	 * @param WP_REST_Request $request Request.
	 * @param string          $type   Post type of edit_item.
	 * @param callable|null   $refine Further check.
	 * @return bool|WP_Error
	 */
	public static function allows( string $policy, WP_REST_Request $request, string $type = '', ?callable $refine = null ) {
		$allowed = match ( $policy ) {
			'manage_site'    => current_user_can( 'manage_options' ),
			'manage_network' => current_user_can( 'manage_network_options' ),
			'edit_item'      => self::can_edit_item( $request, $type ),
			'public'         => true,
			default          => false,
		};
		if ( ! $allowed || null === $refine ) {
			return $allowed;
		}
		$refined = $refine( $request );
		return true === $refined || is_wp_error( $refined ) ? $refined : false;
	}

	/**
	 * Whether the current user may edit the request's `id`, a post of the given type.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $type    Post type.
	 * @return bool
	 */
	private static function can_edit_item( WP_REST_Request $request, string $type ): bool {
		$id   = $request->get_param( 'id' );
		$post = is_numeric( $id ) ? get_post( (int) $id ) : null;
		return $post instanceof \WP_Post && '' !== $type && $type === $post->post_type && current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Removes routes of the plugin's namespace that were not declared here (`rest_endpoints`), and reports them.
	 *
	 * @param mixed $endpoints Every route.
	 * @return mixed
	 */
	public static function drop_undeclared( $endpoints ) {
		if ( ! is_array( $endpoints ) ) {
			return $endpoints;
		}
		$declared = array_column( self::declared( 'rest' ), 'route', 'route' );
		$prefix   = '/' . self::REST_NAMESPACE;
		foreach ( array_keys( $endpoints ) as $route ) {
			$route = (string) $route;
			if ( $prefix === $route || ! str_starts_with( $route, $prefix . '/' ) || isset( $declared[ $route ] ) ) {
				continue;
			}
			unset( $endpoints[ $route ] );
			_doing_it_wrong(
				__METHOD__,
				esc_html(
					sprintf(
						/* translators: %s: REST route. */
						__( 'The route %s was registered without Routes::rest() and has been removed.', 'flotille-bridge-to-gatherpress' ),
						$route
					)
				),
				'0.1.0'
			);
		}
		return $endpoints;
	}

	/**
	 * Keeps core's routes of a post type (`/wp/v2/<rest base>` and below) to users with a capability on the site.
	 * Call it when the type is registered.
	 *
	 * @param string $type       Post type.
	 * @param string $capability Capability.
	 * @return void
	 */
	public static function guard_type( string $type, string $capability ): void {
		self::$guards[ 'type:' . $type ] = array(
			'kind'       => 'type',
			'name'       => $type,
			'capability' => $capability,
		);
	}

	/**
	 * Keeps core's routes of a taxonomy (`/wp/v2/<rest base>` and below) to users with a capability on the site.
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $capability Capability.
	 * @return void
	 */
	public static function guard_taxonomy( string $taxonomy, string $capability ): void {
		self::$guards[ 'taxonomy:' . $taxonomy ] = array(
			'kind'       => 'taxonomy',
			'name'       => $taxonomy,
			'capability' => $capability,
		);
	}

	/**
	 * The guarded routes: each one's base route (for example `/wp/v2/flotille_btg_organizer`) and capability.
	 *
	 * @return array<string, string> Base route => capability.
	 */
	public static function guarded(): array {
		$routes = array();
		foreach ( self::$guards as $guard ) {
			$object = 'type' === $guard['kind'] ? get_post_type_object( $guard['name'] ) : get_taxonomy( $guard['name'] );
			if ( ! $object ) {
				continue;
			}
			$namespace = is_string( $object->rest_namespace ) && '' !== $object->rest_namespace ? $object->rest_namespace : 'wp/v2';
			$base      = is_string( $object->rest_base ) && '' !== $object->rest_base ? $object->rest_base : $guard['name'];
			$routes[ '/' . trim( $namespace, '/' ) . '/' . trim( $base, '/' ) ] = $guard['capability'];
		}
		return $routes;
	}

	/**
	 * Refuses guarded routes to users without the guard's capability (`rest_request_before_callbacks`).
	 *
	 * @param WP_REST_Response|WP_Error|mixed             $response Response so far.
	 * @param array<string, mixed>|mixed                  $handler  Route handler.
	 * @param WP_REST_Request<array<string, mixed>>|mixed $request  Request.
	 * @return WP_REST_Response|WP_Error|mixed
	 */
	public static function guard( $response, $handler, $request ) {
		unset( $handler );
		// Checked even when WordPress already has an error (for example a missing parameter): outsiders are refused.
		if ( ! $request instanceof WP_REST_Request ) {
			return $response;
		}
		$route = (string) preg_replace( '#/+#', '/', $request->get_route() );
		foreach ( self::guarded() as $base => $capability ) {
			// Any letter case (/wp/v2/FLOTILLE_BTG_ORGANIZER), as core matches routes.
			if ( preg_match( '#^' . preg_quote( $base, '#' ) . '(/|$)#i', $route ) && ! current_user_can( $capability ) ) {
				return new WP_Error(
					'rest_forbidden',
					// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own message, already translated by WordPress.
					__( 'Sorry, you are not allowed to do that.' ),
					array( 'status' => rest_authorization_required_code() )
				);
			}
		}
		return $response;
	}

	/**
	 * Registers an admin-ajax action for logged-in users (call on init or earlier). The handler checks the nonce
	 * (`nonce` field, made with Routes::ajax_nonce()) and the capability on the current site before the callback runs.
	 *
	 * @param string   $action     Action, without the plugin prefix.
	 * @param string   $capability Capability.
	 * @param callable $callback   Returns the data to send, or a WP_Error.
	 * @return bool Whether it was registered.
	 */
	public static function ajax( string $action, string $capability, callable $callback ): bool {
		if ( '' === $capability || ! preg_match( '/^[a-z0-9_]+$/', $action ) ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'An ajax action needs a capability and a name of lowercase letters, digits and underscores.', 'flotille-bridge-to-gatherpress' ), '0.1.0' );
			return false;
		}
		$full                              = self::AJAX_PREFIX . $action;
		self::$ajax[ $full ]               = array(
			'capability' => $capability,
			'callback'   => $callback,
		);
		self::$declared[ 'ajax ' . $full ] = self::record( 'ajax', $full, 'POST', $capability, '' );
		add_action( 'wp_ajax_' . $full, array( __CLASS__, 'serve_ajax' ) );
		return true;
	}

	/**
	 * A nonce for an ajax action (send it as `nonce`).
	 *
	 * @param string $action Action, without the plugin prefix.
	 * @return string
	 */
	public static function ajax_nonce( string $action ): string {
		return wp_create_nonce( self::AJAX_PREFIX . $action );
	}

	/**
	 * Answers the current ajax action.
	 *
	 * @return void
	 */
	public static function serve_ajax(): void {
		$action = substr( (string) current_action(), strlen( 'wp_ajax_' ) );
		$result = self::run_ajax( $action );
		if ( $result['status'] >= 400 ) {
			wp_send_json_error( $result['data'], $result['status'] );
		}
		wp_send_json_success( $result['data'], $result['status'] );
	}

	/**
	 * Runs an ajax action's checks, then its callback: status and data, without sending them.
	 *
	 * @param string $action Full action name.
	 * @return array{status: int, data: mixed}
	 */
	public static function run_ajax( string $action ): array {
		$handler = self::$ajax[ $action ] ?? null;
		if ( null === $handler ) {
			return array(
				'status' => 400,
				'data'   => null,
			);
		}
		if ( ! check_ajax_referer( $action, 'nonce', false ) || ! current_user_can( $handler['capability'] ) ) {
			return array(
				'status' => 403,
				// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own message, already translated by WordPress.
				'data'   => array( 'message' => __( 'Sorry, you are not allowed to do that.' ) ),
			);
		}
		$data = ( $handler['callback'] )();
		if ( is_wp_error( $data ) ) {
			$error  = $data->get_error_data();
			$status = is_array( $error ) && is_int( $error['status'] ?? null ) ? $error['status'] : 400;
			return array(
				'status' => $status,
				'data'   => array( 'message' => $data->get_error_message() ),
			);
		}
		return array(
			'status' => 200,
			'data'   => $data,
		);
	}

	/**
	 * Everything declared, or one kind (rest or ajax).
	 *
	 * @param string $kind Kind, or empty for all.
	 * @return array<int, array<string, string>>
	 * @phpstan-return list<Declared>
	 */
	public static function declared( string $kind = '' ): array {
		return array_values( '' === $kind ? self::$declared : array_filter( self::$declared, static fn( array $entry ): bool => $kind === $entry['kind'] ) );
	}

	/**
	 * Whether a full route (as the REST server lists it) was declared public.
	 *
	 * @param string $route  Full route.
	 * @param string $method Method.
	 * @return bool
	 */
	public static function is_public( string $route, string $method ): bool {
		foreach ( self::declared( 'rest' ) as $entry ) {
			if ( $route === $entry['route'] && 'public' === $entry['policy'] && in_array( strtoupper( $method ), array_map( 'trim', explode( ',', strtoupper( $entry['methods'] ) ) ), true ) ) {
				return true;
			}
		}
		return false;
	}
}
