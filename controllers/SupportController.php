<?php

class SupportController
{
    public function index()
    {
        $user = auth();
        $success = false;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');

            if (empty($name) || empty($email) || empty($subject) || empty($message)) {
                $error = t("All fields are required.");
            } elseif ($user && !Limits::builtIn('support_tickets', $user)) {
                limit_reached('support_tickets'); // Admin > Plans > Limits
            } else {
                $stmt = db()->prepare("INSERT INTO support_tickets (user_id, name, email, subject, message, status) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user['id'] ?? null, $name, $email, $subject, $message, 'open']);
                $t = db()->prepare("SELECT * FROM support_tickets WHERE id = ?");
                $t->execute([(int) db()->lastInsertId()]);
                if ($row = $t->fetch(PDO::FETCH_ASSOC)) {
                    Webhooks::event('ticket.created', ApiController::ticketData($row, true) + ['email' => $row['email'], 'name' => $row['name']]);
                }
                $success = true;
            }
        }

        view('support/index', compact('user', 'success', 'error'));
    }

    public function adminTickets()
    {
        roleMiddleware('Admin');
        $db = db();

        // Pagination
        $page = isset($_GET['p']) ? (int)$_GET['p'] : 1;
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        $totalTickets = $db->query("SELECT COUNT(*) FROM support_tickets")->fetchColumn();
        $totalPages = ceil($totalTickets / $perPage);

        $stmt = $db->prepare("SELECT * FROM support_tickets ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('admin/tickets', compact('tickets', 'page', 'totalPages', 'totalTickets'));
    }

    public function adminViewTicket($id)
    {
        roleMiddleware('Admin');
        $db = db();

        $stmt = $db->prepare("SELECT * FROM support_tickets WHERE id = ?");
        $stmt->execute([$id]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) abort(404);

        $replies = json_decode($ticket['replies'] ?? '[]', true);
        if (!is_array($replies)) $replies = [];

        view('admin/tickets/view', compact('ticket', 'replies'));
    }

    public function adminReplyTicket($id)
    {
        roleMiddleware('Admin');
        $user = auth();
        $message = trim($_POST['message'] ?? '');

        if (!empty($message)) {
            $db = db();
            $stmt = $db->prepare("SELECT status, replies FROM support_tickets WHERE id = ?");
            $stmt->execute([$id]);
            $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($ticket) {
                $replies = json_decode($ticket['replies'] ?? '[]', true);
                if (!is_array($replies)) $replies = [];

                $replies[] = [
                    'user_id' => $user['id'],
                    'is_admin' => 1,
                    'message' => $message,
                    'created_at' => date('Y-m-d H:i:s')
                ];

                $newStatus = ($ticket['status'] != 'closed') ? 'processing' : $ticket['status'];

                $stmt = $db->prepare("UPDATE support_tickets SET replies = ?, status = ? WHERE id = ?");
                $stmt->execute([json_encode($replies), $newStatus, $id]);
            }
        }

        redirect(url('admin/tickets/' . $id));
    }

    public function adminChangeStatus($id)
    {
        roleMiddleware('Admin');
        $status = $_POST['status'] ?? 'open';

        $db = db();
        $stmt = $db->prepare("UPDATE support_tickets SET status = ? WHERE id = ?");
        $stmt->execute([$status, $id]);

        redirect(url('admin/tickets/' . $id));
    }

    public function userTickets()
    {
        $user = auth();
        $db = db();

        // Pagination
        $page = isset($_GET['p']) ? (int)$_GET['p'] : 1;
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        $stmt = $db->prepare("SELECT COUNT(*) FROM support_tickets WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $totalTickets = $stmt->fetchColumn();
        $totalPages = ceil($totalTickets / $perPage);

        $stmt = $db->prepare("SELECT * FROM support_tickets WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $user['id'], PDO::PARAM_INT);
        $stmt->bindValue(2, (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        view('support/list', compact('tickets', 'page', 'totalPages', 'totalTickets'));
    }

    public function userViewTicket($hash)
    {
        $id = decode_id($hash);
        if (!$id) abort(404);

        $user = auth();
        $db = db();

        $stmt = $db->prepare("SELECT * FROM support_tickets WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user['id']]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) abort(403);

        $replies = json_decode($ticket['replies'] ?? '[]', true);
        if (!is_array($replies)) $replies = [];

        view('support/view', compact('ticket', 'replies'));
    }

    public function userReplyTicket($hash)
    {
        $id = decode_id($hash);
        if (!$id) abort(404);

        $user = auth();
        $message = trim($_POST['message'] ?? '');

        if (!empty($message)) {
            $db = db();
            // Verify ownership
            $stmt = $db->prepare("SELECT status, replies, id FROM support_tickets WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $user['id']]);
            $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($ticket) {
                $replies = json_decode($ticket['replies'] ?? '[]', true);
                if (!is_array($replies)) $replies = [];

                $replies[] = [
                    'user_id' => $user['id'],
                    'is_admin' => 0,
                    'message' => $message,
                    'created_at' => date('Y-m-d H:i:s')
                ];

                $newStatus = ($ticket['status'] == 'closed') ? 'open' : $ticket['status'];

                $stmt = $db->prepare("UPDATE support_tickets SET replies = ?, status = ? WHERE id = ?");
                $stmt->execute([json_encode($replies), $newStatus, $id]);
            }
        }

        redirect(url('support/' . $hash));
    }
}
