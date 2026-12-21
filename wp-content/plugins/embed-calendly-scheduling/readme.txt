=== EMC - Embed Calendly Scheduling With Ease ===
Contributors: turn2honey
Donate link: https://simpma.com/emc/pricing/
Tags: calendly, booking, appointment, scheduling
Requires at least: 4.6
Tested up to: 7.2
Stable tag: 6.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Embed Calendly in WordPress with a shortcode. Custom widget design and conversion tools included.

== Description ==

EMC lets you **embed your Calendly booking page in WordPress**, so visitors book a call without leaving your site.

Paste your Calendly link, pick a style, copy the shortcode and paste it into any page. You don't need any code, and you don't need an API key to start.

[Watch the demo](https://simpma.com/emc/?utm_source=wordpress.org&utm_medium=readme#demo)

= Three ways to embed Calendly =

* **Inline embed**: your booking calendar right on the page. Ideal for a "Book a call" page.
* **Popup button**: a button in your content, or floating in the corner, that opens Calendly in a popup.
* **Popup text link**: turn any sentence into a booking link.

`[calendly url="https://calendly.com/your-name/30min" type="1"]`

= Free features =

* Inline, popup button, floating button and text link embeds
* Shortcode builder with one-click copy
* Import your Calendly event types (optional connection)
* Let visitors switch between event types on one page with `[calendly_dynamic_embedder]`
* Show your weekly hours with `[calendly_availability]`
* Basic button and link styling
* Prefill name and email for logged-in users
* Works with the block editor, Classic editor, Elementor, Divi and any builder that supports shortcodes

= EMC Pro: get more of your visitors to book =

The free plugin puts Calendly on your site. [EMC Pro](https://simpma.com/emc/pricing/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro) helps more of those visitors book:

* **Match your brand**: visual Advanced Customizer with presets and custom CSS, plus an Elementor widget
* **Get more bookings**: "Only 3 slots left" indicators, styled event type tabs, redirect after booking, booking after WooCommerce checkout
* **Know what's working**: booking analytics by page and campaign, UTM tracking, data export
* **Save admin time**: see scheduled meetings and send email reminders from WordPress

Built for consultants, coaches, agencies, freelancers and educators who win clients through booked calls.

== Installation ==

1. Install and activate EMC from **Plugins > Add New**.
2. Go to **EMC > Embed Calendly**, paste your Calendly link and copy a shortcode.
3. Paste it into a **Shortcode** block on any page and publish.

Optional: in **EMC > Settings**, connect your Calendly account with a personal access token to list your event types and show your availability.

== Frequently Asked Questions ==

= Do I need a paid Calendly plan? =

No. Embedding works with any Calendly account, including free ones.

= Do I need a Calendly API key? =

No. The embed shortcodes work with any Calendly link. Connecting your account with a personal access token is optional. It lists your event types in WordPress and enables the event type switcher and availability shortcodes.

= How do I add a Calendly popup button? =

Use `type="2"`:

`[calendly url="https://calendly.com/your-name/30min" type="2" text="Book a call"]`

Add `button_style="2"` to float the button in the bottom corner of the screen.

= Does it work with Elementor, Divi or the block editor? =

Yes. Paste the shortcode into a Shortcode block, Elementor's Shortcode widget, a Divi Text or Code module, or any editor that supports shortcodes.

= Will it slow down my site? =

The Calendly script only loads on pages that use an EMC shortcode, and availability data is cached instead of being fetched on every visit.

= Is this an official Calendly plugin? =

No. EMC is an independent plugin and is not affiliated with or endorsed by Calendly.

= How do I hide the promotional notices? =

Click "Don't show again" on any notice, or add this to your theme's functions.php:

`add_filter( 'emcs_promotions', '__return_false' );`

== Changelog ==

= 6.1 - 10-12-2026 =

- UI changes.
- Event types now show their booking links with a "Use this link" shortcut
- Availability and event type data are cached to keep pages fast
- Fixed event type status display and other admin fixes
- Added a capability check to event type sync

= 6.0 - 17-11-2026 =

- Added [calendly_availability] shortcode for displaying weekly availability summary
- Tested & ensured compatibility with the latest WordPress version

= 5.9 - 23-09-2026 =

- Added support for EMC Pro advanced customizer
- Tested & ensured compatibility with the latest WordPress version

= 5.8 - 27-08-2026 =

- Ensured event type sync is backward compatible
- Tested & ensured compatibility with the latest WordPress version

[Full changelog](https://plugins.svn.wordpress.org/embed-calendly-scheduling/trunk/changelog.txt)