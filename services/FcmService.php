<?php

class FcmService
{
    private $jsonPath;

    public function __construct($jsonPath)
    {
        $this->jsonPath = $jsonPath;
    }

    private function getAccessToken()
    {
        if (!file_exists($this->jsonPath)) return ['error' => 'Service account JSON file not found on server.'];

        $auth = json_decode(file_get_contents($this->jsonPath), true);
        if (!$auth) return ['error' => 'Invalid JSON format in service account file.'];
        if (!isset($auth['private_key']) || !isset($auth['client_email'])) {
            return ['error' => 'Service account JSON is missing required fields (private_key or client_email).'];
        }

        $header = json_encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $now = time();
        $payload = json_encode([
            'iss' => $auth['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'exp' => $now + 3600,
            'iat' => $now
        ]);

        $base64UrlHeader = $this->base64UrlEncode($header);
        $base64UrlPayload = $this->base64UrlEncode($payload);

        $signature = '';
        $success = openssl_sign($base64UrlHeader . "." . $base64UrlPayload, $signature, $auth['private_key'], 'SHA256');
        
        if (!$success) {
            return ['error' => 'OpenSSL failed to sign the JWT. Check if your private_key is valid.'];
        }

        $base64UrlSignature = $this->base64UrlEncode($signature);
        $jwt = $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt
        ]));

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($response, true);
        
        if ($httpCode !== 200) {
            $errorMsg = $data['error_description'] ?? ($data['error'] ?? 'Unknown OAuth2 error from Google');
            return ['error' => 'Google rejected credentials: ' . $errorMsg];
        }

        return ['token' => $data['access_token'] ?? null];
    }

    private function base64UrlEncode($data)
    {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
    }

    public function send($tokens, $title, $message, $link = null)
    {
        $authResponse = $this->getAccessToken();
        
        if (isset($authResponse['error'])) {
            error_log("FCM Auth Error: " . $authResponse['error']);
            return false;
        }

        $accessToken = $authResponse['token'] ?? null;
        if (!$accessToken) return false;

        $auth = json_decode(file_get_contents($this->jsonPath), true);
        $projectId = $auth['project_id'] ?? null;
        if (!$projectId) return false;
        
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        $results = [];
        foreach ($tokens as $token) {
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $title,
                        'body' => $message
                    ],
                    'webpush' => [
                        'notification' => [
                            'icon' => url(setting('pwa_icon_192', 'assets/icon_192.png')),
                        ],
                        'fcm_options' => [
                            'link' => $link ?: url('notifications')
                        ]
                    ]
                ]
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            $response = curl_exec($ch);
            $results[$token] = json_decode($response, true);
            curl_close($ch);
        }

        return $results;
    }
}
