<?php

class EmailTemplateController
{
    public function index()
    {
        roleMiddleware('Admin');
        $db = db();
        
        // Templates
        $stmt = $db->query("SELECT * FROM email_templates ORDER BY created_at DESC");
        $templates = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // The languages each one has a copy in (Malay, ...)
        $copies = [];
        try {
            foreach ($db->query("SELECT template_id, locale FROM email_template_translations ORDER BY locale") as $r) {
                $copies[(int) $r['template_id']][] = $r['locale'];
            }
        } catch (Throwable $e) {
            // before migration 016
        }

        // Logs Pagination
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
        $offset = ($page - 1) * $limit;

        $totalLogs = $db->query("SELECT COUNT(*) FROM email_logs")->fetchColumn();
        $totalPages = ceil($totalLogs / $limit);

        $stmt = $db->prepare("SELECT * FROM email_logs ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $title = 'Email templates';
        view('admin/emails/index', compact('templates', 'copies', 'logs', 'title', 'page', 'totalPages', 'limit', 'totalLogs'));
    }

    public function edit($id)
    {
        roleMiddleware('Admin');
        $db = db();
        $stmt = $db->prepare("SELECT * FROM email_templates WHERE id = ?");
        $stmt->execute([$id]);
        $template = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$template) {
            abort(404);
        }

        // ?in=ms: the Malay copy, sent to members who use Malay. None yet: start from the main one.
        $copyLangs = array_diff_key(available_locales(), ['en' => 1]);
        $in = (string) ($_GET['in'] ?? '');
        $in = isset($copyLangs[$in]) ? $in : '';
        $copy = null;
        if ($in !== '') {
            $s = $db->prepare("SELECT subject, body, updated_at FROM email_template_translations WHERE template_id = ? AND locale = ?");
            $s->execute([$template['id'], $in]);
            $copy = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $haveCopies = [];
        $s = $db->prepare("SELECT locale FROM email_template_translations WHERE template_id = ?");
        $s->execute([$template['id']]);
        $haveCopies = $s->fetchAll(PDO::FETCH_COLUMN);

        $title = 'Edit template: ' . $template['slug'];
        view('admin/emails/edit', compact('template', 'title', 'copyLangs', 'in', 'copy', 'haveCopies'));
    }

    public function update($id)
    {
        roleMiddleware('Admin');
        $db = db();
        
        $subject = $_POST['subject'] ?? '';
        $body = $_POST['body'] ?? '';

        // A copy in another language: saved, or removed (members who use it get the main one again)
        $in = (string) ($_POST['locale'] ?? '');
        if ($in !== '') {
            $langs = array_diff_key(available_locales(), ['en' => 1]);
            $tpl = $db->prepare("SELECT id, slug FROM email_templates WHERE id = ?");
            $tpl->execute([$id]);
            $tpl = $tpl->fetch(PDO::FETCH_ASSOC);
            if (!$tpl || !isset($langs[$in])) {
                abort(404);
            }
            $langName = $langs[$in]['english'];
            if (!empty($_POST['remove'])) {
                $db->prepare("DELETE FROM email_template_translations WHERE template_id = ? AND locale = ?")->execute([$id, $in]);
                admin_log('email_template.copy_removed', ['email_template', $id, $tpl['slug']], ['locale' => $in]);
                $_SESSION['flash_success'] = "The $langName copy is removed: members who use $langName get the main email.";
                redirect(url("admin/emails/edit/$id?in=" . urlencode($in)));
            }
            if (trim((string) $subject) === '' || trim((string) $body) === '') {
                $_SESSION['flash_error'] = 'The subject and body are both needed.';
                redirect(url("admin/emails/edit/$id?in=" . urlencode($in)));
            }
            $db->prepare("INSERT INTO email_template_translations (template_id, locale, subject, body) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE subject = VALUES(subject), body = VALUES(body)")->execute([$id, $in, $subject, $body]);
            admin_log('email_template.copy_saved', ['email_template', $id, $tpl['slug']], ['locale' => $in]);
            $_SESSION['flash_success'] = "The $langName copy is saved.";
            redirect(url("admin/emails/edit/$id?in=" . urlencode($in)));
        }

        if (empty($subject) || empty($body)) {
            $_SESSION['flash_error'] = 'The subject and body are both needed.';
            redirect(url("admin/emails/edit/$id"));
        }

        $old = $db->prepare("SELECT * FROM email_templates WHERE id = ?");
        $old->execute([$id]);
        $old = $old->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $db->prepare("UPDATE email_templates SET subject = ?, body = ? WHERE id = ?");
        $stmt->execute([$subject, $body, $id]);
        $changes = admin_log_changes($old, ['subject' => $subject, 'body' => $body]);
        if ($changes) {
            admin_log('email_template.updated', ['email_template', $id, $old['name'] ?? $old['slug'] ?? ('#' . $id)], ['changes' => $changes]);
        }

        $_SESSION['flash_success'] = 'Email template updated successfully.';
        redirect(url('admin/emails'));
    }

    public function test($id)
    {
        roleMiddleware('Admin');
        $db = db();
        $stmt = $db->prepare("SELECT * FROM email_templates WHERE id = ?");
        $stmt->execute([$id]);
        $template = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$template) {
            abort(404);
        }

        $testEmail = $_POST['test_email'] ?? '';
        $in = (string) ($_POST['locale'] ?? '');
        $in = $in !== '' && isset(available_locales()[$in]) ? $in : '';
        $back = url("admin/emails/edit/$id" . ($in !== '' ? '?in=' . urlencode($in) : ''));
        if (empty($testEmail)) {
            $_SESSION['flash_error'] = 'Test email address is required.';
            redirect($back);
        }

        // Prepare dummy data for placeholders
        $data = [
            'name' => auth()['name'] ?? 'John Doe',
            'app_name' => setting('app_name', 'LaunchX'),
            'verify_url' => url('verify/test-token-123'),
            'reset_url' => url('reset-password/test-token-123'),
            'plan_name' => 'Pro (Test)',
            'billing_url' => url('subscription'),
            'amount' => '49.00',
            'date' => date('Y-m-d'),
            'locale' => $in !== '' ? $in : 'en',
        ];

        $result = send_template_mail($testEmail, $template['slug'], $data);

        if ($result === true) {
            $_SESSION['flash_success'] = 'Test email sent successfully to ' . $testEmail;
        } else {
            $_SESSION['flash_error'] = 'Failed to send test email: ' . $result;
        }

        redirect($back);
    }
}
