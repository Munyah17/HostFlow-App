<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Services\Notifications\NotificationService;
use App\Services\ProvisioningService;
use App\Services\Settings;

/**
 * WhatsApp admin mode: PIN-protected staff access to the operation from chat.
 *
 * A staff member (users.role admin/super_admin with a matching phone number)
 * sends "admin"/"staff"/"panel", enters the admin PIN (Settings → Notifications),
 * and gets a menu covering the whole operation: dashboard, customers, invoices,
 * services (suspend/unsuspend), support tickets (view + reply) and payments.
 *
 * Session state lives in whatsapp_sessions like the client bot; the admin flag
 * and user id are stored in the session data JSON.
 */
final class WhatsAppAdmin
{
    public const S_PIN = 'admin_pin';
    public const S_SEARCH = 'admin_customer_search';
    public const S_TICKET_REPLY = 'admin_ticket_reply';

    private const MAX_PIN_ATTEMPTS = 5;

    /** True when this session is in (or entering) admin mode. */
    public static function isAdminSession(array $session): bool
    {
        $data = json_decode((string) ($session['data'] ?? ''), true);
        return is_array($data) && (($data['mode'] ?? '') === 'admin' || in_array($session['state'] ?? '', [self::S_PIN, self::S_SEARCH, self::S_TICKET_REPLY], true));
    }

    /** Entry point: staff member requests admin access. */
    public static function start(string $phone, array $session): void
    {
        $staff = self::staffByPhone($phone);
        if (!$staff) {
            self::say($phone, 'Admin access is restricted to registered staff numbers. If you are staff, ask a Super Admin to add your WhatsApp number under Staff → Administrators.');
            return;
        }
        $pinHash = (string) Settings::get('whatsapp_admin_pin', '');
        if ($pinHash === '') {
            self::say($phone, 'Admin mode is not configured yet. A Super Admin must set the WhatsApp admin PIN in Settings → Notifications first.');
            return;
        }
        self::save($phone, self::S_PIN, ['mode' => 'admin', 'admin_uid' => (int) $staff['id'], 'pin_attempts' => 0]);
        self::say($phone, '🔐 Admin mode — enter your PIN to continue. (Send "cancel" to abort.)');
    }

    /** Route an inbound message while in admin mode. */
    public static function handle(string $phone, array $session, string $text): void
    {
        $data = json_decode((string) ($session['data'] ?? ''), true);
        $data = is_array($data) ? $data : [];
        $lower = mb_strtolower(trim($text));

        // Global admin keywords.
        if (in_array($lower, ['exit', 'lock', 'logout', 'client'], true)) {
            self::exitAdmin($phone);
            return;
        }
        if ($lower === 'menu') {
            if ($session['state'] === self::S_PIN) {
                self::say($phone, 'Please enter your admin PIN first, or send "cancel" to abort.');
                return;
            }
            self::save($phone, self::S_IDLE_ADMIN, $data);
            self::sendMenu($phone, $data);
            return;
        }
        if (in_array($lower, ['cancel', 'back', 'stop'], true)) {
            if ($session['state'] === self::S_PIN) {
                self::exitAdmin($phone);
            } else {
                self::save($phone, self::S_IDLE_ADMIN, $data);
                self::sendMenu($phone, $data);
            }
            return;
        }

        match ($session['state']) {
            self::S_PIN => self::stepPin($phone, $data, $text),
            self::S_SEARCH => self::stepCustomerSearch($phone, $data, $text),
            self::S_TICKET_REPLY => self::stepTicketReply($phone, $data, $text),
            default => self::handleChoice($phone, $data, $text),
        };
    }

    // ------------------------------------------------------------------ unlock

    private static function stepPin(string $phone, array $data, string $text): void
    {
        $attempts = (int) ($data['pin_attempts'] ?? 0) + 1;
        $hash = (string) Settings::get('whatsapp_admin_pin', '');
        if ($hash !== '' && password_verify(trim($text), $hash)) {
            unset($data['pin_attempts']);
            self::save($phone, self::S_IDLE_ADMIN, $data);
            $staff = db()->fetch('SELECT name, role FROM users WHERE id = ?', [(int) ($data['admin_uid'] ?? 0)]);
            self::say($phone, '✅ Welcome back' . ($staff ? ', ' . explode(' ', $staff['name'])[0] : '') . '! Admin mode unlocked.');
            self::sendMenu($phone, $data);
            return;
        }
        if ($attempts >= self::MAX_PIN_ATTEMPTS) {
            self::save($phone, 'idle', []);
            self::say($phone, 'Too many incorrect PIN attempts. Admin mode locked — send "admin" to try again later.');
            return;
        }
        $data['pin_attempts'] = $attempts;
        self::save($phone, self::S_PIN, $data);
        self::say($phone, "Incorrect PIN ({$attempts}/" . self::MAX_PIN_ATTEMPTS . ' attempts left). Try again or send "cancel".');
    }

    private static function exitAdmin(string $phone): void
    {
        self::save($phone, 'idle', []);
        self::say($phone, 'Admin mode locked. 🔒');
    }

    // -------------------------------------------------------------------- menu

    private const S_IDLE_ADMIN = 'admin_idle';

    private static function sendMenu(string $phone, array $data): void
    {
        WhatsAppApi::list($phone, '🛠 *Admin panel* — what do you need?', 'Admin menu', [
            ['id' => 'adm_dash', 'title' => 'Dashboard', 'description' => 'Today\'s numbers at a glance'],
            ['id' => 'adm_customers', 'title' => 'Find customer', 'description' => 'Search by name, email or phone'],
            ['id' => 'adm_invoices', 'title' => 'Invoices', 'description' => 'Recent & unpaid invoices'],
            ['id' => 'adm_services', 'title' => 'Services', 'description' => 'Recent services, suspend/unsuspend'],
            ['id' => 'adm_tickets', 'title' => 'Support tickets', 'description' => 'Open tickets & replies'],
            ['id' => 'adm_payments', 'title' => 'Payments', 'description' => 'Recent payments received'],
            ['id' => 'adm_exit', 'title' => 'Exit admin mode', 'description' => 'Back to client mode'],
        ]);
    }

    private static function handleChoice(string $phone, array $data, string $text): void
    {
        $choice = trim($text);
        $map = [
            'adm_dash' => 'dash', 'dashboard' => 'dash',
            'adm_customers' => 'customers', 'customers' => 'customers', 'find customer' => 'customers',
            'adm_invoices' => 'invoices', 'invoices' => 'invoices',
            'adm_services' => 'services', 'services' => 'services',
            'adm_tickets' => 'tickets', 'tickets' => 'tickets',
            'adm_payments' => 'payments', 'payments' => 'payments',
            'adm_exit' => 'exit', 'exit' => 'exit',
            'adm_menu' => 'menu', 'menu' => 'menu',
        ];
        $key = $map[mb_strtolower($choice)] ?? null;

        // Selection ids: adm_<kind>_<id>
        if ($key === null && preg_match('/^adm_([a-z]+)_(\d+)$/', $choice, $m)) {
            self::handleSelection($phone, $data, $m[1], (int) $m[2]);
            return;
        }

        match ($key) {
            'dash' => self::showDashboard($phone),
            'customers' => self::startCustomerSearch($phone, $data),
            'invoices' => self::showInvoices($phone),
            'services' => self::showServices($phone),
            'tickets' => self::showTickets($phone),
            'payments' => self::showPayments($phone),
            'exit' => self::exitAdmin($phone),
            'menu' => self::sendMenu($phone, $data),
            default => self::sendMenu($phone, $data),
        };
    }

    private static function handleSelection(string $phone, array $data, string $kind, int $id): void
    {
        match ($kind) {
            'cust' => self::showCustomer($phone, $data, $id),
            'cinv' => self::showCustomerInvoices($phone, $data, $id),
            'csvc' => self::showCustomerServices($phone, $data, $id),
            'inv' => self::showInvoice($phone, $data, $id),
            'svc' => self::showService($phone, $data, $id),
            'sus' => self::suspendService($phone, $data, $id),
            'uns' => self::unsuspendService($phone, $data, $id),
            'tick' => self::showTicket($phone, $data, $id),
            'trep' => self::startTicketReply($phone, $data, $id),
            default => self::sendMenu($phone, $data),
        };
    }

    // -------------------------------------------------------------- dashboard

    private static function showDashboard(string $phone): void
    {
        $customers = (int) db()->fetchColumn("SELECT COUNT(*) FROM customers WHERE status = 'active'");
        $services = (int) db()->fetchColumn("SELECT COUNT(*) FROM services WHERE status NOT IN ('terminated','cancelled')");
        $domains = (int) db()->fetchColumn("SELECT COUNT(*) FROM domains WHERE status NOT IN ('transferred_away','cancelled')");
        $unpaid = (float) db()->fetchColumn("SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE status IN ('pending','overdue')");
        $unpaidCount = (int) db()->fetchColumn("SELECT COUNT(*) FROM invoices WHERE status IN ('pending','overdue')");
        $openTickets = (int) db()->fetchColumn("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','pending')");
        $today = db()->fetch("SELECT COALESCE(SUM(amount),0) AS total, COUNT(*) AS n FROM payments WHERE status = 'completed' AND DATE(created_at) = CURDATE()");
        $month = db()->fetch("SELECT COALESCE(SUM(amount),0) AS total FROM payments WHERE status = 'completed' AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())");
        $body = "📊 *Dashboard*
Customers: {$customers} active
Services: {$services} · Domains: {$domains}
Unpaid invoices: " . money($unpaid) . " ({$unpaidCount})
Open tickets: {$openTickets}
Collected today: " . money((float) $today['total']) . " ({$today['n']})
Collected this month: " . money((float) $month['total']);
        self::say($phone, $body);
    }

    // --------------------------------------------------------------- customers

    private static function startCustomerSearch(string $phone, array $data): void
    {
        self::save($phone, self::S_SEARCH, $data);
        self::say($phone, 'Send a name, email or phone number to search for a customer.');
    }

    private static function stepCustomerSearch(string $phone, array $data, string $text): void
    {
        $q = trim($text);
        if (mb_strlen($q) < 2) {
            self::say($phone, 'Please send at least 2 characters to search, or "cancel".');
            return;
        }
        $like = '%' . $q . '%';
        $rows = db()->fetchAll(
            "SELECT id, full_name, business_name, email, phone, status FROM customers
             WHERE full_name LIKE ? OR business_name LIKE ? OR email LIKE ? OR phone LIKE ?
             ORDER BY full_name LIMIT 10",
            [$like, $like, $like, $like]
        );
        if (!$rows) {
            self::say($phone, "No customers match \"{$q}\". Try another search or send \"cancel\".");
            return;
        }
        $items = [];
        foreach ($rows as $c) {
            $items[] = ['id' => 'adm_cust_' . $c['id'], 'title' => str_limit($c['business_name'] ?: $c['full_name'], 24), 'description' => $c['email'] . ' · ' . status_label($c['status'])];
        }
        WhatsAppApi::list($phone, 'Customers matching "' . $q . '":', 'Results', $items);
    }

    private static function showCustomer(string $phone, array $data, int $id): void
    {
        $c = db()->fetch('SELECT * FROM customers WHERE id = ?', [$id]);
        if (!$c) {
            self::say($phone, 'Customer not found.');
            return;
        }
        $balance = (float) db()->fetchColumn("SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE customer_id = ? AND status IN ('pending','overdue')", [$id]);
        $services = (int) db()->fetchColumn("SELECT COUNT(*) FROM services WHERE customer_id = ? AND status NOT IN ('terminated','cancelled')", [$id]);
        $domains = (int) db()->fetchColumn("SELECT COUNT(*) FROM domains WHERE customer_id = ? AND status NOT IN ('transferred_away','cancelled')", [$id]);
        $body = "👤 *" . ($c['business_name'] ?: $c['full_name']) . "*
Email: {$c['email']}
Phone: " . ($c['phone'] ?: '—') . "
Status: " . status_label($c['status']) . "
Services: {$services} · Domains: {$domains}
Balance due: " . money($balance) . "
Portal: " . absolute_url('/customers/view/' . $id);
        WhatsAppApi::buttons($phone, $body, [
            ['id' => 'adm_cinv_' . $id, 'title' => 'Invoices'],
            ['id' => 'adm_csvc_' . $id, 'title' => 'Services'],
            ['id' => 'adm_menu', 'title' => 'Menu'],
        ]);
    }

    private static function showCustomerInvoices(string $phone, array $data, int $customerId): void
    {
        $rows = db()->fetchAll('SELECT * FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 10', [$customerId]);
        if (!$rows) {
            self::say($phone, 'No invoices for this customer.');
            return;
        }
        $items = [];
        foreach ($rows as $i) {
            $items[] = ['id' => 'adm_inv_' . $i['id'], 'title' => $i['number'], 'description' => money($i['total'] - $i['amount_paid']) . ' due · ' . status_label($i['status'])];
        }
        WhatsAppApi::list($phone, 'Invoices for customer #' . $customerId . ':', 'Invoices', $items);
    }

    private static function showCustomerServices(string $phone, array $data, int $customerId): void
    {
        $rows = db()->fetchAll(
            "SELECT s.*, p.name AS plan_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id
             WHERE s.customer_id = ? AND s.status NOT IN ('terminated','cancelled') ORDER BY s.domain LIMIT 10",
            [$customerId]
        );
        if (!$rows) {
            self::say($phone, 'No active services for this customer.');
            return;
        }
        $items = [];
        foreach ($rows as $s) {
            $items[] = ['id' => 'adm_svc_' . $s['id'], 'title' => str_limit($s['domain'], 24), 'description' => ucfirst($s['type']) . ' · ' . status_label($s['status'])];
        }
        WhatsAppApi::list($phone, 'Services for customer #' . $customerId . ':', 'Services', $items);
    }

    // ---------------------------------------------------------------- invoices

    private static function showInvoices(string $phone): void
    {
        $rows = db()->fetchAll(
            "SELECT i.*, c.full_name, c.business_name FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE i.status IN ('pending','overdue') ORDER BY i.due_date LIMIT 10"
        );
        if (!$rows) {
            self::say($phone, 'No unpaid invoices. 🎉');
            return;
        }
        $items = [];
        foreach ($rows as $i) {
            $items[] = ['id' => 'adm_inv_' . $i['id'], 'title' => $i['number'], 'description' => ($i['business_name'] ?: $i['full_name']) . ' · ' . money($i['total'] - $i['amount_paid']) . ' due ' . date_fmt($i['due_date'])];
        }
        WhatsAppApi::list($phone, 'Unpaid invoices:', 'Invoices', $items);
    }

    private static function showInvoice(string $phone, array $data, int $id): void
    {
        $i = db()->fetch('SELECT i.*, c.full_name, c.business_name, c.email FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ?', [$id]);
        if (!$i) {
            self::say($phone, 'Invoice not found.');
            return;
        }
        $items = db()->fetchAll('SELECT description, quantity, unit_price, total FROM invoice_items WHERE invoice_id = ?', [$id]);
        $lines = '';
        foreach (array_slice($items, 0, 5) as $it) {
            $lines .= "• {$it['description']} — " . money($it['total']) . "\n";
        }
        $body = "🧾 *Invoice {$i['number']}*
Customer: " . ($i['business_name'] ?: $i['full_name']) . "
Total: " . money($i['total']) . " {$i['currency']} · Paid: " . money($i['amount_paid']) . "
Status: " . status_label($i['status']) . " · Due: " . date_fmt($i['due_date']) . "
{$lines}
Portal: " . absolute_url('/billing/invoices/view/' . $id);
        self::say($phone, $body);
    }

    // ---------------------------------------------------------------- services

    private static function showServices(string $phone): void
    {
        $rows = db()->fetchAll(
            "SELECT s.*, p.name AS plan_name, c.full_name, c.business_name FROM services s
             JOIN hosting_plans p ON p.id = s.plan_id JOIN customers c ON c.id = s.customer_id
             WHERE s.status NOT IN ('terminated','cancelled') ORDER BY s.updated_at DESC LIMIT 10"
        );
        if (!$rows) {
            self::say($phone, 'No services found.');
            return;
        }
        $items = [];
        foreach ($rows as $s) {
            $items[] = ['id' => 'adm_svc_' . $s['id'], 'title' => str_limit($s['domain'], 24), 'description' => ($s['business_name'] ?: $s['full_name']) . ' · ' . status_label($s['status'])];
        }
        WhatsAppApi::list($phone, 'Recent services:', 'Services', $items);
    }

    private static function showService(string $phone, array $data, int $id): void
    {
        $s = db()->fetch('SELECT s.*, p.name AS plan_name, c.full_name, c.business_name FROM services s JOIN hosting_plans p ON p.id = s.plan_id JOIN customers c ON c.id = s.customer_id WHERE s.id = ?', [$id]);
        if (!$s) {
            self::say($phone, 'Service not found.');
            return;
        }
        $body = "🖥 *{$s['domain']}*
Customer: " . ($s['business_name'] ?: $s['full_name']) . "
Type: " . ucfirst($s['type']) . " ({$s['plan_name']})
Status: " . status_label($s['status']) . "
Price: " . money($s['price']) . ' / ' . cycle_label($s['billing_cycle']) . "
Next due: " . date_fmt($s['next_due_date']) . "
Portal: " . absolute_url('/hosting/view/' . $id);
        $buttons = [['id' => 'adm_menu', 'title' => 'Menu']];
        if ($s['status'] === 'active') {
            array_unshift($buttons, ['id' => 'adm_sus_' . $id, 'title' => 'Suspend']);
        } elseif ($s['status'] === 'suspended') {
            array_unshift($buttons, ['id' => 'adm_uns_' . $id, 'title' => 'Unsuspend']);
        }
        WhatsAppApi::buttons($phone, $body, $buttons);
    }

    private static function suspendService(string $phone, array $data, int $id): void
    {
        $staff = db()->fetch('SELECT name FROM users WHERE id = ?', [(int) ($data['admin_uid'] ?? 0)]);
        $r = ProvisioningService::suspend($id, 'Suspended via WhatsApp by ' . ($staff['name'] ?? 'staff'), 'manual', false);
        self::say($phone, ($r['success'] ? '✅ ' : '❌ ') . $r['message']);
        self::showService($phone, $data, $id);
    }

    private static function unsuspendService(string $phone, array $data, int $id): void
    {
        $r = ProvisioningService::unsuspend($id, 'Reactivated via WhatsApp', false);
        self::say($phone, ($r['success'] ? '✅ ' : '❌ ') . $r['message']);
        self::showService($phone, $data, $id);
    }

    // ----------------------------------------------------------------- tickets

    private static function showTickets(string $phone): void
    {
        $rows = db()->fetchAll(
            "SELECT t.*, c.full_name, c.business_name FROM support_tickets t JOIN customers c ON c.id = t.customer_id
             WHERE t.status IN ('open','pending') ORDER BY t.updated_at DESC LIMIT 10"
        );
        if (!$rows) {
            self::say($phone, 'No open tickets. 🎉');
            return;
        }
        $items = [];
        foreach ($rows as $t) {
            $items[] = ['id' => 'adm_tick_' . $t['id'], 'title' => $t['number'] . ' · ' . str_limit($t['subject'], 18), 'description' => ($t['business_name'] ?: $t['full_name']) . ' · ' . status_label($t['status']) . ' · ' . ucfirst($t['priority'])];
        }
        WhatsAppApi::list($phone, 'Open tickets:', 'Tickets', $items);
    }

    private static function showTicket(string $phone, array $data, int $id): void
    {
        $t = db()->fetch('SELECT t.*, c.full_name, c.business_name FROM support_tickets t JOIN customers c ON c.id = t.customer_id WHERE t.id = ?', [$id]);
        if (!$t) {
            self::say($phone, 'Ticket not found.');
            return;
        }
        $last = db()->fetch('SELECT message, created_at FROM support_messages WHERE ticket_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        $body = "🎫 *{$t['number']}* — {$t['subject']}
Customer: " . ($t['business_name'] ?: $t['full_name']) . "
Status: " . status_label($t['status']) . " · Priority: " . ucfirst($t['priority']) . "
Last reply: " . ($last ? date_fmt($last['created_at']) : '—') . "
Portal: " . absolute_url('/support/tickets/' . $id);
        WhatsAppApi::buttons($phone, $body, [
            ['id' => 'adm_trep_' . $id, 'title' => 'Reply'],
            ['id' => 'adm_menu', 'title' => 'Menu'],
        ]);
    }

    private static function startTicketReply(string $phone, array $data, int $ticketId): void
    {
        self::save($phone, self::S_TICKET_REPLY, $data + ['ticket_id' => $ticketId]);
        self::say($phone, 'Type your reply to the customer. It will be sent to them by email/WhatsApp notifications and visible in the portal. Send "cancel" to abort.');
    }

    private static function stepTicketReply(string $phone, array $data, string $text): void
    {
        $ticketId = (int) ($data['ticket_id'] ?? 0);
        $message = trim($text);
        if (mb_strlen($message) < 2 || mb_strlen($message) > 20000) {
            self::say($phone, 'Reply must be 2–20,000 characters. Try again or send "cancel".');
            return;
        }
        $t = db()->fetch('SELECT * FROM support_tickets WHERE id = ?', [$ticketId]);
        if (!$t) {
            self::save($phone, self::S_IDLE_ADMIN, $data);
            self::say($phone, 'Ticket no longer exists.');
            self::sendMenu($phone, $data);
            return;
        }
        $adminUid = (int) ($data['admin_uid'] ?? 0);
        db()->transaction(function ($db) use ($ticketId, $adminUid, $message, $t) {
            $db->insert('support_messages', ['ticket_id' => $ticketId, 'user_id' => $adminUid ?: null, 'message' => $message, 'is_internal' => 0, 'created_at' => now()]);
            $db->update('support_tickets', [
                'status' => $t['status'] === 'closed' ? 'open' : ($t['status'] === 'resolved' ? 'resolved' : 'pending'),
                'last_reply_at' => now(),
                'last_reply_by' => 'staff',
                'assigned_to' => $t['assigned_to'] ?: $adminUid ?: null,
                'updated_at' => now(),
            ], 'id = :id', ['id' => $ticketId]);
        });
        NotificationService::notifyCustomer((int) $t['customer_id'], 'ticket_reply', [
            'ticket_number' => $t['number'],
            'ticket_subject' => $t['subject'],
            'message' => $message,
            'ticket_url' => absolute_url('/client/support/' . $ticketId),
        ]);
        self::save($phone, self::S_IDLE_ADMIN, $data);
        self::say($phone, "✅ Reply sent on {$t['number']}.");
        self::sendMenu($phone, $data);
    }

    // --------------------------------------------------------------- payments

    private static function showPayments(string $phone): void
    {
        $rows = db()->fetchAll(
            "SELECT p.*, i.number AS invoice_number, c.full_name, c.business_name FROM payments p
             JOIN invoices i ON i.id = p.invoice_id JOIN customers c ON c.id = i.customer_id
             ORDER BY p.id DESC LIMIT 10"
        );
        if (!$rows) {
            self::say($phone, 'No payments recorded yet.');
            return;
        }
        $body = "💳 *Recent payments*\n";
        foreach ($rows as $p) {
            $body .= "• " . money($p['amount']) . " {$p['currency']} — " . ($p['business_name'] ?: $p['full_name']) . " ({$p['invoice_number']}) · " . status_label($p['status']) . ' · ' . date_fmt($p['created_at']) . "\n";
        }
        $body .= "\nPortal: " . absolute_url('/payments');
        self::say($phone, $body);
    }

    // ----------------------------------------------------------------- helpers

    /** True when this phone belongs to an active staff user. */
    public static function isStaffPhone(string $phone): bool
    {
        return self::staffByPhone($phone) !== null;
    }

    /** Match an active staff user by phone (same format variants as customers). */
    private static function staffByPhone(string $phone): ?array
    {
        $variants = [$phone, '+' . $phone];
        if (str_starts_with($phone, '263') && strlen($phone) >= 12) {
            $variants[] = '0' . substr($phone, 3);
        }
        $placeholders = implode(',', array_fill(0, count($variants), '?'));
        return db()->fetch(
            "SELECT id, name, role FROM users WHERE role IN ('super_admin','admin') AND status = 'active' AND phone IS NOT NULL AND phone <> '' AND phone IN ({$placeholders}) LIMIT 1",
            $variants
        ) ?: null;
    }

    private static function save(string $phone, string $state, array $data): void
    {
        db()->query(
            'INSERT INTO whatsapp_sessions (phone, state, data, last_message_at, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW(), NOW())
             ON DUPLICATE KEY UPDATE state = VALUES(state), data = VALUES(data), last_message_at = NOW(), updated_at = NOW()',
            [$phone, $state, $data ? json_encode($data) : null]
        );
    }

    private static function say(string $phone, string $body): void
    {
        WhatsAppApi::text($phone, $body);
    }
}
