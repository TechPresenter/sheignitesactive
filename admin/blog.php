<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('storefront');
$dtOut = fn(?string $v): string => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$site = rtrim((string) cfg('app.url'), '/');

/* ------------------------------------------------------------------ Actions */
if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');
    if ($action === 'delete') {
        dbq('DELETE FROM blog_posts WHERE id = ?', [$id]);
        audit('blog_post_deleted', 'blog', $id);
        flash('Article deleted.');
        redirect('blog.php');
    }
    if ($action === 'bulk') {
        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $do = (string) post('bulk');
        if ($ids && in_array($do, ['publish', 'draft', 'feature', 'unfeature', 'delete'], true)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            match ($do) {
                'publish'   => dbq("UPDATE blog_posts SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id IN ($in)", $ids),
                'draft'     => dbq("UPDATE blog_posts SET status = 'draft' WHERE id IN ($in)", $ids),
                'feature'   => dbq("UPDATE blog_posts SET featured = 1 WHERE id IN ($in)", $ids),
                'unfeature' => dbq("UPDATE blog_posts SET featured = 0 WHERE id IN ($in)", $ids),
                'delete'    => dbq("DELETE FROM blog_posts WHERE id IN ($in)", $ids),
            };
            audit('blog_bulk_' . $do, 'blog', implode(',', $ids));
            flash(count($ids) . ' article' . (count($ids) === 1 ? '' : 's') . ' updated.');
        }
        redirect('blog.php');
    }
    if ($action === 'save') {
        $title = mb_substr((string) post('title'), 0, 190);
        $back = $id ? 'blog.php?edit=' . $id : 'blog.php?new=1';
        if ($title === '') {
            flash('Give the article a title.', 'error');
            redirect($back);
        }
        $slug = slugify((string) post('slug') ?: $title);
        if (db_val('SELECT id FROM blog_posts WHERE slug = ? AND id <> ?', [$slug, $id])) {
            $slug .= '-' . substr(random_token(2), 0, 4);
        }
        $status = post('status') === 'published' ? 'published' : 'draft';
        if (isset($_POST['publish_now'])) {
            $status = 'published';
        }
        $published = (string) post('published_at');
        $canonical = (string) post('canonical_url');
        $body = clean_html((string) ($_POST['body'] ?? ''));
        $excerpt = mb_substr((string) post('excerpt'), 0, 320);
        if ($excerpt === '') {
            $excerpt = mb_strimwidth(trim(html_entity_decode(strip_tags($body))), 0, 200, '…');
        }
        $data = [
            'title' => $title, 'slug' => $slug, 'excerpt' => $excerpt ?: null, 'body' => $body,
            'author' => mb_substr((string) post('author'), 0, 80) ?: null, 'category' => mb_substr((string) post('category'), 0, 60) ?: null,
            'tags' => mb_substr((string) post('tags'), 0, 190) ?: null, 'status' => $status, 'featured' => isset($_POST['featured']) ? 1 : 0,
            'published_at' => $published !== '' && strtotime($published) ? date('Y-m-d H:i:s', strtotime($published)) : ($status === 'published' ? now() : null),
            'cover_alt' => mb_substr((string) post('cover_alt'), 0, 190) ?: null,
            'meta_title' => mb_substr((string) post('meta_title'), 0, 190) ?: null, 'meta_description' => mb_substr((string) post('meta_description'), 0, 320) ?: null,
            'focus_keyword' => mb_substr((string) post('focus_keyword'), 0, 120) ?: null,
            'canonical_url' => $canonical !== '' && filter_var($canonical, FILTER_VALIDATE_URL) ? mb_substr($canonical, 0, 255) : null,
            'noindex' => isset($_POST['noindex']) ? 1 : 0, 'updated_at' => now(),
        ];
        foreach (['cover' => 'remove_cover', 'og_image' => 'remove_og_image'] as $fileKey => $removeKey) {
            if (!empty($_FILES[$fileKey]['name'])) {
                try {
                    $data[$fileKey] = store_upload($_FILES[$fileKey], 'blog');
                } catch (Throwable $e) {
                    flash(e($e->getMessage()), 'error');
                }
            } elseif (isset($_POST[$removeKey])) {
                $data[$fileKey] = null;
            }
        }
        if ($id) {
            db_update('blog_posts', $data, 'id = ?', [$id]);
        } else {
            $id = db_insert('blog_posts', $data + ['created_at' => now()]);
        }
        audit('blog_post_saved', 'blog', $id, ['title' => $title]);
        flash($status === 'published' ? 'Article saved and published.' : 'Draft saved.');
        redirect('blog.php?edit=' . $id);
    }
}

$editId = (int) get('edit');
$p = $editId ? db_row('SELECT * FROM blog_posts WHERE id = ?', [$editId]) : null;
$isForm = $p || get('new') !== '';
$v = fn(string $k, mixed $d = '') => $p[$k] ?? $d;

/* ------------------------------------------------------------------ Editor */
if ($isForm) {
    $cats = array_column(db_all("SELECT DISTINCT category FROM blog_posts WHERE category IS NOT NULL AND category <> '' ORDER BY category"), 'category');
    [$score] = $p ? blog_seo_checks($p) : [0];
    layout_start($p ? 'Edit article' : 'New article', 'blog.php', [
        'subtitle' => $p ? ($p['status'] === 'published' ? badge('Published', 'green') : badge('Draft', 'grey')) . ' · ' . number_format((int) $p['views']) . ' views · last saved ' . ago($p['updated_at']) : 'Write, format and optimise a journal article.',
        'actions' => '<a class="btn" href="blog.php">‹ All articles</a>' . ($p && $p['status'] === 'published' ? '<a class="btn" target="_blank" href="' . e($base) . 'blog/' . e($p['slug']) . '">' . icon('external', 16) . ' View on store</a>' : ''),
    ]); ?>
<style>
.ed{border:1px solid #d8dbe1;border-radius:12px;background:#fff;overflow:hidden}
.ed.full{position:fixed;inset:0;z-index:100;border-radius:0;display:flex;flex-direction:column}
.ed.full .ed-body,.ed.full .ed-src{flex:1;max-height:none;min-height:0}
.ed-bar{display:flex;flex-wrap:wrap;gap:2px;padding:6px;border-bottom:1px solid var(--line);background:#f8f9fa;position:sticky;top:62px;z-index:6}
.ed.full .ed-bar{top:0}
.ed-bar button,.ed-bar select{height:32px;min-width:32px;padding:0 8px;border:0;border-radius:7px;background:transparent;color:var(--ink-2);font:inherit;font-size:13px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:4px}
.ed-bar button:hover,.ed-bar select:hover{background:#e9ebef}
.ed-bar button.on{background:var(--rose-soft);color:var(--rose-dark)}
.ed-bar select{width:auto;padding-right:4px;border:1px solid #d8dbe1;background:#fff}
.ed-bar .sep{width:1px;background:var(--line);margin:4px 5px}
.ed-body{min-height:460px;max-height:72vh;overflow-y:auto;padding:26px 30px;outline:0;font-size:16.5px;line-height:1.75;color:#26272e}
.ed-body:empty::before{content:attr(data-placeholder);color:#a0a3ab}
.ed-body h2{font-size:25px;margin:26px 0 10px;line-height:1.25}.ed-body h3{font-size:20px;margin:22px 0 8px}
.ed-body p{margin:0 0 14px}.ed-body ul,.ed-body ol{margin:0 0 14px;padding-left:24px}.ed-body li{margin-bottom:5px}
.ed-body blockquote{margin:16px 0;padding:6px 0 6px 18px;border-left:4px solid var(--rose);color:#4a4c55;font-style:italic}
.ed-body a{color:var(--rose-dark);text-decoration:underline}
.ed-body img{max-width:100%;border-radius:10px;display:block}.ed-body figure{margin:18px 0}.ed-body figcaption{font-size:13px;color:var(--muted);text-align:center;margin-top:6px}
.ed-body hr{border:0;border-top:1px solid var(--line);margin:22px 0}
.ed-body table{border-collapse:collapse;width:100%;margin:0 0 14px}.ed-body td,.ed-body th{border:1px solid var(--line);padding:6px 10px}
.ed-src{display:none;width:100%;min-height:460px;max-height:72vh;border:0;border-radius:0;padding:18px;font-family:ui-monospace,Consolas,monospace;font-size:13px;line-height:1.6;resize:vertical}
.ed-foot{display:flex;justify-content:space-between;gap:10px;padding:8px 14px;border-top:1px solid var(--line);font-size:12px;color:var(--muted);background:#f8f9fa}
.title-input{font-size:26px!important;font-weight:700;height:56px!important;letter-spacing:-.01em}
.serp{border:1px solid var(--line);border-radius:12px;padding:14px 16px;background:#fff}
.serp .u{font-size:12px;color:#4d5156;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.serp .t{font-size:18px;color:#1a0dab;line-height:1.3;margin:3px 0;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.serp .d{font-size:13px;color:#4d5156;line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.social{border:1px solid var(--line);border-radius:12px;overflow:hidden;background:#fff}.social .im{aspect-ratio:1.91/1;background:var(--grey-bg) center/cover;display:grid;place-items:center;color:var(--muted);font-size:12px}
.social .tx{padding:10px 12px}.social .tx small{color:var(--muted);text-transform:uppercase;font-size:11px}.social .tx b{display:block;font-size:14px;line-height:1.3;margin-top:2px}
.ring{--p:0;width:64px;height:64px;border-radius:50%;background:conic-gradient(var(--c,#2f8f5b) calc(var(--p)*1%),#e6e7eb 0);display:grid;place-items:center;flex:none}
.ring span{width:50px;height:50px;border-radius:50%;background:#fff;display:grid;place-items:center;font-weight:700;font-size:15px}
.checks{list-style:none;margin:12px 0 0;padding:0;font-size:12.5px}.checks li{display:flex;gap:8px;padding:5px 0;align-items:flex-start}
.checks i{width:16px;height:16px;border-radius:50%;flex:none;margin-top:1px;display:grid;place-items:center;font-style:normal;font-size:10px;color:#fff;background:#c9ccd4}
.checks li.ok i{background:var(--green)}.checks li.no i{background:var(--amber)}.checks small{display:block;color:var(--muted)}
.count{float:right;font-weight:500;color:var(--muted)}.count.bad{color:var(--red)}.count.good{color:var(--green)}
</style>
<form method="post" enctype="multipart/form-data" id="postForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $v('id', 0) ?>">
  <div class="grid g-2-1">
    <div class="stack">
      <div class="card">
        <label class="field"><span>Title</span><input type="text" class="title-input" id="f_title" name="title" value="<?= e((string) $v('title')) ?>" required maxlength="190" placeholder="A clear, specific headline"></label>
        <div class="mt"><?= field('slug', 'URL', $v('slug'), ['prefix' => parse_url($site, PHP_URL_HOST) . $base . 'blog/', 'attrs' => ['data-slug-from' => '#f_title'], 'help' => 'Leave blank to generate from the title. Keep it short and lower-case.']) ?></div>
      </div>

      <div>
        <div class="ed" id="ed">
          <div class="ed-bar" id="edBar" role="toolbar" aria-label="Formatting">
            <select id="edBlock" title="Text style"><option value="p">Paragraph</option><option value="h2">Heading</option><option value="h3">Sub-heading</option><option value="blockquote">Quote</option></select>
            <span class="sep"></span>
            <button type="button" data-cmd="bold" title="Bold (Ctrl+B)"><b>B</b></button>
            <button type="button" data-cmd="italic" title="Italic (Ctrl+I)"><i>I</i></button>
            <button type="button" data-cmd="underline" title="Underline (Ctrl+U)"><u>U</u></button>
            <button type="button" data-cmd="strikeThrough" title="Strikethrough"><s>S</s></button>
            <span class="sep"></span>
            <button type="button" data-cmd="insertUnorderedList" title="Bulleted list">• List</button>
            <button type="button" data-cmd="insertOrderedList" title="Numbered list">1. List</button>
            <span class="sep"></span>
            <button type="button" data-cmd="justifyLeft" title="Align left">⟸</button>
            <button type="button" data-cmd="justifyCenter" title="Centre">≡</button>
            <span class="sep"></span>
            <button type="button" id="edLink" title="Insert link (Ctrl+K)"><?= icon('external', 15) ?> Link</button>
            <button type="button" data-cmd="unlink" title="Remove link">Unlink</button>
            <button type="button" id="edImg" title="Insert image"><?= icon('image', 15) ?> Image</button>
            <button type="button" id="edProduct" title="Link to a product">Product link</button>
            <button type="button" data-cmd="insertHorizontalRule" title="Divider">―</button>
            <button type="button" id="edTable" title="Insert table">Table</button>
            <span class="sep"></span>
            <button type="button" data-cmd="undo" title="Undo (Ctrl+Z)">↶</button>
            <button type="button" data-cmd="redo" title="Redo (Ctrl+Y)">↷</button>
            <button type="button" data-cmd="removeFormat" title="Clear formatting">Clear</button>
            <span style="flex:1"></span>
            <button type="button" id="edSrcBtn" title="Edit HTML"><?= icon('code', 15) ?> HTML</button>
            <button type="button" id="edFull" title="Full screen">⛶</button>
          </div>
          <div class="ed-body" id="edBody" contenteditable="true" data-placeholder="Start writing your article…"><?= (string) $v('body') ?></div>
          <textarea class="ed-src" id="edSrc" spellcheck="false"></textarea>
          <div class="ed-foot"><span id="edStats">0 words</span><span>Tip: paste from Word or Google Docs — extra formatting is cleaned automatically.</span></div>
        </div>
        <textarea name="body" id="bodyField" hidden><?= e((string) $v('body')) ?></textarea>
        <input type="file" id="edFile" accept="image/jpeg,image/png,image/webp" hidden>
      </div>

      <div class="card">
        <label class="field"><span>Summary <span class="count" id="exCount"></span></span><textarea name="excerpt" id="f_excerpt" rows="2" maxlength="320" placeholder="One or two sentences shown on the journal page. Left empty, it is taken from the opening lines."><?= e((string) $v('excerpt')) ?></textarea></label>
      </div>

      <div class="card">
        <div class="card-head"><div><h3>Search engine optimisation</h3><p>How this article appears on Google and when it is shared.</p></div></div>
        <div class="form-grid">
          <?= field('focus_keyword', 'Focus keyword', $v('focus_keyword'), ['placeholder' => 'e.g. squat-proof leggings', 'help' => 'The main phrase you want this article to rank for.']) ?>
          <label class="field"><span>SEO title <span class="count" id="mtCount"></span></span><input type="text" name="meta_title" id="f_meta_title" value="<?= e((string) $v('meta_title')) ?>" maxlength="190" placeholder="Defaults to the article title"></label>
          <label class="field span2"><span>Meta description <span class="count" id="mdCount"></span></span><textarea name="meta_description" id="f_meta_description" rows="2" maxlength="320" placeholder="Defaults to the summary. Aim for 120–160 characters."><?= e((string) $v('meta_description')) ?></textarea></label>
        </div>
        <div class="grid g2 mt">
          <div><p class="muted" style="margin:0 0 6px;font-size:12px;font-weight:600">GOOGLE PREVIEW</p>
            <div class="serp"><div class="u" id="serpUrl"></div><div class="t" id="serpTitle"></div><div class="d" id="serpDesc"></div></div></div>
          <div><p class="muted" style="margin:0 0 6px;font-size:12px;font-weight:600">SOCIAL SHARE PREVIEW</p>
            <div class="social"><div class="im" id="socImg" style="<?= $v('og_image') || $v('cover') ? 'background-image:url(' . e(upload_url((string) ($v('og_image') ?: $v('cover')))) . ')' : '' ?>"><?= $v('og_image') || $v('cover') ? '' : 'Cover image appears here' ?></div>
              <div class="tx"><small><?= e((string) parse_url($site, PHP_URL_HOST)) ?></small><b id="socTitle"></b></div></div></div>
        </div>
        <details class="mt"><summary class="link-btn" style="cursor:pointer">Advanced SEO settings</summary>
          <div class="form-grid mt">
            <?= field('canonical_url', 'Canonical URL', $v('canonical_url'), ['type' => 'url', 'placeholder' => 'https://', 'help' => 'Only if this article was first published elsewhere.']) ?>
            <label class="field"><span>Social share image</span><input type="file" name="og_image" accept="image/jpeg,image/png,image/webp">
              <?php if ($v('og_image')): ?><span class="row mt"><img src="<?= e(upload_url((string) $v('og_image'))) ?>" alt="" style="height:44px;border-radius:6px"><label class="check"><input type="checkbox" name="remove_og_image" value="1"> Remove</label></span><?php endif; ?>
              <small class="help">1200×630 px. Defaults to the cover image.</small></label>
            <div class="span2"><?= toggle_field('noindex', 'Hide this article from search engines', (bool) $v('noindex', 0), 'Adds a noindex tag and leaves it out of the sitemap.') ?></div>
          </div>
        </details>
      </div>
    </div>

    <div class="stack" style="align-self:start;position:sticky;top:82px">
      <div class="card">
        <div class="card-head"><h3>Publish</h3></div>
        <?= select_field('status', 'Status', ['draft' => 'Draft (hidden)', 'published' => 'Published'], $v('status', 'draft')) ?>
        <div class="mt"><?= field('published_at', 'Publish date', $dtOut($v('published_at', null)), ['type' => 'datetime-local', 'help' => 'A future date schedules the article.']) ?></div>
        <div class="mt"><?= toggle_field('featured', 'Featured article', (bool) $v('featured', 0), 'Shown in the large slot at the top of the journal.') ?></div>
        <div class="form-actions" style="flex-wrap:wrap"><button class="btn btn-primary" name="publish_now" value="1"><?= icon('check', 16) ?> <?= $p && $p['status'] === 'published' ? 'Update' : 'Publish' ?></button><button class="btn">Save draft</button></div>
      </div>
      <div class="card">
        <div class="row" style="flex-wrap:nowrap;gap:14px"><div class="ring" id="seoRing" style="--p:<?= $score ?>"><span id="seoScore"><?= $score ?></span></div>
          <div><h3 style="font-size:15px">SEO score</h3><p class="muted" style="margin:2px 0 0;font-size:12.5px" id="seoVerdict">Updates as you write.</p></div></div>
        <ul class="checks" id="seoChecks"></ul>
      </div>
      <div class="card">
        <div class="card-head"><h3>Organise</h3></div>
        <?= field('category', 'Category', $v('category'), ['attrs' => ['list' => 'catList'], 'placeholder' => 'Fit guides']) ?>
        <datalist id="catList"><?php foreach (array_unique(array_merge($cats, ['Fit guides', 'Care', 'Fabric', 'Style', 'Stories'])) as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
        <div class="mt"><?= field('tags', 'Tags', $v('tags'), ['placeholder' => 'leggings, sizing', 'help' => 'Comma separated.']) ?></div>
        <div class="mt"><?= field('author', 'Author', $v('author', 'Team SHE IGNITES')) ?></div>
      </div>
      <div class="card">
        <div class="card-head"><h3>Cover image</h3></div>
        <?php if ($v('cover')): ?><img src="<?= e(upload_url((string) $v('cover'))) ?>" alt="" style="width:100%;border-radius:10px;margin-bottom:10px;aspect-ratio:16/10;object-fit:cover"><label class="check mb"><input type="checkbox" name="remove_cover" value="1"> Remove cover</label><?php endif; ?>
        <input type="file" name="cover" id="f_cover" accept="image/jpeg,image/png,image/webp" data-preview="#coverPrev"><div id="coverPrev"></div>
        <small class="help">Landscape 1600×1000 px. JPG, PNG or WEBP up to 5 MB.</small>
        <div class="mt"><?= field('cover_alt', 'Image description (alt text)', $v('cover_alt'), ['placeholder' => 'What the image shows']) ?></div>
      </div>
    </div>
  </div>
</form>
<?php if ($p): ?>
  <form method="post" class="card mt"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
    <div class="split"><span class="muted">Deleting an article removes it from the store and the sitemap.</span><button class="btn btn-danger" data-confirm="Delete this article permanently?">Delete article</button></div></form>
<?php endif; ?>
<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var body = $('edBody'), src = $('edSrc'), field = $('bodyField'), form = $('postForm'), ed = $('ed');
  var SITE = <?= json_encode(parse_url($site, PHP_URL_HOST) . $base . 'blog/') ?>, HAS_COVER = <?= json_encode((bool) $v('cover')) ?>, CSRF = <?= json_encode(csrf_token()) ?>;
  var sourceMode = false, dirty = false;
  document.execCommand('defaultParagraphSeparator', false, 'p');

  function html() { return sourceMode ? src.value : body.innerHTML; }
  function sync() { field.value = html(); }

  /* ---- toolbar ---- */
  $('edBar').addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
  $('edBar').addEventListener('click', function (e) {
    var b = e.target.closest('button[data-cmd]');
    if (!b || sourceMode) return;
    body.focus(); document.execCommand(b.getAttribute('data-cmd'), false, null); changed();
  });
  $('edBlock').addEventListener('change', function () { if (sourceMode) return; body.focus(); document.execCommand('formatBlock', false, this.value); changed(); });
  function selectionText() { var s = window.getSelection(); return s && s.rangeCount ? s.toString() : ''; }
  function insert(h) { body.focus(); document.execCommand('insertHTML', false, h); changed(); }
  $('edLink').addEventListener('click', addLink);
  function addLink() {
    if (sourceMode) return;
    var url = window.prompt('Link address. Use a store path like /shop/leggings or a full https:// address:', '/shop');
    if (!url) return;
    url = url.trim();
    if (!/^(https?:\/\/|\/|mailto:|tel:)/i.test(url)) url = 'https://' + url;
    var ext = /^https?:\/\//i.test(url);
    if (selectionText()) { document.execCommand('createLink', false, url); if (ext) { var a = window.getSelection().anchorNode.parentElement.closest('a'); if (a) { a.target = '_blank'; a.rel = 'noopener'; } } changed(); }
    else insert('<a href="' + url.replace(/"/g, '&quot;') + '"' + (ext ? ' target="_blank" rel="noopener"' : '') + '>' + url + '</a>');
  }
  $('edProduct').addEventListener('click', function () {
    var slug = window.prompt('Product or category path on the store, e.g. /product/scrunch-butt-high-rise-leggings or /shop/leggings:', '/shop/');
    if (slug && slug.charAt(0) === '/') insert('<a href="' + slug + '">' + (selectionText() || 'Shop now') + '</a>');
  });
  $('edTable').addEventListener('click', function () { insert('<table><thead><tr><th>Heading</th><th>Heading</th></tr></thead><tbody><tr><td>Cell</td><td>Cell</td></tr><tr><td>Cell</td><td>Cell</td></tr></tbody></table><p></p>'); });
  $('edImg').addEventListener('click', function () { if (!sourceMode) $('edFile').click(); });
  $('edFile').addEventListener('change', function () {
    var f = this.files[0]; if (!f) return;
    var fd = new FormData(); fd.append('file', f); fd.append('_csrf', CSRF);
    var btn = $('edImg'); btn.disabled = true; btn.textContent = 'Uploading…';
    fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (!r.ok) { window.alert(r.error || 'Upload failed.'); return; }
      var alt = window.prompt('Describe the image for search engines and screen readers (alt text):', '') || '';
      insert('<figure><img src="' + r.url + '" alt="' + alt.replace(/"/g, '&quot;') + '"><figcaption>' + (alt || 'Caption') + '</figcaption></figure><p></p>');
    }).catch(function () { window.alert('Upload failed. Check the file size (max 5 MB).'); }).finally(function () { btn.disabled = false; btn.innerHTML = 'Image'; $('edFile').value = ''; });
  });
  $('edSrcBtn').addEventListener('click', function () {
    sourceMode = !sourceMode;
    if (sourceMode) { src.value = body.innerHTML.replace(/></g, '>\n<'); src.style.display = 'block'; body.style.display = 'none'; }
    else { body.innerHTML = src.value; src.style.display = 'none'; body.style.display = ''; }
    this.classList.toggle('on', sourceMode); changed();
  });
  $('edFull').addEventListener('click', function () { ed.classList.toggle('full'); this.classList.toggle('on'); });
  body.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); addLink(); } });

  /* ---- clean paste ---- */
  var KEEP = { P: 1, H2: 1, H3: 1, H4: 1, UL: 1, OL: 1, LI: 1, BLOCKQUOTE: 1, A: 1, STRONG: 1, B: 1, EM: 1, I: 1, U: 1, BR: 1, IMG: 1, TABLE: 1, THEAD: 1, TBODY: 1, TR: 1, TD: 1, TH: 1, FIGURE: 1, FIGCAPTION: 1, HR: 1 };
  function scrub(node) {
    Array.prototype.slice.call(node.childNodes).forEach(function (n) {
      if (n.nodeType === 8) { n.remove(); return; }
      if (n.nodeType !== 1) return;
      if (/^(SCRIPT|STYLE|META|LINK|TITLE|O:P)$/.test(n.tagName)) { n.remove(); return; }
      scrub(n);
      if (n.tagName === 'H1') { var h = document.createElement('h2'); h.innerHTML = n.innerHTML; n.replaceWith(h); return; }
      if (!KEEP[n.tagName]) { while (n.firstChild) n.parentNode.insertBefore(n.firstChild, n); n.remove(); return; }
      Array.prototype.slice.call(n.attributes).forEach(function (a) { if (!(n.tagName === 'A' && a.name === 'href') && !(n.tagName === 'IMG' && (a.name === 'src' || a.name === 'alt'))) n.removeAttribute(a.name); });
    });
  }
  body.addEventListener('paste', function (e) {
    var cd = e.clipboardData; if (!cd) return;
    var h = cd.getData('text/html'), t = cd.getData('text/plain');
    e.preventDefault();
    if (h) { var doc = new DOMParser().parseFromString(h, 'text/html'); scrub(doc.body); insert(doc.body.innerHTML); }
    else insert(t.split(/\n{2,}/).map(function (p) { return '<p>' + p.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/\n/g, '<br>') + '</p>'; }).join(''));
  });

  /* ---- live counters, previews and SEO checks ---- */
  function text() { var d = document.createElement('div'); d.innerHTML = html(); return (d.textContent || '').replace(/\s+/g, ' ').trim(); }
  function count(id, len, min, max) { var el = $(id); el.textContent = len + (max ? ' / ' + max : ''); el.className = 'count ' + (len === 0 ? '' : len >= min && len <= max ? 'good' : 'bad'); }
  function changed() {
    dirty = true; sync();
    var t = text(), words = t ? t.split(' ').length : 0, title = form.title.value.trim(), slug = (form.slug.value || title).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    var mt = form.meta_title.value.trim() || title, md = form.meta_description.value.trim() || form.excerpt.value.trim() || t.slice(0, 155), kw = form.focus_keyword.value.trim().toLowerCase();
    $('edStats').textContent = words + ' words · about ' + Math.max(1, Math.ceil(words / 200)) + ' min read';
    count('mtCount', mt.length, 30, 60); count('mdCount', md.length, 120, 160); count('exCount', form.excerpt.value.length, 60, 200);
    $('serpUrl').textContent = SITE + slug; $('serpTitle').textContent = (mt || 'Article title') + ' | SHE IGNITES'; $('serpDesc').textContent = md || 'The meta description appears here.'; $('socTitle').textContent = mt || 'Article title';
    var h = html(), imgs = (h.match(/<img\b/gi) || []).length, alts = (h.match(/<img\b[^>]*\balt="[^"]+"/gi) || []).length;
    var cover = HAS_COVER || ($('f_cover').files && $('f_cover').files.length > 0);
    var checks = [
      ['Focus keyword is set', !!kw, 'Pick the phrase people would search for.'],
      ['SEO title is 30–60 characters', mt.length >= 30 && mt.length <= 60, mt.length + ' characters now.'],
      ['Meta description is 120–160 characters', md.length >= 120 && md.length <= 160, md.length + ' characters now.'],
      ['Keyword appears in the title', !!kw && mt.toLowerCase().indexOf(kw) > -1, 'Use it once, near the start.'],
      ['Keyword appears in the first paragraph', !!kw && t.slice(0, 400).toLowerCase().indexOf(kw) > -1, 'Mention it early.'],
      ['Keyword appears in the URL', !!kw && slug.replace(/-/g, ' ').indexOf(kw.replace(/-/g, ' ')) > -1, 'Short, descriptive URLs rank better.'],
      ['Article has at least 300 words', words >= 300, words + ' words now.'],
      ['Uses section headings', /<h2\b/i.test(h), 'Break the article into sections.'],
      ['Links to a page on the store', /<a\b[^>]*href="\/(?!\/)/i.test(h), 'Link to a category or product.'],
      ['Has a cover image', !!cover, 'Used on the journal page and when shared.'],
      ['Images have descriptions', imgs === 0 ? (!cover || !!form.cover_alt.value.trim()) : alts >= imgs, 'Add alt text to every image.']
    ];
    var pass = checks.filter(function (c) { return c[1]; }).length, score = Math.round(pass / checks.length * 100), ring = $('seoRing');
    ring.style.setProperty('--p', score); ring.style.setProperty('--c', score >= 80 ? '#2f8f5b' : score >= 50 ? '#b8780d' : '#c0413f');
    $('seoScore').textContent = score; $('seoVerdict').textContent = score >= 80 ? 'Looking good.' : score >= 50 ? 'A few improvements left.' : 'Needs work before publishing.';
    $('seoChecks').innerHTML = checks.map(function (c) { return '<li class="' + (c[1] ? 'ok' : 'no') + '"><i>' + (c[1] ? '✓' : '!') + '</i><span>' + c[0] + (c[1] ? '' : '<small>' + c[2] + '</small>') + '</span></li>'; }).join('');
  }
  body.addEventListener('input', changed); src.addEventListener('input', changed); form.addEventListener('input', changed);
  form.addEventListener('submit', function () { sync(); dirty = false; });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  changed(); dirty = false;
})();
</script>
<?php
    layout_end();
    exit;
}

/* ------------------------------------------------------------------ List */
$where = ['1=1'];
$params = [];
$status = get('status');
if ($status === 'published') {
    $where[] = "status = 'published' AND published_at <= NOW()";
} elseif ($status === 'scheduled') {
    $where[] = "status = 'published' AND published_at > NOW()";
} elseif ($status === 'draft') {
    $where[] = "status = 'draft'";
}
if (($q = get('q')) !== '') {
    $where[] = '(title LIKE ? OR tags LIKE ? OR category LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$rows = db_all('SELECT * FROM blog_posts WHERE ' . implode(' AND ', $where) . ' ORDER BY COALESCE(published_at, created_at) DESC, id DESC', $params);
$counts = db_row("SELECT COUNT(*) AS total, SUM(status = 'published' AND published_at <= NOW()) AS live, SUM(status = 'draft') AS drafts, SUM(status = 'published' AND published_at > NOW()) AS scheduled, COALESCE(SUM(views),0) AS views FROM blog_posts");
$scores = [];
foreach ($rows as $r) {
    $scores[$r['id']] = blog_seo_checks($r)[0];
}
$avg = $scores ? (int) round(array_sum($scores) / count($scores)) : 0;

layout_start('Blog', 'blog.php', [
    'subtitle' => 'Journal articles for the storefront. Helpful articles bring search traffic and help shoppers choose.',
    'actions' => '<a class="btn" target="_blank" href="' . e($base) . 'blog">' . icon('external', 16) . ' View journal</a><a class="btn btn-primary" href="blog.php?new=1">' . icon('plus', 16) . ' New article</a>',
]); ?>
<div class="kpis">
  <?= kpi('Published', (string) (int) $counts['live'], (int) $counts['scheduled'] . ' scheduled', 'check') ?>
  <?= kpi('Drafts', (string) (int) $counts['drafts'], 'Not visible on the store', 'edit') ?>
  <?= kpi('Total reads', number_format((int) $counts['views']), 'Across all articles', 'eye') ?>
  <?= kpi('Average SEO score', $scores ? $avg . ' / 100' : '—', $avg >= 80 ? 'Well optimised' : 'Open an article to improve it', 'search') ?>
</div>
<div class="chips">
  <?php foreach (['' => ['All', (int) $counts['total']], 'published' => ['Published', (int) $counts['live']], 'scheduled' => ['Scheduled', (int) $counts['scheduled']], 'draft' => ['Drafts', (int) $counts['drafts']]] as $k => [$label, $n]): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="blog.php<?= $k ? '?status=' . $k : '' ?>"><?= $label ?> <b><?= $n ?></b></a>
  <?php endforeach; ?>
</div>
<form class="filters" method="get"><input type="hidden" name="status" value="<?= e($status) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search title, category or tag"><button class="btn btn-dark">Search</button></form>
<form method="post" class="card flush">
  <?= csrf_field() ?><input type="hidden" name="action" value="bulk">
  <div class="bulk"><label class="check"><input type="checkbox" data-check-all=".row-check"> Select all</label>
    <select name="bulk"><option value="">Bulk action…</option><option value="publish">Publish</option><option value="draft">Move to drafts</option><option value="feature">Mark featured</option><option value="unfeature">Remove featured</option><option value="delete">Delete</option></select>
    <button class="btn btn-sm" data-confirm="Apply this action to the selected articles?">Apply</button></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th style="width:36px"></th><th>Article</th><th>Category</th><th>Status</th><th class="c">SEO</th><th class="c">Reads</th><th>Date</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $live = $r['status'] === 'published' && $r['published_at'] && $r['published_at'] <= now();
        $sc = $scores[$r['id']]; ?>
      <tr>
        <td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
        <td><div class="cell-main"><?php if ($r['cover']): ?><img class="thumb" style="width:84px;height:54px" src="<?= e(upload_url($r['cover'])) ?>" alt="" loading="lazy"><?php else: ?><span class="thumb" style="width:84px;height:54px"></span><?php endif; ?>
          <div><a href="blog.php?edit=<?= (int) $r['id'] ?>"><b><?= e($r['title']) ?></b></a><?= $r['featured'] ? ' ' . badge('Featured', 'rose') : '' ?><small><?= e(mb_strimwidth((string) $r['excerpt'], 0, 96, '…')) ?></small></div></div></td>
        <td><?= e((string) ($r['category'] ?: '—')) ?><small><?= e((string) $r['tags']) ?></small></td>
        <td><?= $live ? badge('Published', 'green') : ($r['status'] === 'published' ? badge('Scheduled', 'blue') : badge('Draft', 'grey')) ?><?= $r['noindex'] ? '<small>noindex</small>' : '' ?></td>
        <td class="c"><?= badge((string) $sc, $sc >= 80 ? 'green' : ($sc >= 50 ? 'amber' : 'red')) ?></td>
        <td class="c"><?= number_format((int) $r['views']) ?></td>
        <td class="nowrap muted"><?= $r['published_at'] ? dt($r['published_at'], 'd M Y') : 'Not set' ?></td>
        <td><div class="actions"><a class="btn btn-sm" href="blog.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a><?php if ($live): ?><a class="btn btn-sm btn-ghost" target="_blank" href="<?= e($base) ?>blog/<?= e($r['slug']) ?>"><?= icon('external', 14) ?></a><?php endif; ?></div></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="c muted" style="padding:44px">No articles here. <a href="blog.php?new=1">Write one</a>.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</form>
<?php layout_end();
