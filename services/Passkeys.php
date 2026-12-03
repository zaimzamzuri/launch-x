<?php
// Passkeys: signing in with Face ID, a fingerprint, the device's PIN or a security key instead of a
// password (WebAuthn), in plain PHP with openssl. No library.
//
// A member adds one on their profile (PasskeyController); the browser makes a key pair and gives us
// the public key, which we keep in `passkeys`. To sign in, the browser signs our one-time challenge
// with the private key, which never leaves their device or password manager; we check the signature
// with the public key. We ask for user verification (their face, finger or PIN), so a passkey
// counts as both steps of two-step sign-in.
//
// What's checked: the challenge (one use, from this session), the site's address (the origin) and
// name (the RP ID, the host), user presence and verification, the signature, and the signature
// counter for keys that keep one. Keys: ES256 (P-256) and RS256, which every platform and security
// key offers. We ask for no attestation (which brand made the key), so there's nothing to trust there.
class PasskeyError extends RuntimeException
{
}

class Passkeys
{
    public const MAX_PER_USER = 20;
    private const REG_SECONDS = 300;
    private const LOGIN_SECONDS = 600;

    // Some well-known passkey providers, by the AAGUID they report, to name a new passkey
    private const PROVIDERS = [
        'fbfc3007-154e-4ecc-8c0b-6e020557d7bd' => 'iCloud Keychain',
        'dd4ec289-e01d-41c9-bb89-70fa845d4bf2' => 'iCloud Keychain',
        'ea9b8d66-4d01-1d21-3ce4-b6b48cb575d4' => 'Google Password Manager',
        '08987058-cadc-4b81-b6e1-30de50dcbe96' => 'Windows Hello',
        '9ddd1817-af5a-4672-a2b9-3e3dd95000a9' => 'Windows Hello',
        '6028b017-b1d4-4c02-b4b3-afcdafc96bb2' => 'Windows Hello',
        'adce0002-35bc-c60a-648b-0b25f1f05503' => 'Chrome on Mac',
        'bada5566-a7aa-401f-bd96-45619a55120d' => '1Password',
        'd548826e-79b4-db40-a3d8-11116f7e8349' => 'Bitwarden',
        '531126d6-e717-415c-9320-3d9aa6981239' => 'Dashlane',
        '53414d53-554e-4700-0000-000000000000' => 'Samsung Pass',
    ];

    // Turned on (Admin > Settings > Two-step sign-in and passkeys), on by default
    public static function enabled(): bool
    {
        return setting('passkeys_enabled', '1') === '1';
    }

    // Browsers only offer passkeys on https (or localhost), and never for an address that's an IP
    public static function siteCanUse(): bool
    {
        $host = self::rpId();
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) || str_contains($host, ':')) {
            return false;
        }
        $local = $host === 'localhost' || str_ends_with($host, '.localhost');
        return $local || str_starts_with(strtolower(BASE_URL), 'https://');
    }

    public static function available(): bool
    {
        return self::enabled() && self::siteCanUse();
    }

    // The site's name for WebAuthn: its host, without the port
    public static function rpId(): string
    {
        return strtolower((string) parse_url(BASE_URL, PHP_URL_HOST));
    }

    // The address the browser reports the page came from: scheme, host and port
    public static function origin(): string
    {
        $p = parse_url(BASE_URL);
        return strtolower(($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '')) . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    // ---- Adding one ------------------------------------------------------------------------

    // What the browser needs to make a passkey for this member
    public static function registerOptions(array $user): array
    {
        $challenge = random_bytes(32);
        $_SESSION['passkey_reg'] = ['c' => self::b64u($challenge), 'at' => time(), 'uid' => (int) $user['id']];
        $s = db()->prepare("SELECT credential_id, transports FROM passkeys WHERE user_id = ?");
        $s->execute([$user['id']]);
        $exclude = array_map(fn($r) => array_filter(['type' => 'public-key', 'id' => $r['credential_id'],
            'transports' => $r['transports'] ? explode(',', $r['transports']) : null]), $s->fetchAll(PDO::FETCH_ASSOC));
        return [
            'challenge' => self::b64u($challenge),
            'rp' => ['id' => self::rpId(), 'name' => (string) setting('app_name', 'LaunchX')],
            'user' => ['id' => self::handle($user), 'name' => (string) $user['email'], 'displayName' => trim((string) ($user['name'] ?? '')) ?: (string) $user['email']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'timeout' => self::REG_SECONDS * 1000,
            'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'excludeCredentials' => $exclude,
        ];
    }

    // Check the browser's answer and keep the passkey. Returns its row; PasskeyError says what's wrong.
    public static function register(array $user, array $in, string $name = ''): array
    {
        $state = $_SESSION['passkey_reg'] ?? null;
        unset($_SESSION['passkey_reg']);
        if (!$state || (int) $state['uid'] !== (int) $user['id'] || time() - (int) $state['at'] > self::REG_SECONDS) {
            throw new PasskeyError(t('That took too long. Please try again.'));
        }
        $cdj = self::unb64u((string) ($in['clientDataJSON'] ?? ''));
        $att = self::unb64u((string) ($in['attestationObject'] ?? ''));
        if (!$cdj || !$att) {
            throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
        }
        self::clientData($cdj, 'webauthn.create', (string) $state['c']);
        try {
            $ao = self::cbor($att);
        } catch (Throwable $e) {
            $ao = null;
        }
        if (!is_array($ao) || !is_string($ao['authData'] ?? null)) {
            throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
        }
        $ad = self::authData($ao['authData']);
        if (!($ad['flags'] & 0x40) || !isset($ad['cose'])) {
            throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
        }
        $credId = $ad['credId'];
        if (strlen($credId) < 16 || strlen($credId) > 1023) {
            throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
        }
        [$pem, $alg] = self::coseToPem(is_array($ad['cose']) ? $ad['cose'] : []);
        if ($pem === null) {
            throw new PasskeyError(t("This kind of passkey isn't supported here. Try your phone's or computer's own, or a password manager."));
        }
        $hash = hash('sha256', $credId);
        $s = db()->prepare("SELECT user_id FROM passkeys WHERE credential_hash = ?");
        $s->execute([$hash]);
        if (($owner = $s->fetchColumn()) !== false) {
            throw new PasskeyError((int) $owner === (int) $user['id'] ? t('This passkey is already on your account.') : t("This passkey can't be added. Make a new one."));
        }
        $n = db()->prepare("SELECT COUNT(*) FROM passkeys WHERE user_id = ?");
        $n->execute([$user['id']]);
        if ((int) $n->fetchColumn() >= self::MAX_PER_USER) {
            throw new PasskeyError(t('You have {n} passkeys, the most an account can have. Remove one first.', ['n' => self::MAX_PER_USER]));
        }
        $aaguid = self::uuid($ad['aaguid']);
        $transports = array_values(array_intersect((array) ($in['transports'] ?? []), ['usb', 'nfc', 'ble', 'internal', 'hybrid', 'smart-card']));
        $name = trim(preg_replace('/\s+/', ' ', strip_tags($name)));
        $name = mb_substr($name !== '' ? $name : self::guessName($aaguid), 0, 100);
        db()->prepare("INSERT INTO passkeys (user_id, credential_hash, credential_id, public_key, alg, sign_count, transports, aaguid, backup_eligible, backed_up, name, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())")->execute([
            $user['id'], $hash, self::b64u($credId), $pem, $alg, $ad['count'], $transports ? implode(',', $transports) : null, $aaguid,
            ($ad['flags'] & 0x08) ? 1 : 0, ($ad['flags'] & 0x10) ? 1 : 0, $name,
        ]);
        $id = (int) db()->lastInsertId();
        $s = db()->prepare("SELECT * FROM passkeys WHERE id = ?");
        $s->execute([$id]);
        return $s->fetch(PDO::FETCH_ASSOC);
    }

    // ---- Signing in ------------------------------------------------------------------------

    // What the browser needs to sign in with any passkey for this site (it shows the member theirs)
    public static function loginOptions(): array
    {
        $challenge = random_bytes(32);
        $_SESSION['passkey_auth'] = ['c' => self::b64u($challenge), 'at' => time()];
        return [
            'challenge' => self::b64u($challenge),
            'rpId' => self::rpId(),
            'timeout' => self::LOGIN_SECONDS * 1000,
            'userVerification' => 'required',
            'allowCredentials' => [],
        ];
    }

    // Check a signed challenge. Returns the account it opens; PasskeyError says what's wrong.
    public static function login(array $in): array
    {
        $state = $_SESSION['passkey_auth'] ?? null;
        unset($_SESSION['passkey_auth']);
        if (!$state || time() - (int) $state['at'] > self::LOGIN_SECONDS) {
            throw new PasskeyError(t('That took too long. Please try again.'));
        }
        $rawId = self::unb64u((string) ($in['id'] ?? ''));
        $cdj = self::unb64u((string) ($in['clientDataJSON'] ?? ''));
        $authData = self::unb64u((string) ($in['authenticatorData'] ?? ''));
        $sig = self::unb64u((string) ($in['signature'] ?? ''));
        $userHandle = self::unb64u((string) ($in['userHandle'] ?? ''));
        if (!$rawId || !$cdj || !$authData || !$sig) {
            throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
        }
        $s = db()->prepare("SELECT * FROM passkeys WHERE credential_hash = ?");
        $s->execute([hash('sha256', $rawId)]);
        $pk = $s->fetch(PDO::FETCH_ASSOC);
        if (!$pk) {
            throw new PasskeyError(t("This passkey isn't on any account here: it may have been removed. Sign in another way, then add a new one."));
        }
        self::clientData($cdj, 'webauthn.get', (string) $state['c']);
        $ad = self::authData($authData);
        $user = User::find((int) $pk['user_id']);
        if (!$user) {
            throw new PasskeyError(t("This passkey isn't on any account here: it may have been removed. Sign in another way, then add a new one."));
        }
        if ($userHandle === null || $userHandle !== '' && !hash_equals((string) ($user['passkey_handle'] ?? ''), self::b64u($userHandle))) {
            throw new PasskeyError(t("That passkey doesn't match its account. Sign in another way."));
        }
        if (openssl_verify($authData . hash('sha256', $cdj, true), $sig, (string) $pk['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            throw new PasskeyError(t("That passkey's signature didn't check out. Please try again."));
        }
        // A key that counts its signatures must count up: going back means it was copied
        $count = (int) $ad['count'];
        $old = (int) $pk['sign_count'];
        if (($count > 0 || $old > 0) && $count <= $old) {
            throw new PasskeyError(t("This passkey may have been copied, so it can't be used. Sign in another way and remove it from your profile."));
        }
        db()->prepare("UPDATE passkeys SET sign_count = ?, backed_up = ?, last_used_at = NOW() WHERE id = ?")
            ->execute([$count, ($ad['flags'] & 0x10) ? 1 : 0, $pk['id']]);
        return $user;
    }

    // ---- The member's list -----------------------------------------------------------------

    public static function forUser(int $userId): array
    {
        try {
            $s = db()->prepare("SELECT id, name, aaguid, backup_eligible, backed_up, created_at, last_used_at FROM passkeys WHERE user_id = ? ORDER BY id");
            $s->execute([$userId]);
            return $s->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return []; // before migration 019
        }
    }

    public static function count(int $userId): int
    {
        try {
            $s = db()->prepare("SELECT COUNT(*) FROM passkeys WHERE user_id = ?");
            $s->execute([$userId]);
            return (int) $s->fetchColumn();
        } catch (Throwable $e) {
            return 0; // before migration 019
        }
    }

    // Removing passkeys ends the sessions they could have opened elsewhere (see auth_stamp())
    public static function remove(int $userId, ?int $id = null): int
    {
        $s = $id === null
            ? db()->prepare("DELETE FROM passkeys WHERE user_id = ?")
            : db()->prepare("DELETE FROM passkeys WHERE user_id = ? AND id = ?");
        $s->execute($id === null ? [$userId] : [$userId, $id]);
        $n = $s->rowCount();
        if ($n > 0) {
            db()->prepare("UPDATE users SET passkeys_reset_at = NOW() WHERE id = ?")->execute([$userId]);
        }
        return $n;
    }

    // A name for a new passkey: the provider when it's a known one, else the browser and system
    public static function guessName(string $aaguid = ''): string
    {
        if (isset(self::PROVIDERS[$aaguid])) {
            return self::PROVIDERS[$aaguid];
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => '',
        };
        $system = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };
        if ($browser !== '' && $system !== '') {
            return t('{browser} on {system}', ['browser' => $browser, 'system' => $system]);
        }
        return $browser ?: ($system ?: t('Passkey'));
    }

    // ---- WebAuthn pieces -------------------------------------------------------------------

    // The member's passkey user id: random, made the first time, never their database id or email
    private static function handle(array $user): string
    {
        $h = (string) ($user['passkey_handle'] ?? '');
        if ($h === '') {
            $s = db()->prepare("SELECT passkey_handle FROM users WHERE id = ?");
            $s->execute([$user['id']]);
            $h = (string) $s->fetchColumn();
        }
        if ($h === '') {
            $h = self::b64u(random_bytes(32));
            db()->prepare("UPDATE users SET passkey_handle = ? WHERE id = ? AND passkey_handle IS NULL")->execute([$h, $user['id']]);
            $s = db()->prepare("SELECT passkey_handle FROM users WHERE id = ?");
            $s->execute([$user['id']]);
            $h = (string) $s->fetchColumn();
        }
        return $h;
    }

    private static function clientData(string $json, string $type, string $challenge): void
    {
        $cd = json_decode($json, true);
        if (!is_array($cd) || ($cd['type'] ?? '') !== $type || !is_string($cd['challenge'] ?? null) || !hash_equals($challenge, $cd['challenge'])) {
            throw new PasskeyError(t('That took too long. Please try again.'));
        }
        if (!is_string($cd['origin'] ?? null) || strtolower(rtrim($cd['origin'], '/')) !== self::origin() || !empty($cd['crossOrigin'])) {
            throw new PasskeyError(t('This passkey was made for another site.'));
        }
    }

    // The authenticator data: which site, the flags, the counter, and for a new passkey its key
    private static function authData(string $a): array
    {
        if (strlen($a) < 37) {
            throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
        }
        if (!hash_equals(hash('sha256', self::rpId(), true), substr($a, 0, 32))) {
            throw new PasskeyError(t('This passkey was made for another site.'));
        }
        $r = ['flags' => ord($a[32]), 'count' => unpack('N', substr($a, 33, 4))[1]];
        // UP: someone was there; UV: they proved it's them (face, finger or PIN)
        if (!($r['flags'] & 0x01) || !($r['flags'] & 0x04)) {
            throw new PasskeyError(t('Your device has to check it\'s you (face, fingerprint or PIN). Please try again.'));
        }
        if ($r['flags'] & 0x40) {
            if (strlen($a) < 55) {
                throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
            }
            $r['aaguid'] = substr($a, 37, 16);
            $len = unpack('n', substr($a, 53, 2))[1];
            $r['credId'] = substr($a, 55, $len);
            if (strlen($r['credId']) !== $len) {
                throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
            }
            $o = 55 + $len;
            try {
                $r['cose'] = self::cbor($a, $o);
            } catch (Throwable $e) {
                throw new PasskeyError(t("The passkey's answer couldn't be read. Please try again."));
            }
        }
        return $r;
    }

    // A COSE public key as PEM, with its algorithm; [null, 0] for a kind we don't take
    private static function coseToPem(array $k): array
    {
        $kty = $k[1] ?? null;
        $alg = $k[3] ?? null;
        if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1 && is_string($k[-2] ?? null) && is_string($k[-3] ?? null)
            && strlen($k[-2]) === 32 && strlen($k[-3]) === 32) {
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
        } elseif ($kty === 3 && $alg === -257 && is_string($k[-1] ?? null) && is_string($k[-2] ?? null) && strlen(ltrim($k[-1], "\0")) >= 256) {
            $int = function (string $v) {
                $v = ltrim($v, "\0");
                return self::der(0x02, (ord($v[0] ?? "\0") & 0x80) ? "\0" . $v : $v);
            };
            $rsa = self::der(0x30, $int($k[-1]) . $int($k[-2]));
            $der = self::der(0x30, hex2bin('300d06092a864886f70d0101010500') . self::der(0x03, "\0" . $rsa));
        } else {
            return [null, 0];
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (!openssl_pkey_get_public($pem)) {
            return [null, 0];
        }
        return [$pem, $alg];
    }

    private static function der(int $tag, string $v): string
    {
        $l = strlen($v);
        $len = $l < 128 ? chr($l) : ($l < 256 ? "\x81" . chr($l) : "\x82" . pack('n', $l));
        return chr($tag) . $len . $v;
    }

    // A small CBOR reader: what WebAuthn uses (numbers, byte and text strings, arrays, maps)
    public static function cbor(string $d, int &$o = 0, int $depth = 0)
    {
        if ($depth > 16 || $o >= strlen($d)) {
            throw new PasskeyError('CBOR');
        }
        $b = ord($d[$o++]);
        $major = $b >> 5;
        $info = $b & 31;
        if ($major === 7) {
            return match ($info) {
                20 => false,
                21 => true,
                22, 23 => null,
                default => throw new PasskeyError('CBOR'),
            };
        }
        if ($info < 24) {
            $n = $info;
        } elseif ($info === 24 || $info === 25 || $info === 26 || $info === 27) {
            $size = [24 => 1, 25 => 2, 26 => 4, 27 => 8][$info];
            if ($o + $size > strlen($d)) {
                throw new PasskeyError('CBOR');
            }
            $raw = substr($d, $o, $size);
            $o += $size;
            $n = match ($size) {
                1 => ord($raw),
                2 => unpack('n', $raw)[1],
                4 => unpack('N', $raw)[1],
                8 => unpack('J', $raw)[1],
            };
        } else {
            throw new PasskeyError('CBOR'); // indefinite lengths aren't used by WebAuthn
        }
        switch ($major) {
            case 0:
                return $n;
            case 1:
                return -1 - $n;
            case 2:
            case 3:
                if ($n < 0 || $n > strlen($d) - $o) {
                    throw new PasskeyError('CBOR');
                }
                $v = substr($d, $o, $n);
                $o += $n;
                return $v;
            case 4:
                $out = [];
                for ($i = 0; $i < $n; $i++) {
                    $out[] = self::cbor($d, $o, $depth + 1);
                }
                return $out;
            case 5:
                $out = [];
                for ($i = 0; $i < $n; $i++) {
                    $key = self::cbor($d, $o, $depth + 1);
                    if (!is_int($key) && !is_string($key)) {
                        throw new PasskeyError('CBOR');
                    }
                    $out[$key] = self::cbor($d, $o, $depth + 1);
                }
                return $out;
            default: // 6: a tag, then its item
                return self::cbor($d, $o, $depth + 1);
        }
    }

    private static function uuid(string $bytes): string
    {
        if (strlen($bytes) !== 16) {
            return '';
        }
        $h = bin2hex($bytes);
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64u(string $s): ?string
    {
        if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $s)) {
            return $s === '' ? '' : null;
        }
        $s = rtrim($s, '=');
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $r === false ? null : $r;
    }
}
