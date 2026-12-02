<?php ob_start(); ?>
<div class="page">
    <div class="page-header" style="margin-bottom: 24px;">
        <h1 class="page-title">Traffic</h1>
        <div class="page-desc">Visits to the pages you track, where they came from, and what visitors use.</div>
    </div>

    <style>
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }

        .stat-card {
            padding: 24px; 
            display: flex; 
            align-items: center; 
            gap: 20px;
        }

        .stat-card-icon {
            width: 48px; 
            height: 48px; 
            border-radius: 12px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-size: 20px;
            flex-shrink: 0;
        }

        .stat-card > div:last-child {
            min-width: 0;
        }

        .stat-card-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-2);
            line-height: 1.3;
        }

        .tr-filter-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-2);
        }

        .tr-hint {
            font-size: 12px;
            color: var(--text-2);
            white-space: nowrap;
        }

        @media (max-width: 1024px) {
            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .tr-dates {
                border-left: none !important;
                padding-left: 0 !important;
                min-width: 100% !important;
            }
            .tr-hint {
                display: none;
            }
        }

        .stat-card-value {
            font-size: 24px; 
            font-weight: 700; 
            color: var(--text); 
            line-height: 1.2; 
            margin-top: 4px;
        }

        @media (max-width: 768px) {
            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            .stat-card {
                padding: 10px 12px;
                gap: 10px;
                flex-direction: row;
                align-items: center;
                min-height: 60px;
            }
            .stat-card-icon {
                width: 32px;
                height: 32px;
                font-size: 14px;
                border-radius: 6px;
            }
            .stat-card-value {
                font-size: 15px;
                margin-top: 0;
            }
            .stat-card-label {
                font-size: 11px;
                margin-bottom: 2px;
            }
        }
    </style>

    <!-- Filter Form - Compact -->
    <div style="width: 100%; margin-bottom: 24px;">
        <form method="GET" action="<?= url('admin/traffic') ?>" style="display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; background: var(--surface); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); box-shadow: var(--shadow-sm); width: 100%;">
            <div style="display: flex; flex-direction: column; gap: 4px; flex: 2; min-width: 180px;">
                <label class="tr-filter-label" for="tr-path">Page</label>
                <select name="path" id="tr-path" class="form-input" style="padding: 6px 10px; font-size: 13px; width: 100%; height: 36px;">
                    <?php foreach ($availablePaths as $path): ?>
                        <option value="<?= htmlspecialchars($path) ?>" <?= $selectedPath == $path ? 'selected' : '' ?>><?= htmlspecialchars($path) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="tr-dates" style="display: flex; gap: 12px; flex: 2; min-width: 260px; border-left: 1px solid var(--border); padding-left: 16px;">
                <div style="display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 0;">
                    <label class="tr-filter-label" for="tr-from">From</label>
                    <input type="date" name="from" id="tr-from" value="<?= htmlspecialchars($from) ?>" class="form-input" style="padding: 6px 10px; font-size: 13px; width: 100%; height: 36px;">
                </div>
                <div style="display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 0;">
                    <label class="tr-filter-label" for="tr-to">To</label>
                    <input type="date" name="to" id="tr-to" value="<?= htmlspecialchars($to) ?>" class="form-input" style="padding: 6px 10px; font-size: 13px; width: 100%; height: 36px;">
                </div>
            </div>

            <div style="display: flex; gap: 8px; padding-bottom: 1px;">
                <button type="submit" class="btn btn-primary" style="padding: 0 16px; height: 36px; font-size: 13px; white-space: nowrap;">Apply</button>
                <?php if (isset($_GET['from']) || isset($_GET['path'])): ?>
                    <a href="<?= url('admin/traffic') ?>" class="btn btn-ghost" style="padding: 0 16px; height: 36px; font-size: 13px; white-space: nowrap; display: flex; align-items: center;">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Top Level Dashboard -->
    <div class="stat-grid">
        <!-- Visitors Today -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--info-soft); color: var(--info);">
                <i class="fas fa-eye" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Page views today</div>
                <div class="stat-card-value"><?= number_format($visitorsToday) ?></div>
            </div>
        </div>

        <!-- Total Visitors All Time -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: color-mix(in srgb, var(--purple) 12%, transparent); color: var(--purple);">
                <i class="fas fa-globe" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Page views, all time</div>
                <div class="stat-card-value"><?= number_format($totalVisitorsAllTime) ?></div>
            </div>
        </div>

        <!-- Visitors in Range -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--success-soft); color: var(--success);">
                <i class="fas fa-chart-area" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Page views in these dates</div>
                <div class="stat-card-value"><?= number_format($visitorsRange) ?></div>
            </div>
        </div>

        <!-- Unique visitors to the selected page in these dates (one per IP address) -->
        <div class="card stat-card">
            <div class="stat-card-icon" style="background: var(--warning-soft); color: var(--warning);">
                <i class="fas fa-users" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Unique visitors in these dates</div>
                <div class="stat-card-value"><?= number_format($totalUniques) ?></div>
            </div>
        </div>
    </div>

    <!-- Traffic Chart -->
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <h2 class="card-title">Page views per day</h2>
            <span class="tr-hint"><i class="fas fa-calendar-day" aria-hidden="true"></i> Selected dates</span>
        </div>
        <div class="card-body">
            <div id="trafficChart" style="width: 100%; height: 350px;"></div>
        </div>
    </div>

    <!-- Hourly Heatmap Chart -->
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <div>
                <h2 class="card-title">Page views by hour</h2>
                <p class="card-sub">The busiest times of day, in the server's time zone.</p>
            </div>
            <span class="tr-hint"><i class="fas fa-clock" aria-hidden="true"></i> 24 hours</span>
        </div>
        <div class="card-body">
            <div id="hourlyChart" style="width: 100%; height: 300px;"></div>
        </div>
    </div>

    <!-- Analytics Group -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px; margin-bottom: 24px;">
        
        <!-- Top 10 Referrers (Summary) -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Top sources</h2>
                <span style="font-size: 12px; color: var(--text-2);">Site</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php if (empty($topReferrers)): ?>
                            <tr><td style="padding: 20px; text-align: center; color: var(--text-2);">No data for these dates.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topReferrers as $referrer => $count): ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border); font-weight: 500;"><?= htmlspecialchars($referrer) ?></td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border); color: var(--text-2); font-weight: 600;"><?= number_format($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Top Browsers -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Browsers</h2>
                <span style="font-size: 12px; color: var(--text-2);">Views</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php if (empty($topBrowsers)): ?>
                            <tr><td style="padding: 20px; text-align: center; color: var(--text-2);">No data for these dates.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topBrowsers as $browser => $count): 
                                $bIcon = 'fa-globe';
                                if ($browser == 'Chrome') $bIcon = 'fa-chrome';
                                elseif ($browser == 'Safari') $bIcon = 'fa-safari';
                                elseif ($browser == 'Firefox') $bIcon = 'fa-firefox';
                                elseif ($browser == 'Edge') $bIcon = 'fa-edge';
                                elseif ($browser == 'Opera') $bIcon = 'fa-opera';
                            ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border); font-weight: 500;">
                                        <i class="fab <?= $bIcon ?> fa-fw" style="color: var(--text-3); margin-right: 8px;"></i> <?= htmlspecialchars($browser) ?>
                                    </td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border); color: var(--text-2); font-weight: 600;"><?= number_format($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Top Platforms -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Platforms</h2>
                <span style="font-size: 12px; color: var(--text-2);">Views</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php if (empty($topPlatforms)): ?>
                            <tr><td style="padding: 20px; text-align: center; color: var(--text-2);">No data for these dates.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topPlatforms as $platform => $count): 
                                $pIcon = 'fa-laptop';
                                if ($platform == 'Windows') $pIcon = 'fa-windows';
                                elseif ($platform == 'Mac' || $platform == 'iOS') $pIcon = 'fa-apple';
                                elseif ($platform == 'Android') $pIcon = 'fa-android';
                                elseif ($platform == 'Linux') $pIcon = 'fa-linux';
                            ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border); font-weight: 500;">
                                        <i class="fab <?= $pIcon ?> fa-fw" style="color: var(--text-3); margin-right: 8px;"></i> <?= htmlspecialchars($platform) ?>
                                    </td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border); color: var(--text-2); font-weight: 600;"><?= number_format($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Device Types -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Devices</h2>
                <span style="font-size: 12px; color: var(--text-2);">Views</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php if (empty($topDevices)): ?>
                            <tr><td style="padding: 20px; text-align: center; color: var(--text-2);">No data for these dates.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topDevices as $device => $count): 
                                $dIcon = 'fa-desktop';
                                if ($device == 'Mobile') $dIcon = 'fa-mobile-screen';
                                elseif ($device == 'Tablet') $dIcon = 'fa-tablet-screen-button';
                            ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border); font-weight: 500;">
                                        <i class="fas <?= $dIcon ?> fa-fw" style="color: var(--text-3); margin-right: 8px;"></i> <?= htmlspecialchars($device) ?>
                                    </td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border); color: var(--text-2); font-weight: 600;"><?= number_format($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Top Countries -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Countries</h2>
                    <?php if (empty(setting('ipinfo_token', ''))): ?>
                        <div style="font-size: 12px; color: var(--text-2); margin-top: 4px;">
                            Countries come from Cloudflare's header, or from IPinfo with a token.
                            <a href="<?= url('admin/settings') ?>" style="color: var(--accent-ink); text-decoration: underline;">Add a token</a>
                        </div>
                    <?php endif; ?>
                </div>
                <span style="font-size: 12px; color: var(--text-2);">Views</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php if (empty($topCountries)): ?>
                            <tr><td style="padding: 20px; text-align: center; color: var(--text-2);">No country data for these dates.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topCountries as $row): ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border); font-weight: 500;">
                                        <i class="fas fa-earth-americas fa-fw" style="color: var(--text-3); margin-right: 8px;"></i> <?= htmlspecialchars($row['country']) ?>
                                    </td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border); color: var(--text-2); font-weight: 600;"><?= number_format($row['count']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Top Languages -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Languages</h2>
                <span style="font-size: 12px; color: var(--text-2);">Views</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php if (empty($topLanguages)): ?>
                            <tr><td style="padding: 20px; text-align: center; color: var(--text-2);">No data for these dates.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topLanguages as $row): ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border); font-weight: 500;">
                                        <i class="fas fa-language fa-fw" style="color: var(--text-3); margin-right: 8px;"></i> <?= htmlspecialchars($row['language']) ?>
                                    </td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border); color: var(--text-2); font-weight: 600;"><?= number_format($row['count']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Deep Dive Referrers -->
    <div class="card" style="margin-top: 24px;">
        <div class="card-header">
            <div>
                <h2 class="card-title">Referring pages</h2>
                <p class="card-sub">The exact pages that sent visitors here.</p>
            </div>
            <span class="tr-hint"><i class="fas fa-search-plus" aria-hidden="true"></i> Full addresses</span>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th style="padding: 12px 20px; text-align: left; font-size: 12px; color: var(--text-2); border-bottom: 1px solid var(--border);">Page</th>
                            <th style="padding: 12px 20px; text-align: right; font-size: 12px; color: var(--text-2); border-bottom: 1px solid var(--border); width: 120px;">Views</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($topFullReferrers)): ?>
                            <tr>
                                <td colspan="2" style="padding: 40px; text-align: center; color: var(--text-2);">No referring pages for these dates.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($topFullReferrers as $row): ?>
                                <tr>
                                    <td style="padding: 12px 20px; border-bottom: 1px solid var(--border);">
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <div style="width: 32px; height: 32px; border-radius: 6px; background: var(--surface-2); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                                <i class="fas fa-link" style="font-size: 12px; color: var(--text-3);" aria-hidden="true"></i>
                                            </div>
                                            <div style="overflow: hidden; min-width: 0;">
                                                <a href="<?= htmlspecialchars($row['url']) ?>" target="_blank" rel="noopener noreferrer" class="link" style="font-size: 13px; font-weight: 500; display: block; white-space: nowrap; text-overflow: ellipsis; overflow: hidden; max-width: 800px;">
                                                    <?= htmlspecialchars($row['url']) ?>
                                                </a>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="padding: 12px 20px; text-align: right; border-bottom: 1px solid var(--border);">
                                        <span style="font-weight: 700; color: var(--text);">
                                            <?= number_format($row['count']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="<?= htmlspecialchars(url('assets/lx-chart.js')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/lx-chart.js') ?>"></script>
<script>
    // Drawn by LaunchX's own chart script: colours follow the theme by themselves
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.LxChart) return;
        LxChart(document.getElementById('trafficChart'), {
            type: 'bar',
            labels: <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>,
            values: <?= json_encode($chartData) ?>,
            name: 'Page views',
            labelsName: 'Day',
            partial: <?= $to === date('Y-m-d') ? 'true' : 'false' ?>, // today isn't over yet
            label: 'Bar chart of page views per day for the selected dates',
        });
        LxChart(document.getElementById('hourlyChart'), {
            type: 'bar',
            labels: <?= json_encode($hourlyLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>,
            values: <?= json_encode($hourlyData) ?>,
            name: 'Page views',
            labelsName: 'Hour',
            label: 'Bar chart of page views for each hour of the day',
        });
    });
</script>

<?php if (!empty($showDisabledModal)): ?>
    <style>
        .overlay-blur {
            position: fixed;
            top: 56px;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.4);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 90;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        @media (min-width: 768px) {
            .overlay-blur {
                left: 220px;
            }
        }

        .modal-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            max-width: 440px;
            width: 100%;
            padding: 32px;
            text-align: center;
            animation: modalFadeIn 0.3s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: scale(0.95) translateY(10px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        .modal-icon {
            width: 60px;
            height: 60px;
            background: rgba(239, 68, 68, 0.1);
            color: var(--error);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 20px auto;
        }

        .modal-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 12px;
        }

        .modal-desc {
            font-size: 13px;
            color: var(--text-2);
            line-height: 1.6;
            margin-bottom: 24px;
        }

        .modal-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-fill);
            color: white;
            font-weight: 600;
            font-size: 13px;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            transition: opacity 0.2s;
        }

        .modal-btn:hover {
            opacity: 0.9;
        }
    </style>
    <div class="overlay-blur">
        <div class="modal-card" role="alertdialog" aria-modal="true" aria-labelledby="trOffTitle" aria-describedby="trOffDesc">
            <div class="modal-icon" aria-hidden="true">
                <i class="fas fa-eye-slash"></i>
            </div>
            <h2 class="modal-title" id="trOffTitle">The public home page is off</h2>
            <div class="modal-desc" id="trOffDesc">
                Visits are tracked on the home page (<strong>/home/index</strong>), and it is turned off in Settings. No other page has recorded a visit yet.
            </div>
            <a href="<?= url('admin/settings?section=identity') ?>" class="modal-btn" id="trOffBtn">
                <i class="fas fa-sliders" style="margin-right: 8px;" aria-hidden="true"></i> Open settings
            </a>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const btn = document.getElementById('trOffBtn');
            if (btn) btn.focus();
        });
    </script>
<?php endif; ?>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
