<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Notifications\EmailChannel;
use App\Services\Settings;

final class SettingsController extends Controller
{
    /** Sections → fields. type: text|email|url|number|password|checkbox|select|textarea */
    private const SECTIONS = [
        'general' => ['label' => 'Business', 'fields' => [
            ['business_name', 'Business name', 'text', 'required|max:150'],
            ['business_email', 'Business email', 'email', 'required|email|max:190'],
            ['admin_notification_email', 'Admin notification email (ticket & staff alerts — blank = business email)', 'email', 'email|max:190'],
            ['business_phone', 'Phone', 'text', 'max:60'],
            ['business_website', 'Website', 'url', 'url|max:190'],
            ['business_address', 'Address (shown on invoices)', 'textarea', 'max:500'],
            ['default_country', 'Default customer country', 'text', 'max:100'],
        ]],
        'billing' => ['label' => 'Billing & invoices', 'fields' => [
            ['currency', 'Currency code', 'text', 'required|regex:/^[A-Z]{3}$/'],
            ['invoice_prefix', 'Invoice number prefix', 'text', 'required|max:10'],
            ['invoice_next_number', 'Next invoice number', 'number', 'required|integer|min:1|max:9999999'],
            ['invoice_due_days', 'Days until invoices are due', 'number', 'required|integer|min:0|max:90'],
            ['renewal_invoice_day', 'Day of month renewal invoices go out (for the following month)', 'number', 'required|integer|min:1|max:28'],
            ['signup_merge_days', 'Merge first invoice into the full cycle when signup is this close to month-end', 'number', 'required|integer|min:0|max:15'],
            ['invoice_footer', 'Invoice footer note', 'textarea', 'max:500'],
            ['bank_instructions', 'Bank / manual payment instructions', 'textarea', 'max:1000'],
        ]],
        'automation' => ['label' => 'Automation', 'fields' => [
            ['auto_invoice_enabled', 'Generate renewal invoices automatically', 'checkbox', ''],
            ['reminder_days_before', 'Renewal reminder days before due (comma-separated)', 'text', 'regex:/^[\d,\s]*$/|max:60'],
            ['reminder_on_due_date', 'Send a reminder on the due date', 'checkbox', ''],
            ['overdue_reminder_days', 'Overdue reminders N days after due (comma-separated)', 'text', 'regex:/^[\d,\s]*$/|max:60'],
            ['auto_suspend_enabled', 'Suspend services after the grace period', 'checkbox', ''],
            ['suspend_grace_days', 'Days overdue before suspension (4 = the 5th when due on the 1st)', 'number', 'required|integer|min:0|max:90'],
            ['deletion_warning_enabled', 'Warn clients before permanent deletion', 'checkbox', ''],
            ['deletion_warning_days', 'Days overdue before the deletion warning (9 = the 10th)', 'number', 'required|integer|min:1|max:90'],
            ['auto_delete_enabled', 'Permanently delete accounts after the final deadline', 'checkbox', ''],
            ['deletion_days', 'Days overdue before permanent deletion (11 = the 12th)', 'number', 'required|integer|min:2|max:180'],
            ['auto_unsuspend_enabled', 'Reactivate automatically when the invoice is paid', 'checkbox', ''],
            ['auto_provision_enabled', 'Provision accounts automatically when paid', 'checkbox', ''],
            ['provision_max_attempts', 'Max automatic provisioning attempts', 'number', 'required|integer|min:1|max:25'],
            ['termination_flag_days', 'Flag suspended services for termination after N days', 'number', 'required|integer|min:1|max:365'],
            ['sync_interval_minutes', 'Sync hosting accounts every N minutes', 'number', 'required|integer|min:5|max:1440'],
        ]],
        'email' => ['label' => 'Email (SMTP)', 'fields' => [
            ['mail_enabled', 'Send transactional email', 'checkbox', ''],
            ['mail_from_name', 'From name', 'text', 'max:150'],
            ['mail_from_address', 'From address', 'email', 'email|max:190'],
            ['smtp_host', 'SMTP host', 'text', 'max:190'],
            ['smtp_port', 'SMTP port', 'number', 'integer|min:1|max:65535'],
            ['smtp_encryption', 'Encryption', 'select:tls=>TLS,ssl=>SSL,none=>None', 'in:tls,ssl,none'],
            ['smtp_username', 'SMTP username', 'text', 'max:190'],
            ['smtp_password', 'SMTP password', 'password', ''],
            ['imap_host', 'IMAP host (blank = same as SMTP host)', 'text', 'max:190'],
            ['imap_port', 'IMAP port', 'number', 'integer|min:1|max:65535'],
            ['imap_encryption', 'IMAP encryption', 'select:ssl=>SSL,tls=>TLS,none=>None', 'in:ssl,tls,none'],
            ['imap_username', 'IMAP username (blank = SMTP username)', 'text', 'max:190'],
            ['imap_password', 'IMAP password (blank = SMTP password)', 'password', ''],
        ]],
        'payments' => ['label' => 'Payments', 'fields' => [
            ['paynow_enabled', 'Accept Paynow payments', 'checkbox', ''],
            ['paynow_integration_id', 'Paynow integration ID', 'text', 'max:60'],
            ['paynow_integration_key', 'Paynow integration key', 'password', ''],
            ['paynow_auth_email', 'Paynow account email (for reference)', 'email', 'email|max:190'],
            ['paynow_mobile_enabled', 'Offer mobile money (EcoCash etc.) on Paynow', 'checkbox', ''],
            ['stripe_enabled', 'Accept Stripe (card) payments', 'checkbox', ''],
            ['stripe_secret_key', 'Stripe secret key (sk_live_… or sk_test_…)', 'password', ''],
            ['stripe_publishable_key', 'Stripe publishable key (pk_…)', 'text', 'max:190'],
            ['stripe_webhook_secret', 'Stripe webhook signing secret (whsec_…)', 'password', ''],
        ]],
        'domains' => ['label' => 'Domains', 'fields' => [
            ['domain_orders_enabled', 'Allow clients to order domains from the portal', 'checkbox', ''],
            ['domain_reminder_days', 'Domain expiry reminder days before expiry (comma-separated)', 'text', 'regex:/^[\\d,\\s]*$/|max:60'],
        ]],
        'registrar' => ['label' => 'Domain registrar (Nivacity)', 'fields' => [
            ['domain_registrar', 'Registrar mode', 'select:manual=>Manual (staff registers at panel),nivacity=>Nivacity API', 'in:manual,nivacity'],
            ['nivacity_api_url', 'Nivacity API base URL', 'url', 'url|max:190'],
            ['nivacity_api_key', 'Nivacity API key', 'password', ''],
            ['nivacity_api_secret', 'Nivacity API secret', 'password', ''],
            ['nivacity_reg_first', 'Registrant first name', 'text', 'max:100'],
            ['nivacity_reg_last', 'Registrant last name', 'text', 'max:100'],
            ['nivacity_reg_email', 'Registrant email', 'email', 'email|max:190'],
            ['nivacity_reg_phone', 'Registrant phone', 'text', 'max:40'],
            ['nivacity_reg_address', 'Registrant address', 'text', 'max:190'],
            ['nivacity_reg_city', 'Registrant city', 'text', 'max:100'],
            ['nivacity_reg_country', 'Registrant country (ISO code, e.g. ZW)', 'text', 'max:10'],
            ['nivacity_reg_postal', 'Registrant postal code', 'text', 'max:20'],
        ]],
        'notifications' => ['label' => 'Notifications (WhatsApp)', 'fields' => [
            ['whatsapp_enabled', 'Send WhatsApp notifications (Meta Cloud API)', 'checkbox', ''],
            ['whatsapp_phone_number_id', 'WhatsApp phone number ID', 'text', 'max:60'],
            ['whatsapp_access_token', 'WhatsApp access token (permanent System User token)', 'password', ''],
            ['whatsapp_business_number', 'WhatsApp business number (display, e.g. +263771234567)', 'text', 'max:30'],
            ['whatsapp_bot_enabled', 'Enable the WhatsApp chatbot (auto-replies to client messages)', 'checkbox', ''],
            ['whatsapp_verify_token', 'Webhook verify token (random string you choose)', 'text', 'max:120'],
            ['whatsapp_app_secret', 'WhatsApp app secret (for webhook signature verification)', 'password', ''],
        ]],
        'backups' => ['label' => 'Backups & worker', 'fields' => [
            ['backup_schedule_enabled', 'Schedule automatic database backups', 'checkbox', ''],
            ['backup_schedule_frequency', 'Backup frequency', 'select:hourly=>Hourly,daily=>Daily,weekly=>Weekly', 'in:hourly,daily,weekly'],
            ['backup_retention_count', 'Keep this many database backups', 'number', 'required|integer|min:1|max:365'],
            ['automation_interval_minutes', 'Run automation every N minutes (worker)', 'number', 'required|integer|min:1|max:1440'],
            ['backup_remote_enabled', 'Copy backups to remote S3-compatible storage', 'checkbox', ''],
            ['backup_s3_endpoint', 'S3 endpoint (e.g. https://s3.amazonaws.com or https://<account>.r2.cloudflarestorage.com)', 'url', 'url|max:190'],
            ['backup_s3_bucket', 'S3 bucket', 'text', 'max:190'],
            ['backup_s3_region', 'S3 region', 'text', 'max:60'],
            ['backup_s3_key', 'S3 access key ID', 'text', 'max:190'],
            ['backup_s3_secret', 'S3 secret access key', 'password', ''],
            ['backup_s3_prefix', 'S3 key prefix', 'text', 'max:190'],
        ]],
        'ai' => ['label' => 'AI / VibeCoder', 'fields' => [
            ['ai_enabled', 'Enable the VibeCoder AI assistant for clients', 'checkbox', ''],
            ['groq_api_key', 'Groq API key (free open models for all clients)', 'password', ''],
            ['ai_free_daily_messages', 'Free AI messages per client per day', 'number', 'required|integer|min:0|max:10000'],
        ]],
        'manage2' => ['label' => 'cPanel licenses (Manage2)', 'fields' => [
            ['manage2_url', 'Manage2 URL', 'url', 'url|max:190'],
            ['manage2_user', 'Manage2 account email', 'email', 'email|max:190'],
            ['manage2_password', 'Manage2 password', 'password', ''],
            ['manage2_apikey', 'API key (optional; from Register Key-Based Authentication)', 'password', ''],
        ]],
        'portal' => ['label' => 'Client portal', 'fields' => [
            ['allow_registration', 'Allow customers to register themselves', 'checkbox', ''],
            ['min_password_length', 'Minimum password length', 'number', 'required|integer|min:8|max:64'],
            ['ticket_categories', 'Support ticket categories (comma-separated)', 'text', 'required|max:255'],
        ]],
        'website' => ['label' => 'Website hosts', 'fields' => [
            ['site_host', 'Marketing website hostname (no https://)', 'text', 'max:190'],
            ['admin_host', 'Admin portal hostname', 'text', 'max:190'],
            ['client_host', 'Client zone hostname', 'text', 'max:190'],
            ['site_tagline', 'Website tagline', 'text', 'max:190'],
            ['site_footer', 'Footer line', 'text', 'max:255'],
        ]],
    ];

    public function index(?string $section = null): string
    {
        $section = $section && isset(self::SECTIONS[$section]) ? $section : 'general';
        return $this->view('admin.settings.index', [
            'title' => 'Settings · ' . self::SECTIONS[$section]['label'],
            'section' => $section,
            'sections' => array_map(fn ($s) => $s['label'], self::SECTIONS),
            'fields' => self::SECTIONS[$section]['fields'],
        ]);
    }

    public function save(string $section): never
    {
        if (!isset(self::SECTIONS[$section])) {
            abort(404);
        }
        $rules = [];
        foreach (self::SECTIONS[$section]['fields'] as [$key, , $type, $rule]) {
            if ($rule !== '' && $type !== 'checkbox' && $type !== 'password') {
                $rules[$key] = $rule;
            }
        }
        $data = $this->validate($rules);
        $values = [];
        foreach (self::SECTIONS[$section]['fields'] as [$key, , $type]) {
            if ($type === 'checkbox') {
                $values[$key] = !empty($_POST[$key]) ? '1' : '0';
            } elseif ($type === 'password') {
                $v = trim((string) ($_POST[$key] ?? ''));
                if ($v !== '') {
                    $values[$key] = $v;
                }
            } elseif (array_key_exists($key, $data)) {
                $values[$key] = $data[$key];
            }
        }
        Settings::setMany($values);
        audit('settings.updated', 'system', null, ['section' => $section, 'keys' => array_keys($values)]);
        flash('success', 'Settings saved.');
        redirect('/settings/' . $section);
    }

    /** Send a test email using the saved SMTP settings. */
    public function testEmail(): never
    {
        $to = trim((string) Request::input('email', ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            back_with_errors(['email' => 'Enter a valid email address.'], '/settings/email');
        }
        try {
            $mailer = EmailChannel::mailer();
            $mailer->addAddress($to);
            $mailer->Subject = 'HostFlow test email';
            $mailer->Body = '<p>This is a test message from HostFlow at ' . e(setting('business_name')) . '. SMTP is working.</p>';
            $mailer->AltBody = 'This is a test message from HostFlow. SMTP is working.';
            $mailer->send();
            audit('settings.email_tested', 'system', null, ['to' => $to]);
            flash('success', 'Test email sent to ' . $to . '.');
        } catch (\Throwable $e) {
            flash('error', 'Could not send: ' . $e->getMessage());
        }
        redirect('/settings/email');
    }
}
