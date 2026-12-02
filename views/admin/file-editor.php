<?php ob_start(); ?>
<?php $tabTitle = 'Edit ' . basename((string) $path); ?>
<style>
    /* A plain-text editor with line numbers: no outside scripts on a page that can change files on the server */
    .fe-wrap { display: flex; height: min(70vh, 640px); background: var(--surface); border-bottom: 1px solid var(--border); }
    .fe-lines, .fe-text { font: 13px/1.6 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
    .fe-lines { flex: none; min-width: 3.5em; padding: 14px 10px 34px; margin: 0; text-align: right; color: var(--text-2); background: var(--surface-2);
        border-right: 1px solid var(--border); overflow: hidden; white-space: pre; user-select: none; }
    .fe-text { flex: 1; min-width: 0; margin: 0; padding: 14px; border: 0; border-radius: 0; resize: none; background: transparent; color: var(--text);
        white-space: pre; overflow: auto; tab-size: 4; }
    .fe-text.wrap { white-space: pre-wrap; overflow-wrap: anywhere; }
    .fe-text:focus { outline: none; }
    .fe-text:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: -2px; }
    .fe-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px 20px; flex-wrap: wrap; padding: 14px 20px; }
    .fe-meta { display: flex; gap: 8px 16px; align-items: center; flex-wrap: wrap; font-size: 12px; color: var(--text-2); }
</style>

<div class="page">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap;">
        <div style="min-width: 0;">
            <h1 class="page-title">Edit file</h1>
            <div class="page-desc" style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; overflow-wrap: anywhere;"><?= htmlspecialchars($path) ?></div>
        </div>
        <a href="<?= url('admin/file-manager?path=' . urlencode(dirname($path) === '.' ? '' : dirname($path))) ?>" class="btn btn-ghost" style="border: 1px solid var(--input-border);">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to files
        </a>
    </div>

    <div class="card" style="overflow: hidden;">
        <form action="<?= url('admin/file-manager/edit') ?>" method="POST" id="editForm" style="margin: 0;">
            <?php csrf_field(); ?>
            <input type="hidden" name="path" value="<?= htmlspecialchars($path) ?>">
            <div class="fe-wrap">
                <pre class="fe-lines" id="fe-lines" aria-hidden="true">1</pre>
                <textarea name="content" id="contentInput" class="fe-text" wrap="off" spellcheck="false" autocapitalize="off" autocomplete="off"
                    aria-label="File contents" aria-describedby="fe-keys"><?= htmlspecialchars($content) ?></textarea>
            </div>
            <div class="fe-bar">
                <div class="fe-meta">
                    <span class="badge badge-gray"><?= htmlspecialchars(strtoupper($ext ?: 'txt')) ?></span>
                    <span id="fe-pos" aria-live="off">Line 1, column 1</span>
                    <label style="display: inline-flex; align-items: center; gap: 6px; min-height: 32px; cursor: pointer;">
                        <input type="checkbox" id="fe-wrap"> Wrap long lines
                    </label>
                    <span id="fe-keys">Tab indents, Shift+Tab outdents. To leave the editor with the keyboard, press Esc, then Tab.</span>
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span id="fe-state" role="status" style="font-size: 12px; font-weight: 600; color: var(--text-2);"></span>
                    <button type="submit" class="btn btn-primary" title="Ctrl+S">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save changes
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        var ta = document.getElementById('contentInput'), lines = document.getElementById('fe-lines'),
            pos = document.getElementById('fe-pos'), state = document.getElementById('fe-state'),
            form = document.getElementById('editForm'), wrap = document.getElementById('fe-wrap');
        var saved = ta.value, shown = 0, leaving = false;

        function numbers() {
            var n = ta.value.split('\n').length;
            if (n === shown) return;
            shown = n;
            var s = [];
            for (var i = 1; i <= n; i++) s.push(i);
            lines.textContent = s.join('\n');
            lines.scrollTop = ta.scrollTop;
        }
        function where() {
            var before = ta.value.slice(0, ta.selectionStart).split('\n');
            pos.textContent = 'Line ' + before.length + ', column ' + (before[before.length - 1].length + 1);
        }
        function changed() {
            state.textContent = ta.value !== saved ? 'Not saved yet' : '';
        }

        ta.addEventListener('input', function () { numbers(); where(); changed(); });
        ta.addEventListener('scroll', function () { lines.scrollTop = ta.scrollTop; });
        ['click', 'keyup', 'select', 'focus'].forEach(function (ev) { ta.addEventListener(ev, where); });

        ta.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                form.requestSubmit();
                return;
            }
            if (e.key === 'Escape') { leaving = true; return; }
            if (e.key !== 'Tab' || e.ctrlKey || e.altKey || e.metaKey) { leaving = false; return; }
            if (leaving) { leaving = false; return; } // Esc, then Tab: move on to the next control
            e.preventDefault();
            var v = ta.value, start = ta.selectionStart, end = ta.selectionEnd;
            if (start === end && !e.shiftKey) {
                ta.setRangeText('    ', start, end, 'end');
            } else {
                // Indent or outdent every line the selection touches
                var from = v.lastIndexOf('\n', start - 1) + 1;
                var to = end > start && v[end - 1] === '\n' ? end - 1 : (v.indexOf('\n', end) === -1 ? v.length : v.indexOf('\n', end));
                var block = v.slice(from, to);
                var out = e.shiftKey ? block.replace(/^(?: {1,4}|\t)/gm, '') : block.replace(/^/gm, '    ');
                ta.setRangeText(out, from, to, start === end ? 'end' : 'select');
            }
            ta.dispatchEvent(new Event('input'));
        });

        wrap.addEventListener('change', function () {
            ta.classList.toggle('wrap', wrap.checked);
            ta.setAttribute('wrap', wrap.checked ? 'soft' : 'off');
            lines.hidden = wrap.checked; // numbers can't follow wrapped lines
        });

        form.addEventListener('submit', function () { saved = ta.value; });
        window.addEventListener('beforeunload', function (e) {
            if (ta.value !== saved) { e.preventDefault(); e.returnValue = ''; }
        });

        numbers();
    })();
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
