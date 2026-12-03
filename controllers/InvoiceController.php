<?php
// Invoices: the invoice page and its PDF (anyone with the link), members' billing details, and
// Admin > Invoices (the list, its CSV, correcting a buyer's details, and the settings for numbering,
// the seller and tax by country). services/Invoices.php issues them; services/Tax.php works out tax.
class InvoiceController
{
    // GET invoice/{token}
    public function show($token)
    {
        $inv = $this->byToken((string) $token);
        $doc = Invoices::document($inv, fn($v, $c) => format_currency($v, $c));
        $this->privateHeaders();
        view('invoice/show', ['inv' => $inv, 'doc' => $doc]);
    }

    // GET invoice/{token}/pdf
    public function pdf($token)
    {
        $inv = $this->byToken((string) $token);
        $bytes = InvoicePdf::render(Invoices::document($inv, [Invoices::class, 'pdfMoney']));
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $this->privateHeaders();
        $name = 'Invoice-' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $inv['number']) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . (isset($_GET['view']) ? 'inline' : 'attachment') . '; filename="' . $name . '"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    private function byToken(string $token): array
    {
        $inv = Invoices::byToken($token);
        if (!$inv) {
            abort(404);
        }
        return $inv;
    }

    // An invoice's link is its key: not for search engines, and not passed on to other sites
    private function privateHeaders(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: private, no-store');
    }

    // POST subscription/billing-details: a member's details for their invoices (and the country their tax is for)
    public function saveBilling()
    {
        $user = auth();
        [$fields, $error] = self::readBilling($_POST);
        if ($error !== null) {
            redirect_with(url('subscription#billing-details'), 'error', $error);
        }
        db()->prepare("UPDATE users SET billing_name = ?, billing_address = ?, billing_country = ?, tax_id = ? WHERE id = ?")
            ->execute([$fields['name'] ?: null, $fields['address'] ?: null, $fields['country'] ?: null, $fields['tax_id'] ?: null, $user['id']]);
        redirect_with(url('subscription#billing-details'), 'success', t('Your billing details were saved. Your next invoices show them.'));
    }

    // Billing details from a form: [['name','address','country','tax_id'], error or null]
    public static function readBilling(array $in): array
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($in['billing_name'] ?? '')));
        $address = trim(str_replace("\r", '', (string) ($in['billing_address'] ?? '')));
        $country = strtoupper(trim((string) ($in['billing_country'] ?? '')));
        $taxId = trim(preg_replace('/\s+/', ' ', (string) ($in['tax_id'] ?? '')));
        if (mb_strlen($name) > 190) {
            return [[], t('The name is too long: 190 characters at most.')];
        }
        if (mb_strlen($address) > 500) {
            return [[], t('The address is too long: 500 characters at most.')];
        }
        if ($country !== '' && !isset(countries()[$country])) {
            return [[], t('Please choose a country from the list.')];
        }
        if ($taxId !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/-]{1,62}$/', $taxId)) {
            return [[], t('The {label} can have letters, numbers, spaces, dots, dashes and slashes.', ['label' => Tax::idLabel()])];
        }
        return [['name' => $name, 'address' => $address, 'country' => $country, 'tax_id' => strtoupper($taxId)], null];
    }

    // ─── Admin ────────────────────────────────────────────────────────────────

    // The list's filters from the address, for the page and its CSV
    private function filter(): array
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $from = date_param($_GET['from'] ?? '');
        $to = date_param($_GET['to'] ?? '');
        $where = '1=1';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (number LIKE ? OR ref LIKE ? OR buyer_name LIKE ? OR buyer_email LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['paid', 'refunded', 'disputed'], true)) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        if ($from !== '') {
            $where .= ' AND issued_at >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $where .= ' AND issued_at <= ?';
            $params[] = $to . ' 23:59:59';
        }
        return [$where, $params, compact('q', 'status', 'from', 'to')];
    }

    public function index()
    {
        [$where, $params, $f] = $this->filter();
        $per = 25;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $count = db()->prepare("SELECT COUNT(*) FROM invoices WHERE $where");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $per;
        $s = db()->prepare("SELECT * FROM invoices WHERE $where ORDER BY id DESC LIMIT $per OFFSET $offset");
        $s->execute($params);
        // Totals and tax per currency, for paid invoices in the filter (what to report for tax)
        $sum = db()->prepare("SELECT currency_code, COUNT(*) n, SUM(total) total, SUM(tax_amount) tax FROM invoices WHERE $where AND status = 'paid' GROUP BY currency_code ORDER BY SUM(total) DESC");
        $sum->execute($params);
        view('admin/invoices/index', [
            'invoices' => $s->fetchAll(PDO::FETCH_ASSOC),
            'sums' => $sum->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'f' => $f,
        ]);
    }

    public function export()
    {
        [$where, $params, $f] = $this->filter();
        $s = db()->prepare("SELECT * FROM invoices WHERE $where ORDER BY id ASC");
        $s->execute($params);
        admin_log('invoices.exported', null, array_filter($f));
        $rows = (function () use ($s) {
            while ($inv = $s->fetch(PDO::FETCH_ASSOC)) {
                $d = json_decode((string) $inv['data'], true) ?: [];
                $dp = currency_decimals($inv['currency_code']);
                $n = fn($v) => number_format((float) $v, $dp, '.', '');
                yield [
                    $inv['number'], iso_date($inv['issued_at']), $inv['kind'] === 'plan' ? 'Plan' : 'Store', $inv['ref'],
                    $d['buyer']['name'] ?? $inv['buyer_name'], $d['buyer']['email'] ?? $inv['buyer_email'],
                    $d['buyer']['country'] ?? '', $d['buyer']['tax_id'] ?? '', $inv['currency_code'],
                    $n($inv['subtotal']), $n($inv['discount']), (string) ($d['tax']['name'] ?? ''), (string) (float) ($d['tax']['rate'] ?? 0),
                    !empty($d['tax']['included']) ? 'yes' : 'no', $n($inv['tax_amount']), $n($inv['total']), $inv['status'],
                ];
            }
        })();
        csv_download('invoices-' . date('Y-m-d') . '.csv', ['Number', 'Issued', 'For', 'Order', 'Buyer', 'Email', 'Country', 'Tax ID', 'Currency',
            'Subtotal', 'Discount', 'Tax name', 'Tax rate %', 'Tax included', 'Tax', 'Total', 'Status'], $rows);
    }

    // GET/POST admin/invoices/{id}: correct the buyer's details on an issued invoice
    public function edit($id)
    {
        $s = db()->prepare("SELECT * FROM invoices WHERE id = ?");
        $s->execute([(int) $id]);
        $inv = $s->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            abort(404);
        }
        $data = json_decode((string) $inv['data'], true) ?: [];
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            [$fields, $error] = self::readBilling($_POST);
            $email = trim((string) ($_POST['buyer_email'] ?? ''));
            $contact = trim(preg_replace('/\s+/', ' ', (string) ($_POST['buyer_contact'] ?? '')));
            if ($error === null && $fields['name'] === '') {
                $error = 'The buyer needs a name.';
            }
            if ($error === null && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'That email address doesn\'t look right.';
            }
            if ($error === null) {
                $before = $data['buyer'] ?? [];
                $after = ['name' => $fields['name'], 'contact' => mb_substr($contact, 0, 190), 'email' => $email, 'address' => $fields['address'],
                    'country' => $fields['country'], 'tax_id' => $fields['tax_id']];
                $data['buyer'] = $after;
                db()->prepare("UPDATE invoices SET data = ?, buyer_name = ?, buyer_email = ? WHERE id = ?")
                    ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), mb_substr($after['name'], 0, 190), mb_substr($email, 0, 190), $inv['id']]);
                if ($changes = admin_log_changes($before, $after)) {
                    admin_log('invoice.updated', ['invoice', $inv['id'], $inv['number']], ['changes' => $changes]);
                }
                redirect_with(url('admin/invoices'), 'success', 'Invoice ' . $inv['number'] . ' now shows the corrected details.');
            }
        }
        view('admin/invoices/edit', ['inv' => $inv, 'buyer' => $data['buyer'] ?? [], 'error' => $error]);
    }

    public const SETTINGS = [
        'invoices_enabled' => '1', 'invoice_prefix' => 'INV-{YYYY}-', 'invoice_next_number' => '1', 'invoice_digits' => '5',
        'invoice_seller_name' => '', 'invoice_seller_address' => '', 'invoice_seller_country' => '', 'invoice_seller_tax_id' => '',
        'invoice_seller_email' => '', 'invoice_notes' => '',
        'tax_enabled' => '0', 'tax_plans' => '1', 'tax_store' => '1', 'tax_included' => '0', 'tax_reverse_charge' => '0',
        'tax_default_rate' => '0', 'tax_default_name' => 'Tax', 'tax_id_label' => 'Tax ID', 'tax_rules' => '[]',
    ];

    // GET/POST admin/invoices/settings
    public function settings()
    {
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $before = [];
            foreach (self::SETTINGS as $k => $def) {
                $before[$k] = (string) setting($k, $def);
            }
            $p = $_POST;
            $on = fn($k) => !empty($p[$k]) ? '1' : '0';
            $text = fn($k, $max) => mb_substr(trim(preg_replace('/[ \t]+/', ' ', (string) ($p[$k] ?? ''))), 0, $max);
            $after = [
                'invoices_enabled' => $on('invoices_enabled'),
                'invoice_prefix' => $text('invoice_prefix', 20),
                'invoice_next_number' => (string) (int) ($p['invoice_next_number'] ?? 1),
                'invoice_digits' => (string) (int) ($p['invoice_digits'] ?? 5),
                'invoice_seller_name' => $text('invoice_seller_name', 190),
                'invoice_seller_address' => mb_substr(trim(str_replace("\r", '', (string) ($p['invoice_seller_address'] ?? ''))), 0, 500),
                'invoice_seller_country' => strtoupper(trim((string) ($p['invoice_seller_country'] ?? ''))),
                'invoice_seller_tax_id' => $text('invoice_seller_tax_id', 64),
                'invoice_seller_email' => $text('invoice_seller_email', 190),
                'invoice_notes' => mb_substr(trim(str_replace("\r", '', (string) ($p['invoice_notes'] ?? ''))), 0, 1000),
                'tax_enabled' => $on('tax_enabled'),
                'tax_plans' => $on('tax_plans'),
                'tax_store' => $on('tax_store'),
                'tax_included' => ($p['tax_included'] ?? '0') === '1' ? '1' : '0',
                'tax_reverse_charge' => $on('tax_reverse_charge'),
                'tax_default_rate' => (string) Tax::cleanRate($p['tax_default_rate'] ?? 0),
                'tax_default_name' => $text('tax_default_name', 40) ?: 'Tax',
                'tax_id_label' => $text('tax_id_label', 40) ?: 'Tax ID',
            ];
            if (!preg_match('#^[A-Za-z0-9 ._/\#{}-]*$#', $after['invoice_prefix'])) {
                $errors[] = 'The number prefix can have letters, numbers, spaces, dots, dashes, slashes, # and {YYYY}, {YY} or {MM}.';
            }
            if ((int) $after['invoice_next_number'] < 1 || (int) $after['invoice_next_number'] > 999999999) {
                $errors[] = 'The next invoice number must be a whole number from 1.';
            }
            if ((int) $after['invoice_digits'] < 1 || (int) $after['invoice_digits'] > 12) {
                $errors[] = 'Digits must be from 1 to 12.';
            }
            if ($after['invoice_seller_country'] !== '' && !isset(countries()[$after['invoice_seller_country']])) {
                $errors[] = 'Please choose the seller\'s country from the list.';
            }
            if ($after['invoice_seller_email'] !== '' && !filter_var($after['invoice_seller_email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'The seller\'s email address doesn\'t look right.';
            }
            $rules = [];
            $countries = (array) ($p['rule_country'] ?? []);
            foreach ($countries as $i => $cc) {
                $cc = strtoupper(trim((string) $cc));
                $rate = trim((string) (($p['rule_rate'] ?? [])[$i] ?? ''));
                $name = trim((string) (($p['rule_name'] ?? [])[$i] ?? ''));
                if ($cc === '' && $rate === '' && $name === '') {
                    continue; // an empty row
                }
                if (!isset(countries()[$cc])) {
                    $errors[] = 'Each tax rate needs a country from the list.';
                    continue;
                }
                if ($rate === '' || !is_numeric($rate) || (float) $rate < 0 || (float) $rate > 100) {
                    $errors[] = 'The rate for ' . country_name($cc) . ' must be a number from 0 to 100.';
                    continue;
                }
                $rules[$cc] = ['country' => $cc, 'name' => mb_substr($name !== '' ? $name : $after['tax_default_name'], 0, 40), 'rate' => Tax::cleanRate($rate)];
            }
            uasort($rules, fn($a, $b) => strcmp(country_name($a['country']), country_name($b['country'])));
            $after['tax_rules'] = json_encode(array_values($rules), JSON_UNESCAPED_UNICODE);

            if (!$errors) {
                foreach ($after as $k => $v) {
                    setting_set($k, $v);
                }
                $changes = admin_log_changes($before, $after);
                if ($changes) {
                    admin_log('invoices.settings_saved', null, ['changes' => $changes]);
                }
                redirect_with(url('admin/invoices/settings'), 'success', 'Invoice and tax settings saved.');
            }
            view('admin/invoices/settings', ['values' => $after, 'rules' => array_values($rules), 'errors' => $errors]);
            return;
        }
        $values = [];
        foreach (self::SETTINGS as $k => $def) {
            $values[$k] = (string) setting($k, $def);
        }
        $rules = json_decode($values['tax_rules'], true);
        view('admin/invoices/settings', ['values' => $values, 'rules' => is_array($rules) ? $rules : [], 'errors' => []]);
    }
}
