<?php
/**
 * On a single site (no multisite): settings for the site's administrators, RSVP emails, uninstall. Run with
 * phpunit-single.xml.dist.
 *
 * @package Flotille\Bridge_To_GatherPress
 */

use Flotille\Bridge_To_GatherPress\Admin;
use Flotille\Bridge_To_GatherPress\Settings;
use Flotille\Bridge_To_GatherPress\Uninstall;

/**
 * @covers \Flotille\Bridge_To_GatherPress\Settings
 * @covers \Flotille\Bridge_To_GatherPress\Uninstall
 * @covers \Flotille\Bridge_To_GatherPress\Rsvp_Emails
 */
class SingleSiteTest extends Bridge_TestCase {

	public function test_administrators_manage_the_sites_settings(): void {
		$this->assertFalse( is_multisite() );
		$this->assertStringContainsString( 'options-general.php?page=' . Admin::PAGE, Admin::url() );
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/flotille-bridge-to-gatherpress/v1/settings' ) )->get_status() );
	}

	public function test_rsvp_email_on_a_single_site(): void {
		$this->emails_on();
		$this->answer( $this->event(), 'solo@example.org' );
		$this->run_cron();
		$this->assertCount( 1, $this->sent() );
	}

	public function test_uninstall_with_opt_in(): void {
		Settings::update( array( 'delete_data' => true ) );
		Uninstall::run();
		$this->assertFalse( get_option( Settings::OPTION ) );
	}
}
