<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Settings;
use App\Services\WhatsApp\WhatsAppApi;

/** Staff view of WhatsApp chatbot conversations, with manual reply. */
final class WhatsAppController extends Controller
{
    public function index(): string
    {
        $sessions = db()->fetchAll(
            "SELECT s.phone, s.customer_id, s.state, s.last_message_at, s.updated_at,
                    c.full_name, c.business_name, c.email,
                    (SELECT body FROM whatsapp_messages m WHERE m.phone = s.phone ORDER BY m.id DESC LIMIT 1) AS last_body,
                    (SELECT direction FROM whatsapp_messages m WHERE m.phone = s.phone ORDER BY m.id DESC LIMIT 1) AS last_dir,
                    (SELECT COUNT(*) FROM whatsapp_messages m WHERE m.phone = s.phone) AS msg_count
             FROM whatsapp_sessions s
             LEFT JOIN customers c ON c.id = s.customer_id
             ORDER BY s.last_message_at DESC, s.updated_at DESC LIMIT 200"
        );
        return $this->view('admin.whatsapp.index', [
            'title' => 'WhatsApp',
            'sessions' => $sessions,
            'botEnabled' => \App\Services\Settings::bool('whatsapp_bot_enabled'),
            'apiEnabled' => WhatsAppApi::enabled(),
        ]);
    }

    public function show(string $phone): string
    {
        $phone = urldecode($phone);
        $session = db()->fetch('SELECT * FROM whatsapp_sessions WHERE phone = ?', [$phone]);
        if (!$session) {
            abort(404);
        }
        $customer = $session['customer_id'] ? db()->fetch('SELECT * FROM customers WHERE id = ?', [$session['customer_id']]) : null;
        $messages = db()->fetchAll('SELECT * FROM whatsapp_messages WHERE phone = ? ORDER BY id DESC LIMIT 300', [$phone]);
        $messages = array_reverse($messages);
        return $this->view('admin.whatsapp.show', [
            'title' => 'WhatsApp · ' . $phone,
            'phone' => $phone,
            'session' => $session,
            'customer' => $customer,
            'messages' => $messages,
            'apiEnabled' => WhatsAppApi::enabled(),
        ]);
    }

    /** Dedicated chatbot control page: status, webhook setup, config, usage, capabilities. */
    public function bot(): string
    {
        return $this->view('admin.whatsapp.bot', [
            'title' => 'WhatsApp Chatbot',
            'botEnabled' => Settings::bool('whatsapp_bot_enabled'),
            'apiEnabled' => WhatsAppApi::enabled(),
            'businessNumber' => (string) Settings::get('whatsapp_business_number', ''),
            'verifyToken' => (string) Settings::get('whatsapp_verify_token', ''),
            'phoneNumberId' => (string) Settings::get('whatsapp_phone_number_id', ''),
            'tokenSet' => trim((string) Settings::get('whatsapp_access_token', '')) !== '',
            'appSecretSet' => trim((string) Settings::get('whatsapp_app_secret', '')) !== '',
            'pinSet' => trim((string) Settings::get('whatsapp_admin_pin', '')) !== '',
            'webhookUrl' => absolute_url('/webhooks/whatsapp'),
            'stats' => [
                'sessions' => (int) db()->fetchColumn('SELECT COUNT(*) FROM whatsapp_sessions'),
                'messages' => (int) db()->fetchColumn('SELECT COUNT(*) FROM whatsapp_messages'),
                'today' => (int) db()->fetchColumn('SELECT COUNT(*) FROM whatsapp_messages WHERE DATE(created_at) = CURDATE()'),
                'active24h' => (int) db()->fetchColumn('SELECT COUNT(*) FROM whatsapp_sessions WHERE last_message_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'),
            ],
        ]);
    }

    public function saveBotConfig(): never
    {
        Settings::set('whatsapp_bot_enabled', Request::input('whatsapp_bot_enabled') ? '1' : '0');
        $number = mb_substr(trim((string) Request::input('whatsapp_business_number', '')), 0, 30);
        Settings::set('whatsapp_business_number', $number);
        $verify = mb_substr(trim((string) Request::input('whatsapp_verify_token', '')), 0, 120);
        if ($verify !== '') {
            Settings::set('whatsapp_verify_token', $verify);
        }
        $pin = trim((string) Request::input('whatsapp_admin_pin', ''));
        if ($pin !== '') {
            if (mb_strlen($pin) < 4) {
                flash('error', 'The admin PIN must be at least 4 characters.');
                redirect('/whatsapp/bot');
            }
            Settings::set('whatsapp_admin_pin', password_hash($pin, PASSWORD_DEFAULT));
        }
        audit('settings.whatsapp_bot_updated', 'settings', null, ['bot_enabled' => Settings::bool('whatsapp_bot_enabled'), 'pin_changed' => $pin !== '']);
        flash('success', 'Chatbot configuration saved.');
        redirect('/whatsapp/bot');
    }

    public function resetSessions(): never
    {
        $count = (int) db()->fetchColumn('SELECT COUNT(*) FROM whatsapp_sessions');
        db()->query('DELETE FROM whatsapp_sessions');
        audit('whatsapp.sessions_reset', 'whatsapp', null, ['sessions_cleared' => $count]);
        flash('success', "All {$count} bot session(s) reset. Conversation history is kept — clients will start fresh menus on their next message.");
        redirect('/whatsapp/bot');
    }

    public function reply(string $phone): never
    {
        $phone = urldecode($phone);
        $message = trim((string) Request::input('message', ''));
        if ($message === '' || mb_strlen($message) > 4000) {
            flash('error', 'Enter a message (max 4000 characters).');
            redirect('/whatsapp/' . rawurlencode($phone));
        }
        if (!WhatsAppApi::enabled()) {
            flash('error', 'WhatsApp is not configured (Settings → Notifications).');
            redirect('/whatsapp/' . rawurlencode($phone));
        }
        $normalized = WhatsAppApi::normalize($phone) ?? $phone;
        $ok = WhatsAppApi::text($normalized, $message, 'staff') !== null;
        if ($ok) {
            audit('whatsapp.staff_reply', 'whatsapp', null, ['phone' => $phone]);
            flash('success', 'Message sent.');
        } else {
            flash('error', 'The message could not be sent — check the WhatsApp configuration and the conversation log.');
        }
        redirect('/whatsapp/' . rawurlencode($phone));
    }
}
