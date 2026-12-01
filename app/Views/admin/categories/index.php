<?php $adminPath = mta_admin_path(); ?>
<section class="module-intro"><div><p class="eyebrow">PRODUCT CATALOG</p><h2>Categories</h2><p>Organize storefront navigation. Linked products and supplier mappings are protected from accidental removal.</p></div><a class="btn btn-secondary" href="<?= e($adminPath) ?>/categories/mappings">Supplier mappings</a></section>
<div class="module-split">
  <section class="module-card">
    <div class="module-section-heading"><div><h3>Storefront categories</h3><p><?= count($categories) ?> categories · Linked counts include inactive and unpublished products.</p></div></div>
    <div class="module-table-wrap"><table class="module-table category-table"><thead><tr><th>Category and URL key</th><th>Hierarchy</th><th>Linked items</th><th>Visibility</th><th>Storefront</th><th>Actions</th></tr></thead><tbody>
      <?php if (!$categories): ?><tr><td colspan="6"><div class="module-empty"><strong>No categories found</strong><span>Create a category to organize the storefront.</span></div></td></tr><?php endif; ?>
      <?php foreach ($categories as $cat): $formId = 'category-form-' . (int)$cat['id']; ?>
      <tr>
        <td><strong><?= e($cat['name']) ?></strong><small class="cell-subtext"><code>/categories/<?= e($cat['slug']) ?></code></small>
          <form id="<?= e($formId) ?>" action="<?= e($adminPath) ?>/categories/<?= (int)$cat['id'] ?>" method="POST"><?= mta_csrf_field() ?></form>
          <label class="sr-only" for="category-name-<?= (int)$cat['id'] ?>">Category name</label><input form="<?= e($formId) ?>" id="category-name-<?= (int)$cat['id'] ?>" name="name" value="<?= e($cat['name']) ?>" required class="form-control form-control-compact">
          <label class="sr-only" for="category-slug-<?= (int)$cat['id'] ?>">URL key</label><input form="<?= e($formId) ?>" id="category-slug-<?= (int)$cat['id'] ?>" name="slug" value="<?= e($cat['slug']) ?>" required class="form-control form-control-compact" aria-label="Category URL key">
        </td>
        <td><label class="sr-only" for="category-parent-<?= (int)$cat['id'] ?>">Parent</label><select form="<?= e($formId) ?>" id="category-parent-<?= (int)$cat['id'] ?>" name="parent_id" class="form-control form-control-compact"><option value="">Top level</option><?php foreach ($parents as $parent): if ((int)$parent['id'] === (int)$cat['id']) continue; ?><option value="<?= (int)$parent['id'] ?>" <?= (int)$cat['parent_id'] === (int)$parent['id'] ? 'selected' : '' ?>><?= e($parent['name']) ?></option><?php endforeach; ?></select>
          <label class="sr-only" for="category-sort-<?= (int)$cat['id'] ?>">Display order</label><input form="<?= e($formId) ?>" id="category-sort-<?= (int)$cat['id'] ?>" name="sort_order" type="number" value="<?= (int)$cat['sort_order'] ?>" class="form-control form-control-compact" aria-label="Display order">
        </td>
        <td><strong><?= number_format((int)$cat['linked_product_count']) ?></strong></td>
        <td><label class="inline-toggle"><input form="<?= e($formId) ?>" type="checkbox" name="is_active" value="1" <?= $cat['is_active'] ? 'checked' : '' ?>><span><?= $cat['is_active'] ? 'Active' : 'Hidden' ?></span></label></td>
        <td><a class="btn btn-quiet btn-sm" href="/categories/<?= e($cat['slug']) ?>" target="_blank" rel="noopener">View</a></td>
        <td class="table-actions"><button form="<?= e($formId) ?>" class="btn btn-primary btn-sm" type="submit">Save</button><form action="<?= e($adminPath) ?>/categories/<?= (int)$cat['id'] ?>/delete" method="POST" onsubmit="return confirm('Delete this category only if it has no linked products, child categories, or supplier mappings. Continue?');"><?= mta_csrf_field() ?><button type="submit" class="btn btn-danger btn-sm">Delete unused</button></form></td>
      </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <aside class="module-card module-form-card"><div class="module-section-heading"><div><h3>Add category</h3><p>New categories appear in storefront navigation when active.</p></div></div>
    <form action="<?= e($adminPath) ?>/categories" method="POST" class="module-form"><?= mta_csrf_field() ?>
      <label>Category name<input class="form-control" name="name" required maxlength="160" placeholder="e.g. Wireless microphones"></label>
      <label>Parent category<select class="form-control" name="parent_id"><option value="">Top level</option><?php foreach ($parents as $parent): ?><option value="<?= (int)$parent['id'] ?>"><?= e($parent['name']) ?></option><?php endforeach; ?></select></label>
      <label>Display order<input class="form-control" type="number" name="sort_order" value="0"></label>
      <label>Intro text / SEO copy<textarea class="form-control" name="intro_html" rows="4" placeholder="A short description for customers"></textarea><small>Text is sanitized before it is shown publicly.</small></label>
      <button class="btn btn-primary" type="submit">Create category</button>
    </form>
  </aside>
</div>
