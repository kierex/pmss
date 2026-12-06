# MSMS v6 — what changed

## Previously "still not done" — now done
| Item | What was done |
|---|---|
| Global search | Search box in the top bar on every page -> `search.php`. Searches tenants, stalls, rental bills (incl. bill #), payments (incl. reference no.), markets (managers) and administrators (Super Admin). Results are limited to the user's municipality. Each group links to its full list. |
| PDF report layout | `reports.php` -> **Download PDF** (A4, repeating header + column headings, zebra rows, wrapped cells, totals row, "Page X of Y"). Pure PHP (`includes/pdf.php`), no libraries. Print button + print stylesheet added; CSV now has a UTF-8 BOM and readable values. |
| Uploaded IDs reachable by URL | `uploads/` is now fully denied by `.htaccess` (and root rewrite rule). IDs/permits open only through `file.php`, which requires login, an active account and access to that tenant's municipality, and writes an audit-log entry. |
| Installer SMTP / reCAPTCHA | Installer now has optional SMTP + reCAPTCHA sections (secrets saved encrypted) and lets you set the Super Admin email/password. |
| `DB_PASS` change breaks secrets | Encryption key is now a random value in `config/app.key`, independent of `DB_PASS`. Old values still decrypt and are re-encrypted automatically on first use. |

## Added: change password / account management
* **My Account** (`profile.php`, top bar + sidebar + dashboard button): edit name/email, change password (current password required, strength meter, throttled).
* New accounts and installer default accounts must change their password at first sign-in.
* **Administrators page**: Edit user, Reset password (type one or auto-generate), Activate/Deactivate. Guards: you can't deactivate or re-role yourself, and the last active Super Admin can't be removed.
* One password rule everywhere: 8-72 chars, at least one letter and one number.

## Upgrading an existing install
Upload the files over the old ones. The database column `users.must_change_password` is added automatically on the next login. Nothing to re-enter in Settings.

## Notes
* `uploads/` protection relies on Apache `.htaccess` (InfinityFree uses Apache). On Nginx, add `location /uploads/ { deny all; }`.
* `config/app.key` is created on first use; make sure `config/` is writable once. If it can't be written, the system falls back to the old DB_PASS-derived key.
* Restoring a database backup on a different server also needs `config/app.key`, or re-enter the SMTP/reCAPTCHA secrets.
* `config/config.php` in the zip contains live database credentials. Consider changing that DB password in your hosting panel since the file has been shared.
