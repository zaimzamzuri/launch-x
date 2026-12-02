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
        $success = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $tag = trim($_POST['affiliate_tag'] ?? '');

            // Validate tag
            if (empty($tag)) {
                $error = "Affiliate link cannot be empty.";
            } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $tag)) {
                $error = "Affiliate link can only contain letters, numbers, dashes, and underscores.";
            } elseif (strlen($tag) > 50) {
                $error = "Affiliate link must be 50 characters or fewer.";
            } else {
                // Check if it's already taken
                $existing = User::where('affiliate_tag', '=', $tag);
                if (!empty($existing) && $existing[0]['id'] !== $user['id']) {
                    $error = "This affiliate link is already taken by someone else.";
                } else {
                    $stmt = db()->prepare("UPDATE users SET affiliate_tag = ? WHERE id = ?");
                    if ($stmt->execute([$tag, $user['id']])) {
                        $success = "Affiliate link updated successfully.";
                        // Update session
                        $_SESSION['user']['affiliate_tag'] = $tag;
                        $user['affiliate_tag'] = $tag;
                    } else {
                        $error = "Failed to update affiliate link.";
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

        // Calculate total earnings
        $stmt = db()->prepare("SELECT SUM(commission_amount) FROM affiliate_earnings WHERE affiliate_id = ?");
        $stmt->execute([$user['id']]);
        $totalEarnings = (float) $stmt->fetchColumn();

        // Calculate monthly earnings (Calendar Month)
        $currentMonthStart = date('Y-m-01 00:00:00');
        $stmt = db()->prepare("SELECT SUM(commission_amount) FROM affiliate_earnings WHERE affiliate_id = ? AND created_at >= ?");
        $stmt->execute([$user['id'], $currentMonthStart]);
        $monthlyEarnings = (float) $stmt->fetchColumn();

        // Calculate current cycle earnings (Unpaid earnings only)
        $stmt = db()->prepare("SELECT SUM(commission_amount) FROM affiliate_earnings WHERE affiliate_id = ? AND payout_id IS NULL");
        $stmt->execute([$user['id']]);
        $cycleEarnings = (float) $stmt->fetchColumn();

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
        $type = $_GET['type'] ?? 'monthly';
        $currentMonth = date('Y-m-01 00:00:00');

        if ($type === 'lifetime') {
            $query = "SELECT u.id, u.name, SUM(ae.commission_amount) as total_earnings 
                      FROM users u 
                      JOIN affiliate_earnings ae ON u.id = ae.affiliate_id 
                      GROUP BY u.id 
                      ORDER BY total_earnings DESC";
        } else {
            $query = "SELECT u.id, u.name, SUM(ae.commission_amount) as total_earnings 
                      FROM users u 
                      JOIN affiliate_earnings ae ON u.id = ae.affiliate_id 
                      WHERE ae.created_at >= ?
                      GROUP BY u.id 
                      ORDER BY total_earnings DESC";
        }

        $stmt = db()->prepare($query . " LIMIT 10");
        if ($type === 'lifetime') {
            $stmt->execute();
        } else {
            $stmt->execute([$currentMonth]);
        }
        $topRankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Find user's specific earnings
        if ($type === 'lifetime') {
            $userTotalQuery = "SELECT SUM(commission_amount) FROM affiliate_earnings WHERE affiliate_id = ?";
            $userTotalParams = [$user['id']];

            $aboveQuery = "SELECT COUNT(*) FROM (
                SELECT affiliate_id, SUM(commission_amount) as total 
                FROM affiliate_earnings 
                GROUP BY affiliate_id 
                HAVING total > ?
            ) as rankings";
        } else {
            $userTotalQuery = "SELECT SUM(commission_amount) FROM affiliate_earnings WHERE affiliate_id = ? AND created_at >= ?";
            $userTotalParams = [$user['id'], $currentMonth];

            $aboveQuery = "SELECT COUNT(*) FROM (
                SELECT affiliate_id, SUM(commission_amount) as total 
                FROM affiliate_earnings 
                WHERE created_at >= ?
                GROUP BY affiliate_id 
                HAVING total > ?
            ) as rankings";
        }

        $stmt = db()->prepare($userTotalQuery);
        $stmt->execute($userTotalParams);
        $userTotal = (float) $stmt->fetchColumn();

        // Calculate rank
        if ($userTotal > 0) {
            if ($type === 'lifetime') {
                $stmt = db()->prepare($aboveQuery);
                $stmt->execute([$userTotal]);
            } else {
                $stmt = db()->prepare($aboveQuery);
                $stmt->execute([$currentMonth, $userTotal]);
            }
            $userRank = (int) $stmt->fetchColumn() + 1;
        } else {
            $userRank = null;
        }

        view('affiliate/rankings', [
            'type' => $type,
            'topRankings' => $topRankings,
            'userRank' => $userRank,
            'userTotal' => $userTotal,
            'user' => $user
        ]);
    }
}
