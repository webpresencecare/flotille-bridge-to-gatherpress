# Flotille Bridge to GatherPress - Integrations for GatherPress

Additions for GatherPress, each one switched on or off: RSVP emails to organizers, sender addresses from FluentSMTP, an event price, a past event label, organizers, topic colors and a filter for the calendar, and an import from Modern Events Calendar.

Needs GatherPress. FluentSMTP is optional: only the sender addresses use it. Works site by site: on a single site, on some sites of a network, or on every site; each site has its own settings (Settings, Flotille Bridge to GatherPress, for its administrators). Every feature is off until switched on.

## What it does

- **RSVP emails** (`rsvp_emails`): GatherPress sends organizers nothing when someone answers. This sends the chosen addresses (up to 10; none chosen: the site's administration email address) an email when someone answers an event's RSVP, changes the answer or the number of guests, or cancels; each kind can be switched off.
  - Sent once the answer counts: GatherPress keeps an answer made with an email address pending until its confirmation link is opened.
  - As plain text: the event and its date, the person's name and email address (Reply-To is their address, so a reply reaches them), the answer and guests now and before, the event's totals (attending, guests included, and the waiting list), and links to the event and its RSVPs screen.
  - Sent at the end of the visit that made the change, so a page cache cannot hold it back (WP-Cron, which cached pages never start, is only the backup). Several changes in a row send one email, and a change back to what the last email said sends none.
  - Once: when the visit and its WP-Cron backup report the same thing at the same moment, only one of them sends. For a change, the note of what was reported is replaced in one database query that names the note it replaces; for an RSVP that went, a token is taken in one query. One gap is left: for an RSVP's very first email, WordPress checks and writes the note in two queries, so two requests in the same instant could both send.
  - Not too many: at most 3 emails within 10 minutes about one person's answers for one event, whatever the kind of email, and also when the person takes the answer back and answers again (each time a new RSVP for GatherPress). What comes after is not sent. When the 10 minutes are over, one email says where things stand (through WP-Cron, so behind a page cache it can come later): the person's RSVP as it is then, compared with what its last email said, or a cancellation when the person has no RSVP any more and the last email said they come; nothing when nothing changed. Other people's answers, and the same person's for another event, are not held back. An RSVP without an email address (GatherPress allows other ways to say who answers) gets no such later email: what is over the limit is dropped.
  - In the site's language (its General setting), also when the visitor uses the site in another language.
  - Taking the answer back (GatherPress moves the RSVP to the trash) or deleting an RSVP reports a cancellation. Changes made by organizers send nothing (on the dashboard's screens, or to someone else's RSVP from the event editor, which GatherPress allows to whoever can edit the event): whoever makes them already knows.
- **Sender addresses** (`senders`, only while FluentSMTP is active on the site): GatherPress's emails go out from addresses of FluentSMTP, so FluentSMTP sends each through its own connection.
  - **RSVP emails**: GatherPress's confirmation links to people who answer, and the RSVP emails above.
  - **Other GatherPress emails**: event updates, reminders and messages to members.
  - The screen lists FluentSMTP's sender addresses (each connection's, and the other addresses mapped to it). "Site default sender" leaves an email as it is. The sender name is the connection's, or the site's name.
  - The site's other emails keep their sender. Without FluentSMTP active the switch is disabled and nothing changes; an address FluentSMTP no longer knows is not used, and the screen says so.
  - Not with MailPoet as the site's mailer: it uses its own sender for every email.
- **Price** (`price`): a Price panel in the event editor's sidebar (free text, for example "CHF 25, members 15"), saved in the post meta `flotille_bridge_to_gatherpress_price`, and the **Event Price** block (`flotille-bridge-to-gatherpress/event-price`): optional text before it, nothing for an event without a price. The meta is in the REST API, so core's block bindings work with it too.
- **Past event label** (`past_label`): the **Past Event Label** block (`flotille-bridge-to-gatherpress/past-event`, text editable, "Past event" by default) shows only once GatherPress says the event has ended, on its page and in Query Loops; past events also get the post class `flotille-past-event`.
- **Organizers** (`organizers`): a taxonomy of organizers on events (`flotille_btg_organizer`: Events, Organizers, and a panel in the event editor; no public archive) with email, phone and website fields, and the **Event Organizers** block (`flotille-bridge-to-gatherpress/event-organizers`): each name linked to its website, email and phone when chosen.
- **Topic colors** (`topic_colors`): a color field on GatherPress's topics; the events of GatherPress's calendar show their topic's color as a bar at their start, or as their background with black or white text (whichever reads better). Each event gets the post classes `flotille-topic-<term ID>`; with several colored topics the first one counts.
- **Filter and search** (`calendar_filter`): the **Calendar Filter** block (`flotille-bridge-to-gatherpress/calendar-filter`), a topic dropdown (topics with events) and a search field for visitors. A plain form, no script: the choice goes in the address (`event_topic`, `event_search`), and every Query Loop of GatherPress events on the page, the calendar included, shows only matching events. A topic set in a block's own settings still applies.
- **Import from Modern Events Calendar** (`mec_import`): from MEC's data on the same site (MEC active or not; its data is never changed):
  - events (title, text with MEC's "more info" link, excerpt, slug, status, author, date, featured image, start and end with am/pm and all-day events, MEC's time zone or the site's, price); repeating MEC events get their first date only (the screen counts them);
  - categories to topics (an existing topic with the same slug is used; a new topic gets the most common color of its MEC events), locations to GatherPress venues (address, coordinates, phone, website), organizers to organizers (when that feature is on);
  - from the settings screen (a count first, then the import in batches of 10 events, with its progress) or `wp flotille-bridge-to-gatherpress mec-import [--run]`;
  - runs again safely: everything made carries the MEC ID, so a second run updates instead of making copies, and leaves alone an event changed in WordPress since its import.
- **Privacy**: a paragraph for the privacy policy guide.
- **Uninstall**: keeps everything unless "Delete data on uninstall" is on (each site decides for itself): then the settings, prices, organizers, topic colors, the import's markers and the RSVP notes go. GatherPress's events, topics, venues and RSVPs stay, imported ones too.
- **Updates** from the plugin's GitHub releases, until it is on wordpress.org (`includes/class-updater.php`: only its own public repository, the zip's size and sha256 checked against the release, git working copies never updated). A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case.

## How it works with GatherPress

GatherPress has no hooks for these yet, so the plugin follows WordPress's own:

- RSVPs are comments of type `gatherpress_rsvp`; their answer is a term of `_gatherpress_rsvp_status`, their guests the comment meta `gatherpress_rsvp_guests`. The plugin watches `set_object_terms`, `transition_comment_status`, the comment meta actions and `delete_comment`, and reads the totals with GatherPress's `Rsvp::responses()`.
- The calendar is a Query Loop: GatherPress builds its query through core's `query_loop_block_query_vars`, which the Calendar Filter narrows after GatherPress. Calendar entries carry the event's post classes, which the topic colors use.
- Every email GatherPress sends passes its `gatherpress_email_recipient_consent` filter (with the email's context and recipient) just before `wp_mail()`. The plugin notes the context there, and gives the next `wp_mail()` to that recipient its From address (`wp_mail` filter).

A test checks these names against GatherPress's own constants. Tested with GatherPress 0.37.3 (`bin/get-gatherpress.sh` downloads that version for the tests, which print the version they loaded).

What the plugin asks GatherPress's own classes (an event's totals, whether it has ended, its date as GatherPress shows it) is asked with care: if GatherPress answers with an error, after an update that renamed a method for example, the email goes out without the totals and the date, the Past Event Label shows nothing, and GatherPress is not asked again in that request, instead of a fatal error in the page or at the end of the request. The error is written to PHP's error log once per request (WordPress's `debug.log` when it is on), also on a live site.

## Data model

| Kind | Name | Notes |
|---|---|---|
| Option (each site) | `flotille_bridge_to_gatherpress_settings` | `rsvp_emails`, `notify_new`, `notify_change`, `notify_cancel`, `senders`, `price`, `past_label`, `organizers`, `topic_colors`, `calendar_filter`, `mec_import`, `delete_data` (bool); `topic_color_style` (`bar` or `fill`); `recipients` (addresses separated by ", ", at most 10); `rsvp_sender`, `other_sender` (an address, empty for the site default). Autoloaded. |
| Post meta (events) | `flotille_bridge_to_gatherpress_price` | The price, free text, at most 200 characters, `show_in_rest`. |
| Taxonomy | `flotille_btg_organizer` | Organizers of events: not public, `show_in_rest`; term meta `flotille_bridge_to_gatherpress_email`, `_phone`, `_website` (`show_in_rest`). |
| Term meta (topics) | `flotille_bridge_to_gatherpress_color` | `#rrggbb`, `show_in_rest`. |
| Post and term meta | `_flotille_bridge_to_gatherpress_mec_id`, `_flotille_bridge_to_gatherpress_mec_synced` | On what the MEC import made: the MEC ID; on events, their modification time right after the import. |
| Blocks | `flotille-bridge-to-gatherpress/event-price`, `/past-event`, `/event-organizers`, `/calendar-filter` | Dynamic (PHP render); each registered only while its feature is on. Attributes: `textBefore`; `label`; `showEmail`, `showPhone`; `showTopics`, `showSearch`. |
| Address parameters | `event_topic`, `event_search` | The Calendar Filter's choice. |
| Comment meta (RSVPs) | `_flotille_bridge_to_gatherpress_notified` | What the last email said: `<answer>\|<guests>`. |
| WP-Cron events | `flotille_bridge_to_gatherpress_rsvp_email` (an RSVP's ID), `flotille_bridge_to_gatherpress_rsvp_removed` (an RSVP that went: its ID, event, name, email address, answer, guests), `flotille_bridge_to_gatherpress_rsvp_summary` (event, email address) | The first two are the backup: taken away when the email went out at the end of the request. The third says where things stand after too many emails, at most 10 minutes later. |
| REST | `flotille-bridge-to-gatherpress/v1/settings`, `flotille-bridge-to-gatherpress/v1/mec-import` | GET and POST, for the site's administrators (`manage_options`); the settings answer adds `context` (whether FluentSMTP is active, its sender addresses, the administration email address, the most recipients). The import: GET a count, POST a batch (`offset`); refused while the feature is off. Declared through `Routes`. |
| Transients | `flotille_bridge_to_gatherpress_rsvp_<hash of event and email address>`, `flotille_bridge_to_gatherpress_removed_<RSVP ID>` | The emails sent lately about one person's answers for one event (when they began, how many, the person's name, what the last one said), 20 minutes; an RSVP that went, until its cancellation is sent (a day at most). |
| Site transient | `flotille_bridge_to_gatherpress_release` | The latest GitHub release, 12 hours (1 hour when none was usable). |
| Script handles | `flotille-bridge-to-gatherpress-settings`, `flotille-bridge-to-gatherpress-editor` (the Price panel, on events) | From `build/admin`; the blocks' own from `build/blocks`. |
| Style handle | `flotille-bridge-to-gatherpress-topic-colors` | Inline CSS of the topic colors (site and editor). |

Read from other plugins, never written: FluentSMTP's `fluentmail-settings` (through its `fluentMailGetSettings()`), GatherPress's RSVPs, and MEC's events (`mec-events`, `mec_*` meta), categories, locations and organizers. Written in GatherPress's own way: events (with `Event::save_datetimes()`), topics, venues (meta `gatherpress_address`, `_latitude`, `_longitude`, `_phone`, `_website`; GatherPress makes their hidden term).

## Privacy

The RSVP emails send a person's name, email address, answer and number of guests to the site's chosen addresses. The plugin keeps no personal data of its own for long: its note on an RSVP holds the answer and guest count; a deleted RSVP's name and email address wait in WP-Cron only until its email is sent; to limit the emails, the person's name and last answer are kept for 20 minutes under a hash of the event and their email address, and after too many emails their address waits in WP-Cron for at most 10 minutes. Organizers' email addresses and phone numbers are site content, entered on the dashboard, and shown only where an Event Organizers block is set to show them. The Calendar Filter keeps nothing: the visitor's choice is in the address only. No cookies. Requests to other sites: see Outside services.

## Outside services

- **GitHub** (`api.github.com` and its download host): the server checks the plugin's releases for updates, about twice a day, and downloads a release when you update. No site or visitor data is sent.

## Security conventions

Every way into the plugin goes through one class, and one test calls each of them as someone who should not get in.

- **`includes/class-routes.php`**: every REST route is declared with `Routes::rest()` and a named policy: `manage_site`, `manage_network`, `edit_item` (with the post type) or `public` (with a reason in words). An optional `refine` check can only refuse more. A route without a known policy, a public one without a reason, or one with its own `permission_callback` is not registered, and WordPress reports it (shown with `WP_DEBUG`); a route of the namespace registered with `register_rest_route()` directly is removed. Admin-ajax: avoid it; if needed, `Routes::ajax()` registers an action for logged-in users with its capability and nonce, never for visitors.
- **`tests/phpunit/RouteSecurityTest.php`** (`@group security`): lists every route of the namespace and every admin-ajax action of the plugin's code, calls each as a visitor, a subscriber and an administrator of another site, and expects 401 or 403. New routes are covered without changing the test.
- **`SECURITY.md`**: how to report a vulnerability, and the release checklist.

## Development

The settings screen, the event editor's panel and the blocks are built with `@wordpress/scripts` (`src/admin` into `build/admin`, `src/blocks` into `build/blocks` with its manifest, all committed: the release zip ships them as built and tested). The blocks are dynamic and need no front-end script (the Calendar Filter is a plain form). DataForm (`@wordpress/dataviews/wp`) is bundled: WordPress does not provide it. After every build, `bin/guard-build.mjs` adds the direct access guard to the generated PHP files; `bin/build-zip.sh` refuses a build without it. After every build, `bin/third-party-notices.js` writes `build/third-party-notices.txt`: the npm packages whose code webpack put into the built files (`webpack.config.js` adds that list to wp-scripts' own configuration), each with its version, license and license text.

```
npm install
npm run format
npm run build
npm run lint:js
npm run lint:style
```

PHP checks (`composer install` brings the tools):

```
vendor/bin/phpcs --standard=phpcs.xml.dist
vendor/bin/phpstan analyse -c phpstan.neon.dist
bash bin/install-wp-tests.sh /tmp/wp-tests      # the newest WordPress release and its test library (WP_BUILD=nightly: the nightly); DB_NAME, DB_USER, DB_PASSWORD, DB_HOST
bash bin/get-gatherpress.sh /tmp/plugins        # GatherPress from wordpress.org (GATHERPRESS_VERSION to choose one)
export WP_TESTS_DIR=/tmp/wp-tests/develop/tests/phpunit WP_TESTS_CONFIG_FILE_PATH=/tmp/wp-tests/wp-tests-config.php GATHERPRESS_DIR=/tmp/plugins/gatherpress
vendor/bin/phpunit                              # multisite
vendor/bin/phpunit -c phpunit-single.xml.dist   # single site
```

PHPUnit runs on its own test database, never on a site's data, with GatherPress loaded and its RSVPs made through GatherPress's own API; FluentSMTP is not loaded (it replaces `wp_mail()`): the tests stand in for its settings helper, and read the emails from WordPress's test mailer.

**Browser tests.** The Playwright tests in `tests/e2e/` are not run on GitHub, and nothing in this repository installs or configures Playwright. To run them you need `@playwright/test` and `@axe-core/playwright` installed yourself; a Playwright configuration of your own (`testDir` this folder, `baseURL` the main site's address, and the stored login of a network administrator); and WP-CLI (`wp`) on the same machine, working on that network. The tests read one environment variable, `E2E_WP_PATH` (the WordPress folder; without it WP-CLI finds WordPress from the folder the tests run in). They expect a WordPress multisite used for tests, never a live one: a subdirectory network in English with GatherPress and this plugin installed (they need not be active). With FluentSMTP installed too, its test runs; without it, that test is skipped. They create a site of their own (`/fbtg-e2e-<number>/`), activate GatherPress, the plugin and FluentSMTP on that site only, and delete the site at the end, with everything made on it.

**Translations.** `languages/flotille-bridge-to-gatherpress.pot` is the template translators start from, made with WP-CLI from the PHP files and the built scripts. Refresh it after `npm run build` when texts have changed, from the plugin's folder:

```
wp i18n make-pot . languages/flotille-bridge-to-gatherpress.pot --exclude=node_modules,vendor,tests,src,bin,stubs,dist --headers='{"Report-Msgid-Bugs-To":"https://github.com/webpresencecare/flotille-bridge-to-gatherpress/issues"}'
```

**On GitHub** (`.github/workflows/ci.yml`, every push to `main` and every pull request): php -l on PHP 8.4, 8.5 and 8.6, PHPCS, PHPStan (PHP 8.4), JavaScript and style lint with a fresh build equal to the committed `build/`, PHPUnit multisite and single site on PHP 8.4, 8.5 and 8.6, each against the newest WordPress release and the nightly and GatherPress from wordpress.org. Playwright stays local (it needs a running network). Wait for the green tick on the commit before tagging a release: a tag `vX.Y.Z` builds `<slug>.zip` (`bin/build-zip.sh`) and publishes the release.

## Security

Please report vulnerabilities privately, never in a public issue: see [SECURITY.md](SECURITY.md).

## Contributing

Reviews, tests and issues are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

GPL-2.0-or-later. The built scripts contain code of npm packages under their own licenses (most of them MIT): `build/third-party-notices.txt`, also in the release zip, names each one with its version and its license text.
