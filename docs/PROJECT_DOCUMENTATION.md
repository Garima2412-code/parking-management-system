# ParkSmart — Parking Management System Documentation

---

## 1. Abstract

**ParkSmart** is a full-stack, role-based web application designed to automate and streamline urban parking operations. Built on the **HTML5, CSS3, Bootstrap 5, JavaScript, Core PHP, and MySQL (InnoDB)** stack using **XAMPP**, the system unifies four collaborative modules covering Administration, Driver Self-Service, Slot Discovery & Digital Payment, and Operator Gate Control alongside a Public Website and Common UI framework.

Drivers can register accounts, manage multiple vehicles, search real-time slot availability by date and hourly schedule (`08:00` to `21:00`), make conflict-free reservations guarded by row-level database locks (`FOR UPDATE`), and complete cashless payments. Gate operators manage the operational lifecycle (`Pending -> Confirmed -> Active -> Completed`) while automatically synchronizing physical slot availability (`Available`, `Occupied`, `Maintenance`) inside atomic database transactions. Administrators oversee slot inventory, registered users, vehicle records, bookings, and paid revenue from a centralized dashboard.

---

## 2. Introduction

Growing vehicle density in commercial complexes, campuses, and residential hubs creates severe congestion at parking entrances and exits. Traditional parking facilities rely on manual entry logs or disconnected spreadsheets, leading to double-bookings, inaccurate occupancy reporting, long gate queues, and revenue leakage.

**ParkSmart** addresses these challenges by offering a unified web platform with dedicated portals for four distinct user roles:

- **Guest:** Explores facility information, live parking availability from the database, hourly tariffs, and submits validated inquiries.
- **User (Driver):** Registers and logs in securely, manages personal vehicles, searches time-bound parking slots, books without overlap, completes digital payments, and tracks/cancels reservations.
- **Operator:** Monitors daily gate traffic, confirms reservations, marks vehicle arrivals (`Occupied`) and departures (`Available`), respects `Maintenance` slots, and manages operator credentials.
- **Admin:** Configures parking slots, views all users and vehicles, audits all bookings, and tracks successful payment revenue.

---

## 3. Problem Statement

Conventional parking lots suffer from the following operational gaps:

1. **Lack of Advance Visibility:** Drivers cannot verify bay availability before arriving at the facility.
2. **Double-Booking & Time Conflicts:** Without server-side transactional schedule checks, multiple drivers can reserve the same parking slot for overlapping hours.
3. **Disconnected Gate Verification:** Manual check-ins fail to synchronize booking progress (`Pending -> Confirmed -> Active -> Completed`) with physical bay status (`Available` vs `Occupied`).
4. **Unsafe Slot Release:** Ad-hoc manual updates risk releasing bays currently marked under `Maintenance` or still occupied by another active vehicle.
5. **Inconsistent Security & Validation:** Weak session handling, raw SQL queries, missing CSRF checks, and plaintext passwords expose parking systems to unauthorized access.

---

## 4. Objectives

1. **Unified Shared UI:** Deliver a responsive Bootstrap 5 interface (`includes/header.php`, `includes/footer.php`, `assets/css/style.css`, `assets/js/validation.js`) with role-based navigation for Guest, User, Operator, and Admin.
2. **Public Information Portal:** Provide an informative homepage (`index.php`) displaying real-time slot counts from MySQL, an overview page (`about.php`), and a validated contact form (`contact.php`).
3. **Overlap-Safe Booking & Payment:** Support time-slot search, hourly tariff calculation, and transactional double-booking prevention.
4. **Transactional Operator Gate Control:** Enforce strict workflow transitions (`Pending -> Confirmed -> Active -> Completed`) using MySQL InnoDB transactions (`FOR UPDATE`) while protecting `Maintenance` slots.
5. **Role-Based Security:** Enforce `requireRole()` access control, prepared statements, HTML output escaping (`e()`), CSRF tokens, and `password_hash()` / `password_verify()` authentication.

---

## 5. Scope

### In-Scope Features
- Public website (`index.php`, `about.php`, `contact.php`) with live database availability metrics.
- Role-based authentication and session management (`auth/login.php`, `auth/register.php`, `auth/logout.php`, `includes/auth_check.php`).
- User vehicle management, slot search (`08:00`–`21:00` hourly slots), overlap-checked booking, digital payment checkout, and booking cancellation.
- Operator dashboard KPIs, searchable/filterable/paginated booking management, atomic status transitions, and operator profile/password management.
- Admin dashboard, slot CRUD (`Available`, `Occupied`, `Maintenance`), user/vehicle directory, booking audit, and revenue reporting.
- Client-side JavaScript validation and server-side PHP validation across all forms.

### Out-of-Scope (Future Extensions)
- Automated ANPR camera/IoT barrier hardware integration.
- Live external payment gateway webhooks (current checkout records simulated digital payment modes).
- Automated SMS/email push notifications.

---

## 6. Existing and Proposed System

| Aspect | Existing Manual / Legacy System | Proposed ParkSmart System |
| :--- | :--- | :--- |
| **Slot Discovery** | Drivers cruise lanes searching for empty bays | Real-time web search by date, time, zone, and vehicle type |
| **Reservation Control** | Verbal or paper bookings prone to conflicts | Transactional `FOR UPDATE` overlap prevention |
| **Gate Operations** | Manual entry registers | Strict state machine (`Pending -> Confirmed -> Active -> Completed`) |
| **Bay Status Sync** | Delayed or inaccurate manual counts | Automatic `Available <-> Occupied` sync; `Maintenance` lock preserved |
| **Billing & Audit** | Handwritten receipts; manual reconciliation | Automated server-side pricing & itemized `payments` audit trail |
| **Security** | Physical/shared logs with no access control | RBAC (`Admin`, `Operator`, `User`), CSRF tokens, bcrypt hashing |

---

## 7. Software and Hardware Requirements

### Software Requirements
- **Operating System:** Windows 10 / 11 (or Linux / macOS)
- **Web Server:** Apache HTTP Server (via XAMPP)
- **Backend Language:** Core PHP 8.x (`mysqli`, `session`, `dom`, `openssl`, `mbstring`)
- **Database:** MySQL / MariaDB (InnoDB storage engine)
- **Frontend Technologies:** HTML5, CSS3, Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Vanilla JavaScript (ES6)
- **Browser:** Google Chrome, Microsoft Edge, or Mozilla Firefox

### Hardware Requirements (Minimum)
- **Processor:** Dual-Core 2.0 GHz or higher (Intel Core i3 / AMD Ryzen 3+)
- **RAM:** 4 GB minimum (8 GB recommended)
- **Storage:** 500 MB free disk space for XAMPP stack, source code, and database
- **Display:** 1280 x 720 resolution or higher

---

## 8. System Architecture

ParkSmart follows a clean **Three-Tier Web Architecture**:

1. **Presentation Layer:** Responsive Bootstrap 5 views rendered via `includes/header.php` and `includes/footer.php`, styled by `assets/css/style.css`, and validated client-side by `assets/js/validation.js`.
2. **Application Layer:** Core PHP 8 scripts organized by domain (`auth/`, `user/`, `operator/`, `admin/`, and public root pages) backed by shared libraries `includes/auth_check.php` and `includes/booking_helpers.php`.
3. **Data Layer:** MariaDB/MySQL `parking_management` database using InnoDB foreign keys, check constraints, composite availability indexes, and row-level locking (`SELECT ... FOR UPDATE`), plus XML inquiry persistence (`xml/contact_messages.xml`).

![System Architecture](diagrams/system_architecture.png)

---

## 9. ER Diagram

The database models five normalized entities (`users`, `vehicles`, `parking_slots`, `bookings`, `payments`) connected through strict foreign key constraints (`ON DELETE RESTRICT`, `ON UPDATE CASCADE`).

![ER Diagram](diagrams/er_diagram.png)

---

## 10. DFD Level 0 and Level 1

### DFD Level 0 (Context Diagram)
Shows the external actors (`Guest / Driver`, `Operator`, `Administrator`) interacting with the central ParkSmart system (`0.0`).

![DFD Level 0](diagrams/dfd_level0.png)

### DFD Level 1
Decomposes the system into six functional processes (`1.0 Auth & Profile`, `2.0 Vehicle Management`, `3.0 Search & Booking`, `4.0 Payment Checkout`, `5.0 Operator Gate Control`, `6.0 Admin Management`) and five MySQL data stores (`D1`–`D5`).

![DFD Level 1](diagrams/dfd_level1.png)

---

## 11. Use Case Diagram

Illustrates the role-specific capabilities available to **Guest**, **Driver (User)**, **Operator**, and **Admin**.

![Use Case Diagram](diagrams/use_case_diagram.png)

---

## 12. Parking Booking Flowchart

Depicts the complete end-to-end operational flow from user registration and overlap-checked reservation through payment, operator confirmation, vehicle parking, slot release, and admin auditing.

![Parking Booking Flowchart](diagrams/booking_flowchart.png)

---

## 13. Database Table Structures

Database Name: `parking_management` (`Engine=InnoDB`, `utf8mb4`)

### 13.1 `users`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `AUTO_INCREMENT PRIMARY KEY` |
| `name` | `VARCHAR(100)` | `NOT NULL` |
| `email` | `VARCHAR(150)` | `NOT NULL UNIQUE` |
| `password` | `VARCHAR(255)` | `NOT NULL` (bcrypt hash via `password_hash()`) |
| `phone` | `VARCHAR(20)` | Nullable |
| `role` | `ENUM('Admin','User','Operator')` | `DEFAULT 'User'` |

### 13.2 `vehicles`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `AUTO_INCREMENT PRIMARY KEY` |
| `user_id` | `INT` | `NOT NULL`, FK -> `users(id)` (`idx_vehicle_user`) |
| `vehicle_number` | `VARCHAR(30)` | `NOT NULL` |
| `vehicle_type` | `VARCHAR(30)` | `NOT NULL` |
| `model` | `VARCHAR(100)` | Nullable |

### 13.3 `parking_slots`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `AUTO_INCREMENT PRIMARY KEY` |
| `slot_number` | `VARCHAR(20)` | `NOT NULL UNIQUE` |
| `vehicle_type` | `VARCHAR(30)` | `NOT NULL` |
| `location` | `VARCHAR(150)` | `NOT NULL` |
| `status` | `ENUM('Available','Occupied','Maintenance')` | `DEFAULT 'Available'` (`idx_slot_type_status`) |

### 13.4 `bookings`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `AUTO_INCREMENT PRIMARY KEY` |
| `user_id` | `INT` | `NOT NULL`, FK -> `users(id)` (`idx_booking_user`) |
| `vehicle_id` | `INT` | `NOT NULL`, FK -> `vehicles(id)` (`idx_booking_vehicle`) |
| `slot_id` | `INT` | `NOT NULL`, FK -> `parking_slots(id)` |
| `booking_date` | `DATE` | `NOT NULL` |
| `start_time` | `TIME` | `NOT NULL` |
| `end_time` | `TIME` | `NOT NULL`, `CHECK (end_time > start_time)` |
| `status` | `ENUM('Pending','Confirmed','Active','Completed','Cancelled')` | `DEFAULT 'Pending'` (`idx_booking_availability`) |
| `total_amount` | `DECIMAL(10,2)` | `NOT NULL DEFAULT 0.00`, `CHECK (total_amount >= 0)` |

### 13.5 `payments`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `AUTO_INCREMENT PRIMARY KEY` |
| `booking_id` | `INT` | `NOT NULL`, FK -> `bookings(id)` (`idx_payment_booking`) |
| `amount` | `DECIMAL(10,2)` | `NOT NULL`, `CHECK (amount >= 0)` |
| `payment_method` | `VARCHAR(50)` | `NOT NULL` |
| `payment_status` | `ENUM('Pending','Paid','Failed','Refunded')` | `DEFAULT 'Pending'` |
| `payment_date` | `DATETIME` | Nullable |

---

## 14. Module Descriptions

### 14.1 Member 1 — Admin Module (`admin/`)
- `admin/dashboard.php`: Displays system-wide totals for Users, Parking Slots, Bookings, and Paid Revenue.
- `admin/manage_slots.php`: Full CRUD for parking bays and manual status toggling (`Available`, `Occupied`, `Maintenance`).
- `admin/manage_users.php`: Searchable and role-filterable directory of users alongside their registered vehicles.
- `admin/all_bookings.php` & `admin/all_payments.php`: Consolidated audit views with status filters and revenue calculations.

### 14.2 Member 2 — Authentication & User Account Module (`auth/`, `includes/auth_check.php`, `user/`)
- `auth/register.php`, `auth/login.php`, `auth/logout.php`: Secure registration, `password_verify()` login with `session_regenerate_id(true)`, and cookie-clearing logout.
- `includes/auth_check.php`: Strict session configuration (`httponly`, `samesite=Lax`), CSRF helpers, `e()` XSS sanitizer, flash messages, and `requireRole()` guard.
- `user/dashboard.php`, `user/my_vehicles.php`, `user/my_bookings.php`, `user/cancel_booking.php`, `user/profile.php`: Driver overview, vehicle management, booking history, cancellation, and profile/password updates.

### 14.3 Member 3 — Parking Search, Booking & Payment Module (`includes/booking_helpers.php`, `user/`)
- `user/search_slots.php`, `user/get_slots.php`, `user/slot_details.php`: Live filterable slot search and `08:00`–`21:00` hourly availability matrix.
- `user/book_slot.php`: Transactional booking creation using `FOR UPDATE` locks and overlap validation (`start_time < end AND end_time > start`).
- `user/payment.php`, `user/booking_success.php`, `user/payment_success.php`: Double-payment-safe checkout supporting UPI, Credit Card, Debit Card, Net Banking, and Digital Wallet.

### 14.4 Member 4 — Common UI, Public Website & Operator Module (`includes/`, `assets/`, root, `operator/`)
- **Common UI:** `includes/header.php`, `includes/footer.php`, `assets/css/style.css`, `assets/js/validation.js` providing unified Bootstrap 5 styling, role-based navigation (Guest, User, Operator, Admin), and client-side form validation.
- **Public Website:**
  - `index.php`: Hero banner, live facility & category availability queried from `parking_slots`, facilities showcase, 4-step workflow, benefits, and Book Now / Login CTAs.
  - `about.php`: Project overview, architecture summary, 4-module breakdown, and hourly tariff schedule.
  - `contact.php`: Helpdesk details and CSRF-protected, client- and server-validated contact form storing inquiries in `xml/contact_messages.xml`.
- **Operator Module:**
  - `operator/dashboard.php`: Displays 6 KPIs (Total Bookings, Today's Bookings, Pending, Confirmed, Occupied Slots, Completed), active gate queue, and live slot status grid.
  - `operator/bookings.php`: Displays booking ID, customer info, vehicle info, slot details, date/time, booking status, payment status, and amount with search, multi-criteria filtering, and pagination.
  - `operator/update_status.php`: Enforces `Pending -> Confirmed -> Active -> Completed` inside `begin_transaction()` with `FOR UPDATE` row locks (`parking_slots` then `bookings`), sets slot `Occupied` on `Active`, releases slot to `Available` on `Completed` only when no other `Active` booking requires it, and **never** releases `Maintenance` slots.
  - `operator/profile.php`: View/edit operator profile and change password using `password_verify()` and `password_hash()`.

---

## 15. Screenshots

### 15.1 Public Homepage (`index.php`)
![Public Home](screenshots/01_public_home.png)

### 15.2 About Page (`about.php`)
![About Page](screenshots/02_public_about.png)

### 15.3 Contact Page (`contact.php`)
![Contact Page](screenshots/03_public_contact.png)

### 15.4 Login Page (`auth/login.php`)
![Login Page](screenshots/04_login.png)

### 15.5 User Dashboard (`user/dashboard.php`)
![User Dashboard](screenshots/05_user_dashboard.png)

### 15.6 Search Parking Slots (`user/search_slots.php`)
![Search Parking Slots](screenshots/06_user_search_slots.png)

### 15.7 User My Bookings (`user/my_bookings.php`)
![User My Bookings](screenshots/07_user_my_bookings.png)

### 15.8 Operator Dashboard (`operator/dashboard.php`)
![Operator Dashboard](screenshots/08_operator_dashboard.png)

### 15.9 Operator Bookings Management (`operator/bookings.php`)
![Operator Bookings](screenshots/09_operator_bookings.png)

### 15.10 Operator Profile (`operator/profile.php`)
![Operator Profile](screenshots/10_operator_profile.png)

### 15.11 Admin Dashboard (`admin/dashboard.php`)
![Admin Dashboard](screenshots/11_admin_dashboard.png)

### 15.12 Admin All Bookings (`admin/all_bookings.php`)
![Admin All Bookings](screenshots/12_admin_all_bookings.png)

---

## 16. Test Cases

All 38 automated end-to-end test assertions passed against PHP 8.3.37 and MariaDB 10.11.19 (`parking_management`):

| TC ID | Module / Feature | Test Scenario | Expected Outcome | Result |
| :--- | :--- | :--- | :--- | :--- |
| **TC-01** | Public Website | Open `index.php` as Guest | Displays hero, Book Now/Login buttons, and live DB slots (`A-101`) | **Pass** |
| **TC-02** | Public Website | Submit `contact.php` with message `< 10` chars | Server-side validation rejects submission with error message | **Pass** |
| **TC-03** | Public Website | Submit valid `contact.php` form with CSRF | Stores inquiry and redirects with success flash message | **Pass** |
| **TC-04** | Role Security | Guest requests `operator/dashboard.php` | Redirects to `auth/login.php` | **Pass** |
| **TC-05** | Role Security | User requests `operator/dashboard.php` | Redirects to `user/dashboard.php` with `Access denied` | **Pass** |
| **TC-06** | Role Security | Operator requests `admin/dashboard.php` | Redirects to `operator/dashboard.php` with `Access denied` | **Pass** |
| **TC-07** | User Workflow | Register -> Login -> Add Vehicle (`MH12AB1234`) | Account created, authenticated, vehicle persisted | **Pass** |
| **TC-08** | Booking & Overlap | Search `A-101`, book `10:00-12:00`, then attempt `11:00-13:00` | First booking succeeds (`Pending`); overlapping booking blocked | **Pass** |
| **TC-09** | Payment | Complete checkout via UPI on `user/payment.php` | Payment recorded as `Paid`; redirects to receipt | **Pass** |
| **TC-10** | Operator Workflow | Operator confirms booking (`Pending -> Confirmed`) | Booking updates to `Confirmed`; reflected in User view | **Pass** |
| **TC-11** | Operator Workflow | Vehicle parks (`Confirmed -> Active`) | Booking becomes `Active`; slot `A-101` becomes `Occupied` | **Pass** |
| **TC-12** | Concurrency Guard | Attempt to mark second booking `Active` on `Occupied` slot | Transition rejected; slot conflict prevented | **Pass** |
| **TC-13** | Operator Workflow | Vehicle leaves (`Active -> Completed`) | Booking becomes `Completed`; slot `A-101` returns to `Available` | **Pass** |
| **TC-14** | State Integrity | Attempt invalid transitions (`Pending -> Active`, `Completed -> Confirmed`) | Rejected by state machine inside transaction | **Pass** |
| **TC-15** | Maintenance Guard | Complete an `Active` booking on `Maintenance` slot `M-999` | Booking becomes `Completed`; slot remains `Maintenance` | **Pass** |
| **TC-16** | CSRF Guard | Submit `operator/update_status.php` with invalid CSRF token | Request rejected with security token error | **Pass** |
| **TC-17** | Search/Filter/Page | Query `operator/bookings.php` across pages 1–2 and filters | Displays 10 rows/page with accurate filtering | **Pass** |
| **TC-18** | Operator Profile | Update profile, reject bad current password, change password & re-login | Profile saved; `password_verify()` & `password_hash()` verified | **Pass** |
| **TC-19** | Admin Integration | View `admin/all_bookings.php`, `all_payments.php`, `manage_slots.php` | Shows `Completed` booking, `Paid` UPI payment, `Available` slot | **Pass** |

---

## 17. Conclusion

The **ParkSmart Parking Management System** successfully integrates all four team modules into a cohesive, secure, and responsive web application. By combining Bootstrap 5 common layouts, live public availability previews, overlap-safe booking transactions, cashless payments, strict operator gate status workflows, and centralized administrative auditing, ParkSmart eliminates manual parking errors and provides real-time visibility across every stakeholder role.

---

## 18. Future Scope

1. **QR Code / Digital Gate Pass:** Generate scannable QR tickets on booking confirmation for rapid barcode check-in by gate operators.
2. **Automated Overstay Billing:** Calculate overtime surcharges automatically if vehicle exit occurs past `end_time`.
3. **Email & SMS Notifications:** Send automated booking receipts, confirmation alerts, and expiry reminders.
4. **Live Payment Gateway Integration:** Connect Razorpay/Stripe webhooks for real-time payment verification and automated refunds on cancellation.
5. **IoT Sensor & ANPR Integration:** Sync ultrasonic bay sensors and license plate cameras directly with `parking_slots` and `operator/update_status.php`.
