<p>Hello <?= e($customer_name) ?>,</p>
<p>This is a final warning about your hosting account for <b><?= e($domain) ?></b>.</p>
<p>Invoice <b><?= e($invoice_number) ?></b> for <b><?= e($amount) ?></b> is still unpaid, and your service is currently suspended.</p>
<p><b>If payment is not received by <?= e($delete_date) ?>, your hosting account will be permanently deleted.</b> This includes all website files, databases, emails and account settings. <b>Once deleted, this data cannot be recovered by anyone — not even our support team.</b></p>
<p>To keep your account, please settle the invoice right away — your service is reactivated automatically as soon as payment is confirmed, and no further action will be taken against it.</p>
<p><a class="button" href="<?= e($invoice_url) ?>">Pay <?= e($amount) ?> now</a></p>
<p>If you have already paid, thank you — please disregard this notice; your payment may still be confirming.</p>
