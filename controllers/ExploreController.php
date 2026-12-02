<?php

// "Explore More" — a page promoting the owner's other SaaS products as cards (icon, OG image,
// description, outbound link). Everyone signed in can view; only Admins can CRUD (routes are
// role-gated in routes.php, and each writer re-checks hasRole('Admin') defensively).
class ExploreController
{
    private const UPLOAD_WEB = 'uploads/explore';            // web path (under BASE_URL)

    // GET /explore — the card grid (admin also gets add/edit/delete controls).
    public function index()
    {
        $isAdmin = hasRole('Admin');
        // Non-admins only see visible cards; admins see everything (inactive rows carry a "Hidden" badge).
        $sql = "SELECT * FROM explore_items" . ($isAdmin ? "" : " WHERE is_active = 1") . " ORDER BY sort ASC, id DESC";
        $items = db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        view('explore/index', [
            'items'   => $items,
            'isAdmin' => $isAdmin,
        ]);
    }

    // POST /explore/save — create (no id) or update (id) one promoted SaaS. Admin only.
    public function save()
    {
        if (!hasRole('Admin')) abort(403);

        $id          = (int) ($_POST['id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $url         = trim($_POST['url'] ?? '');
        $sort        = (int) ($_POST['sort'] ?? 0);
        $isActive    = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || $url === '') {
            redirect_with(url('explore'), 'error', 'Name and link are required.');
        }
        // Normalise the outbound link so it always opens as an absolute URL.
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        // Existing row (for updates: keep current images unless a new one is uploaded).
        $existing = null;
        if ($id > 0) {
            $stmt = db()->prepare("SELECT * FROM explore_items WHERE id = ?");
            $stmt->execute([$id]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        // The text `icon` column is legacy fallback; preserve whatever a row already had (no UI edits it now).
        $icon = $existing['icon'] ?? '';

        $ogImage = $existing['og_image'] ?? null;
        $ogUp = $this->handleUpload('og_image', 'saas');
        if ($ogUp !== null) {
            if (!empty($existing['og_image'])) $this->deleteImage($existing['og_image']);
            $ogImage = $ogUp;
        }

        $iconImage = $existing['icon_image'] ?? null;
        $iconUp = $this->handleUpload('icon_image', 'icon');
        if ($iconUp !== null) {
            if (!empty($existing['icon_image'])) $this->deleteImage($existing['icon_image']);
            $iconImage = $iconUp;
        }

        if ($existing) {
            $stmt = db()->prepare("UPDATE explore_items SET name = ?, description = ?, url = ?, icon = ?, icon_image = ?, og_image = ?, sort = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$name, $description, $url, $icon, $iconImage, $ogImage, $sort, $isActive, $id]);
            admin_log('explore.updated', ['explore', $id, $name]);
            redirect_with(url('explore'), 'success', 'Updated "' . $name . '".');
        }

        $stmt = db()->prepare("INSERT INTO explore_items (name, description, url, icon, icon_image, og_image, sort, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $description, $url, $icon, $iconImage, $ogImage, $sort, $isActive]);
        admin_log('explore.created', ['explore', db()->lastInsertId(), $name]);
        redirect_with(url('explore'), 'success', 'Added "' . $name . '".');
    }

    // POST /explore/delete/{id} — remove a card (and its uploaded image). Admin only.
    public function delete($id)
    {
        if (!hasRole('Admin')) abort(403);
        $id = (int) $id;
        $stmt = db()->prepare("SELECT name, og_image, icon_image FROM explore_items WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if (!empty($row['og_image'])) $this->deleteImage($row['og_image']);
            if (!empty($row['icon_image'])) $this->deleteImage($row['icon_image']);
            db()->prepare("DELETE FROM explore_items WHERE id = ?")->execute([$id]);
            admin_log('explore.deleted', ['explore', $id, $row['name']]);
        }
        redirect_with(url('explore'), 'success', 'Removed.');
    }

    // Save an uploaded image ($_FILES[$field]) in public/uploads/explore and return its web path, or
    // null if none (or no valid one) was sent. Checked by its contents; no SVG, which could run scripts.
    private function handleUpload($field, $prefix)
    {
        $problem = null;
        $label = $field === 'icon_image' ? 'The icon' : 'The image';
        $saved = store_uploaded_image($field, self::UPLOAD_WEB . '/' . $prefix . '_' . bin2hex(random_bytes(6)),
            ['png', 'jpg', 'webp', 'gif'], $label, $problem);
        if ($saved === false) {
            flash('error', $problem);
        }
        return is_string($saved) ? $saved : null;
    }

    // Delete an uploaded image, but only if it is one of ours (never touch arbitrary paths).
    private function deleteImage($webPath)
    {
        if (strpos($webPath, self::UPLOAD_WEB . '/') !== 0) return;
        $abs = ROOT_PATH . '/public/' . $webPath;
        if (is_file($abs)) @unlink($abs);
    }
}
