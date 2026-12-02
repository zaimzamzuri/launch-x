<?php ob_start(); ?>
<?php $pg = $page; $isEdit = !empty($pg); $val = fn($k, $d = '') => htmlspecialchars((string) ($pg[$k] ?? $d)); ?>
<div class="page" style="max-width:880px;">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <h1 class="page-title"><?= $isEdit ? 'Edit page' : 'New page' ?></h1>
        <a href="<?= url('admin/store/pages') ?>" class="btn btn-ghost" style="white-space:nowrap;">Back to pages</a>
    </div>
    <form method="POST" enctype="multipart/form-data">
        <?php csrf_field(); ?>
        <div class="card" style="margin-bottom:20px;"><div class="card-body">
            <div class="form-group"><label class="form-label" for="pf_title">Title</label><input type="text" name="title" id="pf_title" class="form-input" required value="<?= $val('title') ?>"></div>
            <div class="form-group"><label class="form-label" for="pf_slug">Address <span style="color:var(--text-3);font-weight:400;">(optional, made from the title if blank)</span></label><input type="text" name="slug" id="pf_slug" class="form-input" value="<?= $val('slug') ?>"></div>
            <div class="form-group">
                <div class="form-label" id="pf_content_label">Content</div>
                <div class="rte-wrap">
                    <div class="rte-tabs" role="group" aria-label="Editor view">
                        <button type="button" class="rte-tab active" data-tab="rich" aria-pressed="true"><i class="fa-solid fa-pen-nib" style="margin-right:6px;" aria-hidden="true"></i>Rich text</button>
                        <button type="button" class="rte-tab" data-tab="html" aria-pressed="false"><i class="fa-solid fa-code" style="margin-right:6px;" aria-hidden="true"></i>HTML</button>
                        <button type="button" class="rte-tab" data-tab="preview" aria-pressed="false"><i class="fa-solid fa-eye" style="margin-right:6px;" aria-hidden="true"></i>Preview</button>
                    </div>

                    <div class="rte-pane" data-pane="rich">
                        <div class="rte-toolbar">
                            <button type="button" class="rte-btn" data-cmd="bold" title="Bold"><i class="fa-solid fa-bold"></i></button>
                            <button type="button" class="rte-btn" data-cmd="italic" title="Italic"><i class="fa-solid fa-italic"></i></button>
                            <button type="button" class="rte-btn" data-cmd="underline" title="Underline"><i class="fa-solid fa-underline"></i></button>
                            <span class="rte-sep"></span>
                            <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="H2" title="Heading 2">H2</button>
                            <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="H3" title="Heading 3">H3</button>
                            <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="P" title="Paragraph"><i class="fa-solid fa-paragraph"></i></button>
                            <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="BLOCKQUOTE" title="Quote"><i class="fa-solid fa-quote-right"></i></button>
                            <span class="rte-sep"></span>
                            <button type="button" class="rte-btn" data-cmd="insertUnorderedList" title="Bullet list"><i class="fa-solid fa-list-ul"></i></button>
                            <button type="button" class="rte-btn" data-cmd="insertOrderedList" title="Numbered list"><i class="fa-solid fa-list-ol"></i></button>
                            <span class="rte-sep"></span>
                            <button type="button" class="rte-btn" data-cmd="createLink" title="Insert link"><i class="fa-solid fa-link"></i></button>
                            <button type="button" class="rte-btn" data-cmd="insertImage" title="Insert image"><i class="fa-solid fa-image"></i></button>
                            <button type="button" class="rte-btn" data-cmd="removeFormat" title="Clear formatting"><i class="fa-solid fa-eraser"></i></button>
                        </div>
                        <div class="rte-editor" id="rteEditor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="pf_content_label"></div>
                    </div>

                    <div class="rte-pane" data-pane="html" style="display:none;">
                        <textarea name="content" id="rteSource" rows="18" spellcheck="false" aria-label="Content (HTML)" style="width:100%;border:none;padding:14px;background:var(--surface-2);color:var(--text);font-family:'Fira Code','Courier New',monospace;font-size:13px;line-height:1.6;resize:vertical;display:block;"><?= $val('content') ?></textarea>
                    </div>

                    <div class="rte-pane" data-pane="preview" style="display:none;">
                        <iframe id="rtePreview" class="rte-preview" sandbox="allow-same-origin" title="Content preview"></iframe>
                    </div>
                </div>
                <div style="font-size:12px;color:var(--text-3);margin-top:6px;">Rich text and HTML edit the same content. The preview is close but not exact: the live page uses your site's theme.</div>
            </div>
            <label class="pf-check"><input type="checkbox" name="is_active" <?= !$isEdit || $pg['is_active'] ? 'checked' : '' ?>> <span>Published (anyone can see it)</span></label>
            <label class="pf-check" style="margin-top:12px;"><input type="checkbox" name="full_canvas" <?= $isEdit && !empty($pg['full_canvas']) ? 'checked' : '' ?>> <span>Full width <span style="color:var(--text-3);font-weight:400;font-size:12px;">No site header or footer. Your content fills the whole page.</span></span></label>
        </div></div>

        <?php
        $pgGw = $isEdit ? array_filter(array_map('trim', explode(',', (string) ($pg['gateways'] ?? '')))) : [];
        $pgGwAll = empty($pgGw); // empty = accept all enabled gateways
        $pgCustomJson = $isEdit ? (string) ($pg['custom_fields'] ?? '') : '';
        $pgItemsJson = $isEdit ? (string) ($pg['checkout_items'] ?? '') : '';
        $curRows = array_values(array_filter(get_currency_map(), fn($c) => !empty($c['enabled'])));
        if (empty($curRows)) { $dc = default_currency(); $curRows = [['code' => $dc['code'], 'symbol' => $dc['symbol']]]; }
        $curList = array_map(fn($c) => ['code' => strtoupper($c['code']), 'symbol' => $c['symbol'] ?? $c['code']], $curRows);
        ?>
        <div class="card" style="margin-bottom:20px;"><div class="card-header"><h2 class="card-title">Checkout</h2></div><div class="card-body">
            <div style="font-size:12px;color:var(--text-3);margin-bottom:14px;">The items a buyer can pay for on this page. Set each item's price, badge, quantity, stock and delivery. Leave the list empty for a page with no checkout.</div>

            <div id="coControls">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
                    <div class="form-label" style="margin:0;">Items <span id="ciCount" style="color:var(--text-3);font-weight:400;"></span></div>
                    <?php if (count($curList) > 1): ?>
                        <div style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-3);"><label for="ciCurrency">Prices in</label>
                            <select id="ciCurrency" class="form-input" style="width:auto;padding:5px 10px;height:auto;">
                                <?php foreach ($curList as $c): ?><option value="<?= $c['code'] ?>"><?= $c['code'] ?> (<?= htmlspecialchars($c['symbol']) ?>)</option><?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
                <div id="itemsList" class="bld-list"></div>
                <button type="button" class="bld-add" id="ciAdd"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add item</button>
                <input type="hidden" name="checkout_items" id="ciInput">

                <div class="form-group" style="margin-top:22px;"><label class="form-label" for="coHeading">Checkout heading <span style="color:var(--text-3);font-weight:400;">(optional)</span></label><input type="text" name="checkout_heading" id="coHeading" class="form-input" value="<?= $val('checkout_heading') ?>" placeholder="Shown above the checkout form"></div>

                <fieldset class="form-group" style="border:none;min-width:0;"><legend class="form-label">Payment methods</legend>
                    <div id="coGateways">
                        <?php foreach (payment_gateways() as $k => $gwi):
                            $gwOn = payment_gateway_enabled($k);
                            $lbl = $gwi['name'] . ($gwi['currencies'] ? ' (' . implode(', ', $gwi['currencies']) . ' only)' : '') . ($gwOn ? '' : ' (turned off in Settings)'); ?>
                            <label class="pf-check" style="margin-bottom:6px;"><input type="checkbox" name="gateways[]" value="<?= htmlspecialchars($k) ?>" data-label="<?= htmlspecialchars($gwi['name']) ?>" data-on="<?= $gwOn ? '1' : '0' ?>" data-currencies="<?= htmlspecialchars(implode(',', array_map('strtoupper', (array) ($gwi['currencies'] ?: [])))) ?>" <?= ($pgGwAll || in_array($k, $pgGw, true)) ? 'checked' : '' ?>> <span><?= htmlspecialchars($lbl) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-3);">Uses the keys in Settings, Payment gateways. Buyers only see methods that are turned on and can charge their currency. Leave them all ticked to accept every method, including ones you add later.</div>
                </fieldset>

                <div style="margin-top:6px;">
                    <div class="form-label">Extra checkout fields <span style="color:var(--text-3);font-weight:400;">(optional)</span></div>
                    <div style="font-size:12px;color:var(--text-3);margin-bottom:10px;">Ask the buyer for more than the name, phone and email the checkout always asks for.</div>
                    <div id="cfList" class="bld-list"></div>
                    <button type="button" class="bld-add" id="cfAdd"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add field</button>
                    <input type="hidden" name="custom_fields" id="cfInput">
                </div>
            </div>

            <div style="margin-top:22px;padding-top:18px;border-top:1px dashed var(--border);">
                <div style="font-size:12px;font-weight:700;color:var(--text-2);margin-bottom:10px;"><i class="fa-solid fa-eye" style="margin-right:6px;" aria-hidden="true"></i>Checkout preview</div>
                <div id="coPreview" inert style="max-width:420px;background:var(--surface-2);border:1px solid var(--border);border-radius:16px;padding:20px;"></div>
            </div>
        </div></div>

        <div class="card" style="margin-bottom:20px;"><div class="card-header"><h2 class="card-title">Search and sharing</h2></div><div class="card-body">
            <div class="form-group"><label class="form-label" for="pf_seo_title">Search title</label><input type="text" name="seo_title" id="pf_seo_title" class="form-input" value="<?= $val('seo_title') ?>" placeholder="The page title if blank"></div>
            <div class="form-group"><label class="form-label" for="pf_seo_description">Search description</label><textarea name="seo_description" id="pf_seo_description" class="form-input" rows="2"><?= $val('seo_description') ?></textarea></div>
            <div class="form-group"><label class="form-label" for="pf_og_image">Sharing image</label><?php if ($isEdit && $pg['og_image']): ?><div style="margin-bottom:8px;"><img src="<?= htmlspecialchars(url($pg['og_image'])) ?>" alt="Current sharing image" style="height:50px;border-radius:6px;"></div><?php endif; ?><input type="file" name="og_image" id="pf_og_image" accept="image/png,image/jpeg,image/gif,image/webp" class="form-input"></div>
        </div></div>

        <div class="card" style="margin-bottom:20px;"><div class="card-header"><div><h2 class="card-title">Tracking pixels for this page</h2><div class="card-sub">Separate from the site-wide pixels in Settings.</div></div></div><div class="card-body">
            <div class="pf-pixels">
                <div class="form-group"><label class="form-label" for="pf_meta_pixel_id">Meta pixel ID</label><input type="text" name="meta_pixel_id" id="pf_meta_pixel_id" class="form-input" value="<?= $val('meta_pixel_id') ?>"></div>
                <div class="form-group"><label class="form-label" for="pf_meta_capi_token">Meta Conversions API token</label><input type="text" name="meta_capi_token" id="pf_meta_capi_token" class="form-input" value="<?= $val('meta_capi_token') ?>"></div>
                <div class="form-group"><label class="form-label" for="pf_tiktok_pixel_id">TikTok pixel ID</label><input type="text" name="tiktok_pixel_id" id="pf_tiktok_pixel_id" class="form-input" value="<?= $val('tiktok_pixel_id') ?>"></div>
                <div class="form-group"><label class="form-label" for="pf_tiktok_capi_token">TikTok Events API token</label><input type="text" name="tiktok_capi_token" id="pf_tiktok_capi_token" class="form-input" value="<?= $val('tiktok_capi_token') ?>"></div>
            </div>
        </div></div>

        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary" style="padding:12px 30px;">Save page</button>
            <button type="button" class="btn btn-ghost" style="padding:12px 24px;" onclick="previewPage(this)" aria-describedby="pf_preview_hint"><i class="fa-solid fa-up-right-from-square" style="margin-right:6px;" aria-hidden="true"></i>Preview page</button>
            <span id="pf_preview_hint" style="font-size:12px;color:var(--text-3);">Opens in a new tab and saves nothing.</span>
        </div>
    </form>
</div>

<style>
    .pf-check { display:flex; align-items:flex-start; gap:8px; cursor:pointer; }
    .pf-check input[type="checkbox"] { width:18px; height:18px; flex-shrink:0; margin:1px 0 0; }
    .pf-pixels { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    @media (max-width: 600px) { .pf-pixels { grid-template-columns:1fr; gap:0; } }
    .rte-wrap { border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--surface); }
    #rteSource:focus-visible { outline:2px solid var(--accent-ink); outline-offset:-2px; }
    .rte-tabs { display:flex; gap:2px; background:var(--surface-2); border-bottom:1px solid var(--border); padding:0 6px; }
    .rte-tab { background:none; border:none; border-bottom:2px solid transparent; padding:11px 14px; cursor:pointer; color:var(--text-2); font-weight:600; font-size:13px; font-family:inherit; }
    .rte-tab:hover { color:var(--text); }
    .rte-tab.active { color:var(--accent-ink); border-bottom-color:var(--accent); }
    .rte-toolbar { display:flex; flex-wrap:wrap; gap:3px; padding:8px; border-bottom:1px solid var(--border); align-items:center; }
    .rte-sep { width:1px; height:20px; background:var(--border); margin:0 4px; }
    .rte-btn { min-width:32px; height:32px; padding:0 8px; border:1px solid var(--border); background:var(--surface); border-radius:7px; cursor:pointer; color:var(--text-2); font-size:13px; font-weight:700; display:inline-flex; align-items:center; justify-content:center; }
    .rte-btn:hover { background:var(--accent-soft); border-color:var(--accent); color:var(--accent-ink); }
    .rte-editor { min-height:320px; max-height:62vh; overflow-y:auto; padding:18px; outline:none; color:var(--text); line-height:1.7; }
    .rte-editor:empty:before { content:'Write your page content…'; color:var(--text-3); }
    .rte-editor:focus { box-shadow:inset 0 0 0 2px var(--accent-ink); }
    .rte-editor:focus-visible { outline:none; }
    .rte-editor a { color:var(--accent-ink); }
    .rte-editor img { max-width:100%; border-radius:6px; }
    .rte-editor h2 { font-size:22px; font-weight:800; margin:14px 0 8px; }
    .rte-editor h3 { font-size:18px; font-weight:700; margin:12px 0 6px; }
    .rte-editor blockquote { border-left:3px solid var(--accent); margin:10px 0; padding:4px 14px; color:var(--text-2); }
    .rte-preview { width:100%; min-height:340px; max-height:62vh; border:none; background:#fff; display:block; }
</style>
<script>
    (function () {
        var wrap = document.querySelector('.rte-wrap');
        if (!wrap) return;
        var editor = document.getElementById('rteEditor');
        var source = document.getElementById('rteSource');
        var preview = document.getElementById('rtePreview');
        var current = 'rich';

        editor.innerHTML = source.value; // load existing HTML into the rich editor (edit mode)
        editor.addEventListener('input', function () { source.value = editor.innerHTML; });

        wrap.querySelectorAll('.rte-btn').forEach(function (b) {
            b.addEventListener('mousedown', function (e) { e.preventDefault(); }); // keep the editor selection
            b.addEventListener('click', function () {
                editor.focus();
                var cmd = b.dataset.cmd, val = b.dataset.val || null;
                if (cmd === 'createLink') { var u = prompt('Link URL:', 'https://'); if (u) document.execCommand('createLink', false, u); }
                else if (cmd === 'insertImage') { var im = prompt('Image URL:', 'https://'); if (im) document.execCommand('insertImage', false, im); }
                else document.execCommand(cmd, false, val);
                source.value = editor.innerHTML;
            });
        });

        function syncFromCurrent() { if (current === 'rich') source.value = editor.innerHTML; }
        function show(tab) {
            syncFromCurrent();
            if (tab === 'rich') editor.innerHTML = source.value;
            if (tab === 'preview') {
                preview.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;color:#1f2937;line-height:1.7;padding:20px;max-width:760px;margin:0 auto;}img{max-width:100%;}a{color:var(--info);}blockquote{border-left:3px solid #2563eb;margin:10px 0;padding:4px 14px;color:#4b5563;}</style></head><body>' + source.value + '</body></html>';
            }
            wrap.querySelectorAll('.rte-pane').forEach(function (p) { p.style.display = p.dataset.pane === tab ? 'block' : 'none'; });
            wrap.querySelectorAll('.rte-tab').forEach(function (t) { t.classList.toggle('active', t.dataset.tab === tab); t.setAttribute('aria-pressed', t.dataset.tab === tab ? 'true' : 'false'); });
            current = tab;
        }
        wrap.querySelectorAll('.rte-tab').forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.tab); }); });

        source.closest('form').addEventListener('submit', syncFromCurrent); // make sure latest rich edits are saved
    })();
</script>
<style>
    .bld-list { display:flex; flex-direction:column; gap:10px; margin-bottom:12px; }
    .bld-add { display:inline-flex; align-items:center; gap:7px; padding:9px 16px; border:1px dashed var(--border); border-radius:10px; background:var(--surface-2); color:var(--text-2); font-weight:600; font-size:13px; cursor:pointer; transition:.15s; }
    .bld-add:hover { border-color:var(--accent); color:var(--accent-ink); background:var(--accent-soft); }
    .bld-empty { text-align:center; padding:26px 16px; color:var(--text-3); border:1px dashed var(--border); border-radius:12px; font-size:13px; margin-bottom:12px; }
    .it-card, .cf-card { border:1px solid var(--border); border-radius:12px; background:var(--surface); }
    .it-card.dragging, .cf-card.dragging { opacity:.4; }
    .it-head, .cf-head { display:flex; align-items:center; gap:8px; padding:10px 12px; flex-wrap:wrap; }
    .it-grip, .cf-grip { cursor:grab; color:var(--text-3); padding:4px 2px; }
    .it-grip:active, .cf-grip:active { cursor:grabbing; }
    .it-name { flex:1; min-width:150px; font-weight:600; }
    .cf-label { flex:1; min-width:150px; }
    .it-amount { display:flex; align-items:center; gap:6px; border:1px solid var(--border); border-radius:8px; padding:0 10px; background:var(--surface-2); }
    .it-amount:focus-within { border-color:var(--accent-ink); box-shadow:0 0 0 1px var(--accent-ink), 0 0 0 4px var(--accent-soft); }
    .it-cur { font-size:11px; font-weight:700; color:var(--text-2); letter-spacing:.3px; }
    .it-price { width:82px; border:none !important; background:transparent !important; text-align:right; padding:8px 0 !important; }
    .it-price:focus, .it-price:focus-visible { box-shadow:none !important; outline:none; }
    .it-icon { width:36px; height:36px; flex-shrink:0; border:1px solid var(--border); background:var(--surface); border-radius:8px; color:var(--text-3); cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:12px; transition:.15s; }
    .it-icon:hover { color:var(--accent-ink); border-color:var(--accent); background:var(--accent-soft); }
    .it-icon.it-del:hover, .it-icon.cf-del:hover { color:var(--error); border-color:var(--error); }
    .it-card.open .it-icon.it-more { color:var(--accent-ink); border-color:var(--accent); background:var(--accent-soft); }
    .it-controls { display:flex; flex-wrap:wrap; align-items:center; gap:18px; padding:12px; border-top:1px dashed var(--border); }
    .it-switch { display:inline-flex; align-items:center; gap:8px; font-size:12px; font-weight:600; color:var(--text-2); cursor:pointer; user-select:none; min-height:24px; }
    .it-stockwrap { display:inline-flex; align-items:center; gap:8px; font-size:12px; color:var(--text-2); margin-left:auto; }
    .it-stockwrap input { width:80px; }
    /* div only: the "More options" button shares the it-more class */
    div.it-more { display:none; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:12px; padding:14px; background:var(--surface-2); border-top:1px solid var(--border); border-radius:0 0 12px 12px; }
    .it-card.open div.it-more { display:grid; }
    .it-more label, .cf-opts label { font-size:11px; font-weight:600; color:var(--text-2); display:block; margin-bottom:4px; }
    .cf-opts { padding:0 12px 12px; }
    .bld-sw { position:relative; display:inline-block; width:38px; height:21px; flex-shrink:0; }
    .bld-sw input { opacity:0; width:0; height:0; position:absolute; margin:0; }
    .bld-sw .dot { position:absolute; inset:0; background:var(--input-border); border-radius:21px; transition:.2s; cursor:pointer; }
    .bld-sw input:focus-visible + .dot { outline:2px solid var(--accent-ink); outline-offset:2px; }
    .bld-sw .dot:before { content:''; position:absolute; height:15px; width:15px; left:3px; top:3px; background:#fff; border-radius:50%; transition:.2s; }
    .bld-sw input:checked + .dot { background:var(--accent-fill); }
    .bld-sw input:checked + .dot:before { transform:translateX(17px); }
</style>
<script>
    // Checkout builders: Items + Custom fields (card based, drag-to-reorder) + live preview.
    (function () {
        function esc(v) { return (v == null ? '' : String(v)).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
        function dpOf() { return DP[cur] != null ? DP[cur] : 2; }
        function stepOf() { var d = dpOf(); return d === 0 ? '1' : (1 / Math.pow(10, d)).toFixed(d); }
        function money(v) { var d = dpOf(); return (parseFloat(v) || 0).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d }); }
        function num(v) { return parseInt(v) || 0; }
        function swCtl(cls, on) { return '<span class="bld-sw"><input type="checkbox" class="' + cls + '"' + (on ? ' checked' : '') + '><span class="dot"></span></span>'; }
        var fldSeq = 0;
        function fld(label, inner) { var id = 'bld_f' + (++fldSeq); return '<div><label for="' + id + '">' + label + '</label>' + inner.replace(/^<(input|select|textarea)\b/, '<$1 id="' + id + '"') + '</div>'; }
        function dnd(list, arr, sel, rerender) {
            var from = null;
            list.addEventListener('dragstart', function (e) { var g = e.target.closest('.' + sel + '-grip'); if (!g) return; var card = g.closest('.' + sel + '-card'); from = +card.dataset.i; card.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', ''); e.dataTransfer.setDragImage(card, 18, 18); } catch (_) {} });
            list.addEventListener('dragend', function () { var d = list.querySelector('.dragging'); if (d) d.classList.remove('dragging'); from = null; });
            list.addEventListener('dragover', function (e) { if (from != null) e.preventDefault(); });
            list.addEventListener('drop', function (e) { if (from == null) return; e.preventDefault(); var card = e.target.closest('.' + sel + '-card'); if (!card) return; var to = +card.dataset.i; if (to !== from) { var m = arr.splice(from, 1)[0]; arr.splice(to, 0, m); rerender(); } from = null; });
        }
        var items, SYM, DP = {}, cur, fields;

        // ── ITEMS ──
        var ILIST = document.getElementById('itemsList');
        if (ILIST) {
            var CUR = <?= json_encode(array_values(array_column($curList, 'code'))) ?>;
            SYM = <?= json_encode(array_combine(array_column($curList, 'code'), array_column($curList, 'symbol'))) ?>;
            DP = <?= json_encode(array_combine(array_column($curList, 'code'), array_map('currency_decimals', array_column($curList, 'code')))) ?>;
            cur = CUR[0];
            var iInput = document.getElementById('ciInput');
            items = (<?= $pgItemsJson !== '' ? $pgItemsJson : '[]' ?> || []).map(function (it) {
                return { name: it.name || '', prices: it.prices || {}, offers: it.offers || {}, badge: it.badge || '', badge_color: it.badge_color || '#7c3aed', subtitle: it.subtitle || '', qty_enabled: it.qty_enabled ? 1 : 0, stock_enabled: it.stock_enabled ? 1 : 0, coming_soon: it.coming_soon ? 1 : 0, stock_qty: num(it.stock_qty), delivery_type: it.delivery_type || 'none', delivery_content: it.delivery_content || '' };
            });
            var blankItem = function () { return { name: '', prices: {}, offers: {}, badge: '', badge_color: '#7c3aed', subtitle: '', qty_enabled: 1, stock_enabled: 0, coming_soon: 0, stock_qty: 0, delivery_type: 'none', delivery_content: '' }; };
            var itemCard = function (it, i) {
                var d = document.createElement('div'); d.className = 'it-card'; d.dataset.i = i;
                d.innerHTML =
                    '<div class="it-head">' +
                        '<span class="it-grip" draggable="true" title="Drag to reorder"><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></span>' +
                        '<input class="form-input it-name" value="' + esc(it.name) + '" placeholder="Item name" aria-label="Item ' + (i + 1) + ' name">' +
                        '<div class="it-amount"><span class="it-cur" aria-hidden="true">' + esc(cur) + '</span><input class="form-input it-price" type="number" step="' + stepOf() + '" min="0" value="' + (it.prices[cur] != null ? esc(it.prices[cur]) : '') + '" placeholder="' + money(0) + '" aria-label="Item ' + (i + 1) + ' price in ' + esc(cur) + '"></div>' +
                        '<button type="button" class="it-icon it-more" title="More options" aria-label="More options for item ' + (i + 1) + '" aria-expanded="false"><i class="fa-solid fa-sliders" aria-hidden="true"></i></button>' +
                        '<button type="button" class="it-icon it-dup" title="Duplicate" aria-label="Duplicate item ' + (i + 1) + '"><i class="fa-solid fa-copy" aria-hidden="true"></i></button>' +
                        '<button type="button" class="it-icon it-del" title="Delete" aria-label="Delete item ' + (i + 1) + '"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>' +
                    '</div>' +
                    '<div class="it-controls">' +
                        '<label class="it-switch">' + swCtl('it-qty', it.qty_enabled) + ' Buyer can change quantity</label>' +
                        '<label class="it-switch">' + swCtl('it-stock', it.stock_enabled) + ' Track stock</label>' +
                        '<label class="it-switch">' + swCtl('it-coming', it.coming_soon) + ' Coming soon</label>' +
                        '<label class="it-stockwrap"' + (it.stock_enabled ? '' : ' style="display:none;"') + '>In stock <input class="form-input it-stockqty" type="number" min="0" value="' + num(it.stock_qty) + '"></label>' +
                    '</div>' +
                    '<div class="it-more">' +
                        fld('Badge text', '<input class="form-input it-badge" value="' + esc(it.badge) + '" placeholder="e.g. Best value">') +
                        fld('Badge colour', '<input class="form-input it-badgecolor" type="color" value="' + esc(it.badge_color || '#7c3aed') + '" style="height:38px;padding:3px;">') +
                        fld('Short description', '<input class="form-input it-subtitle" value="' + esc(it.subtitle) + '" placeholder="One line about the item">') +
                        fld('Sale price (' + esc(cur) + ')', '<input class="form-input it-offer" type="number" step="' + stepOf() + '" min="0" value="' + (it.offers[cur] != null ? esc(it.offers[cur]) : '') + '" placeholder="Optional. Crosses out the price">') +
                        fld('Delivery', '<select class="form-input it-deltype"><option value="none"' + (it.delivery_type === 'none' ? ' selected' : '') + '>None (you deliver it)</option><option value="download"' + (it.delivery_type === 'download' ? ' selected' : '') + '>Download or link</option><option value="text"' + (it.delivery_type === 'text' ? ' selected' : '') + '>Licence text</option></select>') +
                        '<div style="grid-column:1/-1;">' + fld('What the buyer gets (shown after payment and emailed)', '<textarea class="form-input it-delcontent" rows="2" placeholder="A link or text for the buyer">' + esc(it.delivery_content) + '</textarea>') + '</div>' +
                    '</div>';
                return d;
            };
            var renderItems = function () {
                var cnt = document.getElementById('ciCount'); if (cnt) cnt.textContent = items.length ? '(' + items.length + ')' : '';
                ILIST.innerHTML = '';
                if (!items.length) { ILIST.innerHTML = '<div class="bld-empty"><i class="fa-solid fa-box-open" style="display:block;font-size:20px;margin:0 auto 8px;opacity:.5;" aria-hidden="true"></i>No items yet. Add what the buyer can pay for.</div>'; renderPreview(); return; }
                items.forEach(function (it, i) { ILIST.appendChild(itemCard(it, i)); });
                renderPreview();
            };
            ILIST.addEventListener('input', function (e) {
                var card = e.target.closest('.it-card'); if (!card) return; var it = items[+card.dataset.i]; if (!it) return; var t = e.target;
                if (t.classList.contains('it-name')) it.name = t.value;
                else if (t.classList.contains('it-price')) { if (t.value === '') delete it.prices[cur]; else it.prices[cur] = parseFloat(t.value) || 0; }
                else if (t.classList.contains('it-stockqty')) it.stock_qty = num(t.value);
                else if (t.classList.contains('it-badge')) it.badge = t.value;
                else if (t.classList.contains('it-badgecolor')) it.badge_color = t.value;
                else if (t.classList.contains('it-subtitle')) it.subtitle = t.value;
                else if (t.classList.contains('it-offer')) { if (t.value === '') delete it.offers[cur]; else it.offers[cur] = parseFloat(t.value) || 0; }
                else if (t.classList.contains('it-delcontent')) it.delivery_content = t.value;
                renderPreview();
            });
            ILIST.addEventListener('change', function (e) {
                var card = e.target.closest('.it-card'); if (!card) return; var it = items[+card.dataset.i]; if (!it) return; var t = e.target;
                if (t.classList.contains('it-qty')) it.qty_enabled = t.checked ? 1 : 0;
                else if (t.classList.contains('it-stock')) { it.stock_enabled = t.checked ? 1 : 0; var w = card.querySelector('.it-stockwrap'); if (w) w.style.display = t.checked ? '' : 'none'; }
                else if (t.classList.contains('it-coming')) it.coming_soon = t.checked ? 1 : 0;
                else if (t.classList.contains('it-deltype')) it.delivery_type = t.value;
                renderPreview();
            });
            ILIST.addEventListener('click', function (e) {
                var btn = e.target.closest('button'); if (!btn) return; var card = btn.closest('.it-card'); if (!card) return; var i = +card.dataset.i;
                if (btn.classList.contains('it-more')) { card.classList.toggle('open'); btn.setAttribute('aria-expanded', card.classList.contains('open') ? 'true' : 'false'); }
                else if (btn.classList.contains('it-dup')) { items.splice(i + 1, 0, JSON.parse(JSON.stringify(items[i]))); renderItems(); }
                else if (btn.classList.contains('it-del')) { items.splice(i, 1); renderItems(); }
            });
            dnd(ILIST, items, 'it', function () { renderItems(); });
            document.getElementById('ciAdd').addEventListener('click', function () { items.push(blankItem()); renderItems(); });
            var curSel = document.getElementById('ciCurrency');
            if (curSel) curSel.addEventListener('change', function () { cur = curSel.value; renderItems(); });
            iInput.closest('form').addEventListener('submit', function () { iInput.value = JSON.stringify(items.filter(function (it) { return (it.name || '').trim(); })); });
            renderItems();
        }

        // ── CUSTOM FIELDS ──
        var CLIST = document.getElementById('cfList');
        if (CLIST) {
            var cInput = document.getElementById('cfInput');
            var TYPES = { text: 'Text', textarea: 'Paragraph', email: 'Email', number: 'Number', select: 'Dropdown' };
            fields = (<?= $pgCustomJson !== '' ? $pgCustomJson : '[]' ?> || []).map(function (f) { return { label: f.label || '', type: f.type || 'text', required: f.required ? 1 : 0, options: f.options || [] }; });
            var blankField = function () { return { label: '', type: 'text', required: 0, options: [] }; };
            var fieldCard = function (f, i) {
                var d = document.createElement('div'); d.className = 'cf-card'; d.dataset.i = i;
                var opts = Object.keys(TYPES).map(function (x) { return '<option value="' + x + '"' + (f.type === x ? ' selected' : '') + '>' + TYPES[x] + '</option>'; }).join('');
                d.innerHTML =
                    '<div class="cf-head">' +
                        '<span class="cf-grip" draggable="true" title="Drag to reorder"><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></span>' +
                        '<input class="form-input cf-label" value="' + esc(f.label) + '" placeholder="Field label" aria-label="Field ' + (i + 1) + ' label">' +
                        '<select class="form-input cf-type" style="width:auto;" aria-label="Field ' + (i + 1) + ' type">' + opts + '</select>' +
                        '<label class="it-switch">' + swCtl('cf-req', f.required) + ' Required</label>' +
                        '<button type="button" class="it-icon cf-dup" title="Duplicate" aria-label="Duplicate field ' + (i + 1) + '"><i class="fa-solid fa-copy" aria-hidden="true"></i></button>' +
                        '<button type="button" class="it-icon cf-del" title="Delete" aria-label="Delete field ' + (i + 1) + '"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>' +
                    '</div>' +
                    '<div class="cf-opts"' + (f.type === 'select' ? '' : ' style="display:none;"') + '>' + fld('Dropdown choices, separated by commas', '<input class="form-input cf-options" value="' + esc((f.options || []).join(', ')) + '" placeholder="Small, Medium, Large">') + '</div>';
                return d;
            };
            var renderFields = function () {
                CLIST.innerHTML = '';
                if (!fields.length) { CLIST.innerHTML = '<div class="bld-empty">No extra fields. The checkout always asks for name, phone and email.</div>'; renderPreview(); return; }
                fields.forEach(function (f, i) { CLIST.appendChild(fieldCard(f, i)); });
                renderPreview();
            };
            CLIST.addEventListener('input', function (e) {
                var card = e.target.closest('.cf-card'); if (!card) return; var f = fields[+card.dataset.i]; if (!f) return; var t = e.target;
                if (t.classList.contains('cf-label')) f.label = t.value;
                else if (t.classList.contains('cf-options')) f.options = t.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
                renderPreview();
            });
            CLIST.addEventListener('change', function (e) {
                var card = e.target.closest('.cf-card'); if (!card) return; var f = fields[+card.dataset.i]; if (!f) return; var t = e.target;
                if (t.classList.contains('cf-type')) { f.type = t.value; var o = card.querySelector('.cf-opts'); if (o) o.style.display = t.value === 'select' ? '' : 'none'; }
                else if (t.classList.contains('cf-req')) f.required = t.checked ? 1 : 0;
                renderPreview();
            });
            CLIST.addEventListener('click', function (e) {
                var btn = e.target.closest('button'); if (!btn) return; var card = btn.closest('.cf-card'); if (!card) return; var i = +card.dataset.i;
                if (btn.classList.contains('cf-dup')) { fields.splice(i + 1, 0, JSON.parse(JSON.stringify(fields[i]))); renderFields(); }
                else if (btn.classList.contains('cf-del')) { fields.splice(i, 1); renderFields(); }
            });
            dnd(CLIST, fields, 'cf', function () { renderFields(); });
            document.getElementById('cfAdd').addEventListener('click', function () { fields.push(blankField()); renderFields(); });
            cInput.closest('form').addEventListener('submit', function () {
                cInput.value = JSON.stringify(fields.filter(function (f) { return (f.label || '').trim(); }).map(function (f) { return { label: f.label, type: f.type, required: f.required ? 1 : 0, options: f.type === 'select' ? f.options : [] }; }));
            });
            renderFields();
        }

        // ── LIVE PREVIEW ──
        function renderPreview() {
            var prev = document.getElementById('coPreview'); if (!prev) return;
            var hasItems = !!items, sym = hasItems ? (SYM[cur] || cur) : '';
            var headingEl = document.getElementById('coHeading');
            var heading = headingEl ? headingEl.value.trim() : '';
            // Only methods that are ticked, turned on in Settings, and can charge the previewed currency
            var gws = Array.prototype.slice.call(document.querySelectorAll('#coGateways input:checked')).filter(function (c) {
                if (c.dataset.on !== '1') return false;
                var only = (c.dataset.currencies || '').split(',').filter(Boolean);
                return !only.length || !cur || only.indexOf(String(cur).toUpperCase()) !== -1;
            }).map(function (c) { return c.dataset.label; });
            var flds = (fields || []).filter(function (f) { return (f.label || '').trim(); });
            var rows = '', subtotal = 0;
            (hasItems ? items : []).forEach(function (it) {
                if (!(it.name || '').trim()) return;
                var price = parseFloat(it.prices[cur]) || 0;
                var offer = (it.offers[cur] != null && it.offers[cur] !== '') ? parseFloat(it.offers[cur]) : null;
                var onSale = offer != null && offer < price, eff = onSale ? offer : price, free = eff <= 0;
                var avail = !it.coming_soon && (!it.stock_enabled || num(it.stock_qty) > 0);
                var priceHtml = onSale ? '<span style="text-decoration:line-through;color:var(--text-3);">' + sym + ' ' + money(price) + '</span> <span style="color:var(--success);font-weight:700;">' + sym + ' ' + money(eff) + '</span>' : '<span style="font-weight:700;color:' + (free ? 'var(--success)' : 'var(--accent-ink)') + ';">' + sym + ' ' + money(eff) + '</span>';
                var qtyCell, amtCell;
                if (it.coming_soon) { qtyCell = '<span style="color:var(--info);font-weight:600;">Coming soon</span>'; amtCell = '—'; }
                else if (!avail) { qtyCell = '<span style="color:var(--error);font-weight:600;">Out of stock</span>'; amtCell = '—'; }
                else {
                    subtotal += eff;
                    qtyCell = it.qty_enabled ? '<span style="display:inline-flex;align-items:center;border:1px solid var(--border);border-radius:6px;overflow:hidden;font-size:12px;"><span style="padding:2px 8px;background:var(--surface-2);">−</span><span style="padding:2px 12px;">1</span><span style="padding:2px 8px;background:var(--surface-2);">+</span></span>' : '1';
                    if (it.stock_enabled) qtyCell += '<div style="font-size:11px;color:var(--text-3);margin-top:2px;">' + num(it.stock_qty) + ' available</div>';
                    amtCell = free ? '<span style="color:var(--success);font-weight:700;">Free</span>' : '<span style="font-weight:700;">' + sym + ' ' + money(eff) + '</span>';
                }
                var badge = it.badge ? '<span style="display:inline-block;font-size:9px;font-weight:700;text-transform:uppercase;color:#fff;background:' + esc(it.badge_color || '#7c3aed') + ';padding:2px 6px;border-radius:4px;margin-bottom:4px;">' + esc(it.badge) + '</span><br>' : '';
                rows += '<tr style="border-top:1px solid var(--border);">' +
                    '<td style="padding:10px 8px;vertical-align:top;">' + badge + '<div style="font-weight:600;">' + esc(it.name) + '</div><div style="margin-top:2px;">' + priceHtml + '</div>' + (it.subtitle ? '<div style="font-size:11px;color:var(--text-3);margin-top:2px;">' + esc(it.subtitle) + '</div>' : '') + '</td>' +
                    '<td style="padding:10px 8px;text-align:center;vertical-align:top;">' + qtyCell + '</td>' +
                    '<td style="padding:10px 8px;text-align:right;vertical-align:top;">' + amtCell + '</td></tr>';
            });
            var h = '';
            if (heading) h += '<h3 style="font-size:18px;font-weight:800;margin:0 0 12px;">' + esc(heading) + '</h3>';
            ['Name', 'Mobile number', 'Email'].forEach(function (l) { h += '<label style="display:block;margin-bottom:10px;"><span style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">' + l + ' <span style="color:var(--error)" aria-hidden="true">*</span></span><input disabled class="form-input" style="background:var(--surface);" aria-label="' + l + '"></label>'; });
            flds.forEach(function (f) { h += '<label style="display:block;margin-bottom:10px;"><span style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">' + esc(f.label) + (f.required ? ' <span style="color:var(--error)" aria-hidden="true">*</span>' : '') + '</span><input disabled class="form-input" style="background:var(--surface);" aria-label="' + esc(f.label) + '"></label>'; });
            h += '<table style="width:100%;border-collapse:collapse;font-size:13px;margin:10px 0 14px;"><thead><tr style="text-align:left;color:var(--text-2);font-size:12px;"><th style="padding:6px 8px;">Item</th><th style="padding:6px 8px;text-align:center;">Qty</th><th style="padding:6px 8px;text-align:right;">Amount</th></tr></thead><tbody>' + (rows || '<tr><td colspan="3" style="padding:16px;text-align:center;color:var(--text-3);">Add an item to see it here</td></tr>') + '</tbody></table>';
            var gwOff = document.querySelectorAll('#coGateways input:checked').length - gws.length;
            if (gws.length) { h += '<div style="font-weight:700;font-size:12px;margin-bottom:6px;">Payment method</div>'; gws.forEach(function (g, i) { h += '<label style="display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid ' + (i === 0 ? 'var(--accent)' : 'var(--border)') + ';border-radius:10px;margin-bottom:6px;"><input type="radio" disabled' + (i === 0 ? ' checked' : '') + '><span style="font-weight:600;font-size:13px;">' + esc(g) + '</span></label>'; }); }
            else { h += '<div style="font-size:12px;color:var(--error);margin-bottom:6px;">No payment method is available for this currency. Turn one on in Settings, Payment gateways.</div>'; }
            if (gwOff > 0) { h += '<div style="font-size:12px;color:var(--text-3);margin-bottom:6px;">' + gwOff + (gwOff === 1 ? ' ticked method is' : ' ticked methods are') + ' hidden: turned off in Settings or not available in ' + esc(cur || '') + '.</div>'; }
            h += '<div style="border-top:1px solid var(--border);margin-top:8px;padding-top:10px;display:flex;justify-content:space-between;font-size:13px;color:var(--text-2);"><span>Subtotal</span><span>' + sym + ' ' + money(subtotal) + '</span></div>';
            h += '<div style="display:flex;justify-content:space-between;font-weight:800;font-size:18px;margin-top:4px;"><span>Total</span><span>' + sym + ' ' + money(subtotal) + '</span></div>';
            h += '<button type="button" disabled style="width:100%;margin-top:14px;padding:13px;font-weight:700;border:none;border-radius:10px;background:#15803d;color:#fff;">Complete payment</button>';
            prev.innerHTML = h;
        }
        var headEl2 = document.getElementById('coHeading'); if (headEl2) headEl2.addEventListener('input', renderPreview);
        var gwBox2 = document.getElementById('coGateways'); if (gwBox2) gwBox2.addEventListener('change', renderPreview);
        renderPreview();
    })();
</script>
<script>
    // Preview page: post the current (unsaved) form to the preview endpoint in a new tab.
    function previewPage(btn) {
        var form = btn.closest('form');
        if (!form) return;
        var origAction = form.getAttribute('action');
        var origTarget = form.getAttribute('target');
        form.setAttribute('action', '<?= url('admin/store/pages/preview') ?>');
        form.setAttribute('target', '_blank');
        // requestSubmit fires the real submit event so the rich-text content + custom-fields JSON serialise first.
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else if (form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }))) {
            form.submit();
        }
        // Restore so the normal Save button still posts to the editor in this same tab.
        setTimeout(function () {
            if (origAction === null) form.removeAttribute('action'); else form.setAttribute('action', origAction);
            if (origTarget === null) form.removeAttribute('target'); else form.setAttribute('target', origTarget);
        }, 0);
    }
</script>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
