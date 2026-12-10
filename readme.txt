=== Stackcroft Service Booking ===
Contributors: stackcroft, freemius
Tags: appointments, booking, services, calendar, scheduling
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.9.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Online appointment booking with a guided setup and ready-made industry templates.

== Description ==
Create a responsive appointment booking page with eight basic industry templates, editable services, business hours, a single business calendar, manual bookings, basic email notifications, customer cancellation links, calendar file export and CSV export. No payment service is needed for the basic booking workflow.

= Free features =
* Responsive customer booking page and guided setup wizard.
* Eight basic industry templates with editable services and prices.
* Business hours, single business calendar and manual booking management.
* Basic email notifications, customer cancellation links, calendar file export and CSV export.

= Optional Pro edition =
The separately distributed Pro edition adds advanced industry packs, team scheduling, resources, customer and staff portals, a business workspace, customer notes, WooCommerce booking payments and branded email automation. Pro requires a valid licence or trial. Basic booking in Free does not expire or require a paid licence.

= External services =
**Freemius**
This plugin includes the Freemius SDK for optional account connection, commercial licensing, updates and checkout for the separately distributed Pro edition. The opt-in screen explains the data shared with Freemius, including account/profile, site and product information and, depending on the selected permissions, installed plugin and theme information. Free users can skip the opt-in. Account and licence information is exchanged with Freemius when using the related account or licensing features. Basic booking does not require a paid licence.

* Service: https://freemius.com/
* Privacy policy: https://freemius.com/privacy/
* Terms of use: https://freemius.com/terms/
* SDK opt-in information: https://freemius.com/help/documentation/wordpress-sdk/features/opt-in-screen/

Customer appointment details are stored locally. Configured email providers process the messages required to manage bookings. Optional Pro booking payments use WooCommerce and the payment gateway configured by the site owner; payment data handling is subject to that gateway's own terms and privacy policy.

= Upgrade and downgrade =
Existing records are preserved. In Free, existing services that require online payment, advanced templates, staff or dynamic pricing are paused until the site owner explicitly reviews and configures them for the single calendar. Outstanding orders and payment holds require manual review before switching editions.


= Pro requirements =
Pro requires an active licence or trial. Private portals require HTTPS. Online payments require WooCommerce with an instant-confirmation payment gateway and matching two-decimal currency. Automatic tax calculations for booking payments are not supported. Validate taxes and payment workflows before using live payments.

== Installation ==
1. Upload and activate the plugin.
2. Open Service Booking > Setup Wizard, configure services and hours, and test the booking page.
3. Configure reliable WordPress mail delivery.
4. Use the booking page created by the setup wizard, or add the [stackcroft_booking] shortcode to a page.

== Screenshots ==
1. Business Workspace overview with booking metrics and calendar (Pro).
2. Customer-facing booking page; core online booking is included in Free.
3. Weekly calendar in the Business Workspace (Pro).
4. Industry Templates in the Business Workspace with advanced industry packs (Pro).
5. Services and pricing in the Business Workspace (Pro).
6. Customer-facing appointment booking flow shown in the Pro demo.
7. Team and availability management (Pro).
8. WooCommerce booking payment settings (Pro).
9. Notifications and automations (Pro).
10. Branded email design (Pro).
11. Booking reports (Pro).

== Frequently Asked Questions ==
= Do I need WooCommerce to accept appointments? =
No. Free supports the basic appointment booking workflow without WooCommerce. Optional online booking payments in Pro require WooCommerce.

= Does the free edition expire? =
No. The free edition includes the basic booking workflow without a time limit or paid licence. The separately distributed Pro edition requires an active licence or trial.

= Where can I display my booking form? =
Use the page created during setup or the [stackcroft_booking] shortcode on a WordPress page.

== Changelog ==
= 0.9.7 =
* Removed automatic public attribution from booking forms, portals, checkout and customer emails.
* Corrected readme section structure and plugin header metadata.
* Added action-specific nonce validation and same-site browser origin checks for public booking submissions. Booking remains available without an account.
* Limited setup and edition notices to the plugin dashboard.
* Existing booking records, settings and licence configuration are preserved.

= 0.9.6 =
* Updated Freemius bootstrap, form actions and REST namespace to use unique prefixes.
* Loaded standalone workspace assets using WordPress enqueue and print APIs.
* Preserved existing database schema, settings, booking links and legacy REST compatibility; new installations use prefixed option keys.

= 0.9.5 =
* Prepared release documentation, Free and Pro feature descriptions, external service details and screenshot captions.
* Preserved the existing booking functionality and data.

= 0.9.4 =
* Refined industry template cards and setup wizard with locally bundled, service-specific SVG icons.

= 0.9.3 =
* Updated WordPress compatibility metadata for the 7.1 release series.

= 0.9.2 =
* Hardened service form input and manual appointment details in both editions.
* Documented read-only navigation checks; kept live availability uncached.

= 0.9.1 =
* Prepared SQL identifiers, corrected text domain and improved output handling.

= 0.9.0 =
* Freemius SDK integration and separate basic and licensed feature implementations.
* Preserved the existing booking database and shortcode.
