<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;
use App\Services\BillingCycle;
use App\Services\OuthouseService;

/**
 * Out-house billing console: subscriptions for services hosted outside HostFlow's
 * control (client apps predating HostFlow, hosting managed elsewhere). They ride
 * the full billing machinery — invoices, reminders, payments — but never touch
 * a hosting provider.
 */
final class OuthouseController extends Controller
{
    public function index(): string
    {
        return $this->view('admin.outhouse.index', [
            'title' => 'Out-house billing',
            'services' => OuthouseService::all(),
            'stats' => OuthouseService::stats(),
        ]);
    }

    public function create(): string
    {
        return $this->view('admin.outhouse.form', [
            'title' => 'New out-house subscription',
            'customers' => db()->fetchAll("SELECT id, full_name, business_name, email FROM customers WHERE status <> 'disabled' ORDER BY business_name, full_name"),
            'cycles' => BillingCycle::LABELS,
        ]);
    }

    public function store(): never
    {
        $data = $this->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'domain' => 'required|max:253',
            'price' => 'required|numeric',
            'billing_cycle' => 'required|in:monthly,quarterly,semiannual,annual',
            'next_due_date' => 'required|date',
            'notes' => 'max:2000',
        ]);
        try {
            $r = OuthouseService::create(
                (int) $data['customer_id'],
                (string) $data['domain'],
                (float) $data['price'],
                (string) $data['billing_cycle'],
                (string) $data['next_due_date'],
                trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                (bool) Request::input('bill_now', false)
            );
            $msg = 'Out-house subscription created.';
            if ($r['invoice_id']) {
                $msg .= ' First invoice generated — the customer is being notified.';
            }
            flash('success', $msg);
        } catch (\InvalidArgumentException $e) {
            back_with_errors(['domain' => $e->getMessage()], '/outhouse/create');
        }
        redirect('/outhouse');
    }

    public function update(int $id): never
    {
        $data = $this->validate([
            'price' => 'required|numeric',
            'billing_cycle' => 'required|in:monthly,quarterly,semiannual,annual',
            'next_due_date' => 'required|date',
            'notes' => 'max:2000',
        ]);
        try {
            OuthouseService::update($id, (float) $data['price'], (string) $data['billing_cycle'], (string) $data['next_due_date'], trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null);
            flash('success', 'Subscription updated — new terms apply from the next renewal invoice.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/outhouse');
    }

    public function invoiceNow(int $id): never
    {
        try {
            $invoiceId = OuthouseService::invoiceNow($id);
            if ($invoiceId) {
                $number = db()->fetchColumn('SELECT number FROM invoices WHERE id = ?', [$invoiceId]);
                flash('success', 'Invoice ' . $number . ' generated and sent to the customer.');
            } else {
                flash('error', 'No invoice was generated — the service may not be active.');
            }
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/outhouse');
    }

    public function terminate(int $id): never
    {
        try {
            $r = OuthouseService::terminate($id);
            flash($r['success'] ? 'success' : 'error', $r['message'] . ' Unpaid invoices for it were cancelled; remember to wind down the actual hosting wherever it lives.');
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/outhouse');
    }
}
