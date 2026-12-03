<?php
/** @var array $limits */
/** @var array $tiers */
/** @var array $unlisted */
ob_start();
$tabTitle = 'Plan limits';
$billing = setting('billing_enabled', '1') === '1';
$example = $limits[0]['key'] ?? 'api_calls';
$exampleSwitch = '';
foreach ($limits as $l) {
    if ($l['kind'] === 'switch') {
        $exampleSwitch = $l['key'];
        break;
    }
}
$tierHelp = [
    'free' => 'Members with no plan, or whose plan ended',
    'paid' => $billing ? 'Access with no plan: lifetime access, or days an admin gave' : 'Billing is off, so everyone has access',
];
if ($billing && setting('pricing_model', 'flexible') !== 'fixed') {
    $tierHelp['paid'] = 'Members who paid by the day, and other access with no plan';
}
?>
<style>
    .lm-wrap { overflow-x: auto; }
    .lm-grid { width: 100%; border-collapse: collapse; }
    .lm-grid th { padding: 12px 8px; text-align: left; font-size: 12px; color: var(--text-2); font-weight: 700; vertical-align: bottom; }
    .lm-grid th small { display: block; font-weight: 500; font-size: 11.5px; color: var(--text-2); margin-top: 2px; max-width: 150px; }
    .lm-grid td { padding: 12px 8px; border-top: 1px solid var(--border); vertical-align: top; }
    .lm-grid th:first-child, .lm-grid td:first-child { padding-left: 20px; }
    .lm-grid th:last-child, .lm-grid td:last-child { padding-right: 20px; }
    .lm-name { min-width: 190px; width: 24%; }
    .lm-name input[type=text] { font-weight: 700; }
    .lm-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-top: 8px; font-size: 12px; color: var(--text-2); }
    .lm-key { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; color: var(--text); background: var(--surface-2); border: 1px solid var(--border); border-radius: 6px; padding: 1px 6px; }
    .lm-kind { display: inline-flex; align-items: center; gap: 5px; }
    .lm-cards { display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
    .lm-num { width: 100%; min-width: 88px; max-width: 150px; font-variant-numeric: tabular-nums; }
    .lm-num::placeholder { color: var(--text-2); opacity: 1; }
    .lm-sw { display: inline-flex; align-items: center; gap: 8px; min-height: 40px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--text); }
    .lm-sw input { width: 18px; height: 18px; accent-color: var(--accent-fill); }
    .lm-tl { display: none; }
    .lm-del { color: var(--error); border-color: color-mix(in srgb, var(--error) 35%, var(--border)); padding: 6px 10px; min-width: 36px; min-height: 36px; }
    .lm-del:hover { background: var(--error-soft); }
    .lm-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 20px; border-top: 1px solid var(--border); font-size: 12.5px; color: var(--text-2); }
    .lm-kinds { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); gap: 10px; }
    .lm-kinds label { display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; border: 1px solid var(--input-border); border-radius: 12px; cursor: pointer; background: var(--surface); }
    .lm-kinds label:has(input:checked) { border-color: var(--accent-ink); box-shadow: 0 0 0 1px var(--accent-ink) inset; }
    .lm-kinds input { margin-top: 3px; accent-color: var(--accent-fill); }
    .lm-kinds b { display: block; font-size: 14px; color: var(--text); }
    .lm-kinds span { display: block; font-size: 12.5px; color: var(--text-2); margin-top: 2px; }
    .lm-code { margin: 0; padding: 16px 18px; background: var(--surface-2); border: 1px solid var(--border); border-radius: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; line-height: 1.65; color: var(--text); overflow-x: auto; white-space: pre; }
    .lm-code .c { color: var(--text-2); }
    .lm-empty { padding: 36px 24px; text-align: center; color: var(--text-2); }
    .lm-empty b { display: block; color: var(--text); font-size: 16px; margin-bottom: 6px; }
    @media (max-width: 760px) {
        .lm-grid thead { display: none; }
        .lm-grid, .lm-grid tbody, .lm-grid tr, .lm-grid td { display: block; width: 100%; }
        .lm-grid tr { border-top: 1px solid var(--border); padding: 8px 0 12px; }
        .lm-grid td { border-top: 0; border-bottom: 0; padding: 6px 16px; }
        .lm-grid td.lm-v { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .lm-tl { display: block; font-size: 13px; font-weight: 600; color: var(--text-2); min-width: 0; }
        .lm-num { width: 140px; min-width: 0; flex-shrink: 0; }
        .lm-grid th:first-child, .lm-grid td:first-child, .lm-grid th:last-child, .lm-grid td:last-child { padding-left: 16px; padding-right: 16px; }
        .lm-grid td.lm-v + td.lm-v { border-top: 1px dashed var(--border); }
        .lm-grid td:last-child { padding-top: 10px; }
        .lm-name { min-width: 0; }
    }
</style>
<div class="page">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title">Plan limits</h1>
            <div class="page-desc">What each plan includes: API calls a month, projects in all, or a feature that's on or off. Plan cards list them, members follow theirs on a Usage page, and your code checks them in one line.</div>
        </div>
        <?php if ($billing): ?>
            <a href="<?= url('admin/plans') ?>" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><i class="fas fa-tags" aria-hidden="true"></i> Plans</a>
        <?php endif; ?>
    </div>

    <?php if ($limits): ?>
    <form method="POST" action="<?= url('admin/limits') ?>" class="card" style="margin-top: 8px;">
        <?php csrf_field(); ?>
        <div class="card-header">
            <h2 class="card-title" style="margin: 0;">What each plan includes</h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="lm-wrap">
                <table class="lm-grid">
                    <thead>
                        <tr>
                            <th scope="col">Limit</th>
                            <?php foreach ($tiers as $tier => $label): ?>
                                <th scope="col"><?= htmlspecialchars($label) ?><?php if (isset($tierHelp[$tier])): ?><small><?= htmlspecialchars($tierHelp[$tier]) ?></small><?php endif; ?></th>
                            <?php endforeach; ?>
                            <th scope="col"><span class="sr-only">Remove</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($limits as $l): $id = (int) $l['id']; $switch = $l['kind'] === 'switch'; ?>
                            <tr id="limit-<?= htmlspecialchars($l['key']) ?>">
                                <td class="lm-name">
                                    <label class="sr-only" for="lm-label-<?= $id ?>">Name members read for <?= htmlspecialchars($l['key']) ?></label>
                                    <input type="text" id="lm-label-<?= $id ?>" name="label[<?= $id ?>]" value="<?= htmlspecialchars($l['label']) ?>" maxlength="100" required class="form-input">
                                    <div class="lm-meta">
                                        <code class="lm-key" title="The key your code uses"><?= htmlspecialchars($l['key']) ?></code>
                                        <span class="lm-kind"><i class="fas <?= $l['kind'] === 'monthly' ? 'fa-rotate' : ($switch ? 'fa-toggle-on' : 'fa-layer-group') ?>" aria-hidden="true"></i> <?= htmlspecialchars(Limits::KINDS[$l['kind']] ?? $l['kind']) ?></span>
                                        <input type="hidden" name="on_cards[<?= $id ?>]" value="0">
                                        <label class="lm-cards"><input type="checkbox" name="on_cards[<?= $id ?>]" value="1" <?= (int) $l['on_cards'] ? 'checked' : '' ?>> On plan cards</label>
                                    </div>
                                </td>
                                <?php foreach ($tiers as $tier => $label): $v = Limits::tierValue($l, $tier); $fid = 'lm-' . $id . '-' . $tier; ?>
                                    <td class="lm-v">
                                        <?php if ($switch): ?>
                                            <span class="lm-tl" aria-hidden="true"><?= htmlspecialchars($label) ?></span>
                                            <input type="hidden" name="v[<?= $id ?>][<?= $tier ?>]" value="0">
                                            <label class="lm-sw"><input type="checkbox" name="v[<?= $id ?>][<?= $tier ?>]" value="1" <?= $v === null || $v > 0 ? 'checked' : '' ?> aria-label="<?= htmlspecialchars($l['label'] . ', ' . $label) ?>"> Included</label>
                                        <?php else: ?>
                                            <label class="lm-tl" for="<?= $fid ?>"><?= htmlspecialchars($label) ?></label>
                                            <input type="number" min="0" max="<?= Limits::MAX ?>" step="1" inputmode="numeric" id="<?= $fid ?>" name="v[<?= $id ?>][<?= $tier ?>]"
                                                value="<?= $v === null ? '' : (int) $v ?>" placeholder="No limit" class="form-input lm-num"
                                                aria-label="<?= htmlspecialchars($l['label'] . ', ' . $label . ($l['kind'] === 'monthly' ? ', each month' : '')) ?>">
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td style="text-align: right;">
                                    <button type="submit" class="btn btn-ghost lm-del" formaction="<?= url('admin/limits/' . $id . '/delete') ?>" formnovalidate
                                        onclick="return confirm(<?= htmlspecialchars(json_encode('Remove ' . $l['label'] . '? It will have no limit. What members used stays counted.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES) ?>);"
                                        aria-label="Remove <?= htmlspecialchars($l['label']) ?>"><i class="far fa-trash-alt" aria-hidden="true"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="lm-foot">
            <span>An empty box is no limit. Each person on a team plan gets the plan's limits, counted on their own.</span>
            <button type="submit" class="btn btn-primary">Save limits</button>
        </div>
    </form>
    <?php endif; ?>

    <form method="POST" action="<?= url('admin/limits/new') ?>" class="card" style="margin-top: 20px;" id="add">
        <?php csrf_field(); ?>
        <div class="card-header">
            <h2 class="card-title" style="margin: 0;"><?= $limits ? 'Add a limit' : 'Add your first limit' ?></h2>
        </div>
        <div class="card-body">
            <?php if (!$limits): ?>
                <p style="margin: 0 0 16px; color: var(--text-2); font-size: 14px;">Say what sets your plans apart: <b style="color: var(--text);">500 exports a month</b> on Free and 10,000 on Pro, <b style="color: var(--text);">3 projects</b> or 50, or a <b style="color: var(--text);">custom domain</b> only on Business. LaunchX keeps each member's count, shows it to them, and tells them when they reach it.</p>
            <?php endif; ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr)); gap: 14px;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="lm-new-label">Name members read</label>
                    <input type="text" id="lm-new-label" name="label" maxlength="100" required class="form-input" placeholder="API calls">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="lm-new-key">Key your code uses</label>
                    <input type="text" id="lm-new-key" name="key" maxlength="40" pattern="[a-z][a-z0-9_]*" class="form-input" placeholder="Made from the name: api_calls" aria-describedby="lm-new-key-help" style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace;">
                    <div id="lm-new-key-help" style="font-size: 12px; color: var(--text-2); margin-top: 4px;">Lowercase letters, digits and _. It can't change later.</div>
                </div>
            </div>
            <fieldset style="border: 0; padding: 0; margin: 16px 0 0;">
                <legend class="form-label" style="margin-bottom: 8px;">How it counts</legend>
                <div class="lm-kinds">
                    <label><input type="radio" name="kind" value="monthly" checked><span><b>Each month</b><span>Starts again on the 1st: API calls, exports, messages sent.</span></span></label>
                    <label><input type="radio" name="kind" value="total"><span><b>In all</b><span>A number your code counts up and down: projects, boards, storage in MB.</span></span></label>
                    <label><input type="radio" name="kind" value="switch"><span><b>On or off</b><span>A feature a plan has or not: custom domain, priority support.</span></span></label>
                </div>
            </fieldset>
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 16px;">
                <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 14px; cursor: pointer;"><input type="checkbox" name="on_cards" value="1" checked style="accent-color: var(--accent-fill);"> List it on the plan cards</label>
                <button type="submit" class="btn btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Add the limit</button>
            </div>
        </div>
    </form>

    <?php $builtIn = array_diff_key(Limits::BUILT_IN, Limits::all()); if ($builtIn): ?>
    <div class="card" style="margin-top: 20px;">
        <div class="card-header"><h2 class="card-title" style="margin: 0;">Counted by LaunchX on its own</h2></div>
        <div class="card-body" style="padding: 0;">
            <?php foreach ($builtIn as $k => [$bName, $bKind, $bWhat]): ?>
                <form method="POST" action="<?= url('admin/limits/new') ?>" style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap; padding: 14px 20px; border-top: 1px solid var(--border); margin: 0;">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="label" value="<?= htmlspecialchars($bName) ?>">
                    <input type="hidden" name="key" value="<?= htmlspecialchars($k) ?>">
                    <input type="hidden" name="kind" value="<?= htmlspecialchars($bKind) ?>">
                    <input type="hidden" name="on_cards" value="1">
                    <div style="flex: 1 1 240px; min-width: 0;">
                        <div style="font-weight: 700; color: var(--text);"><?= htmlspecialchars($bName) ?> <code class="lm-key"><?= htmlspecialchars($k) ?></code></div>
                        <div style="font-size: 13px; color: var(--text-2);"><?= htmlspecialchars($bWhat) ?>, each month. No code needed.</div>
                    </div>
                    <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border);"><i class="fas fa-plus" aria-hidden="true"></i> Add</button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($unlisted): ?>
    <div class="card" style="margin-top: 20px;">
        <div class="card-header"><h2 class="card-title" style="margin: 0;">Counted by your code, not listed here</h2></div>
        <div class="card-body" style="font-size: 14px; color: var(--text-2);">
            <p style="margin: 0 0 10px;">Your code counts these, so they have no limit until you add them above with the same key:</p>
            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                <?php foreach ($unlisted as $k): ?><code class="lm-key"><?= htmlspecialchars($k) ?></code><?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card" style="margin-top: 20px; margin-bottom: 40px;">
        <div class="card-header"><h2 class="card-title" style="margin: 0;">In your code</h2></div>
        <div class="card-body">
            <pre class="lm-code"><span class="c">// Before the work: count one, or stop with the "limit reached" page</span>
if (!usage_try('<?= htmlspecialchars($example) ?>')) {
    limit_reached('<?= htmlspecialchars($example) ?>');
}

<span class="c">// A feature a plan has or not</span>
if (plan_allows('<?= htmlspecialchars($exampleSwitch ?: 'custom_domain') ?>')) { ... }

<span class="c">// A number your code keeps: say what it is now, then ask what's left</span>
usage_set('projects', $count);
$left = usage_left('projects');  <span class="c">// null: no limit</span></pre>
            <p style="margin: 12px 0 0; font-size: 13px; color: var(--text-2);">From another server: <code class="lm-key">POST /api/v1/admin/users/{id}/usage</code> with an admin key counts the same way. Members see theirs in the API at <code class="lm-key">GET /api/v1/me/usage</code>. When someone reaches a limit, they get the "Limit reached" email (Admin › Emails) and the <code class="lm-key">usage.limit_reached</code> webhook fires.</p>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
