# Test plan and results

**Run date** December 3, 2026  
**Environment** Windows, XAMPP PHP 8.2.12 and local MariaDB/MySQL. Automated suites create and remove uniquely named temporary databases.

| Case | Requirements | Method and expected result | Observed result |
|---|---|---|---|
| T01 | FR-01, FR-05, NFR-01 | Register and sign in as a student, sign in as administrator, update profile and try restricted operations. Roles and ownership must be enforced. | Pass in HTTP suite. |
| T02 | FR-02 | Select each hostel from the Rooms filter. Check that all returned cards belong to that hostel and display price, capacity and spaces. | Manual filter walkthrough pending. The HTTP suite reached Rooms successfully and exercised maintenance and capacity rules. |
| T03 | FR-03, NFR-02 | Reserve a room, confirm the request, cancel an eligible booking and send competing requests to the final space. Exactly one competing request should succeed. | Pass in HTTP suite. |
| T04 | FR-04 | Submit an offline reference, reject it, resubmit and approve it. The status and SMS queue must reflect the staff decision. | Pass in HTTP suite. |
| T05 | FR-04, NFR-02 | Simulate checkout, verify transaction details, repeat webhook delivery, simulate a refund and verify booking release only after provider confirmation. | Pass with simulated provider responses. |
| T06 | FR-04 | With configured Paystack test credentials, complete hosted checkout and confirm the app reports success. | Pending. Requires configured team test credentials and reachable hosting for webhook delivery. |
| T07 | NFR-03 | Run the responsive browser script at 320, 390, 768 and 1366 px. Check labels, repeated IDs and page width. | Blocked during this run by a Chrome DevTools WebSocket receive error. |
| T08 | NFR-04 | Run PHP syntax checks and follow local setup instructions. | All PHP files passed lint. Both suites used temporary schema imports. Fresh demo account setup was not run. |
| T09 | NFR-05 | Send 20 concurrent room listing requests, measure the 95th percentile and compare with the proposed three-second target. | Pending load measurement. |

## Reproduce the automated results

```powershell
& C:/xampp/php/php.exe tests/run.php
& C:/xampp/php/php.exe tests/gateway.php
```

- HTTP integration suite result was **58 passed**. The initial run encountered an unwritable XAMPP session folder. The test server now uses its own temporary directory and the rerun passed.
- Gateway suite result was **55 passed**. The suite simulated Paystack and SMS responses and moved no money.
- To reproduce T07, run the browser command in the project README. For a manual fallback, use browser responsive mode at the four viewport sizes and review the login, room, booking and management pages. Record browser, page, viewport and result for each check.
