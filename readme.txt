=== Flotille Bridge to GatherPress - Integrations for GatherPress ===
Contributors: patricia70
Tags: gatherpress, events, rsvp, calendar, import
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.2.9
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Additions for GatherPress, each switched on or off: RSVP emails, event price, organizers, a calendar filter and colors, an import from MEC.

== Description ==

Flotille Bridge to GatherPress adds what GatherPress does not do yet. Each addition is switched on or off in Settings, Flotille Bridge to GatherPress, site by site. Everything is off until you switch it on.

* **RSVP emails**: an email to the addresses you choose (or the site's administration email address) when someone answers an event's RSVP, changes the answer or the number of guests, or cancels. It names the event and its date, the person (reply to the email to reach them), the answer and guests now and before, and how many people come. Sent once the answer counts (after the person confirmed it by email, when GatherPress asks them to), in the site's language. Each kind of change can be switched off.
* **Sender addresses** (with FluentSMTP): GatherPress's RSVP emails go out from one of FluentSMTP's addresses, its other emails (event updates, reminders, messages to members) from another, so FluentSMTP sends each through its own connection. The site's other emails keep their sender.

* **Price**: a Price panel in the event editor, and the Event Price block to show it.
* **Past event label**: the Past Event Label block, shown only once an event has ended, on its page and in lists.
* **Organizers**: organizers with email, phone and website, chosen in the event editor, and the Event Organizers block.
* **Topic colors**: a color for each topic, shown on its events in GatherPress's calendar, as a bar or as their background.
* **Filter and search**: the Calendar Filter block, a topic dropdown and a search field for visitors, above GatherPress's calendar or event lists.
* **Import from Modern Events Calendar**: GatherPress events, topics, venues and organizers from the Modern Events Calendar data of the site (MEC active or not, its data untouched). A count first, then the import, which can run again: it updates instead of making copies, and leaves alone what you changed since.

Needs GatherPress (tested with GatherPress 0.37.3). FluentSMTP is optional: without it, the sender addresses stay off.

Security: please report vulnerabilities privately through GitHub: https://github.com/webpresencecare/flotille-bridge-to-gatherpress/security/advisories/new . Never in a public support thread.

== Privacy ==

With RSVP emails on, a person's name, email address, answer and number of guests are emailed to the addresses chosen in the settings. Organizers' email addresses and phone numbers are entered on the dashboard and shown only where the Event Organizers block is set to show them. The plugin keeps no personal data of visitors beyond the minutes it needs to send and limit these emails (at most a day for a cancellation waiting to be sent), and sets no cookies. The site's privacy policy guide (Settings, Privacy) has a paragraph about it.

== External services ==

* To check for updates, about twice a day, and to download one when you update, the plugin contacts the GitHub API (api.github.com) and GitHub's download host: sent are the repository's name and the plugin's name as User-Agent. No site or visitor data. GitHub terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service, privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

== Uninstall ==

Deleting the plugin keeps its data unless "Delete data on uninstall" is on in a site's settings (each site decides for itself): then its settings, prices, organizers and topic colors go. GatherPress's events, topics, venues and RSVPs stay, imported ones too.

== Changelog ==

= 0.2.9 =
* Ready for PHP 8.6: an internal constant has a new name, because PHP 8.6 reports the old one as deprecated. No change in behavior.

= 0.2.8 =
* Translations: a text that was one entry with two meanings is now two entries for translators. No change in behavior.

= 0.2.7 =
* French translation (fr_FR): every text of the plugin, in the release zip. No change in behavior.

= 0.2.6 =
* The release zip now holds a translations template (languages/flotille-bridge-to-gatherpress.pot) and build/third-party-notices.txt: the npm packages inside the built scripts, each with its version and license.
* Documentation: the security notes now list the three scheduled tasks of the RSVP emails, as README.md does. No change in behavior.

= 0.2.5 =
* Topics: another example color in the color field.
* Comments and test data tidied. No change in behavior.

= 0.2.4 =
* Plugins screen: the automatic updates switch stays in sight while a release the site cannot run is on offer. With 0.2.3 the screen said that automatic updates were disabled; no such release is installed either way.
* Code: the browser tests read WordPress's folder from their settings.

= 0.2.3 =
* A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case. Each release now says which versions it needs.
* Built with the newest WordPress packages.
* The switches on the settings screen no longer show small on and off marks: they look like WordPress's own switches.

= 0.2.2 =
* Security hardening: at most 3 RSVP emails within 10 minutes about one person's answers for one event, whatever the kind of email, so nobody can flood the organizers, neither by switching an answer back and forth nor by taking it back and answering again. What comes after is not sent; when the 10 minutes are over, one email says where things stand (through WP-Cron): the person's RSVP as it is then, or a cancellation when they have none any more; nothing when nothing changed. An RSVP without an email address gets no such later email.
* Fix: an RSVP email could be sent twice when the visit that made the change and its WP-Cron backup ran at the same moment. Only one of them sends now, for changes and for cancellations. For an RSVP's very first email a gap of an instant remains.
* Safer with GatherPress updates: if GatherPress answers with an error when asked for an event's totals, its date or whether it has ended, the email goes out without them and the Past Event Label shows nothing, instead of a fatal error on the page or at the end of the visit. The error is written to PHP's error log, once per visit.
* Tested with GatherPress 0.37.3, and checked on the newest WordPress release as well as on the next version.

= 0.2.1 =
* RSVP emails go out at the end of the visit that made the change, no longer only through WP-Cron (with a page cache, WP-Cron could wait for hours). WP-Cron stays as the backup.
* RSVP emails are written in the site's language, also when the visitor uses the site in another language.

= 0.2.0 =
* Price: a Price panel in the event editor and the Event Price block.
* Past event label: the Past Event Label block, and a post class on past events.
* Organizers: organizers with email, phone and website, and the Event Organizers block.
* Topic colors in GatherPress's calendar, as a bar or a background.
* Filter and search: the Calendar Filter block.
* Import from Modern Events Calendar: events, topics, venues and organizers, safe to run again.

= 0.1.1 =
* Settings: typing in the "Send to" field no longer loses the focus after each key.

= 0.1.0 =
* First version: RSVP emails to organizers, sender addresses from FluentSMTP.
