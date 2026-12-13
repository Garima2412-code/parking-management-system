
CREATE DATABASE IF NOT EXISTS parking_management;
USE parking_management;

-- =====================================
-- 1. USERS TABLE (Member 2)
-- =====================================

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    role ENUM('Admin', 'User', 'Operator') DEFAULT 'User'
) ENGINE=InnoDB;


-- =====================================
-- 2. VEHICLES TABLE (Member 2)
-- =====================================

CREATE TABLE IF NOT EXISTS vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    vehicle_number VARCHAR(30) NOT NULL,
    vehicle_type VARCHAR(30) NOT NULL,
    model VARCHAR(100),

    INDEX idx_vehicle_user (user_id),

    CONSTRAINT fk_vehicle_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB;


-- =====================================
-- 3. PARKING SLOTS TABLE (Shared)
-- =====================================

CREATE TABLE IF NOT EXISTS parking_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slot_number VARCHAR(20) NOT NULL UNIQUE,
    vehicle_type VARCHAR(30) NOT NULL,
    location VARCHAR(150) NOT NULL,

    status ENUM(
        'Available',
        'Occupied',
        'Maintenance'
    ) DEFAULT 'Available',

    INDEX idx_slot_type_status (vehicle_type, status)
) ENGINE=InnoDB;


-- =====================================
-- 4. BOOKINGS TABLE (Member 3)
-- =====================================

CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    slot_id INT NOT NULL,
    booking_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,

    status ENUM(
        'Pending',
        'Confirmed',
        'Active',
        'Completed',
        'Cancelled'
    ) DEFAULT 'Pending',

    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,

    INDEX idx_booking_user (user_id),
    INDEX idx_booking_vehicle (vehicle_id),

    INDEX idx_booking_availability (
        slot_id,
        booking_date,
        status,
        start_time,
        end_time
    ),

    CONSTRAINT fk_booking_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_booking_vehicle
        FOREIGN KEY (vehicle_id)
        REFERENCES vehicles(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_booking_slot
        FOREIGN KEY (slot_id)
        REFERENCES parking_slots(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT chk_booking_time
        CHECK (end_time > start_time),

    CONSTRAINT chk_booking_amount
        CHECK (total_amount >= 0)
) ENGINE=InnoDB;


-- =====================================
-- 5. PAYMENTS TABLE (Member 3)
-- =====================================

CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,

    payment_method VARCHAR(50) NOT NULL,

    payment_status ENUM(
        'Pending',
        'Paid',
        'Failed',
        'Refunded'
    ) DEFAULT 'Pending',

    payment_date DATETIME NULL,

    INDEX idx_payment_booking (booking_id),

    CONSTRAINT fk_payment_booking
        FOREIGN KEY (booking_id)
        REFERENCES bookings(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT chk_payment_amount
        CHECK (amount >= 0)
) ENGINE=InnoDB;
