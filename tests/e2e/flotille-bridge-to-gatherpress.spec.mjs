/**
 * Flotille Bridge to GatherPress on a WordPress multisite: Playwright's baseURL is its main site, logged in as a super
 * admin, and WP-CLI reaches it (WordPress in the folder E2E_WP_PATH names, or where WP-CLI finds it from the current
 * folder). GatherPress and this plugin must be installed; FluentSMTP too for its test (skipped otherwise).
 *
 * The tests make their own site, activate GatherPress and the plugin (and FluentSMTP) there only, and delete the site
 * at the end. The settings screen: every feature off at first, the RSVP emails' fields shown when switched on, a wrong
 * address refused, saved and kept after a reload, accessibility (axe, WCAG 2.2 AA); the sender switch disabled
 * without FluentSMTP; with FluentSMTP, its addresses offered and saved; a visitor gets nothing from the REST route.
 */
import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '@playwright/test';

const SLUG = 'flotille-bridge-to-gatherpress';
const OPTION = 'flotille_bridge_to_gatherpress_settings';
const STAMP = Date.now();
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ];
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
let site = '';
let siteId = '';

const wp = ( url, ...args ) =>
	execFileSync( 'wp', [ ...args, ...WP_PATH, `--url=${ url }` ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
const tryWp = ( url, ...args ) => {
	try {
		return wp( url, ...args );
	} catch {
		return null;
	}
};
const settings = () =>
	JSON.parse( wp( site, 'option', 'get', OPTION, '--format=json' ) );
const setSettings = ( changes ) =>
	wp(
		site,
		'option',
		'update',
		OPTION,
		JSON.stringify( {
			...( JSON.parse(
				tryWp( site, 'option', 'get', OPTION, '--format=json' ) || '{}'
			) || {} ),
			...changes,
		} ),
		'--format=json'
	);
const screen = () => `${ site }wp-admin/options-general.php?page=${ SLUG }`;

test.beforeAll( () => {
	root = test.info().project.use.baseURL.replace( /\/$/, '' );
	siteId = wp(
		`${ root }/`,
		'site',
		'create',
		`--slug=fbtg-e2e-${ STAMP }`,
		`--title=Bridge test ${ STAMP }`,
		'--porcelain'
	);
	site = `${ root }/fbtg-e2e-${ STAMP }/`;
	wp( site, 'plugin', 'activate', 'gatherpress', SLUG );
} );

// The test site is deleted at the end. A request to it that is still being answered then finds its tables gone, and
// WordPress logs a database error ("Table '..._options' doesn't exist"). Three things can still be reading the site:
// the last page's own requests (the editor keeps asking the server); WordPress's scheduled tasks, which a page view
// starts when it ends, in a request of their own that no browser sees; and the WP-CLI command that deletes the site,
// which looks for due tasks when it ends, like a page view. The hooks below wait for the first two and keep the
// commands of afterAll from the third.

// Requests of the current test's page to the network that have not been answered yet.
const unanswered = new Set();

// For a WP-CLI command: it starts no scheduled tasks and does not look for them when it ends.
const NO_TASKS =
	"--exec=defined( 'DISABLE_WP_CRON' ) || define( 'DISABLE_WP_CRON', true );";

test.beforeEach( ( { page } ) => {
	unanswered.clear();
	page.on( 'request', ( request ) => {
		if ( request.url().startsWith( root ) ) {
			unanswered.add( request );
		}
	} );
	page.on( 'requestfinished', ( request ) => unanswered.delete( request ) );
	page.on( 'requestfailed', ( request ) => unanswered.delete( request ) );
} );

test.afterEach( async ( { page } ) => {
	// Nothing new leaves the page, and what is on its way is answered (WordPress has ended those requests) before
	// the page is closed: at most ten seconds, then the test goes on. A page that a failed test left closed has
	// nothing on its way.
	if ( page.isClosed() ) {
		return;
	}
	await page.route( '**/*', ( route ) => route.abort() );
	const until = Date.now() + 10000;
	while ( unanswered.size && Date.now() < until ) {
		await page.waitForTimeout( 100 );
	}
} );

test.afterAll( async () => {
	if ( siteId ) {
		// Scheduled tasks started by the last page views: WordPress keeps a lock (the transient doing_cron) while
		// they run and takes it away when they are over. Wait for that, at most ten seconds (the lock stays when
		// the tasks could not start).
		const until = Date.now() + 10000;
		while (
			Date.now() < until &&
			tryWp( site, 'transient', 'get', 'doing_cron', NO_TASKS )
		) {
			await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
		}
		// FluentSMTP keeps its email log table when a site is deleted: drop the one it made here.
		const prefix = wp( site, 'db', 'prefix', NO_TASKS );
		if ( /^\w+$/.test( prefix ) ) {
			tryWp(
				site,
				'db',
				'query',
				`DROP TABLE IF EXISTS ${ prefix }fsmpt_email_logs`,
				NO_TASKS
			);
		}
		// From the site itself, so GatherPress (active there only) drops its own table with the site's.
		wp( site, 'site', 'delete', siteId, '--yes', NO_TASKS );
	}
} );

test( 'RSVP emails: off at first, fields when on, a wrong address refused, saved and kept', async ( {
	page,
} ) => {
	await page.goto( screen() );
	const rsvp = page.getByRole( 'checkbox', {
		name: 'Email organizers about RSVPs',
	} );
	await expect( rsvp ).not.toBeChecked();
	await expect( page.getByLabel( 'Send to' ) ).toHaveCount( 0 );
	const axe = await new AxeBuilder( { page } ).withTags( WCAG ).analyze();
	expect( axe.violations ).toEqual( [] );

	await rsvp.check();
	const to = page.getByLabel( 'Send to' );
	await expect( to ).toBeVisible();
	await expect( to ).toHaveAttribute( 'placeholder', /@/ );
	const save = page.getByRole( 'button', { name: 'Save changes' } );
	// Typed key by key, as people do: the field keeps the focus throughout.
	await to.click();
	await to.pressSequentially( 'typed@example.org' );
	await expect( to ).toBeFocused();
	await expect( to ).toHaveValue( 'typed@example.org' );
	await to.fill( 'info@example.org, not-an-address' );
	await expect( page.getByRole( 'alert' ) ).toHaveText(
		'This is not an email address: not-an-address'
	);
	await expect( save ).toBeDisabled();

	await to.fill( 'info@example.org\nBoard@example.org' );
	await page.getByRole( 'checkbox', { name: 'Cancellations' } ).uncheck();
	await expect( save ).toBeEnabled();
	await save.click();
	await expect(
		page.getByText( 'Settings saved.', { exact: true } ).first()
	).toBeVisible();
	await expect( save ).toBeDisabled();

	const stored = settings();
	expect( stored.rsvp_emails ).toBe( true );
	expect( stored.recipients ).toBe( 'info@example.org, board@example.org' );
	expect( stored.notify_cancel ).toBe( false );

	await page.reload();
	await expect(
		page.getByRole( 'checkbox', { name: 'Email organizers about RSVPs' } )
	).toBeChecked();
	await expect( page.getByLabel( 'Send to' ) ).toHaveValue(
		'info@example.org, board@example.org'
	);
	const after = await new AxeBuilder( { page } ).withTags( WCAG ).analyze();
	expect( after.violations ).toEqual( [] );
} );

test( 'Sender addresses: disabled without FluentSMTP', async ( { page } ) => {
	tryWp( site, 'plugin', 'deactivate', 'fluent-smtp' );
	await page.goto( screen() );
	const senders = page.getByRole( 'checkbox', {
		name: 'Choose the sender of GatherPress’s emails',
	} );
	await expect( senders ).toBeDisabled();
	await expect(
		page.getByText(
			'Needs FluentSMTP, installed and active on this site.',
			{
				exact: false,
			}
		)
	).toBeVisible();
} );

test( 'Sender addresses: FluentSMTP’s addresses offered and saved', async ( {
	page,
} ) => {
	test.skip(
		null === tryWp( site, 'plugin', 'is-installed', 'fluent-smtp' ),
		'FluentSMTP is not installed.'
	);
	wp( site, 'plugin', 'activate', 'fluent-smtp' );
	// Two connections, as FluentSMTP stores them (the test site is deleted at the end).
	wp(
		site,
		'option',
		'update',
		'fluentmail-settings',
		JSON.stringify( {
			mappings: {
				'rsvp@example.org': 'one',
				'info@example.org': 'two',
			},
			connections: {
				one: {
					title: 'Test one',
					provider_settings: {
						sender_email: 'rsvp@example.org',
						sender_name: 'Bookings',
						provider: 'default',
					},
				},
				two: {
					title: 'Test two',
					provider_settings: {
						sender_email: 'info@example.org',
						sender_name: '',
						provider: 'default',
					},
				},
			},
			misc: { simulate_emails: 'yes' },
		} ),
		'--format=json'
	);
	await page.goto( screen() );
	const senders = page.getByRole( 'checkbox', {
		name: 'Choose the sender of GatherPress’s emails',
	} );
	await expect( senders ).toBeEnabled();
	await senders.check();
	const rsvp = page.getByRole( 'combobox', { name: 'RSVP emails' } );
	const other = page.getByRole( 'combobox', {
		name: 'Other GatherPress emails',
	} );
	await expect( rsvp.locator( 'option' ) ).toHaveText( [
		'Site default sender',
		'info@example.org (Test two)',
		'rsvp@example.org (Test one)',
	] );
	await rsvp.selectOption( 'rsvp@example.org' );
	await other.selectOption( 'info@example.org' );
	await page.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect(
		page.getByText( 'Settings saved.', { exact: true } ).first()
	).toBeVisible();
	const stored = settings();
	expect( stored.senders ).toBe( true );
	expect( stored.rsvp_sender ).toBe( 'rsvp@example.org' );
	expect( stored.other_sender ).toBe( 'info@example.org' );

	// An address FluentSMTP no longer knows: the screen says so.
	wp(
		site,
		'option',
		'patch',
		'delete',
		'fluentmail-settings',
		'mappings',
		'rsvp@example.org'
	);
	await page.reload();
	await expect(
		page
			.locator( `#${ SLUG }-settings` )
			.getByText( 'A chosen sender address is no longer in FluentSMTP.', {
				exact: false,
			} )
	).toBeVisible();
	const axe = await new AxeBuilder( { page } ).withTags( WCAG ).analyze();
	expect( axe.violations ).toEqual( [] );
	wp( site, 'plugin', 'deactivate', 'fluent-smtp' );
} );

test( 'A visitor gets nothing from the REST route', async ( { browser } ) => {
	const visitor = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
		ignoreHTTPSErrors: true,
	} );
	const response = await visitor.request.get(
		`${ site }wp-json/${ SLUG }/v1/settings`
	);
	expect( response.status() ).toBe( 401 );
	await visitor.close();
} );

/**
 * Makes a GatherPress event through WP-CLI: title, start and end (site time), topics, price, organizers.
 *
 * @param {Object} event Event.
 * @return {number} Post ID.
 */
const makeEvent = ( {
	title,
	start,
	end,
	topics = [],
	price = '',
	organizers = [],
} ) => {
	const id = Number(
		wp(
			site,
			'post',
			'create',
			'--post_type=gatherpress_event',
			'--post_status=publish',
			`--post_title=${ title }`,
			'--porcelain'
		)
	);
	wp(
		site,
		'eval',
		`( new \\GatherPress\\Core\\Event\\Event( ${ id } ) )->save_datetimes( array( 'datetime_start' => '${ start }', 'datetime_end' => '${ end }', 'timezone' => wp_timezone_string() ) );`
	);
	if ( topics.length ) {
		wp(
			site,
			'post',
			'term',
			'set',
			String( id ),
			'gatherpress_topic',
			...topics,
			'--by=slug'
		);
	}
	if ( organizers.length ) {
		wp(
			site,
			'post',
			'term',
			'set',
			String( id ),
			'flotille_btg_organizer',
			...organizers,
			'--by=slug'
		);
	}
	if ( price ) {
		wp(
			site,
			'post',
			'meta',
			'update',
			String( id ),
			'flotille_bridge_to_gatherpress_price',
			price
		);
	}
	return id;
};

/**
 * A coming date in this month (so the month's calendar shows it), Y-m-d H:i:s in site time: `days` after today, or
 * today late in the evening near the end of the month.
 *
 * @param {number} days Days after today (1 or 2).
 * @param {string} time H:i.
 * @return {string} Date and time.
 */
const comingThisMonth = ( days, time ) => {
	const now = new Date();
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	const late = now.getDate() + days > 28;
	const day = late ? now.getDate() : now.getDate() + days;
	const at = late ? `${ 21 + days }:${ time.slice( 3 ) }` : time;
	return `${ now.getFullYear() }-${ pad( now.getMonth() + 1 ) }-${ pad( day ) } ${ at }:00`;
};

test( 'Calendar: topic colors, filter and search; event page blocks', async ( {
	page,
} ) => {
	setSettings( {
		price: true,
		past_label: true,
		organizers: true,
		topic_colors: true,
		topic_color_style: 'fill',
		calendar_filter: true,
	} );
	const cinema = wp(
		site,
		'term',
		'create',
		'gatherpress_topic',
		'Cinema',
		'--slug=cinema',
		'--porcelain'
	);
	wp(
		site,
		'term',
		'create',
		'gatherpress_topic',
		'Sailing',
		'--slug=sailing',
		'--porcelain'
	);
	wp(
		site,
		'term',
		'meta',
		'update',
		cinema,
		'flotille_bridge_to_gatherpress_color',
		'#2e7d32'
	);
	const club = wp(
		site,
		'term',
		'create',
		'flotille_btg_organizer',
		'Film Club',
		'--slug=film-club',
		'--porcelain'
	);
	wp(
		site,
		'term',
		'meta',
		'update',
		club,
		'flotille_bridge_to_gatherpress_website',
		'https://films.example.org'
	);
	makeEvent( {
		title: 'Film night',
		start: comingThisMonth( 1, '19:00' ),
		end: comingThisMonth( 1, '19:30' ),
		topics: [ 'cinema' ],
		price: 'CHF 15',
		organizers: [ 'film-club' ],
	} );
	makeEvent( {
		title: 'Regatta',
		start: comingThisMonth( 2, '10:00' ),
		end: comingThisMonth( 2, '10:30' ),
		topics: [ 'sailing' ],
	} );
	makeEvent( {
		title: 'Old film',
		start: '2020-01-10 19:00:00',
		end: '2020-01-10 21:00:00',
		topics: [ 'cinema' ],
	} );

	const content = `<!-- wp:flotille-bridge-to-gatherpress/calendar-filter /-->
<!-- wp:query {"queryId":7,"query":{"perPage":5,"pages":0,"offset":0,"postType":"gatherpress_event","order":"asc","orderBy":"datetime","inherit":false,"gatherpress_event_query":"upcoming","include_unfinished":1},"namespace":"gatherpress-event-query"} -->
<div class="wp-block-query"><!-- wp:gatherpress/calendar --><!-- wp:gatherpress/calendar-week --><!-- wp:gatherpress/calendar-day --><!-- wp:gatherpress/calendar-entries --><!-- wp:post-title {"level":0,"isLink":true} /--><!-- /wp:gatherpress/calendar-entries --><!-- /wp:gatherpress/calendar-day --><!-- /wp:gatherpress/calendar-week --><!-- /wp:gatherpress/calendar --></div>
<!-- /wp:query -->
<!-- wp:query {"queryId":8,"query":{"perPage":10,"pages":0,"offset":0,"postType":"gatherpress_event","order":"asc","orderBy":"title","inherit":false,"gatherpress_event_query":"all"},"namespace":"gatherpress-event-query","className":"fbtg-list"} -->
<div class="wp-block-query fbtg-list"><!-- wp:post-template --><!-- wp:post-title {"level":3} /--><!-- wp:flotille-bridge-to-gatherpress/past-event /--><!-- wp:flotille-bridge-to-gatherpress/event-price {"textBefore":"Price:"} /--><!-- wp:flotille-bridge-to-gatherpress/event-organizers /--><!-- /wp:post-template --></div>
<!-- /wp:query -->`;
	const pageId = wp(
		site,
		'post',
		'create',
		'--post_type=page',
		'--post_status=publish',
		`--post_title=Agenda ${ STAMP }`,
		`--post_content=${ content }`,
		'--porcelain'
	);
	const url = wp( site, 'post', 'url', pageId );

	await page.goto( url );
	const calendar = page.locator( '.wp-block-gatherpress-calendar' );
	const film = calendar.locator(
		'.wp-block-gatherpress-calendar-entries > *',
		{ hasText: 'Film night' }
	);
	await expect( film ).toBeVisible();
	await expect( film ).toHaveCSS( 'background-color', 'rgb(46, 125, 50)' );
	await expect( film ).toHaveCSS( 'color', 'rgb(255, 255, 255)' );
	const regatta = calendar.locator(
		'.wp-block-gatherpress-calendar-entries > *',
		{ hasText: 'Regatta' }
	);
	await expect( regatta ).not.toHaveCSS(
		'background-color',
		'rgb(46, 125, 50)'
	);

	const list = page.locator( '.fbtg-list' );
	const filmItem = list.locator( 'li', { hasText: 'Film night' } );
	await expect( filmItem ).toContainText( 'Price: CHF 15' );
	await expect(
		filmItem.getByRole( 'link', { name: 'Film Club' } )
	).toHaveAttribute( 'href', 'https://films.example.org' );
	await expect( filmItem ).not.toContainText( 'Past event' );
	await expect( list.locator( 'li', { hasText: 'Old film' } ) ).toContainText(
		'Past event'
	);
	await expect(
		list.locator( 'li', { hasText: 'Regatta' } )
	).not.toContainText( 'Price' );
	const axe = await new AxeBuilder( { page } )
		.include( '.wp-block-flotille-bridge-to-gatherpress-calendar-filter' )
		.include( '.fbtg-list' )
		.withTags( WCAG )
		.analyze();
	expect( axe.violations ).toEqual( [] );

	// Filter by topic: the calendar and the list show the cinema events only.
	await page.getByLabel( 'Topic' ).selectOption( 'cinema' );
	await page.getByRole( 'button', { name: 'Show events' } ).click();
	await expect( page ).toHaveURL( /event_topic=cinema/ );
	await expect( calendar ).toContainText( 'Film night' );
	await expect( calendar ).not.toContainText( 'Regatta' );
	await expect( list ).not.toContainText( 'Regatta' );
	await expect( page.getByLabel( 'Topic' ) ).toHaveValue( 'cinema' );

	// Search by word, every topic.
	await page.getByRole( 'link', { name: 'Show all events' } ).click();
	await expect( calendar ).toContainText( 'Regatta' );
	await page.getByLabel( 'Search events' ).fill( 'regatta' );
	await page.getByRole( 'button', { name: 'Show events' } ).click();
	await expect( calendar ).toContainText( 'Regatta' );
	await expect( calendar ).not.toContainText( 'Film night' );
} );

test( 'Event editor: the Price panel saves the price', async ( { page } ) => {
	setSettings( { price: true } );
	const id = makeEvent( {
		title: `Priced ${ STAMP }`,
		start: comingThisMonth( 1, '18:00' ),
		end: comingThisMonth( 1, '18:30' ),
	} );
	await page.goto( `${ site }wp-admin/post.php?post=${ id }&action=edit` );
	// GatherPress offers starter patterns for an empty event; the editor may show its welcome guide.
	for ( const name of [ 'Choose a pattern', /welcome/i ] ) {
		const dialog = page.getByRole( 'dialog', { name } );
		if (
			await dialog.waitFor( { timeout: 5000 } ).then(
				() => true,
				() => false
			)
		) {
			await dialog.getByRole( 'button', { name: 'Close' } ).click();
			await expect( dialog ).toBeHidden();
		}
	}
	const settingsButton = page
		.getByRole( 'button', { name: 'Settings', exact: true } )
		.first();
	if (
		'false' === ( await settingsButton.getAttribute( 'aria-expanded' ) )
	) {
		await settingsButton.click();
	}
	const panel = page.getByRole( 'button', { name: 'Price', exact: true } );
	if ( 'false' === ( await panel.getAttribute( 'aria-expanded' ) ) ) {
		await panel.click();
	}
	await page.getByRole( 'textbox', { name: 'Price' } ).fill( 'Free entry' );
	await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect
		.poll( () =>
			tryWp(
				site,
				'post',
				'meta',
				'get',
				String( id ),
				'flotille_bridge_to_gatherpress_price'
			)
		)
		.toBe( 'Free entry' );
} );

test( 'Term screens: topic color and organizer fields', async ( { page } ) => {
	setSettings( { topic_colors: true, organizers: true } );
	await page.goto(
		`${ site }wp-admin/edit-tags.php?taxonomy=gatherpress_topic&post_type=gatherpress_event`
	);
	await expect( page.getByLabel( 'Calendar color' ) ).toBeVisible();
	await page.goto(
		`${ site }wp-admin/edit-tags.php?taxonomy=flotille_btg_organizer&post_type=gatherpress_event`
	);
	await page
		.getByRole( 'textbox', { name: 'Name' } )
		.fill( `Harbour Office ${ STAMP }` );
	await page.getByLabel( 'Email' ).fill( 'office@example.org' );
	await page.getByLabel( 'Website' ).fill( 'https://office.example.org' );
	await page.getByRole( 'button', { name: 'Add Organizer' } ).click();
	await expect( page.locator( '#the-list' ) ).toContainText(
		`Harbour Office ${ STAMP }`
	);
	const term = wp(
		site,
		'term',
		'list',
		'flotille_btg_organizer',
		`--name=Harbour Office ${ STAMP }`,
		'--field=term_id'
	);
	expect(
		wp(
			site,
			'term',
			'meta',
			'get',
			term,
			'flotille_bridge_to_gatherpress_email'
		)
	).toBe( 'office@example.org' );
	const axe = await new AxeBuilder( { page } )
		.include( '#addtag' )
		.withTags( WCAG )
		.analyze();
	expect( axe.violations ).toEqual( [] );
} );

test( 'MEC import from the settings screen', async ( { page } ) => {
	// MEC's data as MEC stores it (MEC itself is not installed: the importer reads its data directly).
	// Through the importer's own registration of MEC's post type (WP-CLI's post create warns for an unknown type).
	const meta = {
		mec_start_date: '2027-05-02',
		mec_start_time_hour: '8',
		mec_start_time_minutes: '15',
		mec_start_time_ampm: 'PM',
		mec_end_date: '2027-05-02',
		mec_end_time_hour: '10',
		mec_end_time_minutes: '0',
		mec_end_time_ampm: 'PM',
		mec_timezone: 'global',
		mec_cost: 'CHF 20',
	};
	wp(
		site,
		'eval',
		`\\Flotille\\Bridge_To_GatherPress\\Mec_Import::mec_taxonomies(); wp_insert_post( array( 'post_type' => 'mec-events', 'post_status' => 'publish', 'post_title' => 'From MEC ${ STAMP }', 'post_content' => '<p>Imported text.</p>', 'meta_input' => json_decode( '${ JSON.stringify( meta ) }', true ) ) );`
	);
	setSettings( { mec_import: true } );
	await page.goto( screen() );
	await expect(
		page.getByText( 'Found: 1 events (0 imported before)' )
	).toBeVisible();
	await page.getByRole( 'button', { name: 'Import', exact: true } ).click();
	await expect(
		page
			.locator( `#${ SLUG }-settings` )
			.getByText( 'Import finished: 1 created' )
	).toBeVisible();
	await expect(
		page.getByText( 'Found: 1 events (1 imported before)' )
	).toBeVisible();
	const imported = wp(
		site,
		'post',
		'list',
		'--post_type=gatherpress_event',
		`--title=From MEC ${ STAMP }`,
		'--field=ID'
	);
	expect(
		wp(
			site,
			'post',
			'meta',
			'get',
			imported,
			'flotille_bridge_to_gatherpress_price'
		)
	).toBe( 'CHF 20' );
	expect(
		wp(
			site,
			'post',
			'meta',
			'get',
			imported,
			'gatherpress_datetime_start'
		)
	).toBe( '2027-05-02 20:15:00' );
	const axe = await new AxeBuilder( { page } )
		.include( `#${ SLUG }-settings` )
		.withTags( WCAG )
		.analyze();
	expect( axe.violations ).toEqual( [] );
} );

test( 'The four blocks load in the editor', async ( { page } ) => {
	setSettings( {
		price: true,
		past_label: true,
		organizers: true,
		calendar_filter: true,
	} );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( `${ site }wp-admin/post-new.php?post_type=page` );
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/block-editor' )
	);
	const dialog = page.getByRole( 'dialog', { name: /welcome|pattern/i } );
	if (
		await dialog.waitFor( { timeout: 5000 } ).then(
			() => true,
			() => false
		)
	) {
		await dialog.getByRole( 'button', { name: 'Close' } ).click();
	}
	const names = [
		'flotille-bridge-to-gatherpress/calendar-filter',
		'flotille-bridge-to-gatherpress/event-price',
		'flotille-bridge-to-gatherpress/past-event',
		'flotille-bridge-to-gatherpress/event-organizers',
	];
	const inserted = await page.evaluate( ( blockNames ) => {
		const { createBlock, getBlockType } = window.wp.blocks;
		const known = blockNames.filter( ( name ) => getBlockType( name ) );
		window.wp.data
			.dispatch( 'core/block-editor' )
			.insertBlocks( known.map( ( name ) => createBlock( name ) ) );
		return known.length;
	}, names );
	expect( inserted ).toBe( 4 );
	const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
	await expect(
		canvas.getByRole( 'button', { name: 'Show events' } )
	).toBeVisible();
	await expect( canvas.getByText( 'Event price' ) ).toBeVisible();
	await expect( canvas.getByText( 'Event organizers' ) ).toBeVisible();
	await expect(
		canvas.getByText( 'This block has encountered an error' )
	).toHaveCount( 0 );
	expect( errors ).toEqual( [] );
} );
