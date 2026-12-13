# Project rules (EMVY dorm reservation, PHP 8 + MariaDB)
- Plain PHP with PDO prepared statements and sessions. No frameworks. No new libraries unless a task names one.
- Never edit db.php. Never run DB commands. Schema changes go only in migrate-admin.sql (idempotent: CREATE TABLE IF NOT EXISTS, ADD COLUMN IF NOT EXISTS, INSERT IGNORE).
- Validate on both sides: keep client-side checks (HTML attributes, JS) for usability, but the server must re-validate every field and permission as if the client did nothing. Never trust posted values for price, totals, status, role, owner_id or user_id; read or compute them on the server. CSRF token on every POST, login/role/ownership checks at the top of every protected page and action, prepared statements, htmlspecialchars on all output, generic errors to users, details to error_log.
- UI: shared includes/header.php and includes/footer.php, style.css for public pages, admin.css for admin pages, custom icons from images/icons.svg via includes/icons.php, pastel pink/cream design, no emoji.
- Work small: read only the files the task needs, change only what the task asks, never rewrite working code.
- When done: list changed files, any command I must run, and 3 to 5 test steps. Then stop.
