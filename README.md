# ReturnPoint

ReturnPoint is a campus lost-and-found website built with PHP-rendered HTML, CSS, and MySQL/MariaDB. It gives students one found-items register, a private lost-item reporting form, an in-person claiming process, and a staff dashboard.

## Pages and roles

- **Public:** home, searchable found register, process and awards, and office contact form.
- **Student account:** registration, sign-in, password reset, private loss reports, claims, handoff tracking, notifications, and award certificates.
- **Staff account:** found-item management, handoff verification, report matching, claim decisions, user access, contact inbox, audit history, and CSV export.

The web document root must be the `public/` directory. The project root, database setup, configuration, and private image storage must stay outside the public web root.

## Local setup

Requirements: PHP 8.2 or later with `pdo_mysql`, `mbstring`, and `fileinfo`; MySQL or MariaDB; and a web server that runs PHP.

1. Copy `.env.example` to `.env`. Set the database username/password and create a long random `APP_KEY` (for example, generate one with `openssl rand -hex 32`). Keep `.env` private and out of version control.
2. In MariaDB/MySQL, create the app database and a dedicated account. Use a new password and put that same password in `.env` as `DB_PASSWORD`:

   ```sql
   CREATE DATABASE returnpoint CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'returnpoint'@'127.0.0.1' IDENTIFIED BY 'replace-with-a-long-unique-password';
   GRANT ALL PRIVILEGES ON returnpoint.* TO 'returnpoint'@'127.0.0.1';
   ```

   Then import `database/schema.sql` into that database. For example: `mariadb -h 127.0.0.1 -u returnpoint -p returnpoint < database/schema.sql`.
3. (Optional) Add the demonstration listings by importing `database/seed.sql` into the `returnpoint` database. Remove or replace these examples before using real campus data.
4. Create the first staff account interactively. This avoids putting an admin password in code or shell history:

   ```sh
   php bin/create-admin.php
   ```

5. Start the local PHP server from the project root:

   ```sh
   php -S 127.0.0.1:8000 -t public
   ```

6. Open `http://127.0.0.1:8000`. Students can create accounts from **Sign in → Create account**. Registration can only make student accounts; an administrator can change roles after signing in.

The `.env` file is loaded by the app. Its settings include:

- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`
- `APP_KEY`, `APP_ENV`, `APP_BASE_URL`, `APP_TIMEZONE`
- `OFFICE_LOCATION`, `OFFICE_HOURS`, `OFFICE_EMAIL`, `OFFICE_PHONE`
- `MAIL_FROM` for password-reset mail when the server has a working PHP mail transport

In local development without mail configured, password-reset links are written to `storage/reset-links.log`, outside the public web root. Configure real mail delivery before deploying for users.

## Return and claim process

1. A finder keeps the item safe, records its category, description, place, and date, then brings it to the Lost & Found Office.
2. Staff inspect the physical item and accept the pending handoff. Only then do they create its public listing; private details stay staff-only.
3. Owners search the register or file a private lost report. They can submit proof through a claim request, then visit the office with campus ID, the item reference, and suitable ownership evidence.
4. Staff verify the owner in person, approve or decline the claim, and record the item as returned.

Finders receive digital recognition only after staff verify a physical handoff: **Good Neighbor** after 1 verified return (10 points), **Campus Helper** after 3 (25 points), and **ReturnPoint Champion** after 5 (50 points). Awards appear in the account and can be printed as certificates. They have no cash value. These are example levels; the campus should approve the award policy before launch.

## Production notes

Configure Apache/Nginx to serve only `public/`, use HTTPS, set production database credentials and `APP_ENV=production`, make `storage/` writable by PHP but inaccessible from the web, and configure a real mail transport. Update the office contact details and award policy. Back up the database and private upload directory. The built-in PHP server is for local development only.

The public found register intentionally shows only open items. Lost reports, ownership proof, contact messages, and uploaded photos are private; photos are served through an authenticated route. Admin actions require an active admin role, use CSRF-protected forms, and are recorded in the activity log.
