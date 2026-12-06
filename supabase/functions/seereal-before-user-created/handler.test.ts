// deno test --allow-env plugins/supabase/functions/seereal-before-user-created/handler.test.ts
import { assertEquals, assertMatch } from "jsr:@std/assert@1";
import { Webhook } from "npm:standardwebhooks@1.0.0";
import { handle } from "./handler.ts";

const SECRET_B64 = btoa("test-secret-for-the-hook-0123456789");
const HOOK_SECRET = `v1,whsec_${SECRET_B64}`;

const answers: Record<string, [number, unknown]> = {
  "tester.one@mailinator.com": [200, { action: "block", verdict: "CONFIRMED_BURNER", is_disposable: true, suggestion: null, relay_provider: null }],
  "jane.doe@gmial.com": [200, { action: "review", verdict: "TYPO_CORRECTION", is_disposable: false, suggestion: "jane.doe@gmail.com", relay_provider: null }],
  "jane.doe@gmail.com": [200, { action: "allow", verdict: "CLEAN", is_disposable: false, suggestion: null, relay_provider: null }],
  "alias@privaterelay.appleid.com": [200, { action: "allow", verdict: "FORWARDING_RELAY", is_disposable: false, suggestion: null, relay_provider: "Apple Hide My Email" }],
  "down@example-outage.com": [503, { error: { code: "ENGINE_UNAVAILABLE" } }],
};
const fakeFetch = ((_url: string, init: RequestInit) => {
  const { email } = JSON.parse(String(init.body));
  const [status, body] = answers[email];
  return Promise.resolve(new Response(JSON.stringify(body), { status }));
}) as unknown as typeof fetch;

function signedRequest(email: string, secret = SECRET_B64): Request {
  const body = JSON.stringify({ metadata: { name: "before-user-created" }, user: { email } });
  const id = crypto.randomUUID();
  const ts = new Date();
  const signature = new Webhook(secret).sign(id, ts, body);
  return new Request("http://localhost/hook", {
    method: "POST",
    body,
    headers: { "webhook-id": id, "webhook-timestamp": String(Math.floor(ts.getTime() / 1000)), "webhook-signature": signature },
  });
}

const cfg = { apiKey: "sr_beta_test", hookSecret: HOOK_SECRET, fetch: fakeFetch };

Deno.test("throwaway inbox is rejected with a message", async () => {
  const res = await handle(signedRequest("tester.one@mailinator.com"), cfg);
  const body = await res.json();
  assertEquals(res.status, 200);
  assertEquals(body.error.http_code, 400);
  assertMatch(body.error.message, /permanent email address/);
});

Deno.test("typo is rejected with a suggestion", async () => {
  const body = await (await handle(signedRequest("jane.doe@gmial.com"), cfg)).json();
  assertMatch(body.error.message, /Did you mean jane\.doe@gmail\.com\?/);
});

Deno.test("real address is allowed", async () => {
  assertEquals(await (await handle(signedRequest("jane.doe@gmail.com"), cfg)).json(), {});
});

Deno.test("privacy relay is allowed by default", async () => {
  assertEquals(await (await handle(signedRequest("alias@privaterelay.appleid.com"), cfg)).json(), {});
});

Deno.test("API outage fails open", async () => {
  assertEquals(await (await handle(signedRequest("down@example-outage.com"), cfg)).json(), {});
});

Deno.test("wrong signature is refused", async () => {
  const res = await handle(signedRequest("jane.doe@gmail.com", btoa("some-other-secret-0123456789")), cfg);
  assertEquals(res.status, 401);
});

Deno.test("domainOnly sends only the domain and rebuilds the typo hint", async () => {
  const sent: unknown[] = [];
  const domainFetch = ((_url: string, init: RequestInit) => {
    const body = JSON.parse(String(init.body));
    sent.push(body);
    const answer = { email: null, domain: body.domain, action: "review", verdict: "TYPO_CORRECTION", is_disposable: false, suggestion: "gmail.com", relay_provider: null };
    return Promise.resolve(new Response(JSON.stringify(answer), { status: 200 }));
  }) as unknown as typeof fetch;
  const res = await handle(signedRequest("jane.doe@gmial.com"), { ...cfg, fetch: domainFetch, domainOnly: true });
  const body = await res.json();
  assertMatch(body.error.message, /Did you mean jane\.doe@gmail\.com\?/);
  assertEquals(sent, [{ domain: "gmial.com" }]);
});

Deno.test("flagAgents only marks agent mailboxes; blockAgents rejects them", async () => {
  const sent: Record<string, unknown>[] = [];
  const agentFetch = ((_url: string, init: RequestInit) => {
    const body = JSON.parse(String(init.body));
    sent.push(body);
    const agent = String(body.email).endsWith("@mail.grokbot.com") ? { provider: "Grok Bot (xAI)", signal: "provider_domain" } : null;
    const answer = { action: agent ? "review" : "allow", verdict: "CLEAN", is_disposable: false, suggestion: null, relay_provider: null, agent_mailbox: agent };
    return Promise.resolve(new Response(JSON.stringify(answer), { status: 200 }));
  }) as unknown as typeof fetch;
  const flagged = await handle(signedRequest("helper@mail.grokbot.com"), { ...cfg, fetch: agentFetch, flagAgents: true });
  assertEquals(await flagged.json(), {});
  const blocked = await handle(signedRequest("helper@mail.grokbot.com"), { ...cfg, fetch: agentFetch, blockAgents: true });
  assertMatch((await blocked.json()).error.message, /AI agents are not accepted/);
  const person = await handle(signedRequest("real.person@gmail.com"), { ...cfg, fetch: agentFetch, blockAgents: true });
  assertEquals(await person.json(), {});
  assertEquals(sent.map((b) => b.flag_agents), [true, true, true]);
});
