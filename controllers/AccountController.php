<?php
// A member's own data: download all of it as a JSON file, or delete the account.
// Both are on the profile page, in the "Your data" card.
//
// Deleting asks for the email address typed out, the password (when the account has one) and a
// code from the authenticator app (when two-step sign-in is on). The last admin can't delete
// their own account, and an admin viewing the site as someone else can't delete that account here.
class AccountController
{
    public function export()
    {
        $id = (int) auth()['id'];
        if (!rate_limit_hit('data-export:' . $id, 10, 3600)) {
            $this->back('error', t('You downloaded your data a lot just now. Please try again in an hour.'));
        }
        $data = user_data_export($id);
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) setting('app_name', 'LaunchX'))), '-');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . ($name !== '' ? $name . '-' : '') . 'my-data-' . date('Y-m-d') . '.json"');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function delete()
    {
        $me = User::find(auth()['id']);
        if (!$me) {
            redirect(url('login'));
        }
        if (!empty($_SESSION['original_admin_id'])) {
            $this->back('error', t("You're viewing the site as this member. Go back to your own account first: admins delete members from Admin › Users."));
        }
        if (!rate_limit_hit('delete-account:' . $me['id'], 5, 900)) {
            $this->back('error', t('Too many tries. Please wait 15 minutes and try again.'));
        }
        if (strcasecmp(trim((string) ($_POST['confirm_email'] ?? '')), (string) $me['email']) !== 0) {
            $this->back('error', t("Type your email address exactly as it's shown, to confirm."));
        }
        if (!empty($me['password']) && !password_verify((string) ($_POST['password'] ?? ''), $me['password'])) {
            $this->back('error', t('That password is not correct.'));
        }
        if (twofa_enabled($me) && !twofa_check($me, (string) ($_POST['code'] ?? ''))) {
            $this->back('error', t("That code didn't work. Enter the newest code from your app, or a recovery code."));
        }
        if (($me['role'] ?? '') === 'Admin' && (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn() <= 1) {
            $this->back('error', t("You're the only admin. Make someone else an admin first, so the site still has one."));
        }

        delete_user_account((int) $me['id'], 'self');
        remember_forget();
        logoutUser();
        $_SESSION = [];
        flash('success', t('Your account and its data have been deleted. Thank you for being here.'));
        redirect(url('login'));
    }

    private function back(string $type, string $message)
    {
        $_SESSION['data_msg'] = [$type, $message];
        redirect(url('user/' . hash_id(auth()['id'])) . '#your-data');
    }
}
