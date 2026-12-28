<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Services\Notifications\EmailChannel;
use App\Services\Settings;

/**
 * Thin IMAP mailbox client (PHP ext-imap) for the staff Mail page.
 * Credentials default to the SMTP settings so a single mailbox works for
 * both directions; imap_* settings can override when they differ.
 */
final class Mailbox
{
    public const PER_PAGE = 50;
    public const MAX_ATTACHMENT_PUBLIC = 15 * 1024 * 1024;

    public static function isAvailable(): bool
    {
        return extension_loaded('imap');
    }

    public static function configured(): bool
    {
        return self::isAvailable()
            && Settings::get('smtp_host') !== ''
            && (Settings::get('imap_username') !== '' || Settings::get('smtp_username') !== '');
    }

    private static function user(): string
    {
        return (string) (Settings::get('imap_username') !== '' ? Settings::get('imap_username') : Settings::get('smtp_username'));
    }

    private static function pass(): string
    {
        return (string) (Settings::get('imap_password') !== '' ? Settings::get('imap_password') : Settings::get('smtp_password'));
    }

    private static function flags(): string
    {
        return match ((string) (Settings::get('imap_encryption') !== '' ? Settings::get('imap_encryption') : 'ssl')) {
            'ssl' => '/imap/ssl',
            'tls' => '/imap/tls',
            default => '/imap',
        };
    }

    private static function host(): string
    {
        return (string) (Settings::get('imap_host') !== '' ? Settings::get('imap_host') : Settings::get('smtp_host'));
    }

    private static function port(): int
    {
        return (int) (Settings::get('imap_port') !== '' ? Settings::get('imap_port') : 993);
    }

    /** IMAP mailbox path, e.g. {mail.example.com:993/imap/ssl}INBOX */
    private static function path(string $folder): string
    {
        $name = preg_match('/[^\x00-\x7F]/', $folder) ? imap_utf7_encode($folder) : $folder;
        return '{' . self::host() . ':' . self::port() . self::flags() . '}' . $name;
    }

    /** IMAP connections are pooled per mailbox for the request — cPanel mail
     *  servers rate-limit logins, so we must not reconnect per operation. */
    private static array $conns = [];

    private static function open(string $folder, int $flags = 0)
    {
        $key = $folder . '|' . $flags;
        if (isset(self::$conns[$key])) {
            return self::$conns[$key];
        }
        $conn = @imap_open(self::path($folder), self::user(), self::pass(), $flags, 1, ['DISABLE_AUTHENTICATOR']);
        if ($conn === false) {
            $errors = implode('; ', imap_errors() ?: []);
            imap_errors(); // reset
            throw new \RuntimeException('IMAP connection failed: ' . ($errors !== '' ? $errors : 'cannot open mailbox ' . $folder));
        }
        return self::$conns[$key] = $conn;
    }

    private static function with(string $folder, callable $fn, int $flags = 0): mixed
    {
        return $fn(self::open($folder, $flags));
    }

    /** Short display label — strips the leading "INBOX." hierarchy prefix. */
    public static function label(string $folder): string
    {
        if (str_starts_with($folder, 'INBOX')) {
            $rest = substr($folder, 5);
            if ($rest !== '' && !preg_match('/^[A-Za-z0-9]/', $rest)) {
                return trim($rest, ".-/\\ \t");
            }
        }
        return $folder;
    }

    /** All mailboxes, decoded to UTF-8 names. */
    public function folders(): array
    {
        return self::with('INBOX', function ($conn) {
            $ref = '{' . self::host() . ':' . self::port() . self::flags() . '}';
            $list = imap_list($conn, $ref, '*') ?: [];
            $out = [];
            foreach ($list as $mb) {
                $name = str_starts_with($mb, $ref) ? substr($mb, strlen($ref)) : $mb;
                $out[] = self::decode($name);
            }
            sort($out, SORT_NATURAL | SORT_FLAG_CASE);
            // Keep INBOX first.
            usort($out, fn ($a, $b) => ($a === 'INBOX' ? -1 : ($b === 'INBOX' ? 1 : 0)));
            return array_values(array_unique($out));
        });
    }

    /** Unread counts for many folders over a single connection. */
    public function unreadCounts(array $folders): array
    {
        return self::with('INBOX', function ($conn) use ($folders) {
            $out = [];
            foreach ($folders as $f) {
                $status = @imap_status($conn, self::path($f), SA_UNSEEN);
                $out[$f] = $status ? (int) $status->unseen : 0;
            }
            return $out;
        });
    }

    /**
     * Message list for a folder.
     * @return array{messages: array, total: int, page: int, pages: int}
     */
    public function list(string $folder, int $page = 1, ?string $search = null): array
    {
        return self::with($folder, function ($conn) use ($page, $search) {
            if ($search !== null && $search !== '') {
                // TEXT matches the string anywhere in headers or body (RFC 3501).
                $q = addcslashes($search, "\"\\");
                $ids = imap_search($conn, 'TEXT "' . $q . '"') ?: [];
            } else {
                $ids = imap_search($conn, 'ALL') ?: [];
            }
            $total = count($ids);
            rsort($ids, SORT_NUMERIC);
            $pages = max(1, (int) ceil($total / self::PER_PAGE));
            $page = max(1, min($page, $pages));
            $slice = array_slice($ids, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
            $overviews = $slice ? (imap_fetch_overview($conn, implode(',', $slice)) ?: []) : [];
            $byId = [];
            foreach ($overviews as $o) {
                $byId[(int) $o->msgno] = $o;
            }
            $messages = [];
            foreach ($slice as $id) {
                $o = $byId[$id] ?? null;
                if (!$o) {
                    continue;
                }
                $messages[] = [
                    'id' => $id,
                    'subject' => self::decode($o->subject ?? '(no subject)'),
                    'from' => self::decode($o->from ?? ''),
                    'date' => $o->date ?? '',
                    'seen' => !empty($o->seen),
                    'size' => (int) ($o->size ?? 0),
                ];
            }
            return ['messages' => $messages, 'total' => $total, 'page' => $page, 'pages' => $pages];
        });
    }

    /** Full message: headers, body (text preferred) and attachment metadata. */
    public function get(string $folder, int $id): ?array
    {
        return self::with($folder, function ($conn) use ($id) {
            $overviews = imap_fetch_overview($conn, (string) $id) ?: [];
            if (!$overviews) {
                return null;
            }
            $o = $overviews[0];
            $struct = imap_fetchstructure($conn, $id);
            $leaves = self::leaves($struct);

            $textPart = null;
            $htmlPart = null;
            $attachments = [];
            foreach ($leaves as $leaf) {
                if ($this->isAttachment($leaf)) {
                    $attachments[] = [
                        'part' => $leaf['part'],
                        'filename' => $leaf['filename'] !== '' ? $leaf['filename'] : 'attachment-' . $leaf['part'],
                        'mime' => $this->mime($leaf),
                        'size' => $leaf['size'],
                    ];
                } elseif ($leaf['subtype'] === 'PLAIN') {
                    $textPart = $leaf;
                } elseif ($leaf['subtype'] === 'HTML' && $htmlPart === null) {
                    $htmlPart = $leaf;
                }
            }
            if ($textPart !== null && !isset($textPart['body'])) {
                $textPart['body'] = self::fetchBody($conn, $id, $textPart['part'], $textPart['struct'] ?? null);
            }
            if ($htmlPart !== null && !isset($htmlPart['body'])) {
                $htmlPart['body'] = self::fetchBody($conn, $id, $htmlPart['part'], $htmlPart['struct'] ?? null);
            }

            // Mark as read.
            @imap_setflag_full($conn, (string) $id, '\\Seen');

            return [
                'id' => $id,
                'subject' => self::decode($o->subject ?? '(no subject)'),
                'from' => self::decode($o->from ?? ''),
                'to' => self::decode($o->to ?? ''),
                'cc' => self::decode($o->cc ?? ''),
                'date' => $o->date ?? '',
                'text' => $textPart['body'] ?? null,
                'html' => $htmlPart['body'] ?? null,
                'attachments' => $attachments,
                'seen' => true,
            ];
        });
    }

    /** Fetch and decode one body part (or whole body when $part is ''). */
    private static function fetchBody($conn, int $id, string $part, ?object $struct): string
    {
        $raw = $part === '' ? imap_body($conn, $id) : imap_fetchbody($conn, $id, $part, FT_PEEK);
        if ($raw === false) {
            return '';
        }
        $encoding = (int) ($struct->encoding ?? 0);
        $body = match ($encoding) {
            3 => imap_base64($raw),
            4 => imap_qprint($raw),
            default => $raw,
        };
        // Best-effort charset conversion for text parts.
        $charset = self::partCharset($struct);
        if ($charset !== '' && $charset !== 'UTF-8' && strcasecmp($charset, 'utf-8') !== 0) {
            $converted = @mb_convert_encoding($body, 'UTF-8', $charset);
            if ($converted !== false) {
                $body = $converted;
            }
        }
        return (string) $body;
    }

    /** Download one attachment part. */
    public function attachment(string $folder, int $id, string $part): ?array
    {
        return self::with($folder, function ($conn) use ($id, $part) {
            if (!preg_match('/^[0-9.]+$/', $part)) {
                return null;
            }
            $leaf = $this->findLeaf(imap_fetchstructure($conn, $id), $part);
            if ($leaf === null || !$this->isAttachment($leaf)) {
                return null;
            }
            $raw = imap_fetchbody($conn, $id, $part, FT_PEEK);
            if ($raw === false || strlen($raw) > self::MAX_ATTACHMENT_PUBLIC * 2) {
                return null;
            }
            $encoding = (int) ($leaf['encoding'] ?? 0);
            $content = match ($encoding) {
                3 => imap_base64($raw),
                4 => imap_qprint($raw),
                default => $raw,
            };
            return [
                'filename' => $leaf['filename'] !== '' ? $leaf['filename'] : 'attachment-' . $part,
                'mime' => $this->mime($leaf),
                'content' => (string) $content,
            ];
        });
    }

    /** Set or clear the \\Seen flag on specific messages (sequence numbers). */
    public function setSeen(string $folder, array $ids, bool $seen): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return 0;
        }
        return self::with($folder, function ($conn) use ($ids, $seen) {
            // \Seen is the only flag involved: set it for read, clear it for unread.
            $ok = $seen
                ? imap_setflag_full($conn, implode(',', $ids), '\\Seen')
                : imap_clearflag_full($conn, implode(',', $ids), '\\Seen');
            return $ok ? count($ids) : 0;
        });
    }

    /** Mark every message in a folder as read. */
    public function markAllSeen(string $folder): void
    {
        self::with($folder, function ($conn) {
            imap_setflag_full($conn, '1:*', '\\Seen');
        });
    }

    /** Send a message via the configured SMTP (PHPMailer) settings. */
    public function send(string $to, string $cc, string $bcc, string $subject, string $body, string $format, array $attachments = []): void
    {
        $mail = EmailChannel::mailer();
        foreach (self::addresses($to) as $a) {
            $mail->addAddress($a);
        }
        foreach (self::addresses($cc) as $a) {
            $mail->addCC($a);
        }
        foreach (self::addresses($bcc) as $a) {
            $mail->addBCC($a);
        }
        $mail->Subject = $subject;
        if ($format === 'html') {
            $mail->isHTML(true);
            $mail->Body = $body;
            $mail->AltBody = trim(html_entity_decode(strip_tags($body)));
        } else {
            $mail->isHTML(false);
            $mail->Body = $body;
        }
        foreach ($attachments as $file) {
            if (is_file($file['path']) && filesize($file['path']) <= self::MAX_ATTACHMENT_PUBLIC) {
                $mail->addAttachment($file['path'], $file['name']);
            }
        }
        try {
            $mail->send();
        } catch (\Throwable $e) {
            throw new \RuntimeException('SMTP error: ' . $mail->ErrorInfo, 0, $e);
        }
    }

    /** Split a comma/semicolon separated address list into valid emails. */
    private static function addresses(string $list): array
    {
        $out = [];
        foreach (preg_split('/[,;]+/', $list) ?: [] as $part) {
            $part = trim($part);
            if (filter_var($part, FILTER_VALIDATE_EMAIL)) {
                $out[] = $part;
            }
        }
        return array_values(array_unique($out));
    }

    /** Recursive walk of the MIME structure → flat leaf list. */
    private function leaves(?object $struct, string $prefix = ''): array
    {
        if (!$struct) {
            return [];
        }
        if (empty($struct->parts)) {
            return [[
                'part' => $prefix === '' ? '' : $prefix,
                'type' => (int) ($struct->type ?? 0),
                'subtype' => strtoupper((string) ($struct->subtype ?? '')),
                'disposition' => strtolower((string) ($struct->disposition ?? '')),
                'filename' => $this->filename($struct),
                'encoding' => (int) ($struct->encoding ?? 0),
                'size' => (int) ($struct->bytes ?? 0),
                'struct' => $struct,
            ]];
        }
        $out = [];
        foreach ($struct->parts as $i => $sub) {
            $part = $prefix === '' ? (string) ($i + 1) : $prefix . '.' . ($i + 1);
            $out = array_merge($out, $this->leaves($sub, $part));
        }
        return $out;
    }

    private function findLeaf(?object $struct, string $wanted): ?array
    {
        foreach ($this->leaves($struct) as $leaf) {
            if ($leaf['part'] === $wanted) {
                return $leaf;
            }
        }
        return null;
    }

    private function isAttachment(array $leaf): bool
    {
        if ($leaf['part'] === '' || $leaf['type'] === 2 /* multipart never a leaf anyway */) {
            return false;
        }
        if ($leaf['disposition'] === 'attachment') {
            return true;
        }
        if ($leaf['filename'] !== '') {
            return true;
        }
        // Non-text parts without a filename are still downloadable (images, archives…).
        return $leaf['type'] !== 0;
    }

    private function mime(array $leaf): string
    {
        $types = [0 => 'text', 1 => 'multipart', 2 => 'message', 3 => 'application', 4 => 'audio', 5 => 'image', 6 => 'video'];
        $main = $types[$leaf['type']] ?? 'application';
        $sub = strtolower($leaf['subtype'] !== '' ? $leaf['subtype'] : 'octet-stream');
        return $main . '/' . ($sub === '' ? 'octet-stream' : $sub);
    }

    private function filename(object $struct): string
    {
        foreach (['dparameters' => 'filename*', 'parameters' => 'filename'] as $group => $key) {
            foreach (($struct->{$group} ?? []) as $p) {
                if (strtolower((string) $p->attribute) === $key) {
                    return self::decodeParam((string) $p->value);
                }
            }
        }
        return '';
    }

    private static function decodeParam(string $value): string
    {
        $value = trim($value, " \t\"'");
        if (preg_match("/^=\?([^?]+)\?[^?]+\?([^?]+)\?=$/i", $value)) {
            return self::decode($value);
        }
        // RFC 2231 encoded filename*=utf-8''…
        if (preg_match("/^[\w-]+'[^']*'(.*)$/", $value, $m)) {
            $raw = rawurldecode($m[1]);
            return mb_check_encoding($raw, 'UTF-8') ? $raw : self::decode($value);
        }
        return self::decode($value);
    }

    private static function partCharset(?object $struct): string
    {
        foreach (($struct->parameters ?? []) as $p) {
            if (strtolower((string) $p->attribute) === 'charset') {
                return trim((string) $p->value, " \t\"'");
            }
        }
        return '';
    }

    /** Decode RFC 2047 / UTF-7 mailbox names and header text to UTF-8. */
    private static function decode(string $value): string
    {
        if ($value === '') {
            return '';
        }
        // Header-encoded words (=?.?=) → UTF-8.
        if (str_contains($value, '=?')) {
            $decoded = @imap_utf8($value);
            if (is_string($decoded) && $decoded !== '') {
                $value = $decoded;
            }
        }
        // Modified UTF-7 mailbox names.
        if (str_contains($value, '&')) {
            $d = @imap_utf7_decode($value);
            if (is_string($d) && $d !== '' && !str_contains($d, '?')) {
                $value = $d;
            }
        }
        return $value;
    }
}
