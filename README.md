# Student Registration System

## Project Description and Purpose

The Student Registration System is a local university coursework project built with native PHP and MySQL. It provides a public view of faculties, departments, and courses, plus separate student and administrator portals for account and application tasks.

## Main Features

- Public homepage with university information and database-backed academic areas and courses.
- Student account registration and sign-in.
- Student dashboard with application summaries and recent applications.
- Course application submission and a personal application list.
- One unfinished application per student: a new application is blocked while another is Pending or Approved.
- Admin dashboard with student, department, course, and pending application totals and recent applications.
- Admin User Management for viewing, searching, filtering, adding, editing, activating/deactivating, and deleting users, with data-integrity checks.
- Admin Department Management for department records and faculty associations.
- Admin Course Management for searching, filtering, adding, editing, and deleting courses. Deletion is blocked when applications reference a course.
- Admin Application Management for viewing application details, updating remarks, and managing statuses through the supported workflow.
- Responsive layouts using the project’s navy, white, and light gray design.

## Technologies Used

- PHP 8.2 or later, using native PHP and MySQLi (no PHP framework).
- MySQL or compatible XAMPP database server, managed locally with phpMyAdmin.
- HTML5 and CSS3.
- Vanilla JavaScript.

## Project Folder Structure

```text
Student-Registration-System/
├── admin/
│   ├── applications.php
│   ├── courses.php
│   ├── dashboard.php
│   ├── departments.php
│   └── users.php
├── assets/
│   ├── css/style.css
│   ├── images/
│   │   ├── university-building.jpg
│   │   ├── default-avatar-male.svg
│   │   └── default-avatar-female.svg
│   ├── js/main.js
│   └── uploads/.htaccess
├── auth/
│   ├── forgot_password.php
│   ├── login.php
│   ├── logout.php
│   ├── page_end.php
│   ├── page_start.php
│   └── register.php
├── config/db.php
├── database/student_registration_system.sql
├── includes/
│   ├── auth.php
│   ├── footer.php
│   ├── header.php
│   ├── navbar.php
│   ├── sidebar.php
│   └── student_portal_header.php
├── student/
│   ├── applications.php
│   ├── apply.php
│   └── dashboard.php
├── index.php
└── README.md
```

## Database Overview

The database is named `student_registration_system`. The SQL file creates and selects this database, creates exactly five tables, and inserts fictional local sample data.

| Table | Purpose |
|---|---|
| `users` | Stores Admin and Student accounts, profile details, password hashes, account type, and status. |
| `departments` | Stores department names, descriptions, and statuses. |
| `courses` | Stores courses and their department association, code, duration, description, and status. |
| `applications` | Stores each student’s course application, date, status, and remarks. |
| `site_content` | Stores public site text and the faculty definitions and department associations used by the homepage. |

Main relationships:

- Each course references one department through `courses.department_id`.
- Each application references a user through `applications.student_id` and a course through `applications.course_id`.
- Foreign keys restrict deletion of departments, users, or courses when related records depend on them.
- Faculty definitions are stored as content in `site_content`; they do not require another table or a faculty column in `departments`.

The seed file contains 6 users, 9 departments, 10 courses, 5 applications, and 11 site content records.

## Installation and Setup Instructions

1. Install and open XAMPP. Start **Apache** and **MySQL**.
2. Place the project folder at:

   ```text
   C:\xampp\htdocs\Student-Registration-System
   ```

3. Open phpMyAdmin at `http://localhost/phpmyadmin/`.
4. For a fresh database, use phpMyAdmin’s server-level **Import** page and select `database/student_registration_system.sql`. The SQL file creates `student_registration_system` and selects it before creating its tables. It does not use `IF NOT EXISTS`, so the database must not already exist when importing this file.
5. The connection settings are in `config/db.php`. The checked-in local XAMPP settings are host `localhost`, username `root`, an empty password, database `student_registration_system`, and charset `utf8mb4`. Update this file only if your local MySQL configuration differs. Do not use the default local settings for a public deployment.
6. Open the project in a browser at:

   ```text
   http://localhost/Student-Registration-System/
   ```

## User Roles and Permissions

### Admin

An active Admin can open the Admin Dashboard and manage user accounts, departments, courses, and applications. Application status changes are limited to the supported workflow.

### Student

An active Student can open the Student Dashboard, view their own applications, and apply for active courses. Students cannot access Admin pages or choose another user as the applicant. A student cannot submit another application while they already have a Pending or Approved application.

Public sign-up creates Student accounts with Active status. Admin and Student access is checked by role, and portal pages verify that the account is active.

## Authentication and Security

- Passwords are stored as hashes created with PHP `password_hash()` and checked with `password_verify()`.
- Login uses PHP sessions. Session cookies use `HttpOnly` and `SameSite=Lax`; the `Secure` flag is enabled when HTTPS is used.
- **Remember Me** stores the username in a cookie for convenience; it does not store the password or authenticate the account.
- Authenticated sessions expire after 300 seconds (five minutes) without activity. Valid requests update the activity time.
- State-changing forms, including logout, use CSRF tokens.
- Forms are validated on the server, and prepared MySQLi statements are used for database queries that include user-supplied values.
- Database errors are logged server-side and are not shown as technical details to visitors.
- The Forgot Password page provides an administrator-assistance message. It does not send email or reset a password.

## How to Test the Main Features

1. Import the SQL file and open the homepage. Check that the faculty/department groups and active courses load.
2. Use a local Student account to sign in. Check the dashboard summary, open **Apply for Course**, submit an active course, and check **My Applications**.
3. While an application is Pending or Approved, try another submission and confirm it is blocked. After an Admin changes it to Completed or Rejected, another application may be submitted.
4. Use a local Admin account to check dashboard totals and recent applications. Open Users, Departments, Courses, and Applications from the Admin navigation and try their search, filter, and management actions with local test data.
5. Sign out and confirm the public navigation returns to Login and Sign Up. Test the Remember Me username convenience and, separately, the five-minute inactivity timeout.

The SQL file contains fictional demo records. This README does not include login passwords; use the account details provided for your local coursework setup.

## Group 4 Members

1. Fatima Abdi Hassan
2. Siham Mohamed Hassan
3. Iqra Osman Hanaf

## Project Submission and Presentation

Submit the project source folder with `README.md` and `database/student_registration_system.sql`. Keep any local account details private and do not include real student data in the coursework database.

For a presentation, demonstrate the public academic catalogue, the Student application flow, and the Admin review tools. Briefly explain the five database tables and their relationships, then show the security measures and the local XAMPP setup.