# v17 — secure sign-in, floating assistant, OTP countdown

## Sign-in is now three steps (no direct password login)
1. **Username or email** + reCAPTCHA. A real 6-digit code is emailed.
2. **Enter the code.** A pie-chart countdown shows the time left. You can request a new code after a short wait. Wrong codes are counted.
3. **Enter the password.** Only reachable after step 2 is passed, and only for 5 minutes.

Email is sent through the SMTP settings in Administration > Settings. If a code cannot be sent, the sign-in page says so.

## Floating assistant (every signed-in page)
A round button in the bottom-right corner opens two options:
* **Chatbot:** explains how the system works (tenants, stalls, assignments, bills, payments, markets, reports, logs, backups, accounts, sign-in) and answers counts such as occupied stalls, revenue and overdue bills.
* **Voice command:** speak to open pages ("open payments"), go to forms ("add tenant"), sign out, or ask the same questions. Replies are spoken and written in the panel. Needs Chrome or Edge on HTTPS and microphone permission.

## OTP countdown
The password-reset code page shows the same pie-chart countdown.

## Files
* New: login-otp.php, login-password.php, includes/login-flow.php, includes/assistant.php, assets/js/assistant.js
* Changed: login.php (step 1 only), verify-otp.php, includes/footer.php, assets/css/style.css
