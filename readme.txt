=== FLZ Elternsprechtag ===
Contributors: filzmann
Tags: parents-day, appointment-booking, school, scheduling, booking
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organization-independent scheduling of parent-teacher conferences: public booking, confirmation mails and a role-based back office.

== Description ==

FLZ Elternsprechtag is a self-contained application for organizing parent-teacher conferences — without any school-specific code, so it can be reused by other organizations (clubs, educational providers, counseling centers).

Features:

* Configurable appointment grid per teacher with slot lengths
* Public booking by parents (shortcode `[flzest]` and block), no login required
* Confirmation and reminder emails with placeholders
* Role-based back office for administration and teachers
* Privacy exporter/eraser (WordPress privacy tools)
* Data-minimal: only name and email of the booking person, no accounts

In preparation for 1.3.0 (not yet released): waitlist with automatic promotion, parent self-service cancellation via signed link, read-only REST API v1.

Dependencies: none — the plugin is self-contained. The shared libraries it uses (`flz_db_objects`, `flz_ui_components`) are bundled as vendored copies under `lib/` and load automatically; no other plugin needs to be installed or active.

== Installation ==

1. Install and activate FLZ Elternsprechtag.
2. In the admin under "FLZ Elternsprechtag" configure teachers, time windows and mail texts.
3. Create a page with the shortcode `[flzest]` or the "FLZ Elternsprechtag" block.

== Frequently Asked Questions ==

= Is personal data stored? =
Only the name and email address of the booking person plus appointment data. No accounts, no tracking.

= Does the plugin work without a school context? =
Yes. All texts and data models are organization-neutral.

== Screenshots ==

1. Appointment overview in the back office (screenshot-1.png)
2. Teacher management (screenshot-2.png)
3. Settings (screenshot-3.png)
4. Public booking form (screenshot-4.png)
5. Booking step 1: choose teacher (screenshot-5.png)
6. Booking step 2: choose time slot (screenshot-6.png)
7. Booking step 3: enter parent and student data (screenshot-7.png)
8. Booking step 4: confirmation page (screenshot-8.png)

== Changelog ==

= 1.2.8 =
* Review round T4 (wordpress.org): after the legacy roles migration updates the roles option, the WordPress roles cache is reloaded (`wp_roles()->for_site()`), so the subsequent `add_role()`/`add_cap()` calls during activation no longer overwrite the migrated `flzest` capability. Verified in an upgrade scenario on a clean WordPress install with WP_DEBUG=true: roles cache and database contain `flzest`/`flzest_editor`, no legacy names remain, activation produces no errors or output.

= 1.2.7 =
* Review round: legacy prefix migration (`flz_est*` -> `flzest*`) made idempotent; waitlist with automatic promotion, self-service cancellation via signed token link; security fix on the waitlist path (new record copy instead of UPDATE on a loaded parent object). Verified on a clean install with WP_DEBUG=true and Plugin Check 0 errors.

= 1.2.6 =
* Review round 4 (wordpress.org): activation fatal fixed (double-backticked table names passed to wpdb row methods), all template output escaped via `wp_kses()` with a documented component allowlist (form controls + inline SVG; event handlers stripped), shared vendored libraries renamed to the 6-char prefix `flzlib_` (`flzlib_db_objects`, `flzlib_ui_components`). Verified on a clean WordPress install with WP_DEBUG=true: activation without errors/output, all tables created, Plugin Check 0 errors.

= 1.2.5 =
* * Review round 3 (wordpress.org): `esc_sql()` on all internally validated table names, nonce hints on read-only GET/signed-token spots documented, DirectDatabaseQuery hints suppressed with justification; vendored libs updated. PCP scan (all categories): 0 errors, 44 warnings (structural prefix hints of the vendored libs only).

= 1.2.4 =
* Review round 2: declarations unified on the `flzest_`/`FLZEST_` prefix (namespace `flzest`; table and capability names stay `flz_est*` for existing installs), template variables prefixed, `load_plugin_textdomain()` removed (directory plugins auto-load translations since WP 4.6), vendored `flz_db_objects` 2.1.1 logs via `wp_trigger_error()`.

= 1.3.0 (in preparation on main, not yet tagged) =
* Waitlist with automatic promotion
* Parent self-service cancellation via signed link
* Read-only REST API v1 (`flz/v1/elternsprechtag`)
* POT catalog included; translations auto-load via the plugin slug (directory-hosted since WP 4.6)

= 1.2.3 =
* Review fixes: SQL identifiers (tables, columns, schema) are backtick-quoted centrally, so reserved MySQL keywords (`start`, `end`) work as column names; inline `<script>` alert replaced by `wp_admin_notice()`; vendored loader anchors asset URLs via `plugins_url(..., main plugin file)`.

= 1.2.2 =
* `Tested up to` raised to 7.2 — the wordpress.org upload scan rejects `Tested up to: 7.1 < 7.2` (`outdated_tested_upto_header`).

= 1.2.1 =
* Prefix contract fixed: 15 previously unprefixed global functions (e.g. `sendMails`, `setParent`, `redirectToThankYouPage`) and one global constant now carry the derived `flz_est_` prefix, so they can no longer collide with other plugins ("Cannot redeclare"). No behavior change.

= 1.2.0 =
* Stable release after 1.2.0-rc.15

= 1.1.0 =
* Public booking, back office, mail delivery

== Upgrade Notice ==

= 1.2.0 =
Database schema 2.6.0 is created automatically and idempotently on upgrade.
