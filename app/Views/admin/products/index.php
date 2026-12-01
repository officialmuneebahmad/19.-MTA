<?php
$adminPath = mta_admin_path();
$queryState = $_GET;
unset($queryState['page']);
?>
<section class="module-intro">
  <div><p class="eyebrow">CATALOG</p><h2>Products</h2><p>Search, review availability, and manage what customers can see.</p></div>
  <div class="module-actions"><a class="btn btn-secondary" href="<?= e($adminPath) ?>/categories">Categories</a><a class="btn btn-secondary" href="<?= e($adminPath) ?>/brands">Brands</a><a class="btn btn-primary" href="<?= e($adminPath) ?>/import">Add or upload products</a></div>
</section>
<section class="module-metrics" aria-label="Catalog result summary"><div><span>Matching products</span><strong><?= number_format((int)$pagination['total']) ?></strong></div><div><span>Page</span><strong><?= (int)$pagination['page'] ?> / <?= (int)$pagination['total_pages'] ?></strong></div><div><span>Page size</span><strong><?= (int)$pagination['per_page'] ?></strong></div></section>
<section class="module-card">
  <form action="<?= e($adminPath) ?>/products" method="GET" class="module-filter-grid">
    <label class="filter-search">Search name, SKU, or supplier ID<input type="search" name="q" value="<?= e($search) ?>" placeholder="e.g. headset or MTA-1042"></label>
    <label>Category<select name="category_id"><option value="0">All categories</option><?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option><?php endforeach; ?></select></label>
    <label>Brand<select name="brand_id"><option value="0">All brands</option><?php foreach ($brands as $brand): ?><option value="<?= (int)$brand['id'] ?>" <?= $brandId === (int)$brand['id'] ? 'selected' : '' ?>><?= e($brand['name']) ?></option><?php endforeach; ?></select></label>
    <label>Store visibility<select name="publication"><option value="">All</option><option value="published" <?= $publication === 'published' ? 'selected' : '' ?>>Published</option><option value="unpublished" <?= $publication === 'unpublished' ? 'selected' : '' ?>>Unpublished or inactive</option></select></label>
    <label>Availability<select name="stock_status"><option value="">All statuses</option><?php foreach (['in_stock'=>'In stock','out_of_stock'=>'Out of stock','coming_soon'=>'Coming soon'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $stockStatus === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>Content status<select name="content_state"><option value="">All content</option><?php foreach (['approved'=>'Approved','ai_draft'=>'Draft','supplier_raw'=>'Supplier copy'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $contentState === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>Source<select name="source"><option value="">All sources</option><option value="supplier" <?= $source === 'supplier' ? 'selected' : '' ?>>Supplier</option><option value="manual" <?= $source === 'manual' ? 'selected' : '' ?>>Store managed</option></select></label>
    <label>Sort by<select name="sort"><option value="updated" <?= $sort === 'updated' ? 'selected' : '' ?>>Recently updated</option><option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Product name</option><option value="price" <?= $sort === 'price' ? 'selected' : '' ?>>Selling price</option></select></label>
    <label>Direction<select name="direction"><option value="desc" <?= $direction === 'desc' ? 'selected' : '' ?>>Descending</option><option value="asc" <?= $direction === 'asc' ? 'selected' : '' ?>>Ascending</option></select></label>
    <div class="filter-actions"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-secondary" href="<?= e($adminPath) ?>/products">Clear</a></div>
  </form>

  <form id="product-bulk-form" action="<?= e($adminPath) ?>/products/bulk-update" method="POST">
    <?= mta_csrf_field() ?>
    <div class="bulk-toolbar"><label class="select-all-label"><input type="checkbox" id="select-all-products"> Select page</label><span>Bulk publication updates are reversible and keep products in the catalog.</span><div><select name="publication" aria-label="Choose publication action" required><option value="">Choose action…</option><option value="published">Publish selected</option><option value="unpublished">Unpublish selected</option></select><button class="btn btn-secondary btn-sm" type="submit" onclick="return confirm('Apply this publication change to the selected products?')">Apply</button></div></div>
    <div class="module-table-wrap"><table class="module-table"><thead><tr><th aria-label="Select"></th><th>Product</th><th>Brand / category</th><th>Supplier cost</th><th>Selling price</th><th>Availability</th><th>Visibility</th><th>Source / updated</th><th>Actions</th></tr></thead><tbody>
    <?php if (!$products): ?><tr><td colspan="9"><div class="module-empty"><strong>No matching products</strong><span>Change the filters or clear them to see the full catalog.</span></div></td></tr><?php endif; ?>
    <?php foreach ($products as $p): $stockClass = match($p['stock_status']) {'in_stock'=>'badge-success','out_of_stock'=>'badge-danger',default=>'badge-warning'}; $visible = (int)$p['is_active'] === 1 && (int)$p['is_published'] === 1; ?>
      <tr>
        <td><input class="product-select" type="checkbox" name="product_ids[]" value="<?= (int)$p['id'] ?>" aria-label="Select <?= e($p['title']) ?>"></td>
        <td><div class="product-cell"><img src="<?= e($p['image_400'] ?: ($p['primary_image_url'] ?: '/assets/images/placeholder.webp')) ?>" alt="" loading="lazy" width="48" height="48"><div><strong><?= e($p['title']) ?></strong><small><?= e($p['sku'] ?? 'No SKU') ?><?= !empty($p['supplier_id']) ? ' · Supplier ' . e($p['supplier_id']) : '' ?></small></div></div></td>
        <td><?= e($p['brand_name'] ?? 'Unbranded') ?><small class="cell-subtext"><?= e($p['category_name'] ?? 'Uncategorized') ?></small></td>
        <td><?= $p['supplier_price'] !== null ? mta_money($p['supplier_price']) : '<span class="text-muted">—</span>' ?></td>
        <td><strong><?= mta_money($p['sell_price']) ?></strong><?php if ($p['price_override'] !== null): ?><small class="cell-subtext">Manual price</small><?php endif; ?></td>
        <td><span class="badge <?= $stockClass ?>"><?= e(ucwords(str_replace('_',' ',(string)$p['stock_status']))) ?></span></td>
        <td><span class="badge <?= $visible ? 'badge-success' : 'badge-neutral' ?>"><?= $visible ? 'Published' : 'Hidden' ?></span></td>
        <td><?= e($p['source'] === 'supplier' ? 'Supplier' : 'Store managed') ?><small class="cell-subtext"><?= !empty($p['updated_at']) ? e(date('d M Y', strtotime($p['updated_at']))) : '—' ?></small></td>
        <td class="table-actions"><a class="btn btn-secondary btn-sm" href="<?= e($adminPath) ?>/products/<?= (int)$p['id'] ?>/edit">Edit</a><a class="btn btn-quiet btn-sm" href="/products/<?= e($p['slug']) ?>" target="_blank" rel="noopener">View</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </form>
  <?php if ($pagination['total_pages'] > 1): ?><nav class="module-pagination" aria-label="Product pages"><span>Page <?= (int)$pagination['page'] ?> of <?= (int)$pagination['total_pages'] ?></span><div><?php if ($pagination['page'] > 1): $prev = $queryState; $prev['page'] = $pagination['page'] - 1; ?><a class="btn btn-secondary btn-sm" href="<?= e($adminPath) ?>/products?<?= e(http_build_query($prev)) ?>">Previous</a><?php endif; ?><?php if ($pagination['page'] < $pagination['total_pages']): $next = $queryState; $next['page'] = $pagination['page'] + 1; ?><a class="btn btn-secondary btn-sm" href="<?= e($adminPath) ?>/products?<?= e(http_build_query($next)) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const selectAll = document.getElementById('select-all-products');
  const items = Array.from(document.querySelectorAll('.product-select'));
  if (selectAll) selectAll.addEventListener('change', function () { items.forEach(function (item) { item.checked = selectAll.checked; }); });
});
</script>
