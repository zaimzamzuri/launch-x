<?php

class AffiliateController
{
    public function index()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        checkAndGeneratePayouts('/affiliate');

        $user = auth();
        $error = null;
        $errorField = null; // 'link': the error is also shown by the affiliate link field
        $success = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $tag = trim($_POST['affiliate_tag'] ?? '');

            // Validate tag
            if (empty($tag)) {
                $error = t("Affiliate link cannot be empty.");
            } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $tag)) {
                $error = t("Affiliate link can only contain letters, numbers, dashes, and underscores.");
            } elseif (strlen($tag) > 50) {
                $error = t("Affiliate link must be 50 characters or fewer.");
            } else {
                // Check if it's already taken
                $existing = User::where('affiliate_tag', '=', $tag);
                if (!empty($existing) && $existing[0]['id'] !== $user['id']) {
                    $error = t("This affiliate link is already taken by someone else.");
                    $errorField = 'link';
                } else {
                    $stmt = db()->prepare("UPDATE users SET affiliate_tag = ? WHERE id = ?");
                    if ($stmt->execute([$tag, $user['id']])) {
                        $success = t("Affiliate link updated successfully.");
                        // Update session
                        $_SESSION['user']['affiliate_tag'] = $tag;
                        $user['affiliate_tag'] = $tag;
                    } else {
                        $error = t("Failed to update affiliate link.");
                        $errorField = 'link';
                    }
                }
            }
        }

        // Fetch referred users (Latest 5 for dashboard)
        $stmt = db()->prepare("SELECT id, name, email, created_at FROM users WHERE affiliate_id = ? ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$user['id']]);
        $referredUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch earnings (Latest 5 for dashboard)
        $stmt = db()->prepare("SELECT * FROM affiliate_earnings WHERE affiliate_id = ? ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$user['id']]);
        $earnings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Earnings per currency (code => amount): commissions in different currencies are never added up
        $totalEarnings = affiliate_totals((int) $user['id']);
        $currentMonthStart = date('Y-m-01 00:00:00');
        $monthlyEarnings = affiliate_totals((int) $user['id'], 'AND created_at >= ?', [$currentMonthStart]);
        $cycleEarnings = affiliate_totals((int) $user['id'], 'AND payout_id IS NULL');

        // Get total counts for display
        $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE affiliate_id = ?");
        $stmt->execute([$user['id']]);
        $totalReferralsCount = $stmt->fetchColumn();

        // Calculate total earnings history count
        $stmt = db()->prepare("SELECT COUNT(*) FROM affiliate_earnings WHERE affiliate_id = ?");
        $stmt->execute([$user['id']]);
        $totalEarningsCount = $stmt->fetchColumn();

        // Calculate active referrals (subscribed ones)
        $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE affiliate_id = ? AND expires_at > NOW()");
        $stmt->execute([$user['id']]);
        $activeReferralsCount = $stmt->fetchColumn();

        // Fetch payout requests
        $stmt = db()->prepare("SELECT * FROM payouts WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$user['id']]);
        $payoutRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('affiliate/index', [
            'user' => $user,
            'error' => $error,
            'errorField' => $errorField,
            'success' => $success,
            'referredUsers' => $referredUsers,
            'earnings' => $earnings,
            'totalEarnings' => $totalEarnings,
            'monthlyEarnings' => $monthlyEarnings,
            'cycleEarnings' => $cycleEarnings,
            'totalReferralsCount' => $totalReferralsCount,
            'activeReferralsCount' => $activeReferralsCount,
            'totalEarningsCount' => $totalEarningsCount,
            'payoutRequests' => $payoutRequests,
            'isPro' => isPro()
        ]);
    }

    public function referrals()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();
        $page = isset($_GET['p']) ? (int) $_GET['p'] : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE affiliate_id = ?");
        $stmt->execute([$user['id']]);
        $totalRows = $stmt->fetchColumn();
        $totalPages = ceil($totalRows / $perPage);

        $stmt = db()->prepare("SELECT id, name, email, created_at FROM users WHERE affiliate_id = ? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute([$user['id']]);
        $referrals = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('affiliate/referrals', [
            'referrals' => $referrals,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'isPro' => isPro()
        ]);
    }

    public function earnings()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();
        $page = isset($_GET['p']) ? (int) $_GET['p'] : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $stmt = db()->prepare("SELECT COUNT(*) FROM affiliate_earnings WHERE affiliate_id = ?");
        $stmt->execute([$user['id']]);
        $totalRows = $stmt->fetchColumn();
        $totalPages = ceil($totalRows / $perPage);

        $stmt = db()->prepare("SELECT * FROM affiliate_earnings WHERE affiliate_id = ? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute([$user['id']]);
        $earnings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('affiliate/earnings', [
            'earnings' => $earnings,
            'currentPage' => $page,
            'totalPages' => $totalPages
        ]);
    }

    public function payouts()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();
        $page = isset($_GET['p']) ? (int) $_GET['p'] : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $stmt = db()->prepare("SELECT COUNT(*) FROM payouts WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $totalRows = $stmt->fetchColumn();
        $totalPages = ceil($totalRows / $perPage);

        $stmt = db()->prepare("SELECT * FROM payouts WHERE user_id = ? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute([$user['id']]);
        $payouts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('affiliate/payouts', [
            'payouts' => $payouts,
            'currentPage' => $page,
            'totalPages' => $totalPages
        ]);
    }

    public function rankings()
    {
        if (setting('billing_enabled', '1') !== '1' || setting('affiliate_enabled', '1') !== '1') {
            redirect(url('dashboard'));
        }
        $user = auth();
        $type = ($_GET['type'] ?? 'monthly') === 'lifetime' ? 'lifetime' : 'monthly';
        $currentMonth = date('Y-m-01 00:00:00');

        // Ranked within one currency at a time: adding dollars to ringgit gives a number that means
        // nothing. The picker lists every currency with commissions; the member's own comes first.
        $own = strtoupper(current_currency_code());
        $currencies = db()->query("SELECT DISTINCT UPPER(currency_code) FROM affiliate_earnings WHERE currency_code IS NOT NULL AND currency_code <> ''")->fetchAll(PDO::FETCH_COLUMN);
        $currencies = array_values(array_unique(array_merge([$own], $currencies)));
        $cur = strtoupper(trim((string) ($_GET['cur'] ?? '')));
        if (!in_array($cur, $currencies, true)) {
            $cur = $own;
        }

        $since = $type === 'lifetime' ? '' : ' AND created_at >= ?';
        $params = $type === 'lifetime' ? [$cur] : [$cur, $currentMonth];

        $stmt = db()->prepare("SELECT u.id, u.name, t.total AS total_earnings
            FROM (SELECT affiliate_id, SUM(commission_amount) AS total FROM affiliate_earnings
                  WHERE UPPER(currency_code) = ?$since GROUP BY affiliate_id) t
            JOIN users u ON u.id = t.affiliate_id
            ORDER BY t.total DESC, u.id ASC LIMIT 10");
        $stmt->execute($params);
        $topRankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $userTotal = (float) (affiliate_totals((int) $user['id'], 'AND UPPER(currency_code) = ?' . $since, $params)[$cur] ?? 0);
        $userRank = null;
        if ($userTotal > 0) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM (SELECT affiliate_id, SUM(commission_amount) AS total FROM affiliate_earnings
                WHERE UPPER(currency_code) = ?$since GROUP BY affiliate_id HAVING total > ?) AS above");
            $stmt->execute(array_merge($params, [$userTotal]));
            $userRank = (int) $stmt->fetchColumn() + 1;
        }

        view('affiliate/rankings', [
            'type' => $type,
            'cur' => $cur,
            'currencies' => $currencies,
            'topRankings' => $topRankings,
            'userRank' => $userRank,
            'userTotal' => $userTotal,
            'user' => $user
        ]);
    }
}
