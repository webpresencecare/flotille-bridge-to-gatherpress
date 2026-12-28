<?php
/**
 * REST settings route: who may use it, what it accepts and what it answers.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Routes;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Rest
 */
class RestTest extends Bridge_TestCase {

	/**
	 * Sends a request to the settings route.
	 *
	 * @param string               $method Method.
	 * @param array<string, mixed> $body   Body.
	 * @return WP_REST_Response
	 */
	private function call( string $method = 'GET', array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/' . Routes::REST_NAMESPACE . '/settings' );
		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		return rest_do_request( $request );
	}

	public function test_only_for_site_administrators(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call()->get_status() );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertSame( 403, $this->call()->get_status() );
		$this->assertSame( 403, $this->call( 'POST', array( 'rsvp_emails' => true ) )->get_status() );
		if ( is_multisite() ) {
			$other = self::factory()->blog->create();
			$admin = self::factory()->user->create();
			add_user_to_blog( $other, $admin, 'administrator' );
			wp_set_current_user( $admin );
			$this->assertSame( 403, $this->call()->get_status(), 'An administrator of another site.' );
		}
	}

	public function test_saves_checked_values_and_answers_with_the_context(): void {
		$this->fluent_smtp( true, array( 'rsvp@example.org' => array( 'Bookings', 'Brevo' ) ) );
		wp_set_current_user( $this->user( 'administrator' ) );
		$saved = $this->call(
			'POST',
			array(
				'rsvp_emails' => true,
				'recipients'  => "Info@Example.org\nwrong",
				'senders'     => true,
				'rsvp_sender' => 'rsvp@example.org',
			)
		);
		$this->assertSame( 200, $saved->get_status() );
		$data = $saved->get_data();
		$this->assertTrue( $data['rsvp_emails'] );
		$this->assertSame( 'info@example.org', $data['recipients'] );
		$this->assertSame( 'rsvp@example.org', $data['rsvp_sender'] );
		$this->assertTrue( $data['context']['fluent_smtp'] );
		$this->assertSame( 'admin@example.org', $data['context']['admin_email'] );
		$this->assertSame( 10, $data['context']['recipients_max'] );
		$this->assertSame( 'Bookings', $data['context']['senders'][0]['name'] );
		$this->assertSame( $data, $this->call()->get_data() );
	}

	public function test_rejects_wrong_types(): void {
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 400, $this->call( 'POST', array( 'rsvp_emails' => 'maybe' ) )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', array( 'recipients' => str_repeat( 'a', 2001 ) ) )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', array( 'rsvp_sender' => array( 'x' ) ) )->get_status() );
	}
}
