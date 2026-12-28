<p>A new support ticket has been opened.</p>
<table class="info">
  <tr><td>Ticket</td><td><?= e($ticket_number) ?></td></tr>
  <tr><td>Customer</td><td><?= e($customer_name) ?><?php if (!empty($customer_email)): ?> &lt;<?= e($customer_email) ?>&gt;<?php endif; ?></td></tr>
  <?php if (!empty($customer_phone)): ?><tr><td>Phone</td><td><?= e($customer_phone) ?></td></tr><?php endif; ?>
  <tr><td>Subject</td><td><?= e($ticket_subject) ?></td></tr>
  <?php if (!empty($category)): ?><tr><td>Category</td><td><?= e($category) ?></td></tr><?php endif; ?>
  <tr><td>Priority</td><td><?= e(ucfirst((string) ($priority ?? 'normal'))) ?></td></tr>
</table>
<blockquote><?= nl2br(e($message)) ?></blockquote>
<p><a class="button" href="<?= e($ticket_url) ?>">Open ticket</a></p>
