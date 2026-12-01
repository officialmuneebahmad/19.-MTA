<?php $adminPath = mta_admin_path(); $logoCount = count(array_filter($brands, static fn(array $brand): bool => !empty($brand['logo_path']))); ?>
<section class="module-intro"><div><p class="eyebrow">PRODUCT CATALOG</p><h2>Brands</h2><p>Keep brand pages, descriptions, logos, and featured placement aligned with the storefront.</p></div><a class="btn btn-secondary" href="/brands" target="_blank" rel="noopener">View brand directory</a></section>
<section class="module-metrics"><div><span>Brands</span><strong><?= count($brands) ?></strong></div><div><span>With logos</span><strong><?= $logoCount ?></strong></div><div><span>Missing logos with live products</span><strong><?= count($missingLogos) ?></strong></div></section>
<div class="module-split brand-layout">
  <section class="module-card"><div class="module-section-heading"><div><h3>Brand directory</h3><p>Deactivate to hide a brand from public navigation. Product history stays intact.</p></div></div>
    <?php if (!$brands): ?><div class="module-empty"><strong>No brands are recorded yet</strong><span>Create a brand or import products through the supplier catalog.</span></div><?php endif; ?>
    <div class="brand-card-list">
    <?php foreach ($brands as $brand): ?>
      <article class="brand-editor-card"><form action="<?= e($adminPath) ?>/brands/<?= (int)$brand['id'] ?>" method="POST" enctype="multipart/form-data"><?= mta_csrf_field() ?>
        <div class="brand-editor-top"><div class="brand-preview"><?php if (!empty($brand['logo_path'])): ?><img src="<?= e($brand['logo_path']) ?>" alt="<?= e($brand['logo_alt'] ?? $brand['name']) ?>" loading="lazy"><?php else: ?><span><?= e(mb_substr($brand['name'], 0, 1)) ?></span><?php endif; ?></div><div><strong><?= e($brand['name']) ?></strong><small><?= number_format((int)$brand['product_count']) ?> linked products</small></div><span class="badge <?= !empty($brand['is_active']) ? 'badge-success' : 'badge-neutral' ?>"><?= !empty($brand['is_active']) ? 'Active' : 'Hidden' ?></span></div>
        <div class="brand-edit-grid">
          <label>Brand name<input class="form-control" name="name" value="<?= e($brand['name']) ?>" required maxlength="160"></label>
          <label>Store URL key<input class="form-control" name="slug" value="<?= e($brand['slug']) ?>" required maxlength="160"><small>A URL change creates a permanent redirect.</small></label>
          <label>SEO title<input class="form-control" name="meta_title" value="<?= e($brand['meta_title'] ?? '') ?>" maxlength="255"></label>
          <label>Search description<input class="form-control" name="meta_description" value="<?= e($brand['meta_description'] ?? '') ?>" maxlength="255"></label>
          <label class="brand-wide">Brand introduction<textarea class="form-control" name="intro_html" rows="3"><?= e($brand['intro_html'] ?? '') ?></textarea><small>Plain text or safe basic HTML. Unsafe tags are removed.</small></label>
          <label>Logo alt text<input class="form-control" name="logo_alt" value="<?= e($brand['logo_alt'] ?? ($brand['name'] . ' logo')) ?>" maxlength="255"></label>
          <label>Replace logo<input class="form-control" type="file" name="logo" accept=".svg,.png,.webp,.jpg,.jpeg"><small>SVG is sanitized; raster images are converted to WebP.</small></label>
          <label>Featured order<input class="form-control" type="number" name="featured_sort" value="<?= (int)($brand['featured_sort'] ?? 0) ?>"></label>
          <label class="inline-toggle"><input type="checkbox" name="is_featured" value="1" <?= !empty($brand['is_featured']) ? 'checked' : '' ?>> Feature on storefront</label>
          <label class="inline-toggle"><input type="checkbox" name="is_active" value="1" <?= !empty($brand['is_active']) ? 'checked' : '' ?>> Show public brand page</label>
        </div>
        <?php if (!empty($brand['logo_path'])): ?><label class="inline-toggle remove-logo"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label><?php endif; ?>
        <div class="brand-editor-actions"><a class="btn btn-quiet btn-sm" href="/brands/<?= e($brand['slug']) ?>" target="_blank" rel="noopener">Preview public page</a><button class="btn btn-primary" type="submit">Save brand</button></div>
      </form><div class="brand-delete-row"><?php if ((int)$brand['product_count'] === 0): ?><form action="<?= e($adminPath) ?>/brands/<?= (int)$brand['id'] ?>/delete" method="POST" onsubmit="return confirm('Delete this unused brand? Its page URL will redirect to the brand directory.');"><?= mta_csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Delete unused brand</button></form><?php else: ?><small>Deletion unavailable while products are linked. Deactivate to hide this brand.</small><?php endif; ?></div></article>
    <?php endforeach; ?>
    </div>
  </section>
  <aside class="module-aside-stack">
    <section class="module-card module-form-card"><div class="module-section-heading"><div><h3>Add a brand</h3><p>This creates its public directory record.</p></div></div><form action="<?= e($adminPath) ?>/brands" method="POST" class="module-form"><?= mta_csrf_field() ?><label>Brand name<input class="form-control" name="name" required maxlength="160" placeholder="e.g. Anker"></label><button class="btn btn-primary" type="submit">Create brand</button></form></section>
    <details class="module-card module-details"><summary>Import logo files in bulk</summary><p>Upload a ZIP with logo filenames matching existing brand URL keys. Supported types: SVG, PNG, WebP, JPEG.</p><form action="<?= e($adminPath) ?>/brands/bulk-upload" method="POST" enctype="multipart/form-data" class="module-form"><?= mta_csrf_field() ?><label>Logo archive<input class="form-control" type="file" name="zip_file" accept=".zip" required></label><button class="btn btn-secondary" type="submit">Import matching logos</button></form></details>
  </aside>
</div>
