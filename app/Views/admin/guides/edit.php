<?php
$adminPath = mta_admin_path(); $isEdit = !empty($guide); $actionUrl = $isEdit ? $adminPath . '/guides/' . (int)$guide['id'] : $adminPath . '/guides';
$currentStatus = ($guide['status'] ?? '') === 'published' ? 'published' : (($guide['status'] ?? '') === 'archived' ? 'archived' : 'draft');
$publishValue = !empty($guide['published_at']) ? date('Y-m-d\TH:i', strtotime($guide['published_at'])) : date('Y-m-d\TH:i');
?>
<section class="module-intro"><div><p class="eyebrow">ARTICLE EDITOR</p><h2><?= $isEdit ? 'Edit article' : 'Write an article' ?></h2><p>Save as a private draft, preview the article, then publish when it is ready.</p></div><div class="module-actions"><a class="btn btn-secondary" href="<?= e($adminPath) ?>/guides">Back to articles</a><?php if ($isEdit && $currentStatus === 'published'): ?><a class="btn btn-quiet" href="/guides/<?= e($guide['slug']) ?>" target="_blank" rel="noopener">Open live article</a><?php endif; ?></div></section>
<form action="<?= e($actionUrl) ?>" method="POST" class="module-card article-editor-form">
  <?= mta_csrf_field() ?>
  <div class="article-editor-grid">
    <main class="article-main-fields">
      <label class="article-title-field">Title<input class="form-control" name="title" required maxlength="255" value="<?= e($guide['title'] ?? '') ?>" placeholder="Give the article a clear, useful title"></label>
      <label>URL key<div class="slug-input-wrap"><span>/guides/</span><input class="form-control" name="slug" required maxlength="200" value="<?= e($guide['slug'] ?? '') ?>" placeholder="article-url-key"></div><small>Changing an existing published URL creates a permanent redirect.</small></label>
      <label>Short summary<textarea class="form-control" name="excerpt" rows="3" maxlength="2000" placeholder="A short summary shown in article listings"><?= e($guide['excerpt'] ?? '') ?></textarea></label>
      <div class="editor-field"><div class="editor-label-row"><label for="article-content">Article content</label><span>Safe HTML editor Â· Scripts and unsafe attributes are removed on save</span></div>
        <div class="editor-toolbar" role="toolbar" aria-label="Article formatting"><button type="button" data-insert="&lt;h2&gt;|&lt;/h2&gt;">Heading</button><button type="button" data-insert="&lt;strong&gt;|&lt;/strong&gt;">Bold</button><button type="button" data-insert="&lt;em&gt;|&lt;/em&gt;">Italic</button><button type="button" data-insert="&lt;p&gt;|&lt;/p&gt;">Paragraph</button><button type="button" data-insert="&lt;ul&gt;&lt;li&gt;|&lt;/li&gt;&lt;/ul&gt;">List item</button><button type="button" data-insert="&lt;blockquote&gt;|&lt;/blockquote&gt;">Quote</button></div>
        <textarea id="article-content" class="form-control article-content-input" name="content_html" rows="24" required spellcheck="true" placeholder="Write your article. Use the toolbar for common formatting."><?= e($guide['content_html'] ?? '') ?></textarea>
        <small>Supported formatting includes headings, paragraphs, lists, quotes, tables, links, and images. Add links with a secure HTTPS or site-relative URL.</small>
      </div>
      <section class="article-preview-section"><div class="module-section-heading"><div><h3>Safe preview</h3><p>This preview runs in a sandbox. Content is sanitized again when saved.</p></div><button class="btn btn-secondary btn-sm" id="refresh-article-preview" type="button">Refresh preview</button></div><iframe id="article-preview" title="Article content preview" sandbox="" loading="lazy"></iframe></section>
    </main>
    <aside class="article-publish-panel">
      <div class="module-section-heading"><div><h3>Publish settings</h3><p>Drafts stay private on the public site.</p></div></div>
      <label>Status<select class="form-control" name="status"><option value="draft" <?= $currentStatus === 'draft' ? 'selected' : '' ?>>Draft</option><option value="published" <?= $currentStatus === 'published' ? 'selected' : '' ?>>Published</option><option value="archived" <?= $currentStatus === 'archived' ? 'selected' : '' ?>>Archived</option></select></label>
      <label>Author<select class="form-control" name="author_id"><option value="">No author selected</option><?php foreach ($authors as $author): ?><option value="<?= (int)$author['id'] ?>" <?= (int)($guide['author_id'] ?? 0) === (int)$author['id'] ? 'selected' : '' ?>><?= e($author['name']) ?></option><?php endforeach; ?></select></label>
      <label>Publication date<input class="form-control" type="datetime-local" name="published_at" value="<?= e($publishValue) ?>"><small>Used for a new publish; existing publish dates are retained unless republishing.</small></label>
      <hr>
      <h3>Search preview</h3>
      <label>SEO title<input class="form-control" name="meta_title" maxlength="255" value="<?= e($guide['meta_title'] ?? '') ?>" placeholder="Leave blank to use the article title"></label>
      <label>Meta description<textarea class="form-control" name="meta_description" rows="3" maxlength="400" placeholder="Search result summary"><?= e($guide['meta_description'] ?? '') ?></textarea></label>
      <label>Featured image URL<input class="form-control" name="featured_image" id="featured-image-url" type="text" value="<?= e($guide['featured_image'] ?? '') ?>" placeholder="https://â€¦"><small>Use HTTPS or a site-relative image path. The public image alt text defaults to the article title.</small></label>
      <label>Image alt text<input class="form-control" name="featured_image_alt" maxlength="255" value="<?= e($guide['featured_image_alt'] ?? ($guide['title'] ?? '')) ?>" placeholder="Describe the image"></label>
      <?php if (!empty($guide['featured_image'])): ?><img class="article-featured-preview" src="<?= e($guide['featured_image']) ?>" alt="<?= e($guide['featured_image_alt'] ?? '') ?>" loading="lazy"><?php endif; ?>
      <button class="btn btn-primary article-save-button" type="submit"><?= $isEdit ? 'Save article' : 'Save article' ?></button>
    </aside>
  </div>
</form>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const editor=document.getElementById('article-content'); const frame=document.getElementById('article-preview');
  const updatePreview=function(){ frame.srcdoc='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>body{font:16px/1.7 system-ui,sans-serif;max-width:720px;margin:24px auto;padding:0 18px;color:#27313d}img{max-width:100%;height:auto}blockquote{border-left:3px solid #d95825;padding-left:1rem;color:#596579}table{border-collapse:collapse}td,th{border:1px solid #ccd2dc;padding:.4rem}</style></head><body>'+editor.value+'</body></html>'; };
  document.getElementById('refresh-article-preview').addEventListener('click',updatePreview); updatePreview();
  document.querySelectorAll('[data-insert]').forEach(function(button){button.addEventListener('click',function(){const parts=button.dataset.insert.split('|');const start=editor.selectionStart,end=editor.selectionEnd;const selected=editor.value.slice(start,end)||'your text';const text=parts[0]+selected+parts[1];editor.setRangeText(text,start,end,'select');editor.focus();updatePreview();});});
});
</script>
