<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Services\Settings;
use App\Services\Site\SiteCms;
use App\Services\Site\SiteHosts;

final class WebsiteController extends Controller
{
    public function index(): string
    {
        $inquiries = 0;
        try {
            $inquiries = (int) db()->fetchColumn('SELECT COUNT(*) FROM site_inquiries');
        } catch (\PDOException) {
        }
        return $this->view('admin.website.index', [
            'title' => 'Website',
            'pages' => SiteCms::pages(),
            'menus' => SiteCms::menus(),
            'inquiries' => $inquiries,
            'types' => SiteCms::TYPES,
        ]);
    }

    public function create(): string
    {
        return $this->view('admin.website.page-form', [
            'title' => 'New page',
            'page' => null,
            'blocks' => [],
        ]);
    }

    public function store(): never
    {
        $data = $this->pageData();
        $id = db()->transaction(function ($db) use ($data) {
            if (!empty($data['is_home'])) {
                $db->query('UPDATE site_pages SET is_home = 0');
            }
            return $db->insert('site_pages', $data);
        });
        audit('website.page_created', 'site_page', $id, ['slug' => $data['slug']]);
        flash('success', 'Page created. Add sections below.');
        redirect('/website/pages/edit/' . $id);
    }

    public function edit(string|int $id): string
    {
        $page = $this->findOrFail('site_pages', (int) $id);
        $blocks = db()->fetchAll('SELECT * FROM site_blocks WHERE page_id = ? ORDER BY sort_order, id', [(int) $id]);
        return $this->view('admin.website.page-form', [
            'title' => 'Edit page · ' . $page['title'],
            'page' => $page,
            'blocks' => $blocks,
        ]);
    }

    public function update(string|int $id): never
    {
        $page = $this->findOrFail('site_pages', (int) $id);
        $data = $this->pageData((int) $id);
        db()->transaction(function ($db) use ($id, $data) {
            if (!empty($data['is_home'])) {
                $db->query('UPDATE site_pages SET is_home = 0 WHERE id <> ?', [(int) $id]);
            }
            $db->update('site_pages', $data, 'id = :id', ['id' => (int) $id]);
        });
        audit('website.page_updated', 'site_page', (int) $id, ['slug' => $data['slug']]);
        flash('success', 'Page saved.');
        redirect('/website/pages/edit/' . (int) $id);
    }

    public function delete(string|int $id): never
    {
        $page = $this->findOrFail('site_pages', (int) $id);
        if (!empty($page['is_home'])) {
            flash('error', 'Set another page as the home page before deleting this one.');
            redirect('/website');
        }
        db()->query('DELETE FROM site_pages WHERE id = ?', [(int) $id]);
        audit('website.page_deleted', 'site_page', (int) $id, ['slug' => $page['slug']]);
        flash('success', 'Page deleted.');
        redirect('/website');
    }

    public function addBlock(string|int $id): never
    {
        $page = $this->findOrFail('site_pages', (int) $id);
        $type = (string) Request::input('type', 'rich_text');
        if (!isset(SiteCms::TYPES[$type])) {
            back_with_errors(['type' => 'Unknown section type.'], '/website/pages/edit/' . (int) $id);
        }
        $sort = (int) db()->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) FROM site_blocks WHERE page_id = ?', [(int) $id]) + 10;
        $blockId = db()->insert('site_blocks', [
            'page_id' => (int) $id,
            'type' => $type,
            'heading' => SiteCms::TYPES[$type],
            'body' => null,
            'payload' => null,
            'sort_order' => $sort,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        audit('website.block_added', 'site_block', $blockId, ['page_id' => (int) $page['id'], 'type' => $type]);
        flash('success', 'Section added.');
        redirect('/website/pages/edit/' . (int) $id . '#block-' . $blockId);
    }

    public function updateBlock(string|int $id, string|int $blockId): never
    {
        $page = $this->findOrFail('site_pages', (int) $id);
        $block = db()->fetch('SELECT * FROM site_blocks WHERE id = ? AND page_id = ?', [(int) $blockId, (int) $id]);
        if (!$block) {
            abort(404);
        }
        $heading = trim((string) Request::input('heading', ''));
        $body = (string) ($_POST['body'] ?? '');
        $payload = SiteCms::payload($block);
        $type = $block['type'];
        if (in_array($type, ['hero', 'cta'], true)) {
            $payload['eyebrow'] = trim((string) Request::input('eyebrow', ''));
            $payload['primary_label'] = trim((string) Request::input('primary_label', ''));
            $payload['primary_url'] = trim((string) Request::input('primary_url', ''));
            $payload['secondary_label'] = trim((string) Request::input('secondary_label', ''));
            $payload['secondary_url'] = trim((string) Request::input('secondary_url', ''));
            $payload['button_label'] = trim((string) Request::input('button_label', $payload['primary_label'] ?? ''));
            $payload['button_url'] = trim((string) Request::input('button_url', $payload['primary_url'] ?? ''));
        }
        if ($type === 'plans') {
            $planType = (string) Request::input('plan_type', '');
            $payload['plan_type'] = in_array($planType, ['', 'web', 'nodejs', 'vps', 'email'], true) ? $planType : '';
        }
        if (in_array($type, ['features', 'steps', 'faq'], true)) {
            $payload['items'] = SiteCms::parseItemLines((string) ($_POST['items'] ?? ''));
            $body = SiteCms::itemsToText(['payload' => $payload, 'body' => '']);
        }
        db()->update('site_blocks', [
            'heading' => $heading !== '' ? $heading : null,
            'body' => $body !== '' ? $body : null,
            'payload' => $payload ? json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'sort_order' => (int) Request::input('sort_order', $block['sort_order']),
            'updated_at' => now(),
        ], 'id = :id', ['id' => (int) $blockId]);
        audit('website.block_updated', 'site_block', (int) $blockId, ['page_id' => (int) $page['id']]);
        flash('success', 'Section saved.');
        redirect('/website/pages/edit/' . (int) $id . '#block-' . (int) $blockId);
    }

    public function deleteBlock(string|int $id, string|int $blockId): never
    {
        $this->findOrFail('site_pages', (int) $id);
        db()->query('DELETE FROM site_blocks WHERE id = ? AND page_id = ?', [(int) $blockId, (int) $id]);
        audit('website.block_deleted', 'site_block', (int) $blockId, ['page_id' => (int) $id]);
        flash('success', 'Section removed.');
        redirect('/website/pages/edit/' . (int) $id);
    }

    public function moveBlock(string|int $id, string|int $blockId): never
    {
        $this->findOrFail('site_pages', (int) $id);
        $dir = (string) Request::input('dir', 'up');
        $blocks = db()->fetchAll('SELECT id, sort_order FROM site_blocks WHERE page_id = ? ORDER BY sort_order, id', [(int) $id]);
        $index = null;
        foreach ($blocks as $i => $b) {
            if ((int) $b['id'] === (int) $blockId) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            abort(404);
        }
        $swap = $dir === 'down' ? $index + 1 : $index - 1;
        if (!isset($blocks[$swap])) {
            redirect('/website/pages/edit/' . (int) $id);
        }
        db()->transaction(function ($db) use ($blocks, $index, $swap) {
            $a = $blocks[$index];
            $b = $blocks[$swap];
            $db->update('site_blocks', ['sort_order' => (int) $b['sort_order'], 'updated_at' => now()], 'id = :id', ['id' => (int) $a['id']]);
            $db->update('site_blocks', ['sort_order' => (int) $a['sort_order'], 'updated_at' => now()], 'id = :id', ['id' => (int) $b['id']]);
        });
        redirect('/website/pages/edit/' . (int) $id . '#block-' . (int) $blockId);
    }

    public function storeMenu(): never
    {
        $data = Request::only(['location', 'label', 'url', 'sort_order']);
        $this->validate([
            'location' => 'required|in:header,footer',
            'label' => 'required|max:80',
            'url' => 'required|max:255',
            'sort_order' => 'integer',
        ], [], $data);
        $id = db()->insert('site_menus', [
            'location' => $data['location'],
            'label' => $data['label'],
            'url' => $data['url'],
            'sort_order' => (int) ($data['sort_order'] ?: 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        audit('website.menu_created', 'site_menu', $id);
        flash('success', 'Menu item added.');
        redirect('/website#menus');
    }

    public function updateMenu(string|int $id): never
    {
        $this->findOrFail('site_menus', (int) $id);
        $data = Request::only(['location', 'label', 'url', 'sort_order']);
        $this->validate([
            'location' => 'required|in:header,footer',
            'label' => 'required|max:80',
            'url' => 'required|max:255',
            'sort_order' => 'integer',
        ], [], $data);
        db()->update('site_menus', [
            'location' => $data['location'],
            'label' => $data['label'],
            'url' => $data['url'],
            'sort_order' => (int) ($data['sort_order'] ?: 0),
            'updated_at' => now(),
        ], 'id = :id', ['id' => (int) $id]);
        flash('success', 'Menu item saved.');
        redirect('/website#menus');
    }

    public function deleteMenu(string|int $id): never
    {
        db()->query('DELETE FROM site_menus WHERE id = ?', [(int) $id]);
        audit('website.menu_deleted', 'site_menu', (int) $id);
        flash('success', 'Menu item removed.');
        redirect('/website#menus');
    }

    public function saveSettings(): never
    {
        $data = Request::only(['site_tagline', 'site_footer', 'site_host', 'admin_host', 'client_host']);
        $rules = [
            'site_tagline' => 'max:190',
            'site_footer' => 'max:255',
        ];
        if (\App\Core\Auth::isSuper()) {
            $rules['site_host'] = 'max:190';
            $rules['admin_host'] = 'max:190';
            $rules['client_host'] = 'max:190';
        }
        $this->validate($rules, [], $data);
        $values = [
            'site_tagline' => (string) $data['site_tagline'],
            'site_footer' => (string) $data['site_footer'],
        ];
        if (\App\Core\Auth::isSuper()) {
            foreach (['site_host', 'admin_host', 'client_host'] as $key) {
                $values[$key] = SiteHosts::normalize((string) $data[$key]);
            }
        }
        Settings::setMany($values);
        audit('website.settings_updated', 'system', null, ['keys' => array_keys($values)]);
        flash('success', 'Website settings saved.');
        redirect('/website#settings');
    }

    public function inquiries(): string
    {
        $rows = db()->fetchAll('SELECT * FROM site_inquiries ORDER BY id DESC LIMIT 200');
        return $this->view('admin.website.inquiries', [
            'title' => 'Website enquiries',
            'inquiries' => $rows,
        ]);
    }

    public function deleteInquiry(string|int $id): never
    {
        db()->query('DELETE FROM site_inquiries WHERE id = ?', [(int) $id]);
        flash('success', 'Enquiry deleted.');
        redirect('/website/inquiries');
    }

    private function pageData(?int $ignoreId = null): array
    {
        $data = Request::only(['slug', 'title', 'nav_label', 'meta_description', 'status', 'sort_order']);
        $data['title'] = trim((string) $data['title']);
        $data['slug'] = SiteCms::slugify((string) ($data['slug'] ?: $data['title']));
        $data['nav_label'] = trim((string) $data['nav_label']) ?: null;
        $data['meta_description'] = trim((string) $data['meta_description']) ?: null;
        $data['status'] = $data['status'] === 'published' ? 'published' : 'draft';
        $data['is_home'] = !empty($_POST['is_home']) ? 1 : 0;
        $data['sort_order'] = (int) ($data['sort_order'] ?: 0);
        $data['updated_at'] = now();
        if (SiteCms::isReservedSlug($data['slug']) && $data['slug'] !== 'home') {
            back_with_errors(['slug' => 'That slug is reserved for the application.'], $ignoreId ? '/website/pages/edit/' . $ignoreId : '/website/pages/create');
        }
        $unique = 'unique:site_pages,slug' . ($ignoreId ? ',' . $ignoreId : '');
        $this->validate([
            'title' => 'required|max:190',
            'slug' => 'required|max:120|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/|' . $unique,
            'nav_label' => 'max:80',
            'meta_description' => 'max:255',
            'status' => 'in:draft,published',
        ], [], $data);
        if ($ignoreId === null) {
            $data['created_at'] = now();
        }
        return $data;
    }
}
