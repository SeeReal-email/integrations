# SeeReal API

One call tells you if an email address is a throwaway inbox, a domain that can't receive mail, a typo, or a real person. It's built for signup forms.

SeeReal is in beta. Keys are free: https://seereal.email/get-key

## Check one address

```
POST https://app.seereal.email/api/v1/check
Authorization: Bearer sr_beta_...
Content-Type: application/json

{"email": "jane@mailinator.com"}
```

```sh
curl -X POST https://app.seereal.email/api/v1/check \
  -H "Authorization: Bearer $SEEREAL_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email":"jane@mailinator.com"}'
```

Answer:

```json
{
  "email": "jane@mailinator.com",
  "domain": "mailinator.com",
  "action": "block",
  "verdict": "CONFIRMED_BURNER",
  "is_disposable": true,
  "risk_score": 100,
  "reasons": ["Domain is in the curated disposable-provider dataset."],
  "suggestion": null,
  "relay_provider": null,
  "latency_ms": 1.4,
  "remaining": 992
}
```

Keep the key on your server. Don't call the API from the browser.

## Domain-only mode: no personal data

Don't want to send your users' email addresses anywhere? Send just the domain. A bare domain like `gmail.com` isn't personal data, so nothing about your users leaves your server, and you don't need to list SeeReal as a recipient of email addresses.

```
POST https://app.seereal.email/api/v1/check

{"domain": "mailinator.com"}
```

```json
{
  "email": null,
  "domain": "mailinator.com",
  "action": "block",
  "verdict": "CONFIRMED_BURNER",
  "is_disposable": true,
  "risk_score": 100,
  "reasons": ["Domain is in the curated disposable-provider dataset."],
  "suggestion": null,
  "relay_provider": null,
  "latency_ms": 4.6,
  "remaining": 985
}
```

Detection is the same: we compared domain-only and full-address checks on 1,000 labelled domains and got the same answer for every well-formed address. Two differences remain:

- `email` is always `null`, and a typo `suggestion` is just the domain (`"gmail.com"`), so put the user's local part in front yourself.
- Checks that need the part before the `@` (like a malformed local part) can't run. Validate the address format on your side.

Send either `email` or `domain`, not both. For batches, use `{"domains": [...]}` instead of `{"emails": [...]}`.

## Flag AI agent mailboxes (opt-in)

AI agents now get their own inboxes: Grok Bot (xAI) gives every account an address on `mail.grokbot.com`, and services like AgentMail, Nylas Agent Accounts and Pidgeon hand out inboxes through an API. These are real mailboxes on established domains, so throwaway checks pass them. Add `"flag_agents": true` to find them:

```
POST https://app.seereal.email/api/v1/check

{"email": "helper@mail.grokbot.com", "flag_agents": true}
```

```json
{
  "email": "helper@mail.grokbot.com",
  "action": "review",
  "verdict": "CLEAN",
  "agent_mailbox": { "provider": "Grok Bot (xAI)", "signal": "provider_domain" },
  "reasons": ["AI agent mailbox: the address is on Grok Bot (xAI)'s agent inbox domain.", "..."],
  "...": "..."
}
```

- It's **off by default**. Without `flag_agents` the response is exactly the same as before and has no `agent_mailbox` field.
- It **never blocks**. A found agent mailbox turns `allow` into `review`; a `block` stays a `block`. What you do with an agent signup (allow it, ask for a human, limit free credits) is up to you.
- `signal` is `provider_domain` when the address is on the provider's own domain, or `provider_mx` when it's a custom domain whose mail is handled by an agent inbox provider (Nylas, Reloop, Shipmail). That second case catches agent inboxes on domains nobody has listed.
- `agent_mailbox` is `null` when nothing was found. DNS problems or timeouts count as "nothing found", so the check can't hold up a signup.
- Works in domain-only mode and in batches too: `{"domains": [...], "flag_agents": true}`.

## Check up to 50 at once

```
POST https://app.seereal.email/api/v1/check/batch

{"emails": ["a@gmail.com", "b@yopmail.com"]}
```

```json
{
  "results": [
    { "email": "a@gmail.com", "action": "allow", "verdict": "CLEAN", "...": "..." },
    { "email": "b@yopmail.com", "action": "block", "verdict": "CONFIRMED_BURNER", "...": "..." }
  ],
  "invalid": [],
  "remaining": 988
}
```

Addresses that aren't valid email syntax are listed in `invalid` and don't use up a check.

## Fields

| Field | Type | Meaning |
|---|---|---|
| `email` | string | The address, trimmed and lowercased. |
| `domain` | string | The part after `@`. |
| `action` | `allow` \| `review` \| `block` | What to do at signup. Build your logic on this. |
| `verdict` | string | Why, as a stable code (see below). |
| `is_disposable` | boolean | `true` for throwaway inboxes. |
| `risk_score` | 0–100 | Higher means more likely fake. |
| `reasons` | string[] | Plain-English explanation, up to 6. Good for logs, not for logic. The wording can change. |
| `suggestion` | string \| null | The corrected address for typos, e.g. `jane@gmail.com` for `jane@gmial.com`. |
| `relay_provider` | string \| null | Set for privacy relays, e.g. `DuckDuckGo Email Protection`. |
| `agent_mailbox` | object \| null | Only with `"flag_agents": true`: `{provider, signal}` for AI agent inboxes, otherwise `null`. |
| `latency_ms` | number | Time the check took on our side. |
| `remaining` | number \| null | Checks left on your key. `null` means no limit. |

## What `action` means

- **`block`**: a throwaway inbox, or a domain that can't receive mail. Reject the signup with a friendly message.
- **`review`**: probably a typo, or something we couldn't confirm. Show the `suggestion` if there is one ("Did you mean jane@gmail.com?"), otherwise let it through and keep an eye on it.
- **`allow`**: a real mailbox. Privacy relays like Apple Hide My Email, Firefox Relay and DuckDuckGo are `allow` too: a real person reads that mail.

## Verdicts you'll see

| `verdict` | `action` | Example |
|---|---|---|
| `CLEAN` | allow | `gmail.com`, a company domain |
| `FORWARDING_RELAY` | allow | `duck.com`, `privaterelay.appleid.com` |
| `CONFIRMED_BURNER` | block | `mailinator.com`, `yopmail.com` |
| `HIGH_CONFIDENCE_DISPOSABLE` | block | a new temp-mail domain that isn't on any list yet |
| `NON_EXISTENT_DOMAIN` | block | a domain that doesn't exist, `name@foo.invalid` |
| `UNDELIVERABLE_NO_MX` | block | `example.com`, domains with no mail server |
| `TYPO_CORRECTION` | review | `gmial.com`, `hotmai.com` |
| `SUSPICIOUS_CANDIDATE` | review | some signals point to a burner, not enough to block |
| `DNS_INCONCLUSIVE` | review | DNS didn't answer in time; try again later |

New verdict codes may be added. Treat an unknown code by its `action`.

## Errors

Errors come back as `{"error": {"code": "...", "message": "..."}}`.

| HTTP | `code` | When |
|---|---|---|
| 400 | `BAD_REQUEST` | The body isn't the JSON shown above. |
| 400 | `INVALID_EMAIL` | No valid email address in the request. |
| 400 | `INVALID_DOMAIN` | No valid domain in a domain-only request. |
| 400 | `NO_EMAILS` / `TOO_MANY` | Batch with 0 or more than 50 addresses. |
| 401 | `INVALID_KEY` | Missing, wrong, expired or revoked key. |
| 402 | `QUOTA_EXCEEDED` | The key has used all its checks. |
| 429 | `RATE_LIMITED` | More than 20 requests a second or 600 a minute per key. |
| 503 | `ENGINE_UNAVAILABLE` | Short outage on our side. |

## Don't let us break your signup

Call SeeReal with a timeout of about 2,500 ms: a domain we have never seen can take up to 2 seconds while its checks finish (our plugins use 3,000 ms). If the call times out or returns an error, let the signup through and log it. A missed burner is better than a real customer who can't sign up.

```ts
async function checkEmail(email: string) {
  try {
    const res = await fetch("https://app.seereal.email/api/v1/check", {
      method: "POST",
      headers: {
        Authorization: `Bearer ${process.env.SEEREAL_API_KEY}`,
        "Content-Type": "application/json",
      },
      body: JSON.stringify({ email }),
      signal: AbortSignal.timeout(2500),
    });
    if (!res.ok) return null; // fail open
    return await res.json();
  } catch {
    return null; // fail open
  }
}
```

## Ready-made integrations

- [WordPress](wordpress)
- [Better Auth](better-auth)
- [Supabase Auth](supabase)

## Privacy

We only keep the domain of each address you check, never the full email address. Details: https://seereal.email/privacy

Questions: silas@seereal.email
