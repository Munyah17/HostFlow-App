<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Controllers\Admin\AbuseController;
use App\Services\Hosting\ProviderRegistry;
use App\Services\InvoiceService;
use App\Services\Notifications\NotificationService;
use App\Services\PaymentService;
use App\Services\ProvisioningService;

/**
 * WhatsApp admin mode: staff access to the operation from chat.
 *
 * Identity is the phone number itself — the same harmonised roles as the web
 * app. When a registered staff number (users.role admin/super_admin) sends
 * "admin"/"staff"/"panel", they get the staff dashboard for their role:
 * dashboard, customers, invoices (view, create, record manual payments),
 * services (suspend/unsuspend), support tickets, payments, Trust & Safety
 * flags and WHM server accounts. Super admins additionally get staff activity.
 * Clients can never enter — their numbers simply are not staff numbers.
 *
 * Session state lives in whatsapp_sessions like the client bot; the staff
 * user id and role are stored in the session data JSON.
 */
final class WhatsAppAdmin
{
    public const S_SEARCH = 'admin_customer_search';
    public const S_TICKET_REPLY = 'admin_ticket_reply';
    public const S_INV_NEW = 'admin_invoice_new';
    public const S_PAY = 'admin_payment';

    /** True when this session is in (or entering) admin mode. */
    public static function isAdminSession(array $session): bool
    {
        $data = json_decode((string) ($session['data'] ?? ''), true);
        return is_array($data) && (($data['mode'] ?? '') === 'admin' || in_array($session['state'] ?? '', [self::S_SEARCH, self::S_TICKET_REPLY, self::S_INV_NEW, self::S_PAY], true));
    }

    /** Entry point: staff member requests admin access — phone number is the credential. */
    public static function start(string $phone, array $session): void
    {
        $staff = self::staffByPhone($phone);
        if (!$staff) {
            self::say($phone, 'Admin access is restricted to registered staff numbers. If you are staff, ask a Super Admin to add your WhatsApp number under Staff → Administrators.');
            return;
        }
        $data = ['mode' => 'admin', 'admin_uid' => (int) $staff['id'], 'admin_role' => (string) $staff['role']];
        self::save($phone, self::S_IDLE_ADMIN, $data);
        $roleLabel = $staff['role'] === 'super_admin' ? 'Super Admin' : 'Admin';
        self::say($phone, '🛠 Welcome, ' . explode(' ', trim((string) $staff['name']))[0] . "! You are signed in as *{$roleLabel}* — your staff dashboard is below.");
        self::sendMenu($phone, $data);
    }

    /** Route an inbound message while in admin mode. */
    public static function handle(string $phone, array $session, string $text): void
    {
        $data = json_decode((string) ($session['data'] ?? ''), true);
        $data = is_array($data) ? $data : [];
        $lower = mb_strtolower(trim($text));

        // Re-verify staff status on every message: if the account was disabled
        // or demoted since the session started, drop back to client mode.
        $uid = (int) ($data['admin_uid'] ?? 0);
        $stillStaff = $uid > 0 && db()->fetchColumn("SELECT COUNT(*) FROM users WHERE id = ? AND role IN ('super_admin','admin') AND status = 'active'", [$uid]);
        if (!$stillStaff) {
            self::save($phone, 'idle', []);
            self::say($phone, 'Your staff access is no longer active. You are back in client mode — send "menu" for client options.');
            return;
        }

        // Global admin keywords.
        if (in_array($lower, ['exit', 'lock', 'logout', 'client'], true)) {
            self::exitAdmin($phone);
            return;
        }
        if ($lower === 'menu') {
            self::save($phone, self::S_IDLE_ADMIN, $data);
            self::sendMenu($phone, $data);
            return;
        }
        if (in_array($lower, ['cancel', 'back', 'stop'], true)) {
            self::save($phone, self::S_IDLE_ADMIN, $data);
            self::sendMenu($phone, $data);
            return;
        }

        match ($session['state']) {
            self::S_SEARCH => self::stepCustomerSearch($phone, $data, $text),
            self::S_TICKET_REPLY => self::stepTicketReply($phone, $data, $text),
            self::S_INV_NEW => self::stepInvoiceNew($phone, $data, $text),
            self::S_PAY => self::stepPayment($phone, $data, $text),
            default => self::handleChoice($phone, $data, $text),
        };
    }

    private static function exitAdmin(string $phone): void
    {
        self::save($phone, 'idle', []);
        self::say($phone, 'Staff mode closed. 🔒 Send "admin" anytime to reopen your dashboard.');
    }

    // -------------------------------------------------------------------- menu

    private const S_IDLE_ADMIN = 'admin_idle';

    private static function sendMenu(string $phone, array $data): void
    {
        $isSuper = ($data['admin_role'] ?? '') === 'super_admin';
        $rows = [
            ['id' => 'adm_dash', 'title' => 'Dashboard', 'description' => 'Today\'s numbers at a glance'],
            ['id' => 'adm_customers', 'title' => 'Find customer', 'description' => 'Search by name, email or phone'],
            ['id' => 'adm_invoices', 'title' => 'Invoices', 'description' => 'Recent & unpaid invoices'],
            ['id' => 'adm_services', 'title' => 'Services', 'description' => 'Recent services, suspend/unsuspend'],
            ['id' => 'adm_tickets', 'title' => 'Support tickets', 'description' => 'Open tickets & replies'],
            ['id' => 'adm_payments', 'title' => 'Payments', 'description' => 'Recent payments received'],
            ['id' => 'adm_abuse', 'title' => 'Trust & Safety', 'description' => 'Abuse flags & violations'],
            ['id' => 'adm_accounts', 'title' => 'Server accounts', 'description' => 'WHM account status'],
        ];
        if ($isSuper) {
            $rows[] = ['id' => 'adm_audit', 'title' => 'Staff activity', 'description' => 'Recent audit log — Super Admin'];
        }
        $rows[] = ['id' => 'adm_exit', 'title' => 'Exit staff mode', 'description' => 'Back to client mode'];
        $title = $isSuper ? '🛠 *Super Admin dashboard*' : '🛠 *Admin dashboard*';
        WhatsAppApi::list($phone, $title . ' — what do you need?', 'Staff menu', $rows);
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
            'adm_abuse' => 'abuse', 'abuse' => 'abuse', 'flags' => 'abuse', 'trust & safety' => 'abuse',
            'adm_accounts' => 'accounts', 'accounts' => 'accounts', 'server accounts' => 'accounts',
            'adm_audit' => 'audit', 'audit' => 'audit', 'staff activity' => 'audit',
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
            'abuse' => self::showAbuseFlags($phone),
            'accounts' => self::showServerAccounts($phone),
            'audit' => self::showAuditActivity($phone, $data),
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
            'flag' => self::showFlag($phone, $data, $id),
            'fres' => self::resolveFlag($phone, $data, $id, 'resolved'),
            'fdis' => self::resolveFlag($phone, $data, $id, 'dismissed'),
            'frev' => self::resolveFlag($phone, $data, $id, 'under_review'),
            'cnew' => self::startInvoice($phone, $data, $id),
            'cflag' => self::showCustomerFlags($phone, $data, $id),
            'ipay' => self::startPayment($phone, $data, $id),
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
        $openFlags = (int) db()->fetchColumn("SELECT COUNT(*) FROM abuse_flags WHERE customer_id = ? AND status IN ('open','under_review')", [$id]);
        $body = "👤 *" . ($c['business_name'] ?: $c['full_name']) . "*
Email: {$c['email']}
Phone: " . ($c['phone'] ?: '—') . "
Status: " . status_label($c['status']) . "
Services: {$services} · Domains: {$domains}
Balance due: " . money($balance) . "
" . ($openFlags ? "⚠ Trust & Safety: {$openFlags} open flag(s)" : '✅ No open safety flags') . "
Portal: " . absolute_url('/customers/view/' . $id);
        WhatsAppApi::list($phone, $body, 'Customer actions', [
            ['id' => 'adm_cinv_' . $id, 'title' => 'Invoices', 'description' => 'View & record payments'],
            ['id' => 'adm_csvc_' . $id, 'title' => 'Services', 'description' => 'Plans, status, suspend'],
            ['id' => 'adm_cnew_' . $id, 'title' => 'New invoice', 'description' => 'Bill this customer'],
            ['id' => 'adm_cflag_' . $id, 'title' => 'Safety flags', 'description' => 'Abuse reports on file'],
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
        $items = db()->fetchAll('SELECT description, quantity, unit_price, amount FROM invoice_items WHERE invoice_id = ?', [$id]);
        $lines = '';
        foreach (array_slice($items, 0, 5) as $it) {
            $lines .= "• {$it['description']} — " . money($it['amount']) . "\n";
        }
        $body = "🧾 *Invoice {$i['number']}*
Customer: " . ($i['business_name'] ?: $i['full_name']) . "
Total: " . money($i['total']) . " {$i['currency']} · Paid: " . money($i['amount_paid']) . "
Status: " . status_label($i['status']) . " · Due: " . date_fmt($i['due_date']) . "
{$lines}
Portal: " . absolute_url('/billing/invoices/view/' . $id);
        $rows = [['id' => 'adm_menu', 'title' => 'Menu', 'description' => 'Back to admin menu']];
        if (InvoiceService::isPayable($i)) {
            array_unshift($rows, ['id' => 'adm_ipay_' . $id, 'title' => 'Record payment', 'description' => money(InvoiceService::balance($i)) . ' outstanding']);
        }
        WhatsAppApi::list($phone, $body, 'Invoice actions', $rows);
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

    // ------------------------------------------------------- trust & safety

    private static function showAbuseFlags(string $phone, ?int $customerId = null): void
    {
        $where = "f.status IN ('open','under_review')";
        $params = [];
        if ($customerId) {
            $where .= ' AND f.customer_id = ?';
            $params[] = $customerId;
        }
        $rows = db()->fetchAll(
            "SELECT f.*, c.full_name, c.business_name, s.domain AS service_domain
             FROM abuse_flags f JOIN customers c ON c.id = f.customer_id
             LEFT JOIN services s ON s.id = f.service_id
             WHERE {$where}
             ORDER BY FIELD(f.severity,'critical','high','medium','low'), f.created_at DESC LIMIT 10",
            $params
        );
        if (!$rows) {
            self::say($phone, 'No open Trust & Safety flags' . ($customerId ? ' for this customer' : '') . '. ✅');
            return;
        }
        $items = [];
        foreach ($rows as $f) {
            $type = AbuseController::TYPES[$f['flag_type']] ?? ucfirst(str_replace('_', ' ', (string) $f['flag_type']));
            $items[] = ['id' => 'adm_flag_' . $f['id'], 'title' => str_limit($type, 24), 'description' => ($f['business_name'] ?: $f['full_name']) . ' · ' . ucfirst($f['severity']) . ' · ' . status_label($f['status'])];
        }
        WhatsAppApi::list($phone, '🚩 Open Trust & Safety flags:', 'Flags', $items);
    }

    private static function showFlag(string $phone, array $data, int $id): void
    {
        $f = db()->fetch('SELECT f.*, c.full_name, c.business_name, c.email, s.domain AS service_domain FROM abuse_flags f JOIN customers c ON c.id = f.customer_id LEFT JOIN services s ON s.id = f.service_id WHERE f.id = ?', [$id]);
        if (!$f) {
            self::say($phone, 'Flag not found.');
            return;
        }
        $type = AbuseController::TYPES[$f['flag_type']] ?? ucfirst(str_replace('_', ' ', (string) $f['flag_type']));
        $body = "🚩 *Flag #{$f['id']} — {$type}*
Customer: " . ($f['business_name'] ?: $f['full_name']) . " <{$f['email']}>
Severity: " . ucfirst($f['severity']) . " · Status: " . status_label($f['status']) . "
" . ($f['service_domain'] ? "Service: {$f['service_domain']}\n" : '') . "Title: {$f['title']}\n"
            . ($f['details'] ? 'Details: ' . str_limit($f['details'], 300) . "\n" : '')
            . 'Reported: ' . date_fmt($f['created_at']) . "\nPortal: " . absolute_url('/trust-safety');
        $rows = [['id' => 'adm_menu', 'title' => 'Menu', 'description' => 'Back to admin menu']];
        if (!in_array($f['status'], ['resolved', 'dismissed'], true)) {
            array_unshift($rows, ['id' => 'adm_frev_' . $id, 'title' => 'Under review', 'description' => 'Mark as being investigated']);
            array_unshift($rows, ['id' => 'adm_fdis_' . $id, 'title' => 'Dismiss', 'description' => 'No violation found']);
            array_unshift($rows, ['id' => 'adm_fres_' . $id, 'title' => 'Resolve', 'description' => 'Violation confirmed & handled']);
        }
        WhatsAppApi::list($phone, $body, 'Flag actions', $rows);
    }

    private static function resolveFlag(string $phone, array $data, int $id, string $action): void
    {
        $f = db()->fetch('SELECT * FROM abuse_flags WHERE id = ?', [$id]);
        if (!$f) {
            self::say($phone, 'Flag not found.');
            return;
        }
        $update = ['status' => $action, 'updated_at' => now()];
        if ($action === 'under_review') {
            $update['resolved_by'] = null;
            $update['resolved_at'] = null;
        } else {
            $update['resolved_by'] = (int) ($data['admin_uid'] ?? 0) ?: null;
            $update['resolved_at'] = now();
            $update['resolution_note'] = 'Handled via WhatsApp admin';
        }
        db()->update('abuse_flags', $update, 'id = :id', ['id' => $id]);
        audit('whatsapp.abuse_flag_' . $action, 'abuse_flag', $id, ['customer_id' => $f['customer_id'], 'flag_type' => $f['flag_type']]);
        self::say($phone, '✅ Flag #' . $id . ' marked ' . status_label($action) . '.');
        self::showFlag($phone, $data, $id);
    }

    private static function showCustomerFlags(string $phone, array $data, int $customerId): void
    {
        self::showAbuseFlags($phone, $customerId);
    }

    // ------------------------------------------------------- server accounts

    private static function showServerAccounts(string $phone): void
    {
        $provider = db()->fetch("SELECT * FROM hosting_providers WHERE type = 'cpanel_whm' ORDER BY id LIMIT 1");
        if (!$provider) {
            self::say($phone, 'No cPanel/WHM provider is configured.');
            return;
        }
        try {
            $r = ProviderRegistry::make($provider)->listAccounts();
        } catch (\Throwable $e) {
            self::say($phone, 'Could not reach WHM: ' . str_limit($e->getMessage(), 120));
            return;
        }
        if (!$r->success) {
            self::say($phone, 'WHM error: ' . str_limit($r->message, 200));
            return;
        }
        $accounts = $r->data;
        $suspended = array_values(array_filter($accounts, fn ($a) => !empty($a['suspended'])));
        $body = "🖥 *Server accounts* — {$provider['name']} ({$provider['hostname']})\n"
            . 'Total: ' . count($accounts) . ' · Active: ' . (count($accounts) - count($suspended)) . ' · Suspended: ' . count($suspended) . "\n";
        if ($suspended) {
            $body .= "\n⛔ *Suspended:*\n";
            foreach (array_slice($suspended, 0, 8) as $a) {
                $body .= '• ' . ($a['domain'] ?: $a['username']) . ' (' . $a['username'] . ")\n";
            }
            if (count($suspended) > 8) {
                $body .= '… +' . (count($suspended) - 8) . " more\n";
            }
        }
        $body .= "\nFull console: " . absolute_url('/accounts');
        self::say($phone, $body);
    }

    // ------------------------------------------------------------- invoicing

    private static function startInvoice(string $phone, array $data, int $customerId): void
    {
        self::save($phone, self::S_INV_NEW, $data + ['customer_id' => $customerId]);
        self::say($phone, 'Send the invoice line as: *amount description* — e.g. `25 DNS setup` or `120.50 Annual renewal`. One line per invoice. Send "cancel" to abort.');
    }

    private static function stepInvoiceNew(string $phone, array $data, string $text): void
    {
        $customerId = (int) ($data['customer_id'] ?? 0);
        $customer = $customerId ? db()->fetch("SELECT * FROM customers WHERE id = ? AND status = 'active'", [$customerId]) : null;
        if (!$customer) {
            self::save($phone, self::S_IDLE_ADMIN, $data);
            self::say($phone, 'Customer no longer exists.');
            self::sendMenu($phone, $data);
            return;
        }
        $line = trim($text);
        if (!preg_match('/^\$?\s*(\d+(?:\.\d{1,2})?)\s+(.{3,200})$/us', $line, $m)) {
            self::say($phone, 'Could not read that. Send it as *amount description*, e.g. `25 DNS setup`. Or "cancel" to abort.');
            return;
        }
        $amount = round((float) $m[1], 2);
        $description = trim($m[2]);
        if ($amount <= 0) {
            self::say($phone, 'Amount must be greater than zero. Try again or "cancel".');
            return;
        }
        try {
            $invoiceId = InvoiceService::create($customerId, [[
                'description' => $description,
                'unit_price' => $amount,
                'item_type' => 'custom',
            ]], ['created_by' => (int) ($data['admin_uid'] ?? 0) ?: null]);
            InvoiceService::notifyCreated($invoiceId);
        } catch (\Throwable $e) {
            self::say($phone, 'Invoice failed: ' . str_limit($e->getMessage(), 200));
            return;
        }
        $inv = db()->fetch('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        audit('whatsapp.invoice_created', 'invoice', $invoiceId, ['customer_id' => $customerId, 'total' => $inv['total'] ?? $amount]);
        self::save($phone, self::S_IDLE_ADMIN, $data);
        self::say($phone, "✅ Invoice *{$inv['number']}* created for " . money((float) $inv['total'], $inv['currency']) . " — {$description}\nThe customer has been notified.\n" . absolute_url('/billing/invoices/view/' . $invoiceId));
        self::sendMenu($phone, $data);
    }

    // -------------------------------------------------------------- payments

    private static function startPayment(string $phone, array $data, int $invoiceId): void
    {
        self::save($phone, self::S_PAY, $data + ['invoice_id' => $invoiceId]);
        self::say($phone, 'Send the payment as: *amount method reference* — e.g. `50 cash RCPT-1042` or `120 bank TRF-8899`. Methods: cash, bank, mobile, other. Send "cancel" to abort.');
    }

    private static function stepPayment(string $phone, array $data, string $text): void
    {
        $invoiceId = (int) ($data['invoice_id'] ?? 0);
        $line = trim($text);
        if (!preg_match('/^(\d+(?:\.\d{1,2})?)\s+(cash|bank(?:_transfer)?|mobile(?:_money)?|other)\s+(\S.{0,98})$/i', $line, $m)) {
            self::say($phone, 'Could not read that. Send it as *amount method reference*, e.g. `50 cash RCPT-1042`. Or "cancel" to abort.');
            return;
        }
        $amount = round((float) $m[1], 2);
        $method = match (strtolower($m[2])) {
            'cash' => 'cash',
            'bank', 'bank_transfer' => 'bank_transfer',
            'mobile', 'mobile_money' => 'mobile_money',
            default => 'other',
        };
        $reference = trim($m[3]);
        try {
            PaymentService::recordManual($invoiceId, $amount, $method, $reference, today(), 'Recorded via WhatsApp admin', (int) ($data['admin_uid'] ?? 0) ?: null);
        } catch (\Throwable $e) {
            self::say($phone, 'Payment failed: ' . str_limit($e->getMessage(), 200));
            return;
        }
        $inv = db()->fetch('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        self::save($phone, self::S_IDLE_ADMIN, $data);
        self::say($phone, '✅ Payment of ' . money($amount) . " recorded on invoice {$inv['number']}.\nStatus: " . status_label($inv['status']) . ' · Balance: ' . money(InvoiceService::balance($inv)) . "\n" . absolute_url('/billing/invoices/view/' . $invoiceId));
        self::showInvoice($phone, $data, $invoiceId);
    }

    // ---------------------------------------------------- super admin extras

    /** Recent audit activity — Super Admin only. */
    private static function showAuditActivity(string $phone, array $data): void
    {
        if (($data['admin_role'] ?? '') !== 'super_admin') {
            self::say($phone, 'Staff activity is available to Super Admins only.');
            self::sendMenu($phone, $data);
            return;
        }
        $rows = db()->fetchAll(
            'SELECT a.action, a.entity_type, a.entity_id, a.created_at, u.name AS user_name
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8'
        );
        if (!$rows) {
            self::say($phone, 'No audit entries yet.');
            return;
        }
        $body = "🧾 *Recent staff activity*\n";
        foreach ($rows as $a) {
            $who = $a['user_name'] ?: 'system';
            $body .= '• ' . $a['action'] . ' — ' . $who . ' · ' . date_fmt($a['created_at'], 'd M H:i') . "\n";
        }
        $body .= "\nFull log: " . absolute_url('/audit');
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
