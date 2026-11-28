<?= view('components.heading', [
    'title' => 'Migrate out',
    'subtitle' => 'Move your site or app to Vercel, Netlify, Cloudflare Pages or another host — step by step',
    'actions' => '<a class="btn ghost" href="' . url('/client/backups') . '">Back to backups</a>',
], null) ?>

<div class="alert info"><b>Start small, scale up.</b> Micro and Node.js plans are perfect for getting started. When your app outgrows shared hosting, follow this guide to move it to a scalable platform — your data export and backups make it painless.</div>

<div class="columns">
  <div class="card">
    <div class="card-head"><h3>1 · Export your data</h3></div>
    <p class="small">Create a fresh export of your service data (files list, database info, invoices) from the <a href="<?= url('/client/backups') ?>">Backups</a> page. For the actual website files and database, use cPanel → <b>Backup Wizard</b> or <b>JetBackup</b> to download a full account backup.</p>
    <?php if ($services): ?>
    <ul class="small">
      <?php foreach ($services as $s): ?><li><a href="<?= url('/client/backups') ?>"><?= e($s['domain']) ?></a> — <?= e($s['plan_name']) ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h3>2 · Choose your new platform</h3></div>
    <div class="events">
      <div><b>Static sites & frontends</b><small>Vercel, Netlify, Cloudflare Pages — free tiers, instant deploys from GitHub</small></div>
      <div><b>Full-stack apps</b><small>Vercel (Next.js), Netlify (any framework), Railway, Render</small></div>
      <div><b>Databases</b><small>Supabase, Neon, PlanetScale — migrate MySQL via phpMyAdmin export → import</small></div>
      <div><b>Domains</b><small>Keep your domain — just update DNS records at your registrar to point to the new host</small></div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3>3 · Deploy</h3></div>
    <ol class="small" style="padding-left:18px;line-height:1.8">
      <li>Push your code to a <b>GitHub</b> repository (or upload files directly).</li>
      <li>Import the repo on <a href="https://vercel.com/new" target="_blank" rel="noopener">Vercel</a> or <a href="https://app.netlify.com/start" target="_blank" rel="noopener">Netlify</a> — they auto-detect the framework.</li>
      <li>Add environment variables (database URL, API keys) in the platform dashboard.</li>
      <li>Deploy — you get a <span class="mono">*.vercel.app</span> or <span class="mono">*.netlify.app</span> URL instantly.</li>
      <li>Test everything, then update your domain's DNS to point to the new host.</li>
    </ol>
  </div>

  <div class="card">
    <div class="card-head"><h3>4 · Database migration</h3></div>
    <p class="small">Export your MySQL database from cPanel → <b>phpMyAdmin</b> → your database → <b>Export</b> (SQL format). Then import it into your new database host (Supabase, Neon, etc.) via their import tool or <span class="mono">mysql</span> CLI. Update your app's <span class="mono">DATABASE_URL</span> environment variable.</p>
    <p class="small help">Need help? <a href="<?= url('/client/support/create') ?>">Open a support ticket</a> — we can walk you through it or do the migration for you.</p>
  </div>
</div>

<div class="card">
  <div class="card-head"><h3>Coming from Micro / Node.js hosting?</h3></div>
  <p class="small">Your Micro plan is designed for exactly this journey: start cheap, prove your idea, then scale. When you're ready, this guide gets you to Vercel/Netlify in under an hour. Your HostFlow backups and exports stay available until you cancel — cancel the hosting plan once the new platform is live and verified.</p>
</div>
