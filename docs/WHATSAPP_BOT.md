# WhatsApp Chatbot — Setup & Operations

HostFlow includes a WhatsApp chatbot (Meta Cloud API) that lets clients manage
their account by chatting: services, domains, invoices, renewals, domain
registration and support tickets — including purchasing (domain orders create
invoices with payment links).

## What the bot can do

| Client asks | Bot does |
|---|---|
| My services | Lists services, shows status/price/next due, renew button |
| My domains | Lists domains, expiry, renewal price, renew button |
| My invoices | Lists unpaid invoices with balances, pay links |
| Register a domain | Validates name, checks availability (registrar API when enabled), picks years, confirms, creates order + invoice, sends payment link |
| Renew something | Lists services/domains due within 45 days, generates renewal invoice, sends payment link |
| Support ticket | Collects subject + message, opens a ticket, alerts staff |
| My account | Balance, counts, portal link |
| Talk to a human | Opens a handoff ticket, alerts staff; staff reply from the WhatsApp admin page |
| (unknown number) | Offers account registration (name + email → portal password reset email) or human handoff |

## Setup

1. **Meta app** — Meta for Developers → create app → add WhatsApp product.
2. **Credentials** — Settings → Notifications (WhatsApp):
   - Phone number ID, access token (permanent System User token), business number.
   - **Webhook verify token** — any random string you choose.
   - **App secret** — from the Meta app (enables webhook signature verification).
   - Enable "Send WhatsApp notifications" and "Enable the WhatsApp chatbot".
3. **Webhook** — Meta app → WhatsApp → Configuration → Callback URL:
   `https://your-domain/webhooks/whatsapp`, verify token = the one above.
   Subscribe to the `messages` field.
4. **Test** — message your business number from a phone whose number matches a
   customer record (or register via the bot).

## Staff side

- **Manage → WhatsApp** — all conversations, message log, manual replies
  (sent as "Staff" in the thread; the bot keeps handling new messages).
- Handoffs and tickets created by the bot appear in Support like normal tickets.

## Admin mode (PIN-protected)

Staff can run the whole operation from WhatsApp:

1. **Set the admin PIN** — Settings → Notifications → "WhatsApp admin PIN"
   (stored as a password hash; leave blank to keep the current one).
2. **Add staff phone numbers** — Staff → Administrators → each account has a
   "WhatsApp number" field (migration `2026_11_30_000012` adds `users.phone`).
3. **In chat** — the staff member sends `admin` (or taps "Admin login" on an
   unrecognized number), enters the PIN, and gets the admin menu:
   - Dashboard (customers, services, unpaid invoices, open tickets, collections)
   - Find customer (search → invoices / services)
   - Invoices (unpaid list + detail)
   - Services (recent list → suspend / unsuspend via ProvisioningService)
   - Support tickets (open list → view → reply; reply notifies the customer)
   - Payments (recent 10)
   - `exit` / `lock` / `client` leaves admin mode; `menu` returns to the admin menu.

PIN attempts are limited to 5 per session; a wrong PIN 5 times locks admin mode
until `admin` is sent again. Admin actions are audit-logged where the underlying
service logs them (suspend/unsuspend go through ProvisioningService).

## Notes

- Payment links point to the client portal (login required). In-chat payment
  (Paynow mobile prompt) is a possible future enhancement.
- Domain registration via the bot uses the same flow as the portal: availability
  check → order → invoice → payment → registrar API (when Nivacity is enabled).
- All messages are logged in `whatsapp_messages`; conversation state in
  `whatsapp_sessions` (migration `2026_11_28_000011`).
