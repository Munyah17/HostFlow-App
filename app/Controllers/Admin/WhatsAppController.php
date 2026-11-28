<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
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
