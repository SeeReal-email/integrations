// Runs a real Better Auth instance (in-memory database) with the plugin and a simulated SeeReal API.
import { test } from "node:test";
import assert from "node:assert/strict";
import { betterAuth } from "better-auth";
import { memoryAdapter } from "better-auth/adapters/memory";
import { seereal } from "../dist/index.js";

const answers = {
  "tester.one@mailinator.com": [200, { action: "block", verdict: "CONFIRMED_BURNER", is_disposable: true, suggestion: null, relay_provider: null }],
  "jane.doe@gmial.com": [200, { action: "review", verdict: "TYPO_CORRECTION", is_disposable: false, suggestion: "jane.doe@gmail.com", relay_provider: null }],
  "jane.doe@gmail.com": [200, { action: "allow", verdict: "CLEAN", is_disposable: false, suggestion: null, relay_provider: null }],
  "someone@nxdomain-test.com": [200, { action: "block", verdict: "NON_EXISTENT_DOMAIN", is_disposable: false, suggestion: null, relay_provider: null }],
  "alias@privaterelay.appleid.com": [200, { action: "allow", verdict: "FORWARDING_RELAY", is_disposable: false, suggestion: null, relay_provider: "Apple Hide My Email" }],
  "down@example-outage.com": [503, { error: { code: "ENGINE_UNAVAILABLE" } }],
};
const requests = [];
const fakeFetch = async (url, init) => {
  const { email } = JSON.parse(init.body);
  requests.push({ url, auth: init.headers.Authorization, email });
  const [status, body] = answers[email];
  return new Response(JSON.stringify(body), { status, headers: { "content-type": "application/json" } });
};
const errors = [];

const auth = betterAuth({
  secret: "test-secret-test-secret-test-secret-123",
  baseURL: "http://localhost:3000",
  database: memoryAdapter({ user: [], session: [], account: [], verification: [] }),
  emailAndPassword: { enabled: true },
  plugins: [seereal({ apiKey: "sr_beta_test", fetch: fakeFetch, onError: (e, email) => errors.push(email) })],
});

async function signUp(email) {
  try {
    await auth.api.signUpEmail({ body: { email, password: "correct-horse-battery", name: "Test" } });
    return { ok: true };
  } catch (err) {
    return { ok: false, status: err.status, message: err.body?.message ?? err.message };
  }
}

test("throwaway inbox is rejected", async () => {
  const r = await signUp("tester.one@mailinator.com");
  assert.equal(r.ok, false);
  assert.match(r.message, /permanent email address/);
});

test("typo is rejected with a suggestion", async () => {
  const r = await signUp("jane.doe@gmial.com");
  assert.equal(r.ok, false);
  assert.match(r.message, /Did you mean jane\.doe@gmail\.com\?/);
});

test("real address signs up", async () => {
  assert.deepEqual(await signUp("jane.doe@gmail.com"), { ok: true });
});

test("domain that cannot receive mail is rejected", async () => {
  const r = await signUp("someone@nxdomain-test.com");
  assert.equal(r.ok, false);
  assert.match(r.message, /cannot receive mail/);
});

test("privacy relay is allowed by default", async () => {
  assert.deepEqual(await signUp("alias@privaterelay.appleid.com"), { ok: true });
});

test("API outage fails open", async () => {
  assert.deepEqual(await signUp("down@example-outage.com"), { ok: true });
  assert.ok(errors.includes("down@example-outage.com"));
});

test("sends the key as a Bearer token to the check endpoint", () => {
  assert.ok(requests.length >= 6);
  for (const r of requests) {
    assert.equal(r.url, "https://app.seereal.email/api/v1/check");
    assert.equal(r.auth, "Bearer sr_beta_test");
  }
});

test("domainOnly sends only the domain and rebuilds the typo hint", async () => {
  const sent = [];
  const domainFetch = async (_url, init) => {
    const body = JSON.parse(init.body);
    sent.push(body);
    const answer =
      body.domain === "gmial.com"
        ? { email: null, domain: "gmial.com", action: "review", verdict: "TYPO_CORRECTION", is_disposable: false, suggestion: "gmail.com", relay_provider: null }
        : { email: null, domain: body.domain, action: "block", verdict: "CONFIRMED_BURNER", is_disposable: true, suggestion: null, relay_provider: null };
    return new Response(JSON.stringify(answer), { status: 200, headers: { "content-type": "application/json" } });
  };
  const privateAuth = betterAuth({
    secret: "test-secret-test-secret-test-secret-123",
    baseURL: "http://localhost:3000",
    database: memoryAdapter({ user: [], session: [], account: [], verification: [] }),
    emailAndPassword: { enabled: true },
    plugins: [seereal({ apiKey: "sr_beta_test", fetch: domainFetch, domainOnly: true })],
  });
  const attempt = async (email) => {
    try {
      await privateAuth.api.signUpEmail({ body: { email, password: "correct-horse-battery", name: "Test" } });
      return "ok";
    } catch (err) {
      return err.body?.message ?? err.message;
    }
  };
  assert.match(await attempt("jane.doe@gmial.com"), /Did you mean jane\.doe@gmail\.com\?/);
  assert.match(await attempt("tester@mailinator.com"), /permanent email address/);
  assert.deepEqual(sent, [{ domain: "gmial.com" }, { domain: "mailinator.com" }]);
});

test("flagAgents asks for the agent check but never blocks on its own; blockAgents does", async () => {
  const sent = [];
  const agentFetch = async (_url, init) => {
    const body = JSON.parse(init.body);
    sent.push(body);
    const agent = body.email.endsWith("@mail.grokbot.com") ? { provider: "Grok Bot (xAI)", signal: "provider_domain" } : null;
    const answer = { email: body.email, domain: body.email.split("@")[1], action: agent ? "review" : "allow", verdict: "CLEAN", is_disposable: false, suggestion: null, relay_provider: null, agent_mailbox: agent };
    return new Response(JSON.stringify(answer), { status: 200, headers: { "content-type": "application/json" } });
  };
  const make = (opts) => betterAuth({
    secret: "test-secret-test-secret-test-secret-123",
    baseURL: "http://localhost:3000",
    database: memoryAdapter({ user: [], session: [], account: [], verification: [] }),
    emailAndPassword: { enabled: true },
    plugins: [seereal({ apiKey: "sr_beta_test", fetch: agentFetch, ...opts })],
  });
  const attempt = async (a, email) => {
    try {
      await a.api.signUpEmail({ body: { email, password: "correct-horse-battery", name: "Test" } });
      return "ok";
    } catch (err) {
      return err.body?.message ?? err.message;
    }
  };
  assert.equal(await attempt(make({ flagAgents: true }), "helper@mail.grokbot.com"), "ok");
  assert.match(await attempt(make({ blockAgents: true }), "helper2@mail.grokbot.com"), /AI agents are not accepted/);
  assert.equal(await attempt(make({ blockAgents: true }), "real.person@gmail.com"), "ok");
  assert.deepEqual(sent.map((b) => b.flag_agents), [true, true, true]);
});
