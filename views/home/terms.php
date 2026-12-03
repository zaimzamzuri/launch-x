<?php ob_start(); ?>
<div class="page">
    <div class="page-header">
        <h1 class="page-title"><?= te('Terms and conditions') ?></h1>
        <?php $updated = setting('terms_conditions_updated', ''); ?>
        <?php if ($updated && strtotime($updated)): ?>
        <div class="page-desc"><?= te('Last updated {date}', ['date' => local_date($updated, 'F j, Y')]) ?></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-body" style="line-height: 1.8; color: var(--text-2); font-size: 15px;">
            <?php
            $content = setting('terms_conditions');
            if (empty($content)) {
                echo "<p style='text-align:center; padding: 40px 0;'>" . te('Our terms and conditions are being written. Please check back soon.') . "</p>";
            } else {
                // Check if content looks like HTML
                if ($content === strip_tags($content)) {
                    echo nl2br(htmlspecialchars($content));
                } else {
                    echo $content;
                }
            }
            ?>
        </div>
    </div>

    <div style="margin-top: 24px; text-align: center;">
        <a href="<?= url('') ?>" class="btn btn-ghost"><?= te('Back to home') ?></a>
    </div>
</div>
<?php $content = ob_get_clean(); $tabTitle = t('Terms and conditions'); ?>
<?php require __DIR__ . '/../layout.php'; ?>
