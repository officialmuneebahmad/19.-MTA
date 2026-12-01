<?php $adminPath = mta_admin_path(); ?>
<section class="admin-card">
  <div class="admin-card-header"><h2 class="admin-card-title">Full store backup</h2><span class="badge badge-info">Format v1 | ZIP + JSON</span></div>
  <p>This archive includes catalog records, galleries, banners, articles, redirects, safe storefront settings, and relationship data.</p>
  <div class="admin-alert admin-alert-warning" role="note"><strong>Private customer information included</strong><div>A full business backup contains customer contact and address details, order history, and order items. Keep the downloaded file private. Passwords, admin accounts, session data, API keys, supplier credentials, AI keys, and security settings are excluded.</div></div>
  <?php if (!$zipAvailable): ?><div class="admin-alert admin-alert-error" role="alert"><strong>Backup unavailable</strong><div>PHP ZipArchive is not enabled on this server. Ask the hosting administrator to enable ZIP support before creating or restoring backups.</div></div><?php else: ?>
  <form action="<?= e($adminPath) ?>/export/download" method="POST">
    <?= mta_csrf_field() ?>
    <p class="form-help">For privacy, password verification is required again. The archive is built in private storage and streamed directly to your browser.</p>
    <button type="submit" class="btn btn-primary">Create full business backup</button>
  </form><?php endif; ?>
</section>
<div class="kpi-grid" style="margin-top:1rem">
<?php foreach (['products'=>'Products','categories'=>'Categories','brands'=>'Brands','orders'=>'Orders','banners'=>'Banners','posts'=>'Articles'] as $key=>$label): ?>
  <div class="kpi-card"><div class="kpi-label"><?= e($label) ?></div><div class="kpi-value"><?= number_format((int)($counts[$key] ?? 0)) ?></div></div>
<?php endforeach; ?>
</div>
<section class="admin-card" style="margin-top:1rem"><div class="admin-card-header"><h2 class="admin-card-title">Recent backup events</h2></div>
  <?php if (!$recentLogs): ?><p>No backup events recorded yet.</p><?php else: ?><div class="admin-table-responsive"><table class="admin-table"><thead><tr><th>Time</th><th>Type</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($recentLogs as $log): $details=json_decode((string)($log['details'] ?? ''),true) ?: []; ?><tr><td><?= e((string)$log['created_at']) ?></td><td><?= e((string)$log['entity_type']) ?></td><td><?= e((string)($details['format'] ?? 'ZIP')) ?> Â· <?= number_format(array_sum($details['counts'] ?? [])) ?> records</td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
