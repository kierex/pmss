# v10 — everything complete

## Markets & sections
* Edit a market: name, address, Active / Inactive.
* New Sections panel: rename or delete any section. Deleting a section keeps its stalls in the market (they are only un-assigned from the section).
* Delete market (guarded): only when no stall in it has an assignment or payment.

## Live activity (real time only)
* Audit Logs, Security Events and the Dashboard's Recent Activity show only events that happen after the page is opened. Older history is not listed on those pages. New rows appear within about 3 seconds.

## Delete rules
Every delete asks for confirmation and refuses when it would orphan payments or assignments.

## Installer removed (v11)
* The `install/` folder and `admin-credentials.php` (which held the default passwords) are removed.
* Your existing database and accounts are not affected.
* `database/schema.sql` is kept as the reference structure. To rebuild a database from scratch, import it in phpMyAdmin, then create a Super Administrator with an INSERT into `users` (role_id 1), as done earlier.
