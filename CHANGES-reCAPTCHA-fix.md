# reCAPTCHA + installer fixes

## reCAPTCHA
* **Three states, decided in one place** (`recaptcha_status()` in `includes/functions.php`):
  * **off**: both keys blank or still the placeholders. Login works without the check.
  * **on**: both keys are real. Every login and password-reset request must pass.
  * **incomplete**: only one key is set, or the stored secret can't be decrypted. Sign-in is blocked with a clear message, instead of silently skipping the check or failing with a confusing error.
* **No more fake token.** Previously, if Google's script was blocked, the page sent the literal token `x`, which always failed on the server. Now the visitor sees "The security check could not load. Please turn off any ad or script blocker..." and can retry. The submit button is re-enabled, and there is a 15-second timeout.
* **Server verification**: uses cURL when available, falls back to `file_get_contents`. Google's `error-codes` are written to the PHP error log (e.g. `invalid-input-secret` means the secret key is wrong). The visitor sees a short, safe message.
* **Action and score checks** are unchanged in meaning. Tokens are cleared on back/forward navigation so an expired token is never reused.
* Login and forgot-password share the same helpers (`recaptcha_script_tag`, `recaptcha_token_field`, `recaptcha_guard_script`).

## Settings
* Saving is refused unless both keys are provided or both are cleared.
* A status line shows active / incomplete / off.
* Added the missing `.badge-danger` style.

## Installer
* All typed input is validated **before** the database is touched: Super Admin email and password, SMTP port, and the reCAPTCHA key pair.
* Previously, a rejected field found after the tables were created made a second run fail with "Schema import failed". Now the installer says that the database already has tables and asks you to tick "Reset database" or drop them.
* Typed values are kept when the form is redisplayed after an error.
* Warnings are shown on the error page as well as on success.

## Recovery if you get locked out
If the status is **incomplete** (for example after restoring a backup onto a server without `config/app.key`), sign-in is blocked for everyone. Fix it by putting both keys in `config/config.php` (`RECAPTCHA_SITE_KEY` and `RECAPTCHA_SECRET_KEY`), or set both to blank there to turn reCAPTCHA off. Then sign in and re-enter the keys in Settings.

## Google setup checklist
* Create a **reCAPTCHA v3** key pair at google.com/recaptcha/admin.
* Add the exact domain the site runs on (e.g. `yourname.infinityfreeapp.com` or your custom domain). A key for another domain produces "Invalid domain for site key" and every check fails.

## Design refresh (v8)
* Font: **Inter** (Google Fonts) with system fallbacks, loaded on every page.
* Buttons: one system with `.btn-primary`, `.btn-secondary`, `.btn-outline`, `.btn-ghost`, `.btn-danger`, `.btn-sm`, plus `.btn-lg`, `.btn-block`, `.btn-icon`. Hover, pressed and disabled states; keyboard focus ring.
* Links: consistent colour, underline on hover, visible focus ring.
* Forms: clearer focus state, bordered inputs, consistent spacing.
* Tables, cards, badges, alerts and the login card were restyled to match. Responsive layout improved for phones.
* reCAPTCHA: score rejections are now logged with the score and threshold.
