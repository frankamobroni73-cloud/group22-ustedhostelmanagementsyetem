# USTED Hostel Management

The Software Engineering coursework package is indexed in [submission/README.md](submission/README.md).

A PHP 8.2 and MySQL/MariaDB application for a single-semester hostel allocation cycle. It runs directly in XAMPP without Composer or Node dependencies.

## Run locally

1. Start Apache and MySQL in XAMPP.
2. Open http://localhost/usted_hostel_mgt/.
3. On an existing installation, sign in with your existing accounts. Run `C:\xampp\php\php.exe migrate.php` to add the payment/refund tables. No reimport is required.
4. On a fresh installation only, run `C:\xampp\php\php.exe setup.php` in the project folder. It imports the schema and prints administrator/student demo accounts and a random initial password. Change both passwords under **My account**.

Configuration is in `config.php`, with environment overrides: `DB_HOST` (127.0.0.1), `DB_PORT` (3307 for this XAMPP installation), `DB_NAME` (hostel_db), `DB_USER` (root), and `DB_PASS` (empty locally). The setup script respects the same values, refuses a database containing tables, and is CLI-only. Back up an existing database before importing or changing its schema. Do not import the sample SQL over existing tables.

## Workflows

- Students register, sign in, browse/filter rooms, request a room, cancel an unpaid request, submit a payment reference after booking confirmation, and update their profile/password.
- Administrators add/edit hostels and rooms, confirm or cancel unpaid bookings, verify/reject payment references, and search the student directory.
- Pending and confirmed bookings reserve capacity. Each student can have one active booking. Transactions and row locks prevent concurrent requests exceeding capacity.
- Room prices cannot change after booking history exists. Capacity cannot be reduced below current occupancy. Occupied rooms cannot be placed in maintenance.
- Payments support Paystack hosted checkout and separate offline references. Online payments are verified server-side with Paystack; offline references still require administrator verification. See [PAYMENTS.md](PAYMENTS.md) for test-mode setup, callbacks, webhooks and recovery.
- Pending or verified payments block ordinary cancellation. Paystack full refunds require administrator approval. A completed refund cancels the booking and releases its space while retaining the original payment history.
- This version manages one allocation cycle. Semester rollover, partial payments/refunds and email delivery are not included. The original `paid_at` field records creation/submission time; gateway verification time is stored separately.

## Files

`bootstrap.php` shares sessions, authentication, CSRF checks and page templates. `workflows.php` contains transactional booking/payment rules. `rooms.php`, `bookings.php`, `payments.php`, `manage.php`, `users.php` and `profile.php` provide the application pages. Apache `.htaccess` files block direct access to SQL, configuration and test files. If hosted on another server, configure equivalent restrictions there.

## Verification

Run `C:\xampp\php\php.exe tests/run.php`. The suite starts a temporary PHP server on 127.0.0.1:18089, creates a uniquely named `hostel_test_*` database, exercises HTTP workflows, and removes that database afterward. The database user needs create/drop privileges for this test only. Existing application data is not modified.

`tests/browser.ps1` runs Chrome headlessly against the local application at 320, 390, 768 and 1366 pixels. With no arguments it checks login/registration. Supply `-Email` and `-Password` to check authenticated student or administrator pages. It verifies page overflow, duplicate IDs and label targets, and saves screenshots under `tests/artifacts/`. Close any previous test browser before running again.

For internet hosting, configure HTTPS, a dedicated database account, server-level request throttling and backups. The login attempt limit in this application applies to the current browser session; it is not a replacement for server-level abuse protection. Password recovery currently requires administrator assistance; no email service is configured.

If Windows blocks local scripts, run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tests\browser.ps1`. This override applies only to that process.
