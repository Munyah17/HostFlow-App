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

## Admin dashboard

`/app-hosting` is a dedicated dashboard: per-provider slot usage
(X of max slots free), active/suspended counts, and live per-app
database size (queried from the schema via the Supabase Management API).

The service detail page (`/hosting/view/{id}`) shows the app slug, DB
size, attached domains, and attach/remove domain forms.

## Client portal (white-label)

Clients see "App hosting" — never Vercel or Supabase. The service page
shows the live URL and a **custom domain manager**: clients attach their
own domain (e.g. `app.client.co.zw`); DNS verification instructions are
shown. The raw Vercel control-panel link is hidden for app services.

## Limits (by design — small apps only)

- All slots share one Supabase project's auth pool, compute and bandwidth.
- The "2 GB per client" figure is a logical allotment tracked in the UI,
  not a hard Postgres quota.
- Domain attach calls the Vercel API; DNS must still be pointed manually
  (A → 76.76.21.21 or CNAME → cname.vercel-dns.com).
