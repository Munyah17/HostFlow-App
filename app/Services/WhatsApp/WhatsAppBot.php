<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Controllers\Admin\SupportController as AdminSupport;
use App\Services\BillingService;
use App\Services\DomainService;
use App\Services\Notifications\NotificationService;
use App\Services\Settings;

/**
 * WhatsApp chatbot: session-based menu bot that lets clients manage their
 * account from WhatsApp — services, domains, invoices, renewals, domain
 * registration (with availability check + payment link) and support tickets.
 *
 * Conversation state lives in whatsapp_sessions (state + JSON data).
 * Every inbound/outbound message is logged in whatsapp_messages.
 */
final class WhatsAppBot
{
    // Session states
    private const S_IDLE = 'idle';
    private const S_REG_NAME = 'register_name';
    private const S_REG_EMAIL = 'register_email';
    private const S_DOM_NAME = 'domain_name';
    private const S_DOM_YEARS = 'domain_years';
    private const S_DOM_CONFIRM = 'domain_confirm';
    private const S_TICKET_SUBJECT = 'ticket_subject';
    private const S_TICKET_MESSAGE = 'ticket_message';

    /** Entry point for an inbound WhatsApp message. */
    public static function handle(string $phone, string $text, string $waMessageId = '', string $type = 'text'): void
    {
        $phone = (string) (WhatsAppApi::normalize($phone) ?? $phone);
        WhatsAppApi::logInbound($phone, $waMessageId, $type, $text);

        $session = self::session($phone);
        // Auto-link existing customers whose phone matches this WhatsApp number.
        if (empty($session['customer_id'])) {
            $linked = self::linkCustomerByPhone($phone);
            if ($linked) {
                $session['customer_id'] = $linked;
            }
        }

        // Admin mode (PIN-protected staff access) takes over the conversation.
        if (WhatsAppAdmin::isAdminSession($session)) {
            WhatsAppAdmin::handle($phone, $session, $text);
            return;
        }
        $lowerEntry = mb_strtolower(trim($text));
        if (in_array($lowerEntry, ['admin', 'staff', 'panel', 'admin mode'], true)) {
            WhatsAppAdmin::start($phone, $session);
            return;
        }

        $customer = self::customer($session);

        // Unknown number: onboarding flow or human handoff.
        if (!$customer) {
            $lowerUnknown = mb_strtolower(trim($text));
            if (in_array($lowerUnknown, ['cancel', 'back', 'stop'], true)) {
                self::reset($phone);
                self::say($phone, 'No problem! Send any message whenever you are ready.');
                return;
            }
            self::handleUnknown($phone, $session, $text);
            return;
        }

        // Global keywords.
        $lower = mb_strtolower(trim($text));
        if (in_array($lower, ['menu', 'start', 'hi', 'hello', 'hey', 'salam'], true)) {
            self::reset($phone);
            self::sendMenu($phone, $customer);
            return;
        }
        if (in_array($lower, ['cancel', 'back', 'stop'], true)) {
            self::reset($phone);
            self::say($phone, 'Cancelled. What else can I help you with?');
            self::sendMenu($phone, $customer);
            return;
        }

        // State machine.
        match ($session['state']) {
            self::S_DOM_NAME => self::stepDomainName($phone, $session, $customer, $text),
            self::S_DOM_YEARS => self::stepDomainYears($phone, $session, $customer, $text),
            self::S_DOM_CONFIRM => self::stepDomainConfirm($phone, $session, $customer, $text),
            self::S_TICKET_SUBJECT => self::stepTicketSubject($phone, $session, $customer, $text),
            self::S_TICKET_MESSAGE => self::stepTicketMessage($phone, $session, $customer, $text),
            default => self::handleMenuChoice($phone, $session, $customer, $text),
        };
    }

    // ---------------------------------------------------------------- sessions

    private static function session(string $phone): array
    {
        $row = db()->fetch('SELECT * FROM whatsapp_sessions WHERE phone = ?', [$phone]);
        if (!$row) {
            db()->insert('whatsapp_sessions', ['phone' => $phone, 'state' => self::S_IDLE, 'created_at' => now(), 'updated_at' => now()]);
            return ['phone' => $phone, 'customer_id' => null, 'state' => self::S_IDLE, 'data' => null];
        }
        return $row;
    }

    private static function saveSession(string $phone, string $state, array $data = []): void
    {
        db()->query(
            'INSERT INTO whatsapp_sessions (phone, state, data, last_message_at, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW(), NOW())
             ON DUPLICATE KEY UPDATE state = VALUES(state), data = VALUES(data), last_message_at = NOW(), updated_at = NOW()',
            [$phone, $state, $data ? json_encode($data) : null]
        );
    }

    private static function reset(string $phone): void
    {
        self::saveSession($phone, self::S_IDLE);
    }

    private static function customer(array $session): ?array
    {
        if (empty($session['customer_id'])) {
            return null;
        }
        return db()->fetch("SELECT * FROM customers WHERE id = ? AND status = 'active'", [(int) $session['customer_id']]) ?: null;
    }

    /** Match an active customer by phone (handles +263…, 263…, 07… formats). Returns customer id or null. */
    private static function linkCustomerByPhone(string $phone): ?int
    {
        $variants = [$phone, '+' . $phone];
        if (str_starts_with($phone, '263') && strlen($phone) >= 12) {
            $variants[] = '0' . substr($phone, 3); // 2637XXXXXXXX -> 07XXXXXXXX
        }
        $placeholders = implode(',', array_fill(0, count($variants), '?'));
        $row = db()->fetch(
            "SELECT id FROM customers WHERE status = 'active' AND phone IS NOT NULL AND phone <> '' AND phone IN ({$placeholders}) LIMIT 1",
            $variants
        );
        if (!$row) {
            return null;
        }
        db()->query('UPDATE whatsapp_sessions SET customer_id = ? WHERE phone = ?', [(int) $row['id'], $phone]);
        return (int) $row['id'];
    }

    private static function data(array $session): array
    {
        $d = json_decode((string) ($session['data'] ?? ''), true);
        return is_array($d) ? $d : [];
    }

    // ------------------------------------------------------------------ unknown

    private static function handleUnknown(string $phone, array $session, string $text): void
    {
        $lower = mb_strtolower(trim($text));
        if (in_array($lower, ['register', 'signup', 'sign up', 'new account'], true)) {
            self::saveSession($phone, self::S_REG_NAME);
            self::say($phone, 'Great! What is your full name?');
            return;
        }
        if ($session['state'] === self::S_IDLE) {
            self::say($phone, "Hi! 👋 I don't recognize this number yet. Would you like to open an account with " . Settings::get('business_name') . ' so I can help you manage your services, domains and invoices right here?');
            $buttons = [
                ['id' => 'register', 'title' => 'Register account'],
                ['id' => 'human', 'title' => 'Talk to support'],
            ];
            if (WhatsAppAdmin::isStaffPhone($phone)) {
                $buttons[] = ['id' => 'admin', 'title' => 'Admin login'];
            }
            WhatsAppApi::buttons($phone, 'Choose an option:', $buttons);
            return;
        }
        match ($session['state']) {
            self::S_REG_NAME => self::stepRegisterName($phone, $session, $text),
            self::S_REG_EMAIL => self::stepRegisterEmail($phone, $session, $text),
            default => self::handleMenuChoice($phone, $session, null, $text),
        };
    }

    private static function stepRegisterName(string $phone, array $session, string $text): void
    {
        $name = trim($text);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            self::say($phone, 'Please send your full name (3–150 characters).');
            return;
        }
        self::saveSession($phone, self::S_REG_EMAIL, ['name' => $name]);
        self::say($phone, "Thanks, {$name}! Now send the email address you want to use for your account.");
    }

    private static function stepRegisterEmail(string $phone, array $session, string $text): void
    {
        $data = self::data($session);
        $email = strtolower(trim($text));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            self::say($phone, 'That does not look like a valid email address. Please try again.');
            return;
        }
        if (db()->fetchColumn('SELECT id FROM users WHERE email = ?', [$email]) || db()->fetchColumn('SELECT id FROM customers WHERE email = ?', [$email])) {
            self::say($phone, 'An account with that email already exists. Please sign in on the portal or use "Forgot password" to set a new one.');
            self::reset($phone);
            return;
        }
        $name = (string) ($data['name'] ?? 'Customer');
        $customerId = db()->transaction(function ($db) use ($name, $email, $phone) {
            $cid = $db->insert('customers', [
                'full_name' => $name,
                'email' => $email,
                'phone' => '+' . $phone,
                'country' => 'Zimbabwe',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // Random password — the customer sets their own via the reset link below.
            $db->insert('users', [
                'role' => 'client',
                'customer_id' => $cid,
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return $cid;
        });
        // Send a password-reset email so they can set their portal password.
        $user = db()->fetch('SELECT * FROM users WHERE customer_id = ?', [$customerId]);
        if ($user) {
            $token = bin2hex(random_bytes(32));
            db()->insert('password_resets', ['user_id' => $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + 3600), 'created_at' => now()]);
            NotificationService::notifyEmail($email, 'password_reset', ['name' => $name, 'reset_url' => absolute_url('/reset-password/' . $token)], null, true, $customerId);
        }
        NotificationService::notifyCustomer($customerId, 'welcome', [], 'welcome:' . $customerId);
        self::saveSession($phone, self::S_IDLE, []);
        db()->query('UPDATE whatsapp_sessions SET customer_id = ? WHERE phone = ?', [$customerId, $phone]);
        self::say($phone, "🎉 Account created, {$name}! I've emailed you a link to set your portal password. Meanwhile, I can help you right here — what would you like to do?");
        $customer = db()->fetch('SELECT * FROM customers WHERE id = ?', [$customerId]);
        self::sendMenu($phone, $customer);
    }

    // -------------------------------------------------------------------- menu

    private static function handleMenuChoice(string $phone, array $session, ?array $customer, string $text): void
    {
        $choice = trim($text);
        // Interactive replies arrive as ids like "menu_services", "svc_12", "y2".
        if ($customer === null) {
            if (in_array($choice, ['register', 'human', 'admin'], true)) {
                if ($choice === 'register') {
                    self::saveSession($phone, self::S_REG_NAME);
                    self::say($phone, 'Great! What is your full name?');
                } elseif ($choice === 'admin') {
                    WhatsAppAdmin::start($phone, $session);
                } else {
                    self::handoffToHuman($phone, null, $text);
                }
                return;
            }
            self::handleUnknown($phone, $session, $text);
            return;
        }

        $map = [
            'menu_services' => 'services', 'services' => 'services',
            'menu_domains' => 'domains', 'domains' => 'domains',
            'menu_invoices' => 'invoices', 'invoices' => 'invoices',
            'menu_register_domain' => 'register_domain', 'register_domain' => 'register_domain', 'register a domain' => 'register_domain',
            'menu_renew' => 'renew', 'renew' => 'renew',
            'menu_ticket' => 'ticket', 'ticket' => 'ticket', 'support' => 'ticket',
            'menu_tickets' => 'my_tickets', 'my tickets' => 'my_tickets', 'tickets' => 'my_tickets',
            'menu_account' => 'account', 'account' => 'account',
            'menu_password' => 'password', 'password' => 'password', 'reset password' => 'password',
            'menu_human' => 'human', 'human' => 'human',
        ];
        $key = $map[mb_strtolower($choice)] ?? null;

        // Selection ids from list messages.
        if ($key === null && preg_match('/^(svc|dom|inv|ren_svc|ren_dom)_(\d+)$/', $choice, $m)) {
            self::handleSelection($phone, $customer, $m[1], (int) $m[2]);
            return;
        }
        // Domain registration year buttons/lists.
        if ($key === null && preg_match('/^y(\d{1,2})$/', $choice, $m)) {
            self::stepDomainYears($phone, $session, $customer, (string) (int) $m[1]);
            return;
        }
        if ($key === null && in_array($choice, ['confirm', 'yes', 'no', 'cancel_order'], true)) {
            self::stepDomainConfirm($phone, $session, $customer, $choice);
            return;
        }

        match ($key) {
            'services' => self::showServices($phone, $customer),
            'domains' => self::showDomains($phone, $customer),
            'invoices' => self::showInvoices($phone, $customer),
            'register_domain' => self::startDomainRegistration($phone),
            'renew' => self::showRenewals($phone, $customer),
            'ticket' => self::startTicket($phone),
            'my_tickets' => self::showMyTickets($phone, $customer),
            'account' => self::showAccount($phone, $customer),
            'password' => self::sendPasswordReset($phone, $customer),
            'human' => self::handoffToHuman($phone, $customer, $text),
            default => self::sendMenu($phone, $customer, 'I can help with services, domains, invoices, renewals, support and more. Pick an option below 👇'),
        };
    }

    private static function sendMenu(string $phone, array $customer, ?string $intro = null): void
    {
        $name = explode(' ', trim((string) $customer['full_name']))[0] ?? '';
        $body = ($intro ?? ('Hi' . ($name !== '' ? ' ' . $name : '') . '! 👋 What would you like to do?'));
        WhatsAppApi::list($phone, $body, 'Menu', [
            ['id' => 'menu_services', 'title' => 'My services', 'description' => 'Hosting & VPS status'],
            ['id' => 'menu_domains', 'title' => 'My domains', 'description' => 'Domains & expiry'],
            ['id' => 'menu_invoices', 'title' => 'My invoices', 'description' => 'Balances & payments'],
            ['id' => 'menu_register_domain', 'title' => 'Register a domain', 'description' => 'Check & buy a domain'],
            ['id' => 'menu_renew', 'title' => 'Renew something', 'description' => 'Services & domains due'],
            ['id' => 'menu_ticket', 'title' => 'Support ticket', 'description' => 'Get help from our team'],
            ['id' => 'menu_tickets', 'title' => 'My tickets', 'description' => 'Track your requests'],
            ['id' => 'menu_account', 'title' => 'My account', 'description' => 'Balance & portal link'],
            ['id' => 'menu_password', 'title' => 'Reset password', 'description' => 'Portal login help'],
            ['id' => 'menu_human', 'title' => 'Talk to a human', 'description' => 'Staff will reply here'],
        ]);
    }

    // ---------------------------------------------------------------- services

    private static function showServices(string $phone, array $customer): void
    {
        $services = db()->fetchAll(
            "SELECT s.*, p.name AS plan_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id
             WHERE s.customer_id = ? AND s.status NOT IN ('terminated','cancelled') ORDER BY s.domain LIMIT 10",
            [$customer['id']]
        );
        if (!$services) {
            self::say($phone, 'You have no active services yet. You can order hosting on the portal: ' . absolute_url('/client/order'));
            self::sendMenu($phone, $customer);
            return;
        }
        $rows = [];
        foreach ($services as $s) {
            $rows[] = ['id' => 'svc_' . $s['id'], 'title' => str_limit($s['domain'], 24), 'description' => ucfirst($s['type']) . ' · ' . status_label($s['status']) . ($s['next_due_date'] ? ' · due ' . date_fmt($s['next_due_date']) : '')];
        }
        WhatsAppApi::list($phone, 'Your services (' . count($services) . '):', 'View', $rows);
    }

    private static function showServiceDetail(string $phone, array $customer, int $id): void
    {
        $s = db()->fetch('SELECT s.*, p.name AS plan_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id WHERE s.id = ? AND s.customer_id = ?', [$id, $customer['id']]);
        if (!$s) {
            self::say($phone, 'Service not found.');
            return;
        }
        $body = "*{$s['domain']}*
Type: " . ucfirst($s['type']) . " ({$s['plan_name']})
Status: " . status_label($s['status']) . "
Price: " . money($s['price']) . ' / ' . cycle_label($s['billing_cycle']) . "
Next due: " . date_fmt($s['next_due_date']) . '
Portal: ' . absolute_url('/client/services/' . $s['id']);
        $renewable = in_array($s['status'], ['active', 'suspended'], true) && $s['next_due_date'];
        if ($renewable) {
            WhatsAppApi::buttons($phone, $body, [
                ['id' => 'ren_svc_' . $s['id'], 'title' => 'Renew now'],
                ['id' => 'menu', 'title' => 'Menu'],
            ]);
        } else {
            WhatsAppApi::buttons($phone, $body, [['id' => 'menu', 'title' => 'Menu']]);
        }
    }

    // ---------------------------------------------------------------- domains

    private static function showDomains(string $phone, array $customer): void
    {
        $domains = db()->fetchAll(
            "SELECT * FROM domains WHERE customer_id = ? AND status NOT IN ('transferred_away','cancelled') ORDER BY domain LIMIT 10",
            [$customer['id']]
        );
        if (!$domains) {
            self::say($phone, 'You have no domains yet. Tap "Register a domain" to get started.');
            self::sendMenu($phone, $customer);
            return;
        }
        $rows = [];
        foreach ($domains as $d) {
            $rows[] = ['id' => 'dom_' . $d['id'], 'title' => str_limit($d['domain'], 24), 'description' => status_label($d['status']) . ($d['expiry_date'] ? ' · expires ' . date_fmt($d['expiry_date']) : '')];
        }
        WhatsAppApi::list($phone, 'Your domains (' . count($domains) . '):', 'View', $rows);
    }

    private static function showDomainDetail(string $phone, array $customer, int $id): void
    {
        $d = db()->fetch('SELECT * FROM domains WHERE id = ? AND customer_id = ?', [$id, $customer['id']]);
        if (!$d) {
            self::say($phone, 'Domain not found.');
            return;
        }
        $body = "*{$d['domain']}*
Status: " . status_label($d['status']) . "
Registered: " . date_fmt($d['registered_at']) . '
Expires: ' . date_fmt($d['expiry_date']) . '
Renewal: ' . ($d['renewal_price'] > 0 ? money($d['renewal_price']) . ' / year' : '—') . '
Portal: ' . absolute_url('/client/domains/' . $d['id']);
        $renewable = in_array($d['status'], ['active', 'expired'], true) && $d['expiry_date'];
        if ($renewable) {
            WhatsAppApi::buttons($phone, $body, [
                ['id' => 'ren_dom_' . $d['id'], 'title' => 'Renew now'],
                ['id' => 'menu', 'title' => 'Menu'],
            ]);
        } else {
            WhatsAppApi::buttons($phone, $body, [['id' => 'menu', 'title' => 'Menu']]);
        }
    }

    // ---------------------------------------------------------------- invoices

    private static function showInvoices(string $phone, array $customer): void
    {
        $balance = (float) db()->fetchColumn(
            "SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE customer_id = ? AND status IN ('pending','overdue')",
            [$customer['id']]
        );
        $invoices = db()->fetchAll(
            "SELECT * FROM invoices WHERE customer_id = ? AND status IN ('pending','overdue') ORDER BY due_date LIMIT 10",
            [$customer['id']]
        );
        if (!$invoices) {
            self::say($phone, $balance > 0 ? 'You have a balance of ' . money($balance) . ' — our team will send you the invoice details shortly.' : 'You have no unpaid invoices. 🎉');
            self::sendMenu($phone, $customer);
            return;
        }
        $rows = [];
        foreach ($invoices as $i) {
            $due = $i['total'] - $i['amount_paid'];
            $rows[] = ['id' => 'inv_' . $i['id'], 'title' => $i['number'], 'description' => money($due) . ' due ' . date_fmt($i['due_date']) . ' · ' . status_label($i['status'])];
        }
        WhatsAppApi::list($phone, 'Unpaid invoices — total balance ' . money($balance) . ':', 'View', $rows);
    }

    private static function showInvoiceDetail(string $phone, array $customer, int $id): void
    {
        $i = db()->fetch("SELECT * FROM invoices WHERE id = ? AND customer_id = ? AND status IN ('pending','overdue')", [$id, $customer['id']]);
        if (!$i) {
            self::say($phone, 'Invoice not found or already settled.');
            return;
        }
        $due = $i['total'] - $i['amount_paid'];
        $body = "*Invoice {$i['number']}*
Amount due: " . money($due) . " {$i['currency']}
Due date: " . date_fmt($i['due_date']) . "
Status: " . status_label($i['status']) . "

Pay here (sign in with your portal account):\n" . absolute_url('/client/invoices/' . $i['id']);
        WhatsAppApi::buttons($phone, $body, [
            ['id' => 'menu_invoices', 'title' => 'All invoices'],
            ['id' => 'menu', 'title' => 'Menu'],
        ]);
    }

    // ------------------------------------------------------- domain registration

    private static function startDomainRegistration(string $phone): void
    {
        self::saveSession($phone, self::S_DOM_NAME);
        self::say($phone, 'Sure! Send me the domain you want to register (e.g. mybusiness.co.zw).');
    }

    private static function stepDomainName(string $phone, array $session, array $customer, string $text): void
    {
        $domain = strtolower(trim($text));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = rtrim($domain, '/');
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $domain) || mb_strlen($domain) > 253) {
            self::say($phone, 'That does not look like a valid domain name. Try again (e.g. mybusiness.co.zw), or send "cancel".');
            return;
        }
        $tld = DomainService::tldOf($domain);
        $pricing = DomainService::pricingFor($tld);
        if (!$pricing) {
            self::say($phone, "The extension .{$tld} is not sold here. Check the extensions list on the portal: " . absolute_url('/client/domains/order') . ' — or send "cancel".');
            self::reset($phone);
            return;
        }
        // Availability check when the registrar API is enabled.
        $avail = DomainService::checkAvailability($domain);
        if ($avail['available'] === false) {
            self::say($phone, "Sorry, {$domain} is not available" . ($avail['message'] ? " ({$avail['message']})" : '') . '. Try another name, or send "cancel".');
            return;
        }
        self::saveSession($phone, self::S_DOM_YEARS, ['domain' => $domain, 'tld' => $tld]);
        $price = money((float) $pricing['register_price']);
        self::say($phone, "✅ {$domain} is available! Registration is {$price} / year.\nHow many years? Reply with 1–10, or pick below.");
        WhatsAppApi::list($phone, 'Choose registration period:', 'Years', [
            ['id' => 'y1', 'title' => '1 year', 'description' => $price],
            ['id' => 'y2', 'title' => '2 years', 'description' => money((float) $pricing['register_price'] * 2)],
            ['id' => 'y3', 'title' => '3 years', 'description' => money((float) $pricing['register_price'] * 3)],
            ['id' => 'y5', 'title' => '5 years', 'description' => money((float) $pricing['register_price'] * 5)],
        ]);
    }

    private static function stepDomainYears(string $phone, array $session, array $customer, string $text): void
    {
        $data = self::data($session);
        $years = (int) trim($text);
        if ($years < 1 || $years > 10) {
            self::say($phone, 'Please reply with a number between 1 and 10 (years), or send "cancel".');
            return;
        }
        $pricing = DomainService::pricingFor((string) ($data['tld'] ?? ''));
        if (!$pricing) {
            self::reset($phone);
            self::sendMenu($phone, $customer);
            return;
        }
        $price = round((float) $pricing['register_price'] * $years, 2);
        $data['years'] = $years;
        $data['price'] = $price;
        self::saveSession($phone, self::S_DOM_CONFIRM, $data);
        self::say($phone, "Order summary:\nDomain: {$data['domain']}\nPeriod: {$years} year" . ($years > 1 ? 's' : '') . "\nTotal: " . money($price) . "\n\nConfirm this order? Reply YES to continue to payment, or NO to cancel.");
    }

    private static function stepDomainConfirm(string $phone, array $session, array $customer, string $text): void
    {
        $data = self::data($session);
        $choice = mb_strtolower(trim($text));
        if (in_array($choice, ['no', 'cancel', 'cancel_order'], true)) {
            self::reset($phone);
            self::say($phone, 'Order cancelled. Anything else?');
            self::sendMenu($phone, $customer);
            return;
        }
        if (!in_array($choice, ['yes', 'confirm'], true)) {
            self::say($phone, 'Please reply YES to confirm the order, or NO to cancel.');
            return;
        }
        try {
            $result = DomainService::order((int) $customer['id'], (string) $data['domain'], (int) $data['years']);
        } catch (\Throwable $e) {
            self::reset($phone);
            self::say($phone, 'Sorry, the order could not be placed: ' . $e->getMessage());
            self::sendMenu($phone, $customer);
            return;
        }
        self::reset($phone);
        $invoice = db()->fetch('SELECT * FROM invoices WHERE id = ?', [$result['invoice_id']]);
        $body = "✅ Order placed for *{$data['domain']}*!\n\nInvoice {$invoice['number']}: " . money($invoice['total']) . " {$invoice['currency']} (due " . date_fmt($invoice['due_date']) . ")\n\nPay here:\n" . absolute_url('/client/invoices/' . $invoice['id']) . "\n\nYour domain will be registered as soon as payment is received.";
        WhatsAppApi::buttons($phone, $body, [
            ['id' => 'menu_invoices', 'title' => 'My invoices'],
            ['id' => 'menu', 'title' => 'Menu'],
        ]);
    }

    // ------------------------------------------------------------------ renewals

    private static function showRenewals(string $phone, array $customer): void
    {
        $horizon = date('Y-m-d', strtotime('+45 days'));
        $services = db()->fetchAll(
            "SELECT id, domain, type, next_due_date, status FROM services
             WHERE customer_id = ? AND status IN ('active','suspended') AND next_due_date IS NOT NULL AND next_due_date <= ? ORDER BY next_due_date LIMIT 5",
            [$customer['id'], $horizon]
        );
        $domains = db()->fetchAll(
            "SELECT id, domain, expiry_date, status FROM domains
             WHERE customer_id = ? AND status IN ('active','expired') AND expiry_date IS NOT NULL AND expiry_date <= ? ORDER BY expiry_date LIMIT 5",
            [$customer['id'], $horizon]
        );
        if (!$services && !$domains) {
            self::say($phone, 'Nothing is due for renewal in the next 45 days. 🎉');
            self::sendMenu($phone, $customer);
            return;
        }
        $rows = [];
        foreach ($services as $s) {
            $rows[] = ['id' => 'ren_svc_' . $s['id'], 'title' => str_limit($s['domain'], 24), 'description' => ucfirst($s['type']) . ' · due ' . date_fmt($s['next_due_date'])];
        }
        foreach ($domains as $d) {
            $rows[] = ['id' => 'ren_dom_' . $d['id'], 'title' => str_limit($d['domain'], 24), 'description' => 'Domain · expires ' . date_fmt($d['expiry_date'])];
        }
        WhatsAppApi::list($phone, 'Due for renewal soon — pick one:', 'Renew', $rows);
    }

    // ------------------------------------------------------------------- tickets

    private static function startTicket(string $phone): void
    {
        self::saveSession($phone, self::S_TICKET_SUBJECT);
        self::say($phone, 'I can open a support ticket for you. What is it about? (one line, e.g. "Website is down")');
    }

    private static function stepTicketSubject(string $phone, array $session, array $customer, string $text): void
    {
        $subject = trim($text);
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 190) {
            self::say($phone, 'Please send a short subject (3–190 characters), or "cancel".');
            return;
        }
        self::saveSession($phone, self::S_TICKET_MESSAGE, ['subject' => $subject]);
        self::say($phone, 'Got it. Now describe the issue in a few sentences.');
    }

    private static function stepTicketMessage(string $phone, array $session, array $customer, string $text): void
    {
        $data = self::data($session);
        $message = trim($text);
        if (mb_strlen($message) < 5 || mb_strlen($message) > 20000) {
            self::say($phone, 'Please send a longer description (at least 5 characters), or "cancel".');
            return;
        }
        $subject = (string) ($data['subject'] ?? 'WhatsApp support request');
        $id = AdminSupport::createTicket((int) $customer['id'], null, $subject, 'General', 'normal', $message, null, 'client');
        $ticket = db()->fetch('SELECT * FROM support_tickets WHERE id = ?', [$id]);
        NotificationService::alertStaff('New ticket ' . $ticket['number'] . ': ' . $ticket['subject'], $message);
        self::reset($phone);
        self::say($phone, "✅ Ticket {$ticket['number']} opened: \"{$ticket['subject']}\". Our team will reply here and by email. Track it on the portal: " . absolute_url('/client/support/' . $id));
        self::sendMenu($phone, $customer);
    }

    // ------------------------------------------------------------- my tickets

    private static function showMyTickets(string $phone, array $customer): void
    {
        $tickets = db()->fetchAll(
            "SELECT * FROM support_tickets WHERE customer_id = ? AND status NOT IN ('closed') ORDER BY updated_at DESC LIMIT 10",
            [$customer['id']]
        );
        if (!$tickets) {
            self::say($phone, 'You have no open tickets. Need help? Tap "Support ticket" to open one.');
            self::sendMenu($phone, $customer);
            return;
        }
        $body = "🎫 *Your tickets*\n";
        foreach ($tickets as $t) {
            $body .= "• {$t['number']} — {$t['subject']}\n  " . status_label($t['status']) . ' · updated ' . date_fmt($t['updated_at']) . "\n";
        }
        $body .= "\nPortal: " . absolute_url('/client/support');
        self::say($phone, $body);
        self::sendMenu($phone, $customer);
    }

    // ------------------------------------------------------------ password reset

    private static function sendPasswordReset(string $phone, array $customer): void
    {
        $user = db()->fetch("SELECT * FROM users WHERE customer_id = ? AND role = 'client'", [$customer['id']]);
        if (!$user) {
            self::say($phone, 'No portal login is linked to your account yet. Please contact support.');
            self::sendMenu($phone, $customer);
            return;
        }
        $token = bin2hex(random_bytes(32));
        db()->insert('password_resets', ['user_id' => $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + 3600), 'created_at' => now()]);
        NotificationService::notifyEmail($customer['email'], 'password_reset', ['name' => $customer['full_name'], 'reset_url' => absolute_url('/reset-password/' . $token)], null, true, (int) $customer['id']);
        self::say($phone, "✅ I've emailed a password reset link to {$customer['email']}. It expires in 1 hour. Check your inbox (and spam folder).");
        self::sendMenu($phone, $customer);
    }

    // ------------------------------------------------------------------ account

    private static function showAccount(string $phone, array $customer): void
    {
        $balance = (float) db()->fetchColumn(
            "SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE customer_id = ? AND status IN ('pending','overdue')",
            [$customer['id']]
        );
        $services = (int) db()->fetchColumn("SELECT COUNT(*) FROM services WHERE customer_id = ? AND status NOT IN ('terminated','cancelled')", [$customer['id']]);
        $domains = (int) db()->fetchColumn("SELECT COUNT(*) FROM domains WHERE customer_id = ? AND status NOT IN ('transferred_away','cancelled')", [$customer['id']]);
        $body = "*Your account*\nName: {$customer['full_name']}\nEmail: {$customer['email']}\nServices: {$services} · Domains: {$domains}\nOutstanding balance: " . money($balance) . "\n\nPortal: " . absolute_url('/client');
        WhatsAppApi::buttons($phone, $body, [
            ['id' => 'menu_invoices', 'title' => 'My invoices'],
            ['id' => 'menu', 'title' => 'Menu'],
        ]);
    }

    // -------------------------------------------------------------------- human

    private static function handoffToHuman(string $phone, ?array $customer, string $text): void
    {
        if ($customer) {
            $id = AdminSupport::createTicket((int) $customer['id'], null, 'WhatsApp: talk to a human', 'General', 'normal', 'Customer requested a human via WhatsApp. Last message: ' . mb_substr($text, 0, 500), null, 'client');
            $ticket = db()->fetch('SELECT * FROM support_tickets WHERE id = ?', [$id]);
            NotificationService::alertStaff('WhatsApp handoff — ticket ' . $ticket['number'], "Customer #{$customer['id']} ({$customer['full_name']}, {$phone}) asked to talk to a human.");
            self::reset($phone);
            self::say($phone, "Done — I've flagged this for our team (ticket {$ticket['number']}). A staff member will reply to you right here on WhatsApp. Anything else in the meantime?");
            self::sendMenu($phone, $customer);
        } else {
            NotificationService::alertStaff('WhatsApp message from unknown number', "New WhatsApp contact {$phone} asked to talk to a human. Message: " . mb_substr($text, 0, 500));
            self::say($phone, "Thanks! I've passed your number to our team — someone will reach out to you on WhatsApp shortly. You can also register an account to manage everything yourself: reply REGISTER.");
        }
    }

    // ---------------------------------------------------------------- selections

    private static function handleSelection(string $phone, array $customer, string $kind, int $id): void
    {
        match ($kind) {
            'svc' => self::showServiceDetail($phone, $customer, $id),
            'dom' => self::showDomainDetail($phone, $customer, $id),
            'inv' => self::showInvoiceDetail($phone, $customer, $id),
            'ren_svc' => self::renewService($phone, $customer, $id),
            'ren_dom' => self::renewDomain($phone, $customer, $id),
            default => self::sendMenu($phone, $customer),
        };
    }

    private static function renewService(string $phone, array $customer, int $id): void
    {
        $s = db()->fetch('SELECT * FROM services WHERE id = ? AND customer_id = ?', [$id, $customer['id']]);
        if (!$s) {
            self::say($phone, 'Service not found.');
            return;
        }
        $invoiceId = BillingService::generateRenewal($id, force: true);
        if (!$invoiceId) {
            self::say($phone, "{$s['domain']} is not due for renewal yet.");
            self::sendMenu($phone, $customer);
            return;
        }
        $invoice = db()->fetch('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        self::say($phone, "✅ Renewal invoice {$invoice['number']} for {$s['domain']}: " . money($invoice['total']) . " {$invoice['currency']}\n\nPay here:\n" . absolute_url('/client/invoices/' . $invoiceId));
        self::sendMenu($phone, $customer);
    }

    private static function renewDomain(string $phone, array $customer, int $id): void
    {
        $d = db()->fetch('SELECT * FROM domains WHERE id = ? AND customer_id = ?', [$id, $customer['id']]);
        if (!$d) {
            self::say($phone, 'Domain not found.');
            return;
        }
        $invoiceId = DomainService::generateRenewal($id, force: true);
        if (!$invoiceId) {
            self::say($phone, "{$d['domain']} is not due for renewal yet.");
            self::sendMenu($phone, $customer);
            return;
        }
        $invoice = db()->fetch('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        self::say($phone, "✅ Renewal invoice {$invoice['number']} for {$d['domain']}: " . money($invoice['total']) . " {$invoice['currency']}\n\nPay here:\n" . absolute_url('/client/invoices/' . $invoiceId));
        self::sendMenu($phone, $customer);
    }

    // ------------------------------------------------------------------- helpers

    private static function say(string $phone, string $body): void
    {
        WhatsAppApi::text($phone, $body);
    }
}
