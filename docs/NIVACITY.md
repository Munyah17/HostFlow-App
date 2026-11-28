# Nivacity Registrar API — Integration Checklist

HostFlow is pre-wired for Nivacity's domain API. The client lives in
`app/Services/Domains/NivacityRegistrar.php`; everything API-specific is
isolated there so adjustments are one-file changes.

## When Nivacity sends the API docs

1. **Base URL** — Settings → Domain registrar → "Nivacity API base URL"
   (default placeholder: `https://api.nivacity.com`).
2. **Auth** — Settings → Domain registrar → API key / secret (encrypted at rest).
   If they use a different scheme (Bearer only, HMAC signing, OAuth), update
   `NivacityRegistrar::request()` headers.
3. **Endpoints** — update `NivacityRegistrar::ENDPOINTS` to match their paths:
   - `ping` — connection test
   - `check` — availability (+ price)
   - `register` — register domain (years + registrant contact)
   - `domain` — get domain status/expiry/nameservers
   - `renew` — renew domain
   - `nameservers` — set nameservers
4. **Response shapes** — the parser accepts common envelopes
   (`data`/`result` unwrap, `available`/`price`/`expiry_date`/`reference` keys).
   Adjust `checkAvailability()`, `register()`, `renew()`, `getDomain()` if their
   JSON differs.
5. **Registrant contact** — fill Settings → Domain registrar → registrant
   fields (name, email, phone, address, country). Falls back to the customer's
   name/email when incomplete.

## How the flow works (API mode)

1. Client orders a domain → HostFlow checks availability at Nivacity and
   refuses taken domains.
2. Invoice paid → `domain.register` job → Nivacity register API → domain
   activated with registrar reference + expiry. Failures retry 3× then alert
   staff (manual fallback remains).
3. Renewal invoice paid → `domain.renew` job → Nivacity renew API → expiry
   extended only after registrar confirmation.
4. Admin can also trigger **Register via API** / **Sync from registrar**
   manually on the domain page.

## Manual mode (default until credentials arrive)

Settings → Domain registrar → "Manual" keeps the existing workflow:
payment → staff registers at the Nivacity panel → "Mark as registered".
