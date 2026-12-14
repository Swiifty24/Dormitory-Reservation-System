# Project rules (EMVY dorm reservation, PHP 8 + MariaDB)
- Plain PHP with PDO prepared statements and sessions. No frameworks. No new libraries unless a task names one.
- Never edit db.php. Never run DB commands. Schema changes go only in migrate-admin.sql (idempotent: CREATE TABLE IF NOT EXISTS, ADD COLUMN IF NOT EXISTS, INSERT IGNORE).
- Validate on both sides: keep client-side checks (HTML attributes, JS) for usability, but the server must re-validate every field and permission as if the client did nothing. Never trust posted values for price, totals, status, role, owner_id or user_id; read or compute them on the server. CSRF token on every POST, login/role/ownership checks at the top of every protected page and action, prepared statements, htmlspecialchars on all output, generic errors to users, details to error_log.
- UI: shared includes/header.php and includes/footer.php, style.css for public pages, admin.css for admin pages, custom icons from images/icons.svg via includes/icons.php, pastel pink/cream design, no emoji.
- Work small: read only the files the task needs, change only what the task asks, never rewrite working code.
- When done: list changed files, any command I must run, and 3 to 5 test steps. Then stop.

## Code conventions
- **Shared helpers** (`includes/`):
  - `h($value)` (`includes/header.php`): escapes HTML with `ENT_QUOTES` UTF-8.
  - `current_user()` (`includes/auth.php`): returns `['id', 'role']` from session or `null`.
  - `require_login()` (`includes/auth.php`): redirects guests to `/login.php?redirect=...` and exits.
  - `require_role(string $role)` (`includes/auth.php`): redirects guests (`/admin/login.php` for `'admin'`, else `/login.php`) or returns 403 on mismatch (no `require_admin()` exists).
  - `csrf_token()` / `csrf_verify(?string $token)` (`includes/auth.php`): creates session CSRF token and validates POST tokens with `hash_equals`.
  - `valid_login_identifier()` / `normalize_login_identifier()` (`includes/auth.php`): validates `'admin'`/`'test'`/email and maps short usernames to `@dorm.local`.
  - `icon(string $name, string $extra = '')` (`includes/icons.php`): outputs `<svg class="ic ..."><use href="/images/icons.svg#i-..."/></svg>`.
- **Page skeleton (include order)**:
  - Public page: optional `includes/auth.php` (`require_login()`) and `db.php` -> set `$pageTitle`, `$activeNav` -> `includes/header.php` -> body HTML -> `includes/footer.php`.
  - Admin page: set `$title`, `$active` -> `../includes/admin_header.php` (loads `auth.php`, `icons.php`, calls `require_role('admin')`, loads `../db.php`) -> body HTML -> `../includes/admin_footer.php`.
- **Tables & columns (status enums)**:
  - `users`: `id`, `student_id`, `full_name`, `email`, `phone`, `password_hash`, `role` (`student`|`user`|`admin`), `created_at`.
  - `students`: `id`, `student_no`, `full_name`, `email`, `created_at`.
  - `rooms`: `id`, `owner_id`, `room_no`, `title`, `description`, `other_amenities`, `capacity`, `price_per_month`, `address`, `status` (`available`|`full`|`maintenance`), `listing_status` (`pending`|`approved`|`declined`), `decline_reason`, `reviewed_by`, `reviewed_at`, `latitude`, `longitude`, `created_at`.
  - `reservations`: `id`, `student_id`, `user_id`, `room_id`, `check_in`, `check_out`, `beds`, `guest_phone`, `note`, `status` (`pending`|`approved`|`declined`|`cancelled`|`checked_in`|`completed`), `decline_reason`, `decided_by`, `decided_at`, `created_at`.
  - Supporting tables: `room_photos` (`id`, `room_id`, `file_path`, `sort_order`), `amenities` (`id`, `code`, `label`, `icon`), `room_amenities` (`room_id`, `amenity_id`), `nearby_places` (`id`, `room_id`, `name`, `category` ENUM `grocery`|`convenience`|`pharmacy`|`laundry`|`restaurant`|`school`|`transport`|`other`, `walk_minutes`), `activity_log` (`id`, `admin_id`, `action`, `target`, `created_at`).
- **Naming**: kebab-case files (`my-listings.php`, `migrate-admin.sql`, except `adminlogin.php` and `includes/admin_header.php`/`admin_footer.php`); kebab-case CSS classes (`.btn-soft`, `.badge-available`, `.b-pending`); `$camelCase` PHP variables; `snake_case` PHP functions and SQL columns.
- **CSS placement**: public pages load `/style.css` via `includes/header.php`; admin pages load `/style.css` then `/admin.css` via `includes/admin_header.php`.
- **Known gaps / TODOs**:
  - `includes/admin_header.php` links to `/admin/activity-log.php`, while `admin/` has `activity.php` and `log.php` instead.
  - `includes/auth.php` (`current_user()`) rejects `'user'` role even though `migrate-admin.sql` allows `ENUM('student','user','admin')`.
  - `admin/pending.php` outputs `admin_header.php` HTML before calling `header('Location: ...')` in POST `back_to()`, and redefines `h()`.
  - `room.php` renders `[TODO]` fallbacks and `<!-- TODO: render map pin here later -->`; `includes/footer.php` has a `TODO` on nearby-place names.
  - Flash session keys vary by area (`flash_msg`/`flash_err` in `admin/`, `listing_flash`, `booking_flash`, `profile_flash`) with no shared flash helper.

## Progress file

Read PROGRESS.md at the start of every task. At the end of every task, update it: move finished items to Done, add new open items, keep it under 80 lines.
