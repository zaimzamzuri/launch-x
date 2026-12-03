<?php
// Tax by country (Admin > Invoices > Settings). One rate per country the admin lists, and a rate for
// every other country. Prices either include the tax (the buyer pays the price; the invoice shows the
// tax part of it) or have it added at checkout. Plans and the store are switched on separately; in the
// store only products marked for tax (and a page's own items) are taxed.
// Reverse charge, when on: a business buyer with a tax ID in another country than the seller's pays
// no tax, and the invoice says the buyer accounts for it.
final class Tax
{
    // Tax is charged on plans ('plan') or store orders ('store')
    public static function on(string $what): bool
    {
        if (setting('tax_enabled', '0') !== '1') {
            return false;
        }
        return $what === 'plan' ? setting('tax_plans', '1') === '1' : setting('tax_store', '1') === '1';
    }

    public static function included(): bool
    {
        return setting('tax_included', '0') === '1';
    }

    // The country rules: ['MY' => ['rate' => 8.0, 'name' => 'SST'], ...]
    public static function rules(): array
    {
        $raw = json_decode((string) setting('tax_rules', '[]'), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $r) {
            $cc = strtoupper(trim((string) ($r['country'] ?? '')));
            if (!isset(countries()[$cc])) {
                continue;
            }
            $out[$cc] = ['rate' => self::cleanRate($r['rate'] ?? 0), 'name' => self::cleanName($r['name'] ?? '')];
        }
        return $out;
    }

    public static function cleanRate($v): float
    {
        return round(max(0.0, min(100.0, (float) $v)), 3);
    }

    public static function cleanName($v): string
    {
        $v = trim(preg_replace('/\s+/', ' ', (string) $v));
        return mb_substr($v !== '' ? $v : (string) setting('tax_default_name', 'Tax'), 0, 40);
    }

    public static function sellerCountry(): string
    {
        $cc = strtoupper((string) setting('invoice_seller_country', ''));
        return isset(countries()[$cc]) ? $cc : strtoupper((string) setting('default_country', 'US'));
    }

    // A country code, or '' when it isn't one
    public static function country($v): string
    {
        $cc = strtoupper(trim((string) $v));
        return isset(countries()[$cc]) ? $cc : '';
    }

    // The tax for a buyer in $country (with $taxId when they're a business):
    // ['rate' => 8.0, 'name' => 'SST', 'country' => 'MY', 'included' => bool, 'reverse' => bool]
    // A rate of 0 means no tax (off, no rate for the country, or reverse charge).
    public static function rate(string $what, ?string $country, ?string $taxId = null): array
    {
        $country = self::country($country);
        $none = ['rate' => 0.0, 'name' => '', 'country' => $country ?: null, 'included' => self::included(), 'reverse' => false];
        if (!self::on($what)) {
            return $none;
        }
        $rules = self::rules();
        $rule = ($country !== '' && isset($rules[$country]))
            ? $rules[$country]
            : ['rate' => self::cleanRate(setting('tax_default_rate', '0')), 'name' => self::cleanName(setting('tax_default_name', 'Tax'))];
        if ($rule['rate'] <= 0) {
            return $none;
        }
        if (setting('tax_reverse_charge', '0') === '1' && trim((string) $taxId) !== ''
            && $country !== '' && $country !== self::sellerCountry()) {
            return ['rate' => 0.0, 'name' => $rule['name'], 'country' => $country, 'included' => self::included(), 'reverse' => true];
        }
        return ['rate' => $rule['rate'], 'name' => $rule['name'], 'country' => $country ?: null, 'included' => self::included(), 'reverse' => false];
    }

    // The tax in an amount (included) or on it (added): ['tax' => 1.6, 'total' => 21.6]
    public static function split(float $amount, array $t, string $currency): array
    {
        $dp = currency_decimals($currency);
        $amount = round($amount, $dp);
        $r = (float) ($t['rate'] ?? 0);
        if ($r <= 0 || $amount <= 0) {
            return ['tax' => 0.0, 'total' => $amount];
        }
        if (!empty($t['included'])) {
            $tax = round($amount - $amount / (1 + $r / 100), $dp);
            return ['tax' => $tax, 'total' => $amount];
        }
        $tax = round($amount * $r / 100, $dp);
        return ['tax' => $tax, 'total' => round($amount + $tax, $dp)];
    }

    // "SST 8%"
    public static function label(array $t): string
    {
        $rate = rtrim(rtrim(number_format((float) ($t['rate'] ?? 0), 3, '.', ''), '0'), '.');
        return trim(($t['name'] ?? '') ?: t('Tax')) . ' ' . $rate . '%';
    }

    // Where a buyer is, best guess: their billing country, else what Cloudflare or the IP lookup
    // (Settings > Integrations) says, else the site's default country.
    public static function guessCountry(?array $user = null): string
    {
        if ($user && ($cc = self::country($user['billing_country'] ?? '')) !== '') {
            return $cc;
        }
        $cf = self::country($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '');
        if ($cf !== '') {
            return $cf;
        }
        if (function_exists('visitor_country') && trim((string) setting('ipinfo_token', '')) !== '') {
            $name = visitor_country(client_ip());
            foreach (countries() as $cc => $c) {
                if (strcasecmp($c[0], $name) === 0) {
                    return $cc;
                }
            }
        }
        return self::country(setting('default_country', 'US')) ?: 'US';
    }

    // The member's own billing country and tax ID, fresh from the database
    public static function memberPlace(int $userId): array
    {
        $s = db()->prepare("SELECT billing_country, tax_id FROM users WHERE id = ?");
        $s->execute([$userId]);
        $row = $s->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['country' => self::country($row['billing_country'] ?? ''), 'tax_id' => trim((string) ($row['tax_id'] ?? ''))];
    }

    // Everything a checkout page's script needs to work the tax out as the buyer picks a country
    public static function table(string $what): array
    {
        $rules = [];
        foreach (self::rules() as $cc => $r) {
            $rules[$cc] = [$r['rate'], $r['name']];
        }
        return [
            'on' => self::on($what),
            'included' => self::included(),
            'rules' => (object) $rules,
            'default' => [self::cleanRate(setting('tax_default_rate', '0')), self::cleanName(setting('tax_default_name', 'Tax'))],
            'reverse' => setting('tax_reverse_charge', '0') === '1',
            'seller' => self::sellerCountry(),
        ];
    }

    // Tax differs between countries, so the checkout asks for the buyer's country
    public static function asksCountry(string $what): bool
    {
        if (!self::on($what)) {
            return false;
        }
        return self::rules() !== [] || setting('tax_reverse_charge', '0') === '1';
    }

    // The label for a buyer's tax ID: "VAT number", "GST number", "Tax ID"
    public static function idLabel(): string
    {
        $l = trim((string) setting('tax_id_label', 'Tax ID'));
        return $l !== '' ? mb_substr($l, 0, 40) : t('Tax ID');
    }
}
