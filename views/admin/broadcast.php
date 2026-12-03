<?php
/** @var array $sent */
/** @var array $plans */
/** @var array $countries */
/** @var array $locales */
/** @var bool $emailReady */
/** @var bool $pushReady */
/** @var bool $billing */
/** @var array $everyone */
ob_start();
$tabTitle = 'Broadcast';
$per = Broadcasts::perMinute();
$box = Broadcasts::signupBox();
$hasNarrow = ($billing && $plans) || count($locales) > 1 || $countries;
?>
<style>
    .bc-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); gap: 24px; align-items: start; }
    .bc-side { display: grid; gap: 24px; }
    .bc-fs { border: 0; margin: 0 0 22px; padding: 0; min-width: 0; }
    .bc-fs > legend { padding: 0; margin-bottom: 10px; }
    .bc-ch { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(170px, 100%), 1fr)); gap: 10px; }
    .bc-ch label { position: relative; display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; border: 1px solid var(--input-border); border-radius: 12px; cursor: pointer; background: var(--surface); }
    .bc-ch label:has(input:checked) { border-color: var(--accent-ink); box-shadow: 0 0 0 1px var(--accent-ink) inset; }
    .bc-ch label.off { cursor: not-allowed; background: var(--surface-2); }
    .bc-ch input { margin-top: 3px; width: 16px; height: 16px; accent-color: var(--accent-fill); flex-shrink: 0; }
    .bc-ch b { display: flex; align-items: center; gap: 7px; font-size: 14px; color: var(--text); }
    .bc-ch b i { color: var(--accent-ink); font-size: 13px; }
    .bc-ch span { display: block; font-size: 12.5px; line-height: 1.45; color: var(--text-2); margin-top: 3px; }
    .bc-ch a { color: var(--accent-ink); font-weight: 600; }
    .bc-seg { display: flex; flex-wrap: wrap; gap: 8px; }
    .bc-seg label { position: relative; cursor: pointer; }
    .bc-seg input { position: absolute; opacity: 0; inset: 0; margin: 0; cursor: pointer; }
    .bc-seg span { display: block; padding: 8px 14px; border-radius: 10px; border: 1px solid var(--input-border); font-size: 13.5px; font-weight: 600; color: var(--text-2); background: var(--surface); }
    .bc-seg input:checked + span { background: var(--accent-fill); border-color: var(--accent-fill); color: var(--accent-on, #fff); }
    .bc-seg input:focus-visible + span { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
    .bc-more { margin-top: 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-2); }
    .bc-more > summary { cursor: pointer; padding: 12px 14px; font-size: 13.5px; font-weight: 700; color: var(--text); list-style: none; display: flex; align-items: center; gap: 8px; }
    .bc-more > summary::-webkit-details-marker { display: none; }
    .bc-more > summary i { color: var(--text-2); font-size: 11px; transition: transform .2s; }
    .bc-more[open] > summary i { transform: rotate(90deg); }
    .bc-more > summary small { margin-left: auto; font-weight: 600; color: var(--accent-ink); }
    .bc-narrow { padding: 4px 14px 14px; display: grid; gap: 16px; }
    .bc-narrow h3 { margin: 0 0 8px; font-size: 12.5px; font-weight: 700; color: var(--text-2); }
    .bc-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .bc-chips label { display: inline-flex; align-items: center; gap: 7px; padding: 6px 11px; border: 1px solid var(--input-border); border-radius: 999px; font-size: 13px; color: var(--text); background: var(--surface); cursor: pointer; }
    .bc-chips label:has(input:checked) { border-color: var(--accent-ink); background: var(--accent-soft); }
    .bc-chips input { accent-color: var(--accent-fill); margin: 0; }
    .bc-chips small { color: var(--text-2); font-size: 12px; }
    .bc-cc { max-height: 196px; overflow-y: auto; margin-top: 8px; padding: 2px 2px 6px; overscroll-behavior: contain; }
    /* More countries below: the last row fades out, so it reads as a list that scrolls */
    .bc-cc.more { -webkit-mask-image: linear-gradient(to bottom, #000 calc(100% - 36px), transparent); mask-image: linear-gradient(to bottom, #000 calc(100% - 36px), transparent); }
    .bc-seen { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .bc-seen select { width: auto; min-width: 0; flex: 1 1 200px; }
    .bc-seen .bc-days { display: inline-flex; align-items: center; gap: 8px; font-size: 13.5px; color: var(--text-2); }
    .bc-seen .bc-days input { width: 90px; }
    .bc-reach { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 16px; margin: 0 0 22px; padding: 14px 16px; border-radius: 12px; background: var(--accent-soft); border: 1px solid color-mix(in srgb, var(--accent-ink) 25%, transparent); font-size: 13.5px; color: var(--text); }
    .bc-reach b { font-size: 20px; font-weight: 800; font-variant-numeric: tabular-nums; }
    .bc-reach .main b { font-size: 24px; }
    .bc-reach.busy { opacity: .6; }
    .bc-hint { font-size: 12.5px; color: var(--text-2); margin-top: 5px; line-height: 1.45; }
    .bc-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 6px; }
    .bc-actions .btn-primary { flex: 1 1 200px; justify-content: center; }
    .bc-test-out { flex-basis: 100%; font-size: 13px; min-height: 18px; }
    .bc-test-out.ok { color: var(--success); }
    .bc-test-out.bad { color: var(--error); }
    .bc-how { margin: 0; padding: 0; list-style: none; display: grid; gap: 12px; }
    .bc-how li { display: flex; gap: 10px; font-size: 13px; line-height: 1.5; color: var(--text-2); }
    .bc-how li i { color: var(--accent-ink); margin-top: 3px; width: 14px; text-align: center; flex-shrink: 0; }
    .bc-how b { color: var(--text); }
    .bc-list { list-style: none; margin: 0; padding: 0; }
    .bc-item { padding: 18px 20px; border-top: 1px solid var(--border); display: grid; gap: 8px; }
    .bc-item:first-child { border-top: 0; }
    .bc-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
    .bc-top h3 { margin: 0; font-size: 15px; font-weight: 700; color: var(--text); overflow-wrap: anywhere; }
    .bc-top time { flex-shrink: 0; font-size: 12.5px; color: var(--text-2); white-space: nowrap; }
    .bc-body { margin: 0; font-size: 13.5px; line-height: 1.5; color: var(--text-2); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
    .bc-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; font-size: 12.5px; color: var(--text-2); }
    .bc-meta span { display: inline-flex; align-items: center; gap: 6px; }
    .bc-meta i { color: var(--text-2); font-size: 12px; }
    .bc-meta b { color: var(--text); font-weight: 700; }
    .bc-prog { display: grid; gap: 6px; }
    .bc-bar { height: 6px; border-radius: 99px; background: var(--surface-3, var(--surface-2)); overflow: hidden; border: 1px solid var(--border); }
    .bc-bar i { display: block; height: 100%; background: var(--accent-fill); border-radius: 99px; transition: width .4s; }
    .bc-foot { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .bc-del { color: var(--error); border-color: color-mix(in srgb, var(--error) 35%, var(--border)); font-size: 12.5px; padding: 6px 12px; }
    .bc-del:hover { background: var(--error-soft); }
    .bc-pages { display: flex; justify-content: center; gap: 8px; padding: 14px; border-top: 1px solid var(--border); flex-wrap: wrap; }
    @media (max-width: 1000px) { .bc-grid { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 520px) {
        .bc-item { padding: 16px; }
        .bc-top { flex-direction: column; gap: 4px; }
    }
</style>
<div class="page">
    <div class="page-header">
        <div>
            <h1 class="page-title">Broadcast</h1>
            <div class="page-desc">Tell members what's new: in their inbox, on their phone and by email. Pick who gets it, from everyone to free members who haven't been back in a month.</div>
        </div>
    </div>

    <div class="bc-grid">
        <form class="card" id="bcForm" method="POST" action="<?= url('admin/notifications/send') ?>">
            <?php csrf_field(); ?>
            <div class="card-header"><h2 class="card-title" style="margin: 0;">New broadcast</h2></div>
            <div class="card-body">
                <fieldset class="bc-fs">
                    <legend class="form-label">Send it by</legend>
                    <div class="bc-ch">
                        <label>
                            <input type="checkbox" name="channels[]" value="inbox" checked>
                            <div><b><i class="fas fa-inbox" aria-hidden="true"></i>Inbox</b><span>On their Notifications page, with a count in the menu.</span></div>
                        </label>
                        <label class="<?= $pushReady ? '' : 'off' ?>">
                            <input type="checkbox" name="channels[]" value="push" <?= $pushReady ? 'checked' : 'disabled' ?>>
                            <div><b><i class="fas fa-bell" aria-hidden="true"></i>Push</b>
                                <?php if ($pushReady): ?>
                                    <span>On the phone or computer of members who turned notifications on.</span>
                                <?php else: ?>
                                    <span>Off. <a href="<?= url('admin/settings?section=fcm') ?>">Set up push</a> to use it.</span>
                                <?php endif; ?>
                            </div>
                        </label>
                        <label class="<?= $emailReady ? '' : 'off' ?>">
                            <input type="checkbox" name="channels[]" value="email" <?= $emailReady ? '' : 'disabled' ?>>
                            <div><b><i class="fas fa-envelope" aria-hidden="true"></i>Email</b>
                                <?php if ($emailReady): ?>
                                    <span>To members who haven't unsubscribed, with a link to stop.</span>
                                <?php else: ?>
                                    <span>Off. <a href="<?= url('admin/settings?section=email') ?>">Set the From address</a> first.</span>
                                <?php endif; ?>
                            </div>
                        </label>
                    </div>
                </fieldset>

                <fieldset class="bc-fs">
                    <legend class="form-label">Send it to</legend>
                    <?php if ($billing): ?>
                        <div class="bc-seg" role="radiogroup" aria-label="Who gets it">
                            <label><input type="radio" name="access" value="all" checked><span>Everyone</span></label>
                            <label><input type="radio" name="access" value="paid"><span>Paying members</span></label>
                            <label><input type="radio" name="access" value="free"><span>Free members</span></label>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="access" value="all">
                        <div class="bc-hint" style="margin-top: 0;">Everyone with a verified account.</div>
                    <?php endif; ?>

                    <details class="bc-more" id="bcMore">
                        <summary><i class="fas fa-chevron-right" aria-hidden="true"></i>Narrow it down<small id="bcNarrowed" hidden>Narrowed</small></summary>
                        <div class="bc-narrow">
                            <?php if ($billing && $plans): ?>
                                <div>
                                    <h3 id="bcPlansH">On these plans <span style="font-weight: 500;">(paying for one now, or on a team that is)</span></h3>
                                    <div class="bc-chips" role="group" aria-labelledby="bcPlansH">
                                        <?php foreach ($plans as $p): ?>
                                            <label><input type="checkbox" name="plans[]" value="<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['name']) ?><?= (int) $p['is_active'] ? '' : ' <small>(inactive)</small>' ?></label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if (count($locales) > 1): ?>
                                <div>
                                    <h3 id="bcLangH">Reading in</h3>
                                    <div class="bc-chips" role="group" aria-labelledby="bcLangH">
                                        <?php foreach ($locales as $code => $l): ?>
                                            <label><input type="checkbox" name="locales[]" value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($l['english']) ?></label>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="bc-hint">Write in that language: the message goes out as you type it.</div>
                                </div>
                            <?php endif; ?>
                            <?php if ($countries): ?>
                                <div>
                                    <h3 id="bcCcH">In these countries</h3>
                                    <?php if (count($countries) > 8): ?>
                                        <input type="search" id="bcCcFind" class="form-input" placeholder="Find a country" aria-label="Find a country" autocomplete="off">
                                    <?php endif; ?>
                                    <div class="bc-chips bc-cc" role="group" aria-labelledby="bcCcH" id="bcCc">
                                        <?php foreach ($countries as $cc => $c): ?>
                                            <label data-name="<?= htmlspecialchars(strtolower($c['name'] . ' ' . $cc)) ?>"><input type="checkbox" name="countries[]" value="<?= $cc ?>"><?= htmlspecialchars($c['name']) ?> <small><?= number_format($c['n']) ?></small></label>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="bc-hint">The country on their billing details, or the one they signed up from.</div>
                                </div>
                            <?php endif; ?>
                            <div>
                                <h3><label for="bcSeen" style="font: inherit; color: inherit;">Last seen</label></h3>
                                <div class="bc-seen">
                                    <select name="seen" id="bcSeen" class="form-input">
                                        <option value="any">Any time</option>
                                        <option value="within">Active: seen in the last…</option>
                                        <option value="over">Away: not seen for…</option>
                                    </select>
                                    <span class="bc-days" id="bcDaysBox" hidden><input type="number" name="days" id="bcDays" class="form-input" value="30" min="1" max="3650" aria-label="Days"> days</span>
                                </div>
                                <div class="bc-hint">Away members are the ones a "here's what you missed" brings back.</div>
                            </div>
                        </div>
                    </details>
                    <?php if (!$hasNarrow): ?>
                        <div class="bc-hint">Plans, languages and countries show up here once members have them.</div>
                    <?php endif; ?>
                </fieldset>

                <div class="bc-reach" id="bcReach" aria-live="polite">
                    <span class="main">Reaches <b data-k="members"><?= number_format($everyone['members']) ?></b> <span data-k="members-word"><?= $everyone['members'] === 1 ? 'member' : 'members' ?></span></span>
                    <span data-ch="email" hidden><b data-k="email"><?= number_format($everyone['email']) ?></b> by email</span>
                    <span data-ch="push" <?= $pushReady ? '' : 'hidden' ?>><b data-k="push"><?= number_format($everyone['push']) ?></b> with push on</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="bcTitle">Title</label>
                    <input type="text" name="title" id="bcTitle" class="form-input" maxlength="150" required placeholder="New: team plans" aria-describedby="bcTitleHint">
                    <div class="bc-hint" id="bcTitleHint">The email's subject and the notification's heading.</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="bcMessage">Message</label>
                    <textarea name="message" id="bcMessage" class="form-input" style="min-height: 150px;" required aria-describedby="bcMessageHint" placeholder="Invite your whole team to one plan. Each person signs in with their own account."></textarea>
                    <div class="bc-hint" id="bcMessageHint">A blank line starts a new paragraph. Links can be clicked.</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="bcLink">Link <span style="font-weight: 500; color: var(--text-2);">(optional)</span></label>
                    <input type="text" name="link" id="bcLink" class="form-input" placeholder="/subscription" aria-describedby="bcLinkHint">
                    <div class="bc-hint" id="bcLinkHint">Adds an Open button: a page on this site (/subscription) or a full address.</div>
                </div>
                <div class="bc-actions">
                    <button type="submit" class="btn btn-primary" id="bcSend"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send</button>
                    <?php if ($emailReady): ?>
                        <button type="button" class="btn btn-ghost" id="bcTest" style="border: 1px solid var(--input-border);"><i class="fas fa-envelope" aria-hidden="true"></i> Email me a test</button>
                    <?php endif; ?>
                    <div class="bc-test-out" id="bcTestOut" role="status"></div>
                </div>
            </div>
        </form>

        <div class="bc-side">
            <div class="card">
                <div class="card-header"><h2 class="card-title" style="margin: 0;">How it goes out</h2></div>
                <div class="card-body">
                    <ul class="bc-how">
                        <li><i class="fas fa-user-check" aria-hidden="true"></i><span>Only <b>verified accounts</b>. Members who join later don't see it.</span></li>
                        <li><i class="fas fa-envelope" aria-hidden="true"></i><span>Emails go out in the background, <b><?= $per > 0 ? number_format($per) . ' a minute' : 'as fast as your mail server takes them' ?></b>, in each member's language around your message.</span></li>
                        <li><i class="fas fa-hand" aria-hidden="true"></i><span>Each email has an <b>unsubscribe link</b>, and the one-click button Gmail and Yahoo show. Receipts and password resets still reach everyone.</span></li>
                        <li><i class="fas fa-pen" aria-hidden="true"></i><span>Restyle the email under <a href="<?= url('admin/emails') ?>" style="color: var(--accent-ink); font-weight: 600;">Emails › Broadcast</a>.</span></li>
                    </ul>
                </div>
            </div>
            <form class="card" method="POST" action="<?= url('admin/notifications/settings') ?>">
                <?php csrf_field(); ?>
                <div class="card-header"><h2 class="card-title" style="margin: 0;">Settings</h2></div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="form-label" for="bcPer">Emails a minute</label>
                        <input type="number" name="broadcast_per_minute" id="bcPer" class="form-input" min="0" max="6000" value="<?= $per ?>" aria-describedby="bcPerHint">
                        <div class="bc-hint" id="bcPerHint">Stay under your mail provider's limit. 0 sends as fast as it can.</div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="bcBox">"Email me news" on the sign-up form</label>
                        <select name="news_signup" id="bcBox" class="form-input" aria-describedby="bcBoxHint">
                            <option value="ticked" <?= $box === 'ticked' ? 'selected' : '' ?>>A box, ticked</option>
                            <option value="unticked" <?= $box === 'unticked' ? 'selected' : '' ?>>A box, not ticked</option>
                            <option value="off" <?= $box === 'off' ? 'selected' : '' ?>>No box: news until they unsubscribe</option>
                        </select>
                        <div class="bc-hint" id="bcBoxHint">In the EU and the UK, marketing emails need a box the person ticks themselves.</div>
                    </div>
                    <button type="submit" class="btn btn-ghost" style="border: 1px solid var(--input-border);">Save settings</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card" style="margin-top: 24px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div>
                <h2 class="card-title" style="margin: 0;">Sent</h2>
                <div class="card-sub" style="margin-top: 4px;"><?= $total ? number_format($total) . ' so far, newest first.' : 'Nothing yet.' ?></div>
            </div>
            <?php if ($sent): ?>
                <form method="POST" action="<?= url('admin/notifications/delete-all') ?>" style="margin: 0;" onsubmit="return confirm('Delete every broadcast? They leave members\' inboxes, and emails not sent yet won\'t go.');">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost bc-del"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete all</button>
                </form>
            <?php endif; ?>
        </div>
        <?php if (!$sent): ?>
            <div class="card-body" style="text-align: center; padding: 40px 24px; color: var(--text-2);">
                <i class="fas fa-paper-plane" aria-hidden="true" style="font-size: 28px; opacity: .5; display: block; margin-bottom: 10px;"></i>
                Your first broadcast shows up here, with how many it reached.
            </div>
        <?php else: ?>
            <ul class="bc-list" id="bcList">
                <?php foreach ($sent as $n):
                    $ch = array_filter(explode(',', (string) ($n['channels'] ?? '')));
                    if (!$ch) {
                        $ch = ['inbox'];
                    }
                    $eTotal = (int) $n['emails_queued'];
                    $doneN = (int) $n['emails_sent'] + (int) $n['emails_failed'];
                ?>
                    <li class="bc-item" data-id="<?= (int) $n['id'] ?>" data-queued="<?= (int) $n['queued'] ?>">
                        <div class="bc-top">
                            <h3><?= htmlspecialchars($n['title']) ?></h3>
                            <time datetime="<?= iso_date($n['created_at']) ?>"><?= local_date($n['created_at'], 'M j, Y g:i A') ?></time>
                        </div>
                        <p class="bc-body"><?= htmlspecialchars((string) $n['body']) ?></p>
                        <div class="bc-meta">
                            <span><i class="fas fa-users" aria-hidden="true"></i><?= htmlspecialchars($n['to']) ?><?php if ($n['recipients'] !== null): ?>: <b><?= number_format((int) $n['recipients']) ?></b><?php endif; ?></span>
                            <span><i class="fas fa-paper-plane" aria-hidden="true"></i><?= htmlspecialchars(implode(', ', array_map(fn($c) => ['inbox' => 'Inbox', 'push' => 'Push', 'email' => 'Email'][$c] ?? $c, $ch))) ?></span>
                            <?php if ($n['pushed'] !== null): ?>
                                <span><i class="fas fa-bell" aria-hidden="true"></i>Pushed to <b><?= number_format((int) $n['pushed']) ?></b> <?= (int) $n['pushed'] === 1 ? 'device' : 'devices' ?></span>
                            <?php endif; ?>
                            <?php if (!empty($n['url'])): ?>
                                <span><i class="fas fa-link" aria-hidden="true"></i><?= htmlspecialchars(mb_strimwidth((string) $n['url'], 0, 48, '…')) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (in_array('email', $ch, true)): ?>
                            <div class="bc-prog">
                                <div class="bc-meta">
                                    <span><i class="fas fa-envelope" aria-hidden="true"></i><span data-k="line"><?php
                                        $bits = [number_format((int) $n['emails_sent']) . ' of ' . number_format($eTotal) . ' emails sent'];
                                        if ((int) $n['emails_failed']) {
                                            $bits[] = number_format((int) $n['emails_failed']) . ' failed';
                                        }
                                        if ((int) $n['queued']) {
                                            $bits[] = number_format((int) $n['queued']) . ' waiting';
                                        }
                                        echo htmlspecialchars(implode(' · ', $bits));
                                    ?></span></span>
                                    <span><i class="fas fa-user-minus" aria-hidden="true"></i><span data-k="unsub"><?= number_format((int) $n['unsubscribes']) ?> unsubscribed</span></span>
                                </div>
                                <?php if ($eTotal > 0): ?>
                                    <div class="bc-bar" aria-hidden="true"><i data-k="bar" style="width: <?= min(100, round($doneN * 100 / $eTotal)) ?>%;"></i></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="bc-foot">
                            <span></span>
                            <form method="POST" action="<?= url('admin/notifications/delete/' . (int) $n['id']) ?>" style="margin: 0;" onsubmit="return confirm('Delete this broadcast? It leaves members\' inboxes, and emails not sent yet won\'t go.');">
                                <?php csrf_field(); ?>
                                <button type="submit" class="btn btn-ghost bc-del" aria-label="Delete <?= htmlspecialchars($n['title']) ?>"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete</button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($totalPages > 1): ?>
                <nav class="bc-pages" aria-label="Pages">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="<?= url('admin/notifications?page=' . $i) ?>" class="btn btn-ghost" <?= $i === $page ? 'aria-current="page" style="border: 1px solid var(--accent-ink); color: var(--accent-ink);"' : '' ?>><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('bcForm');
    var reach = document.getElementById('bcReach');
    var csrf = form.querySelector('input[name=_csrf]').value;
    var fmt = function (n) { return Number(n).toLocaleString('en-US'); };
    var members = <?= (int) $everyone['members'] ?>;
    var timer = null, seq = 0;

    var audienceInputs = function () { return form.querySelectorAll('[name=access], [name="plans[]"], [name="locales[]"], [name="countries[]"], [name=seen], [name=days]'); };
    var channels = function () { return [].map.call(form.querySelectorAll('[name="channels[]"]:checked'), function (c) { return c.value; }); };

    function showChannels() {
        var ch = channels();
        reach.querySelectorAll('[data-ch]').forEach(function (s) { s.hidden = ch.indexOf(s.getAttribute('data-ch')) === -1; });
    }
    function narrowed() {
        var n = form.querySelectorAll('[name="plans[]"]:checked, [name="locales[]"]:checked, [name="countries[]"]:checked').length + (form.elements.seen.value !== 'any' ? 1 : 0);
        var tag = document.getElementById('bcNarrowed');
        if (tag) { tag.hidden = n === 0; tag.textContent = n === 1 ? '1 filter' : n + ' filters'; }
        document.getElementById('bcDaysBox').hidden = form.elements.seen.value === 'any';
    }
    function count() {
        narrowed();
        clearTimeout(timer);
        timer = setTimeout(function () {
            var my = ++seq, fd = new FormData(form);
            fd.delete('title'); fd.delete('message'); fd.delete('link');
            reach.classList.add('busy');
            fetch(<?= json_encode(url('admin/notifications/reach')) ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (my !== seq) return;
                    members = d.members;
                    reach.querySelector('[data-k=members]').textContent = fmt(d.members);
                    reach.querySelector('[data-k=members-word]').textContent = d.members === 1 ? 'member' : 'members';
                    reach.querySelector('[data-k=email]').textContent = fmt(d.email);
                    reach.querySelector('[data-k=push]').textContent = fmt(d.push);
                })
                .catch(function () {})
                .finally(function () { if (my === seq) reach.classList.remove('busy'); });
        }, 220);
    }
    audienceInputs().forEach(function (i) { i.addEventListener(i.type === 'number' ? 'input' : 'change', count); });
    form.querySelectorAll('[name="channels[]"]').forEach(function (c) { c.addEventListener('change', showChannels); });
    showChannels();
    narrowed();

    var cc = document.getElementById('bcCc');
    var more = function () { if (cc) { cc.classList.toggle('more', cc.scrollTop + cc.clientHeight < cc.scrollHeight - 4); } };
    if (cc) {
        cc.addEventListener('scroll', more, { passive: true });
        window.addEventListener('resize', more);
        var narrow = cc.closest('details');
        if (narrow) { narrow.addEventListener('toggle', more); }
        more();
    }
    var find = document.getElementById('bcCcFind');
    if (find) {
        find.addEventListener('input', function () {
            var q = find.value.trim().toLowerCase();
            document.querySelectorAll('#bcCc label').forEach(function (l) { l.hidden = q !== '' && l.getAttribute('data-name').indexOf(q) === -1 && !l.querySelector('input').checked; });
            more();
        });
    }

    form.addEventListener('submit', function (e) {
        if (!channels().length) { e.preventDefault(); alert('Pick at least one way to send it.'); return; }
        if (members === 0) { e.preventDefault(); alert('Nobody matches: widen who it goes to.'); return; }
        if (!confirm('Send "' + form.elements.title.value.trim() + '" to ' + fmt(members) + (members === 1 ? ' member' : ' members') + '?')) { e.preventDefault(); return; }
        document.getElementById('bcSend').disabled = true;
    });

    var test = document.getElementById('bcTest');
    if (test) {
        test.addEventListener('click', function () {
            var out = document.getElementById('bcTestOut');
            out.className = 'bc-test-out'; out.textContent = 'Sending…';
            test.disabled = true;
            fetch(<?= json_encode(url('admin/notifications/test')) ?>, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { out.className = 'bc-test-out ' + (d.ok ? 'ok' : 'bad'); out.textContent = d.message; })
                .catch(function () { out.className = 'bc-test-out bad'; out.textContent = 'It did not go: try again.'; })
                .finally(function () { test.disabled = false; });
        });
    }

    // Emails still going out: follow them (and, where no background sender runs, keep them going)
    var items = [].filter.call(document.querySelectorAll('.bc-item'), function (li) { return +li.getAttribute('data-queued') > 0; });
    function poll() {
        if (!items.length) return;
        var fd = new FormData();
        fd.append('_csrf', csrf);
        fd.append('ids', items.map(function (li) { return li.getAttribute('data-id'); }).join(','));
        fetch(<?= json_encode(url('admin/notifications/progress')) ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                d.broadcasts.forEach(function (b) {
                    var li = document.querySelector('.bc-item[data-id="' + b.id + '"]');
                    if (!li) return;
                    var bits = [fmt(b.sent) + ' of ' + fmt(b.total) + ' emails sent'];
                    if (b.failed) bits.push(fmt(b.failed) + ' failed');
                    if (b.queued) bits.push(fmt(b.queued) + ' waiting');
                    li.querySelector('[data-k=line]').textContent = bits.join(' · ');
                    li.querySelector('[data-k=unsub]').textContent = fmt(b.unsubscribes) + ' unsubscribed';
                    var bar = li.querySelector('[data-k=bar]');
                    if (bar && b.total) bar.style.width = Math.min(100, Math.round((b.sent + b.failed) * 100 / b.total)) + '%';
                    li.setAttribute('data-queued', b.queued);
                });
                items = items.filter(function (li) { return +li.getAttribute('data-queued') > 0; });
                if (items.length) setTimeout(poll, 3000);
            })
            .catch(function () { setTimeout(poll, 8000); });
    }
    if (items.length) setTimeout(poll, 1500);
})();
</script>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layout.php';
