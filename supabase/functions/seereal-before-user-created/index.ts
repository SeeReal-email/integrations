// Deploy: supabase functions deploy seereal-before-user-created --no-verify-jwt
// Secrets: supabase secrets set SEEREAL_API_KEY=sr_beta_... BEFORE_USER_CREATED_HOOK_SECRET="v1,whsec_..."
import { handle } from "./handler.ts";

Deno.serve((req) =>
  handle(req, {
    apiKey: Deno.env.get("SEEREAL_API_KEY"),
    hookSecret: Deno.env.get("BEFORE_USER_CREATED_HOOK_SECRET"),
    blockRelays: Deno.env.get("SEEREAL_BLOCK_RELAYS") === "true",
    blockTypos: Deno.env.get("SEEREAL_BLOCK_TYPOS") !== "false",
    domainOnly: Deno.env.get("SEEREAL_DOMAIN_ONLY") === "true",
    flagAgents: Deno.env.get("SEEREAL_FLAG_AGENTS") === "true",
    blockAgents: Deno.env.get("SEEREAL_BLOCK_AGENTS") === "true",
  })
);
