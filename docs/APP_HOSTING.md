# App hosting (Vercel + Supabase)

Sells managed hosting for small client web apps. Each `app` service = one
Vercel project + one isolated Postgres **schema** inside a single shared
Supabase Pro project (the $25/mo project is sublet as up to `max_slots`
schemas — default 4, ~$25 cost vs $25×N revenue).

## How it maps onto HostFlow

- Plan type `app` (Plans & Pricing → Type: "App hosting")
- Provider type `vercel_supabase` (Integrations → Add hosting server)
- Provisioning/suspend/terminate reuse the standard service pipeline:
  - provision → `CREATE SCHEMA` via Supabase Management API + `POST /v10/projects` on Vercel
  - suspend → `POST /v1/projects/{id}/pause` (Vercel pauses the deployment; schema/data retained)
  - terminate → Vercel project DELETE + `DROP SCHEMA ... CASCADE`

## Provider credentials

Stored as encrypted JSON in `hosting_providers.api_token` (entered via the
"Credentials JSON" field on the provider form):

```json
{
  "vercel_token": "Vercel team access token",
  "vercel_team_id": "team_... (optional)",
  "supabase_token": "Supabase personal access token (Management API)",
  "supabase_project_ref": "ref of the shared Pro project",
  "supabase_org_id": "org id (optional)",
  "max_slots": 4
}
```

Get tokens: Vercel → Account Settings → Tokens (scope to the team);
Supabase → Account → Access Tokens. Project ref is in the Supabase
dashboard URL (`supabase.com/dashboard/project/<ref>`).

## Limits (by design — small apps only)

- All slots share one Supabase project's auth pool, compute and bandwidth.
- The "2 GB per client" figure is a logical allotment tracked in the UI,
  not a hard Postgres quota.
- Custom domains must be attached to the Vercel project manually (or via
  Vercel dashboard); the app does not yet automate DNS/domain attach.
- Client "login" links to the Vercel dashboard — there is no SSO.
