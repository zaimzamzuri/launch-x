<?php ob_start(); $tabTitle = 'Invoice ' . $inv['number']; ?>
<?php
$b = $buyer + ['name' => '', 'contact' => '', 'email' => '', 'address' => '', 'country' => '', 'tax_id' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // show what was typed after an error
    $b = ['name' => (string) ($_POST['billing_name'] ?? ''), 'contact' => (string) ($_POST['buyer_contact'] ?? ''), 'email' => (string) ($_POST['buyer_email'] ?? ''),
        'address' => (string) ($_POST['billing_address'] ?? ''), 'country' => (string) ($_POST['billing_country'] ?? ''), 'tax_id' => (string) ($_POST['tax_id'] ?? '')];
}
?>
<div class="page" style="max-width: 680px;">
    <div class="page-header">
        <h1 class="page-title">Correct the buyer on <?= htmlspecialchars($inv['number']) ?></h1>
        <div class="page-desc">For a typo or a missing company name or tax ID. The amounts, the lines and the number stay as issued. The change goes in the activity log.</div>
    </div>
    <?php if ($error): ?><div class="alert alert-error" role="alert" style="margin-bottom: 16px;"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="POST" action="<?= url('admin/invoices/' . (int) $inv['id']) ?>" class="card">
        <div class="card-body">
            <?php csrf_field(); ?>
            <div class="form-group"><label for="ie-name" class="form-label">Name or company</label>
                <input id="ie-name" type="text" name="billing_name" class="form-input" maxlength="190" required value="<?= htmlspecialchars($b['name']) ?>"></div>
            <div class="form-group"><label for="ie-contact" class="form-label">Contact person <span style="font-weight: 400; color: var(--text-2);">(optional)</span></label>
                <input id="ie-contact" type="text" name="buyer_contact" class="form-input" maxlength="190" value="<?= htmlspecialchars($b['contact']) ?>"></div>
            <div class="form-group"><label for="ie-email" class="form-label">Email</label>
                <input id="ie-email" type="email" name="buyer_email" class="form-input" maxlength="190" value="<?= htmlspecialchars($b['email']) ?>"></div>
            <div class="form-group"><label for="ie-addr" class="form-label">Address</label>
                <textarea id="ie-addr" name="billing_address" class="form-input" rows="3" maxlength="500"><?= htmlspecialchars($b['address']) ?></textarea></div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 14px;">
                <div class="form-group"><label for="ie-country" class="form-label">Country</label>
                    <select id="ie-country" name="billing_country" class="form-input">
                        <option value="">Not given</option>
                        <?php foreach (countries() as $cc => $c): ?><option value="<?= $cc ?>" <?= strtoupper($b['country']) === $cc ? 'selected' : '' ?>><?= htmlspecialchars($c[0]) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="form-group"><label for="ie-taxid" class="form-label"><?= htmlspecialchars(Tax::idLabel()) ?></label>
                    <input id="ie-taxid" type="text" name="tax_id" class="form-input" maxlength="64" value="<?= htmlspecialchars($b['tax_id']) ?>"></div>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="submit" class="btn btn-primary">Save the buyer</button>
                <a href="<?= htmlspecialchars(Invoices::url($inv)) ?>" target="_blank" rel="noopener" class="btn btn-ghost" style="border: 1px solid var(--input-border);">View the invoice</a>
                <a href="<?= url('admin/invoices') ?>" class="btn btn-ghost">Cancel</a>
            </div>
        </div>
    </form>
</div>
<?php $content = ob_get_clean(); require ROOT_PATH . '/views/layout.php'; ?>
