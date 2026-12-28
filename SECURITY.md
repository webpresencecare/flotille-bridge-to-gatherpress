# Security

## Reporting a vulnerability

**Please do not report security issues in public GitHub issues, pull requests, discussions or support forums.**

Report a vulnerability privately through GitHub: [Report a vulnerability](https://github.com/webpresencecare/flotille-bridge-to-gatherpress/security/advisories/new) (the Security tab of this repository). Only I can read it. I reply as soon as I can and publish a fix before the problem is made public.

Soon, Flotille Bridge to GatherPress will also take part in Patchstack's vulnerability disclosure program; this page will then link it.

## What happens next

1. I confirm that I received your report, and we discuss it in the private advisory.
2. I fix a valid report within 30 days and tell you when the fixed version is released.
3. I publish the advisory after the fix is released, with a CVE where it applies, and credit you if you wish.

## Supported versions

Only the latest release receives security fixes. Updates come from this repository's GitHub releases; the plugin checks each package against the sha256 digest GitHub publishes before installing it.

## Scope

In scope: the code in this repository, as released. Out of scope: WordPress core, GatherPress, FluentSMTP, Modern Events Calendar and other third-party plugins and themes (report to their maintainers), and issues that need an administrator account of the site to exploit against their own site, unless they cross a boundary they should not (another site of a network, or the network itself).

## Release checklist

Before tagging a release, go through every point for the code that changed since the last release. Tick it, or write "not relevant" next to it. Every way in goes through `includes/class-routes.php`; the security test (`tests/phpunit/RouteSecurityTest.php`) calls every one as a visitor, a subscriber and an administrator of another site.

### Access control

1. [ ] **Who the user is** comes only from WordPress (`get_current_user_id()`), never from a cookie, header or parameter of the request (no `X-Forwarded-For`, no "previous user" cookie).
2. [ ] **No route without a real check**: every REST route through `Routes::rest()` with a policy (today `settings` in `includes/class-rest.php` and `mec-import` in `includes/class-mec-import.php`, both `manage_site`); a `public` one has its reason and shows nothing private; no `wp_ajax_nopriv_`; a nonce is never the only check.
3. [ ] **Post types and IDs from the request** (`post_type`, `include`, `post_id`, `blog_id`) are checked: the type is one the route serves, the post is readable by this user. The blocks (`Price`, `Past_Label`, `Organizers`) show an event's data only for the event of their context; the Calendar Filter (`Calendar_Filter`) takes a topic's slug and search words from the address and only narrows GatherPress's own query.
4. [ ] **Drafts, private and future posts** never listed or counted for people who may not read them (`'perm' => 'readable'`, or a capability check per post).
5. [ ] **Password-protected posts**: no content, excerpt or rendered blocks without `post_password_required()`.
6. [ ] **No shared cache across users**: nothing cached while a privileged user is logged in and served to visitors; pages with a visitor's own data are not cached (`nocache_headers()`, and the cache plugin's own call).
7. [ ] **Network actions** (plugins, themes, users, network options, other sites) need network capabilities, not `manage_options`; `switch_to_blog()` only to a site where the user has the rights.
8. [ ] **Roles and capabilities** never changed from a request (no `add_user_to_blog()`, `add_cap()` or user meta written for the asking user without a check).

### Files and requests

9. [ ] **No PHP file does work when called directly**: every file starts with the `ABSPATH` guard; none loads `wp-load.php`.
10. [ ] **No protection by `.htaccess`** (many servers ignore it): the plugin keeps no files; if it ever does, private ones outside the web root, served through signed, expiring links; no guessable names in uploads.
11. [ ] **Requests to other servers** only through `wp_safe_remote_*()` (today: the updater, `includes/class-updater.php`, to GitHub only), never to an address from a request or a block attribute without the owner's setting; the answer is never sent back as it came.
12. [ ] **TLS checks on**: no `sslverify => false`, no `CURLOPT_SSL_VERIFYPEER` off.
13. [ ] **Secrets** (keys, tokens) never in JavaScript, REST answers, logs or URLs; compared with `hash_equals()`. The plugin stores none, and reads nothing secret from FluentSMTP (its sender addresses, names and connection titles only).
14. [ ] **Redirects** with `wp_safe_redirect()`.
15. [ ] **Output escaped**: block attributes, meta, remote content through `esc_*()` or `wp_kses*()`.
16. [ ] **Emails** (`Rsvp_Emails`, `Senders`): recipients only from the site's setting (`Settings::recipients()`, at most 10), never from a request; names and addresses on one line before they go into a subject, Reply-To or From header; plain text; at most `Rsvp_Emails::BURST` emails within `Rsvp_Emails::WINDOW` seconds about one person's answers for one event, counted where every email is sent (`Rsvp_Emails::send()`), so every kind of email and every new RSVP of that person counts, then one email about where things stand (`Rsvp_Emails::summary()`); an RSVP without an email address is counted by name and gets no such later email; a From address only from FluentSMTP's own list (`Fluent_Smtp`).
17. [ ] **Imports** (`Mec_Import`): for the site's administrators only, while the feature is on; reads the other plugin's data, never changes it; what it writes goes through WordPress's and GatherPress's own functions, sanitized.

### Loading and performance

18. [ ] **Nothing too early**: no `current_user_can()`, `wp_get_current_user()` or `is_user_logged_in()` in filters that can run before `plugins_loaded`; translations from `init`.
19. [ ] **No work on every request**: no writes, remote calls or upgrades while plugins load; no sessions or cookies for visitors; assets only where they are used.
20. [ ] **No unbounded growth**: logs and tables have a retention; large options are not autoloaded.
21. [ ] **Cron**: the `cron_schedules` filter adds to the list, never replaces it; jobs run on every site that needs them. The plugin has single events only: `Rsvp_Emails::HOOK` and `Rsvp_Emails::REMOVED_HOOK`, taken away once their email went out, and `Rsvp_Emails::SUMMARY_HOOK`, which runs once, planned at most 10 minutes ahead (later behind a page cache).
22. [ ] **No `wp_cache_flush()`** (it empties the whole network's cache): delete the plugin's own keys.

### PHP and standards

23. [ ] **PHP 8.4, 8.5 and 8.6 clean**: no implicitly nullable parameters (`Type $x = null`), no dynamic properties, nothing deprecated.
24. [ ] **No call home**: no telemetry; every outside request on the owner's opt-in, listed in the README (Outside services).
25. [ ] **Personal data**: the plugin keeps none of its own today (its note on an RSVP holds the answer and guest count; a deleted RSVP's name and email address wait in WP-Cron only until its email is sent; the count of recent emails holds a person's name and last answer for 20 minutes, under a hash of event and address; after too many emails the address waits in WP-Cron for at most 10 minutes). If that changes: a retention for what is kept, and a privacy exporter and eraser (`includes/class-privacy.php` has the policy text only).

### Checks on the release build

- [ ] The security test and every PHPUnit test pass, multisite and single site (`vendor/bin/phpunit`, `vendor/bin/phpunit -c phpunit-single.xml.dist`), with the GatherPress version the README names (`bin/get-gatherpress.sh`).
- [ ] **Plugin Check** on the unpacked release zip (`bin/build-zip.sh`, then `wp plugin check flotille-bridge-to-gatherpress` with the Plugin Check plugin): no error; each warning fixed or explained.
- [ ] **Attack surface review** of the unpacked release zip: every new route, superglobal, remote request, file write and SQL query is one you expected.
