<?php
// The discount code box in both checkout forms (_checkout.php, _checkout_items.php), shown only while
// a code could be used in the store. "Apply" asks store/coupon what the code takes off, and calls
// the form's handler; a link with ?code=SAVE20 fills it in and applies it. Defines LX_CODE(form, done).
$codeOn = Coupons::offered('store');
$codePrefill = $codeOn ? Coupons::normalize((string) ($_GET['code'] ?? '')) : '';
?>
<?php if ($codeOn): ?>
    <div style="margin:16px 0 4px;">
        <label for="coCode" style="display:block;font-weight:700;font-size:13px;margin-bottom:6px;color:var(--text-2);"><?= te('Discount code') ?> <span style="font-weight:400;"><?= te('(optional)') ?></span></label>
        <div style="display:flex;gap:8px;">
            <input id="coCode" type="text" name="coupon" class="form-input" value="<?= htmlspecialchars($codePrefill) ?>" maxlength="40" autocomplete="off"
                spellcheck="false" autocapitalize="characters" aria-describedby="coCodeMsg" style="flex:1;min-width:0;text-transform:uppercase;">
            <button type="button" id="coCodeApply" class="btn btn-ghost" style="border:1px solid var(--input-border);white-space:nowrap;"><?= te('Apply') ?></button>
        </div>
        <div id="coCodeMsg" role="status" aria-live="polite" style="font-size:12.5px;margin-top:6px;"></div>
    </div>
<?php endif; ?>
<script>
    window.LX_CODE = window.LX_CODE || function (form, done) {
        var input = document.getElementById('coCode'), btn = document.getElementById('coCodeApply'), msg = document.getElementById('coCodeMsg');
        if (!form || !input || !btn) return;
        var applied = '';
        function apply() {
            var typed = input.value.trim();
            if (typed === '') { applied = ''; msg.textContent = ''; done(null); return; }
            btn.disabled = true;
            var body = new FormData(form);
            fetch(<?= json_encode(url('store/coupon'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    applied = res && res.ok ? res.code : '';
                    msg.style.color = res && res.ok ? 'var(--success)' : 'var(--error)';
                    msg.textContent = res && res.message ? res.message : <?= json_encode(t("That code didn't work."), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
                    done(res && res.ok ? res : null);
                })
                .catch(function () { msg.style.color = 'var(--error)'; msg.textContent = <?= json_encode(t("The code couldn't be checked. Please try again."), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>; })
                .finally(function () { btn.disabled = false; });
        }
        btn.addEventListener('click', apply);
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); apply(); } });
        input.addEventListener('input', function () {
            // A changed code isn't applied yet: show the prices without it until Apply
            if (applied !== '' && input.value.trim().toUpperCase() !== applied) { applied = ''; msg.textContent = ''; done(null); }
        });
        if (input.value.trim() !== '') apply();
    };
</script>
