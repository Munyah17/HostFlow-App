<?php
use App\Services\Site\SiteCms;
$editing = $page !== null;
$val = fn (string $k, mixed $d = '') => e(old($k, $page[$k] ?? $d));
?>
<?= view('components.heading', [
    'title' => $editing ? 'Edit page' : 'New page',
    'subtitle' => $editing ? ($page['title'] ?? '') : 'A public landing page',
    'actions' => '<a class="btn ghost" href="' . url('/website') . '">All pages</a>'
        . ($editing ? '<a class="btn ghost" href="' . e(\App\Services\Site\SiteHosts::url('site', SiteCms::path($page)) . ($page['status'] !== 'published' ? '?preview=1' : '')) . '" target="_blank" rel="noopener">View</a>' : ''),
], null) ?>

<div class="card card-wide">
  <form method="post" action="<?= url($editing ? '/website/pages/update/' . $page['id'] : '/website/pages') ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field"><span>Title *</span>
        <input type="text" name="title" value="<?= $val('title') ?>" required maxlength="190">
        <?= field_error('title') ?>
      </label>
      <label class="field"><span>Slug *</span>
        <input type="text" name="slug" value="<?= $val('slug') ?>" required maxlength="120" placeholder="web-hosting">
        <?= field_error('slug') ?>
        <span class="help">Home page slug is <span class="mono">home</span> and is served at <span class="mono">/</span>. Avoid reserved paths such as login, dashboard, client.</span>
      </label>
      <label class="field"><span>Nav label</span>
        <input type="text" name="nav_label" value="<?= $val('nav_label') ?>" maxlength="80">
      </label>
      <label class="field"><span>Status</span>
        <select name="status">
          <option value="published" <?= old('status', $page['status'] ?? 'draft') === 'published' ? 'selected' : '' ?>>Published</option>
          <option value="draft" <?= old('status', $page['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
        </select>
      </label>
      <label class="field full"><span>Meta description</span>
        <input type="text" name="meta_description" value="<?= $val('meta_description') ?>" maxlength="255">
      </label>
      <label class="field"><span>Sort order</span>
        <input type="number" name="sort_order" value="<?= $val('sort_order', '0') ?>">
      </label>
      <label class="check"><input type="checkbox" name="is_home" value="1" <?= old('is_home', $page['is_home'] ?? 0) ? 'checked' : '' ?>> This is the home page</label>
    </div>
    <div class="form-actions"><button class="btn primary" type="submit"><?= $editing ? 'Save page' : 'Create page' ?></button></div>
  </form>
</div>

<?php if ($editing): ?>
<div class="card card-wide">
  <div class="card-head"><h3>Sections</h3>
    <form method="post" action="<?= url('/website/pages/' . $page['id'] . '/blocks') ?>" class="filters">
      <?= csrf_field() ?>
      <select name="type">
        <?php foreach (SiteCms::TYPES as $key => $label): ?>
          <option value="<?= e($key) ?>"><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn ghost" type="submit">Add section</button>
    </form>
  </div>
  <p class="help">A <strong>Hosting plans</strong> section always reads live plans from HostFlow — edit Plans &amp; Pricing to change what customers see. Feature, step and FAQ lines use <span class="mono">Title | Body</span>, one per line.</p>
  <?php if (!$blocks): ?><div class="empty">No sections yet. Add a hero to start the page.</div><?php endif; ?>
  <?php foreach ($blocks as $block): ?>
    <?php $payload = SiteCms::payload($block); ?>
    <article class="block-editor" id="block-<?= (int) $block['id'] ?>">
      <header class="block-editor-head">
        <strong><?= e(SiteCms::TYPES[$block['type']] ?? $block['type']) ?></strong>
        <span class="muted small">#<?= (int) $block['id'] ?></span>
        <form method="post" action="<?= url('/website/pages/' . $page['id'] . '/blocks/' . $block['id'] . '/move') ?>" class="inline">
          <?= csrf_field() ?><input type="hidden" name="dir" value="up"><button class="btn ghost small" type="submit">Up</button>
        </form>
        <form method="post" action="<?= url('/website/pages/' . $page['id'] . '/blocks/' . $block['id'] . '/move') ?>" class="inline">
          <?= csrf_field() ?><input type="hidden" name="dir" value="down"><button class="btn ghost small" type="submit">Down</button>
        </form>
        <form method="post" action="<?= url('/website/pages/' . $page['id'] . '/blocks/' . $block['id'] . '/delete') ?>" class="inline" data-confirm="Remove this section?">
          <?= csrf_field() ?><button class="btn ghost small" type="submit">Remove</button>
        </form>
      </header>
      <form method="post" action="<?= url('/website/pages/' . $page['id'] . '/blocks/' . $block['id'] . '/update') ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
          <label class="field"><span>Heading</span>
            <input type="text" name="heading" value="<?= e($block['heading'] ?? '') ?>" maxlength="190">
          </label>
          <label class="field"><span>Sort</span>
            <input type="number" name="sort_order" value="<?= (int) $block['sort_order'] ?>">
          </label>
        </div>
        <?php if (in_array($block['type'], ['hero', 'cta'], true)): ?>
          <div class="form-grid">
            <?php if ($block['type'] === 'hero'): ?>
              <label class="field"><span>Eyebrow</span>
                <input type="text" name="eyebrow" value="<?= e($payload['eyebrow'] ?? '') ?>">
              </label>
            <?php endif; ?>
            <label class="field"><span><?= $block['type'] === 'cta' ? 'Button label' : 'Primary button' ?></span>
              <input type="text" name="<?= $block['type'] === 'cta' ? 'button_label' : 'primary_label' ?>" value="<?= e($payload['button_label'] ?? $payload['primary_label'] ?? '') ?>">
            </label>
            <label class="field"><span>Button URL</span>
              <input type="text" name="<?= $block['type'] === 'cta' ? 'button_url' : 'primary_url' ?>" value="<?= e($payload['button_url'] ?? $payload['primary_url'] ?? '') ?>" placeholder="/web-hosting">
            </label>
            <?php if ($block['type'] === 'hero'): ?>
              <label class="field"><span>Secondary button</span>
                <input type="text" name="secondary_label" value="<?= e($payload['secondary_label'] ?? '') ?>">
              </label>
              <label class="field"><span>Secondary URL</span>
                <input type="text" name="secondary_url" value="<?= e($payload['secondary_url'] ?? '') ?>">
              </label>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($block['type'] === 'plans'): ?>
          <label class="field"><span>Plan type</span>
            <select name="plan_type">
              <?php $pt = (string) ($payload['plan_type'] ?? ''); ?>
              <option value="" <?= $pt === '' ? 'selected' : '' ?>>All types (grouped)</option>
              <option value="web" <?= $pt === 'web' ? 'selected' : '' ?>>Web hosting</option>
              <option value="nodejs" <?= $pt === 'nodejs' ? 'selected' : '' ?>>Node.js</option>
              <option value="vps" <?= $pt === 'vps' ? 'selected' : '' ?>>VPS</option>
              <option value="email" <?= $pt === 'email' ? 'selected' : '' ?>>Email hosting</option>
            </select>
          </label>
        <?php endif; ?>
        <?php if (in_array($block['type'], ['features', 'steps', 'faq'], true)): ?>
          <label class="field"><span>Items (one per line: Title | Body)</span>
            <textarea name="items" class="ta-sm" rows="8"><?= e(SiteCms::itemsToText($block)) ?></textarea>
          </label>
        <?php else: ?>
          <label class="field"><span><?= $block['type'] === 'rich_text' ? 'Content (plain text or simple HTML)' : 'Body' ?></span>
            <textarea name="body" class="ta-sm" rows="6"><?= e((string) ($block['body'] ?? '')) ?></textarea>
          </label>
        <?php endif; ?>
        <div class="form-actions"><button class="btn primary small" type="submit">Save section</button></div>
      </form>
    </article>
  <?php endforeach; ?>
</div>

<?php if (empty($page['is_home'])): ?>
<form method="post" action="<?= url('/website/pages/' . $page['id'] . '/delete') ?>" data-confirm="Delete this page and all of its sections?">
  <?= csrf_field() ?>
  <button class="btn ghost" type="submit">Delete page</button>
</form>
<?php endif; ?>
<?php endif; ?>
