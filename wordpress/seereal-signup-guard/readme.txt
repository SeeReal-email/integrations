=== SeeReal Signup Guard ===
Contributors: seereal
Tags: disposable email, temporary email, spam registration, fake signups, woocommerce
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Block throwaway email addresses at registration, including new temp-mail domains that blocklists don't know yet.

== Description ==

SeeReal Signup Guard checks the email address of every new registration with the SeeReal API and stops:

* throwaway (disposable) inboxes, including brand-new temp-mail domains
* domains that cannot receive mail
* common typos such as gmial.com, with a "Did you mean ...?" hint

Privacy relays like Apple Hide My Email or Firefox Relay are allowed by default, because they forward to real people.

Works with the WordPress registration form, WooCommerce registration and multisite signups.

If the check cannot run (no key, timeout, network error), the signup goes through. Your forms never break because of the plugin.

= External service =

This plugin relies on SeeReal, an external service, to check the email address of each new registration. When someone registers, the plugin sends that email address to the SeeReal API (https://app.seereal.email/api/v1/check). Nothing is sent before a registration form is submitted, and nothing is sent if no API key is set. SeeReal keeps only the domain, the result and the time, never the full address.

* Service: https://seereal.email
* Terms of use: https://seereal.email/terms
* Privacy policy: https://seereal.email/privacy

== Installation ==

1. Upload the `seereal-signup-guard` folder to `/wp-content/plugins/` or install the ZIP under Plugins > Add New > Upload.
2. Activate the plugin.
3. Get a free key at https://seereal.email/get-key, then go to Settings > SeeReal and enter it, or add `define( 'SEEREAL_API_KEY', 'sr_beta_...' );` to wp-config.php.
4. Use "Test an address" on the same page to try it.

== Frequently Asked Questions ==

= What happens if SeeReal is down? =

The signup goes through. The plugin waits at most the timeout you set (3 seconds by default).

= Can I change the messages? =

Yes, with the `seereal_signup_guard_message` filter. Return an empty string to allow an address.

== Changelog ==

= 0.1.0 =
* First beta: WordPress, WooCommerce and multisite registration, typo hints, settings page with a test form.
