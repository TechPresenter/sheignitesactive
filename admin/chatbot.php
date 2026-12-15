<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
$me = require_admin('storefront');

$tab = get('tab', 'design');
$tabsList = ['design' => 'Design', 'behaviour' => 'Behaviour', 'knowledge' => 'FAQs & answers', 'analytics' => 'Analytics', 'conversations' => 'Conversations'];
if (!isset($tabsList[$tab])) {
    $tab = 'design';
}
$hex = fn(string $v, string $d): string => preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $d;

/* ------------------------------------------------------------------ Actions */
if (is_post()) {
    $action = (string) post('action');
    if ($action === 'design') {
        Settings::set('chat_position', post('chat_position') === 'right' ? 'right' : 'left');
        Settings::set('chat_color', $hex((string) post('chat_color'), '#ca2329'));
        Settings::set('chat_color_dark', $hex((string) post('chat_color_dark'), '#a81f21'));
        Settings::set('chat_launcher', post('chat_launcher') === 'icon' ? 'icon' : 'pill');
        Settings::set('chat_launcher_icon', in_array(post('chat_launcher_icon'), ['chat', 'spark', 'bag'], true) ? (string) post('chat_launcher_icon') : 'chat');
        Settings::set('chat_launcher_label', mb_substr((string) post('chat_launcher_label'), 0, 30) ?: 'Chat with us');
        Settings::set('chat_name', mb_substr((string) post('chat_name'), 0, 40) ?: 'Ignite Assistant');
        Settings::set('chat_subtitle', mb_substr((string) post('chat_subtitle'), 0, 60));
        Settings::set('chat_radius', (string) max(0, min(28, (int) post('chat_radius'))));
        Settings::set('chat_typing_speed', (string) max(0, min(80, (int) post('chat_typing_speed'))));
        Settings::set('chat_sound', isset($_POST['chat_sound']) ? '1' : '0');
        Settings::set('chat_show_mobile', isset($_POST['chat_show_mobile']) ? '1' : '0');
        if (!empty($_FILES['chat_avatar']['name'])) {
            try {
                Settings::set('chat_avatar', store_upload($_FILES['chat_avatar'], 'brand'));
            } catch (Throwable $e) {
                flash(e($e->getMessage()), 'error');
            }
        }
        if (isset($_POST['remove_avatar'])) {
            Settings::set('chat_avatar', '');
        }
        audit('chat_design_updated', 'settings');
        flash('Chat design saved. Reload the storefront to see it.');
    } elseif ($action === 'behaviour') {
        Settings::set('chat_enabled', isset($_POST['chat_enabled']) ? '1' : '0');
        Settings::set('chat_greeting', mb_substr((string) post('chat_greeting'), 0, 300));
        Settings::set('chat_suggestions', mb_substr((string) ($_POST['chat_suggestions'] ?? ''), 0, 600));
        Settings::set('chat_nudge', mb_substr((string) post('chat_nudge'), 0, 90));
        Settings::set('chat_auto_open', (string) max(0, min(600, (int) post('chat_auto_open'))));
        Settings::set('chat_hide_on', mb_substr((string) post('chat_hide_on'), 0, 200));
        Settings::set('chat_persona', mb_substr((string) ($_POST['chat_persona'] ?? ''), 0, 2000));
        Settings::set('openai_model', mb_substr((string) post('openai_model'), 0, 60) ?: 'gpt-4o-mini');
        audit('chat_behaviour_updated', 'settings');
        flash('Assistant behaviour saved.');
    } elseif ($action === 'faq_save') {
        $q = mb_substr((string) post('question'), 0, 255);
        $kw = mb_substr(mb_strtolower((string) post('keywords')), 0, 255);
        $ans = (string) ($_POST['answer'] ?? '');
        if ($kw === '') {
            $kw = implode(', ', array_slice(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($q)), fn($w) => strlen($w) > 3), 0, 4));
        }
        if ($q === '' || $kw === '' || trim($ans) === '') {
            flash('An answer needs a question and the answer text.', 'error');
        } else {
            $data = ['question' => $q, 'keywords' => $kw, 'answer' => trim($ans), 'active' => isset($_POST['active']) ? 1 : 0, 'show_public' => isset($_POST['show_public']) ? 1 : 0,
                'category' => mb_substr((string) post('category'), 0, 60) ?: 'General', 'sort' => (int) post('sort'), 'updated_at' => now()];
            (int) post('id') ? db_update('chat_faqs', $data, 'id = ?', [(int) post('id')]) : db_insert('chat_faqs', $data);
            audit('chat_answer_saved', 'chat_faq', (int) post('id'));
            flash('Custom answer saved.');
        }
    } elseif ($action === 'faq_delete') {
        dbq('DELETE FROM chat_faqs WHERE id = ?', [(int) post('id')]);
        flash('Custom answer deleted.');
    } elseif ($action === 'clear_old') {
        $n = dbq('DELETE FROM chat_sessions WHERE last_at < DATE_SUB(NOW(), INTERVAL 30 DAY)')->rowCount();
        flash("$n conversation" . ($n === 1 ? '' : 's') . ' older than 30 days removed.');
    }
    redirect('chatbot.php?tab=' . ($action === 'faq_save' || $action === 'faq_delete' ? 'knowledge' : ($action === 'clear_old' ? 'conversations' : $action)));
}

$d = ChatBot::design();
$hasKey = ChatBot::aiEnabled() || (string) Settings::get('openai_api_key', '') !== '';
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

layout_start('AI assistant', 'chatbot.php', [
    'subtitle' => 'Design the chat widget, teach it your answers and see what shoppers ask. ' . (ChatBot::enabled() ? badge('Widget on', 'green') : badge('Widget off', 'grey')) . ' ' . ($hasKey ? badge('OpenAI connected', 'blue') : badge('Built-in assistant', 'amber')),
    'actions' => '<a class="btn" target="_blank" href="' . e($base) . '">' . icon('external', 16) . ' Open storefront</a>',
]);
echo tabs($tabsList, $tab);

/* ------------------------------------------------------------------ Design */
if ($tab === 'design'): ?>
<style>
.cw-stage{position:relative;height:560px;border-radius:14px;background:linear-gradient(160deg,#f3f4f6,#e6e7eb);overflow:hidden;border:1px solid var(--line)}
.cw-stage .hint{position:absolute;inset:16px auto auto 16px;font-size:12px;color:var(--muted)}
.cw-panel{position:absolute;bottom:74px;width:300px;height:420px;background:#fff;box-shadow:0 18px 44px -14px rgba(0,0,0,.35);display:flex;flex-direction:column;overflow:hidden}
.cw-head{padding:12px 14px;color:#fff;display:flex;gap:10px;align-items:center}
.cw-ava{width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.25);display:grid;place-items:center;font-weight:700;position:relative;overflow:hidden;flex:none}
.cw-ava img{width:100%;height:100%;object-fit:cover}
.cw-head b{display:block;font-size:14px;line-height:1.2}.cw-head small{font-size:11px;opacity:.9}
.cw-body{flex:1;padding:12px;display:flex;flex-direction:column;gap:8px;background:#fafafa;font-size:12.5px}
.cw-b{max-width:82%;padding:8px 11px;border-radius:14px;line-height:1.4}
.cw-b.a{background:#fff;border:1px solid #ececec;border-bottom-left-radius:4px;align-self:flex-start}
.cw-b.u{color:#fff;border-bottom-right-radius:4px;align-self:flex-end}
.cw-dots{display:flex;gap:4px;padding:10px 12px}.cw-dots i{width:6px;height:6px;border-radius:50%;background:#b9bcc4;animation:cwb 1s infinite}
.cw-dots i:nth-child(2){animation-delay:.15s}.cw-dots i:nth-child(3){animation-delay:.3s}
@keyframes cwb{0%,60%,100%{transform:none;opacity:.5}30%{transform:translateY(-4px);opacity:1}}
.cw-input{display:flex;gap:8px;padding:10px;border-top:1px solid #eee;background:#fff}
.cw-input span{flex:1;height:34px;border-radius:99px;background:#f3f3f3;display:flex;align-items:center;padding:0 12px;color:#a0a3ab;font-size:12px}
.cw-input i{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;color:#fff}
.cw-pow{text-align:center;font-size:10.5px;color:#9a9da6;padding:0 0 8px;background:#fff}
.cw-launch{position:absolute;bottom:16px;height:48px;display:flex;align-items:center;gap:8px;color:#fff;font-weight:600;font-size:13.5px;box-shadow:0 10px 24px -8px rgba(0,0,0,.45);border-radius:99px;padding:0 18px}
.cw-launch.icon{width:52px;padding:0;justify-content:center}
.cw-nudge{position:absolute;bottom:74px;background:#fff;border-radius:12px;padding:8px 12px;font-size:12px;box-shadow:0 8px 22px -10px rgba(0,0,0,.35);max-width:200px;display:none}
</style>
<form method="post" enctype="multipart/form-data" id="designForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="design">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card">
        <div class="card-head"><div><h3>Placement and launcher</h3><p>Where the chat button sits and what it looks like.</p></div></div>
        <div class="form-grid c3">
          <?= select_field('chat_position', 'Side of the screen', ['left' => 'Bottom left', 'right' => 'Bottom right'], $d['position'], ['help' => 'The WhatsApp button stays bottom right.']) ?>
          <?= select_field('chat_launcher', 'Launcher style', ['pill' => 'Pill with label', 'icon' => 'Round icon only'], $d['launcher']) ?>
          <?= select_field('chat_launcher_icon', 'Launcher icon', ['chat' => 'Chat bubble', 'spark' => 'Sparkle', 'bag' => 'Shopping bag'], $d['launcher_icon']) ?>
          <?= field('chat_launcher_label', 'Launcher label', $d['launcher_label'], ['attrs' => ['maxlength' => '30'], 'class' => 'span2']) ?>
          <label class="field"><span>Corner roundness</span><input type="range" name="chat_radius" min="0" max="28" value="<?= (int) $d['radius'] ?>" style="width:100%;height:40px"><small class="help"><span id="radiusOut"><?= (int) $d['radius'] ?></span> px</small></label>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Colours and header</h3><p>The header uses a gradient from the first colour to the second.</p></div></div>
        <div class="form-grid c4">
          <label class="field"><span>Main colour</span><input type="color" name="chat_color" value="<?= e($hex($d['color'], '#ca2329')) ?>"></label>
          <label class="field"><span>Gradient end</span><input type="color" name="chat_color_dark" value="<?= e($hex($d['color_dark'], '#a81f21')) ?>"></label>
          <?= field('chat_name', 'Assistant name', $d['title'], ['attrs' => ['maxlength' => '40'], 'class' => 'span2']) ?>
          <?= field('chat_subtitle', 'Line under the name', $d['subtitle'], ['attrs' => ['maxlength' => '60'], 'class' => 'span2']) ?>
          <label class="field span2"><span>Avatar image</span><input type="file" name="chat_avatar" accept="image/*">
            <?php if ($d['avatar']): ?><span class="row mt"><img src="<?= e($d['avatar']) ?>" alt="" style="width:40px;height:40px;border-radius:50%;object-fit:cover"><label class="check"><input type="checkbox" name="remove_avatar" value="1"> Remove</label></span><?php endif; ?>
            <small class="help">Square image. Without one, the store logo is used.</small></label>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Chat feel</h3><p>How replies appear.</p></div></div>
        <label class="field"><span>Typing effect speed</span><input type="range" name="chat_typing_speed" min="0" max="60" value="<?= (int) $d['typing_speed'] ?>" style="width:100%;height:40px"><small class="help"><span id="speedOut"></span> — replies are revealed letter by letter after the “typing…” dots.</small></label>
        <?= toggle_field('chat_sound', 'Message sound', $d['sound'], 'A soft pop when a reply arrives while the chat is closed.') ?>
        <?= toggle_field('chat_show_mobile', 'Show on phones', $d['show_mobile'], 'Opens as a full-screen sheet on small screens.') ?>
      </div>
    </div>

    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3>Live preview</h3><p>Updates as you change the settings.</p></div></div>
      <div class="cw-stage" id="cwStage">
        <span class="hint">Storefront page</span>
        <div class="cw-nudge" id="cwNudge"><?= e($d['nudge']) ?></div>
        <div class="cw-panel" id="cwPanel">
          <div class="cw-head" id="cwHead">
            <span class="cw-ava"><?php if ($d['avatar']): ?><img src="<?= e($d['avatar']) ?>" alt=""><?php else: ?>SI<?php endif; ?></span>
            <span><b id="cwTitle"><?= e($d['title']) ?></b><small id="cwSub"><?= e($d['subtitle']) ?></small></span>
          </div>
          <div class="cw-body">
            <div class="cw-b a"><?= e((string) Settings::get('chat_greeting', 'Hi! Ask me about sizes, products, offers or your order.')) ?></div>
            <div class="cw-b u" id="cwUser">Show me leggings under ₹1,500</div>
            <div class="cw-b a cw-dots"><i></i><i></i><i></i></div>
          </div>
          <div class="cw-input"><span>Type a message…</span><i id="cwSend"><?= icon('send', 15) ?></i></div>
          <div class="cw-pow"><?= e(ChatBot::POWERED_BY['label']) ?></div>
        </div>
        <div class="cw-launch" id="cwLaunch"><?= icon('mail', 18) ?><span id="cwLabel"><?= e($d['launcher_label']) ?></span></div>
      </div>
      <p class="muted" style="margin:10px 0 0;font-size:12.5px">The footer line “<?= e(ChatBot::POWERED_BY['label']) ?>” links to <?= e(parse_url(ChatBot::POWERED_BY['url'], PHP_URL_HOST)) ?> and is always shown.</p>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save design</button></div>
</form>
<script>
(function () {
  var f = document.getElementById('designForm'), $ = function (id) { return document.getElementById(id); };
  function paint() {
    var side = f.chat_position.value, c1 = f.chat_color.value, c2 = f.chat_color_dark.value, r = f.chat_radius.value, sp = +f.chat_typing_speed.value;
    var grad = 'linear-gradient(135deg,' + c1 + ',' + c2 + ')';
    ['cwPanel', 'cwLaunch', 'cwNudge'].forEach(function (id) { $(id).style.left = side === 'left' ? '16px' : 'auto'; $(id).style.right = side === 'right' ? '16px' : 'auto'; });
    $('cwPanel').style.borderRadius = r + 'px';
    $('cwHead').style.background = grad; $('cwLaunch').style.background = grad; $('cwUser').style.background = c1; $('cwSend').style.background = c1;
    $('cwLaunch').className = 'cw-launch' + (f.chat_launcher.value === 'icon' ? ' icon' : '');
    $('cwLabel').style.display = f.chat_launcher.value === 'icon' ? 'none' : '';
    $('cwLabel').textContent = f.chat_launcher_label.value || 'Chat with us';
    $('cwTitle').textContent = f.chat_name.value || 'Assistant'; $('cwSub').textContent = f.chat_subtitle.value;
    $('radiusOut').textContent = r;
    $('speedOut').textContent = sp === 0 ? 'Instant (no typing effect)' : (sp <= 10 ? 'Fast' : sp <= 25 ? 'Natural' : 'Slow') + ' · ' + sp + ' ms per letter';
  }
  f.addEventListener('input', paint); f.addEventListener('change', paint); paint();
})();
</script>

<?php
/* ------------------------------------------------------------------ Behaviour */
elseif ($tab === 'behaviour'): ?>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="behaviour">
  <div class="grid g2">
    <div class="stack">
      <div class="card">
        <div class="card-head"><h3>Switch and welcome</h3></div>
        <?= toggle_field('chat_enabled', 'Show the chat widget on the storefront', ChatBot::enabled(), 'Works straight away with the built-in assistant. Add an OpenAI key for free-form AI replies.') ?>
        <div class="mt"><?= textarea_field('chat_greeting', 'Welcome message', Settings::get('chat_greeting', 'Hi! I am your SHE IGNITES assistant. Ask me about sizes, products, offers or your order.'), ['rows' => 2]) ?></div>
        <div class="mt"><?= textarea_field('chat_suggestions', 'Quick-reply chips (one per line, up to 5)', Settings::get('chat_suggestions', "Help me pick a size\nShow me leggings under ₹1,500\nWhere is my order?\nWhat is your return policy?"), ['rows' => 5]) ?></div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Getting attention</h3><p>Gentle prompts that invite shoppers to chat.</p></div></div>
        <?= field('chat_nudge', 'Teaser bubble next to the button', Settings::get('chat_nudge', 'Need help picking a size? Ask me.'), ['attrs' => ['maxlength' => '90'], 'help' => 'Leave empty to switch the teaser off.']) ?>
        <div class="form-grid mt">
          <?= field('chat_auto_open', 'Open by itself after', Settings::get('chat_auto_open', '0'), ['type' => 'number', 'suffix' => 'seconds', 'attrs' => ['min' => '0', 'max' => '600'], 'help' => '0 = never. Desktop only, once per visit.']) ?>
          <?= field('chat_hide_on', 'Hide on these paths', Settings::get('chat_hide_on', '/checkout'), ['help' => 'Comma separated, e.g. /checkout, /cart']) ?>
        </div>
      </div>
    </div>
    <div class="stack">
      <div class="card">
        <div class="card-head"><div><h3>AI replies (OpenAI)</h3><p><?= $hasKey ? '<span class="dot ok"></span>API key saved.' : '<span class="dot warn"></span>No API key yet — the built-in assistant is answering.' ?> <a href="integrations.php?tab=ai">Manage the key in Integrations</a></p></div></div>
        <?= field('openai_model', 'Model', Settings::get('openai_model', 'gpt-4o-mini'), ['attrs' => ['list' => 'models'], 'help' => 'Smaller models are faster and cheaper; larger ones reason better.']) ?>
        <datalist id="models"><option value="gpt-4o-mini"><option value="gpt-4o"><option value="gpt-4.1-mini"><option value="gpt-4.1"><option value="gpt-5-mini"><option value="gpt-5"></datalist>
        <div class="mt"><?= textarea_field('chat_persona', 'Extra instructions for the AI', Settings::get('chat_persona', ''), ['rows' => 6, 'placeholder' => "e.g. Always suggest a matching sports bra with leggings. Mention the IGNITE10 code to first-time shoppers.", 'help' => 'Tone, upsell rules, things to mention or avoid. Store facts and policies are added automatically.']) ?></div>
      </div>
      <div class="card">
        <div class="card-head"><h3>What the assistant can do</h3></div>
        <ul class="list">
          <li><span><?= icon('search', 15) ?> Search the live catalogue by category, colour, size and budget</span></li>
          <li><span><?= icon('bag', 15) ?> Look up an order after checking the email or phone on it</span></li>
          <li><span><?= icon('truck', 15) ?> Answer shipping, COD, returns, cancellation and GST questions</span></li>
          <li><span><?= icon('tag', 15) ?> Share the size guide and current coupons</span></li>
          <li><span><?= icon('file', 15) ?> Use your own answers from the Knowledge tab first</span></li>
          <li><span><?= icon('mail', 15) ?> Hand over to your team (creates an enquiry) when it cannot help</span></li>
        </ul>
      </div>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save behaviour</button></div>
</form>

<?php
/* ------------------------------------------------------------------ Knowledge */
elseif ($tab === 'knowledge'):
    $faqs = db_all('SELECT * FROM chat_faqs ORDER BY sort, id');
    $edit = (int) get('edit') ? db_row('SELECT * FROM chat_faqs WHERE id = ?', [(int) get('edit')]) : null;
    $prefill = get('q'); ?>
<div class="grid g-3-2">
  <div class="card flush">
    <div class="card-head"><div><h3>Questions and answers</h3><p>One list powers two things: the public <a target="_blank" href="<?= e($base) ?>faqs">FAQ page</a> and the chat assistant, which replies with your answer when a message contains a trigger word.</p></div></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Question</th><th>Trigger words</th><th class="c">Used</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($faqs as $q): ?>
        <tr>
          <td><a href="chatbot.php?tab=knowledge&amp;edit=<?= (int) $q['id'] ?>"><b><?= e($q['question']) ?></b></a><small><?= e(mb_strimwidth(strip_tags($q['answer']), 0, 90, '…')) ?></small></td>
          <td class="muted" style="max-width:220px"><?= e($q['keywords']) ?></td>
          <td class="c"><?= (int) $q['hits'] ?></td>
          <td><?= $q['active'] ? badge('On', 'green') : badge('Off', 'grey') ?> <?= $q['show_public'] ? badge('FAQ page', 'blue') : '' ?><small><?= e((string) ($q['category'] ?: 'General')) ?></small></td>
          <td><div class="actions"><a class="btn btn-sm" href="chatbot.php?tab=knowledge&amp;edit=<?= (int) $q['id'] ?>"><?= icon('edit', 14) ?></a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="faq_delete"><input type="hidden" name="id" value="<?= (int) $q['id'] ?>"><button class="btn btn-sm btn-danger" data-confirm="Delete this answer?"><?= icon('trash', 14) ?></button></form></div></td>
        </tr>
      <?php endforeach; if (!$faqs): ?><tr><td colspan="5" class="c muted" style="padding:40px">No custom answers yet. Add the questions your customers ask most.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <form method="post" class="card" style="align-self:start">
    <?= csrf_field() ?><input type="hidden" name="action" value="faq_save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <div class="card-head"><h3><?= $edit ? 'Edit answer' : 'Add an answer' ?></h3><?= $edit ? '<a href="chatbot.php?tab=knowledge">+ New instead</a>' : '' ?></div>
    <?= field('question', 'Question (for your reference)', $edit['question'] ?? $prefill, ['required' => true, 'placeholder' => 'Do you have a store in Mumbai?']) ?>
    <div class="mt"><?= select_field('category', 'FAQ section', array_combine($c = ['Orders & shipping', 'Returns & exchange', 'Payments', 'Sizing & fit', 'Products & care', 'General'], $c), $edit['category'] ?? 'General') ?></div>
    <div class="mt"><?= field('keywords', 'Trigger words or phrases', $edit['keywords'] ?? '', [ 'placeholder' => 'mumbai, store, showroom', 'help' => 'Comma separated, lower case. The answer is used when the message contains any of them; longer phrases win over shorter ones.']) ?></div>
    <div class="mt"><?= textarea_field('answer', 'Answer', $edit['answer'] ?? '', ['rows' => 6, 'help' => 'Use **bold** for emphasis and new lines for lists. Links and site paths become clickable.']) ?></div>
    <div class="form-grid mt"><?= field('sort', 'Order', (string) ($edit['sort'] ?? count($faqs)), ['type' => 'number']) ?><div style="padding-top:14px"><label class="check"><input type="checkbox" name="active" value="1"<?= ($edit['active'] ?? 1) ? ' checked' : '' ?>> Active</label><br><label class="check" style="margin-top:6px"><input type="checkbox" name="show_public" value="1"<?= ($edit['show_public'] ?? 1) ? ' checked' : '' ?>> Show on the FAQ page</label></div></div>
    <div class="form-actions"><button class="btn btn-primary"><?= $edit ? 'Save answer' : 'Add answer' ?></button></div>
  </form>
</div>

<?php
/* ------------------------------------------------------------------ Analytics */
elseif ($tab === 'analytics'):
    [$from, $to, $days] = date_range(30);
    $R = [$from, $to];
    $sessions = (int) db_val('SELECT COUNT(*) FROM chat_sessions WHERE messages > 0 AND DATE(created_at) BETWEEN ? AND ?', $R);
    $userMsgs = (int) db_val("SELECT COUNT(*) FROM chat_messages WHERE role = 'user' AND DATE(created_at) BETWEEN ? AND ?", $R);
    $botMsgs = (int) db_val("SELECT COUNT(*) FROM chat_messages WHERE role = 'assistant' AND DATE(created_at) BETWEEN ? AND ?", $R);
    $unanswered = (int) db_val("SELECT COUNT(*) FROM chat_messages WHERE role = 'assistant' AND intent = 'unanswered' AND DATE(created_at) BETWEEN ? AND ?", $R);
    $opens = (int) db_val("SELECT COUNT(*) FROM chat_events WHERE type = 'open' AND DATE(created_at) BETWEEN ? AND ?", $R);
    $clicks = (int) db_val("SELECT COUNT(*) FROM chat_events WHERE type = 'product_click' AND DATE(created_at) BETWEEN ? AND ?", $R);
    $up = (int) db_val('SELECT COUNT(*) FROM chat_messages WHERE feedback = 1 AND DATE(created_at) BETWEEN ? AND ?', $R);
    $down = (int) db_val('SELECT COUNT(*) FROM chat_messages WHERE feedback = -1 AND DATE(created_at) BETWEEN ? AND ?', $R);
    $handoffs = (int) db_val("SELECT COUNT(*) FROM contact_messages WHERE subject = 'Chat assistant handoff' AND DATE(created_at) BETWEEN ? AND ?", $R);
    $tokens = (int) db_val('SELECT COALESCE(SUM(tokens_used),0) FROM chat_sessions WHERE DATE(created_at) BETWEEN ? AND ?', $R);

    $byDay = array_column(db_all("SELECT DATE(created_at) AS d, COUNT(*) AS n FROM chat_messages WHERE role = 'user' AND DATE(created_at) BETWEEN ? AND ? GROUP BY d", $R), 'n', 'd');
    $convDay = array_column(db_all('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM chat_sessions WHERE messages > 0 AND DATE(created_at) BETWEEN ? AND ? GROUP BY d', $R), 'n', 'd');
    $labels = $msgSeries = $convSeries = [];
    for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
        $labels[] = date('d M', $t);
        $msgSeries[] = (int) ($byDay[date('Y-m-d', $t)] ?? 0);
        $convSeries[] = (int) ($convDay[date('Y-m-d', $t)] ?? 0);
    }
    $intents = db_all("SELECT COALESCE(intent, 'other') AS intent, COUNT(*) AS n FROM chat_messages WHERE role = 'assistant' AND DATE(created_at) BETWEEN ? AND ? GROUP BY intent ORDER BY n DESC", $R);
    $intentNames = ['product_search' => 'Product search', 'order_status' => 'Order status', 'shipping' => 'Shipping', 'returns' => 'Returns & exchange', 'payment' => 'Payment & COD', 'sizing' => 'Sizing', 'offers' => 'Offers', 'custom_answer' => 'Custom answers', 'unanswered' => 'Not understood', 'human_help' => 'Asked for a person', 'cancellation' => 'Cancellation', 'fabric_care' => 'Fabric & care', 'greeting' => 'Greeting', 'thanks' => 'Thanks', 'other' => 'Other'];
    $palette = ['#ca2329', '#182643', '#9fb3a0', '#e0a63c', '#b8a7d9', '#6b4f45', '#a9cbe8', '#5c4150', '#c98b8b', '#2f8f5b', '#858891'];
    $missed = db_all("SELECT u.content, COUNT(*) AS n, MAX(a.created_at) AS last_at FROM chat_messages a JOIN chat_messages u ON u.id = (SELECT MAX(x.id) FROM chat_messages x WHERE x.session_id = a.session_id AND x.id < a.id AND x.role = 'user') WHERE a.intent = 'unanswered' AND DATE(a.created_at) BETWEEN ? AND ? GROUP BY u.content ORDER BY n DESC, last_at DESC LIMIT 12", $R);
    $hourRows = array_column(db_all("SELECT HOUR(created_at) AS h, COUNT(*) AS n FROM chat_messages WHERE role = 'user' AND DATE(created_at) BETWEEN ? AND ? GROUP BY h", $R), 'n', 'h');
    $hours = $hourVals = [];
    for ($h = 0; $h < 24; $h++) {
        $hours[] = ($h % 12 ?: 12) . ($h < 12 ? 'a' : 'p');
        $hourVals[] = (int) ($hourRows[$h] ?? 0);
    }
    $topClicks = db_all("SELECT p.name, COUNT(*) AS n FROM chat_events e JOIN products p ON p.id = e.ref WHERE e.type = 'product_click' AND DATE(e.created_at) BETWEEN ? AND ? GROUP BY p.id, p.name ORDER BY n DESC LIMIT 6", $R);
    $topChips = db_all("SELECT ref, COUNT(*) AS n FROM chat_events WHERE type = 'suggestion' AND DATE(created_at) BETWEEN ? AND ? GROUP BY ref ORDER BY n DESC LIMIT 6", $R);
    $sources = array_column(db_all("SELECT COALESCE(source, 'builtin') AS s, COUNT(*) AS n FROM chat_messages WHERE role = 'assistant' AND DATE(created_at) BETWEEN ? AND ? GROUP BY s", $R), 'n', 's');
    $pages = db_all("SELECT COALESCE(NULLIF(page, ''), '(unknown)') AS page, COUNT(*) AS n FROM chat_sessions WHERE messages > 0 AND DATE(created_at) BETWEEN ? AND ? GROUP BY page ORDER BY n DESC LIMIT 6", $R);
    $answerRate = $botMsgs ? round(($botMsgs - $unanswered) / $botMsgs * 100) : 0; ?>
<div class="split mb" style="flex-wrap:wrap"><?= range_picker($from, $to) ?></div>
<div class="kpis">
  <?= kpi('Conversations', number_format($sessions), $opens ? $opens . ' widget opens · ' . round($sessions / max(1, $opens) * 100) . '% started chatting' : 'Shoppers who sent a message', 'mail', null, $convSeries) ?>
  <?= kpi('Questions asked', number_format($userMsgs), $sessions ? number_format($userMsgs / $sessions, 1) . ' per conversation' : '', 'search', null, $msgSeries) ?>
  <?= kpi('Answered', $botMsgs ? $answerRate . '%' : '—', $unanswered . ' not understood', 'check') ?>
  <?= kpi('Helpful votes', ($up + $down) ? round($up / ($up + $down) * 100) . '%' : '—', $up . ' up · ' . $down . ' down', 'star') ?>
  <?= kpi('Product clicks', number_format($clicks), 'From cards shown in chat', 'tag') ?>
  <?= kpi('Handed to team', number_format($handoffs), '<a href="messages.php">Open enquiries</a>', 'users') ?>
</div>
<div class="grid g-2-1">
  <div class="card">
    <div class="card-head"><div><h3>Chat activity</h3><p>Questions and new conversations per day</p></div><div class="legend"><span style="--c:#ca2329">Questions</span><span style="--c:#182643">Conversations</span></div></div>
    <?= chart('line', $labels, [['name' => 'Questions', 'data' => $msgSeries, 'color' => '#ca2329'], ['name' => 'Conversations', 'data' => $convSeries, 'color' => '#182643']], 250) ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>What shoppers ask about</h3></div>
    <div class="donut-wrap">
      <?= chart('donut', array_map(fn($r) => $intentNames[$r['intent']] ?? $r['intent'], $intents), [['data' => array_map(fn($r) => (int) $r['n'], $intents)]], 170, ['colors' => $palette, 'center' => 'replies']) ?>
      <ul class="donut-legend">
        <?php foreach (array_slice($intents, 0, 8) as $i => $r): ?><li><span style="--c:<?= $palette[$i % count($palette)] ?>"><?= e($intentNames[$r['intent']] ?? $r['intent']) ?></span><b><?= (int) $r['n'] ?></b></li><?php endforeach; ?>
        <?php if (!$intents): ?><li class="muted">No conversations in this period yet.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<div class="grid g2 mt">
  <div class="card flush">
    <div class="card-head"><div><h3>Questions the assistant could not answer</h3><p>Add a custom answer so it handles these next time.</p></div></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Shopper wrote</th><th class="c">Times</th><th>Last asked</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($missed as $q): ?>
        <tr><td><?= e(mb_strimwidth($q['content'], 0, 110, '…')) ?></td><td class="c"><?= (int) $q['n'] ?></td><td class="nowrap muted"><?= ago($q['last_at']) ?></td>
          <td class="r"><a class="btn btn-sm" href="chatbot.php?tab=knowledge&amp;q=<?= e(urlencode(mb_strimwidth($q['content'], 0, 200, ''))) ?>"><?= icon('plus', 14) ?> Add answer</a></td></tr>
      <?php endforeach; if (!$missed): ?><tr><td colspan="4" class="c muted" style="padding:34px">Nothing missed in this period.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-head"><h3>Busiest hours</h3><span class="muted">India time</span></div>
    <?= chart('bar', $hours, [['name' => 'Questions', 'data' => $hourVals, 'color' => '#ca2329']], 210) ?>
  </div>
</div>
<div class="grid g4 mt">
  <div class="card"><div class="card-head"><h3>Products clicked from chat</h3></div><ul class="list"><?php foreach ($topClicks as $r): ?><li><span><?= e($r['name']) ?></span><b><?= (int) $r['n'] ?></b></li><?php endforeach; if (!$topClicks): ?><li class="muted">No clicks yet.</li><?php endif; ?></ul></div>
  <div class="card"><div class="card-head"><h3>Quick replies used</h3></div><ul class="list"><?php foreach ($topChips as $r): ?><li><span><?= e((string) $r['ref']) ?></span><b><?= (int) $r['n'] ?></b></li><?php endforeach; if (!$topChips): ?><li class="muted">Not used yet.</li><?php endif; ?></ul></div>
  <div class="card"><div class="card-head"><h3>Where chats start</h3></div><ul class="list"><?php foreach ($pages as $r): ?><li><span class="mono"><?= e($r['page']) ?></span><b><?= (int) $r['n'] ?></b></li><?php endforeach; if (!$pages): ?><li class="muted">No data yet.</li><?php endif; ?></ul></div>
  <div class="card"><div class="card-head"><h3>Who answered</h3></div>
    <ul class="list">
      <li><span>Built-in assistant</span><b><?= (int) ($sources['builtin'] ?? 0) ?></b></li>
      <li><span>OpenAI</span><b><?= (int) ($sources['ai'] ?? 0) ?></b></li>
      <li><span>AI tokens used</span><b><?= number_format($tokens) ?></b></li>
    </ul>
  </div>
</div>

<?php
/* ------------------------------------------------------------------ Conversations */
else:
    $per = 20;
    $total = (int) db_val('SELECT COUNT(*) FROM chat_sessions WHERE messages > 0');
    $rows = db_all("SELECT s.*, c.name AS customer, (SELECT content FROM chat_messages WHERE session_id = s.id AND role = 'user' ORDER BY id LIMIT 1) AS first_msg FROM chat_sessions s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.messages > 0 ORDER BY s.last_at DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per));
    $open = (int) get('open');
    $cur = $open ? db_row('SELECT s.*, c.name AS customer, c.email FROM chat_sessions s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.id = ?', [$open]) : null;
    $msgs = $cur ? db_all('SELECT * FROM chat_messages WHERE session_id = ? ORDER BY id', [$cur['id']]) : []; ?>
<div class="grid <?= $cur ? 'g2' : '' ?>">
  <div class="card flush">
    <div class="card-head"><h3>Conversations</h3>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_old"><button class="btn btn-sm" data-confirm="Delete conversations older than 30 days?">Delete older than 30 days</button></form></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Shopper</th><th>First question</th><th class="c">Messages</th><th>Last active</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $s): ?>
        <tr<?= $cur && (int) $cur['id'] === (int) $s['id'] ? ' style="background:#fdf1f1"' : '' ?>>
          <td><a href="<?= e(url_with(['open' => $s['id']])) ?>"><b><?= e((string) ($s['customer'] ?: 'Visitor #' . $s['id'])) ?></b></a><small class="mono"><?= e((string) ($s['page'] ?: '')) ?></small></td>
          <td><a href="<?= e(url_with(['open' => $s['id']])) ?>" style="color:inherit"><?= e(mb_strimwidth((string) $s['first_msg'], 0, 70, '…')) ?></a></td>
          <td class="c"><?= (int) $s['messages'] ?></td><td class="nowrap muted"><?= ago($s['last_at']) ?></td>
        </tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="4" class="c muted" style="padding:44px">No conversations yet. They appear here as shoppers use the chat.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= pagination($total, $per) ?>
  </div>
  <?php if ($cur): ?>
    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3><?= e((string) ($cur['customer'] ?: 'Visitor #' . $cur['id'])) ?></h3><p><?= $cur['email'] ? e($cur['email']) . ' · ' : '' ?>started <?= dt($cur['created_at']) ?><?= $cur['page'] ? ' on <span class="mono">' . e($cur['page']) . '</span>' : '' ?></p></div></div>
      <div class="chat-log">
        <?php foreach ($msgs as $m): ?>
          <div class="msg <?= e($m['role']) ?>"><?= e($m['content']) ?><?php if ($m['role'] === 'assistant'): ?>
            <div style="margin-top:6px;font-size:11px;opacity:.7"><?= e($intentNames[$m['intent']] ?? str_replace('_', ' ', (string) $m['intent'])) ?> · <?= $m['source'] === 'ai' ? 'OpenAI' : 'built-in' ?><?= $m['feedback'] !== null ? ' · ' . ((int) $m['feedback'] > 0 ? '👍 helpful' : '👎 not helpful') : '' ?></div><?php endif; ?></div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php endif;
layout_end();
