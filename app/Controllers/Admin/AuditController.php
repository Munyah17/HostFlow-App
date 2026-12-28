<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\SystemEventLogger;

final class AuditController extends Controller
{
    public function index(): string
    {
        $schemaReady = SystemEventLogger::schemaReady();
        $q = (string) Request::query('q', '');
        $entity = (string) Request::query('entity', '');
        $category = (string) Request::query('category', '');
        $status = (string) Request::query('status', '');
        $fromInput = (string) Request::query('from', '');
        $toInput = (string) Request::query('to', '');
        $from = self::parseDateTimeInput($fromInput, false);
        $to = self::parseDateTimeInput($toInput, true);

        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            if ($schemaReady) {
                $where[] = '(a.action LIKE ? OR u.name LIKE ? OR a.details LIKE ? OR a.path LIKE ? OR a.ip LIKE ? OR a.session_hash LIKE ? OR a.method LIKE ?)';
                array_push($params, ...array_fill(0, 7, '%' . $q . '%'));
            } else {
                $where[] = '(a.action LIKE ? OR u.name LIKE ? OR a.details LIKE ?)';
                array_push($params, ...array_fill(0, 3, '%' . $q . '%'));
            }
        }
        if ($entity !== '' && preg_match('/^[a-z0-9_]{1,40}$/i', $entity)) {
            $where[] = 'a.entity_type = ?';
            $params[] = $entity;
        }
        if ($schemaReady && array_key_exists($category, SystemEventLogger::CATEGORIES)) {
            $where[] = 'a.category = ?';
            $params[] = $category;
        }
        if ($schemaReady && in_array($status, SystemEventLogger::STATUSES, true)) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        if ($from !== null) {
            $where[] = 'a.created_at >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where[] = 'a.created_at <= ?';
            $params[] = $to;
        }

        $fromSql = 'FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where);
        $base = 'SELECT a.*, u.name AS user_name ' . $fromSql;
        $total = (int) db()->fetchColumn('SELECT COUNT(*) ' . $fromSql, $params);
        $p = paginate($total, 40);

        $entityTypes = array_values(array_filter(array_map('strval', array_column(db()->fetchAll('SELECT DISTINCT entity_type FROM audit_logs WHERE entity_type IS NOT NULL ORDER BY entity_type'), 'entity_type'))));
        foreach (['customer', 'service', 'invoice', 'ticket', 'plan', 'provider', 'user', 'system', 'cron_run', 'job', 'backup', 'payment', 'domain'] as $known) {
            if (!in_array($known, $entityTypes, true)) {
                $entityTypes[] = $known;
            }
        }
        sort($entityTypes);

        $summary = null;
        $recent = [];
        if ($schemaReady) {
            $summary = db()->fetch("SELECT COUNT(*) total, COALESCE(SUM(status = 'failed'), 0) failed, COALESCE(SUM(status = 'warning'), 0) warnings, COALESCE(SUM(category = 'api'), 0) api_calls, COUNT(DISTINCT session_hash) sessions FROM audit_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)") ?: [];
            $recent = db()->fetchAll('SELECT a.*, u.name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8');
        }

        return $this->view('admin.audit.index', [
            'title' => 'Activity log',
            'logs' => db()->fetchAll($base . " ORDER BY a.id DESC LIMIT {$p['per_page']} OFFSET {$p['offset']}", $params),
            'p' => $p,
            'q' => $q,
            'entity' => $entity,
            'category' => $category,
            'status' => $status,
            'from' => self::inputDateTimeValue($from),
            'to' => self::inputDateTimeValue($to),
            'entityTypes' => $entityTypes,
            'categories' => SystemEventLogger::CATEGORIES,
            'statuses' => SystemEventLogger::STATUSES,
            'summary' => $summary,
            'recent' => $recent,
            'schemaReady' => $schemaReady,
        ]);
    }

    private static function parseDateTimeInput(string $value, bool $endOfDay): ?string
    {
        $value = trim(str_replace('T', ' ', $value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $value .= $endOfDay ? ' 23:59:59' : ' 00:00:00';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            $value .= ':00';
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $value, $m)) {
            return null;
        }
        [, $year, $month, $day, $hour, $minute, $second] = $m;
        if (!checkdate((int) $month, (int) $day, (int) $year) || (int) $hour > 23 || (int) $minute > 59 || (int) $second > 59) {
            return null;
        }
        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', (int) $year, (int) $month, (int) $day, (int) $hour, (int) $minute, (int) $second);
    }

    private static function inputDateTimeValue(?string $mysqlDateTime): string
    {
        if (!$mysqlDateTime) {
            return '';
        }
        $ts = strtotime($mysqlDateTime);
        return $ts === false ? '' : date('Y-m-d\TH:i', $ts);
    }
}
