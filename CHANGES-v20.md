# v20 — centred floating chatbot button, sign-in checks, no more stale CSS

## Floating assistant
* One round, icon-only button (chat-bubble icon, turns into an X when open) floats at the **bottom-centre of the page content** on every signed-in page. It stays in place while scrolling.
* Tap it: the **Chatbot / Voice command** menu opens directly above it, and the chat panel opens above it, centred on the button.
* On phones it is centred on the screen and the panel fills the width.
* Hidden when printing. The footer has extra space so the button never covers page text.

## Sign-in: code first, then password (checked)
* A session can only be created by `login_complete()`, which is reachable only from the password step, which is reachable only after a correct emailed code in the same session. There is no other way to sign in.
* Every sign-in needs a new code (codes are hashed, one-time, expire, and wrong guesses are counted). After logout or timeout you must start again from step 1.
* Fixed: if the email could not be sent, the unsent code is now removed, so a failed send no longer blocks the next try with "please wait".
* Fixed: when SMTP is not set up yet, the sign-in page now says what to do (enter the Gmail App Password in config.php) instead of pointing to Settings, which cannot be opened before signing in.
* Step 1 now shows "Step 1 of 3" like steps 2 and 3.

## Stale files
* All CSS/JS links now carry a version based on the file's modified time (`asset_url()`), so a browser can no longer keep showing an old stylesheet after you upload a new version.

## Files
Changed: assets/css/style.css, includes/assistant.php, includes/functions.php, includes/login-flow.php, includes/header.php, includes/footer.php, login.php, login-otp.php, login-password.php, verify-otp.php, forgot-password.php, reset-password.php, public-market.php, voice-assistant.php. JavaScript behaviour is unchanged.
