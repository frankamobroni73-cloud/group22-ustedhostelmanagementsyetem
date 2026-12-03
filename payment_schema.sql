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

