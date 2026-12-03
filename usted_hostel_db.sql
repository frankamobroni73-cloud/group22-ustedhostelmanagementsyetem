-- Create the database (import once for a new installation).
CREATE DATABASE IF NOT EXISTS hostel_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hostel_db;

-- Users Table 
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    mobile_number VARCHAR(15) NULL,
    password VARCHAR(255) NOT NULL, -- Stored as a secure password hash
    role ENUM('student', 'admin') DEFAULT 'student',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE hostels (
    hostel_id INT AUTO_INCREMENT PRIMARY KEY,
    hostel_name VARCHAR(100) NOT NULL,
    location VARCHAR(150) NOT NULL,
    total_rooms INT NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE rooms (
    room_id INT AUTO_INCREMENT PRIMARY KEY,
    hostel_id INT NOT NULL,
    room_number VARCHAR(20) NOT NULL,
    capacity INT DEFAULT 4, -- e.g., 4-in-a-room
    price_per_semester DECIMAL(10, 2) NOT NULL,
    status ENUM('available', 'full', 'maintenance') DEFAULT 'available',
    FOREIGN KEY (hostel_id) REFERENCES hostels(hostel_id) ON DELETE CASCADE
);

CREATE TABLE bookings (
    booking_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    room_id INT NOT NULL,
    booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'pending',
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms(room_id) ON DELETE CASCADE
);


CREATE TABLE payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    payment_method VARCHAR(50) DEFAULT 'Mobile Money / Sandbox',
    transaction_reference VARCHAR(100) UNIQUE NOT NULL,
    payment_status ENUM('success', 'failed', 'pending') DEFAULT 'pending',
    paid_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE
);


-- Accounts are created securely by the command-line setup.php script.

INSERT INTO hostels (hostel_name, location, total_rooms, description) 
VALUES ('Autonomy Hall', 'Main Campus South', 40, 'Spacious hall with reliable water supply and study areas.'),
('Atwima Hall', 'Main Campus Gate', 30, 'Spacious hall with reliable water supply and study areas.'),
('Opoku Ware II Hall', 'Main Campus Gate', 50, 'Spacious hall with reliable water supply and study areas.'),
('Villa Hall', 'Apatrapa', 20, 'Spacious hall with reliable water supply and study areas.');


INSERT INTO rooms (hostel_id, room_number, capacity, price_per_semester, status)
 VALUES (1, 'OP-001', 4, 1200.00, 'available'),
(1, 'AU-002', 2, 1500.00, 'available'),
(2, 'AT-003', 3, 1400.00, 'available'),
(2, 'VI-009', 4, 1150.00, 'available');


-- Online payments and full refunds.
-- Additive, repeatable migration. Original payments and bookings are preserved.
CREATE TABLE IF NOT EXISTS gateway_transactions (
    payment_id INT PRIMARY KEY,
    amount_minor BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'GHS',
    mode VARCHAR(10) NOT NULL,
    customer_email VARCHAR(100) NOT NULL,
    checkout_url VARCHAR(500) NULL,
    provider_id VARCHAR(80) UNIQUE NULL,
    state VARCHAR(30) NOT NULL DEFAULT 'initializing',
    verified_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Refunds are full refunds; no room is released until the provider confirms completion.
CREATE TABLE IF NOT EXISTS refunds (
    refund_id INT AUTO_INCREMENT PRIMARY KEY,
    payment_id INT NOT NULL UNIQUE,
    reference VARCHAR(64) NOT NULL UNIQUE,
    amount_minor BIGINT UNSIGNED NOT NULL,
    requested_by INT NOT NULL,
    approved_by INT NULL,
    reason VARCHAR(1000) NOT NULL,
    admin_note VARCHAR(1000) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'requested',
    provider_refund_id VARCHAR(80) UNIQUE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE RESTRICT,
    FOREIGN KEY (requested_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    FOREIGN KEY (approved_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_events (
    event_key VARCHAR(128) PRIMARY KEY,
    payment_id INT NULL,
    event_type VARCHAR(80) NOT NULL,
    actor_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_confirmations (
    booking_id INT PRIMARY KEY,
    message VARCHAR(255) NOT NULL,
    status ENUM('pending','sending','accepted','rejected','unknown') NOT NULL DEFAULT 'pending',
    provider_message_id VARCHAR(80) NULL,
    INDEX (status),
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE
) ENGINE=InnoDB;

