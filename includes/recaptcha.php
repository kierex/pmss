<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Google reCAPTCHA v3 helpers.
 *
 * Keys come from Settings, falling back to config/config.php.
 * See recaptcha_status() in functions.php for the off / on / incomplete rules.
 */

/** True when the reCAPTCHA check must run (both keys are real). */
function recaptcha_enabled(): bool {
    return recaptcha_status()['state'] === 'on';
}

/** Google's script tag for pages that need a token. Empty string when reCAPTCHA is not on. */
function recaptcha_script_tag(): string {
    if (!recaptcha_enabled()) return '';
    return '<script src="https://www.google.com/recaptcha/api.js?render=' . e(recaptcha_status()['site']) . '"></script>';
}

/** Hidden field that carries the token to the server (only when reCAPTCHA is on). */
function recaptcha_token_field(string $id = 'recaptcha_token'): string {
    if (!recaptcha_enabled()) return '';
    return '<input type="hidden" name="recaptcha_token" id="' . e($id) . '">';
}

/** Message box the guard script uses to explain a failed check to the visitor. */
function recaptcha_message_box(string $id = 'rcError'): string {
    return '<div id="' . e($id) . '" class="alert alert-danger" style="display:none" role="alert"></div>';
}

/**
 * Inline script that asks Google for a token on submit and puts it in the hidden field.
 * It never submits a fake token: if Google's script is blocked or times out, the visitor
 * sees a clear message and can retry, instead of a confusing "verification failed".
 */
function recaptcha_guard_script(string $formId, string $tokenId, string $action, string $boxId = 'rcError'): string {
    if (!recaptcha_enabled()) return '';
    $cfg = json_encode([
        'form'   => $formId,
        'token'  => $tokenId,
        'box'    => $boxId,
        'site'   => recaptcha_status()['site'],
        'action' => $action,
        'msgBlocked' => 'The security check could not load. Please turn off any ad or script blocker for this site, reload the page and try again.',
        'msgFailed'  => 'The security check did not finish. Please try again.',
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    return <<<HTML
<script>
(function () {
  var cfg = {$cfg};
  var form = document.getElementById(cfg.form);
  var tok  = document.getElementById(cfg.token);
  var box  = document.getElementById(cfg.box);
  if (!form || !tok) return;

  function showError(msg) {
    if (box) { box.textContent = msg; box.style.display = 'block'; }
    var btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn) btn.disabled = false;
  }

  form.addEventListener('submit', function (e) {
    if (tok.value) return;                      // token already attached: let the submit through
    e.preventDefault();
    if (box) box.style.display = 'none';
    if (!window.grecaptcha || typeof grecaptcha.execute !== 'function') {
      showError(cfg.msgBlocked);
      return;
    }
    var btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn) btn.disabled = true;
    var timer = setTimeout(function () { showError(cfg.msgFailed); }, 15000);
    grecaptcha.ready(function () {
      grecaptcha.execute(cfg.site, { action: cfg.action }).then(function (t) {
        clearTimeout(timer);
        tok.value = t;
        form.submit();
      }).catch(function () {
        clearTimeout(timer);
        showError(cfg.msgFailed);
      });
    });
  });

  // Back/forward cache can restore an old token that has already expired (tokens last about 2 minutes).
  window.addEventListener('pageshow', function () { tok.value = ''; });
})();
</script>
HTML;
}

/**
 * Verify a reCAPTCHA v3 token on the server.
 *
 * Returns ['success' => bool, 'score' => ?float, 'skipped' => bool, 'message' => string]
 * 'message' is safe to show to the visitor. Details go to the PHP error log for the administrator.
 */
function verify_recaptcha(string $token, string $action, ?float $threshold = null): array {
    $generic = 'Security verification failed. Please try again.';
    $st = recaptcha_status();

    if ($st['state'] === 'off') {
        return ['success' => true, 'score' => null, 'skipped' => true];
    }
    if ($st['state'] === 'incomplete') {
        error_log('reCAPTCHA is only partly configured: both the site key and the secret key are needed (Settings > Google reCAPTCHA v3).');
        return ['success' => false, 'message' => 'Sign-in is temporarily unavailable. Please contact the administrator.'];
    }
    if ($token === '') {
        return ['success' => false, 'message' => $generic];
    }

    $threshold = $threshold ?? recaptcha_threshold();
    $body = http_build_query([
        'secret'   => $st['secret'],
        'response' => $token,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);

    $raw = recaptcha_http_post('https://www.google.com/recaptcha/api/siteverify', $body);
    if ($raw === null) {
        error_log('reCAPTCHA: could not reach siteverify (check outbound HTTPS / cURL / allow_url_fopen on the host).');
        return ['success' => false, 'message' => 'Could not reach the security service. Please try again in a moment.'];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        error_log('reCAPTCHA: unexpected response from siteverify.');
        return ['success' => false, 'message' => $generic];
    }
    if (empty($data['success'])) {
        $codes = isset($data['error-codes']) && is_array($data['error-codes']) ? implode(', ', $data['error-codes']) : 'none';
        error_log('reCAPTCHA rejected the token (error codes: ' . $codes . '). invalid-input-secret / missing-input-secret mean the secret key is wrong; invalid-input-response or timeout-or-duplicate are normal for a stale token.');
        return ['success' => false, 'message' => $generic];
    }
    if (isset($data['action']) && $data['action'] !== $action) {
        error_log('reCAPTCHA action mismatch: expected ' . $action . ', got ' . $data['action']);
        return ['success' => false, 'message' => $generic];
    }
    if (isset($data['score']) && (float)$data['score'] < $threshold) {
        error_log('reCAPTCHA score too low: ' . $data['score'] . ' < threshold ' . $threshold . ' (lower the threshold in Settings, or check for VPN / strict browser privacy).');
        return ['success' => false, 'score' => (float)$data['score'], 'message' => $generic];
    }
    return ['success' => true, 'score' => isset($data['score']) ? (float)$data['score'] : null];
}

/** POST to a URL with cURL when available, otherwise file_get_contents. Returns null on failure. */
function recaptcha_http_post(string $url, string $body): ?string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        if (is_string($res) && $res !== '') return $res;
    }
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 10,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        if (is_string($res) && $res !== '') return $res;
    }
    return null;
}
