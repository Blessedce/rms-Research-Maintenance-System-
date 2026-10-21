<?php
require_once __DIR__ . '/sis_auth_config.php';

class SisAuthService {
    private $url;
    private $clientId;
    private $clientSecret;
    private $timeout;

    public function __construct() {
        // Resolve delegated-auth settings once so each login attempt uses the same inputs.
        $this->url = RMS_SIS_AUTH_URL;
        $this->clientId = RMS_SIS_CLIENT_ID;
        $this->clientSecret = RMS_SIS_CLIENT_SECRET;
        $this->timeout = RMS_SIS_AUTH_TIMEOUT > 0 ? RMS_SIS_AUTH_TIMEOUT : 15;
    }

    /**
     * Authenticate a user against the SIS delegated auth endpoint.
     */
    public function authenticate($username, $password) {
        // Refuse to call SIS when the host secret is missing or the private config is unreadable.
        if (defined('RMS_SIS_CONFIG_ERROR') && RMS_SIS_CONFIG_ERROR !== '') {
            error_log('SIS auth configuration error: ' . RMS_SIS_CONFIG_ERROR);
            return [
                'success' => false,
                'message' => 'Login is temporarily unavailable. Please contact the administrator.'
            ];
        }

        if (!extension_loaded('curl')) {
            error_log('SIS auth configuration error: PHP cURL extension is not installed.');
            return [
                'success' => false,
                'message' => 'Login is temporarily unavailable. Please contact the administrator.'
            ];
        }

        if (empty($username) || empty($password)) {
            return [
                'success' => false,
                'message' => 'Username and password are required.'
            ];
        }

        $payload = json_encode([
            'username' => $username,
            'password' => $password
        ], JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            return [
                'success' => false,
                'message' => 'Unable to prepare the SIS authentication request.'
            ];
        }

        $ch = curl_init($this->url);
        if ($ch === false) {
            error_log('SIS auth request failed: unable to initialize cURL.');
            return [
                'success' => false,
                'message' => 'Unable to reach SIS authentication right now. Please try again later.'
            ];
        }

        // Send the delegated-auth credentials to SIS and let RMS handle only the returned identity.
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-Client-ID: ' . $this->clientId,
                'X-Client-Secret: ' . $this->clientSecret
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $responseBody = curl_exec($ch);

        if ($responseBody === false) {
            $curlError = curl_error($ch);
            curl_close($ch);

            error_log('SIS auth request failed: ' . $curlError);
            return [
                'success' => false,
                'message' => 'Unable to reach SIS authentication right now. Please try again later.'
            ];
        }

        $httpStatus = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            error_log('Unexpected SIS auth response (HTTP ' . $httpStatus . '): ' . $this->logSnippet($responseBody));
            return [
                'success' => false,
                'message' => 'SIS authentication returned an unexpected response.'
            ];
        }

        if ($httpStatus === 200 && ($decoded['status'] ?? null) === 'ok' && isset($decoded['user']) && is_array($decoded['user'])) {
            return [
                'success' => true,
                'user' => $decoded['user']
            ];
        }

        return $this->buildFailureResponse($httpStatus, $decoded);
    }

    /**
     * Translate SIS API failures into RMS-friendly messages.
     */
    private function buildFailureResponse($httpStatus, array $decoded) {
        $message = $this->extractErrorMessage($decoded);

        if ($httpStatus === 401) {
            return [
                'success' => false,
                'message' => $message ?: 'Invalid username or password.'
            ];
        }

        if ($httpStatus === 403) {
            return [
                'success' => false,
                'message' => $message ?: 'Your SIS account is not allowed to sign in to RMS.'
            ];
        }

        error_log('Unexpected SIS auth HTTP status ' . $httpStatus . ': ' . $this->logSnippet((string)json_encode($decoded)));
        return [
            'success' => false,
            'message' => $message ?: 'Unable to verify your credentials with SIS right now.'
        ];
    }

    /**
     * Short, single-line excerpt of a response body for logging (never the
     * full body, which may contain personal data or tokens).
     */
    private function logSnippet($body) {
        $flat = preg_replace('/[\r\n]+/', ' ', (string)$body);
        return function_exists('mb_substr') ? mb_substr($flat, 0, 200, 'UTF-8') : substr($flat, 0, 200);
    }

    /**
     * Pull a readable error string from the SIS API response.
     */
    private function extractErrorMessage(array $decoded) {
        foreach (['message', 'error', 'detail'] as $field) {
            if (!empty($decoded[$field]) && is_string($decoded[$field])) {
                return trim($decoded[$field]);
            }
        }

        return null;
    }
}
?>
