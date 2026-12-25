<?php
/**
 * Shared helpers for the tests: GatherPress events and RSVPs made through GatherPress's own API, the emails sent
 * (WordPress's test mailer), and a stand-in for FluentSMTP.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Fluent_Smtp;
use Flotille\Bridge_To_GatherPress\Rsvp_Emails;
use Flotille\Bridge_To_GatherPress\Settings;
use GatherPress\Core\Rsvp\Rsvp;

/**
 * Base test case.
 */
abstract class Bridge_TestCase extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		Rsvp_Emails::reset();
		update_option( 'admin_email', 'admin@example.org' );
		update_option( 'blogname', 'Harbour Club' );
	}

	public function tear_down(): void {
		reset_phpmailer_instance();
		\Flotille\Bridge_To_GatherPress\Gatherpress::use_stand_in( null );
		parent::tear_down();
	}

	/**
	 * A user with a role on the current site, made a super admin when asked.
	 *
	 * @param string $role  Role.
	 * @param bool   $super Super admin.
	 * @return int User ID.
	 */
	protected function user( string $role, bool $super = false ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( $super ) {
			grant_super_admin( $id );
		}
		return $id;
	}

	/**
	 * A published GatherPress event, its RSVPs on.
	 *
	 * @param string $title Title.
	 * @return int Event ID.
	 */
	protected function event( string $title = 'Boat trip' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'gatherpress_event',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		update_post_meta( $id, 'gatherpress_enable_rsvp', true );
		// GatherPress caps an answer's guests at the event's limit (none unless set).
		update_post_meta( $id, 'gatherpress_guest_limit', 5 );
		return $id;
	}

	/**
	 * Gives an event its start and end through GatherPress (Y-m-d H:i:s, in the site's time zone).
	 *
	 * @param int    $event Event.
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return void
	 */
	protected function dates( int $event, string $start, string $end ): void {
		( new \GatherPress\Core\Event\Event( $event ) )->save_datetimes(
			array(
				'datetime_start' => $start,
				'datetime_end'   => $end,
				'timezone'       => wp_timezone_string(),
			)
		);
	}

	/**
	 * Renders block markup as it would show inside a post (the post is the global one, as in a loop).
	 *
	 * @param string $markup Block markup.
	 * @param int    $post   Post.
	 * @return string
	 */
	protected function render_in( string $markup, int $post ): string {
		$GLOBALS['post'] = get_post( $post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Tests only.
		setup_postdata( $GLOBALS['post'] );
		$html = '';
		foreach ( parse_blocks( $markup ) as $block ) {
			$html .= render_block( $block );
		}
		wp_reset_postdata();
		return $html;
	}

	/**
	 * Saves an answer through GatherPress (as its RSVP block does) and returns the RSVP's ID.
	 *
	 * @param int        $event      Event.
	 * @param int|string $identifier User ID or email address.
	 * @param string     $status     attending, not_attending, waiting_list or no_status.
	 * @param int        $guests     Guests.
	 * @return int RSVP comment ID (0 when there is none).
	 */
	protected function answer( int $event, $identifier, string $status = 'attending', int $guests = 0 ): int {
		( new Rsvp( $event ) )->save( $identifier, $status, 0, $guests );
		return $this->rsvp_id( $event, $identifier );
	}

	/**
	 * The ID of an RSVP, by event and person, whatever its status (GatherPress hides RSVPs from comment queries).
	 *
	 * @param int        $event      Event.
	 * @param int|string $identifier User ID or email address.
	 * @return int
	 */
	protected function rsvp_id( int $event, $identifier ): int {
		global $wpdb;
		$who = is_int( $identifier )
			? $wpdb->prepare( 'user_id = %d', $identifier )
			: $wpdb->prepare( 'comment_author_email = %s', $identifier );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests only; $who is prepared above.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_type = 'gatherpress_rsvp' AND $who ORDER BY comment_ID DESC LIMIT 1", $event ) );
	}

	/**
	 * Activates the plugin for the whole network (the tests load it as a must-use plugin, which is neither).
	 *
	 * @return void
	 */
	protected function activate_for_network(): void {
		$file            = plugin_basename( FLOTILLE_BRIDGE_TO_GATHERPRESS_FILE );
		$active          = get_site_option( 'active_sitewide_plugins', array() );
		$active          = is_array( $active ) ? $active : array();
		$active[ $file ] = time();
		update_site_option( 'active_sitewide_plugins', $active );
	}

	/**
	 * Turns the RSVP emails on, with other settings.
	 *
	 * @param array<string, mixed> $settings Other settings.
	 * @return void
	 */
	protected function emails_on( array $settings = array() ): void {
		Settings::update( array_merge( array( 'rsvp_emails' => true ), $settings ) );
		Rsvp_Emails::init();
	}

	/**
	 * Runs the RSVP emails waiting in WP-Cron, as WP-Cron would.
	 *
	 * @return void
	 */
	protected function run_cron(): void {
		$crons = _get_cron_array();
		foreach ( $crons as $timestamp => $hooks ) {
			foreach ( array( Rsvp_Emails::HOOK, Rsvp_Emails::REMOVED_HOOK, Rsvp_Emails::SUMMARY_HOOK ) as $hook ) {
				foreach ( $hooks[ $hook ] ?? array() as $event ) {
					wp_unschedule_event( $timestamp, $hook, $event['args'] );
					do_action_ref_array( $hook, $event['args'] );
				}
			}
		}
		Rsvp_Emails::reset();
	}

	/**
	 * Runs a task and returns the lines it wrote to PHP's error log.
	 *
	 * @param callable $task Task.
	 * @return array<int, string>
	 */
	protected function logged( callable $task ): array {
		$file = get_temp_dir() . 'flotille-bridge-to-gatherpress-' . wp_generate_password( 12, false ) . '.log';
		$was  = ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Tests only: reads what the plugin logs.
		try {
			$task();
		} finally {
			ini_set( 'error_log', (string) $was ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Put back.
		}
		$lines = is_file( $file ) ? (array) file( $file, FILE_IGNORE_NEW_LINES ) : array();
		wp_delete_file( $file );
		return array_values( array_filter( $lines, 'is_string' ) );
	}

	/**
	 * Makes the time of too many emails about a person and an event be over (as if WINDOW seconds had passed).
	 *
	 * @param int    $event Event.
	 * @param string $email The person's email address.
	 * @return void
	 */
	protected function time_is_over( int $event, string $email ): void {
		$key   = Rsvp_Emails::TALLY . md5( $event . '|' . strtolower( $email ) );
		$tally = get_transient( $key );
		$this->assertIsArray( $tally, 'Emails about this person and event were counted.' );
		$tally['since'] = time() - Rsvp_Emails::WINDOW - 1;
		set_transient( $key, $tally, 2 * Rsvp_Emails::WINDOW );
	}

	/**
	 * The emails sent so far.
	 *
	 * @return array<int, object>
	 */
	protected function sent(): array {
		return array_map( static fn( array $mail ): object => (object) $mail, tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * FluentSMTP active on the current site (or not), with sender addresses: address => [sender name, connection title].
	 *
	 * @param bool                                 $active  Active.
	 * @param array<string, array{string, string}> $senders Senders.
	 * @return void
	 */
	protected function fluent_smtp( bool $active, array $senders = array() ): void {
		$plugins = array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( Fluent_Smtp::PLUGIN ) ) );
		if ( $active ) {
			$plugins[] = Fluent_Smtp::PLUGIN;
		}
		update_option( 'active_plugins', $plugins );
		$mappings    = array();
		$connections = array();
		foreach ( $senders as $address => $sender ) {
			$key                  = md5( $address );
			$mappings[ $address ] = $key;
			$connections[ $key ]  = array(
				'title'             => $sender[1],
				'provider_settings' => array(
					'sender_email' => $address,
					'sender_name'  => $sender[0],
				),
			);
		}
		update_option(
			'fluentmail-settings',
			array(
				'mappings'    => $mappings,
				'connections' => $connections,
			)
		);
	}
}
