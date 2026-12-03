<?php

/**
 * Admin management for the Store module: products, custom pages, orders, and store settings.
 * Mirrors the plans CRUD pattern; reuses the multi-currency price grid + image-upload pattern.
 */
class StoreAdminController
{
    private const DELIVERY_TYPES = ['none', 'download', 'text', 'keys'];

    // ─── Products ─────────────────────────────────────────────────────────────

    public function products()
    {
        $rows = db()->query("SELECT * FROM products ORDER BY sort ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        // available key stock per product
        $stock = [];
        foreach (db()->query("SELECT product_id, COUNT(*) c FROM product_keys WHERE order_id IS NULL GROUP BY product_id") as $r) {
            $stock[(int) $r['product_id']] = (int) $r['c'];
        }
        view('admin/store/products', ['products' => $rows, 'stock' => $stock]);
    }

    public function createProduct()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->saveProduct(null);
        }
        view('admin/store/product-form', ['product' => null, 'keys' => [], 'stock' => 0]);
    }

    public function editProduct($id)
    {
        $product = $this->findProduct($id);
        if (!$product) {
            abort(404);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->saveProduct($product);
        }
        $keys = db()->prepare("SELECT COUNT(*) FROM product_keys WHERE product_id = ?");
        $keys->execute([$id]);
        $total = (int) $keys->fetchColumn();
        $avail = db()->prepare("SELECT COUNT(*) FROM product_keys WHERE product_id = ? AND order_id IS NULL");
        $avail->execute([$id]);
        view('admin/store/product-form', ['product' => $product, 'stock' => (int) $avail->fetchColumn(), 'totalKeys' => $total]);
    }

    private function saveProduct($existing)
    {
        $id = $existing['id'] ?? null;
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            redirect(url('admin/store/products'));
        }
        $slug = $this->uniqueSlug('products', trim($_POST['slug'] ?? '') ?: $name, $id);
        [$pricesJson, $amount] = $this->parsePrices($_POST['prices'] ?? [], $existing['amount'] ?? 0);

        $deliveryType = in_array($_POST['delivery_type'] ?? 'none', self::DELIVERY_TYPES, true) ? $_POST['delivery_type'] : 'none';
        $image = $this->saveImage('image', 'p_' . $slug) ?? ($existing['image_path'] ?? null);

        // Products are simple now: what's sold, its price, and how it's delivered. Gateways, custom
        // checkout fields, SEO and pixels live on the page that sells the product (see savePage).
        $cols = [
            'name' => $name,
            'slug' => $slug,
            'description' => $_POST['description'] ?? '',
            'image_path' => $image,
            'amount' => $amount,
            'prices' => $pricesJson,
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'requires_shipping' => isset($_POST['requires_shipping']) ? 1 : 0,
            'taxable' => isset($_POST['taxable']) ? 1 : 0,
            'delivery_type' => $deliveryType,
            'delivery_content' => $_POST['delivery_content'] ?? '',
            'sort' => (int) ($_POST['sort'] ?? 0),
        ];

        if ($id) {
            $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($cols)));
            $stmt = db()->prepare("UPDATE products SET $set WHERE id = ?");
            $stmt->execute([...array_values($cols), $id]);
            $changes = admin_log_changes($existing, $cols, ['delivery_content']);
            if ($changes) {
                admin_log('product.updated', ['product', $id, $name], ['changes' => $changes]);
            }
        } else {
            $names = implode(', ', array_map(fn($c) => "`$c`", array_keys($cols)));
            $ph = implode(', ', array_fill(0, count($cols), '?'));
            $stmt = db()->prepare("INSERT INTO products ($names) VALUES ($ph)");
            $stmt->execute(array_values($cols));
            $id = (int) db()->lastInsertId();
            admin_log('product.created', ['product', $id, $name], array_filter(['prices' => $pricesJson]));
        }

        // Append any new license keys (additive — never deletes consumed keys).
        $newKeys = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $_POST['new_keys'] ?? '')));
        if ($newKeys) {
            $ins = db()->prepare("INSERT INTO product_keys (product_id, key_value) VALUES (?, ?)");
            foreach ($newKeys as $k) {
                $ins->execute([$id, $k]);
            }
            admin_log('product.keys_added', ['product', $id, $name], ['count' => count($newKeys)]);
        }

        redirect(url('admin/store/products'));
    }

    public function deleteProduct($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $product = $this->findProduct($id);
            db()->prepare("DELETE FROM product_keys WHERE product_id = ?")->execute([$id]);
            db()->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            if ($product) {
                admin_log('product.deleted', ['product', $id, $product['name']]);
            }
        }
        redirect(url('admin/store/products'));
    }

    // ─── Custom pages ─────────────────────────────────────────────────────────

    public function pages()
    {
        $rows = db()->query("SELECT * FROM custom_pages ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        view('admin/store/pages', ['pages' => $rows]);
    }

    public function createPage()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->savePage(null);
        }
        view('admin/store/page-form', ['page' => null]);
    }

    public function editPage($id)
    {
        $stmt = db()->prepare("SELECT * FROM custom_pages WHERE id = ?");
        $stmt->execute([$id]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            abort(404);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->savePage($page);
        }
        view('admin/store/page-form', ['page' => $page]);
    }

    private function savePage($existing)
    {
        $id = $existing['id'] ?? null;
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            redirect(url('admin/store/pages'));
        }
        $slug = $this->uniqueSlug('custom_pages', trim($_POST['slug'] ?? '') ?: $title, $id);
        $ogImage = $this->saveImage('og_image', 'pageog_' . $slug) ?? ($existing['og_image'] ?? null);

        // Checkout section: items are defined inline on the page ("Set items on form").
        $gateways = $this->pickedGateways();

        $cols = [
            'slug' => $slug,
            'title' => $title,
            'content' => $_POST['content'] ?? '',
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'full_canvas' => isset($_POST['full_canvas']) ? 1 : 0,
            'checkout_items' => $this->cleanCheckoutItems($_POST['checkout_items'] ?? ''),
            'gateways' => $gateways,
            'custom_fields' => $this->cleanCustomFields($_POST['custom_fields'] ?? ''),
            'checkout_heading' => trim($_POST['checkout_heading'] ?? ''),
            'seo_title' => trim($_POST['seo_title'] ?? ''),
            'seo_description' => trim($_POST['seo_description'] ?? ''),
            'og_image' => $ogImage,
            'meta_pixel_id' => trim($_POST['meta_pixel_id'] ?? ''),
            'meta_capi_token' => trim($_POST['meta_capi_token'] ?? ''),
            'tiktok_pixel_id' => trim($_POST['tiktok_pixel_id'] ?? ''),
            'tiktok_capi_token' => trim($_POST['tiktok_capi_token'] ?? ''),
        ];
        if ($id) {
            $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($cols)));
            db()->prepare("UPDATE custom_pages SET $set WHERE id = ?")->execute([...array_values($cols), $id]);
            $changes = admin_log_changes($existing, $cols);
            if ($changes) {
                admin_log('page.updated', ['page', $id, $title], ['changes' => $changes]);
            }
        } else {
            $names = implode(', ', array_map(fn($c) => "`$c`", array_keys($cols)));
            $ph = implode(', ', array_fill(0, count($cols), '?'));
            db()->prepare("INSERT INTO custom_pages ($names) VALUES ($ph)")->execute(array_values($cols));
            admin_log('page.created', ['page', db()->lastInsertId(), $title], ['slug' => $slug]);
        }
        redirect(url('admin/store/pages'));
    }

    public function deletePage($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $title = db()->prepare("SELECT title FROM custom_pages WHERE id = ?");
            $title->execute([$id]);
            $title = $title->fetchColumn();
            db()->prepare("DELETE FROM custom_pages WHERE id = ?")->execute([$id]);
            if ($title !== false) {
                admin_log('page.deleted', ['page', $id, $title]);
            }
        }
        redirect(url('admin/store/pages'));
    }

    // Render the public page from the current (unsaved) form data — nothing is persisted.
    // Opened in a new tab by the "Preview page" button.
    public function previewPage()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            abort(404);
        }
        $title = trim($_POST['title'] ?? '') ?: 'Untitled page';

        // Transient page row — mirrors a real custom_pages record but is never saved.
        $page = [
            'id' => 0,
            'slug' => $this->slugify(trim($_POST['slug'] ?? '') ?: $title),
            'title' => $title,
            'content' => $_POST['content'] ?? '',
            'is_active' => 1,
            'full_canvas' => isset($_POST['full_canvas']) ? 1 : 0,
            'checkout_items' => $this->cleanCheckoutItems($_POST['checkout_items'] ?? ''),
            'product_id' => null,
            'product_ids' => null,
            'gateways' => $this->pickedGateways(),
            'custom_fields' => $this->cleanCustomFields($_POST['custom_fields'] ?? ''),
            'checkout_heading' => trim($_POST['checkout_heading'] ?? ''),
            'seo_title' => trim($_POST['seo_title'] ?? ''),
            'seo_description' => trim($_POST['seo_description'] ?? ''),
            'og_image' => '',
            'meta_pixel_id' => '', 'meta_capi_token' => '',
            'tiktok_pixel_id' => '', 'tiktok_capi_token' => '',
        ];

        $checkout = (new StoreController())->buildPageCheckout($page);
        if ($checkout) {
            $checkout['preview'] = true; // disables the Pay button in the rendered checkout box
        }

        view('store/page', [
            'page' => $page,
            'checkout' => $checkout,
            'preview' => true,
            'seo' => ['title' => $page['seo_title'] ?: $page['title'], 'description' => $page['seo_description'], 'og_image' => ''],
            'pixels' => ['meta_id' => '', 'tiktok_id' => ''], // never fire real pixels from a preview
        ]);
    }

    // ─── Orders ───────────────────────────────────────────────────────────────

    public function orders()
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 20;
        $offset = ($page - 1) * $per;
        [$where, $params, $search, $status] = $this->orderFilter();

        $total = (int) (function () use ($where, $params) {
            $s = db()->prepare("SELECT COUNT(*) FROM orders WHERE $where");
            $s->execute($params);
            return $s->fetchColumn();
        })();
        $stmt = db()->prepare("SELECT * FROM orders WHERE $where ORDER BY id DESC LIMIT $per OFFSET $offset");
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Paid totals per currency: amounts in different currencies are never added together
        $rev = db()->prepare("SELECT currency_code, SUM(total) FROM orders WHERE $where AND status='paid' GROUP BY currency_code ORDER BY SUM(total) DESC");
        $rev->execute($params);
        $revenue = $rev->fetchAll(PDO::FETCH_KEY_PAIR);

        view('admin/store/orders', [
            'orders' => $orders,
            'page' => $page,
            'totalPages' => max(1, (int) ceil($total / $per)),
            'total' => $total,
            'revenue' => $revenue,
            'search' => $search,
            'status' => $status,
        ]);
    }

    // The orders list's filters from the address (q, status), for the page and its CSV.
    private function orderFilter(): array
    {
        $search = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $where = '1=1';
        $params = [];
        if ($search !== '') {
            $where .= " AND (order_number LIKE ? OR buyer_email LIKE ? OR buyer_name LIKE ? OR product_name LIKE ?)";
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'disputed'], true)) {
            $where .= " AND status = ?";
            $params[] = $status;
        }
        return [$where, $params, $search, $status];
    }

    public function exportOrders()
    {
        [$where, $params, $search, $status] = $this->orderFilter();
        $stmt = db()->prepare("SELECT * FROM orders WHERE $where ORDER BY id DESC");
        $stmt->execute($params);
        admin_log('orders.exported', null, array_filter(['search' => $search, 'status' => $status]));
        $rows = (function () use ($stmt) {
            while ($o = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $code = strtoupper($o['currency_code'] ?: default_currency()['code']);
                $dec = currency_decimals($code);
                $money = fn($v) => number_format((float) $v, $dec, '.', '');
                $ship = json_decode((string) $o['shipping'], true) ?: [];
                $fields = json_decode((string) $o['custom_fields'], true) ?: [];
                yield [
                    iso_date($o['created_at']), $o['order_number'], $o['status'], $o['product_name'], $o['buyer_name'], $o['buyer_email'],
                    $o['buyer_phone'], $code, $money($o['subtotal']), $money($o['tax_amount']), $money($o['shipping_amount']),
                    $money($o['fee_amount']), $money($o['total']), $o['gateway'], $o['payment_id'],
                    implode(', ', array_filter(array_map('strval', array_filter($ship, 'is_scalar')))),
                    implode('; ', array_map(fn($k, $v) => $k . ': ' . (is_scalar($v) ? $v : json_encode($v)), array_keys($fields), $fields)),
                ];
            }
        })();
        csv_download('orders-' . date('Y-m-d') . '.csv', ['Date', 'Order number', 'Status', 'Product', 'Name', 'Email', 'Phone', 'Currency',
            'Subtotal', 'Tax', 'Shipping', 'Fee', 'Total', 'Payment method', 'Payment id', 'Shipping address', 'Other fields'], $rows);
    }

    public function orderView($id)
    {
        $stmt = db()->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            abort(404);
        }
        view('admin/store/order-view', ['order' => $order, 'invoice' => Invoices::find('store', (string) $order['order_number'])]);
    }

    // ─── Store settings ───────────────────────────────────────────────────────

    public function settings()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $keys = [
                'store_enabled', 'store_page_prefix', 'store_base_path', 'store_currency_switcher',

                'store_fee_enabled', 'store_fee_percent', 'store_fee_fixed', 'store_fee_label',
                'store_shipping_fee',
            ];
            $up = db()->prepare("INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
            $before = $after = [];
            foreach ($keys as $k) {
                if (array_key_exists($k, $_POST)) {
                    $before[$k] = setting($k, '');
                    $after[$k] = is_array($_POST[$k]) ? json_encode($_POST[$k]) : (string) $_POST[$k];
                    $up->execute([$k, $after[$k]]);
                }
            }
            $changes = admin_log_changes($before, $after);
            if ($changes) {
                admin_log('settings.saved', ['settings', 'store', ''], ['changes' => $changes]);
            }
            $_SESSION['flash_success'] = 'Store settings saved.';
            redirect(url('admin/store/settings'));
        }
        view('admin/store/settings', []);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function findProduct($id)
    {
        $stmt = db()->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Sanitise the inline "Set items on form" builder JSON into a clean array of item defs.
    private function cleanCheckoutItems($json): ?string
    {
        $arr = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : null);
        if (!is_array($arr)) {
            return null;
        }
        $perCurrency = function ($map) {
            $out = [];
            foreach ((array) $map as $code => $val) {
                $code = strtoupper(trim((string) $code));
                if ($code !== '' && $val !== '' && $val !== null && is_numeric($val)) {
                    $out[$code] = round((float) $val, 2);
                }
            }
            return $out;
        };
        $out = [];
        foreach ($arr as $it) {
            if (!is_array($it)) {
                continue;
            }
            $name = trim((string) ($it['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = [
                'name' => $name,
                'prices' => $perCurrency($it['prices'] ?? []),
                'offers' => $perCurrency($it['offers'] ?? []),
                'badge' => trim((string) ($it['badge'] ?? '')),
                'badge_color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($it['badge_color'] ?? '')) ? $it['badge_color'] : '#7c3aed',
                'subtitle' => trim((string) ($it['subtitle'] ?? '')),
                'qty_enabled' => !empty($it['qty_enabled']) ? 1 : 0,
                'stock_enabled' => !empty($it['stock_enabled']) ? 1 : 0,
                'coming_soon' => !empty($it['coming_soon']) ? 1 : 0,
                'stock_qty' => max(0, (int) ($it['stock_qty'] ?? 0)),
                'delivery_type' => in_array(($dt = $it['delivery_type'] ?? 'none'), ['none', 'download', 'text'], true) ? $dt : 'none',
                'delivery_content' => trim((string) ($it['delivery_content'] ?? '')),
            ];
        }
        return empty($out) ? null : json_encode($out);
    }

    // Per-currency prices → [json, defaultAmount] (same shape as AdminController::parsePlanPrices).
    private function parsePrices($prices, $fallbackAmount = 0): array
    {
        $clean = [];
        if (is_array($prices)) {
            foreach ($prices as $code => $val) {
                $code = strtoupper(trim((string) $code));
                if ($code === '' || $val === '' || $val === null) {
                    continue;
                }
                $clean[$code] = round((float) $val, 2);
            }
        }
        $defaultCode = strtoupper(default_currency()['code']);
        if (isset($clean[$defaultCode])) {
            $amount = $clean[$defaultCode];
        } elseif (!empty($clean)) {
            $amount = reset($clean);
        } else {
            $amount = (float) $fallbackAmount;
        }
        return [empty($clean) ? null : json_encode($clean), round((float) $amount, 2)];
    }

    private function slugify($s): string
    {
        $s = strtolower(trim((string) $s));
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return trim($s, '-') ?: 'item';
    }

    private function uniqueSlug($table, $raw, $excludeId): string
    {
        $base = $this->slugify($raw);
        $slug = $base;
        $i = 2;
        while (true) {
            $stmt = db()->prepare("SELECT id FROM `$table` WHERE slug = ? AND id <> ? LIMIT 1");
            $stmt->execute([$slug, (int) $excludeId]);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . $i++;
        }
    }

    // Move an uploaded image into public/uploads/products and return its relative path, or null.
    private function saveImage($field, $prefix): ?string
    {
        // Checked by its contents (no SVG: it could run scripts on this site), under a name made here.
        $problem = null;
        $label = $field === 'og_image' ? 'The sharing image' : 'The product image';
        $saved = store_uploaded_image($field, 'uploads/products/' . $this->slugify($prefix) . '-' . bin2hex(random_bytes(4)),
            ['png', 'jpg', 'gif', 'webp'], $label, $problem);
        if ($saved === false) {
            flash('error', $problem . ' The rest was saved.');
        }
        return is_string($saved) ? $saved : null;
    }

    // Validate the submitted custom-fields JSON into a clean array of field defs.
    private function cleanCustomFields($json): ?string
    {
        $arr = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : null);
        if (!is_array($arr)) {
            return null;
        }
        $out = [];
        foreach ($arr as $f) {
            if (!is_array($f) || empty($f['label'])) {
                continue;
            }
            $label = trim((string) $f['label']);
            $key = $this->slugify($f['key'] ?? $label);
            $type = in_array($f['type'] ?? 'text', ['text', 'textarea', 'email', 'number', 'select'], true) ? $f['type'] : 'text';
            $out[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'required' => !empty($f['required']) ? 1 : 0,
                'options' => $type === 'select' ? array_values(array_filter(array_map('trim', explode(',', (string) ($f['options'] ?? ''))))) : [],
            ];
        }
        return empty($out) ? null : json_encode($out);
    }

    // The payment methods ticked for a page, as a CSV; '' when every one is ticked (or none), which
    // means "every method that's turned on", methods added later included.
    private function pickedGateways(): string
    {
        $ids = array_keys(payment_gateways());
        $picked = array_values(array_intersect($ids, array_map('strval', (array) ($_POST['gateways'] ?? []))));
        return count($picked) === count($ids) ? '' : implode(',', $picked);
    }
}
