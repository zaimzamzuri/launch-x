<?php ob_start(); ?>
<style>
    .home-hero {
        padding: 100px 20px 80px;
        text-align: center;
        position: relative;
        overflow: hidden;
        background: radial-gradient(circle at top, var(--accent-soft) 0%, transparent 60%);
    }

    .home-hero::before {
        content: '';
        position: absolute;
        top: 0;
        left: 50%;
        transform: translateX(-50%);
        width: 100%;
        max-width: 1200px;
        height: 100%;
        background: radial-gradient(circle at 20% 30%, rgba(var(--accent-rgb), 0.05) 0%, transparent 40%),
                    radial-gradient(circle at 80% 70%, rgba(var(--accent-rgb), 0.05) 0%, transparent 40%);
        pointer-events: none;
    }

    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: var(--surface-2);
        border: 1px solid var(--border);
        padding: 6px 14px;
        border-radius: 99px;
        font-size: 13px;
        font-weight: 600;
        color: var(--text-2);
        margin-bottom: 24px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
    }

    .hero-badge i {
        color: var(--accent-ink);
    }

    .hero-title {
        font-size: 56px;
        font-weight: 800;
        line-height: 1.15;
        letter-spacing: -0.03em;
        color: var(--text);
        max-width: 800px;
        margin: 0 auto 20px;
    }

    .hero-title span {
        background: linear-gradient(135deg, var(--accent-ink), #7c3aed);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .dark .hero-title span {
        background: linear-gradient(135deg, var(--accent-ink), #c4b5fd);
        -webkit-background-clip: text;
    }

    .hero-desc {
        font-size: 18px;
        color: var(--text-2);
        max-width: 600px;
        margin: 0 auto 36px;
        line-height: 1.6;
    }

    .hero-ctas {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 16px;
        margin-bottom: 60px;
    }

    .btn-hero-primary {
        background: linear-gradient(135deg, var(--accent-fill), var(--accent-hover));
        color: white;
        padding: 14px 28px;
        border-radius: 12px;
        font-weight: 700;
        font-size: 16px;
        text-decoration: none;
        box-shadow: 0 10px 25px var(--accent-soft);
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .btn-hero-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 15px 30px var(--accent-soft);
    }

    .btn-hero-secondary {
        background: var(--surface);
        border: 1.5px solid var(--border);
        color: var(--text);
        padding: 14px 28px;
        border-radius: 12px;
        font-weight: 600;
        font-size: 16px;
        text-decoration: none;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .btn-hero-secondary:hover {
        background: var(--surface-2);
        border-color: var(--text-3);
    }

    /* CSS Interactive Mockup */
    .mockup-container {
        max-width: 1000px;
        margin: 0 auto;
        padding: 0 20px;
        perspective: 1000px;
    }

    .app-mockup {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 16px;
        box-shadow: 0 30px 60px -15px rgba(0, 0, 0, 0.18);
        overflow: hidden;
        transform: rotateX(5deg);
        transition: transform 0.5s;
    }

    .app-mockup:hover {
        transform: rotateX(0deg) scale(1.01);
    }

    .mockup-header {
        background: var(--surface-2);
        padding: 12px 20px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: var(--border);
    }

    .dot-red { background: #ef4444; }
    .dot-yellow { background: #eab308; }
    .dot-green { background: #22c55e; }

    .mockup-address {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 6px;
        padding: 4px 12px;
        font-size: 11px;
        color: var(--text-3);
        flex: 1;
        max-width: 400px;
        margin: 0 auto;
        text-align: center;
    }

    .mockup-body {
        padding: 30px;
        display: flex;
        gap: 20px;
        min-height: 350px;
        background: var(--surface);
        text-align: left;
    }

    .mockup-sidebar {
        width: 180px;
        border-right: 1px solid var(--border);
        padding-right: 20px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .mockup-side-item {
        height: 28px;
        background: var(--surface-2);
        border-radius: 6px;
        width: 100%;
    }

    .mockup-side-item.active {
        background: var(--accent-soft);
        border-left: 3px solid var(--accent);
    }

    .mockup-content {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .mockup-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
    }

    .mockup-card {
        background: var(--surface-2);
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: 16px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    /* Features Section */
    .features-section {
        padding: 80px 20px;
        max-width: 1200px;
        margin: 0 auto;
        text-align: center;
    }

    .section-title {
        font-size: 36px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 12px;
        letter-spacing: -0.02em;
    }

    .section-subtitle {
        font-size: 16px;
        color: var(--text-2);
        max-width: 600px;
        margin: 0 auto 50px;
    }

    .features-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 30px;
    }

    .feature-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 20px;
        padding: 40px 30px;
        text-align: left;
        transition: all 0.3s;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
    }

    .feature-card:hover {
        transform: translateY(-5px);
        border-color: var(--accent);
        box-shadow: 0 20px 40px -15px var(--accent-soft);
    }

    .feature-icon {
        width: 56px;
        height: 56px;
        border-radius: 14px;
        background: var(--accent-soft);
        color: var(--accent-ink);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        margin-bottom: 24px;
    }

    .feature-name {
        font-size: 20px;
        font-weight: 700;
        color: var(--text);
        margin-bottom: 12px;
    }

    .feature-desc {
        font-size: 14px;
        color: var(--text-2);
        line-height: 1.6;
    }

    /* Pricing Section */
    .pricing-section {
        padding: 80px 20px;
        background: var(--surface-2);
        border-top: 1px solid var(--border);
        border-bottom: 1px solid var(--border);
    }

    .pricing-container {
        max-width: 1200px;
        margin: 0 auto;
        text-align: center;
    }

    .pricing-grid {
        display: flex;
        justify-content: center;
        flex-wrap: wrap;
        gap: 30px;
        margin-top: 50px;
    }

    .pricing-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 20px;
        padding: 40px 30px;
        width: 100%;
        max-width: 360px;
        text-align: left;
        position: relative;
        transition: all 0.3s;
        display: flex;
        flex-direction: column;
    }

    .pricing-grid.many {
        gap: 24px;
    }

    .pricing-grid.many .pricing-card {
        max-width: 280px;
        padding: 32px 24px;
    }

    .pricing-grid.many .plan-price {
        font-size: 34px;
    }

    .pricing-card.popular {
        border-color: var(--accent);
        box-shadow: 0 20px 40px -15px var(--accent-soft);
        transform: scale(1.03);
    }

    .pricing-card.popular::before {
        content: <?= json_encode(mb_strtoupper(t('Recommended')), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
        position: absolute;
        top: 20px;
        right: 20px;
        background: var(--accent-fill);
        color: white;
        font-size: 10px;
        font-weight: 800;
        padding: 4px 10px;
        border-radius: 99px;
        letter-spacing: 0.05em;
    }

    .plan-name {
        font-size: 22px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 8px;
    }

    .plan-price {
        font-size: 40px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 24px;
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        white-space: nowrap;
    }

    .plan-was {
        font-size: 14px;
        color: var(--text-3);
        margin-bottom: 2px;
    }

    .plan-sale {
        font-weight: 800;
        color: var(--error);
        margin-left: 6px;
        text-transform: uppercase;
        font-size: 12px;
    }

    .plan-price span {
        font-size: 16px;
        font-weight: 500;
        color: var(--text-2);
        margin-left: 4px;
    }

    .plan-features {
        list-style: none;
        margin-bottom: 32px;
        flex: 1;
    }

    .plan-features li {
        font-size: 14px;
        color: var(--text-2);
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .plan-features li i {
        color: var(--success);
    }

    .plan-btn {
        width: 100%;
        padding: 12px;
        border-radius: 10px;
        font-weight: 700;
        text-align: center;
        text-decoration: none;
        transition: all 0.2s;
    }

    .plan-btn.primary {
        background: var(--accent-fill);
        color: white;
    }

    .plan-btn.primary:hover {
        background: var(--accent-hover);
    }

    .plan-btn.secondary {
        background: var(--surface-2);
        border: 1px solid var(--border);
        color: var(--text);
    }

    .plan-btn.secondary:hover {
        background: var(--border);
    }

    /* CTA Section */
    .cta-section {
        padding: 100px 20px;
        text-align: center;
        max-width: 800px;
        margin: 0 auto;
    }

    .cta-title {
        font-size: 42px;
        font-weight: 800;
        color: var(--text);
        margin-bottom: 16px;
        letter-spacing: -0.02em;
    }

    .cta-desc {
        font-size: 16px;
        color: var(--text-2);
        margin-bottom: 32px;
        line-height: 1.6;
    }

    @media (max-width: 768px) {
        .home-hero {
            padding: 60px 20px 40px;
        }
        .hero-title {
            font-size: 38px;
        }
        .hero-desc {
            font-size: 16px;
        }
        .hero-ctas {
            flex-direction: column;
            width: 100%;
            max-width: 320px;
            margin: 0 auto 40px;
        }
        .btn-hero-primary, .btn-hero-secondary {
            width: 100%;
            justify-content: center;
        }
        .mockup-container {
            display: none;
        }
        .pricing-card.popular {
            transform: scale(1);
        }
    }
</style>

<div class="home-hero">
    <div class="hero-badge">
        <i class="fas fa-wand-magic-sparkles"></i>
        <span><?= te('Built for developers and makers') ?></span>
    </div>
    <h1 class="hero-title"><?= th('Launch your product faster with {app}', ['app' => '<span>' . htmlspecialchars(setting('app_name', 'LaunchX')) . '</span>']) ?></h1>
    <p class="hero-desc"><?= te('Accounts, payments, a store and an admin panel, ready on day one. Light and fast: plain PHP with no framework and no build step.') ?></p>
    
    <div class="hero-ctas">
        <a href="<?= url('register') ?>" class="btn-hero-primary">
            <span><?= te('Get started free') ?></span>
            <i class="fas fa-arrow-right"></i>
        </a>
        <a href="<?= url('login') ?>" class="btn-hero-secondary">
            <span><?= te('Sign in') ?></span>
        </a>
    </div>

    <!-- App Shell Interactive Preview Mockup -->
    <div class="mockup-container">
        <div class="app-mockup">
            <div class="mockup-header">
                <div class="dot dot-red"></div>
                <div class="dot dot-yellow"></div>
                <div class="dot dot-green"></div>
                <div class="mockup-address">https://<?= htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'example.com') ?>/dashboard</div>
            </div>
            <div class="mockup-body">
                <div class="mockup-sidebar">
                    <div class="mockup-side-item active"></div>
                    <div class="mockup-side-item"></div>
                    <div class="mockup-side-item"></div>
                    <div style="flex:1;"></div>
                    <div class="mockup-side-item"></div>
                </div>
                <div class="mockup-content">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <div style="width:120px; height:20px; background:var(--surface-2); border-radius:4px;"></div>
                        <div style="width:80px; height:20px; background:var(--surface-2); border-radius:4px;"></div>
                    </div>
                    <div class="mockup-grid">
                        <div class="mockup-card">
                            <div style="width:40px; height:40px; border-radius:8px; background:var(--accent-soft);"></div>
                            <div style="width:80px; height:12px; background:var(--border); border-radius:3px;"></div>
                            <div style="width:120px; height:16px; background:var(--text-3); opacity:0.3; border-radius:3px; margin-top:5px;"></div>
                        </div>
                        <div class="mockup-card">
                            <div style="width:40px; height:40px; border-radius:8px; background:var(--accent-soft);"></div>
                            <div style="width:70px; height:12px; background:var(--border); border-radius:3px;"></div>
                            <div style="width:100px; height:16px; background:var(--text-3); opacity:0.3; border-radius:3px; margin-top:5px;"></div>
                        </div>
                        <div class="mockup-card">
                            <div style="width:40px; height:40px; border-radius:8px; background:var(--accent-soft);"></div>
                            <div style="width:90px; height:12px; background:var(--border); border-radius:3px;"></div>
                            <div style="width:110px; height:16px; background:var(--text-3); opacity:0.3; border-radius:3px; margin-top:5px;"></div>
                        </div>
                    </div>
                    <div style="flex:1; border:1px dashed var(--border); border-radius:10px; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:8px; padding:20px;">
                        <i class="fas fa-chart-line" style="font-size:24px; color:var(--text-3);"></i>
                        <div style="width:150px; height:12px; background:var(--surface-2); border-radius:3px;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="features-section">
    <h2 class="section-title"><?= te('Everything you need, built in') ?></h2>
    <p class="section-subtitle"><?= te('No framework and nothing to compile. Clean PHP that runs on any host, from a first test to real customers.') ?></p>

    <div class="features-grid">
        <div class="feature-card">
            <div class="feature-icon">
                <i class="fas fa-user-shield"></i>
            </div>
            <h3 class="feature-card-title feature-name"><?= te('Safe sign-in') ?></h3>
            <p class="feature-desc"><?= te('Sign-up with email verification, two-step sign-in, sign-in with Google and other providers, and password reset.') ?></p>
        </div>

        <div class="feature-card">
            <div class="feature-icon">
                <i class="fas fa-sliders"></i>
            </div>
            <h3 class="feature-card-title feature-name"><?= te('One admin panel') ?></h3>
            <p class="feature-desc"><?= te('Set your name, logo, colours, payments, email, search listing and installable app from one place.') ?></p>
        </div>

        <div class="feature-card">
            <div class="feature-icon">
                <i class="fas fa-puzzle-piece"></i>
            </div>
            <h3 class="feature-card-title feature-name"><?= te('Extension and API') ?></h3>
            <p class="feature-desc"><?= te('A browser extension that signs in with the same accounts, and an API with webhooks for your own apps.') ?></p>
        </div>
    </div>
</div>

<?php if (setting('billing_enabled', '1') === '1'): ?>
<div class="pricing-section">
    <div class="pricing-container">
        <h2 class="section-title"><?= te('Simple pricing') ?></h2>
        <p class="section-subtitle"><?= te('Start free. Pay when you need more.') ?></p>

        <?php
        // The real prices: each active plan (Admin > Plans), or the daily price with its discounts for
        // longer stays (Settings > Billing). Shown in the visitor's currency where a plan has one.
        $plans = $plans ?? [];
        $curCode = current_currency_code();
        $fixedPricing = setting('pricing_model', 'flexible') === 'fixed';
        ?>
        <?php $featured = count($plans) > 1 ? intdiv(count($plans), 2) : 0; // the plan to highlight ?>
        <div class="pricing-grid<?= $fixedPricing && count($plans) >= 3 ? ' many' : '' ?>">
            <div class="pricing-card">
                <div class="plan-name"><?= te('Free') ?></div>
                <?php $cc = current_currency(); ?>
                <div class="plan-price"><?= htmlspecialchars(($cc['position'] ?? 'prefix') === 'postfix' ? '0 ' . $cc['symbol'] : $cc['symbol'] . ' 0') ?></div>
                <ul class="plan-features">
                    <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('Your own account in a minute') ?></li>
                    <?php foreach (Limits::cardLines('free') as $line): ?>
                        <li><i class="fas fa-check" aria-hidden="true"></i> <?= htmlspecialchars($line) ?></li>
                    <?php endforeach; ?>
                    <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('Look around before you pay') ?></li>
                    <li><i class="fas fa-check" aria-hidden="true"></i> <?= te("Upgrade whenever you're ready") ?></li>
                </ul>
                <a href="<?= url('register') ?>" class="plan-btn secondary"><?= te('Start for free') ?></a>
            </div>

            <?php if ($fixedPricing): ?>
                <?php foreach ($plans as $i => $plan): ?>
                    <?php
                    if (!empty($plan['payment_link_url'])) {
                        // A Stripe payment link charges its own price, in the site's main currency
                        $offer = ['price' => (float) $plan['amount'], 'was' => null, 'sale' => null];
                        $planCur = default_currency()['code'];
                    } else {
                        $offer = plan_offer($plan, $curCode);
                        $planCur = $curCode;
                    }
                    $features = array_slice(array_merge(Limits::cardLines(Limits::planTier((int) $plan['id'])), array_values(array_filter(array_map('trim', explode("\n", (string) $plan['features']))))), 0, 8);
                    $days = (int) $plan['duration_days'];
                    ?>
                    <div class="pricing-card<?= $i === $featured ? ' popular' : '' ?>">
                        <div class="plan-name"><?= htmlspecialchars($plan['name']) ?></div>
                        <?php if ($offer['was'] !== null): ?>
                            <div class="plan-was"><s><?= format_currency($offer['was'], $planCur) ?></s><?php if ($offer['sale'] !== null): ?> <span class="plan-sale"><?= te('{sale} off', ['sale' => $offer['sale']]) ?></span><?php endif; ?></div>
                        <?php endif; ?>
                        <div class="plan-price"><?= format_currency($offer['price'], $planCur) ?> <span>/ <?= $days === 30 ? te('month') : ($days === 365 ? te('year') : htmlspecialchars(tn('{n} day', '{n} days', $days))) ?></span></div>
                        <ul class="plan-features">
                            <?php if ((int) ($plan['seats'] ?? 1) > 1): ?>
                                <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('For up to {n} people', ['n' => (int) $plan['seats']]) ?></li>
                            <?php endif; ?>
                            <?php foreach ($features as $feature): ?>
                                <li><i class="fas fa-check" aria-hidden="true"></i> <?= htmlspecialchars((string) preg_replace('/^[\p{So}\x{2022}\x{FE0F}*\-\s]+/u', '', $feature)) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <a href="<?= url('register') ?>" class="plan-btn <?= $i === $featured ? 'primary' : 'secondary' ?>"><?= te('Get {plan}', ['plan' => $plan['name']]) ?></a>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <?php
                $daily = (float) setting('daily_price', '1.00');
                $campaign = getCampaignDiscounts();
                $tiers = $campaign !== null ? [$campaign['d30'], $campaign['d90'], $campaign['d180'], $campaign['d365']]
                    : (setting('discount_enabled', '0') === '1' ? [(int) setting('discount_30_89', 10), (int) setting('discount_90_179', 15), (int) setting('discount_180_364', 25), (int) setting('discount_365', 35)] : [0]);
                $bestCut = max(array_map('intval', $tiers));
                $globalCode = global_currency()['code'];
                ?>
                <div class="pricing-card popular">
                    <div class="plan-name"><?= te('Pay as you go') ?></div>
                    <div class="plan-price"><?= format_currency($daily, $globalCode) ?> <span>/ <?= te('day') ?></span></div>
                    <ul class="plan-features">
                        <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('Everything, for the days you choose') ?></li>
                        <?php foreach (Limits::cardLines('paid') as $line): ?>
                            <li><i class="fas fa-check" aria-hidden="true"></i> <?= htmlspecialchars($line) ?></li>
                        <?php endforeach; ?>
                        <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('From 3 days up to a year at a time') ?></li>
                        <?php if ($bestCut > 0): ?>
                            <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('Up to {n}% off longer stays', ['n' => $bestCut]) ?></li>
                        <?php endif; ?>
                        <li><i class="fas fa-check" aria-hidden="true"></i> <?= te('No automatic renewal') ?></li>
                    </ul>
                    <a href="<?= url('register') ?>" class="plan-btn primary"><?= te('Get started') ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="cta-section">
    <h2 class="cta-title"><?= te('Ready to launch your next project?') ?></h2>
    <p class="cta-desc"><?= te('Create your account in a minute and see it for yourself.') ?></p>
    <a href="<?= url('register') ?>" class="btn-hero-primary" style="padding: 16px 36px; font-size: 18px;">
        <span><?= te('Create your account') ?></span>
        <i class="fas fa-rocket"></i>
    </a>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>