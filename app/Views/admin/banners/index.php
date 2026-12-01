<?php $adminPath = mta_admin_path(); ?>
<div class="admin-grid-2col">
  <div class="admin-card">
    <div class="admin-card-header"><div class="admin-card-title">Homepage Carousel Slides</div></div>
    <?php if (empty($banners)): ?>
      <p>No banners configured. Add a banner to display a homepage carousel.</p>
    <?php endif; ?>
    <?php foreach ($banners as $banner): ?>
      <form action="<?= e($adminPath) ?>/banners/<?= (int)$banner['id'] ?>" method="POST" enctype="multipart/form-data" class="admin-panel-card" style="margin:1rem 0;">
        <?= mta_csrf_field() ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group"><label>Title</label><input name="title" maxlength="255" required class="form-control" value="<?= e($banner['title']) ?>"></div>
          <div class="form-group"><label>Button text</label><input name="button_text" maxlength="100" class="form-control" value="<?= e($banner['button_text'] ?? '') ?>"></div>
          <div class="form-group"><label>Description</label><textarea name="subtitle" maxlength="255" rows="2" class="form-control"><?= e($banner['subtitle'] ?? '') ?></textarea></div>
          <div class="form-group"><label>Destination URL</label><input name="link_url" maxlength="500" class="form-control" value="<?= e($banner['link_url'] ?? '') ?>"></div>
          <div class="form-group"><label>Desktop image URL/path</label><input name="desktop_image" maxlength="500" required class="form-control" value="<?= e($banner['desktop_image']) ?>"><input type="file" name="desktop_image_upload" accept="image/jpeg,image/png,image/webp" class="form-control" aria-label="Upload desktop banner"></div>
          <div class="form-group"><label>Mobile image URL/path</label><input name="mobile_image" maxlength="500" class="form-control" value="<?= e($banner['mobile_image'] ?? '') ?>"><input type="file" name="mobile_image_upload" accept="image/jpeg,image/png,image/webp" class="form-control" aria-label="Upload mobile banner"><label><input type="checkbox" name="remove_mobile_image" value="1"> Remove mobile image</label></div>
          <div class="form-group"><label>Alt text</label><input name="alt_text" maxlength="255" class="form-control" value="<?= e($banner['alt_text'] ?? '') ?>"></div>
          <div class="form-group"><label>Sort order</label><input name="sort_order" type="number" class="form-control" value="<?= (int)$banner['sort_order'] ?>"></div>
          <div class="form-group"><label>Start date</label><input name="start_date" type="datetime-local" class="form-control" value="<?= !empty($banner['start_date']) ? e(date('Y-m-d\TH:i', strtotime($banner['start_date']))) : '' ?>"></div>
          <div class="form-group"><label>End date</label><input name="end_date" type="datetime-local" class="form-control" value="<?= !empty($banner['end_date']) ? e(date('Y-m-d\TH:i', strtotime($banner['end_date']))) : '' ?>"></div>
        </div>
        <label style="display:block;margin:0.75rem 0;"><input type="checkbox" name="is_active" value="1" <?= !empty($banner['is_active']) ? 'checked' : '' ?>> Active</label>
        <button type="submit" class="btn btn-primary">Save banner</button>
        <button type="submit" formaction="<?= e($adminPath) ?>/banners/<?= (int)$banner['id'] ?>/delete" formmethod="POST" class="btn btn-danger" onclick="return confirm('Delete this banner?')">Delete</button>
      </form>
    <?php endforeach; ?>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><div class="admin-card-title">Add Carousel Slide</div></div>
    <form action="<?= e($adminPath) ?>/banners" method="POST" enctype="multipart/form-data">
      <?= mta_csrf_field() ?>
      <div class="form-group"><label>Title *</label><input name="title" maxlength="255" required class="form-control"></div>
      <div class="form-group"><label>Description</label><textarea name="subtitle" maxlength="255" rows="2" class="form-control"></textarea></div>
      <div class="form-group"><label>Destination URL</label><input name="link_url" maxlength="500" value="/categories" class="form-control"></div>
      <div class="form-group"><label>Button text</label><input name="button_text" maxlength="100" class="form-control"></div>
      <div class="form-group"><label>Desktop image URL/path *</label><input name="desktop_image" maxlength="500" class="form-control"><input type="file" name="desktop_image_upload" accept="image/jpeg,image/png,image/webp" class="form-control" aria-label="Upload desktop banner"></div>
      <div class="form-group"><label>Mobile image URL/path</label><input name="mobile_image" maxlength="500" class="form-control"><input type="file" name="mobile_image_upload" accept="image/jpeg,image/png,image/webp" class="form-control" aria-label="Upload mobile banner"></div>
      <div class="form-group"><label>Alt text</label><input name="alt_text" maxlength="255" class="form-control"></div>
      <div class="form-group"><label>Sort order (0 = first)</label><input type="number" name="sort_order" value="0" class="form-control"></div>
      <div class="form-group"><label>Start date</label><input type="datetime-local" name="start_date" class="form-control"></div>
      <div class="form-group"><label>End date</label><input type="datetime-local" name="end_date" class="form-control"></div>
      <label style="display:block;margin:0.75rem 0;"><input type="checkbox" name="is_active" value="1" checked> Active</label>
      <button type="submit" class="btn btn-primary" style="width:100%;">Save carousel slide</button>
    </form>
  </div>
</div>
