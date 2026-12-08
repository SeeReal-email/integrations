# SeeReal Signup Guard for WordPress

Full guide: [Block disposable emails in WordPress](https://seereal.email/guides/wordpress).

Stops throwaway emails on the WordPress registration form, WooCommerce registration and multisite signups.

## Install

1. In WordPress: **Plugins → Add New**, search for "SeeReal Signup Guard", install and activate. It's on [WordPress.org](https://wordpress.org/plugins/seereal-signup-guard/).
   (Or upload `dist/seereal-signup-guard-0.1.0.zip` via **Upload Plugin**.)
3. Go to **Settings → SeeReal** and paste your key (free at https://seereal.email/get-key). Or put it in `wp-config.php`:
   ```php
   define( 'SEEREAL_API_KEY', 'sr_beta_...' );
   ```
4. Try a few addresses with the test form on the same page.

Each address is checked once and cached for an hour, and if SeeReal doesn't answer within 3 seconds the registration goes through.

Want different messages? Use the `seereal_signup_guard_message` filter. Return an empty string to allow an address.

`tests/blueprint-mocked.json` runs the plugin in [WordPress Playground](https://wordpress.github.io/wordpress-playground/) with a fake API.
