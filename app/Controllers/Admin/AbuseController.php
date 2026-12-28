<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;

/**
 * Trust & Safety console: flag customers for abuse (malware, phishing,
 * spyware, trojans, adult content, spam, copyright…) and track each
 * report through open → under review → resolved/dismissed.
 */
final class AbuseController extends Controller
{
    public const TYPES = [
        'malware' => 'Malware / virus',
        'spyware' => 'Spyware',
        'trojan' => 'Trojan / backdoor',
        'phishing' => 'Phishing',
        'adult_content' => 'Adult content',
        'spam' => 'Spam / email abuse',
        'copyright' => 'Copyright infringement',
        'illegal' => 'Illegal content',
        'other' => 'Other',
    ];

    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];
    public const STATUSES = ['open', 'under_review', 'resolved', 'dismissed'];

    public function index(): string
    {
        $where = [];
        $params = [];
        $status = (string) Request::query('status', '');
        $type = (string) Request::query('type', '');
        $severity = (string) Request::query('severity', '');
        $q = trim((string) Request::query('q', ''));
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'f.status = ?';
            $params[] = $status;
        }
        if (isset(self::TYPES[$type])) {
            $where[] = 'f.flag_type = ?';
            $params[] = $type;
        }
        if (in_array($severity, self::SEVERITIES, true)) {
            $where[] = 'f.severity = ?';
            $params[] = $severity;
        }
        if ($q !== '') {
            $where[] = '(c.full_name LIKE ? OR c.business_name LIKE ? OR c.email LIKE ? OR f.title LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $clause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $base = 'FROM abuse_flags f JOIN customers c ON c.id = f.customer_id LEFT JOIN services s ON s.id = f.service_id';

        $total = (int) db()->fetchColumn("SELECT COUNT(*) $base $clause", $params);
        $p = paginate($total);
        $flags = db()->fetchAll(
            "SELECT f.*, c.full_name, c.business_name, c.email AS customer_email, c.status AS customer_status,
                    s.domain AS service_domain
             $base $clause ORDER BY FIELD(f.severity, 'critical','high','medium','low'), f.created_at DESC
             LIMIT {$p['per_page']} OFFSET {$p['offset']}",
            $params
        );

        $stats = [
            'open' => (int) db()->fetchColumn("SELECT COUNT(*) FROM abuse_flags WHERE status = 'open'"),
            'critical' => (int) db()->fetchColumn("SELECT COUNT(*) FROM abuse_flags WHERE status IN ('open','under_review') AND severity = 'critical'"),
            'review' => (int) db()->fetchColumn("SELECT COUNT(*) FROM abuse_flags WHERE status = 'under_review'"),
            'resolved30' => (int) db()->fetchColumn("SELECT COUNT(*) FROM abuse_flags WHERE status IN ('resolved','dismissed') AND resolved_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
        ];

        return $this->view('admin.safety.index', [
            'title' => 'Trust & Safety',
            'flags' => $flags,
            'p' => $p,
            'stats' => $stats,
            'types' => self::TYPES,
            'severities' => self::SEVERITIES,
            'statuses' => self::STATUSES,
            'customers' => db()->fetchAll("SELECT id, full_name, business_name, email FROM customers WHERE status = 'active' ORDER BY business_name IS NULL, business_name, full_name LIMIT 500"),
            'services' => db()->fetchAll("SELECT s.id, s.domain, c.full_name, c.business_name FROM services s JOIN customers c ON c.id = s.customer_id WHERE s.status NOT IN ('terminated','cancelled') ORDER BY s.domain LIMIT 500"),
            'filters' => ['status' => $status, 'type' => $type, 'severity' => $severity, 'q' => $q],
            'presetCustomer' => (int) Request::query('customer_id', 0),
        ]);
    }

    public function store(): never
    {
        $data = $this->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'service_id' => 'integer',
            'flag_type' => 'required|max:40',
            'severity' => 'required|in:low,medium,high,critical',
            'title' => 'required|max:190',
            'details' => 'max:5000',
            'evidence_url' => 'max:500',
        ]);
        if (!isset(self::TYPES[(string) $data['flag_type']])) {
            flash('error', 'Unknown flag type.');
            redirect('/trust-safety');
        }
        $serviceId = (int) ($data['service_id'] ?? 0) ?: null;
        if ($serviceId !== null && !db()->fetchColumn('SELECT COUNT(*) FROM services WHERE id = ?', [$serviceId])) {
            flash('error', 'The selected service does not exist.');
            redirect('/trust-safety');
        }
        $id = db()->insert('abuse_flags', [
            'customer_id' => (int) $data['customer_id'],
            'service_id' => $serviceId,
            'flag_type' => (string) $data['flag_type'],
            'severity' => (string) $data['severity'],
            'status' => 'open',
            'title' => trim((string) $data['title']),
            'details' => trim((string) ($data['details'] ?? '')) ?: null,
            'evidence_url' => trim((string) ($data['evidence_url'] ?? '')) ?: null,
            'reported_by' => Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        audit('abuse.flagged', 'customer', (int) $data['customer_id'], ['flag_id' => $id, 'type' => $data['flag_type'], 'severity' => $data['severity']]);
        flash('success', 'Abuse flag recorded.');
        redirect('/trust-safety');
    }

    public function update(int $id): never
    {
        $flag = $this->findOrFail('abuse_flags', $id);
        $status = (string) Request::input('status', '');
        if (!in_array($status, self::STATUSES, true)) {
            flash('error', 'Invalid status.');
            redirect('/trust-safety');
        }
        $note = trim((string) Request::input('resolution_note', ''));
        $closed = in_array($status, ['resolved', 'dismissed'], true);
        db()->query(
            'UPDATE abuse_flags SET status = ?, resolution_note = ?, resolved_by = ?, resolved_at = ?, updated_at = NOW() WHERE id = ?',
            [$status, $note !== '' ? $note : ($flag['resolution_note'] ?? null), $closed ? Auth::id() : null, $closed ? now() : null, $id]
        );
        audit('abuse.status', 'abuse_flag', $id, ['status' => $status, 'customer_id' => $flag['customer_id']]);
        flash('success', 'Flag marked ' . str_replace('_', ' ', $status) . '.');
        redirect('/trust-safety');
    }

    public function destroy(int $id): never
    {
        $flag = $this->findOrFail('abuse_flags', $id);
        db()->query('DELETE FROM abuse_flags WHERE id = ?', [$id]);
        audit('abuse.deleted', 'abuse_flag', $id, ['customer_id' => $flag['customer_id'], 'type' => $flag['flag_type']]);
        flash('success', 'Flag deleted.');
        redirect('/trust-safety');
    }
}
