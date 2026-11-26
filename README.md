# EVRMS – Extension Volunteer Registration and Management System (PHP 8 + MySQL)

## Setup (XAMPP)
1. Start **MySQL** in the XAMPP Control Panel.
2. Import the schema: open phpMyAdmin → Import → `database/schema.sql` (or `C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql`).
3. Check DB credentials in `config/config.php` (XAMPP default: user `root`, empty password).
4. Create the first admin account:
   `php scripts/create_admin.php coordinator@example.edu coordinator "Full Name"`
   (use `personnel` for Extension Office Personnel).
5. Run the site (document root must be `public/`):
   `php -S localhost:8000 -t public`  → open http://localhost:8000

## Implemented (Stages 1–3 partial)
- Public: Home, About, Registration, Login/Logout
- Security: password hashing, CSRF, prepared statements, session timeout, login lockout (5 fails), RBAC, audit log, self-approval block
- Volunteer: registration (account + profile + skills), dashboard with status, profile edit, correction/resubmit
- Admin: dashboard, registration review (accept/reject/correction/inactive, remarks, history), directory with filters/sort/paging, volunteer details, skill verification

## Not yet built (next stages)
Training records + file uploads, activities, assignments, attendance, progress, certificates, announcements, reports/export, account management UI, storage monitor.

## Notes
- `personnel_can_decide` in `config/config.php` = false (only Coordinator accepts/rejects) – pending confirmation.
- Seeded CCMS programs are placeholders – edit them to the official list.
- Set `debug` to `false` and use HTTPS in production.
