# System design and UML

The browser sends form submissions to PHP pages. Apache serves the application in XAMPP. `bootstrap.php` handles shared sessions, access checks, forms and page templates. `workflows.php` manages booking and offline payment rules. PDO connects to MariaDB/MySQL. `payment_gateway.php` wraps Paystack requests and reconciliation. `booking_sms.php` records confirmation delivery separately from booking and payment state.

## UML use-case view

```mermaid
flowchart LR
  student([Student])
  admin([Administrator])
  gateway([Paystack])
  sms([Hubtel])
  subgraph HostelHub
    account([Sign in and manage profile])
    browse([Browse rooms])
    reserve([Request or cancel an eligible booking])
    inventory([Manage hostel and room inventory])
    allocation([Review booking requests])
    payment([Complete hosted checkout])
    offline([Review offline references])
    notify([Send booking confirmation])
  end
  student --- account & browse & reserve & payment
  admin --- account & inventory & allocation & offline
  gateway --- payment
  sms --- notify
```

## UML domain class diagram

These domain classes represent database records. The PHP implementation uses pages and functions to operate on them.

```mermaid
classDiagram
  class User {
    user_id
    email
    role
  }
  class Hostel {
    hostel_id
    hostel_name
    location
  }
  class Room {
    room_id
    capacity
    status
  }
  class Booking {
    booking_id
    status
  }
  class Payment {
    payment_id
    amount
    payment_status
  }
  class GatewayTransaction
  class Refund
  class BookingConfirmation
  Hostel "1" --> "0..*" Room
  Room "1" --> "0..*" Booking
  User "1" --> "0..*" Booking
  Booking "1" --> "0..*" Payment
  Payment "1" --> "0..1" GatewayTransaction
  Payment "1" --> "0..1" Refund
  Booking "1" --> "0..1" BookingConfirmation
```

## UML sequence diagram

```mermaid
sequenceDiagram
    actor Student
    actor Admin
    participant App as HostelHub PHP
    participant DB as MariaDB
    participant Paystack
    Student->>App: Request room
    App->>DB: Lock student and room and check capacity
    alt A space is available and the student is eligible
        App->>DB: Insert pending booking and commit
        App-->>Student: Show pending booking
        Admin->>App: Confirm booking
        App->>DB: Store confirmed status
        Student->>App: Start checkout
        App->>Paystack: Initialize test transaction
        Paystack-->>App: Hosted checkout URL
        App-->>Student: Redirect to checkout
        Student->>Paystack: Complete test payment
        Paystack-->>App: Browser callback or signed webhook
        App->>Paystack: Verify transaction reference
        Paystack-->>App: Return payment details
        App->>DB: Record verified payment and queue confirmation
    else Booking cannot be accepted
        App-->>Student: Show reason
    end
```

Pending and confirmed bookings consume capacity. The request transaction locks the student and room records before calculating availability. The payment amount comes from the booked room price and is verified against Paystack's response. The callback and webhook share reconciliation so repeated delivery can be processed without recording success twice. The schema and additive migration are in the project root.
