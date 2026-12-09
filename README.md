# FormQueue for Contact Form 7

Originally named SheetBridge (approved by Shawn on Nov 15 2026, slug and text domain sheetbridge). Renamed to FormQueue on Nov 24 2026 at the WordPress Plugin Directory review team's request, after their Nov 19 2026 review flagged the SheetBridge name as already used by another Google Sheets integration in the directory. New name chosen by Shawn on Nov 24 2026: FormQueue for Contact Form 7, slug and text domain formqueue. Internal code prefixes (SCF7_, scf7_) are unchanged so existing installs keep their data, options, and cron hooks. This folder is the renamed 1.0.1 package; the original submitted 1.0.0 package stays in ../sheetbridge/ untouched.

Status: free plugin core written Nov 15 2026, plus a review driven fix pass the same day (retry spacing, connection health flag, Test connection button, permissions explainer, setup checklist, five free special fields, formula injection guard). The fix list came from reading all 21 negative reviews of the leading rival plugin; it lives in the research notes folder as negative-review-fix-list.md. All nine PHP files passed a real php -l lint under PHP 8.3 on Nov 15 2026. Not yet tested on a live WordPress site. The real site test is the next build step.

## What it does

Sends Contact Form 7 submissions into Google Sheets. Contact Form 7 saves nothing and only emails submissions, so entries get lost. This plugin stores every submission inside WordPress first, then syncs it to the sheet from a queue with automatic retries. A status screen shows every entry as synced or failed, with the error visible and a one click resend. Nothing fails in silence.

## How the spec standards map to the code

* Zero lost entries: class-capture.php stores the entry in the scf7_entries table at submission time, including when CF7 mail itself fails. class-sync.php processes the queue every minute, up to 20 entries a run, up to 5 tries each, then the entry waits on the Entries screen for a manual resend.
* Setup that finishes itself: the feed screen can create the sheet and write the correct headers with one button (class-admin.php create_sheet, class-google.php create_spreadsheet and write_headers). A Send test entry button stores and queues a test row so the pipe is proven before the form goes live.
* Mapping without traps: the feed screen lists the real fields of the chosen form, read from Contact Form 7 itself. Each column has an include box, a header name, and an order number. No Sheet ID or Tab ID needs to be typed when the plugin creates the sheet.
* Runs where the angry users live: the plugin header sets Requires PHP 7.4, and the code avoids syntax newer than PHP 7.4.
* The form never slows down: capture only writes a database row. All Google calls happen later, in cron.
* Migration from Flamingo and CFDB7: planned with the Pro tier, not in this core yet.

## Files

* formqueue.php: bootstrap, activation and deactivation hooks.
* includes/class-db.php: tables for entries and feeds, plus all reads and writes.
* includes/class-google.php: OAuth connect, token refresh, create spreadsheet, write headers, append row. All calls use the WordPress HTTP API.
* includes/class-bridge.php: client for the hosted Pro bridge (license validation, connect start, sheet operations).
* includes/class-transport.php: routes every sheet operation to the bridge when a Pro license is saved, otherwise to the site owner's own Google connection.
* includes/class-capture.php: hooks wpcf7_mail_sent and wpcf7_submit, builds one queued entry per active feed.
* includes/class-sync.php: cron schedule and queue processing.
* includes/class-admin.php: Connect, Feeds, and Entries screens, plus every admin action.
* uninstall.php: drops both tables, the auth option, and the cron event.

## Google connection in this core

The free core uses the site owner's own Google Cloud app credentials (client ID and secret entered on the Connect screen), then a standard OAuth connect with the spreadsheets and drive.file scopes.

## Pro tier and the hosted bridge

Pro wiring was added Nov 15 2026. Saving a license key on the Connect screen switches every sheet operation to the hosted bridge through class-transport.php: class-bridge.php is the bridge client, and class-google.php remains the free path. The bridge itself lives in the sheets-bridge project (a Cloudflare Worker, a Supabase schema, and Stripe checkout plus webhook handling that creates the account and emails the license key through Resend). The bridge code passed a Node syntax check; it is not deployed yet. Deployment is part of the batched accounts sitting: bridge Google Cloud app, Supabase project, Stripe product and webhook, and worker secrets all live in Shawn's accounts.

## Known limits of this core

* File upload fields land in the sheet as their posted values. Saving uploads to Drive with a link in the row is Pro scope.
* One form can have several feeds in the data model, but the free tier promise is one feed per form. Tier limits get enforced at the bridge and listing level when Pro ships.
* No live site test has run yet. Expect fixes from that test to land in the capture and admin code first.
