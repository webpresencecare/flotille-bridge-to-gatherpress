# Contributing to Flotille Bridge to GatherPress

Thank you for looking. Flotille Bridge to GatherPress is young, written with AI help, and I maintain it mostly alone: reviews from human developers are the most useful contribution right now.

## Ways to help

- **Review the code**: security, privacy of the people who answer an RSVP, performance, accessibility, WordPress best practices, multisite edge cases. Open an issue describing what you found, with file and line.
- **Test on your setup**, especially what I do not test daily: single sites and subdomain networks, Nginx, page caches and object caches (the RSVP emails), mailers other than FluentSMTP, sites in several languages, events with many RSVPs, GatherPress versions newer than the one the README names, and imports from large Modern Events Calendar sites.
- **Report bugs**: what you did, what you expected, what happened, WordPress, PHP and GatherPress versions, the features switched on, other active plugins (FluentSMTP or another mailer, a cache plugin), and anything in `debug.log`.
- **Suggest features**: open an issue first. The plugin adds only what GatherPress and WordPress core lack, so the first question is often "can one of them already do this?".

**Security issues are never reported in public issues.** See [SECURITY.md](SECURITY.md).

## Before a pull request

Please open an issue first, so we can agree on the approach. Then:

- Target WordPress 7.2+ and PHP 8.4+.
- Never modify WordPress core or third-party plugins (GatherPress and FluentSMTP included): hooks, filters and public APIs only.
- Follow the naming conventions (prefix `flotille_bridge_to_gatherpress`, `Flotille\Bridge_To_GatherPress` namespace, `flotille-bridge-to-gatherpress` text domain).
- Every REST route through `Routes::rest()` with a policy (README, Security conventions).
- All user-facing strings translatable, US English, `sprintf` with numbered placeholders and `/* translators: */` comments.
- No external request without the site owner's opt-in; no telemetry; no custom tables.
- Every feature has its switch in the settings and is off until switched on.
- Check capabilities for every action; nonces; sanitize input, escape output.

## Checks

Every pull request must pass the repository's CI (`.github/workflows/ci.yml`). [README.md](README.md) says what it runs and how to run the same checks locally.

## AI-assisted contributions

My own work is written with Claude Code and says so in each commit (`Co-Authored-By`). If you use AI tools, please say so in your pull request too. Either way, you are responsible for having read, run and understood what you submit.

## License

By contributing, you agree that your contribution is licensed under GPL-2.0-or-later, like the rest of the project.
