# ReturnPoint

ReturnPoint keeps its visitor-facing website in HTML, CSS, and JavaScript. A small PHP API and MySQL database provide the secure staff sign-in and shared lost-and-found register, so an administrator can post an item once and visitors can see it on the website.

## Requirements

- PHP 8.1+ with `mysqli`, `mysqlnd`, and `openssl`.
- MySQL 8+ or a compatible MariaDB server.
- An HTTPS-enabled web host with Apache rewrite support for the included `.htaccess` rules. For Nginx, configure equivalent API routing and deny access to `config.local.php`, `database/`, and `setup/`.

## Server setup

1. Upload the project and configure the website document root to this project directory. Keep `.htaccess` enabled.
2. Create a MySQL database named `returnpoint` (or use the name provided by your host) and a database user with privileges only on that database. Select that database, then import `database/schema.sql` into it. With shell access, for example: `mysql -u YOUR_DB_USER -p YOUR_DB_NAME < database/schema.sql`. On cPanel, you can import the file into the selected database through phpMyAdmin.
3. Copy `config.local.example.php` to `config.local.php` on the server and set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and `SESSION_SECURE`. Keep `config.local.php` private and out of version control. Set `SESSION_SECURE` to `1` on the HTTPS website.
4. Run the one-time admin setup from the project directory on the server: `php setup/create-admin.php`. It asks for the admin email and password; use a unique password of at least 12 characters. There is no public admin registration.
5. Open the site at your HTTPS domain. Visitors use the `.html` pages; staff sign in at `admin-login.html`. Use the host's production PHP settings with error display disabled.

For local development, set `SESSION_SECURE` to `0`, then run `php -S 127.0.0.1:8000 router.php` and visit <http://127.0.0.1:8000>. Never use HTTP or the PHP development server for public production traffic.

## Pages

- `index.html` — home page and latest records.
- `found-items.html` — shared searchable register for found items and public lost-item notices.
- `report-lost.html` — student lost-item report form.
- `return-item.html` — found-item hand-in form.
- `how-it-works.html` — safe return steps, claims, holding-period guidance, and finder awards.
- `contact.html` — campus office details and contact form.
- `dashboard.html` — browser demo of a student's local form activity.
- `admin-login.html` and `admin.html` — server-authenticated administrator sign-in and register management.

## Admin and shared records

The admin can post found or lost records, edit and delete records, mark items returned, and export the register to CSV. Records are stored in MySQL and the public register reads the same server data. Passwords are stored as PHP `password_hash()` hashes. Admin sessions use HTTP-only, same-site cookies, rotate the session ID on sign-in, expire after inactivity, and require a CSRF token for changes. Sign-in attempts are rate-limited.

The public lost-report, claim, hand-in, and contact forms still demonstrate browser-local storage; they do not yet send those submissions to the server or notify the office. Do not put real personal or ownership details into those forms. The admin posting and shared public item register are server-backed.

## Return process and finder awards

Finders keep an item safe and bring it to the campus Lost & Found Office. Staff inspect and record it before publishing a public-safe listing. Owners search the register, then visit the office with campus ID and proof of ownership. Staff verify and record the return. The campus should publish its official holding period and office contacts before launch.

Example staff-verified digital recognition: Good Neighbor after 1 accepted hand-in (10 points), Campus Helper after 3 (25 points), and ReturnPoint Champion after 5 (50 points). Awards have no cash value and need campus approval. The current award progress form remains a browser demo and is not linked to the administrator's records.
