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
        view('admin/emails/index', compact('templates', 'logs', 'title', 'page', 'totalPages', 'limit', 'totalLogs'));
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

        $title = 'Edit template: ' . $template['slug'];
        view('admin/emails/edit', compact('template', 'title'));
    }

    public function update($id)
    {
        roleMiddleware('Admin');
        $db = db();
        
        $subject = $_POST['subject'] ?? '';
        $body = $_POST['body'] ?? '';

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
        if (empty($testEmail)) {
            $_SESSION['flash_error'] = 'Test email address is required.';
            redirect(url("admin/emails/edit/$id"));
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
            'date' => date('Y-m-d')
        ];

        $result = send_template_mail($testEmail, $template['slug'], $data);

        if ($result === true) {
            $_SESSION['flash_success'] = 'Test email sent successfully to ' . $testEmail;
        } else {
            $_SESSION['flash_error'] = 'Failed to send test email: ' . $result;
        }

        redirect(url("admin/emails/edit/$id"));
    }
}
