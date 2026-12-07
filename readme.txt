=== FLZ Elternsprechtag ===
Contributors: filzmann
Tags: parents-day, appointment-booking, school, scheduling, booking
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Requires Plugins: flz_wpdb_objects, flz_ui_components
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organization-independent parent-teacher conference scheduling for WordPress: public booking, confirmation mails, back office — no school-specific logic in code.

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

Dependencies: `flz_wpdb_objects` (database access) and `flz_ui_components` (frontend components) must be installed and active. For submission to the official WordPress.org directory these shared components must also be available in the directory or via a bundle download on your own site.

== Installation ==

1. Install and activate `flz_wpdb_objects` and `flz_ui_components`.
2. Install and activate FLZ Elternsprechtag.
3. In the admin under "FLZ Elternsprechtag" configure teachers, time windows and mail texts.
4. Create a page with the shortcode `[flzest]` or the "FLZ Elternsprechtag" block.

== Frequently Asked Questions ==

= Is personal data stored? =
Only the name and email address of the booking person plus appointment data. No accounts, no tracking.

= Does the plugin work without a school context? =
Yes. All texts and data models are organization-neutral.

== Changelog ==

= 1.3.0 (in preparation on main, not yet tagged) =
* Waitlist with automatic promotion
* Parent self-service cancellation via signed link
* Read-only REST API v1 (`flz/v1/elternsprechtag`)
* Text domain loaded on `init`, POT catalog included

= 1.2.0 =
* Stable release after 1.2.0-rc.15

= 1.1.0 =
* Public booking, back office, mail delivery

== Upgrade Notice ==

= 1.2.0 =
Database schema 2.6.0 is created automatically and idempotently on upgrade.
