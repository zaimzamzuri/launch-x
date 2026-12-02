<?php ob_start(); ?>
<?php
$apiOn = setting('api_enabled', '0') === '1';
$hooksOn = setting('webhooks_enabled', '0') === '1';
$picked = array_filter(explode(',', (string) setting('webhook_events', implode(',', array_keys(Webhooks::EVENTS)))));
$base = rtrim(url('api/v1'), '/');
$when = fn($t) => $t ? date('M j, Y g:i A', strtotime($t)) : '—';
?>
<style>
    .dev-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; align-items: start; }
    @media (max-width: 900px) { .dev-grid { grid-template-columns: minmax(0, 1fr); } }
    .dev-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 0; border-bottom: 1px solid var(--border); }
    .dev-row:last-child { border-bottom: 0; }
    .dev-row .t { font-weight: 700; font-size: 13px; color: var(--text); }
    .dev-row .d { font-size: 12px; color: var(--text-2); margin-top: 2px; }
    .dev-code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; background: var(--surface-2); border: 1px solid var(--border); border-radius: 8px; padding: 10px 12px; overflow-x: auto; white-space: pre; color: var(--text); }
    .dev-events { display: grid; gap: 8px; margin-top: 8px; }
    .dev-events label { display: flex; gap: 10px; align-items: flex-start; font-size: 13px; color: var(--text); cursor: pointer; }
    .dev-events input { margin-top: 3px; width: 16px; height: 16px; accent-color: var(--accent-fill); flex: none; }
    .dev-events small { display: block; color: var(--text-2); font-size: 12px; }
    .dev-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .dev-table th { text-align: left; padding: 12px 14px; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--text-2); background: var(--surface-2); border-bottom: 1px solid var(--border); white-space: nowrap; }
    .dev-table td { padding: 12px 14px; border-bottom: 1px solid var(--border); color: var(--text); vertical-align: top; }
    .dev-status { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; font-size: 12px; white-space: nowrap; }
    .dev-status.ok { color: var(--success); }
    .dev-status.wait { color: var(--text-2); }
    .dev-status.bad { color: var(--error); }
    .dev-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
    .dev-head > div:first-child { min-width: 0; flex: 1 1 240px; }
    .dev-head .card-sub { margin-top: 4px; }
</style>

<div class="page">
    <div class="page-header" style="margin-bottom: 28px;">
        <div>
            <h1 class="page-title">Developer</h1>
            <div class="page-desc">The API, for other apps to read and change data here, and webhooks, to tell them when something happens.
                The full reference is in <a href="https://github.com/zaimzamzuri/launch-x/blob/main/docs/API.md" target="_blank" rel="noopener" style="color: var(--accent-ink); font-weight: 600;">docs/API.md</a>.</div>
        </div>
    </div>

    <form method="POST" action="<?= url('admin/developer') ?>">
        <?php csrf_field(); ?>
        <div class="dev-grid">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title" style="margin: 0;"><i class="fa-solid fa-code" aria-hidden="true" style="margin-right: 8px; color: var(--accent-ink);"></i>API</h2>
                        <div class="card-sub" style="margin-top: 4px;">Users make keys on their profile page, for their own data. Admins can make keys that manage everything.</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="dev-row">
                        <div>
                            <div class="t">Turn the API on</div>
                            <div class="d">When it's off, every API address answers 404 (not found) and no one can make keys.</div>
                        </div>
                        <label class="switch">
                            <input type="checkbox" name="api_enabled" value="1" <?= $apiOn ? 'checked' : '' ?> aria-label="Turn the API on">
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div class="dev-row">
                        <div>
                            <label class="t" for="api_rate_limit">Requests a minute, per key</label>
                            <div class="d">Past this, a key gets error 429 (too many requests) until the next minute starts.</div>
                        </div>
                        <input type="number" class="form-input" id="api_rate_limit" name="api_rate_limit" min="1" max="100000"
                            value="<?= (int) setting('api_rate_limit', '120') ?>" style="width: 110px;">
                    </div>
                    <div style="padding-top: 16px;">
                        <div class="t" style="font-weight: 700; font-size: 13px; margin-bottom: 8px;">Try it</div>
                        <div class="dev-code">curl <?= htmlspecialchars($base) ?>/me \
  -H "Authorization: Bearer lx_your_key"</div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title" style="margin: 0;"><i class="fa-solid fa-satellite-dish" aria-hidden="true" style="margin-right: 8px; color: var(--accent-ink);"></i>Webhooks</h2>
                        <div class="card-sub" style="margin-top: 4px;">When something happens, we send a POST to your address, signed with the secret below. If it fails, we try again for about 15 hours.</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="dev-row">
                        <div>
                            <div class="t">Send webhooks</div>
                            <div class="d">Needs the address below. Retries need the cron job.</div>
                        </div>
                        <label class="switch">
                            <input type="checkbox" name="webhooks_enabled" value="1" <?= $hooksOn ? 'checked' : '' ?> aria-label="Send webhooks">
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div style="padding: 16px 0; border-bottom: 1px solid var(--border);">
                        <label class="form-label" for="webhook_url">Address</label>
                        <input type="url" class="form-input" id="webhook_url" name="webhook_url" placeholder="https://example.com/hooks/launchx"
                            value="<?= htmlspecialchars((string) setting('webhook_url', '')) ?>">
                    </div>
                    <div style="padding: 16px 0; border-bottom: 1px solid var(--border);">
                        <div class="form-label">Signing secret</div>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <code class="dev-code" style="flex: 1; min-width: 0; padding: 8px 10px;" id="whsec"><?= htmlspecialchars((string) setting('webhook_secret', '')) ?></code>
                            <button type="button" class="btn btn-ghost" style="font-size: 12px;" aria-label="Copy the signing secret" onclick="navigator.clipboard.writeText(document.getElementById('whsec').textContent); this.textContent = 'Copied';">Copy</button>
                        </div>
                        <label style="display: flex; gap: 8px; align-items: center; margin-top: 10px; font-size: 12px; color: var(--text-2); cursor: pointer;">
                            <input type="checkbox" name="new_secret" value="1" style="width: 18px; height: 18px; flex: none; margin: 0;"> Make a new secret when I save (the old one stops working)
                        </label>
                    </div>
                    <div style="padding-top: 16px;">
                        <div class="form-label" id="dev-events-label">Events to send</div>
                        <div class="dev-events" role="group" aria-labelledby="dev-events-label">
                            <?php foreach (Webhooks::EVENTS as $ev => $what): ?>
                                <label>
                                    <input type="checkbox" name="webhook_events[]" value="<?= $ev ?>" <?= in_array($ev, $picked, true) ? 'checked' : '' ?>>
                                    <span><code style="font-size: 12px;"><?= $ev ?></code><small><?= htmlspecialchars($what) ?></small></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px; flex-wrap: wrap;">
            <button type="submit" class="btn btn-primary">Save <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
        </div>
    </form>

    <div class="card" id="deliveries" style="margin-top: 28px;">
        <div class="card-header dev-head">
            <div>
                <h2 class="card-title" style="margin: 0;">Recent webhook deliveries</h2>
                <div class="card-sub">The last 25. Each is kept for 30 days.</div>
            </div>
            <form method="POST" action="<?= url('admin/developer/test') ?>" style="margin: 0;">
                <?php csrf_field(); ?>
                <button type="submit" class="btn btn-ghost" <?= Webhooks::enabled() ? '' : 'disabled title="Turn webhooks on and give their address first"' ?>>
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send a test event
                </button>
            </form>
        </div>
        <div style="overflow-x: auto;">
            <table class="dev-table">
                <thead><tr><th>Event</th><th>Status</th><th>Response</th><th>Tries</th><th>When</th><th><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Action</span></th></tr></thead>
                <tbody>
                    <?php if (!$deliveries): ?>
                        <tr><td colspan="6" style="padding: 32px; text-align: center; color: var(--text-2);">Nothing sent yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($deliveries as $d): ?>
                        <tr>
                            <td><code style="font-size: 12px;"><?= htmlspecialchars($d['event']) ?></code><div style="font-size: 11px; color: var(--text-2);"><?= htmlspecialchars($d['event_id']) ?></div></td>
                            <td>
                                <?php if ($d['status'] === 'delivered'): ?>
                                    <span class="dev-status ok"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Delivered</span>
                                <?php elseif ($d['status'] === 'failed'): ?>
                                    <span class="dev-status bad"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i> Gave up</span>
                                <?php else: ?>
                                    <span class="dev-status wait"><i class="fa-solid fa-clock" aria-hidden="true"></i> <?= (int) $d['attempts'] ? 'Next try ' . $when($d['next_attempt_at']) : 'Sending' ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="max-width: 280px; overflow-wrap: anywhere; font-size: 12px; color: var(--text-2);">
                                <?= $d['response_code'] ? '<b style="color: var(--text);">HTTP ' . (int) $d['response_code'] . '</b> ' : '' ?><?= htmlspecialchars(mb_substr((string) $d['response_body'], 0, 140)) ?>
                            </td>
                            <td><?= (int) $d['attempts'] ?></td>
                            <td style="white-space: nowrap; font-size: 12px; color: var(--text-2);"><?= $when($d['created_at']) ?></td>
                            <td>
                                <?php if ($d['status'] !== 'delivered'): ?>
                                    <form method="POST" action="<?= url('admin/developer/deliveries/' . (int) $d['id'] . '/retry') ?>" style="margin: 0;">
                                        <?php csrf_field(); ?>
                                        <button type="submit" class="btn btn-ghost" style="font-size: 12px; padding: 6px 10px;">Send again</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" id="keys" style="margin-top: 28px;">
        <div class="card-header dev-head">
            <div>
                <h2 class="card-title" style="margin: 0;">API keys</h2>
                <div class="card-sub">All keys, most recently used first. A revoked key stops working at once.</div>
            </div>
        </div>
        <div style="overflow-x: auto;">
            <table class="dev-table">
                <thead><tr><th>Key</th><th>Owner</th><th>Access</th><th>Last used</th><th>Expires</th><th><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Action</span></th></tr></thead>
                <tbody>
                    <?php if (!$keys): ?>
                        <tr><td colspan="6" style="padding: 32px; text-align: center; color: var(--text-2);">No keys yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($keys as $k): ?>
                        <tr>
                            <td><div style="font-weight: 700;"><?= htmlspecialchars($k['name']) ?></div><code style="font-size: 11px; color: var(--text-2);"><?= htmlspecialchars($k['prefix']) ?>…</code></td>
                            <td><?= htmlspecialchars($k['user_name']) ?><div style="font-size: 11px; color: var(--text-2);"><?= htmlspecialchars($k['user_email']) ?></div></td>
                            <td><span class="badge <?= $k['scope'] === 'admin' ? 'badge-accent' : 'badge-gray' ?>" style="white-space: nowrap;"><?= htmlspecialchars(['read' => 'Read only', 'write' => 'Read and write', 'admin' => 'Admin'][$k['scope']] ?? ucfirst((string) $k['scope'])) ?></span></td>
                            <td style="font-size: 12px; color: var(--text-2); white-space: nowrap;"><?= $when($k['last_used_at']) ?><?= $k['last_used_ip'] ? '<div>' . htmlspecialchars($k['last_used_ip']) . '</div>' : '' ?></td>
                            <td style="font-size: 12px; color: var(--text-2); white-space: nowrap;"><?= $k['expires_at'] ? $when($k['expires_at']) : 'Never' ?></td>
                            <td>
                                <form method="POST" action="<?= url('admin/developer/keys/' . (int) $k['id'] . '/revoke') ?>" style="margin: 0;"
                                    onsubmit="return confirm('Revoke this key? Apps using it stop working.');">
                                    <?php csrf_field(); ?>
                                    <button type="submit" class="btn btn-ghost" style="font-size: 12px; padding: 6px 10px; color: var(--error);" aria-label="Revoke the key <?= htmlspecialchars($k['name']) ?>">Revoke</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
