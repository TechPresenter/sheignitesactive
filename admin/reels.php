<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

$tab = get('tab', 'reels');
$tabsList = ['reels' => 'Reels', 'design' => 'Design & text', 'analytics' => 'Analytics', 'comments' => 'Comments'];
if (!isset($tabsList[$tab])) {
    $tab = 'reels';
}
$uploadsDir = rtrim((string) cfg('uploads.dir'), '/\\');
/** Purchases only count while the order is paid (or COD) and not cancelled or returned. */
$validEvent = '(e.type <> "purchase" OR (o.status NOT IN ("cancelled", "returned") AND o.payment_status IN ("paid", "cod")))';

/* ------------------------------------------------------------------ Actions */
if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');
    $back = 'reels.php';
    if ($action === 'save') {
        $old = $id ? db_row('SELECT * FROM reels WHERE id = ?', [$id]) : null;
        $data = [
            'title' => mb_substr((string) post('title'), 0, 160) ?: 'Untitled reel',
            'caption' => mb_substr((string) post('caption'), 0, 500) ?: null,
            'active' => post('active') ? 1 : 0,
            'updated_at' => now(),
        ];
        $dur = max(0, min(900, (int) post('duration')));
        if ($dur) {
            $data['duration'] = $dur;
        }
        // Video: a file sent through the chunked uploader, or a direct link to an MP4 / WebM file
        $vp = (string) post('video_path');
        if ($vp !== '' && preg_match('#^reels/\d{8}-[a-f0-9]{12}\.(mp4|webm|mov)$#', $vp) && is_file("$uploadsDir/$vp")) {
            $data['video'] = $vp;
            $data['video_url'] = null;
            if ($old && $old['video'] && $old['video'] !== $vp) {
                Reels::deleteFile($old['video']);
            }
        } elseif (post('remove_video')) {
            Reels::deleteFile($old['video'] ?? null);
            $data['video'] = null;
        }
        $url = (string) post('video_url');
        if ($url !== '' && empty($data['video']) && (empty($old['video']) || post('remove_video'))) {
            if (preg_match('#^https://[^\s"<>]+\.(mp4|webm|mov)(\?[^\s"<>]*)?$#i', $url)) {
                $data['video_url'] = mb_substr($url, 0, 500);
            } else {
                flash('The video link must be an https:// address ending in .mp4 or .webm. It was not saved.', 'error');
            }
        } elseif ($url === '' && $old) {
            $data['video_url'] = null;
        }
        // Cover image: an uploaded picture wins, then a frame captured from the video in the browser
        try {
            if (($_FILES['poster']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $data['poster'] = store_upload($_FILES['poster'], 'reels');
            } elseif (preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', (string) ($_POST['poster_data'] ?? ''), $m)) {
                $bin = base64_decode($m[1], true);
                $info = $bin !== false && strlen($bin) < 3 * 1024 * 1024 ? @getimagesizefromstring($bin) : false;
                if ($info && $info[2] === IMAGETYPE_JPEG) {
                    if (!is_dir("$uploadsDir/reels")) {
                        mkdir("$uploadsDir/reels", 0775, true);
                    }
                    $name = 'reels/' . date('Ymd') . '-' . random_token(6) . '.jpg';
                    file_put_contents("$uploadsDir/$name", $bin);
                    $data['poster'] = $name;
                }
            } elseif (post('remove_poster')) {
                $data['poster'] = null;
            }
            if (array_key_exists('poster', $data) && $old && $old['poster'] && $old['poster'] !== $data['poster']) {
                Reels::deleteFile($old['poster']);
            }
        } catch (Throwable $e) {
            flash('Cover image: ' . $e->getMessage(), 'error');
        }
        if ($old) {
            db_update('reels', $data, 'id = ?', [$id]);
        } else {
            $data['sort'] = (int) db_val('SELECT COALESCE(MIN(sort), 0) - 10 FROM reels');
            $data['created_at'] = now();
            $id = db_insert('reels', $data);
        }
        // Linked products, in the order chosen (the first one is shown on the reel card)
        $pids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) post('product_ids')))))), 0, 12);
        dbq('DELETE FROM reel_products WHERE reel_id = ?', [$id]);
        foreach ($pids as $i => $pid) {
            if (db_val('SELECT 1 FROM products WHERE id = ?', [$pid])) {
                dbq('INSERT INTO reel_products (reel_id, product_id, sort) VALUES (?, ?, ?)', [$id, $pid, $i]);
            }
        }
        $row = db_row('SELECT video, video_url, poster FROM reels WHERE id = ?', [$id]);
        if (!$row['video'] && !$row['video_url'] && !$row['poster']) {
            db_update('reels', ['active' => 0], 'id = ?', [$id]);
            flash('Reel saved as hidden: add a video or a cover image to show it on the store.', 'error');
        } else {
            flash($pids ? 'Reel saved.' : 'Reel saved. Link at least one product so shoppers can buy from it.');
        }
        Reels::gc();
        audit($old ? 'reel_updated' : 'reel_created', 'reel', $id);
        $back = 'reels.php?edit=' . $id;
    } elseif ($action === 'delete' && $id) {
        if ($r = db_row('SELECT video, poster FROM reels WHERE id = ?', [$id])) {
            Reels::deleteFile($r['video']);
            Reels::deleteFile($r['poster']);
            foreach (['reel_products', 'reel_likes', 'reel_comments', 'reel_events'] as $t) {
                dbq("DELETE FROM $t WHERE reel_id = ?", [$id]);
            }
            dbq('DELETE FROM reels WHERE id = ?', [$id]);
            audit('reel_deleted', 'reel', $id);
            flash('Reel deleted.');
        }
    } elseif ($action === 'toggle' && $id) {
        dbq('UPDATE reels SET active = 1 - active WHERE id = ?', [$id]);
    } elseif ($action === 'move' && $id) {
        $ids = array_map('intval', array_column(db_all('SELECT id FROM reels ORDER BY sort, id DESC'), 'id'));
        $i = array_search($id, $ids, true);
        $j = $i === false ? false : $i + (post('dir') === 'up' ? -1 : 1);
        if ($j !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $k => $rid) {
                dbq('UPDATE reels SET sort = ? WHERE id = ?', [$k * 10, $rid]);
            }
        }
    } elseif ($action === 'remove_demo') {
        foreach (db_all('SELECT id, video, poster FROM reels WHERE is_demo = 1') as $r) {
            Reels::deleteFile($r['video']);
            Reels::deleteFile($r['poster']);
            foreach (['reel_products', 'reel_likes', 'reel_comments', 'reel_events'] as $t) {
                dbq("DELETE FROM $t WHERE reel_id = ?", [$r['id']]);
            }
            dbq('DELETE FROM reels WHERE id = ?', [$r['id']]);
        }
        flash('Sample reels removed.');
    } elseif ($action === 'design') {
        Settings::set('reels_design', json_encode(Reels::cleanDesign((array) ($_POST['d'] ?? [])), JSON_UNESCAPED_UNICODE));
        $rows = array_map(fn($s) => ['key' => $s['key'], 'enabled' => $s['key'] === 'reels' ? (bool) post('section_on') : $s['enabled']], Storefront::sections());
        Settings::set('home_sections', json_encode($rows));
        audit('reels_design_updated', 'settings');
        flash('Reels section saved.');
        $back = 'reels.php?tab=design';
    } elseif ($action === 'design_reset') {
        Settings::set('reels_design', '');
        flash('Reels design reset to the defaults.');
        $back = 'reels.php?tab=design';
    } elseif (in_array($action, ['comment_approve', 'comment_hide', 'comment_delete', 'comment_approve_all'], true)) {
        if ($action === 'comment_approve_all') {
            dbq('UPDATE reel_comments SET status = "approved" WHERE status = "pending"');
        } elseif ($action === 'comment_delete') {
            dbq('DELETE FROM reel_comments WHERE id = ?', [$id]);
        } else {
            dbq('UPDATE reel_comments SET status = ? WHERE id = ?', [$action === 'comment_approve' ? 'approved' : 'hidden', $id]);
        }
        $back = 'reels.php?tab=comments' . (get('status') !== '' ? '&status=' . urlencode(get('status')) : '');
    }
    redirect($back);
}

$design = Reels::design();
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$maxUploadMb = 200;
$pendingComments = (int) db_val('SELECT COUNT(*) FROM reel_comments WHERE status = "pending"');
$tabsList['comments'] .= $pendingComments ? ' <span class="badge badge-red">' . $pendingComments . '</span>' : '';
$editing = get('edit') !== '';

/* ------------------------------------------------------------------ Edit / new */
if ($editing):
    $r = get('edit') === 'new' ? null : db_row('SELECT * FROM reels WHERE id = ?', [(int) get('edit')]);
    $r ??= ['id' => 0, 'title' => '', 'caption' => '', 'video' => null, 'video_url' => null, 'poster' => null, 'duration' => null, 'active' => 1];
    $linked = $r['id'] ? array_map('intval', array_column(db_all('SELECT product_id FROM reel_products WHERE reel_id = ? ORDER BY sort', [$r['id']]), 'product_id')) : [];
    $products = db_all('SELECT p.id, p.name, p.price, p.mrp, p.active, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image FROM products p ORDER BY p.active DESC, p.name');
    $videoSrc = Reels::videoUrl($r);
    layout_start($r['id'] ? 'Edit reel' : 'New reel', 'reels.php', [
        'subtitle' => 'Upload a vertical video, pick a cover and link the products shown in it.',
        'actions' => '<a class="btn" href="reels.php">' . icon('x', 16) . ' Back to reels</a>',
    ]); ?>
<style>
.rp-phone{position:relative;width:250px;aspect-ratio:9/16;margin:0 auto;border-radius:22px;overflow:hidden;background:#111;box-shadow:0 18px 40px -18px rgba(0,0,0,.5)}
.rp-phone video,.rp-phone img.cover{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.rp-phone .empty{position:absolute;inset:0;display:grid;place-items:center;color:#9a9da6;font-size:12.5px;text-align:center;padding:20px}
.rp-mini{position:absolute;left:8px;right:8px;bottom:8px;display:flex;gap:8px;align-items:center;padding:7px;border-radius:12px;background:<?= e($design['product_card_bg']) ?>;color:<?= e($design['product_text_color']) ?>;box-shadow:0 4px 14px rgba(0,0,0,.25)}
.rp-mini img{width:38px;height:48px;object-fit:cover;border-radius:7px;background:#eee}
.rp-mini b{display:block;font-size:11.5px;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:110px}.rp-mini small{font-size:11px;font-weight:700;color:<?= e($design['accent']) ?>}
.rp-mini i{margin-left:auto;font-style:normal;font-size:10.5px;font-weight:700;padding:6px 10px;border-radius:999px;background:<?= e($design['button_bg']) ?>;color:<?= e($design['button_color']) ?>;white-space:nowrap}
.rp-drop{display:block;border:1.5px dashed var(--line);border-radius:14px;padding:22px;text-align:center;cursor:pointer;background:var(--bg)}
.rp-drop:hover{border-color:var(--rose)}.rp-drop input{display:none}.rp-drop strong{display:block;margin:6px 0 2px}
.rp-progress{height:6px;border-radius:99px;background:var(--line);overflow:hidden;margin-top:12px}.rp-progress i{display:block;height:100%;width:0;background:var(--rose);transition:width .2s}
.rp-list{max-height:300px;overflow:auto;border:1px solid var(--line);border-radius:12px}
.rp-item{display:flex;gap:10px;align-items:center;width:100%;padding:8px 12px;border:0;border-bottom:1px solid var(--line);background:none;text-align:left;cursor:pointer;font:inherit}
.rp-item:last-child{border-bottom:0}.rp-item:hover{background:var(--bg)}.rp-item.on{background:var(--rose-soft)}
.rp-item img,.rp-chosen img{width:34px;height:42px;object-fit:cover;border-radius:6px;background:#eee;flex:none}
.rp-item span{flex:1;min-width:0}.rp-item b{display:block;font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.rp-item small{color:var(--muted);font-size:12px}
.rp-item em{font-style:normal;font-size:11.5px;font-weight:600;color:var(--rose-dark)}
.rp-chosen{display:flex;gap:10px;align-items:center;padding:8px 10px;border:1px solid var(--line);border-radius:10px;margin-bottom:8px;background:#fff}
.rp-chosen span{flex:1;min-width:0}.rp-chosen b{display:block;font-size:13px}.rp-chosen small{color:var(--muted);font-size:12px}
</style>
<form method="post" enctype="multipart/form-data" id="reelForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
  <input type="hidden" name="video_path" value=""><input type="hidden" name="poster_data" value=""><input type="hidden" name="duration" value="<?= (int) $r['duration'] ?>">
  <input type="hidden" name="product_ids" value="<?= e(implode(',', $linked)) ?>">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card">
        <div class="card-head"><div><h3>Video</h3><p>Vertical 9:16 (1080 × 1920), MP4 with H.264 video plays everywhere. 10 to 60 seconds works best.</p></div></div>
        <label class="rp-drop"><input type="file" id="videoFile" accept="video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov">
          <?= icon('play', 30) ?><strong><?= $videoSrc ? 'Replace the video' : 'Choose a video file' ?></strong><small class="muted">MP4, WebM or MOV, up to <?= $maxUploadMb ?> MB. Large files upload in small parts, so slow connections are fine.</small></label>
        <div class="rp-progress" id="upWrap" hidden><i id="upBar"></i></div>
        <p class="muted" id="upStatus" style="font-size:12.5px;margin:8px 0 0"><?= $r['video'] ? 'Current file: ' . e(basename((string) $r['video'])) . ($r['duration'] ? ' · ' . (int) $r['duration'] . ' s' : '') : '' ?></p>
        <div class="form-grid mt" style="grid-template-columns:1fr">
          <?= field('video_url', 'Or paste a direct video link', (string) $r['video_url'], ['placeholder' => 'https://cdn.example.com/reel.mp4', 'help' => 'Only used when no file is uploaded. Must be an https link ending in .mp4 or .webm (not an Instagram or YouTube page).']) ?>
        </div>
        <?php if ($r['video']): ?><label class="check mt"><input type="checkbox" name="remove_video" value="1"> Remove the uploaded video</label><?php endif; ?>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Details</h3></div></div>
        <div class="form-grid" style="grid-template-columns:1fr">
          <?= field('title', 'Title', (string) $r['title'], ['placeholder' => 'Halter co-ord set in motion', 'help' => 'Shown in the viewer and used for search engines and screen readers.']) ?>
          <?= textarea_field('caption', 'Caption (optional)', (string) $r['caption'], ['rows' => 2, 'placeholder' => 'A line about the look, the fabric or the fit.']) ?>
        </div>
        <div class="mt"><?= toggle_field('active', 'Visible on the storefront', (bool) $r['active'], 'Hidden reels stay saved here with their statistics.') ?></div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Linked products</h3><p>Shoppers can buy these from the reel. The first one is shown on the reel card; the rest appear when the reel is opened.</p></div></div>
        <div id="prodChosen"></div>
        <input type="search" id="prodSearch" placeholder="Search products to link…" style="margin:6px 0 10px">
        <div class="rp-list" id="prodList">
          <?php foreach ($products as $p): $off = (float) $p['mrp'] > (float) $p['price'] ? round(100 - (float) $p['price'] / (float) $p['mrp'] * 100) : 0; ?>
            <button type="button" class="rp-item" data-id="<?= (int) $p['id'] ?>" data-name="<?= e($p['name']) ?>" data-price="<?= e(money($p['price'])) ?>" data-img="<?= e($p['image'] ? upload_url($p['image']) : '') ?>">
              <img src="<?= e($p['image'] ? upload_url($p['image']) : '') ?>" alt="" loading="lazy"><span><b><?= e($p['name']) ?></b><small><?= money($p['price']) ?><?= $off ? ' · ' . $off . '% off' : '' ?><?= $p['active'] ? '' : ' · hidden product' ?></small></span><em>Link</em></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3>Preview and cover</h3><p>The cover shows before the video plays.</p></div></div>
      <div class="rp-phone">
        <div class="empty" id="pvEmpty"<?= $videoSrc || $r['poster'] ? ' hidden' : '' ?>>Choose a video to see it here</div>
        <video id="pvVideo" playsinline muted loop controls preload="metadata"<?= $videoSrc ? ' src="' . e($videoSrc) . '"' : ' hidden' ?><?= $r['poster'] ? ' poster="' . e(upload_url($r['poster'])) . '"' : '' ?>></video>
        <img class="cover" id="pvPoster" alt=""<?= !$videoSrc && $r['poster'] ? ' src="' . e(upload_url($r['poster'])) . '"' : ' hidden' ?>>
        <div class="rp-mini" id="pvMini" hidden><img alt=""><span><b></b><small></small></span><i><?= e($design['button_text']) ?></i></div>
      </div>
      <div class="row mt" style="justify-content:center"><button type="button" class="btn btn-sm" id="useFrame"><?= icon('image', 14) ?> Use this frame as the cover</button></div>
      <p class="muted" id="coverNote" style="font-size:12.5px;text-align:center;margin:8px 0 0"><?= $r['poster'] ? 'A cover is saved. Pause the video on another moment and press the button to change it.' : 'A cover is taken from the video automatically.' ?></p>
      <label class="field mt"><span>Or upload a cover image</span><input type="file" name="poster" accept="image/jpeg,image/png,image/webp"><small class="help">JPG, PNG or WEBP, 1080 × 1920.</small></label>
      <?php if ($r['poster']): ?><label class="check"><input type="checkbox" name="remove_poster" value="1"> Remove the saved cover</label><?php endif; ?>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg" data-save><?= icon('check', 18) ?> <?= $r['id'] ? 'Save reel' : 'Create reel' ?></button><a class="btn btn-lg" href="reels.php">Cancel</a></div>
</form>
<script>
(function () {
  var f = document.getElementById('reelForm'), fileIn = document.getElementById('videoFile'), vid = document.getElementById('pvVideo'), img = document.getElementById('pvPoster');
  var bar = document.getElementById('upBar'), wrap = document.getElementById('upWrap'), status = document.getElementById('upStatus'), note = document.getElementById('coverNote');
  var CHUNK = 1024 * 1024, MAX = <?= $maxUploadMb ?> * 1024 * 1024, hasCover = <?= $r['poster'] ? 'true' : 'false' ?>, csrf = f.elements._csrf.value;
  function setBusy(b) { f.querySelectorAll('[data-save]').forEach(function (x) { x.disabled = b; }); }
  function hex(n) { var a = new Uint8Array(n); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }

  /* Cover: grab the frame currently shown in the preview player */
  function capture(auto) {
    if (!vid.videoWidth) { if (!auto) note.textContent = 'Choose or load a video first.'; return false; }
    var c = document.createElement('canvas'), w = Math.min(720, vid.videoWidth), d;
    c.width = w; c.height = Math.round(w * vid.videoHeight / vid.videoWidth);
    try { c.getContext('2d').drawImage(vid, 0, 0, c.width, c.height); d = c.toDataURL('image/jpeg', 0.82); }
    catch (e) { if (!auto) note.textContent = 'This video is hosted elsewhere, so a frame cannot be captured. Upload a cover image instead.'; return false; }
    f.elements.poster_data.value = d; vid.poster = d; hasCover = true;
    note.textContent = auto ? 'Cover taken from the video. Pause on another moment and press the button to change it.' : 'Cover updated. Save the reel to keep it.';
    return true;
  }
  document.getElementById('useFrame').addEventListener('click', function () { capture(false); });

  fileIn.addEventListener('change', function () {
    var file = fileIn.files[0];
    if (!file) return;
    if (file.size > MAX) { status.textContent = 'That file is larger than <?= $maxUploadMb ?> MB. Export a smaller version and try again.'; fileIn.value = ''; return; }
    document.getElementById('pvEmpty').hidden = true; img.hidden = true; vid.hidden = false;
    vid.src = URL.createObjectURL(file);
    vid.addEventListener('loadedmetadata', function once() {
      vid.removeEventListener('loadedmetadata', once);
      f.elements.duration.value = Math.round(vid.duration || 0);
      if (vid.videoWidth > vid.videoHeight) status.textContent = 'Heads up: this video is landscape. Reels look best in portrait (9:16); it will be cropped to fit.';
      vid.currentTime = Math.min(1, (vid.duration || 2) / 3);
    });
    vid.addEventListener('seeked', function once() { vid.removeEventListener('seeked', once); capture(true); });
    upload(file);
  });

  /* Upload in 1 MB parts so it works under any server upload limit */
  function upload(file) {
    var id = hex(8), total = Math.ceil(file.size / CHUNK), i = 0;
    setBusy(true); wrap.hidden = false; bar.style.width = '0';
    (function next() {
      var fd = new FormData();
      fd.append('_csrf', csrf); fd.append('upload_id', id); fd.append('index', i); fd.append('total', total); fd.append('offset', i * CHUNK); fd.append('name', file.name);
      fd.append('chunk', file.slice(i * CHUNK, (i + 1) * CHUNK), 'chunk');
      fetch('reel-upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (res) { return res.json().catch(function () { throw new Error('The server did not accept the upload (HTTP ' + res.status + ')'); }); })
        .then(function (j) {
          if (!j.ok) throw new Error(j.error || 'Upload failed');
          i++; var pct = Math.round(i / total * 100); bar.style.width = pct + '%';
          if (i < total) { status.textContent = 'Uploading… ' + pct + '%'; return next(); }
          f.elements.video_path.value = j.path;
          status.textContent = 'Video uploaded (' + (file.size / 1048576).toFixed(1) + ' MB). Save the reel to publish it.';
          setBusy(false);
        })
        .catch(function (e) { status.textContent = e.message + '. Choose the file again to retry.'; fileIn.value = ''; setBusy(false); });
    })();
  }

  /* Product picker */
  var sel = (f.elements.product_ids.value || '').split(',').filter(Boolean), list = document.getElementById('prodList'), chosen = document.getElementById('prodChosen'), mini = document.getElementById('pvMini');
  function rowOf(id) { return list.querySelector('[data-id="' + id + '"]'); }
  function paint() {
    sel = sel.filter(rowOf); f.elements.product_ids.value = sel.join(',');
    list.querySelectorAll('.rp-item').forEach(function (r) { var on = sel.indexOf(r.dataset.id) > -1; r.classList.toggle('on', on); r.querySelector('em').textContent = on ? 'Linked ✓' : 'Link'; });
    chosen.innerHTML = '';
    if (!sel.length) { var p = document.createElement('p'); p.className = 'note'; p.textContent = 'No product linked yet. Pick one or more from the list below.'; chosen.appendChild(p); }
    sel.forEach(function (id, i) {
      var r = rowOf(id), d = document.createElement('div'), im = document.createElement('img'), s = document.createElement('span'), b = document.createElement('b'), sm = document.createElement('small');
      d.className = 'rp-chosen'; im.src = r.dataset.img; im.alt = ''; b.textContent = r.dataset.name; sm.textContent = r.dataset.price + (i === 0 ? ' · shown on the reel card' : '');
      s.appendChild(b); s.appendChild(sm); d.appendChild(im); d.appendChild(s);
      [['↑', 'Move up', function () { if (i > 0) { sel.splice(i - 1, 0, sel.splice(i, 1)[0]); paint(); } }], ['×', 'Remove', function () { sel.splice(i, 1); paint(); }]].forEach(function (a) {
        var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'btn btn-sm btn-ghost'; btn.textContent = a[0]; btn.title = a[1]; btn.addEventListener('click', a[2]);
        if (a[0] !== '↑' || i > 0) d.appendChild(btn);
      });
      chosen.appendChild(d);
    });
    var first = sel.length ? rowOf(sel[0]) : null; mini.hidden = !first;
    if (first) { mini.querySelector('img').src = first.dataset.img; mini.querySelector('b').textContent = first.dataset.name; mini.querySelector('small').textContent = first.dataset.price; }
  }
  list.addEventListener('click', function (e) {
    var r = e.target.closest('.rp-item'); if (!r) return;
    var k = sel.indexOf(r.dataset.id);
    if (k > -1) sel.splice(k, 1); else if (sel.length < 12) sel.push(r.dataset.id);
    paint();
  });
  document.getElementById('prodSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    list.querySelectorAll('.rp-item').forEach(function (r) { r.hidden = q !== '' && r.dataset.name.toLowerCase().indexOf(q) < 0; });
  });
  paint();
})();
</script>
<?php
    layout_end();
    exit;
endif;

/* ------------------------------------------------------------------ Tabs */
layout_start('Shop by Reels', 'reels.php', [
    'subtitle' => 'Short vertical videos with products linked to them. Shoppers watch, tap and buy.',
    'actions' => ($tab === 'analytics' ? '' : '<a class="btn" target="_blank" href="' . e($base) . 'reels">' . icon('external', 16) . ' View on store</a> ') . '<a class="btn btn-primary" href="reels.php?edit=new">' . icon('plus', 16) . ' New reel</a>',
]);
echo tabs($tabsList, $tab);
$fmt = fn($n) => number_format((int) $n);

if ($tab === 'reels'):
    $reels = db_all('SELECT r.*, (SELECT COUNT(*) FROM reel_comments WHERE reel_id = r.id AND status <> "hidden") AS comment_count,
        (SELECT GROUP_CONCAT(p.name ORDER BY rp.sort SEPARATOR "||") FROM reel_products rp JOIN products p ON p.id = rp.product_id WHERE rp.reel_id = r.id) AS product_names
        FROM reels r ORDER BY r.sort, r.id DESC');
    $stats = [];
    foreach (db_all("SELECT e.reel_id, e.type, COUNT(*) AS n, COALESCE(SUM(e.amount), 0) AS amt FROM reel_events e LEFT JOIN orders o ON o.id = e.order_id WHERE $validEvent GROUP BY e.reel_id, e.type") as $s) {
        $stats[(int) $s['reel_id']][$s['type']] = $s;
    }
    $sectionOn = in_array('reels', Storefront::enabledSectionKeys(), true);
    $tot = fn(string $type, string $col = 'n') => array_sum(array_map(fn($x) => (float) ($x[$type][$col] ?? 0), $stats));
    $hasDemo = (bool) array_filter($reels, fn($x) => $x['is_demo']); ?>
<div class="kpis">
  <?= kpi('Live reels', $fmt(count(array_filter($reels, fn($x) => $x['active']))), count($reels) . ' in total · section ' . ($sectionOn ? 'shown on home' : 'hidden on home'), 'play') ?>
  <?= kpi('Views', $fmt($tot('view')), $fmt(array_sum(array_column($reels, 'likes'))) . ' likes', 'eye') ?>
  <?= kpi('Product clicks', $fmt($tot('click')), $tot('view') ? number_format($tot('click') / $tot('view') * 100, 1) . '% of views' : 'No views yet', 'tag') ?>
  <?= kpi('Added to bag', $fmt($tot('add_to_cart')), 'From a reel', 'cart') ?>
  <?= kpi('Purchases', $fmt($tot('purchase')), money($tot('purchase', 'amt')) . ' in sales', 'rupee') ?>
</div>
<?php if (!$sectionOn): ?><div class="note mb">The Reels section is switched off on the home page. Turn it on in <a href="reels.php?tab=design">Design &amp; text</a>.</div><?php endif; ?>
<?php if ($hasDemo): ?><form method="post" class="note mb row" style="justify-content:space-between" data-confirm="Remove the sample reels?"><?= csrf_field() ?><input type="hidden" name="action" value="remove_demo"><span>Sample reels made from your product photos are shown so you can see the section working. Replace them with your own videos.</span><button class="btn btn-sm">Remove sample reels</button></form><?php endif; ?>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Reel</th><th>Linked products</th><th class="r">Views</th><th class="r">Likes</th><th class="r">Comments</th><th class="r">Clicks</th><th class="r">Added to bag</th><th class="r">Purchases</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($reels as $i => $r): $st = $stats[(int) $r['id']] ?? []; $names = array_filter(explode('||', (string) $r['product_names'])); ?>
      <tr>
        <td><div class="row" style="flex-wrap:nowrap;gap:12px">
          <?php if ($r['poster']): ?><img src="<?= e(upload_url($r['poster'])) ?>" alt="" style="width:45px;height:80px;object-fit:cover;border-radius:8px;flex:none"><?php else: ?><span style="width:45px;height:80px;border-radius:8px;background:var(--grey-bg);display:grid;place-items:center;flex:none"><?= icon('play', 18) ?></span><?php endif; ?>
          <div><a href="reels.php?edit=<?= (int) $r['id'] ?>"><strong><?= e($r['title']) ?></strong></a><?= $r['is_demo'] ? ' ' . badge('Sample', 'blue') : '' ?><br>
            <small class="muted"><?= $r['video'] ? 'Uploaded video' : ($r['video_url'] ? 'Video link' : 'Cover only, no video') ?><?= $r['duration'] ? ' · ' . sprintf('%d:%02d', intdiv((int) $r['duration'], 60), (int) $r['duration'] % 60) : '' ?> · added <?= e(dt($r['created_at'], 'd M Y')) ?></small></div></div></td>
        <td><?php if ($names): ?><?= e($names[0]) ?><?= count($names) > 1 ? '<br><small class="muted">+ ' . (count($names) - 1) . ' more</small>' : '' ?><?php else: ?><span class="badge badge-amber">No product linked</span><?php endif; ?></td>
        <td class="r"><?= $fmt($st['view']['n'] ?? 0) ?></td>
        <td class="r"><?= $fmt($r['likes']) ?></td>
        <td class="r"><?= $fmt($r['comment_count']) ?></td>
        <td class="r"><?= $fmt($st['click']['n'] ?? 0) ?></td>
        <td class="r"><?= $fmt($st['add_to_cart']['n'] ?? 0) ?></td>
        <td class="r"><?= $fmt($st['purchase']['n'] ?? 0) ?><?= !empty($st['purchase']['n']) ? '<br><small class="muted">' . money($st['purchase']['amt']) . '</small>' : '' ?></td>
        <td><?= $r['active'] ? badge('Live', 'green') : badge('Hidden', 'grey') ?></td>
        <td><div class="actions">
          <a class="btn btn-sm" href="reels.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm"><?= $r['active'] ? 'Hide' : 'Show' ?></button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-ghost" name="dir" value="up" title="Move earlier"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('up', 14) ?></button><button class="btn btn-sm btn-ghost" name="dir" value="down" title="Move later"<?= $i === count($reels) - 1 ? ' disabled' : '' ?>><?= icon('down', 14) ?></button></form>
          <form method="post" data-confirm="Delete this reel, its video and its statistics?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-ghost" title="Delete"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$reels): ?><tr><td colspan="10" class="c muted" style="padding:44px 20px"><strong style="color:var(--ink)">No reels yet</strong><br>Upload your first vertical video and link the products shown in it.<br><a class="btn btn-primary mt" href="reels.php?edit=new"><?= icon('plus', 16) ?> New reel</a></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<?php elseif ($tab === 'design'):
    $d = $design;
    $sectionOn = in_array('reels', Storefront::enabledSectionKeys(), true);
    $n = fn(string $k) => 'd[' . $k . ']';
    $txt = fn(string $k, string $label, int $max, string $help = '') => '<label class="field"><span>' . e($label) . '</span><input type="text" name="' . $n($k) . '" value="' . e((string) $d[$k]) . '" maxlength="' . $max . '">' . ($help ? '<small class="help">' . $help . '</small>' : '') . '</label>';
    $color = fn(string $k, string $label) => '<label class="field"><span>' . e($label) . '</span><span class="row" style="flex-wrap:nowrap"><input type="color" name="' . $n($k) . '" value="' . e($d[$k]) . '"><code data-out="' . $n($k) . '">' . e($d[$k]) . '</code></span></label>';
    $range = fn(string $k, string $label, int $min, int $max, string $unit = 'px') => '<label class="field"><span>' . e($label) . ' <b class="count" data-out="' . $n($k) . '">' . (int) $d[$k] . ' ' . $unit . '</b></span><input type="range" name="' . $n($k) . '" min="' . $min . '" max="' . $max . '" value="' . (int) $d[$k] . '" data-unit="' . e($unit) . '" style="width:100%;height:36px"></label>';
    $sel = function (string $k, string $label, array $opts) use ($d, $n) {
        $h = '';
        foreach ($opts as $v => $t) {
            $h .= '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $d[$k] ? ' selected' : '') . '>' . e($t) . '</option>';
        }
        return '<label class="field"><span>' . e($label) . '</span><select name="' . $n($k) . '">' . $h . '</select></label>';
    };
    $chk = fn(string $k, string $label) => '<label class="check" style="margin:0 16px 8px 0"><input type="hidden" name="' . $n($k) . '" value="0"><input type="checkbox" name="' . $n($k) . '" value="1"' . ($d[$k] ? ' checked' : '') . '> ' . e($label) . '</label>';
    $sample = db_all('SELECT r.poster, (SELECT p.name FROM reel_products rp JOIN products p ON p.id = rp.product_id WHERE rp.reel_id = r.id ORDER BY rp.sort LIMIT 1) AS pname, (SELECT p.price FROM reel_products rp JOIN products p ON p.id = rp.product_id WHERE rp.reel_id = r.id ORDER BY rp.sort LIMIT 1) AS price FROM reels r WHERE r.poster IS NOT NULL ORDER BY r.sort, r.id DESC LIMIT 3');
    while (count($sample) < 3) {
        $sample[] = ['poster' => null, 'pname' => 'Product name', 'price' => 1499];
    } ?>
<style>
.rd-stage{border:1px solid var(--line);border-radius:14px;padding:20px 16px;background:linear-gradient(180deg,var(--bg-from),var(--bg-to));overflow:hidden}
.rd-eyebrow{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:700;padding:4px 10px;border-radius:999px;color:var(--accent);background:color-mix(in srgb,var(--accent) 12%,#fff)}
.rd-h{font-size:calc(var(--h-size) * .55);font-weight:800;line-height:1.1;margin:8px 0 4px;color:var(--h-color);letter-spacing:-.02em}.rd-h em{font-style:normal;color:var(--accent)}
.rd-sub{font-size:12.5px;color:var(--t-color);margin:0 0 12px}
.rd-steps{display:flex;gap:14px;margin-bottom:14px}.rd-steps div{display:flex;align-items:center;gap:6px;font-size:11.5px;font-weight:600;color:var(--h-color)}
.rd-steps i{width:26px;height:26px;border-radius:50%;display:grid;place-items:center;color:var(--accent);background:color-mix(in srgb,var(--accent) 12%,#fff)}.rd-steps svg{width:14px;height:14px}
.rd-cards{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
.rd-card{position:relative;aspect-ratio:9/16;border-radius:var(--radius);overflow:hidden;background:#2b2d33 center/cover}
.rd-card::after{content:"";position:absolute;inset:0;background:linear-gradient(rgba(0,0,0,.35),transparent 30%,transparent 55%,rgba(0,0,0,.55))}
.rd-top{position:absolute;z-index:1;left:7px;top:7px;font-size:9.5px;font-weight:600;color:#fff;background:rgba(0,0,0,.4);padding:2px 6px;border-radius:99px}
.rd-side{position:absolute;z-index:1;right:6px;bottom:62px;display:flex;flex-direction:column;gap:7px;color:#fff;font-size:8.5px;text-align:center}.rd-side svg{width:15px;height:15px;display:block;margin:0 auto}
.rd-mini{position:absolute;z-index:1;left:5px;right:5px;bottom:5px;padding:5px;border-radius:9px;background:var(--pc-bg);color:var(--pc-color)}
.rd-mini b{display:block;font-size:9.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.rd-mini small{font-size:9.5px;font-weight:700;color:var(--accent)}.rd-mini s{font-size:8.5px;color:#8a8d96;font-weight:400;margin-left:3px}
.rd-buy{display:block;margin-top:4px;text-align:center;font-size:9.5px;font-weight:700;padding:4px 0;background:var(--btn-bg);color:var(--btn-color);border-radius:var(--btn-radius)}
.rd-explore{display:table;margin:14px auto 0;font-size:11.5px;font-weight:700;padding:7px 18px;border-radius:999px;border:1.5px solid var(--accent);color:var(--accent)}
</style>
<form method="post" id="rdForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="design">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card">
        <?= toggle_field('section_on', 'Show the Reels section on the home page', $sectionOn, 'The section appears after Best sellers. Change its position in Customize → Home sections. The /reels page always works.') ?>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Heading and text</h3><p>Leave a field empty to hide it.</p></div></div>
        <div class="form-grid c3">
          <?= $txt('eyebrow', 'Small label', 40) ?>
          <?= $txt('heading', 'Heading', 60) ?>
          <?= $txt('heading_accent', 'Highlighted word', 40, 'Shown in the accent colour.') ?>
        </div>
        <div class="form-grid mt" style="grid-template-columns:1fr"><?= $txt('subheading', 'Line under the heading', 200) ?></div>
        <p style="margin:16px 0 8px;font-size:12.5px;font-weight:600;color:var(--ink-2)">Steps beside the heading</p>
        <?= $chk('show_steps', 'Show the steps (desktop)') ?>
        <div class="form-grid c3 mt">
          <?php for ($i = 0; $i < 3; $i++): $s = $d['steps'][$i] ?? ['icon' => 'play', 'label' => '']; ?>
            <label class="field"><span>Step <?= $i + 1 ?></span><span class="row" style="flex-wrap:nowrap"><select name="d[steps][<?= $i ?>][icon]" style="width:120px"><?php foreach (Reels::ICONS as $k => $t): ?><option value="<?= e($k) ?>"<?= $k === $s['icon'] ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select><input type="text" name="d[steps][<?= $i ?>][label]" value="<?= e($s['label']) ?>" maxlength="30" placeholder="Leave empty to remove"></span></label>
          <?php endfor; ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Colours and layout</h3></div></div>
        <div class="form-grid c3">
          <?= $color('bg_from', 'Background (top)') ?>
          <?= $color('bg_to', 'Background (bottom)') ?>
          <?= $color('accent', 'Accent colour') ?>
          <?= $color('heading_color', 'Heading colour') ?>
          <?= $color('text_color', 'Text colour') ?>
          <?= $range('heading_size', 'Heading size', 24, 72) ?>
          <?= $range('card_radius', 'Reel corner roundness', 0, 36) ?>
          <?= $sel('cards_desktop', 'Reels in a row (desktop)', [3 => '3', 4 => '4', 5 => '5', 6 => '6']) ?>
          <?= $range('home_limit', 'Reels on the home page', 3, 24, 'reels') ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Playback and social</h3></div></div>
        <div class="form-grid c3">
          <?= $sel('autoplay', 'Videos play', ['hover' => 'On hover (tap on phones)', 'inview' => 'Automatically when on screen', 'click' => 'Only when the play button is pressed']) ?>
          <?= $sel('comments', 'Comments', ['approve' => 'On — shown after you approve them', 'open' => 'On — shown immediately', 'off' => 'Off']) ?>
        </div>
        <div class="mt">
          <?= $chk('muted', 'Start without sound') ?><?= $chk('show_duration', 'Video length') ?><?= $chk('show_likes', 'Like button') ?><?= $chk('show_comments', 'Comment button') ?><?= $chk('show_share', 'Share button') ?><?= $chk('show_views', 'View count') ?>
        </div>
        <p class="muted" style="font-size:12.5px;margin:6px 0 0">Counts are real: a count is hidden until it is above zero.</p>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Product card and buttons</h3></div></div>
        <div class="form-grid c3">
          <?= $txt('button_text', 'Buy button text', 20) ?>
          <?= $sel('button_shape', 'Button shape', ['pill' => 'Pill', 'rounded' => 'Rounded', 'square' => 'Square']) ?>
          <?= $color('button_bg', 'Button colour') ?>
          <?= $color('button_color', 'Button text colour') ?>
          <?= $color('product_card_bg', 'Product card background') ?>
          <?= $color('product_text_color', 'Product name colour') ?>
        </div>
        <div class="mt"><?= $chk('show_mrp', 'Show the struck MRP') ?><?= $chk('show_discount', 'Show the % off tag') ?></div>
        <p style="margin:16px 0 8px;font-size:12.5px;font-weight:600;color:var(--ink-2)">Button under the reels</p>
        <?= $chk('show_explore', 'Show the button') ?>
        <div class="form-grid c3 mt">
          <?= $txt('explore_text', 'Button text', 40) ?>
          <?= $txt('explore_link', 'Button link', 200, 'A path on the store such as /reels or /shop.') ?>
        </div>
      </div>
    </div>
    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3>Live preview</h3><p>A small version of the home page section.</p></div></div>
      <div class="rd-stage" id="rdStage">
        <span class="rd-eyebrow" id="rdEyebrow"></span>
        <div class="rd-h"><span id="rdHeading"></span> <em id="rdAccent"></em></div>
        <p class="rd-sub" id="rdSub"></p>
        <div class="rd-steps" id="rdSteps"></div>
        <div class="rd-cards">
          <?php foreach ($sample as $s): ?>
            <div class="rd-card"<?= $s['poster'] ? ' style="background-image:url(\'' . e(upload_url($s['poster'])) . '\')"' : '' ?>>
              <span class="rd-top" data-part="show_duration">0:18</span>
              <div class="rd-side">
                <span data-part="show_likes"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z"/></svg></span>
                <span data-part="show_comments"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5h16v11H9l-5 4V5z"/></svg></span>
                <span data-part="show_share"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12l16-7-6 16-3-7-7-2z"/></svg></span>
                <span data-part="show_views"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></span>
              </div>
              <div class="rd-mini"><b><?= e((string) ($s['pname'] ?: 'Product name')) ?></b><small><?= money($s['price'] ?: 1499) ?><s data-part="show_mrp"><?= money(((float) ($s['price'] ?: 1499)) * 1.3) ?></s></small><span class="rd-buy"></span></div>
            </div>
          <?php endforeach; ?>
        </div>
        <span class="rd-explore" id="rdExplore"></span>
      </div>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save section</button><button class="btn btn-lg" name="action" value="design_reset" formnovalidate data-confirm="Reset the Reels section design and text to the defaults?">Reset to defaults</button></div>
</form>
<script>
(function () {
  var f = document.getElementById('rdForm'), st = document.getElementById('rdStage');
  var ICON = { play: '<path d="M8 5v14l11-7z"/>', bag: '<path d="M6 8h12l1 12H5L6 8z"/><path d="M9 8V6a3 3 0 016 0v2"/>', bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>', heart: '<path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z"/>', truck: '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>', star: '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.200 9.500l6.100-.9z"/>', tag: '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="8" cy="8" r="1.5"/>', spark: '<path d="M12 3v6M12 15v6M3 12h6M15 12h6"/>' };
  function v(k) { var el = f.elements['d[' + k + ']']; if (!el) return ''; if (el.length && !el.tagName) { for (var i = el.length - 1; i >= 0; i--) { if (el[i].type !== 'checkbox' || el[i].checked) return el[i].value; } return '0'; } return el.value; }
  function paint() {
    var s = st.style;
    s.setProperty('--bg-from', v('bg_from')); s.setProperty('--bg-to', v('bg_to')); s.setProperty('--accent', v('accent')); s.setProperty('--h-color', v('heading_color')); s.setProperty('--t-color', v('text_color'));
    s.setProperty('--h-size', v('heading_size') + 'px'); s.setProperty('--radius', Math.round(v('card_radius') * 0.6) + 'px'); s.setProperty('--pc-bg', v('product_card_bg')); s.setProperty('--pc-color', v('product_text_color'));
    s.setProperty('--btn-bg', v('button_bg')); s.setProperty('--btn-color', v('button_color')); s.setProperty('--btn-radius', { pill: '999px', rounded: '6px', square: '1px' }[v('button_shape')]);
    var eb = document.getElementById('rdEyebrow'); eb.textContent = v('eyebrow'); eb.style.display = v('eyebrow') ? '' : 'none';
    document.getElementById('rdHeading').textContent = v('heading'); document.getElementById('rdAccent').textContent = v('heading_accent'); document.getElementById('rdSub').textContent = v('subheading');
    var steps = document.getElementById('rdSteps'); steps.innerHTML = ''; steps.style.display = v('show_steps') === '1' ? '' : 'none';
    for (var i = 0; i < 3; i++) { var lab = f.elements['d[steps][' + i + '][label]'].value.trim(); if (!lab) continue; var d = document.createElement('div'); d.innerHTML = '<i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">' + ICON[f.elements['d[steps][' + i + '][icon]'].value] + '</svg></i>'; d.appendChild(document.createTextNode(lab)); steps.appendChild(d); }
    st.querySelectorAll('[data-part]').forEach(function (p) { p.style.display = v(p.getAttribute('data-part')) === '1' ? '' : 'none'; });
    st.querySelectorAll('.rd-buy').forEach(function (b) { b.textContent = v('button_text') || 'Buy Now'; });
    var ex = document.getElementById('rdExplore'); ex.textContent = (v('explore_text') || 'Explore More Reels') + '  ›'; ex.style.display = v('show_explore') === '1' ? 'table' : 'none';
    f.querySelectorAll('[data-out]').forEach(function (o) { var el = f.elements[o.getAttribute('data-out')]; if (el && el.value !== undefined) o.textContent = el.value + (el.getAttribute('data-unit') ? ' ' + el.getAttribute('data-unit') : ''); });
  }
  f.addEventListener('input', paint); f.addEventListener('change', paint); paint();
})();
</script>

<?php elseif ($tab === 'analytics'):
    [$from, $to, $days] = date_range(30);
    $range = [$from . ' 00:00:00', $to . ' 23:59:59'];
    $daily = [];
    foreach (db_all("SELECT DATE(e.created_at) AS d, e.type, COUNT(*) AS n FROM reel_events e LEFT JOIN orders o ON o.id = e.order_id WHERE e.created_at BETWEEN ? AND ? AND $validEvent GROUP BY d, e.type", $range) as $row) {
        $daily[$row['d']][$row['type']] = (int) $row['n'];
    }
    $labels = [];
    $series = ['view' => [], 'click' => [], 'add_to_cart' => [], 'purchase' => []];
    for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
        $day = date('Y-m-d', $t);
        $labels[] = date('d M', $t);
        foreach ($series as $k => $_) {
            $series[$k][] = $daily[$day][$k] ?? 0;
        }
    }
    $sum = fn(string $k) => array_sum($series[$k]);
    $viewers = (int) db_val('SELECT COUNT(DISTINCT visitor) FROM reel_events WHERE type = "view" AND created_at BETWEEN ? AND ?', $range);
    $shares = (int) db_val('SELECT COUNT(*) FROM reel_events WHERE type = "share" AND created_at BETWEEN ? AND ?', $range);
    $revenue = (float) db_val("SELECT COALESCE(SUM(e.amount), 0) FROM reel_events e LEFT JOIN orders o ON o.id = e.order_id WHERE e.type = 'purchase' AND e.created_at BETWEEN ? AND ? AND $validEvent", $range);
    $orders = (int) db_val("SELECT COUNT(DISTINCT e.order_id) FROM reel_events e LEFT JOIN orders o ON o.id = e.order_id WHERE e.type = 'purchase' AND e.created_at BETWEEN ? AND ? AND $validEvent", $range);
    $perReel = db_all("SELECT r.id, r.title, r.poster, r.active,
          SUM(e.type = 'view') AS views, SUM(e.type = 'click') AS clicks, SUM(e.type = 'add_to_cart') AS carts, SUM(e.type = 'purchase') AS purchases, SUM(e.type = 'share') AS shares,
          COALESCE(SUM(IF(e.type = 'purchase', e.amount, 0)), 0) AS revenue
        FROM reels r LEFT JOIN reel_events e ON e.reel_id = r.id AND e.created_at BETWEEN ? AND ? LEFT JOIN orders o ON o.id = e.order_id
        WHERE e.id IS NULL OR $validEvent GROUP BY r.id ORDER BY views DESC, r.sort", $range);
    $perProduct = db_all("SELECT p.id, p.name, SUM(e.type = 'click') AS clicks, SUM(e.type = 'add_to_cart') AS carts, SUM(e.type = 'purchase') AS purchases, COALESCE(SUM(IF(e.type = 'purchase', e.amount, 0)), 0) AS revenue
        FROM reel_events e JOIN products p ON p.id = e.product_id LEFT JOIN orders o ON o.id = e.order_id
        WHERE e.created_at BETWEEN ? AND ? AND $validEvent GROUP BY p.id ORDER BY revenue DESC, carts DESC, clicks DESC LIMIT 10", $range);
    $pct = fn($a, $b) => $b > 0 ? number_format($a / $b * 100, 1) . '%' : '—';
    echo '<div class="row mb" style="justify-content:flex-end">' . range_picker($from, $to) . '</div>'; ?>
<div class="kpis">
  <?= kpi('Views', $fmt($sum('view')), $fmt($viewers) . ' viewers', 'eye', null, $series['view']) ?>
  <?= kpi('Product clicks', $fmt($sum('click')), $pct($sum('click'), $sum('view')) . ' of views', 'tag', null, $series['click']) ?>
  <?= kpi('Added to bag', $fmt($sum('add_to_cart')), $pct($sum('add_to_cart'), $sum('view')) . ' of views', 'cart', null, $series['add_to_cart']) ?>
  <?= kpi('Purchases', $fmt($sum('purchase')), $orders . ' orders · ' . $pct($sum('purchase'), $sum('add_to_cart')) . ' of adds', 'bag', null, $series['purchase']) ?>
  <?= kpi('Sales from reels', money($revenue), $fmt($shares) . ' shares', 'rupee') ?>
</div>
<div class="card mb">
  <div class="card-head"><div><h3>Views and clicks</h3><p><?= e(dt($from, 'd M Y')) ?> to <?= e(dt($to, 'd M Y')) ?></p></div></div>
  <?= chart('line', $labels, [['name' => 'Views', 'data' => $series['view'], 'color' => '#ca2329', 'money' => false], ['name' => 'Product clicks', 'data' => $series['click'], 'color' => '#182643', 'money' => false]], 260) ?>
  <?= chart('bar', $labels, [['name' => 'Added to bag', 'data' => $series['add_to_cart'], 'color' => '#e0a63c', 'money' => false]], 110) ?>
</div>
<div class="card flush mb">
  <div class="card-head" style="padding-bottom:14px"><div><h3>By reel</h3><p>Watch → click → add to bag → purchase, for the selected dates.</p></div></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Reel</th><th class="r">Views</th><th class="r">Clicks</th><th class="r">Click rate</th><th class="r">Added to bag</th><th class="r">Purchases</th><th class="r">Sales</th><th class="r">Shares</th></tr></thead>
    <tbody>
    <?php foreach ($perReel as $r): ?>
      <tr><td><a href="reels.php?edit=<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a><?= $r['active'] ? '' : ' ' . badge('Hidden', 'grey') ?></td>
        <td class="r"><?= $fmt($r['views']) ?></td><td class="r"><?= $fmt($r['clicks']) ?></td><td class="r"><?= $pct((int) $r['clicks'], (int) $r['views']) ?></td>
        <td class="r"><?= $fmt($r['carts']) ?></td><td class="r"><?= $fmt($r['purchases']) ?></td><td class="r"><?= money($r['revenue']) ?></td><td class="r"><?= $fmt($r['shares']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$perReel): ?><tr><td colspan="8" class="c muted" style="padding:30px">No reels yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<div class="card flush">
  <div class="card-head" style="padding-bottom:14px"><div><h3>Products sold through reels</h3><p>A purchase counts when the product was added to the bag from a reel and ordered within <?= Reels::ATTRIBUTION_DAYS ?> days. Cancelled, returned and unpaid orders are left out.</p></div></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Product</th><th class="r">Clicks</th><th class="r">Added to bag</th><th class="r">Purchases</th><th class="r">Sales</th></tr></thead>
    <tbody>
    <?php foreach ($perProduct as $p): ?>
      <tr><td><a href="product.php?id=<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td><td class="r"><?= $fmt($p['clicks']) ?></td><td class="r"><?= $fmt($p['carts']) ?></td><td class="r"><?= $fmt($p['purchases']) ?></td><td class="r"><?= money($p['revenue']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$perProduct): ?><tr><td colspan="5" class="c muted" style="padding:30px">No product activity from reels in these dates.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<?php else:
    $status = in_array(get('status'), ['pending', 'approved', 'hidden', 'all'], true) ? get('status') : ($pendingComments ? 'pending' : 'all');
    $per = 30;
    $where = $status === 'all' ? '1' : 'c.status = ' . db()->quote($status);
    $total = (int) db_val("SELECT COUNT(*) FROM reel_comments c WHERE $where");
    $rows = db_all("SELECT c.*, r.title AS reel_title FROM reel_comments c LEFT JOIN reels r ON r.id = c.reel_id WHERE $where ORDER BY c.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per));
    $counts = array_column(db_all('SELECT status, COUNT(*) AS n FROM reel_comments GROUP BY status'), 'n', 'status'); ?>
<div class="row mb" style="justify-content:space-between">
  <div class="row">
    <?php foreach (['pending' => 'Waiting for approval', 'approved' => 'Approved', 'hidden' => 'Hidden', 'all' => 'All'] as $k => $label): ?>
      <a class="chip<?= $status === $k ? ' on' : '' ?>" href="reels.php?tab=comments&amp;status=<?= $k ?>"><?= $label ?> (<?= $k === 'all' ? array_sum($counts) : (int) ($counts[$k] ?? 0) ?>)</a>
    <?php endforeach; ?>
  </div>
  <?php if ($pendingComments): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="comment_approve_all"><button class="btn btn-sm"><?= icon('check', 14) ?> Approve all waiting</button></form><?php endif; ?>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Comment</th><th>Reel</th><th>From</th><th>When</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr><td style="max-width:420px;white-space:normal"><?= e($c['body']) ?></td><td><?= $c['reel_title'] ? '<a href="reels.php?edit=' . (int) $c['reel_id'] . '">' . e($c['reel_title']) . '</a>' : '<span class="muted">Deleted reel</span>' ?></td>
        <td><?= e($c['name']) ?><?= $c['customer_id'] ? '<br><a href="customer.php?id=' . (int) $c['customer_id'] . '"><small>Customer</small></a>' : '<br><small class="muted">Guest</small>' ?></td>
        <td class="nowrap"><?= e(ago($c['created_at'])) ?></td><td><?= badge(ucfirst($c['status']), ['pending' => 'amber', 'approved' => 'green', 'hidden' => 'grey'][$c['status']]) ?></td>
        <td><div class="actions">
          <?php foreach ([['comment_approve', 'Approve', $c['status'] !== 'approved'], ['comment_hide', 'Hide', $c['status'] !== 'hidden']] as [$act, $label, $show]): if ($show): ?>
            <form method="post" action="reels.php?tab=comments&amp;status=<?= e($status) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm"><?= $label ?></button></form>
          <?php endif; endforeach; ?>
          <form method="post" action="reels.php?tab=comments&amp;status=<?= e($status) ?>" data-confirm="Delete this comment?"><?= csrf_field() ?><input type="hidden" name="action" value="comment_delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-ghost"><?= icon('trash', 14) ?></button></form>
        </div></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="c muted" style="padding:40px 20px">No comments here. <?= $design['comments'] === 'off' ? 'Comments are switched off in Design &amp; text.' : 'New comments from shoppers appear in this list.' ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?= pagination($total, $per) ?>
<?php endif;
layout_end();
