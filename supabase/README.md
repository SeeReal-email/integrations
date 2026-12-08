# SeeReal for Supabase Auth

An Edge Function for Supabase's **Before User Created** hook. Every new user's email gets checked with [SeeReal](https://seereal.email) before the account is created, no matter if they sign up with a password, magic link, OTP or OAuth.

The function checks Supabase's webhook signature, so only your project can call it.

## Setup

You need a SeeReal key. Get a free one at https://seereal.email/get-key.

Step-by-step guide: [Block disposable emails in Supabase Auth](https://seereal.email/guides/supabase).

1. Copy `functions/seereal-before-user-created` into `supabase/functions/` in your project.
2. Deploy:
   ```sh
   supabase functions deploy seereal-before-user-created --no-verify-jwt
   ```
3. In the dashboard go to **Authentication → Hooks → Before User Created**, pick **HTTPS**, paste the function URL and generate a secret.
4. Add the secrets:
   ```sh
   supabase secrets set SEEREAL_API_KEY=sr_beta_... BEFORE_USER_CREATED_HOOK_SECRET="v1,whsec_..."
   ```

Optional: `SEEREAL_BLOCK_RELAYS=true` to also block Hide My Email and friends, `SEEREAL_BLOCK_TYPOS=false` to let typos through, `SEEREAL_DOMAIN_ONLY=true` to send SeeReal only the domain of each address (no personal data leaves Supabase), `SEEREAL_FLAG_AGENTS=true` to log sign-ups from AI agent mailboxes (Grok Bot, AgentMail, ...) and `SEEREAL_BLOCK_AGENTS=true` to reject them.

## Tests

```sh
deno test --allow-env functions/seereal-before-user-created/handler.test.ts
```
