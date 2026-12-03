# Paystack payments and refunds

The application defaults to **test mode**. No Paystack key is bundled, and no real money was moved during development.

## Configure the test integration

1. In your Paystack dashboard, select **Test mode** and obtain your **test secret key**.
2. Copy `payment.example.php` to `payment.local.php`. Set `secret_key` privately to your `sk_test_...` value, keep `mode` as `test`, and set `app_url` to the base URL without a trailing slash. Never paste the key into chat, commit it, or use a public key as the secret. Apache blocks these configuration files and git ignores `payment.local.php`.
3. Alternatively set `PAYSTACK_SECRET_KEY`, `PAYSTACK_MODE=test` and `APP_URL` in the PHP/Apache environment. The private local file takes precedence when present.
4. For an existing database run `C:\xampp\php\php.exe migrate.php` once. This migration is additive and repeatable; it preserves existing payments and bookings. It has already been run in this workspace. Fresh setup includes these tables automatically.
5. Confirm a student booking, sign in as that student and open **Payments > Continue to Paystack**. Complete a provider test transaction and return to the application. Do not use real payment credentials for a test transaction.

Hosted checkout offers payment channels available to your Paystack merchant account/currency. The app charges GHS in integer pesewas, verifies amount/currency/reference/customer/environment server-side, and never collects banking or card credentials. Pay with Transfer and Mobile Money availability is controlled by Paystack and the merchant account. See [payment channels](https://paystack.com/docs/payments/payment-channels/) and [test payments](https://paystack.com/docs/payments/test-payments/).

## Callback and webhook

- Callback: `APP_URL/payment_callback.php`.
- Configure the **test webhook URL** in Paystack as `APP_URL/paystack_webhook.php`.
- Paystack cannot call a localhost-only server. Use a publicly reachable HTTPS staging URL or a tunnel you control, and update `app_url` accordingly. No tunnel or public deployment has been created by this change.
- The callback checks the signed-in payment owner, then fetches transaction status directly from Paystack. The reference in a redirect never marks a payment successful by itself.
- Webhooks require the HMAC-SHA512 signature over the unmodified request body. Events are reconciled against Paystack's API and repeated notifications are idempotent. A temporary reconciliation error returns an error so Paystack can retry.
- Both callback and webhook use the same booking/payment locks. Existing offline payments remain manually verified; an administrator cannot manually mark an online payment as paid.

## Booking confirmation SMS

Students can save their mobile number during registration or in **My account**. The app sends a confirmation with the hall name and room number after Paystack verifies the payment or an administrator approves an offline payment. Existing successful payments are excluded.

1. On existing installations run `C:\xampp\php\php.exe migrate.php`.
2. Set `HUBTEL_SMS_CLIENT_ID`, `HUBTEL_SMS_CLIENT_SECRET` and `HUBTEL_SMS_SENDER_ID` in the PHP/Apache environment. Use Hubtel business SMS credentials and an approved sender ID. A verified Paystack test payment can send a real SMS when these credentials are configured. [Hubtel SMS setup](https://code.hubtel.com/docs/guides/sms)
3. Schedule `C:\xampp\php\php.exe send_booking_sms.php` periodically with the same environment variables. It processes pending confirmations, including bookings whose students added a phone number after paying.

Hubtel acceptance is recorded in `booking_confirmations`. If a request is rejected or its outcome is uncertain, check the provider before resetting it to pending. Uncertain requests and interrupted sends are held to avoid duplicate texts.

## Full refunds


1. From a verified online payment, the student or administrator submits a reason using **Request a full refund**.
2. In **Refunds**, an administrator adds a note and approves or rejects the request. Approval calls Paystack's refund API with the original transaction, full amount and a persistent unique refund reference.
3. Paystack may return pending/processing/needs-attention/failed before completion. The booking stays reserved while the result is pending, unknown or failed.
4. Only a provider-confirmed `processed` full refund cancels the booking and releases its room space. The original successful payment is retained as financial history; the dashboard subtracts completed refunds.
5. A timeout is recorded as **unknown**, not a failed refund. Check status first. Retrying approval uses the SAME provider refund reference, including after a process interruption, to prevent a second refund. Failed or needs-attention refunds must be resolved securely in the Paystack dashboard before checking status here.

There is one full-refund request per payment. Rejected requests are final in this interface. Partial refunds, arbitrary outbound bank transfers, chargeback/dispute management and automated refunds of payments made outside Paystack are not included. Offline refunds must be arranged separately with the administrator; the application does not claim to send them.

A provider-confirmed processed refund does not mean that the recipient's bank has already made the funds available. See [Paystack refunds](https://paystack.com/docs/payments/refunds/) for processing details and its [Refund API](https://paystack.com/docs/api/refund/) for reference-based idempotency.

## Recovery and reconciliation

Run `C:\xampp\php\php.exe reconcile_payments.php` periodically (for example using Windows Task Scheduler). It checks pending online payments and approved refunds with Paystack. It never creates a charge or sends a new refund. Current batches are limited to 100 payments and 100 refunds; larger deployments should add a rotating cursor and monitoring before relying on this as a background settlement service.

A checkout initialization timeout leaves a single pending payment with an unknown outcome. Do not create another payment or mark it failed without reconciliation. If a checkout link is available, the student can resume that same checkout. If it was lost before the provider response arrived, reconcile using the transaction reference and resolve it through the Paystack dashboard/support. An abandoned or failed verification does not automatically unlock a new charge, because the original hosted checkout may still be retried. This conservative behavior prevents duplicate charges.

## Verification

- `C:\xampp\php\php.exe tests/run.php`: HTTP integration tests using a temporary database.
- `C:\xampp\php\php.exe tests/gateway.php`: gateway and refund cases using simulated provider responses and a temporary database. No requests are sent to Paystack by this suite.
- `tests/browser.ps1`: responsive browser checks, including Payments and Refunds.

An actual Paystack end-to-end test remains dependent on your configured test key and a reachable callback/webhook URL. Verify a complete test checkout and refund in your merchant account before considering live use.

Live mode requires explicit `mode=live`, a matching `sk_live_...` key and an HTTPS application URL. Keep test/live transactions separate. This task prepares test integration; it does not configure a merchant account, deploy the site or authorize any live transfer/refund.
