<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Mail\Mailbox;

/** Staff mailbox: read mail via IMAP, send via the configured SMTP. */
final class MailController extends Controller
{
    public function index(): string
    {
        $folder = trim((string) Request::query('folder', 'INBOX'));
        if ($folder === '') {
            $folder = 'INBOX';
        }
        $page = max(1, (int) Request::query('page', 1));
        $q = trim((string) Request::query('q', ''));
        $data = [
            'title' => 'Mail',
            'folder' => $folder,
            'q' => $q,
            'messages' => [],
            'total' => 0,
            'p' => paginate(0),
            'folders' => [],
            'unread' => [],
            'error' => null,
            'configured' => Mailbox::configured(),
        ];
        if ($data['configured']) {
            try {
                $mb = new Mailbox();
                // Sidebar (folders + unread) is cached briefly — the mail server
                // rate-limits IMAP logins, so don't reconnect on every page view.
                $cache = $_SESSION['mail_sidebar'] ?? null;
                if (is_array($cache) && time() - (int) ($cache['ts'] ?? 0) < 60) {
                    $data['folders'] = $cache['folders'];
                    $data['unread'] = $cache['unread'];
                } else {
                    $data['folders'] = $mb->folders();
                    $data['unread'] = $mb->unreadCounts($data['folders']);
                    $_SESSION['mail_sidebar'] = ['ts' => time(), 'folders' => $data['folders'], 'unread' => $data['unread']];
                }
                $res = $mb->list($folder, $page, $q !== '' ? $q : null);
                $data['messages'] = $res['messages'];
                $data['total'] = $res['total'];
                $data['p'] = paginate($res['total'], Mailbox::PER_PAGE);
                $data['p']['page'] = $res['page'];
            } catch (\Throwable $e) {
                $data['error'] = $e->getMessage();
            }
        }
        return $this->view('admin.mail.index', $data);
    }

    /** Bulk flag actions: mark selected read/unread, or mark the whole folder read. */
    public function flags(): never
    {
        $folder = trim((string) Request::input('folder', 'INBOX'));
        if ($folder === '') {
            $folder = 'INBOX';
        }
        $action = (string) Request::input('action', '');
        try {
            $mb = new Mailbox();
            if ($action === 'read_all') {
                $mb->markAllSeen($folder);
                audit('mail.marked_all_read', 'system', null, ['folder' => $folder]);
                flash('success', 'All messages in ' . Mailbox::label($folder) . ' marked as read.');
            } elseif (in_array($action, ['read', 'unread'], true)) {
                $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
                if (!$ids) {
                    flash('error', 'Select at least one message first.');
                } else {
                    $count = $mb->setSeen($folder, $ids, $action === 'read');
                    audit('mail.flags', 'system', null, ['folder' => $folder, 'action' => $action, 'count' => $count]);
                    flash('success', $count . ' message' . ($count === 1 ? '' : 's') . ' marked as ' . ($action === 'read' ? 'read' : 'unread') . '.');
                }
            } else {
                flash('error', 'Unknown mail action.');
            }
        } catch (\Throwable $e) {
            flash('error', 'Mailbox error: ' . $e->getMessage());
        }
        redirect('/mail', ['folder' => $folder]);
    }

    public function show(): string
    {
        $folder = trim((string) Request::query('folder', 'INBOX'));
        $id = (int) Request::query('id', 0);
        $message = null;
        $error = null;
        try {
            $message = (new Mailbox())->get($folder, $id);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        if ($message === null && $error === null) {
            abort(404);
        }
        return $this->view('admin.mail.show', [
            'title' => ($message['subject'] ?? 'Message'),
            'folder' => $folder,
            'm' => $message,
            'error' => $error,
            'back' => url('/mail', ['folder' => $folder]),
        ]);
    }

    public function compose(): string
    {
        return $this->view('admin.mail.compose', [
            'title' => 'Compose',
            'folder' => trim((string) Request::query('folder', 'INBOX')),
            'replyTo' => trim((string) Request::query('to', '')),
            'replySubject' => trim((string) Request::query('subject', '')),
            'configured' => Mailbox::configured(),
        ]);
    }

    public function send(): never
    {
        $data = $this->validate([
            'to' => 'required|max:500',
            'cc' => 'max:500',
            'bcc' => 'max:500',
            'subject' => 'required|max:190',
            'body' => 'required|max:50000',
            'format' => 'required|in:html,text',
        ]);
        $attachments = [];
        $files = $_FILES['attachments'] ?? null;
        if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                $tmp = $files['tmp_name'][$i] ?? '';
                if (!is_uploaded_file($tmp) || filesize($tmp) > Mailbox::MAX_ATTACHMENT_PUBLIC) {
                    continue;
                }
                $attachments[] = ['path' => $tmp, 'name' => basename((string) $name)];
                if (count($attachments) >= 5) {
                    break;
                }
            }
        }
        try {
            (new Mailbox())->send($data['to'], $data['cc'] ?? '', $data['bcc'] ?? '', $data['subject'], $data['body'], $data['format'], $attachments);
        } catch (\Throwable $e) {
            audit('mail.send_failed', 'system', null, ['error' => $e->getMessage()]);
            back_with_errors(['to' => 'Could not send: ' . $e->getMessage()], '/mail/compose');
        }
        audit('mail.sent', 'system', null, ['to' => $data['to'], 'subject' => $data['subject']]);
        flash('success', 'Message sent.');
        redirect('/mail');
    }

    public function attachment(): never
    {
        $folder = trim((string) Request::query('folder', 'INBOX'));
        $id = (int) Request::query('id', 0);
        $part = (string) Request::query('part', '');
        try {
            $file = (new Mailbox())->attachment($folder, $id, $part);
        } catch (\Throwable) {
            $file = null;
        }
        if ($file === null) {
            abort(404);
        }
        $filename = preg_replace('/[^\w.\- ]+/', '_', $file['filename']) ?: 'attachment';
        header('Content-Type: ' . $file['mime']);
        header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($file['filename']));
        header('Content-Length: ' . strlen($file['content']));
        header('X-Content-Type-Options: nosniff');
        echo $file['content'];
        exit;
    }
}
