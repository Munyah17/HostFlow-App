<?php
use App\Core\Auth;
use App\Services\Site\SiteCms;
use App\Services\Site\SiteHosts;
?>
<?= view('components.heading', [
    'title' => 'Website',
    'subtitle' => 'Pages, menus and content for ' . setting('business_name'),
    'actions' => '<a class="btn ghost" href="' . url('/website/inquiries') . '">Enquiries (' . (int) $inquiries . ')</a>'
        . '<a class="btn primary" href="' . url('/website/pages/create') . '">+ New page</a>',
], null) ?>

<p class="help mb-12">The public website, client zone and admin portal share this HostFlow database. Hosting plans on landing pages are the same rows as billing — WHM is only used to provision accounts, never to feed the website.</p>

<div class="card">
  <div class="card-head"><h3>Pages</h3><span class="muted small"><?= count($pages) ?> page(s)</span></div>
  <?php if (!$pages): ?>
    <div class="empty">No pages yet. <a href="<?= url('/website/pages/create') ?>">Create the first page</a>.</div>
  <?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th>Page</th><th>Slug</th><th>Sections</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pages as $p): ?>
      <?php $path = SiteCms::path($p); ?>
      <tr>
        <td>
          <a href="<?= url('/website/pages/edit/' . $p['id']) ?>"><?= e($p['title']) ?></a>
          <?php if (!empty($p['is_home'])): ?> <span class="badge active">Home</span><?php endif; ?>
          <?php if ($p['nav_label']): ?><br><small class="muted"><?= e($p['nav_label']) ?></small><?php endif; ?>
        </td>
        <td class="mono"><?= e($path) ?></td>
        <td><?= (int) $p['blocks'] ?></td>
        <td><?= badge($p['status']) ?></td>
        <td class="text-right">
          <a class="btn small ghost" href="<?= e(SiteHosts::url('site', $path) . ($p['status'] !== 'published' ? (str_contains($path, '?') ? '&' : '?') . 'preview=1' : '')) ?>" target="_blank" rel="noopener">View</a>
          <a class="btn small ghost" href="<?= url('/website/pages/edit/' . $p['id']) ?>">Edit</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card" id="menus">
  <div class="card-head"><h3>Menus</h3></div>
  <p class="help">Use a site path such as <span class="mono">/web-hosting</span>, a hash such as <span class="mono">/#plans</span>, or a full URL. <span class="mono">/login</span> and <span class="mono">/register</span> open the client zone when hostnames are split.</p>
  <?php foreach (['header' => 'Header', 'footer' => 'Footer'] as $loc => $label): ?>
    <h4 class="h4-sub"><?= e($label) ?></h4>
    <?php $items = $menus[$loc] ?? []; ?>
    <?php if (!$items): ?><p class="muted small">No <?= strtolower($label) ?> items.</p><?php endif; ?>
    <?php foreach ($items as $item): ?>
      <form method="post" action="<?= url('/website/menus/' . $item['id'] . '/update') ?>" class="filters menu-row">
        <?= csrf_field() ?>
        <input type="hidden" name="location" value="<?= e($loc) ?>">
        <input type="text" name="label" value="<?= e($item['label']) ?>" required maxlength="80" aria-label="Label">
        <input type="text" name="url" value="<?= e($item['url']) ?>" required maxlength="255" aria-label="URL">
        <input type="number" name="sort_order" value="<?= (int) $item['sort_order'] ?>" class="w-80" aria-label="Order">
        <button class="btn ghost small" type="submit">Save</button>
      </form>
      <form method="post" action="<?= url('/website/menus/' . $item['id'] . '/delete') ?>" class="inline mb-8" data-confirm="Remove this menu item?">
        <?= csrf_field() ?>
        <button class="btn ghost small" type="submit">Remove</button>
      </form>
    <?php endforeach; ?>
    <form method="post" action="<?= url('/website/menus') ?>" class="filters">
      <?= csrf_field() ?>
      <input type="hidden" name="location" value="<?= e($loc) ?>">
      <input type="text" name="label" placeholder="Label" required maxlength="80">
      <input type="text" name="url" placeholder="/about" required maxlength="255">
      <input type="number" name="sort_order" value="0" class="w-80" aria-label="Order">
      <button class="btn ghost" type="submit">Add <?= e($label) ?> item</button>
    </form>
  <?php endforeach; ?>
</div>

<div class="card card-narrow" id="settings">
  <div class="card-head"><h3>Site settings</h3></div>
  <form method="post" action="<?= url('/website/settings') ?>">
    <?= csrf_field() ?>
    <label class="field"><span>Tagline (shown under the logo)</span>
      <input type="text" name="site_tagline" value="<?= e(setting('site_tagline')) ?>" maxlength="190">
    </label>
    <label class="field"><span>Footer line</span>
      <input type="text" name="site_footer" value="<?= e(setting('site_footer')) ?>" maxlength="255">
    </label>
    <?php if (Auth::isSuper()): ?>
      <p class="help">Hostnames split the one app into three public faces. Leave them set for production DNS. Local <span class="mono">127.0.0.1</span> always runs in unified mode so you can preview the website, admin and client zone on one port.</p>
      <label class="field"><span>Marketing website host</span>
        <input type="text" name="site_host" value="<?= e(setting('site_host')) ?>" placeholder="globalspaceweb.co.zw">
      </label>
      <label class="field"><span>Admin portal host</span>
        <input type="text" name="admin_host" value="<?= e(setting('admin_host')) ?>" placeholder="admin.globalspaceweb.co.zw">
      </label>
      <label class="field"><span>Client zone host</span>
        <input type="text" name="client_host" value="<?= e(setting('client_host')) ?>" placeholder="clientzone.globalspaceweb.co.zw">
      </label>
    <?php endif; ?>
    <div class="form-actions"><button type="submit" class="btn primary">Save settings</button></div>
  </form>
</div>
