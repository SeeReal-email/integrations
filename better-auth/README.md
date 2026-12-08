# @seereal/better-auth

Better Auth plugin that stops throwaway emails at signup, using [SeeReal](https://seereal.email).

```ts
import { betterAuth } from "better-auth";
import { seereal } from "@seereal/better-auth";

export const auth = betterAuth({
  // ...your config
  plugins: [seereal()],
});
```

Put your key in `SEEREAL_API_KEY` and that's it. No key yet? Get a free one at https://seereal.email/get-key. If an address gets rejected, Better Auth answers with a 400, `code: "SEEREAL_EMAIL_REJECTED"` and a message you can show to the user directly.

A longer walkthrough with options and edge cases: [Block disposable emails in Better Auth](https://seereal.email/guides/better-auth).

By default it checks email sign-up, magic link, email OTP and change email.

## Options

```ts
seereal({
  apiKey: "sr_beta_...",     // default: process.env.SEEREAL_API_KEY
  timeoutMs: 3000,           // after this the signup just goes through
  blockDisposable: true,
  blockUndeliverable: true,  // domains that can't receive mail
  blockTypos: true,          // "Did you mean ...?"
  blockRelays: false,        // Hide My Email etc. are real people
  domainOnly: false,         // true: send only "gmail.com", never the address
  flagAgents: false,         // true: mark AI agent inboxes (Grok Bot, AgentMail, ...) in the result
  blockAgents: false,        // true: reject sign-ups from AI agent inboxes
  paths: ["/sign-up/email"], // only guard these endpoints
  decide: (result) => null,  // your own rule: return a message to block, null to allow
  onError: (err, email) => console.warn(err),
});
```

`checkEmail(email, options)` is exported as well if you want to check addresses somewhere else.

## Tests

```sh
npm install
npm test
```

The tests start a real Better Auth instance with an in-memory database and a fake SeeReal API.

## Domain-only mode

Set `domainOnly: true` and the plugin sends SeeReal only the domain of each address, never the address itself, so no personal data leaves your server. Detection is the same, and "Did you mean ...?" hints still show the user's full corrected address because the plugin puts it back together locally.

## AI agent mailboxes

AI agents can now sign up on their own: Grok Bot gives every account an inbox on `mail.grokbot.com`, and services like AgentMail or Nylas hand them out through an API. They are real mailboxes, so they pass throwaway checks.

- `flagAgents: true` asks SeeReal to mark them. The result gets `agent_mailbox: { provider, signal }`, nothing is blocked, and you can react in `decide()`, for example give agent accounts fewer free credits.
- `blockAgents: true` rejects them with "Please sign up with your own email address."

Both are off by default.
