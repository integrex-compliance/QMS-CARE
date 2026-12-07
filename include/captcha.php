<?php
/**
 * The captcha on the public pages.
 *
 * The captcha is off unless the .env file turns it on:
 *
 *   CAPTCHA_ENABLED=false   the captcha is not shown and is not checked
 *   CAPTCHA_ENABLED=true    the captcha is shown and is checked
 *
 * When it is off, nothing about the captcha is touched: no widget is drawn,
 * no request to Google is made and no form is held back. When it is on, a
 * request that cannot be checked is refused, so a captcha that is on never
 * lets a request through without a check.
 */
require_once __DIR__ . '/app_env.php';

if (!function_exists('captchaEnabled')) {
    /** Is the captcha on? It is off unless the .env file says otherwise. */
    function captchaEnabled(): bool {
        return appEnvBool('CAPTCHA_ENABLED', false);
    }

    /** The key the page shows to the browser. */
    function captchaSiteKey(): string {
        return (string)appEnv('CAPTCHA_SITE_KEY', '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI');
    }

    /** The key the server keeps to itself. */
    function captchaSecretKey(): string {
        return (string)appEnv('CAPTCHA_SECRET_KEY', '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe');
    }

    /**
     * Check the answer the browser sent.
     *
     * Returns true when the answer is good. A missing answer, a missing
     * secret or a check that could not be made all return false.
     */
    function captchaVerify(string $token): bool {
        $token = trim($token);
        if ($token === '') return false;
        $secret = captchaSecretKey();
        if ($secret === '') return false;
        $url = 'https://www.google.com/recaptcha/api/siteverify?secret=' . rawurlencode($secret)
            . '&response=' . rawurlencode($token);
        // A slow answer from Google must not hold the login up.
        $context = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) return false;
        $data = json_decode($body, true);
        return is_array($data) && !empty($data['success']);
    }
}
