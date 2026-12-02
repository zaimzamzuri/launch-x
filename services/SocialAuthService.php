<?php

// Sign-in with an outside account: Google, GitHub, Microsoft, Apple, Facebook, or any OpenID Connect
// provider (Okta, Auth0, Keycloak, Authentik, Zitadel, Entra ID, ...).
//
// The site's admin turns providers on in Admin > Settings > "Social & SSO sign-in". Their users then
// get "Continue with ..." buttons on the sign-in and sign-up pages, and can connect or disconnect
// accounts on their profile page. Account matching lives in SocialAuthController.
//
// The flow is the OAuth 2.0 authorization code flow with a state value, PKCE where the provider
// supports it and, for OpenID Connect providers, a nonce. ID tokens arrive straight from the
// provider's token endpoint over verified TLS, so (as OpenID Connect Core 3.1.3.7 allows) their
// claims are checked (issuer, audience, expiry, nonce) without checking the signature.

class SocialAuthException extends Exception
{
    // True when the cause is the site's own setup (wrong keys, bad issuer), so the admin is told in
    // the error log; false when it is the visitor's side (cancelled, unverified email, ...).
    public $setupProblem;

    public function __construct($message, $setupProblem = false)
    {
        parent::__construct($message);
        $this->setupProblem = $setupProblem;
    }
}

class SocialAuthService
{
    const STATE_TTL = 900;            // seconds a visitor may spend at the provider
    const MAX_PENDING = 5;            // sign-ins kept open per browser session
    const MS_CONSUMER_TENANT = '9188040d-6c67-4c5b-b112-36a304b66dad';

    // Fixed facts about each provider. Keys and secrets come from settings (sso_{name}_*).
    public static function definitions()
    {
        $tenant = self::microsoftTenant();
        $defs = [
            'google' => [
                'label' => 'Google',
                'kind' => 'oidc',
                'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token' => 'https://oauth2.googleapis.com/token',
                'userinfo' => '',
                'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
                'scope' => 'openid email profile',
                'pkce' => true,
                'extra' => ['prompt' => 'select_account'],
                'console' => 'https://console.cloud.google.com/apis/credentials',
            ],
            'github' => [
                'label' => 'GitHub',
                'kind' => 'github',
                'authorize' => 'https://github.com/login/oauth/authorize',
                'token' => 'https://github.com/login/oauth/access_token',
                'api' => 'https://api.github.com',
                'scope' => 'read:user user:email',
                'pkce' => true,
                'extra' => [],
                'console' => 'https://github.com/settings/developers',
            ],
            'microsoft' => [
                'label' => 'Microsoft',
                'kind' => 'oidc',
                'authorize' => "https://login.microsoftonline.com/$tenant/oauth2/v2.0/authorize",
                'token' => "https://login.microsoftonline.com/$tenant/oauth2/v2.0/token",
                'userinfo' => 'https://graph.microsoft.com/oidc/userinfo',
                'issuers' => ['https://login.microsoftonline.com/{tid}/v2.0'],
                'scope' => 'openid email profile',
                'pkce' => true,
                'extra' => ['prompt' => 'select_account'],
                'console' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
            ],
            'apple' => [
                'label' => 'Apple',
                'kind' => 'oidc',
                'authorize' => 'https://appleid.apple.com/auth/authorize',
                'token' => 'https://appleid.apple.com/auth/token',
                'userinfo' => '',
                'issuers' => ['https://appleid.apple.com'],
                'scope' => 'name email',
                'pkce' => false,
                // Apple sends the visitor back with a POST when name or email is asked for.
                'extra' => ['response_mode' => 'form_post'],
                'console' => 'https://developer.apple.com/account/resources/identifiers/list/serviceId',
            ],
            'facebook' => [
                'label' => 'Facebook',
                'kind' => 'facebook',
                'authorize' => 'https://www.facebook.com/dialog/oauth',
                'token' => 'https://graph.facebook.com/oauth/access_token',
                'api' => 'https://graph.facebook.com',
                'scope' => 'email public_profile',
                'pkce' => false,
                'extra' => [],
                'console' => 'https://developers.facebook.com/apps/',
            ],
            'oidc' => [
                'label' => trim((string) setting('sso_oidc_label', '')) ?: 'SSO',
                'kind' => 'oidc',
                // Endpoints come from the issuer's discovery document (see discovery()).
                'authorize' => '',
                'token' => '',
                'userinfo' => '',
                'issuers' => [],
                'scope' => 'openid email profile',
                'pkce' => true,
                'extra' => [],
                'console' => '',
            ],
        ];

        // The automated tests point every provider at a local stand-in (tests/fake-idp.php).
        if (defined('SSO_TEST_BASE') && SSO_TEST_BASE !== '') {
            foreach ($defs as $name => &$d) {
                if ($name === 'oidc') {
                    continue;
                }
                $base = rtrim(SSO_TEST_BASE, '/') . '/' . $name;
                $d['authorize'] = "$base/authorize";
                $d['token'] = "$base/token";
                if (isset($d['api'])) {
                    $d['api'] = "$base/api";
                }
                if (!empty($d['userinfo'])) {
                    $d['userinfo'] = "$base/userinfo";
                }
                if (isset($d['issuers'])) {
                    $d['issuers'] = $name === 'microsoft' ? ["$base/{tid}/v2.0"] : [$base];
                }
            }
            unset($d);
        }

        return $defs;
    }

    public static function names()
    {
        return array_keys(self::definitions());
    }

    public static function label($name)
    {
        return self::definitions()[$name]['label'] ?? ucfirst((string) $name);
    }

    // Set up (keys present), whether or not it is switched on.
    public static function configured($name)
    {
        if (!array_key_exists($name, self::definitions())) {
            return false;
        }
        $id = trim((string) setting("sso_{$name}_client_id", ''));
        if ($id === '') {
            return false;
        }
        if ($name === 'apple') {
            return trim((string) setting('sso_apple_team_id', '')) !== ''
                && trim((string) setting('sso_apple_key_id', '')) !== ''
                && trim((string) setting('sso_apple_private_key', '')) !== '';
        }
        if (trim((string) setting("sso_{$name}_client_secret", '')) === '') {
            return false;
        }
        if ($name === 'oidc') {
            return trim((string) setting('sso_oidc_issuer', '')) !== '';
        }
        return true;
    }

    public static function enabled($name)
    {
        return array_key_exists($name, self::definitions())
            && setting("sso_{$name}_enabled", '0') === '1'
            && self::configured($name);
    }

    // [name => label] of providers visitors can use right now, in display order.
    public static function enabledProviders()
    {
        $out = [];
        foreach (self::definitions() as $name => $d) {
            if (self::enabled($name)) {
                $out[$name] = $d['label'];
            }
        }
        return $out;
    }

    public static function callbackUrl($name)
    {
        return url("auth/$name/callback");
    }

    public static function microsoftTenant()
    {
        $t = trim((string) setting('sso_microsoft_tenant', 'common'));
        return preg_match('/^[A-Za-z0-9.-]{1,100}$/', $t) ? $t : 'common';
    }

    // ---- Starting a sign-in ------------------------------------------------------------------

    // Make the provider's sign-in address and remember what to check when the visitor comes back.
    // $flow: ['mode' => 'login'|'link', 'user_id' => for link, 'region' => sign-up region]
    public static function authorizeUrl($name, array $flow)
    {
        $d = self::resolved($name);
        $state = self::b64url(random_bytes(32));
        $nonce = self::b64url(random_bytes(32));
        $verifier = self::b64url(random_bytes(48));

        $pending = $_SESSION['sso_pending'] ?? [];
        foreach ($pending as $k => $f) {
            if (($f['at'] ?? 0) < time() - self::STATE_TTL) {
                unset($pending[$k]);
            }
        }
        while (count($pending) >= self::MAX_PENDING) {
            array_shift($pending);
        }
        $pending[$state] = $flow + ['provider' => $name, 'nonce' => $nonce, 'verifier' => $verifier, 'at' => time()];
        $_SESSION['sso_pending'] = $pending;

        $params = [
            'response_type' => 'code',
            'client_id' => trim((string) setting("sso_{$name}_client_id", '')),
            'redirect_uri' => self::callbackUrl($name),
            'scope' => $d['scope'],
            'state' => $state,
        ];
        if ($d['kind'] === 'oidc') {
            $params['nonce'] = $nonce;
        }
        if ($d['pkce']) {
            $params['code_challenge'] = self::b64url(hash('sha256', $verifier, true));
            $params['code_challenge_method'] = 'S256';
        }
        $params += $d['extra'];

        $sep = strpos($d['authorize'], '?') === false ? '?' : '&';
        return $d['authorize'] . $sep . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    // ---- Finishing a sign-in -----------------------------------------------------------------

    // Check the visitor's return and fetch who they are.
    // Returns ['flow' => the stored flow, 'profile' => ['subject','email','email_verified','name']].
    public static function complete($name, array $query)
    {
        $state = (string) ($query['state'] ?? '');
        $pending = $_SESSION['sso_pending'] ?? [];
        $flow = ($state !== '' && isset($pending[$state])) ? $pending[$state] : null;
        if ($flow !== null) {
            // A state works once.
            unset($pending[$state]);
            $_SESSION['sso_pending'] = $pending;
        }

        if ($flow === null || ($flow['provider'] ?? '') !== $name) {
            throw new SocialAuthException('That sign-in link has expired or was already used. Please try again.');
        }
        if (($flow['at'] ?? 0) < time() - self::STATE_TTL) {
            throw new SocialAuthException('The sign-in took too long. Please try again.');
        }

        $label = self::label($name);
        if (!empty($query['error'])) {
            $err = (string) $query['error'];
            if (in_array($err, ['access_denied', 'user_cancelled_authorize', 'user_cancelled_login', 'consent_required', 'login_required'], true)) {
                throw new SocialAuthException("Sign-in with $label was cancelled.");
            }
            throw new SocialAuthException("$label refused the sign-in ($err). Please try again or use another way to sign in.", in_array($err, ['invalid_client', 'unauthorized_client', 'invalid_request', 'invalid_scope', 'redirect_uri_mismatch'], true));
        }
        $code = (string) ($query['code'] ?? '');
        if ($code === '') {
            throw new SocialAuthException("$label didn't send a sign-in code back. Please try again.");
        }

        $d = self::resolved($name);
        $tokens = self::exchangeCode($name, $d, $code, $flow);

        switch ($d['kind']) {
            case 'github':
                $profile = self::githubProfile($d, $tokens);
                break;
            case 'facebook':
                $profile = self::facebookProfile($name, $d, $tokens);
                break;
            default:
                $profile = self::oidcProfile($name, $d, $tokens, $flow, $query);
        }

        $profile['subject'] = (string) $profile['subject'];
        if ($profile['subject'] === '') {
            throw new SocialAuthException("$label didn't say which account signed in.", true);
        }
        $profile['email'] = strtolower(trim((string) ($profile['email'] ?? '')));
        if ($profile['email'] !== '' && !filter_var($profile['email'], FILTER_VALIDATE_EMAIL)) {
            $profile['email'] = '';
        }
        $profile['email_verified'] = $profile['email'] !== '' && !empty($profile['email_verified']);
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($profile['name'] ?? '')));
        if ($name === '' && $profile['email'] !== '') {
            $name = explode('@', $profile['email'])[0];
        }
        $profile['name'] = mb_substr($name, 0, 100);

        return ['flow' => $flow, 'profile' => $profile];
    }

    // Provider definition with the custom OpenID Connect endpoints filled in from discovery.
    private static function resolved($name)
    {
        $defs = self::definitions();
        if (!isset($defs[$name])) {
            throw new SocialAuthException('Unknown sign-in provider.', true);
        }
        $d = $defs[$name];
        if ($name === 'oidc') {
            $doc = self::discovery();
            $d['authorize'] = $doc['authorization_endpoint'];
            $d['token'] = $doc['token_endpoint'];
            $d['userinfo'] = $doc['userinfo_endpoint'] ?? '';
            $d['issuers'] = [$doc['issuer']];
            $d['token_auth'] = $doc['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'];
            $methods = $doc['code_challenge_methods_supported'] ?? null;
            $d['pkce'] = !is_array($methods) || in_array('S256', $methods, true);
        }
        return $d;
    }

    private static function exchangeCode($name, array $d, $code, array $flow)
    {
        $label = $d['label'];
        $clientId = trim((string) setting("sso_{$name}_client_id", ''));
        $secret = $name === 'apple' ? self::appleClientSecret() : trim((string) setting("sso_{$name}_client_secret", ''));

        $fields = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::callbackUrl($name),
        ];
        if ($d['pkce']) {
            $fields['code_verifier'] = $flow['verifier'];
        }

        $headers = [];
        // Only custom OpenID Connect providers may insist on HTTP Basic client authentication.
        $basic = $name === 'oidc'
            && !in_array('client_secret_post', $d['token_auth'] ?? [], true)
            && in_array('client_secret_basic', $d['token_auth'] ?? ['client_secret_basic'], true);
        if ($basic) {
            $headers[] = 'Authorization: Basic ' . base64_encode(rawurlencode($clientId) . ':' . rawurlencode($secret));
        } else {
            $fields['client_id'] = $clientId;
            $fields['client_secret'] = $secret;
        }

        if ($d['kind'] === 'facebook') {
            [$status, $json] = self::http('GET', $d['token'] . '?' . http_build_query($fields), null, $headers);
        } else {
            [$status, $json] = self::http('POST', $d['token'], $fields, $headers);
        }

        if ($status !== 200 || !is_array($json) || (empty($json['access_token']) && empty($json['id_token']))) {
            $err = is_array($json) ? ($json['error_description'] ?? $json['error']['message'] ?? $json['error'] ?? '') : '';
            $err = is_string($err) ? mb_substr($err, 0, 200) : '';
            throw new SocialAuthException("$label didn't accept the sign-in" . ($err !== '' ? ": $err" : " (HTTP $status)") . '. Check the client ID, secret and callback URL in the settings.', true);
        }
        return $json;
    }

    private static function oidcProfile($name, array $d, array $tokens, array $flow, array $query)
    {
        $label = $d['label'];
        $clientId = trim((string) setting("sso_{$name}_client_id", ''));
        $claims = self::jwtClaims((string) ($tokens['id_token'] ?? ''));
        if ($claims === null) {
            throw new SocialAuthException("$label didn't send an ID token.", true);
        }

        // Issuer
        $iss = (string) ($claims['iss'] ?? '');
        $tid = (string) ($claims['tid'] ?? '');
        $issOk = false;
        foreach ($d['issuers'] as $allowed) {
            if (strpos($allowed, '{tid}') !== false) {
                if ($tid !== '' && preg_match('/^[A-Za-z0-9-]+$/', $tid) && $iss === str_replace('{tid}', $tid, $allowed)) {
                    $issOk = true;
                }
            } elseif ($iss === $allowed) {
                $issOk = true;
            }
        }
        if (!$issOk) {
            throw new SocialAuthException("The ID token from $label has an unexpected issuer.", true);
        }
        if ($name === 'microsoft') {
            $tenant = self::microsoftTenant();
            if (preg_match('/^[0-9a-f-]{36}$/i', $tenant) && strcasecmp($tenant, $tid) !== 0) {
                throw new SocialAuthException('That Microsoft account belongs to a different organization.');
            }
            if ($tenant === 'consumers' && $tid !== self::MS_CONSUMER_TENANT) {
                throw new SocialAuthException('Please use a personal Microsoft account.');
            }
            if ($tenant === 'organizations' && $tid === self::MS_CONSUMER_TENANT) {
                throw new SocialAuthException('Please use a work or school Microsoft account.');
            }
        }

        // Audience
        $aud = $claims['aud'] ?? null;
        $auds = is_array($aud) ? $aud : [$aud];
        if (!in_array($clientId, $auds, true) || (count($auds) > 1 && ($claims['azp'] ?? '') !== $clientId)) {
            throw new SocialAuthException("The ID token from $label was made for a different app.", true);
        }

        // Time (two minutes of clock difference allowed)
        $now = time();
        if (!isset($claims['exp']) || (int) $claims['exp'] < $now - 120) {
            throw new SocialAuthException("The ID token from $label has expired. Please try again.");
        }
        if (isset($claims['iat']) && (int) $claims['iat'] > $now + 600) {
            throw new SocialAuthException("The ID token from $label is dated in the future. Check this server's clock.", true);
        }

        // Nonce
        if (!isset($claims['nonce']) || !is_string($claims['nonce']) || !hash_equals($flow['nonce'], $claims['nonce'])) {
            throw new SocialAuthException("The sign-in with $label couldn't be confirmed. Please try again.");
        }

        $sub = (string) ($claims['sub'] ?? '');

        // Fill in a missing email or name from the userinfo endpoint (same subject only).
        if ((empty($claims['email']) || empty($claims['name'])) && !empty($d['userinfo']) && !empty($tokens['access_token'])) {
            [$status, $info] = self::http('GET', $d['userinfo'], null, ['Authorization: Bearer ' . $tokens['access_token']]);
            if ($status === 200 && is_array($info) && (string) ($info['sub'] ?? '') === $sub) {
                $claims += $info;
                foreach (['email', 'email_verified', 'name', 'given_name', 'family_name'] as $k) {
                    if (empty($claims[$k]) && !empty($info[$k])) {
                        $claims[$k] = $info[$k];
                    }
                }
            }
        }

        $email = (string) ($claims['email'] ?? '');
        $verified = self::truthy($claims['email_verified'] ?? false);
        if ($name === 'microsoft') {
            // Entra ID lets tenant admins set any address as a user's email, so only trust it for
            // personal accounts or when Microsoft says the domain owner verified it (xms_edov).
            $verified = $email !== '' && ($tid === self::MS_CONSUMER_TENANT || self::truthy($claims['xms_edov'] ?? false));
        } elseif ($name === 'oidc' && setting('sso_oidc_trust_email', '0') === '1') {
            $verified = $email !== '';
        }

        $fullName = (string) ($claims['name'] ?? '');
        if ($fullName === '') {
            $fullName = trim(($claims['given_name'] ?? '') . ' ' . ($claims['family_name'] ?? ''));
        }
        if ($name === 'apple' && $fullName === '' && !empty($query['user'])) {
            // Apple sends the name once, on the first sign-in, outside the token.
            $u = json_decode((string) $query['user'], true);
            if (is_array($u) && isset($u['name']) && is_array($u['name'])) {
                $fullName = trim(($u['name']['firstName'] ?? '') . ' ' . ($u['name']['lastName'] ?? ''));
            }
        }

        return ['subject' => $sub, 'email' => $email, 'email_verified' => $verified, 'name' => $fullName];
    }

    private static function githubProfile(array $d, array $tokens)
    {
        $auth = ['Authorization: Bearer ' . $tokens['access_token'], 'Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'];
        [$status, $user] = self::http('GET', $d['api'] . '/user', null, $auth);
        if ($status !== 200 || !is_array($user) || empty($user['id'])) {
            throw new SocialAuthException("Couldn't read your GitHub profile (HTTP $status). Please try again.", $status === 401);
        }
        $email = '';
        $verified = false;
        [$status, $emails] = self::http('GET', $d['api'] . '/user/emails', null, $auth);
        if ($status === 200 && is_array($emails)) {
            // The primary address if it is verified, else the first verified one.
            foreach ($emails as $e) {
                if (!empty($e['primary']) && !empty($e['verified']) && !empty($e['email'])) {
                    $email = $e['email'];
                    $verified = true;
                    break;
                }
            }
            if ($email === '') {
                foreach ($emails as $e) {
                    if (!empty($e['verified']) && !empty($e['email']) && !str_ends_with(strtolower($e['email']), '@users.noreply.github.com')) {
                        $email = $e['email'];
                        $verified = true;
                        break;
                    }
                }
            }
        }
        return [
            'subject' => (string) $user['id'],
            'email' => $email,
            'email_verified' => $verified,
            'name' => (string) (($user['name'] ?? '') ?: ($user['login'] ?? '')),
        ];
    }

    private static function facebookProfile($name, array $d, array $tokens)
    {
        $token = (string) $tokens['access_token'];
        $proof = hash_hmac('sha256', $token, trim((string) setting("sso_{$name}_client_secret", '')));
        [$status, $me] = self::http('GET', $d['api'] . '/me?' . http_build_query(['fields' => 'id,name,email', 'appsecret_proof' => $proof]), null, ['Authorization: Bearer ' . $token]);
        if ($status !== 200 || !is_array($me) || empty($me['id'])) {
            throw new SocialAuthException("Couldn't read your Facebook profile (HTTP $status). Please try again.");
        }
        // Facebook only returns an email address the person has confirmed.
        return [
            'subject' => (string) $me['id'],
            'email' => (string) ($me['email'] ?? ''),
            'email_verified' => !empty($me['email']),
            'name' => (string) ($me['name'] ?? ''),
        ];
    }

    // ---- Custom OpenID Connect provider ------------------------------------------------------

    // The issuer's discovery document, cached for a day.
    public static function discovery($force = false)
    {
        $issuer = rtrim(trim((string) setting('sso_oidc_issuer', '')), '/');
        if ($issuer === '') {
            throw new SocialAuthException('No issuer URL is set for the OpenID Connect provider.', true);
        }
        $parts = parse_url($issuer);
        $host = strtolower($parts['host'] ?? '');
        $scheme = strtolower($parts['scheme'] ?? '');
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if (!($scheme === 'https' || ($scheme === 'http' && $local)) || $host === '') {
            throw new SocialAuthException('The OpenID Connect issuer URL must start with https://.', true);
        }

        if (!$force) {
            $cached = json_decode((string) setting('sso_oidc_discovery', ''), true);
            if (is_array($cached) && ($cached['_issuer_url'] ?? '') === $issuer && ($cached['_fetched'] ?? 0) > time() - 86400) {
                return $cached;
            }
        }

        [$status, $doc] = self::http('GET', $issuer . '/.well-known/openid-configuration');
        if ($status !== 200 || !is_array($doc)) {
            throw new SocialAuthException("Couldn't load the OpenID Connect settings from $issuer/.well-known/openid-configuration (HTTP $status).", true);
        }
        foreach (['issuer', 'authorization_endpoint', 'token_endpoint'] as $k) {
            if (empty($doc[$k]) || !is_string($doc[$k])) {
                throw new SocialAuthException("The OpenID Connect settings from $issuer are missing \"$k\".", true);
            }
        }
        if (rtrim($doc['issuer'], '/') !== $issuer) {
            throw new SocialAuthException("The provider calls itself \"{$doc['issuer']}\", which doesn't match the issuer URL you entered.", true);
        }
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint'] as $k) {
            if (!empty($doc[$k])) {
                $ep = parse_url((string) $doc[$k]);
                $epScheme = strtolower($ep['scheme'] ?? '');
                if (!($epScheme === 'https' || ($epScheme === 'http' && $local))) {
                    throw new SocialAuthException("The provider's $k must use https://.", true);
                }
            }
        }

        $keep = array_intersect_key($doc, array_flip(['issuer', 'authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'token_endpoint_auth_methods_supported', 'code_challenge_methods_supported']));
        $keep['_issuer_url'] = $issuer;
        $keep['_fetched'] = time();
        try {
            setting_set('sso_oidc_discovery', json_encode($keep));
        } catch (Exception $e) {
        }
        return $keep;
    }

    // ---- Apple -------------------------------------------------------------------------------

    // Apple's client secret is a short-lived JWT signed (ES256) with the .p8 key from Apple.
    public static function appleClientSecret()
    {
        $pem = trim((string) setting('sso_apple_private_key', ''));
        $key = $pem !== '' ? @openssl_pkey_get_private($pem) : false;
        if (!$key) {
            throw new SocialAuthException('The Apple private key (.p8) in the settings could not be read. Paste the whole file, including the BEGIN and END lines.', true);
        }
        $now = time();
        $header = ['alg' => 'ES256', 'kid' => trim((string) setting('sso_apple_key_id', '')), 'typ' => 'JWT'];
        $claims = [
            'iss' => trim((string) setting('sso_apple_team_id', '')),
            'iat' => $now,
            'exp' => $now + 300,
            'aud' => 'https://appleid.apple.com',
            'sub' => trim((string) setting('sso_apple_client_id', '')),
        ];
        $input = self::b64url(json_encode($header)) . '.' . self::b64url(json_encode($claims));
        if (!openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new SocialAuthException('Signing the Apple client secret failed. Check that the key is an Apple Sign in with Apple key (.p8).', true);
        }
        return $input . '.' . self::b64url(self::ecdsaDerToRaw($der, 32));
    }

    // openssl gives an ECDSA signature as DER: SEQUENCE { INTEGER r, INTEGER s }. JWTs want r || s.
    private static function ecdsaDerToRaw($der, $size)
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7f;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            if (!isset($der[$pos]) || ord($der[$pos]) !== 0x02) {
                throw new SocialAuthException('Unexpected signature format from openssl.', true);
            }
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\x00");
            $pos += 2 + $len;
            $out .= str_pad($int, $size, "\x00", STR_PAD_LEFT);
        }
        return $out;
    }

    // ---- Small helpers -----------------------------------------------------------------------

    private static function jwtClaims($jwt)
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);
        return is_array($claims) ? $claims : null;
    }

    private static function truthy($v)
    {
        return $v === true || $v === 1 || $v === '1' || (is_string($v) && strtolower($v) === 'true');
    }

    public static function b64url($bytes)
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    // Returns [status, decoded JSON or null, raw body].
    private static function http($method, $url, $form = null, array $headers = [])
    {
        $agent = preg_replace('/[^A-Za-z0-9._-]/', '', (string) setting('app_name', 'LaunchX')) ?: 'LaunchX';
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'User-Agent: ' . $agent], $headers),
        ];
        if (defined('CURLPROTO_HTTPS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS | CURLPROTO_HTTP;
        }
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($form ?? [], '', '&');
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            $host = parse_url($url, PHP_URL_HOST);
            throw new SocialAuthException("Couldn't reach $host: $error", true);
        }
        return [$status, json_decode($body, true), $body];
    }
}
