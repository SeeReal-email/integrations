# SeeReal integrations

Drop-in integrations for [SeeReal](https://seereal.email), an API that tells you at signup if an email is a throwaway inbox. It also knows new temp-mail domains that haven't made it onto the public blocklists yet.

- [`wordpress/`](wordpress) - WordPress plugin, also [on WordPress.org](https://wordpress.org/plugins/seereal-signup-guard/). Covers the normal registration form, WooCommerce and multisite.
- [`better-auth/`](better-auth) - plugin for [Better Auth](https://better-auth.com).
- [`supabase/`](supabase) - Edge Function for the Supabase "Before User Created" auth hook.

They all behave the same way:

- throwaway inbox: rejected
- domain that can't receive mail: rejected
- typo like `gmial.com`: rejected with "Did you mean jane@gmail.com?"
- privacy relay (Hide My Email, Firefox Relay): allowed, those are real people
- SeeReal down or slow: the signup goes through, we never break your form

You need an API key. We're in beta and keys are free: get one at https://seereal.email/get-key.

Using another stack? The API is one POST request: see [API.md](API.md). There are also [guides for Next.js, Express, Laravel, Django and Firebase](https://seereal.email/guides).

## License

Better Auth and Supabase code: MIT. The WordPress plugin is GPL-2.0-or-later, like WordPress itself.
