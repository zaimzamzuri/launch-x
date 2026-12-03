<?php
/** @var array $me */
/** @var array|null $access */
/** @var array|null $team */
/** @var bool $canOwn */
/** @var int $seats */
/** @var array $members */
/** @var int $taken */
/** @var array|null $link */
/** @var array $teamPlans */

$joined = array_values(array_filter($members, fn($m) => $m['joined_at'] !== null));
$pending = array_values(array_filter($members, fn($m) => $m['joined_at'] === null));
$isOwner = $team !== null && ($canOwn || $members);
$free = max(0, $seats - 1 - $taken);
$inUse = min($seats, 1 + count($joined));

ob_start(); ?>
<style>
    .tm-row { display: flex; align-items: center; gap: 14px; padding: 14px 20px; border-top: 1px solid var(--border); flex-wrap: wrap; }
    .tm-row:first-child { border-top: 0; }
    .tm-av { width: 36px; height: 36px; border-radius: 50%; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; background: var(--accent-soft); color: var(--accent-ink); }
    .tm-av.pending { background: var(--surface-2); color: var(--text-2); border: 1px dashed var(--input-border); }
    .tm-who { flex: 1; min-width: 180px; }
    .tm-who b { display: block; font-size: 14px; color: var(--text); overflow-wrap: anywhere; }
    .tm-who > span { display: block; font-size: 12.5px; color: var(--text-2); overflow-wrap: anywhere; }
    .tm-who .tm-d { white-space: nowrap; }
    .tm-acts { display: flex; gap: 8px; flex-wrap: wrap; }
    .tm-acts .btn { padding: 6px 12px; font-size: 12.5px; }
    @media (max-width: 600px) { .tm-acts { width: 100%; padding-left: 50px; } }
    .tm-meter { height: 8px; border-radius: 99px; background: var(--surface-2); border: 1px solid var(--border); overflow: hidden; margin-top: 12px; }
    .tm-meter i { display: block; height: 100%; background: var(--accent-fill); border-radius: 99px; }
    .tm-note { font-size: 12.5px; color: var(--text-2); margin-top: 8px; }
</style>
<div class="page">
    <div class="page-header">
        <h1 class="page-title"><?= te('Team') ?></h1>
        <div class="page-desc"><?= te('Share one plan with the people you work with. Everyone signs in with their own account.') ?></div>
    </div>

    <?php if ($access): ?>
        <?php
        $until = $access['until'] ? local_date($access['until'], 'j M Y') : null;
        if ($access['active']) {
            $badge = ['badge-green', te('Active')];
            $line = $until ? th('You have access through the team until {date}.', ['date' => '<strong>' . htmlspecialchars($until) . '</strong>']) : te('You have access through the team, with no end date.');
        } elseif (!$access['owner_active']) {
            $badge = ['badge-danger', te('Plan ended')];
            $line = te("{owner}'s plan has ended, so the team has no access until it's renewed.", ['owner' => $access['owner']]);
        } else {
            $badge = ['badge-gray', te('No seat')];
            $line = te('Every seat on this plan is taken by people who joined before you. You get access again when a seat frees up.');
        }
        ?>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-body" style="display: flex; gap: 18px; align-items: flex-start; flex-wrap: wrap;">
                <div class="tm-av" style="width: 48px; height: 48px; font-size: 18px;" aria-hidden="true"><i class="fas fa-users"></i></div>
                <div style="flex: 1; min-width: 220px;">
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h2 class="card-title" style="margin: 0;"><?= htmlspecialchars($access['team']) ?></h2>
                        <span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span>
                    </div>
                    <p style="margin: 6px 0 0; font-size: 14px; color: var(--text-2);"><?= te("On {owner}'s plan since {date}.", ['owner' => $access['owner'], 'date' => local_date($access['joined_at'], 'j M Y')]) ?></p>
                    <p style="margin: 10px 0 0; font-size: 14px; color: var(--text);"><?= $line ?></p>
                    <p class="tm-note"><?= te('Your own payments, if you make any, still count: you keep whichever access lasts longer.') ?></p>
                </div>
                <form method="POST" action="<?= url('team/leave') ?>" onsubmit="return confirm(<?= js(t('Leave this team? You lose the access it gives you.')) ?>);">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-danger" style="font-size: 13px;"><i class="fas fa-right-from-bracket" style="margin-right: 6px;"></i> <?= te('Leave team') ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isOwner): ?>
        <?php if (!$canOwn): ?>
            <div class="alert alert-error" style="animation: none;">
                <i class="fas fa-triangle-exclamation" style="margin-right: 8px;"></i>
                <?= te("Your plan doesn't include a team right now (it has ended, or it has one seat), so the people below have no access through it.") ?>
                <?= th('{link} to share it again.', ['link' => '<a href="' . url('subscription') . '" style="color: inherit; font-weight: 700;">' . te('Choose a plan') . '</a>']) ?>
            </div>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 24px; margin-bottom: 24px;">
            <div class="card">
                <div class="card-body">
                    <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--text-2);"><?= te('Seats in use') ?></div>
                    <div style="font-size: 28px; font-weight: 800; color: var(--text); margin-top: 6px;"><?= $canOwn ? $inUse : 1 ?> <span style="font-size: 16px; font-weight: 600; color: var(--text-2);"><?= te('of {total}', ['total' => $canOwn ? $seats : 1]) ?></span></div>
                    <div class="tm-meter" role="progressbar" aria-label="<?= te('Seats in use') ?>" aria-valuemin="0" aria-valuemax="<?= $canOwn ? $seats : 1 ?>" aria-valuenow="<?= $canOwn ? $inUse : 1 ?>"><i style="width: <?= $canOwn ? round($inUse / max(1, $seats) * 100) : 100 ?>%"></i></div>
                    <p class="tm-note"><?= te('Your seat included.') ?><?php if ($canOwn && $pending): ?> <?= htmlspecialchars($free === 0 ? tn('{n} invite waiting, holding the last seats.', '{n} invites waiting, holding the last seats.', count($pending)) : tn('{n} invite waiting.', '{n} invites waiting.', count($pending))) ?><?php endif; ?></p>
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="<?= url('team/rename') ?>">
                        <?php csrf_field(); ?>
                        <label for="team_name" class="form-label" style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--text-2);"><?= te('Team name') ?></label>
                        <div style="display: flex; gap: 10px; margin-top: 6px;">
                            <input id="team_name" type="text" name="name" class="form-input" maxlength="100" required value="<?= htmlspecialchars($team['name']) ?>" style="flex: 1; min-width: 0;">
                            <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--border);"><?= te('Save') ?></button>
                        </div>
                        <p class="tm-note"><?= te('Shown to the people you invite.') ?></p>
                    </form>
                </div>
            </div>
        </div>

        <?php if ($link): ?>
            <div class="card" style="margin-bottom: 24px; border: 1px dashed var(--success);">
                <div class="card-body" style="display: flex; gap: 16px; align-items: center; flex-wrap: wrap;">
                    <div style="flex: 1; min-width: 220px;">
                        <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; color: var(--success);"><?= te('Or send the link yourself') ?></div>
                        <div style="font-size: 13px; color: var(--text-2); margin: 4px 0 8px;"><?= te("Only {email} can use it, by signing in with that email. It's shown this once.", ['email' => $link['email']]) ?></div>
                        <div id="team-link" style="font: 600 13px var(--font-mono, ui-monospace, monospace); color: var(--text); word-break: break-all;"><?= htmlspecialchars($link['url']) ?></div>
                    </div>
                    <button type="button" class="btn btn-ghost" style="color: var(--success); border: 1px solid var(--success);" data-link="<?= htmlspecialchars($link['url']) ?>"
                        onclick="navigator.clipboard.writeText(this.dataset.link).then(() => { this.innerHTML = '<i class=&quot;fas fa-check&quot; style=&quot;margin-right:6px&quot;></i> ' + <?= js(t('Copied')) ?>; })">
                        <i class="fas fa-copy" style="margin-right: 6px;"></i> <?= te('Copy') ?>
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                <h2 class="card-title"><?= te('People') ?></h2>
                <?php if ($canOwn): ?>
                    <form method="POST" action="<?= url('team/invite') ?>" style="display: flex; gap: 10px; flex-wrap: wrap; flex: 1; justify-content: flex-end; min-width: min(100%, 320px);">
                        <?php csrf_field(); ?>
                        <input type="email" name="email" class="form-input" required maxlength="190" placeholder="<?= te('name@company.com') ?>" aria-label="<?= te('Email to invite') ?>" autocomplete="off"
                            style="flex: 1; min-width: 0; max-width: 320px;" <?= $free === 0 ? 'disabled' : '' ?>>
                        <button type="submit" class="btn btn-primary" <?= $free === 0 ? 'disabled' : '' ?>><i class="fas fa-paper-plane" style="margin-right: 6px;"></i> <?= te('Invite') ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($canOwn && $free === 0): ?>
                <div style="padding: 10px 20px; font-size: 13px; color: var(--text-2); background: var(--surface-2); border-bottom: 1px solid var(--border);">
                    <?= th('Every seat is taken. Remove someone or cancel an invite to free one, or {link}.', ['link' => '<a href="' . url('subscription') . '" style="color: var(--accent-ink); font-weight: 600;">' . te('move to a plan with more seats') . '</a>']) ?>
                </div>
            <?php endif; ?>
            <div class="card-body" style="padding: 0;">
                <div class="tm-row">
                    <span class="tm-av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($me['name'] ?: $me['email'], 0, 1))) ?></span>
                    <div class="tm-who"><b><?= htmlspecialchars($me['name'] ?: $me['email']) ?></b><span><?= htmlspecialchars($me['email']) ?></span></div>
                    <span class="badge badge-accent"><?= te('Owner') ?></span>
                </div>
                <?php foreach ($joined as $m): ?>
                    <div class="tm-row">
                        <span class="tm-av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($m['user_name'] ?: $m['email'], 0, 1))) ?></span>
                        <div class="tm-who"><b><?= htmlspecialchars($m['user_name'] ?: $m['email']) ?></b><span><?= htmlspecialchars($m['user_email'] ?: $m['email']) ?> <span class="tm-d">· <?= te('joined {date}', ['date' => local_date($m['joined_at'], 'j M Y')]) ?></span></span></div>
                        <?php if ($m['seat']): ?>
                            <span class="badge badge-green"><?= te('Has access') ?></span>
                        <?php else: ?>
                            <span class="badge badge-gray" title="<?= te('Members who joined first get the seats') ?>"><?= te('No seat') ?></span>
                        <?php endif; ?>
                        <div class="tm-acts">
                            <form method="POST" action="<?= url('team/remove') ?>" onsubmit="return confirm(<?= js(t('Remove this person from your team? They lose the access it gives them.')) ?>);">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="member" value="<?= (int) $m['id'] ?>">
                                <button type="submit" class="btn btn-danger" aria-label="<?= te('Remove {email}', ['email' => $m['user_email'] ?: $m['email']]) ?>"><?= te('Remove') ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php foreach ($pending as $m): ?>
                    <div class="tm-row">
                        <span class="tm-av pending" aria-hidden="true"><i class="fas fa-envelope"></i></span>
                        <div class="tm-who"><b><?= htmlspecialchars($m['email']) ?></b>
                            <span><?= $m['expired'] ? th('Invite ran out on {date}', ['date' => '<span class="tm-d">' . htmlspecialchars(local_date($m['invite_expires_at'], 'j M Y')) . '</span>']) : th('Invited {date} · works until {until}', ['date' => '<span class="tm-d">' . htmlspecialchars(local_date($m['invited_at'], 'j M Y')) . '</span>', 'until' => '<span class="tm-d">' . htmlspecialchars(local_date($m['invite_expires_at'], 'j M Y')) . '</span>']) ?></span></div>
                        <span class="badge <?= $m['expired'] ? 'badge-danger' : 'badge-gray' ?>"><?= $m['expired'] ? te('Expired') : te('Invited') ?></span>
                        <div class="tm-acts">
                            <?php if ($canOwn): ?>
                                <form method="POST" action="<?= url('team/resend') ?>">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="member" value="<?= (int) $m['id'] ?>">
                                    <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--border);" aria-label="<?= te('Send the invite to {email} again', ['email' => $m['email']]) ?>"><?= te('Send again') ?></button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" action="<?= url('team/remove') ?>">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="member" value="<?= (int) $m['id'] ?>">
                                <button type="submit" class="btn btn-danger" aria-label="<?= te('Cancel the invite to {email}', ['email' => $m['email']]) ?>"><?= te('Cancel') ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$members): ?>
                    <div style="padding: 28px 20px; text-align: center; color: var(--text-2); font-size: 14px; border-top: 1px solid var(--border);">
                        <?= te('No one else yet. Invite someone by email: they get the same access as you while your plan lasts.') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <p class="tm-note" style="margin-top: 14px;"><?= te("Members get your plan's access for as long as it lasts, renewals included. If you move to a plan with fewer seats, the people who joined last lose access until a seat frees up. Invites work for {n} days.", ['n' => Teams::INVITE_DAYS]) ?></p>
    <?php elseif (!$access): ?>
        <div class="card">
            <div class="card-body" style="text-align: center; padding: 40px 24px;">
                <div class="tm-av" style="width: 56px; height: 56px; font-size: 22px; margin: 0 auto 14px;" aria-hidden="true"><i class="fas fa-users"></i></div>
                <h2 class="card-title" style="margin: 0 0 8px;"><?= te('Bring your team on one plan') ?></h2>
                <?php if ($teamPlans): ?>
                    <p style="color: var(--text-2); font-size: 14px; max-width: 520px; margin: 0 auto 18px;"><?= te('With a team plan you invite people by email and they get the same access, each with their own sign-in. You pay once.') ?></p>
                    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: 20px;">
                        <?php foreach ($teamPlans as $p): ?>
                            <span class="badge badge-accent" style="font-size: 12.5px; padding: 5px 10px;"><?= htmlspecialchars($p['name']) ?> · <?= te('{n} people', ['n' => (int) $p['seats']]) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <a href="<?= url('subscription') ?>" class="btn btn-primary"><?= te('See the plans') ?></a>
                <?php else: ?>
                    <p style="color: var(--text-2); font-size: 14px; max-width: 520px; margin: 0 auto;"><?= te('None of the plans include a team yet.') ?><?php if (hasRole('Admin')): ?> As an admin, give a plan more than one seat in <a href="<?= url('admin/plans') ?>" style="color: var(--accent-ink); font-weight: 600;">Admin › Plans</a>.<?php endif; ?></p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
