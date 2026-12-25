# Akbar Medical Center

A bilingual website and appointment booking management system for **Akbar Medical Center**, designed to provide patients with convenient online appointment booking and hospital staff with an organized appointment management dashboard.

## Project Overview

The system consists of two main components:

-   **Public Website:** Provides information about the medical center, its services, contact details, and online appointment booking.

-   **Admin Dashboard:** Allows authorized hospital staff to manage appointments, patients, services, schedules, website content, and system operations.

The public website will support **English and Nepali** languages.

## Technology Stack

### Frontend

-   React.js

-   Vite

-   Tailwind CSS

-   React Router

-   Axios

-   Lucide React

-   i18next (English and Nepali support)

### Backend

-   Laravel 12

-   PHP 8.2+

-   Laravel Sanctum (API authentication)

-   Spatie Laravel Permission (role and permission management)

-   Eloquent ORM

-   RESTful API

### Database

-   MySQL

### Development Environment

-   XAMPP

-   Node.js and npm

-   Composer

-   Git and GitHub

-   Visual Studio Code

## User Roles

The system will have three primary access levels:

| Role | Responsibilities |
| --- | --- |
| Super Admin | Technical administration, system configuration, user access and project maintenance |
| Admin | Hospital management, staff management, services, appointments and operational settings |
| Receptionist | Appointment handling, patient records and daily reception operations |

Patients will be able to book appointments without creating an account.

## Core Features

### Public Website

-   Medical center information

-   Services and service categories

-   English and Nepali language support

-   Online appointment booking

-   Available time-slot selection

-   Manual appointment requests

-   Contact information and inquiry options

### Admin Dashboard

-   Secure staff authentication

-   Role-based access control

-   Appointment management

-   Patient information management

-   Service and category management

-   Appointment scheduling and capacity management

-   Website content management

-   Notification tracking

-   Activity and audit logs

-   Project status management

## Project Structure

```
Akbar-Medical-Center/
│
├── backend/                 # Laravel application
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── routes/
│   ├── resources/
│   ├── storage/
│   └── tests/
│
├── frontend/                # React application
│   ├── public/
│   ├── src/
│   ├── package.json
│   └── vite.config.js
│
├── docs/                    # Project documentation
│   ├── SRS/
│   ├── Database-Design/
│   └── Diagrams/
│
├── .gitignore
└── README.md
```

## License

This project is developed specifically for Akbar Medical Center. All rights and usage permissions are subject to the agreed project terms and conditions.
