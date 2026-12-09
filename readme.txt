=== FormQueue for Contact Form 7 ===
Contributors: sharky26755
Tags: contact form 7, google sheets, cf7, spreadsheet, leads
Requires at least: 6.0
Tested up to: 7.1
Stable tag: 1.0.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Contact Form 7 submissions to Google Sheets. Entries are stored on your site first and synced from a retry queue. Nothing is lost silently.

== Description ==

Contact Form 7 saves nothing. It emails each submission and moves on, so a lead that lands in a spam folder is a lead you never see. FormQueue gives every submission a permanent home in a Google Sheet your whole team can sort, filter, and share.

What makes this one different is what happens when things go wrong, because that is where entries usually die:

**Stored first, synced second.** Every submission is written to your WordPress database the moment it arrives, even if Contact Form 7 mail itself fails. Sync to Google Sheets runs afterward, from a queue.

**Retries that respect Google rate limits.** When Google says slow down, the queue waits and tries again with growing pauses instead of giving up on the row. The entry stays stored and visible the whole time.

**A status screen, not a mystery.** Every entry shows as synced or failed, with the error in plain words. Any failed entry can be resent with one click. A connection health warning appears on the plugin screens when the Google connection breaks, and queued entries backfill on their own when it returns.

**Setup that finishes itself.** Pick a form, choose your columns, and press one button: the sheet is created with the correct headers already written. A test entry button proves the pipe works before your form goes live. No sheet IDs typed by hand, no headers that must match field names by spelling.

**Your form never slows down.** The plugin does no Google work during a submission and ships zero frontend scripts, so submit buttons never hang and form fields never break.

More that is included in the free version:

* Visual field mapping: include a field, rename its column, or change the order, and see exactly what will land in the sheet
* Free special fields: submission time, form name, visitor IP, page address, and post title
* Rows are added with insert mode, so the sheet grid grows on its own and never runs out of rows
* Formula injection guard: a submitted value that starts with a formula character is stored as plain text
* Narrow Google permissions: spreadsheets and file creation only, never your whole Drive, and the Connect screen explains in plain words what the plugin can see
* Runs on PHP 7.4 and up, including the older setups that current Contact Form 7 updates leave behind

**Pro, through the hosted bridge:** skip the Google Cloud app entirely, because our server holds the connection. One form can feed several sheets, entries can route by field values, file uploads land in Google Drive with the link written into the row, and entries stored by Flamingo or CFDB7 can be moved into Sheets in one move. The bridge is an external service and is documented in the External services section below.

== External services ==

This plugin connects to external services in two situations. Both are documented here so you know what is sent, why, and when.

**Google services (the free connection mode).** When you connect the plugin with your own Google app, the plugin uses Google's sign in and OAuth services (accounts.google.com and oauth2.googleapis.com) to obtain and refresh access tokens for your Google account, and the Google Sheets API (sheets.googleapis.com) to create spreadsheets, write header rows, read spreadsheet details, and append entry rows.
What is sent: the form field values you mapped to columns, the spreadsheet ID and tab name you selected, and OAuth tokens for your own Google account. This happens when you connect, when you press the create, test, or write headers buttons in the plugin screens, and in a background queue after each form submission.
This service is provided by Google: Terms of Service https://policies.google.com/terms and Privacy Policy https://policies.google.com/privacy. Use of the Google APIs also follows the Google API Services User Data Policy: https://developers.google.com/terms/api-services-user-data-policy

**FormQueue hosted bridge (optional, Pro only).** If you save a Pro license key in the plugin settings, sheet operations run through our hosted bridge at https://sheets-bridge.pages.dev instead of your own Google app, so you never create a Google Cloud project. The bridge holds the Google connection on its server and writes to your sheet on your behalf. Nothing is sent to the bridge unless a license key is saved.
What is sent: your license key, your site address, and the same sheet operation data described above (spreadsheet ID, tab name, and the mapped form values for each entry). This happens when the plugin validates the license and during each background sync.
This service is provided by Sparks Agency Group: Terms of Service https://sheets-bridge.pages.dev/terms and Privacy Policy https://sheets-bridge.pages.dev/privacy

== Installation ==

1. Install and activate Contact Form 7 first, if it is not already running.
2. Install and activate FormQueue.
3. Open FormQueue, then Connect, and follow the numbered steps on that screen.
4. Open Feeds, pick your form, choose the columns, and press Create sheet with headers.
5. Press Send test entry and watch it land in the sheet.
6. Submit your real form once and confirm the entry on the Entries screen.

== Frequently Asked Questions ==

= What happens when Google rate limits my site? =

The entry stays stored on your site and the queue retries with growing wait times until Google accepts it. You can watch its status the whole time. Nothing is silently dropped.

= What happens if the Google connection breaks? =

Entries keep storing locally. A health warning shows on the plugin screens, and everything queued syncs on its own when the connection returns.

= Do I need a Google Cloud project? =

The free version connects through your own Google app, and the Connect screen walks you through it in numbered steps. Pro removes that step entirely: our hosted bridge holds the connection.

= Will this slow down my form? =

No. A submission writes one database row and returns. All Google calls happen later, in the background queue.

= Why does the plugin ask for these Google permissions? =

Two scopes only: spreadsheets, and creating files the plugin makes for you. It never asks for your whole Drive, your mail, or your other Google data, and it can open only the sheets you point it at.

= Do my sheet headers need to match my field names? =

No. The mapping lives in the plugin and rows are written by position, and the plugin writes the headers for you when it creates the sheet.

= Can I rename columns or leave a field out? =

Yes. Every column has an include box, a header name you can edit, and an order number.

= What PHP versions are supported? =

PHP 7.4 and up.

= Will an update ever remove a feature I use? =

No. That is a written policy for this plugin. Free tier limits are printed here at launch and never change for existing installs.

= Where do file uploads go? =

In the free version, upload fields land in the sheet as their posted values. Pro stores uploads in Google Drive and writes the file link into the row.

== Changelog ==

= 1.0.2 =

* Security: the Google connection now uses a single use state value on the sign in flow. The callback verifies that value before any code exchange, so a forged callback cannot bind the plugin to a Google account the admin never chose.

= 1.0.1 =

* Renamed from SheetBridge to FormQueue at the Plugin Directory team's request, with the new slug formqueue.
* Fixed activation: the queue schedule is now registered before the first sync event is scheduled, so fresh activations always create the retry event.
* Documented the external services the plugin uses (Google APIs and the optional hosted bridge) in the readme, and corrected the short description length.

= 1.0.0 =

* First release. Local entry storage with a retry queue, visual field mapping, automatic sheet creation with headers, test entries, connection health, and the hosted bridge path for Pro.

== Upgrade Notice ==

= 1.0.2 =
Security fix for the Google sign in flow. No settings or data change.

= 1.0.1 =
Rename to FormQueue, an activation scheduling fix, and fuller service documentation. No settings or data change.

= 1.0.0 =
First release.
