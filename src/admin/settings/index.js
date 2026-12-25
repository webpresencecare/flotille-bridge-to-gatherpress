/**
 * The settings screen: one card per feature (RSVP emails, sender addresses) and one for uninstalling, each a
 * DataForm on the same values, with one Save button; reading and saving through the plugin's REST route. The
 * result is announced to screen readers.
 *
 * The sender addresses come from FluentSMTP (the route lists them); without FluentSMTP active, that switch is
 * disabled and says why.
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	ProgressBar,
	Spinner,
} from '@wordpress/components';
import { DataForm, useFormValidity } from '@wordpress/dataviews/wp';
import { createRoot, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import './settings.scss';

const PATH = '/flotille-bridge-to-gatherpress/v1/settings';
const IMPORT_PATH = '/flotille-bridge-to-gatherpress/v1/mec-import';
const KEYS = [
	'rsvp_emails',
	'recipients',
	'notify_new',
	'notify_change',
	'notify_cancel',
	'senders',
	'rsvp_sender',
	'other_sender',
	'price',
	'past_label',
	'organizers',
	'calendar_filter',
	'topic_colors',
	'topic_color_style',
	'mec_import',
	'delete_data',
];

/**
 * The addresses typed in the recipients field.
 *
 * @param {string} value Field value.
 * @return {string[]} Addresses.
 */
const addresses = ( value ) =>
	value.split( /[\s,;]+/ ).filter( ( part ) => '' !== part );

/**
 * A message when the recipients are not valid, otherwise null.
 *
 * @param {Object} item Values (their `context` says the most recipients allowed).
 * @return {?string} Message.
 */
function recipientsProblem( item ) {
	const recipientsMax = item.context.recipients_max;
	const list = addresses( item.recipients );
	const wrong = list.find(
		( address ) => ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( address )
	);
	if ( wrong ) {
		return sprintf(
			/* translators: %s: what was typed. */
			__(
				'This is not an email address: %s',
				'flotille-bridge-to-gatherpress'
			),
			wrong
		);
	}
	if ( list.length > recipientsMax ) {
		return sprintf(
			/* translators: %d: most addresses allowed. */
			__( 'At most %d addresses.', 'flotille-bridge-to-gatherpress' ),
			recipientsMax
		);
	}
	return null;
}

/**
 * The fields, for what the route said about FluentSMTP and the site.
 *
 * @param {Object} context The route's `context`.
 * @param {Object} saved   The saved values.
 * @return {Object[]} Fields.
 */
function fields( context, saved ) {
	const options = [
		{
			value: '',
			label: __(
				'Site default sender',
				'flotille-bridge-to-gatherpress'
			),
		},
		...context.senders.map( ( sender ) => ( {
			value: sender.address,
			label: sender.connection
				? sprintf(
						/* translators: 1: email address, 2: FluentSMTP connection. */
						__( '%1$s (%2$s)', 'flotille-bridge-to-gatherpress' ),
						sender.address,
						sender.connection
					)
				: sender.address,
		} ) ),
	];
	// A saved address FluentSMTP no longer knows stays visible, so it can be seen and changed.
	for ( const key of [ 'rsvp_sender', 'other_sender' ] ) {
		const address = saved[ key ];
		if (
			address &&
			! options.some( ( option ) => option.value === address )
		) {
			options.push( {
				value: address,
				label: sprintf(
					/* translators: %s: email address. */
					__(
						'%s (not in FluentSMTP: not used)',
						'flotille-bridge-to-gatherpress'
					),
					address
				),
			} );
		}
	}
	const sendersOn = ( item ) => item.senders;
	return [
		{
			id: 'rsvp_emails',
			type: 'boolean',
			Edit: 'toggle',
			label: __(
				'Email organizers about RSVPs',
				'flotille-bridge-to-gatherpress'
			),
			description: __(
				'An email when someone answers an event’s RSVP, changes the answer or the number of guests, or cancels. Sent once the person has confirmed their answer, in the site’s language, with the event’s totals. Changes made by organizers (on the dashboard, or to someone else’s RSVP from the event editor) send nothing.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'recipients',
			type: 'text',
			Edit: { control: 'textarea', rows: 2 },
			label: __( 'Send to', 'flotille-bridge-to-gatherpress' ),
			description: sprintf(
				/* translators: 1: most addresses allowed, 2: the site's administration email address. */
				__(
					'Up to %1$d addresses, separated by commas or new lines. Empty: the site’s administration email address, %2$s.',
					'flotille-bridge-to-gatherpress'
				),
				context.recipients_max,
				context.admin_email
			),
			placeholder: context.admin_email,
			isVisible: ( item ) => item.rsvp_emails,
			isValid: { custom: recipientsProblem },
		},
		{
			id: 'notify_new',
			type: 'boolean',
			Edit: 'checkbox',
			label: __( 'New answers', 'flotille-bridge-to-gatherpress' ),
			isVisible: ( item ) => item.rsvp_emails,
		},
		{
			id: 'notify_change',
			type: 'boolean',
			Edit: 'checkbox',
			label: __(
				'Changed answers and guest numbers',
				'flotille-bridge-to-gatherpress'
			),
			isVisible: ( item ) => item.rsvp_emails,
		},
		{
			id: 'notify_cancel',
			type: 'boolean',
			Edit: 'checkbox',
			label: __( 'Cancellations', 'flotille-bridge-to-gatherpress' ),
			isVisible: ( item ) => item.rsvp_emails,
		},
		{
			id: 'senders',
			type: 'boolean',
			Edit: 'toggle',
			label: __(
				'Choose the sender of GatherPress’s emails',
				'flotille-bridge-to-gatherpress'
			),
			description: context.fluent_smtp
				? __(
						'GatherPress’s emails go out from addresses of FluentSMTP, so FluentSMTP sends each through its connection. The site’s other emails keep their sender.',
						'flotille-bridge-to-gatherpress'
					)
				: __(
						'Needs FluentSMTP, installed and active on this site. Until then, GatherPress’s emails go out from the site’s default sender.',
						'flotille-bridge-to-gatherpress'
					),
			isDisabled: ! context.fluent_smtp,
		},
		{
			id: 'rsvp_sender',
			type: 'text',
			Edit: 'select',
			label: __( 'RSVP emails', 'flotille-bridge-to-gatherpress' ),
			description: __(
				'Confirmation links sent to people who answer, and the emails to organizers above.',
				'flotille-bridge-to-gatherpress'
			),
			elements: options,
			isVisible: sendersOn,
			isDisabled: ! context.fluent_smtp,
		},
		{
			id: 'other_sender',
			type: 'text',
			Edit: 'select',
			label: __(
				'Other GatherPress emails',
				'flotille-bridge-to-gatherpress'
			),
			description: __(
				'Event updates, reminders and messages to members.',
				'flotille-bridge-to-gatherpress'
			),
			elements: options,
			isVisible: sendersOn,
			isDisabled: ! context.fluent_smtp,
		},
		{
			id: 'price',
			type: 'boolean',
			Edit: 'toggle',
			label: __( 'Price', 'flotille-bridge-to-gatherpress' ),
			description: __(
				'A Price panel in the event editor’s sidebar, and the Event Price block to show it.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'past_label',
			type: 'boolean',
			Edit: 'toggle',
			label: __( 'Past event label', 'flotille-bridge-to-gatherpress' ),
			description: __(
				'The Past Event Label block, shown only once an event has ended, on its page and in lists.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'organizers',
			type: 'boolean',
			Edit: 'toggle',
			label: __( 'Organizers', 'flotille-bridge-to-gatherpress' ),
			description: __(
				'Organizers with email, phone and website (Events, Organizers), chosen in the event editor, and the Event Organizers block.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'calendar_filter',
			type: 'boolean',
			Edit: 'toggle',
			label: __( 'Filter and search', 'flotille-bridge-to-gatherpress' ),
			description: __(
				'The Calendar Filter block: a topic dropdown and a search field for visitors, above GatherPress’s calendar or event lists.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'topic_colors',
			type: 'boolean',
			Edit: 'toggle',
			label: __( 'Topic colors', 'flotille-bridge-to-gatherpress' ),
			description: __(
				'A color for each topic (Events, Topics), shown on its events in GatherPress’s calendar.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'topic_color_style',
			type: 'text',
			Edit: 'radio',
			label: __( 'Show the color as', 'flotille-bridge-to-gatherpress' ),
			elements: [
				{
					value: 'bar',
					label: __(
						'A bar at the start of each event',
						'flotille-bridge-to-gatherpress'
					),
				},
				{
					value: 'fill',
					label: __(
						'The event’s background (black or white text, whichever reads better)',
						'flotille-bridge-to-gatherpress'
					),
				},
			],
			isVisible: ( item ) => item.topic_colors,
		},
		{
			id: 'mec_import',
			type: 'boolean',
			Edit: 'toggle',
			label: __(
				'Import from Modern Events Calendar',
				'flotille-bridge-to-gatherpress'
			),
			description: __(
				'Makes GatherPress events, topics, venues and organizers from the Modern Events Calendar (MEC) data of this site. MEC’s data is not changed; running it again updates instead of making copies.',
				'flotille-bridge-to-gatherpress'
			),
		},
		{
			id: 'delete_data',
			type: 'boolean',
			Edit: 'toggle',
			label: __(
				'Delete data on uninstall',
				'flotille-bridge-to-gatherpress'
			),
			description: __(
				'When the plugin is deleted, also delete its settings, prices, organizers, topic colors and notes. GatherPress’s events, topics and venues stay. Off: everything stays.',
				'flotille-bridge-to-gatherpress'
			),
		},
	];
}

const CARDS = [
	{
		title: __( 'RSVP emails', 'flotille-bridge-to-gatherpress' ),
		fields: [
			'rsvp_emails',
			'recipients',
			'notify_new',
			'notify_change',
			'notify_cancel',
		],
	},
	{
		title: __( 'Sender addresses', 'flotille-bridge-to-gatherpress' ),
		fields: [ 'senders', 'rsvp_sender', 'other_sender' ],
	},
	{
		title: __( 'Event page', 'flotille-bridge-to-gatherpress' ),
		fields: [ 'price', 'past_label', 'organizers' ],
	},
	{
		title: __( 'Calendar', 'flotille-bridge-to-gatherpress' ),
		fields: [ 'calendar_filter', 'topic_colors', 'topic_color_style' ],
	},
	{
		title: __( 'Import', 'flotille-bridge-to-gatherpress' ),
		fields: [ 'mec_import' ],
		importer: true,
	},
	{
		title: __( 'Uninstall', 'flotille-bridge-to-gatherpress' ),
		fields: [ 'delete_data' ],
	},
];

// Each card's form, and one with every field for the validity, made once.
for ( const card of CARDS ) {
	card.form = { layout: { type: 'regular' }, fields: card.fields };
}
const ALL_FORM = { layout: { type: 'regular' }, fields: KEYS };

/**
 * The MEC import (once the switch is saved on): what would be imported, then the import in batches, with its
 * progress and result.
 *
 * @param {Object}                                    props        Props.
 * @param {(status: string, message: string) => void} props.notify Shows and announces a message.
 * @return {Element} Panel.
 */
function MecImport( { notify } ) {
	const [ summary, setSummary ] = useState( null );
	const [ progress, setProgress ] = useState( null );
	const [ result, setResult ] = useState( null );

	// Counted up to read the summary again.
	const [ reads, setReads ] = useState( 0 );
	const check = () => setReads( ( count ) => count + 1 );
	useEffect( () => {
		apiFetch( { path: IMPORT_PATH } )
			.then( setSummary )
			.catch( ( error ) => notify( 'error', error.message ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- notify is made again each render; reads decides.
	}, [ reads ] );

	if ( ! summary ) {
		return <Spinner />;
	}
	if ( 0 === summary.events ) {
		return (
			<p>
				{ __(
					'No Modern Events Calendar events were found on this site.',
					'flotille-bridge-to-gatherpress'
				) }
			</p>
		);
	}

	const run = async () => {
		const total = { created: 0, updated: 0, kept: 0, errors: [] };
		let offset = 0;
		let done = false;
		setResult( null );
		setProgress( 0 );
		try {
			while ( ! done ) {
				const batch = await apiFetch( {
					path: IMPORT_PATH,
					method: 'POST',
					data: { offset },
				} );
				total.created += batch.created;
				total.updated += batch.updated;
				total.kept += batch.kept;
				total.errors.push( ...batch.errors );
				offset = batch.offset;
				done = batch.done || 0 === batch.total;
				setProgress(
					batch.total ? ( 100 * offset ) / batch.total : 100
				);
			}
			setResult( total );
			notify(
				total.errors.length ? 'warning' : 'success',
				sprintf(
					/* translators: 1: events created, 2: events updated, 3: events kept as they are. */
					__(
						'Import finished: %1$d created, %2$d updated, %3$d kept as they were changed in WordPress.',
						'flotille-bridge-to-gatherpress'
					),
					total.created,
					total.updated,
					total.kept
				)
			);
		} catch ( error ) {
			notify( 'error', error.message );
		}
		setProgress( null );
		check();
	};

	return (
		<div className="flotille-bridge-to-gatherpress-settings-import">
			<p>
				{ sprintf(
					/* translators: 1: number of events, 2: events imported before, 3: categories, 4: locations, 5: organizers. */
					__(
						'Found: %1$d events (%2$d imported before), using %3$d categories, %4$d locations and %5$d organizers.',
						'flotille-bridge-to-gatherpress'
					),
					summary.events,
					summary.imported,
					summary.topics,
					summary.venues,
					summary.organizers
				) }
			</p>
			{ summary.repeating > 0 && (
				<p>
					{ sprintf(
						/* translators: %d: number of repeating events. */
						__(
							'%d repeating events: only their first date is imported.',
							'flotille-bridge-to-gatherpress'
						),
						summary.repeating
					) }
				</p>
			) }
			{ summary.organizers > 0 && ! summary.organizers_on && (
				<p>
					{ __(
						'Organizers is off (Event page, above): organizers are not imported.',
						'flotille-bridge-to-gatherpress'
					) }
				</p>
			) }
			{ null !== progress ? (
				<ProgressBar
					value={ progress }
					aria-label={ __(
						'Import progress',
						'flotille-bridge-to-gatherpress'
					) }
				/>
			) : (
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ run }
				>
					{ summary.imported
						? __( 'Import again', 'flotille-bridge-to-gatherpress' )
						: __( 'Import', 'flotille-bridge-to-gatherpress' ) }
				</Button>
			) }
			{ result?.errors.length > 0 && (
				<ul className="flotille-bridge-to-gatherpress-settings-error">
					{ result.errors.map( ( error ) => (
						<li key={ error }>{ error }</li>
					) ) }
				</ul>
			) }
		</div>
	);
}

function App() {
	const [ saved, setSaved ] = useState( null );
	const [ data, setData ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const notify = ( status, message ) => {
		setNotice( { status, message } );
		speak( message, 'error' === status ? 'assertive' : 'polite' );
	};

	const load = ( values ) => {
		setSaved( values );
		setData( values );
	};

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( load )
			.catch( ( error ) => notify( 'error', error.message ) );
	}, [] );

	// Built once per load: DataForm makes a new control whenever the fields change, and a new control loses the focus.
	const all = useMemo(
		() => ( saved ? fields( saved.context, saved ) : [] ),
		[ saved ]
	);
	// Shown on each field (after it was left, as DataForm does).
	const { validity } = useFormValidity( data || {}, all, ALL_FORM );

	if ( ! data ) {
		return notice ? (
			<Notice status="error" isDismissible={ false }>
				{ notice.message }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const changed = KEYS.some( ( key ) => data[ key ] !== saved[ key ] );
	const problem = data.rsvp_emails ? recipientsProblem( data ) : null;
	const valid = null === problem;
	const known = ( address ) =>
		'' === address ||
		saved.context.senders.some( ( sender ) => sender.address === address );
	const unknown =
		saved.senders &&
		saved.context.fluent_smtp &&
		! ( known( saved.rsvp_sender ) && known( saved.other_sender ) );

	const save = async () => {
		setBusy( true );
		try {
			load(
				await apiFetch( {
					path: PATH,
					method: 'POST',
					data: Object.fromEntries(
						KEYS.map( ( key ) => [ key, data[ key ] ] )
					),
				} )
			);
			notify(
				'success',
				__( 'Settings saved.', 'flotille-bridge-to-gatherpress' )
			);
		} catch ( error ) {
			notify( 'error', error.message );
		}
		setBusy( false );
	};

	return (
		<div className="flotille-bridge-to-gatherpress-settings">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			{ unknown && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'A chosen sender address is no longer in FluentSMTP. Those emails go out from the site’s default sender until you choose another address.',
						'flotille-bridge-to-gatherpress'
					) }
				</Notice>
			) }
			{ CARDS.map( ( card ) => (
				<Card key={ card.title }>
					<CardHeader>
						<h2>{ card.title }</h2>
					</CardHeader>
					<CardBody>
						<DataForm
							data={ data }
							fields={ all }
							validity={ validity }
							form={ card.form }
							onChange={ ( edits ) =>
								setData( ( current ) => ( {
									...current,
									...edits,
								} ) )
							}
						/>
						{ card.importer && saved.mec_import && (
							<MecImport notify={ notify } />
						) }
						{ problem && card.fields.includes( 'recipients' ) && (
							<p
								className="flotille-bridge-to-gatherpress-settings-error"
								role="alert"
							>
								{ problem }
							</p>
						) }
					</CardBody>
				</Card>
			) ) }
			<div className="flotille-bridge-to-gatherpress-settings-actions">
				<Button
					__next40pxDefaultSize
					variant="primary"
					isBusy={ busy }
					disabled={ ! changed || ! valid || busy }
					accessibleWhenDisabled
					onClick={ save }
				>
					{ __( 'Save changes', 'flotille-bridge-to-gatherpress' ) }
				</Button>
			</div>
		</div>
	);
}

const root = document.getElementById(
	'flotille-bridge-to-gatherpress-settings'
);
if ( root ) {
	createRoot( root ).render( <App /> );
}
