# Software requirements specification

**System** HostelHub, USTED Hostel Management System  
**Release scope** One semester, student and administrator accounts, test-mode checkout

Students need a single place to see hostel availability and track room requests. Hostel staff need an inventory and a record of each booking and payment. These problem statements describe the project rationale. Append actual interview notes or validation decisions when available.

| ID | Core feature | Requirements and acceptance criteria |
|---|---|---|
| FR-01 | Accounts | A student can register with a unique email and sign in to their dashboard. Registration assigns the student role. Users can update their profile and change their password after entering the current password. An administrator can search the student directory. |
| FR-02 | Room discovery | A signed-in user can filter rooms by hostel and view hall location, description, semester price, capacity, free spaces and availability status. |
| FR-03 | Booking | A student can request an available space and track the booking from pending to confirmed or cancelled. One active booking per student is allowed. Pending and confirmed requests both consume spaces. Students can cancel their own unpaid requests. An administrator confirms requests or cancels eligible unpaid bookings. |
| FR-04 | Payments and confirmations | A confirmed booking can use Paystack test checkout or submit an offline payment reference for staff review. A server-side check validates Paystack results. Pending or successful payments prevent ordinary cancellation. Verified payments queue an optional booking SMS. Administrators can review full online refund requests, and a processed full refund cancels the booking. |
| FR-05 | Hostel administration | An administrator can add or update hostels and rooms, review bookings and manage room availability. The application rejects capacity below current occupancy, maintenance for occupied rooms and price changes after booking history exists. |

## Quality and operating requirements

| ID | Requirement | Acceptance method |
|---|---|---|
| NFR-01 | Hash passwords and check session, role, ownership and CSRF tokens before protected operations. Use prepared statements for user data. | HTTP suite plus code review |
| NFR-02 | Preserve capacity under concurrent requests. Persist booking and payment state in the database. | Concurrent booking and payment verification tests |
| NFR-03 | Keep main screens usable from 320 px through desktop widths. | Responsive browser checks and student/admin walkthrough |
| NFR-04 | Provide setup, migration and test instructions for PHP 8.2 and MariaDB/MySQL on XAMPP. | Reproduce the README setup |
| NFR-05 | Measure typical room listing response on the demo machine. Proposed target is 95% within three seconds with 20 concurrent readers. | Load test on an agreed host |

## Scope decisions

One administrator role covers hostel staff and system administration. Registration uses email and password. The review flow confirms a booking before the student pays. The Bookings page tracks the allocation, and optional SMS supplies the hall and room after verified payment. Institution identity verification, separate per-hostel manager permissions, and printable booking passes appeared in earlier drafts as proposals. Team and lecturer review of these scope decisions is pending.
