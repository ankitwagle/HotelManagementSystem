# Hotel Management System (HMS)

A full-stack hotel management web application built with PHP and MySQL. It lets guests create reservations online and gives admins tools to approve reservations, manage reservation payments, and process Stripe payments.

> 🚧 **Status:** In progress — payment gateway integration is the last major piece being completed.

## Features

- 🏨 **Room Reservations** — Users can browse and reserve available rooms
- ✅ **Admin Reservation Approval** — Admin panel to review and approve reservations
- 💳 **Payments** — Reservation payments handled through the system *(gateway integration in progress)*
- 🗄️ **Database-backed** — All reservations, users, and room data persisted in MySQL

## Tech Stack

- **Frontend/Backend:** PHP (full stack)
- **Database:** MySQL (managed via phpMyAdmin)
- **Lifecycle:** Reservation approval, Stripe payment, cancellation, and refund support
- **Environment:** Localhost / Wampp

## Getting Started

1. Clone the repo
   ```bash
   git clone https://github.com/ankitwagle/HotelManagementSystem.git
   ```
2. Set up a local server environment (e.g. XAMPP/WAMP) with PHP and MySQL.
3. Import the database using phpMyAdmin.
4. Update database connection details in the config file.
5. Run the project on your local server (http://localhost:8000/index.php).

## Roadmap

- [x] Stripe payment integration
- [x] Reservation cancellation and refund workflow

---
Built by [Ankit Wagle](https://github.com/ankitwagle)
