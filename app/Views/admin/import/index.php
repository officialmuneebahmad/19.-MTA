<?php $adminPath = mta_admin_path(); ?>
<section class="admin-card">
  <div class="admin-card-header"><h2 class="admin-card-title">Restore a store backup</h2><span class="badge badge-info">ZIP Ã‚Â· format v1</span></div>
  <p>Only ZIP backups made by this admin portal are supported. Upload first to validate the manifest, datasets, identifiers and relationships. The preview does not change your store.</p>
  <div class="admin-alert admin-alert-warning" role="note"><strong>Customer and order information</strong><div>A full backup contains private customer and order details. Upload only a backup you are authorized to use, and keep it in a private place.</div></div>
  <?php if (!$zipAvailable): ?><div class="admin-alert admin-alert-error" role="alert">PHP ZipArchive is not enabled on this server, so backup restore is unavailable.</div><?php else: ?>
  <form action="<?= e($adminPath) ?>/import/backup" method="POST" enctype="multipart/form-data">
    <?= mta_csrf_field() ?>
    <div class="form-group"><label for="backup_file">Store backup ZIP (maximum 100 MB)</label><input type="file" id="backup_file" name="backup_file" accept=".zip,application/zip" required class="form-control"></div>
    <button type="submit" class="btn btn-primary">Validate and preview</button>
  </form><?php endif; ?>
</section>
<?php if (is_array($restorePreview ?? null)): $summary=$restorePreview['summary'] ?? []; ?>
<section class="admin-card" style="margin-top:1rem"><div class="admin-card-header"><h2 class="admin-card-title">Restore preview</h2><span class="badge badge-warning">No changes made yet</span></div>
  <p>Records to add: <strong><?= (int)($summary['create'] ?? 0) ?></strong> | Existing conflicts skipped: <strong><?= (int)($summary['skip'] ?? 0) ?></strong> | Invalid records: <strong><?= (int)($summary['invalid'] ?? 0) ?></strong> | Missing relationships: <strong><?= (int)($summary['missing_relationships'] ?? 0) ?></strong></p>
  <p>Allow-listed storefront settings to update: <strong><?= (int)($summary['update'] ?? 0) ?></strong>.</p>
  <?php if (!empty($summary['datasets'])): ?><div class="admin-table-responsive"><table class="admin-table"><thead><tr><th>Dataset</th><th>Add</th><th>Update</th><th>Skip</th></tr></thead><tbody><?php foreach ($summary['datasets'] as $table=>$actions): ?><tr><td><?= e((string)$table) ?></td><td><?= (int)($actions['create'] ?? 0) ?></td><td><?= (int)($actions['update'] ?? 0) ?></td><td><?= (int)($actions['skip'] ?? 0) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <div class="admin-alert admin-alert-warning" role="note">Restore adds catalog and order records without replacing existing records. Existing values for allow-listed storefront settings are updated only after a verified private pre-import backup. Manual product and gallery choices are retained on conflicts. Product images are restored as gallery metadata; local image files are not packaged in this version.</div>
  <?php if (($summary['invalid'] ?? 0) === 0): ?><form action="<?= e($adminPath) ?>/import/backup/restore" method="POST" onsubmit="return confirm('Apply the restore shown above? Existing products and orders are preserved; listed safe settings may be updated after a private backup.');"><?= mta_csrf_field() ?><input type="hidden" name="restore_token" value="<?= e((string)$restorePreview['token']) ?>"><button type="submit" class="btn btn-primary">Apply safe restore</button></form><?php endif; ?>
</section><?php endif; ?>

<div class="admin-grid-2col-equal" style="margin-top:1rem">
  <section class="admin-card"><div class="admin-card-header"><h2 class="admin-card-title">Import products from CSV</h2><span class="badge badge-info">Separate format</span></div>
    <p>For manually adding products, use a CSV with columns <code>title,price,sku,image_url,description</code>. This creates new products; it is not a backup restore.</p>
    <form action="<?= e($adminPath) ?>/import/csv" method="POST" enctype="multipart/form-data"><?= mta_csrf_field() ?><div class="form-group"><label for="csv_file">CSV file</label><input type="file" id="csv_file" name="csv_file" accept=".csv,text/csv" required class="form-control"></div><button type="submit" class="btn btn-secondary">Import product CSV</button></form>
  </section>
  <section class="admin-card"><div class="admin-card-header"><h2 class="admin-card-title">Create a product draft from a web page</h2></div><p>Fetches a title from a page you are allowed to use, then creates a draft for review.</p>
    <form action="<?= e($adminPath) ?>/import/url" method="POST"><?= mta_csrf_field() ?><div class="form-group"><label for="target_url">HTTPS product page</label><input type="url" id="target_url" name="target_url" required class="form-control" placeholder="https://example.com/product"></div><div class="form-row-2col"><div class="form-group"><label for="fallback_price">Selling price (PKR)</label><input type="number" id="fallback_price" name="fallback_price" value="1500" class="form-control"></div><div class="form-group"><label for="category_id">Category</label><select id="category_id" name="category_id" class="form-control"><?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option><?php endforeach; ?></select></div></div><button type="submit" class="btn btn-secondary">Create draft</button></form>
  </section>
</div>
