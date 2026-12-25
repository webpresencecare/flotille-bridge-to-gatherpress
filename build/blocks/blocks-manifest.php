<?php defined( 'ABSPATH' ) || exit;
// This file is generated. Do not modify it manually.
return array(
	'calendar-filter' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-bridge-to-gatherpress/calendar-filter',
		'version' => '0.2.0',
		'title' => 'Calendar Filter',
		'category' => 'gatherpress',
		'description' => 'A topic dropdown and a search field for visitors. The GatherPress calendars and event lists of the page then show only the matching events.',
		'keywords' => array(
			'filter',
			'search',
			'topic',
			'calendar',
			'events'
		),
		'textdomain' => 'flotille-bridge-to-gatherpress',
		'attributes' => array(
			'showTopics' => array(
				'type' => 'boolean',
				'default' => true
			),
			'showSearch' => array(
				'type' => 'boolean',
				'default' => true
			)
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'blockGap' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'interactivity' => false
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php'
	),
	'event-organizers' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-bridge-to-gatherpress/event-organizers',
		'version' => '0.2.0',
		'title' => 'Event Organizers',
		'category' => 'gatherpress',
		'description' => 'The event\'s organizers, each linked to their website, with their email and phone when chosen. Shows nothing when the event has none.',
		'keywords' => array(
			'organizer',
			'organiser',
			'host',
			'contact'
		),
		'textdomain' => 'flotille-bridge-to-gatherpress',
		'attributes' => array(
			'showEmail' => array(
				'type' => 'boolean',
				'default' => false
			),
			'showPhone' => array(
				'type' => 'boolean',
				'default' => false
			)
		),
		'usesContext' => array(
			'postId',
			'postType'
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'interactivity' => false
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php'
	),
	'event-price' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-bridge-to-gatherpress/event-price',
		'version' => '0.2.0',
		'title' => 'Event Price',
		'category' => 'gatherpress',
		'description' => 'The event\'s price, from the Price panel of the event. Shows nothing when the event has no price.',
		'keywords' => array(
			'price',
			'cost',
			'fee',
			'tarif'
		),
		'textdomain' => 'flotille-bridge-to-gatherpress',
		'attributes' => array(
			'textBefore' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'usesContext' => array(
			'postId',
			'postType'
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => false
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'interactivity' => false
		),
		'editorScript' => 'file:./index.js',
		'render' => 'file:./render.php'
	),
	'past-event' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'flotille-bridge-to-gatherpress/past-event',
		'version' => '0.2.0',
		'title' => 'Past Event Label',
		'category' => 'gatherpress',
		'description' => 'A label shown only once the event has ended, on its page and in lists.',
		'keywords' => array(
			'past',
			'ended',
			'expired',
			'over'
		),
		'textdomain' => 'flotille-bridge-to-gatherpress',
		'attributes' => array(
			'label' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'usesContext' => array(
			'postId',
			'postType'
		),
		'supports' => array(
			'html' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => false
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true
			),
			'interactivity' => false
		),
		'editorScript' => 'file:./index.js',
		'style' => 'file:./style-index.css',
		'render' => 'file:./render.php'
	)
);
