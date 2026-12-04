<?php

declare(strict_types=1);

namespace App\Services\Site;

use App\Core\Database;

/**
 * Marketing-site CMS. Pages, section blocks and menus live in the HostFlow
 * database so the public website, client portal and admin portal share one
 * catalogue of plans. Plan blocks read `hosting_plans` — they never call WHM.
 */
final class SiteCms
{
    public const TYPES = [
        'hero' => 'Hero',
        'rich_text' => 'Rich text',
        'features' => 'Feature cards',
        'plans' => 'Hosting plans',
        'steps' => 'Steps',
        'faq' => 'FAQ',
        'cta' => 'Call to action',
        'contact' => 'Contact form',
    ];

    public const RESERVED = [
        'install', 'login', 'register', 'logout', 'forgot-password', 'reset-password',
        'dashboard', 'customers', 'hosting', 'nodejs', 'vps', 'email-hosting', 'domains',
        'billing', 'payments', 'automation', 'backups', 'queue', 'ai-usage', 'support',
        'whatsapp', 'reports', 'expenses', 'integrations', 'staff', 'activity-log',
        'settings', 'client', 'order', 'webhooks', 'deploy', 'cron', 'assets', 'website',
        'favicon.ico', 'index.php',
    ];

    public static function home(bool $publishedOnly = true): ?array
    {
        if (!self::ready()) {
            return null;
        }
        $sql = 'SELECT * FROM site_pages WHERE is_home = 1';
        if ($publishedOnly) {
            $sql .= " AND status = 'published'";
        }
        $sql .= ' ORDER BY id LIMIT 1';
        $page = db()->fetch($sql);
        return $page ? self::hydrate($page) : null;
    }

    public static function publishedBySlug(string $slug, bool $publishedOnly = true): ?array
    {
        if (!self::ready()) {
            return null;
        }
        $slug = strtolower(trim($slug, '/'));
        if ($slug === '' || $slug === 'home') {
            return self::home($publishedOnly);
        }
        $sql = 'SELECT * FROM site_pages WHERE slug = ?';
        $params = [$slug];
        if ($publishedOnly) {
            $sql .= " AND status = 'published'";
        }
        $page = db()->fetch($sql, $params);
        return $page ? self::hydrate($page) : null;
    }

    public static function pages(): array
    {
        if (!self::ready()) {
            return [];
        }
        return db()->fetchAll('SELECT p.*, (SELECT COUNT(*) FROM site_blocks b WHERE b.page_id = p.id) AS blocks FROM site_pages p ORDER BY is_home DESC, sort_order, title');
    }

    public static function path(array $page): string
    {
        return !empty($page['is_home']) ? '/' : '/' . ltrim((string) $page['slug'], '/');
    }

    public static function normalizePathForNav(string $url): string
    {
        if (preg_match('#^https?://#', $url) || str_starts_with($url, '#')) {
            return $url;
        }
        return \App\Services\Site\SiteHosts::normalizePath(explode('#', $url, 2)[0]);
    }

    public static function menus(?string $location = null): array
    {
        if (!self::ready()) {
            return $location ? [] : ['header' => [], 'footer' => []];
        }
        try {
            $rows = db()->fetchAll('SELECT * FROM site_menus ORDER BY location, sort_order, id');
        } catch (\PDOException) {
            return $location ? [] : ['header' => [], 'footer' => []];
        }
        $out = ['header' => [], 'footer' => []];
        foreach ($rows as $row) {
            $out[$row['location']][] = $row;
        }
        return $location ? ($out[$location] ?? []) : $out;
    }

    public static function payload(array $block): array
    {
        $raw = $block['payload'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /** Feature / step / FAQ items from payload JSON or "Title | Body" lines. */
    public static function items(array $block): array
    {
        $payload = self::payload($block);
        if (!empty($payload['items']) && is_array($payload['items'])) {
            $items = [];
            foreach ($payload['items'] as $item) {
                if (is_string($item)) {
                    $items[] = ['title' => $item, 'body' => ''];
                    continue;
                }
                if (!is_array($item)) {
                    continue;
                }
                $items[] = [
                    'title' => (string) ($item['title'] ?? $item['q'] ?? ''),
                    'body' => (string) ($item['body'] ?? $item['a'] ?? ''),
                ];
            }
            if ($items) {
                return $items;
            }
        }
        $items = [];
        foreach (preg_split('/\r?\n/', (string) ($block['body'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '|')) {
                [$title, $body] = array_map('trim', explode('|', $line, 2));
                $items[] = ['title' => $title, 'body' => $body];
            } else {
                $items[] = ['title' => $line, 'body' => ''];
            }
        }
        return $items;
    }

    public static function itemsToText(array $block): string
    {
        $lines = [];
        foreach (self::items($block) as $item) {
            $lines[] = $item['body'] !== '' ? $item['title'] . ' | ' . $item['body'] : $item['title'];
        }
        return implode("\n", $lines);
    }

    public static function parseItemLines(string $text): array
    {
        $items = [];
        foreach (preg_split('/\r?\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '|')) {
                [$title, $body] = array_map('trim', explode('|', $line, 2));
                $items[] = ['title' => $title, 'body' => $body];
            } else {
                $items[] = ['title' => $line, 'body' => ''];
            }
        }
        return $items;
    }

    public static function plans(?string $type = null): array
    {
        if (!Database::isConnected()) {
            return [];
        }
        try {
            if ($type) {
                return db()->fetchAll("SELECT * FROM hosting_plans WHERE status = 'active' AND type = ? ORDER BY sort_order, name", [$type]);
            }
            return db()->fetchAll("SELECT * FROM hosting_plans WHERE status = 'active' ORDER BY type, sort_order, name");
        } catch (\PDOException) {
            return [];
        }
    }

    public static function formatBody(string $body): string
    {
        $body = trim($body);
        if ($body === '') {
            return '';
        }
        if ($body !== strip_tags($body)) {
            return self::sanitizeHtml($body);
        }
        return nl2br(e($body), false);
    }

    public static function sanitizeHtml(string $html): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|textarea|button|link|meta)[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|link|meta)[^>]*/?>#is', '', $html) ?? $html;
        $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? $html;
        $html = preg_replace('#(href|src)\s*=\s*([\'"])\s*javascript:[^\'"]*\2#i', '$1=$2#$2', $html) ?? $html;
        return $html;
    }

    public static function isReservedSlug(string $slug): bool
    {
        $slug = strtolower(trim($slug, '/'));
        return in_array($slug, self::RESERVED, true);
    }

    public static function slugify(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? $value;
        return trim($value, '-') ?: 'page';
    }

    /**
     * Insert the default Global Space Web marketing site when the CMS is empty.
     * Plans on those pages come from hosting_plans at render time.
     */
    public static function seedDefaults(\App\Core\Database $db): void
    {
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM site_pages') > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $brand = 'Global Space Web Hosting';

        $addPage = function (array $page, array $blocks) use ($db, $now): int {
            $id = $db->insert('site_pages', array_merge($page, ['created_at' => $now, 'updated_at' => $now]));
            $sort = 10;
            foreach ($blocks as $block) {
                $payload = $block['payload'] ?? null;
                $db->insert('site_blocks', [
                    'page_id' => $id,
                    'type' => $block['type'],
                    'heading' => $block['heading'] ?? null,
                    'body' => $block['body'] ?? null,
                    'payload' => $payload ? json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
                    'sort_order' => $sort,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $sort += 10;
            }
            return $id;
        };

        $addPage([
            'slug' => 'home',
            'title' => 'Home',
            'nav_label' => 'Home',
            'meta_description' => 'cPanel web hosting, VPS, Node.js and domains in Zimbabwe. Instant activation, local support, automatic renewals.',
            'status' => 'published',
            'is_home' => 1,
            'sort_order' => 10,
        ], [
            [
                'type' => 'hero',
                'heading' => "Fast, reliable hosting\nfor your business",
                'body' => $brand . ' — cPanel hosting with instant activation, secure online payments and automatic renewals. Built in Zimbabwe, for Zimbabwe.',
                'payload' => [
                    'eyebrow' => 'Hosting · Domains · VPS',
                    'primary_label' => 'View plans',
                    'primary_url' => '/web-hosting',
                    'secondary_label' => 'Client Portal',
                    'secondary_url' => '/login',
                ],
            ],
            [
                'type' => 'features',
                'heading' => 'Why businesses stay with us',
                'payload' => [
                    'items' => [
                        ['title' => 'Instant activation', 'body' => 'Pay online and your cPanel account is created automatically. No waiting on a ticket.'],
                        ['title' => 'Local support', 'body' => 'Talk to a real person in Zimbabwe by ticket, email or WhatsApp — not a distant call centre.'],
                        ['title' => 'Automatic renewals', 'body' => 'Invoices go out before expiry. Pay and stay online. Miss a payment and we pause, not delete.'],
                        ['title' => 'Free SSL on every site', 'body' => 'HTTPS is included. Certificates renew with the service so browsers stay happy.'],
                        ['title' => 'One client portal', 'body' => 'Hosting, domains, invoices and support live in one portal — the same plans you see on this website.'],
                        ['title' => 'Pay the way you already pay', 'body' => 'Cards, mobile money and bank transfer. USD invoices with a clear paper trail.'],
                        ['title' => 'Free website migration', 'body' => 'We move your existing site to our servers at no extra cost — files, databases and email included.'],
                        ['title' => 'Backups you can restore', 'body' => 'Client backups are built in, so you can roll back a bad update yourself from the portal.'],
                    ],
                ],
            ],
            [
                'type' => 'plans',
                'heading' => 'Hosting plans',
                'body' => 'Every plan below is the same package you will be billed for. Change a plan in the admin portal and this page updates with it.',
                'payload' => ['plan_type' => ''],
            ],
            [
                'type' => 'steps',
                'heading' => 'Online in four steps',
                'payload' => [
                    'items' => [
                        ['title' => 'Choose a plan', 'body' => 'Pick the hosting package that fits your project.'],
                        ['title' => 'Pay securely', 'body' => 'Pay online by card or mobile money.'],
                        ['title' => 'Instant activation', 'body' => 'Your cPanel account is created as soon as payment clears.'],
                        ['title' => 'Stay online', 'body' => 'Renewal invoices are generated automatically — never lose your site.'],
                    ],
                ],
            ],
            [
                'type' => 'cta',
                'heading' => 'Ready to move your site?',
                'body' => 'Open a client portal account, order hosting, and go live the same day.',
                'payload' => ['button_label' => 'Create an account', 'button_url' => '/register'],
            ],
        ]);

        $addPage([
            'slug' => 'web-hosting',
            'title' => 'Web hosting',
            'nav_label' => 'Web hosting',
            'meta_description' => 'cPanel web hosting in Zimbabwe with SSD storage, free SSL, email and instant activation.',
            'status' => 'published',
            'is_home' => 0,
            'sort_order' => 20,
        ], [
            [
                'type' => 'hero',
                'heading' => 'cPanel web hosting',
                'body' => 'SSD storage, free SSL, email and one-click apps. Plans below are billed exactly as shown — edit them any time from the admin portal.',
                'payload' => [
                    'eyebrow' => 'Shared hosting',
                    'primary_label' => 'Order hosting',
                    'primary_url' => '#plans',
                    'secondary_label' => 'Talk to us',
                    'secondary_url' => '/contact',
                ],
            ],
            [
                'type' => 'rich_text',
                'heading' => 'Built for Zimbabwean sites',
                'body' => "Every web plan includes a cPanel control panel, a free SSL certificate, email accounts and daily-friendly backups. PHP versions are selected on the server, so WordPress, Laravel and custom PHP apps all run here.\n\nWhen a customer pays, HostFlow provisions the account on the same WHM server that already hosts your sites. The website does not talk to WHM on its own — billing and hosting share one plan list.",
            ],
            [
                'type' => 'plans',
                'heading' => 'Web hosting plans',
                'payload' => ['plan_type' => 'web'],
            ],
            [
                'type' => 'faq',
                'heading' => 'Web hosting questions',
                'payload' => [
                    'items' => [
                        ['title' => 'How fast is activation?', 'body' => 'As soon as payment is confirmed, the cPanel account is created automatically on the mapped plan.'],
                        ['title' => 'Can I host more than one domain?', 'body' => 'Yes — addon domain limits are listed on each plan. Unlimited means the server policy, not a hidden cap on this page.'],
                        ['title' => 'Do you offer WordPress?', 'body' => 'Yes. Install WordPress from Softaculous / cPanel, or upload your own files over FTP or Git.'],
                    ],
                ],
            ],
            [
                'type' => 'cta',
                'heading' => 'Need a hand choosing?',
                'body' => 'Tell us about the site and we will point you at the right plan.',
                'payload' => ['button_label' => 'Contact us', 'button_url' => '/contact'],
            ],
        ]);

        $addPage([
            'slug' => 'nodejs-hosting',
            'title' => 'Node.js hosting',
            'nav_label' => 'Node.js',
            'meta_description' => 'Node.js hosting on cPanel with version selector, SSD storage and free SSL.',
            'status' => 'published',
            'is_home' => 0,
            'sort_order' => 30,
        ], [
            [
                'type' => 'hero',
                'heading' => 'Node.js hosting',
                'body' => 'Run APIs, bots and apps on the same platform as your websites. Pick a Node version in cPanel and deploy.',
                'payload' => [
                    'eyebrow' => 'Application hosting',
                    'primary_label' => 'View Node plans',
                    'primary_url' => '#plans',
                    'secondary_label' => 'Web hosting',
                    'secondary_url' => '/web-hosting',
                ],
            ],
            [
                'type' => 'plans',
                'heading' => 'Node.js plans',
                'payload' => ['plan_type' => 'nodejs'],
            ],
            [
                'type' => 'features',
                'heading' => 'What you get',
                'payload' => [
                    'items' => [
                        ['title' => 'Version selector', 'body' => 'Choose the Node.js runtime your app is built for, from the cPanel Node Selector.'],
                        ['title' => 'Custom domain + SSL', 'body' => 'Point your domain, we issue a certificate. HTTPS is the default.'],
                        ['title' => 'Same client portal', 'body' => 'Invoices, upgrades and support sit next to your web hosting — one login.'],
                    ],
                ],
            ],
        ]);

        $addPage([
            'slug' => 'vps-hosting',
            'title' => 'VPS hosting',
            'nav_label' => 'VPS',
            'meta_description' => 'VPS servers with full root access, NVMe storage and a choice of Linux distributions.',
            'status' => 'published',
            'is_home' => 0,
            'sort_order' => 40,
        ], [
            [
                'type' => 'hero',
                'heading' => 'VPS with full root',
                'body' => 'When shared hosting is no longer enough. Dedicated CPU, RAM and NVMe — you choose the OS.',
                'payload' => [
                    'eyebrow' => 'Virtual servers',
                    'primary_label' => 'View VPS plans',
                    'primary_url' => '#plans',
                    'secondary_label' => 'Talk to sales',
                    'secondary_url' => '/contact',
                ],
            ],
            [
                'type' => 'plans',
                'heading' => 'VPS plans',
                'payload' => ['plan_type' => 'vps'],
            ],
            [
                'type' => 'rich_text',
                'heading' => 'How VPS provisioning works',
                'body' => "VPS orders are billed in HostFlow like any other service. After payment, our team builds the server and puts the IP, SSH user and password into your client portal (credentials are encrypted at rest). Suspend and unsuspend raise a staff task so nothing is left hanging on the hypervisor.",
            ],
        ]);

        $addPage([
            'slug' => 'domain-names',
            'title' => 'Domain names',
            'nav_label' => 'Domains',
            'meta_description' => 'Register and renew .co.zw and international domains with HostFlow billing and reminders.',
            'status' => 'published',
            'is_home' => 0,
            'sort_order' => 50,
        ], [
            [
                'type' => 'hero',
                'heading' => 'Domains that stay renewed',
                'body' => 'Search, register and renew from the client portal. Expiry reminders go out automatically so a lapsed domain is never a surprise.',
                'payload' => [
                    'eyebrow' => 'Registration & renewals',
                    'primary_label' => 'Open client portal',
                    'primary_url' => '/login',
                    'secondary_label' => 'Hosting plans',
                    'secondary_url' => '/web-hosting',
                ],
            ],
            [
                'type' => 'features',
                'heading' => 'Domain care, included',
                'payload' => [
                    'items' => [
                        ['title' => 'Local and global TLDs', 'body' => '.co.zw, .com, .net and more — priced in the same currency as your hosting.'],
                        ['title' => 'Reminders before expiry', 'body' => 'We invoice ahead of time and nudge you by email (and WhatsApp if you enable it).'],
                        ['title' => 'DNS with your hosting', 'body' => 'Point nameservers at us and the website, mail and SSL all live in one place.'],
                    ],
                ],
            ],
            [
                'type' => 'cta',
                'heading' => 'Register a domain',
                'body' => 'Sign in to the client portal to search availability and check out.',
                'payload' => ['button_label' => 'Go to client portal', 'button_url' => '/login'],
            ],
        ]);

        $addPage([
            'slug' => 'about',
            'title' => 'About us',
            'nav_label' => 'About',
            'meta_description' => 'Global Space Web Hosting — Zimbabwean web hosting, domains and VPS with local support.',
            'status' => 'published',
            'is_home' => 0,
            'sort_order' => 60,
        ], [
            [
                'type' => 'hero',
                'heading' => 'Hosting, built around billing that actually works',
                'body' => $brand . ' runs websites, mail and apps for businesses across Zimbabwe. This website, the client portal and the admin portal are one system — the plan you order is the plan we provision.',
                'payload' => [
                    'eyebrow' => 'Global Space Web',
                    'primary_label' => 'Our plans',
                    'primary_url' => '/web-hosting',
                    'secondary_label' => 'Contact',
                    'secondary_url' => '/contact',
                ],
            ],
            [
                'type' => 'rich_text',
                'heading' => 'A hosting partner, not just a server',
                'body' => "Global Space Web Hosting is a Zimbabwean company. We run cPanel web hosting, Node.js applications, VPS servers and domains on infrastructure we manage ourselves, backed by support that answers in your timezone.\n\nWhether you are launching a first website or moving an established business online, you get clear pricing, instant activation and a team you can actually reach.",
            ],
            [
                'type' => 'features',
                'heading' => 'What we stand for',
                'payload' => [
                    'items' => [
                        ['title' => 'Clear prices', 'body' => 'USD invoices, listed cycles, no surprise add-ons on the checkout page.'],
                        ['title' => 'Humans on support', 'body' => 'Tickets, email and WhatsApp land with the same team that runs the servers.'],
                        ['title' => 'Automation with a brake', 'body' => 'Renewals, reminders and suspensions are automatic. Termination is a deliberate staff action.'],
                    ],
                ],
            ],
        ]);

        $addPage([
            'slug' => 'contact',
            'title' => 'Contact',
            'nav_label' => 'Contact',
            'meta_description' => 'Contact Global Space Web Hosting — sales, support and billing.',
            'status' => 'published',
            'is_home' => 0,
            'sort_order' => 70,
        ], [
            [
                'type' => 'hero',
                'heading' => 'Talk to us',
                'body' => 'Sales, migrations, billing questions — send a message and we will get back to you. Existing customers can also open a ticket in the client portal.',
                'payload' => [
                    'eyebrow' => 'Support',
                    'primary_label' => 'Client Portal',
                    'primary_url' => '/login',
                    'secondary_label' => 'Hosting plans',
                    'secondary_url' => '/web-hosting',
                ],
            ],
            [
                'type' => 'contact',
                'heading' => 'Send a message',
                'body' => 'We read every enquiry. If you already host with us, signing in to the client portal is faster for account-specific help.',
            ],
        ]);

        $menus = [
            ['header', 'Home', '/', 10],
            ['header', 'Web hosting', '/web-hosting', 20],
            ['header', 'Domains', '/domain-names', 30],
            ['header', 'About', '/about', 40],
            ['header', 'Contact', '/contact', 50],
            ['footer', 'Web hosting', '/web-hosting', 10],
            ['footer', 'Node.js hosting', '/nodejs-hosting', 20],
            ['footer', 'VPS', '/vps-hosting', 30],
            ['footer', 'Domains', '/domain-names', 40],
            ['footer', 'About', '/about', 50],
            ['footer', 'Contact', '/contact', 60],
        ];
        foreach ($menus as [$location, $label, $url, $sort]) {
            $db->insert('site_menus', [
                'location' => $location,
                'label' => $label,
                'url' => $url,
                'sort_order' => $sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private static function hydrate(array $page): array
    {
        $page['blocks'] = db()->fetchAll('SELECT * FROM site_blocks WHERE page_id = ? ORDER BY sort_order, id', [(int) $page['id']]);
        $page['path'] = self::path($page);
        return $page;
    }

    private static function ready(): bool
    {
        return hostflow_installed() && Database::isConnected();
    }
}
