# Emvy Dormitory Reservation System

A small dormitory reservation site built with PHP 8, PDO and MariaDB. It runs from a local PHP server while MariaDB lives in a Linux virtual machine. Development is done in WSL.

## Features

- Browse the three rooms (101, 102 and 201), filter by type/capacity, and submit a reservation with date and capacity checks.
- Admin area with shared sidebar layout, real dashboard counts, room status editing, reservations and activity log tables.
- Admin approves or declines reservations; students can only see their own bookings.
- Public sign-up and sign-in, plus a profile page for editing account details and changing passwords.
- Booking requires a phone number and shows a simulated SMS confirmation (no external SMS service).
- Prepared statements, CSRF tokens and hashed passwords.

Room details such as prices, amenities and house rules are still marked `[TODO]` until the owner confirms them.

## Stack

- PHP 8 (no framework), PDO for database access
- MariaDB in a separate Linux VM
- Plain HTML/CSS with CSS variables; developed in WSL

## Setup (for a classmate)

1. Start the Linux VM and find its IP address with `ip a`.
2. On the VM, create the database and a user (type the password when prompted, do not paste it here):
   ```sql
   CREATE DATABASE dorm_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'dorm'@'%' IDENTIFIED BY 'choose-a-password';
   GRANT ALL PRIVILEGES ON dorm_db.* TO 'dorm'@'%';
   FLUSH PRIVILEGES;
   ```
3. Load the tables: `mysql -h <vm-ip> -u dorm -p dorm_db < schema.sql`
   - If you are upgrading an older database, take a backup first (see below), then apply `migrate-admin.sql` instead.
4. Copy `db.example.php` to `db.php` and fill in the VM IP, database name, user and password. `db.php` is in `.gitignore` — never commit it.
5. Create an admin account once from the terminal:
   ```bash
   php scripts/create-admin.php
   ```
   Enter `admin` (or a valid email) and a password of at least 8 characters. There is no default admin login. Delete the script after use.
6. Start PHP: `php -S localhost:8000`
7. Open `http://localhost:8000/index.php`. User login is at `/login.php`; admin login is at `/adminlogin.php`.

## Backups

Before any schema change or bulk edit, run this yourself and keep the file out of git (already ignored):

```bash
mysqldump -h <vm-ip> -u dorm -p dorm_db > backup-$(date +%F).sql
```

Restore with:

```bash
mysql -h <vm-ip> -u dorm -p dorm_db < backup-FILE.sql
```

## Folder structure

- `index.php`, `rooms.php`, `reserve.php`, `contact.php`, `login.php`, `register.php`, `profile.php`, `adminlogin.php` — public pages
- `admin/` — login plus admin pages (overview, pending, rooms, capacity, reservations, activity)
- `includes/` — auth helpers, icons and shared admin header/footer
- `images/` — `icons.svg` used by the admin pages; `Images/` — room photos
- `style.css` — public styling; `admin.css` — admin styling
- `db.php` — local PDO connection (not committed); `db.example.php` — template
- `schema.sql` — source of truth for tables; `migrate-admin.sql` — upgrade for older databases; `seed.sql` — made-up test data
- `scripts/create-admin.php` — one-time admin creation helper

## Tables

- `students` — student number, name and email
- `rooms` — room number, capacity, status and optional map coordinates
- `reservations` — student, room, dates, status, decision metadata
- `users` — login email (the username `admin` maps to `admin@dorm.local`), password hash and role (`student` or `admin`)
- `activity_log` — admin actions for the audit trail
