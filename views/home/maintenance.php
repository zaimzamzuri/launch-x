<?php ob_start(); ?>
<div class="maintenance-wrapper">
    <div class="maintenance-background">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <div class="maintenance-card">
        <div class="status-badge">
            <div class="status-glow"></div>
            <i class="fas fa-tools"></i>
            <span><?= te('Maintenance') ?></span>
        </div>

        <h1 class="maintenance-title"><?= th("We're fine-tuning {br}{hl}our platform{/hl}", ['br' => '<br>', 'hl' => '<span>', '/hl' => '</span>']) ?></h1>

        <p class="maintenance-text">
            <?= te("We are currently performing scheduled maintenance to bring you new features and improvements. We'll be back online in just a moment.") ?>
        </p>

        <?php 
        $until = setting('maintenance_until'); 
        $isPreview = $isPreview ?? false;
        
        // Simulation for preview
        if ($isPreview && !$until) {
            $until = date('Y-m-d H:i:s', time() + 600); // 10 mins
        }
        ?>

        <?php if ($until): ?>
            <div class="completion-meta">
                <span class="meta-label"><?= te('Estimated completion') ?></span>
                <span class="meta-value" id="completionTime" data-utc="<?= date('c', strtotime($until)) ?>">
                    <?= date('h:i A | d M Y', strtotime($until)) ?>
                </span>
            </div>

            <div id="countdown" class="countdown-grid">
                <div class="timer-card">
                    <span id="hours" class="timer-num">00</span>
                    <span class="timer-tag"><?= te('Hours') ?></span>
                </div>
                <div class="timer-divider">:</div>
                <div class="timer-card">
                    <span id="minutes" class="timer-num">00</span>
                    <span class="timer-tag"><?= te('Minutes') ?></span>
                </div>
                <div class="timer-divider">:</div>
                <div class="timer-card">
                    <span id="seconds" class="timer-num">00</span>
                    <span class="timer-tag"><?= te('Seconds') ?></span>
                </div>
            </div>

            <?php if ($isPreview && !setting('maintenance_until')): ?>
                <div style="font-size: 10px; color: var(--accent-ink); margin-top: -30px; margin-bottom: 30px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;">
                    <i class="fas fa-eye"></i> Preview with a sample 10-minute timer
                </div>
            <?php endif; ?>

            <script>
                // Use ISO 8601 format for reliable cross-browser/timezone parsing
                const endTime = new Date("<?= date('c', strtotime($until)) ?>").getTime();

                function updateCountdown() {
                    const now = new Date().getTime();
                    const diff = endTime - now;

                    if (diff < 0) {
                        document.getElementById('countdown').innerHTML = "<div class='ready-badge'>" + <?= json_encode(te('Ready for launch!'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?> + "</div>";
                        return;
                    }

                    const totalHours = Math.floor(diff / (1000 * 60 * 60));
                    const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                    const seconds = Math.floor((diff % (1000 * 60)) / 1000);

                    const hEl = document.getElementById('hours');
                    const mEl = document.getElementById('minutes');
                    const sEl = document.getElementById('seconds');

                    if (hEl) hEl.innerText = totalHours.toString().padStart(2, '0');
                    if (mEl) mEl.innerText = minutes.toString().padStart(2, '0');
                    if (sEl) sEl.innerText = seconds.toString().padStart(2, '0');
                }

                // Localize the displayed time for the user's browser
                function localizeTime() {
                    const el = document.getElementById('completionTime');
                    if (!el) return;
                    
                    const utcDate = el.getAttribute('data-utc');
                    if (!utcDate) return;

                    const date = new Date(utcDate);
                    const options = { 
                        hour: '2-digit', 
                        minute: '2-digit', 
                        hour12: true 
                    };
                    const dateOptions = {
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric'
                    };
                    
                    // Format: 04:19 PM | 03 May 2026
                    const timeStr = date.toLocaleTimeString([], options).toUpperCase();
                    const dateStr = date.toLocaleDateString([], dateOptions);
                    
                    el.innerText = `${timeStr} | ${dateStr}`;
                }

                setInterval(updateCountdown, 1000);
                updateCountdown();
                localizeTime();
            </script>
        <?php endif; ?>

        <div class="card-footer">
            <div class="footer-line"></div>
            <p><?= te('Thank you for your patience') ?></p>
            <div class="footer-line"></div>
        </div>
    </div>
</div>

<style>
    .maintenance-wrapper {
        min-height: calc(100vh - 68px); /* Account for navbar in preview */
        width: 100%;
        display: flex;
        align-items: flex-start; /* Shifted from center to reduce perceived top padding */
        justify-content: center;
        position: relative;
        overflow: hidden;
        background: var(--bg);
        font-family: var(--font-sans);
        padding: 60px 20px; /* Consistent top-weighted padding */
        transition: background 0.3s ease;
    }

    .maintenance-background {
        position: absolute;
        inset: 0;
        z-index: 0;
    }

    .blob {
        position: absolute;
        width: 400px;
        height: 400px;
        background: var(--accent-fill);
        filter: blur(120px);
        opacity: 0.15;
        border-radius: 50%;
        animation: blobMove 20s infinite alternate;
    }

    .blob-1 { top: -100px; left: -100px; }
    .blob-2 { bottom: -100px; right: -100px; background: #8b5cf6; }
    .blob-3 { top: 50%; left: 50%; transform: translate(-50%, -50%); background: #ec4899; opacity: 0.1; }

    @keyframes blobMove {
        0% { transform: translate(0, 0); }
        100% { transform: translate(100px, 50px) scale(1.1); }
    }

    .maintenance-card {
        position: relative;
        z-index: 10;
        width: 100%;
        max-width: 600px;
        background: var(--surface);
        backdrop-filter: blur(20px);
        border: 1px solid var(--border);
        border-radius: 32px;
        padding: 40px 40px 60px; /* Reduced top padding from 60px to 40px */
        text-align: center;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.1);
        transition: all 0.3s ease;
    }

    /* Dark Mode specific shadows */
    .dark .maintenance-card {
        background: rgba(255, 255, 255, 0.03);
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: var(--accent-soft);
        border: 1px solid var(--accent-border);
        padding: 8px 16px;
        border-radius: 100px;
        color: var(--accent-ink);
        font-size: 13px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 30px;
        position: relative;
    }

    .status-glow {
        width: 8px;
        height: 8px;
        background: var(--accent-fill);
        border-radius: 50%;
        box-shadow: 0 0 12px var(--accent);
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { opacity: 0.4; transform: scale(0.9); }
        50% { opacity: 1; transform: scale(1.1); }
    }

    .maintenance-title {
        font-size: 42px;
        font-weight: 800;
        color: var(--text);
        line-height: 1.1;
        margin-bottom: 20px;
        letter-spacing: -0.02em;
    }

    .maintenance-title span {
        background: linear-gradient(90deg, var(--accent), #8b5cf6);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .maintenance-text {
        font-size: 16px;
        color: var(--text-2);
        line-height: 1.6;
        max-width: 480px;
        margin: 0 auto 40px;
    }

    .completion-meta {
        background: var(--accent-soft);
        border: 1px dashed var(--accent-border);
        padding: 15px;
        border-radius: 16px;
        display: flex;
        flex-direction: column;
        gap: 4px;
        margin-bottom: 30px;
    }

    .meta-label {
        font-size: 11px;
        text-transform: uppercase;
        color: var(--text-3);
        font-weight: 600;
        letter-spacing: 0.05em;
    }

    .meta-value {
        font-size: 18px;
        color: var(--text);
        font-weight: 700;
    }

    .countdown-grid {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 15px;
        margin-bottom: 40px;
    }

    .timer-card {
        background: var(--surface-2);
        border: 1px solid var(--border);
        width: 100px;
        padding: 20px 10px;
        border-radius: 20px;
        transition: transform 0.3s;
    }

    .timer-card:hover {
        transform: translateY(-5px);
        background: var(--surface);
    }

    .timer-num {
        display: block;
        font-size: 32px;
        font-weight: 800;
        color: var(--text);
        line-height: 1;
        margin-bottom: 4px;
    }

    .timer-tag {
        font-size: 11px;
        color: var(--text-3);
        text-transform: uppercase;
        font-weight: 700;
        letter-spacing: 0.05em;
    }

    .timer-divider {
        font-size: 24px;
        color: var(--border);
        font-weight: 700;
        padding-bottom: 20px;
    }

    .ready-badge {
        font-size: 24px;
        font-weight: 800;
        color: var(--accent-ink);
        text-transform: uppercase;
        letter-spacing: 0.1em;
    }

    .card-footer {
        display: flex;
        align-items: center;
        gap: 15px;
        color: var(--text-3);
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.1em;
    }

    .footer-line {
        flex: 1;
        height: 1px;
        background: var(--border);
    }

    @media (max-width: 600px) {
        .maintenance-card { padding: 40px 24px; border-radius: 24px; }
        .maintenance-title { font-size: 32px; }
        .timer-card { width: 80px; }
        .timer-num { font-size: 24px; }
        .timer-divider { display: none; }
    }
</style>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
