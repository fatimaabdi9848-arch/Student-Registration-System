-- Student Registration System database schema and fictional local demo data.
-- Creates and selects the database for this schema and its fictional local demo data.
-- Demo password for all seeded accounts: password (local testing only).

CREATE DATABASE student_registration_system;
USE student_registration_system;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    FirstName VARCHAR(75) NOT NULL,
    LastName VARCHAR(75) NOT NULL,
    Sex VARCHAR(20) NULL,
    Username VARCHAR(50) NOT NULL UNIQUE,
    Password VARCHAR(255) NOT NULL,
    Phone VARCHAR(30) NULL,
    Email VARCHAR(150) NOT NULL UNIQUE,
    ProfilePicture VARCHAR(255) NULL,
    UserType VARCHAR(20) NOT NULL,
    UserStatus VARCHAR(20) NOT NULL,
    CreatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UpdatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
    department_id INT AUTO_INCREMENT PRIMARY KEY,
    department_name VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE courses (
    course_id INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    course_name VARCHAR(150) NOT NULL,
    course_code VARCHAR(50) NOT NULL UNIQUE,
    duration VARCHAR(100) NULL,
    description TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_courses_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE applications (
    application_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    application_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    remarks TEXT NULL,
    CONSTRAINT fk_applications_student
        FOREIGN KEY (student_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_applications_course
        FOREIGN KEY (course_id) REFERENCES courses (course_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_content (
    content_id INT AUTO_INCREMENT PRIMARY KEY,
    content_key VARCHAR(100) NOT NULL UNIQUE,
    content_value TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- PHP password_hash() compatible bcrypt hash for the demo password "password".
INSERT INTO users
    (user_id, FirstName, LastName, Sex, Username, Password, Phone, Email, ProfilePicture, UserType, UserStatus)
VALUES
    (1, 'Mohamed', 'Abdi Ahmed', 'Male', 'admin.demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+252611234567', 'admin.demo@example.com', NULL, 'Admin', 'Active'),
    (2, 'Fatima', 'Hassan Ali', 'Female', 'fatima.demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+252612345678', 'fatima.demo@example.com', NULL, 'Student', 'Active'),
    (3, 'Abdirahman', 'Mohamed Noor', 'Male', 'abdirahman.demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+252615678901', 'abdirahman.demo@example.com', NULL, 'Student', 'Active'),
    (4, 'Amina', 'Yusuf Ibrahim', 'Female', 'amina.demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+252616789012', 'amina.demo@example.com', NULL, 'Student', 'Active'),
    (5, 'Hodan', 'Ahmed Osman', 'Female', 'hodan.demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+252611345678', 'hodan.demo@example.com', NULL, 'Student', 'Active'),
    (6, 'Abdullahi', 'Hassan Mohamed', 'Male', 'abdullahi.demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+252612456789', 'abdullahi.demo@example.com', NULL, 'Student', 'Active');

INSERT INTO departments (department_id, department_name, description, status)
VALUES
    (1, 'Computer Applications', 'Software development, programming, and applied computing.', 'Active'),
    (2, 'Networking & Security', 'Computer networks, infrastructure, and cybersecurity.', 'Active'),
    (3, 'Computer Multimedia', 'Digital media, multimedia production, and creative technology.', 'Active'),
    (4, 'Public Health', 'Community health, prevention, and population health practice.', 'Active'),
    (5, 'Nursing Science', 'Nursing practice, patient care, and clinical foundations.', 'Active'),
    (6, 'Midwifery', 'Maternal, newborn, and reproductive health care.', 'Active'),
    (7, 'Civil Engineering', 'Infrastructure, structural design, and construction engineering.', 'Active'),
    (8, 'Biomedical Engineering', 'Engineering principles applied to medical devices and health systems.', 'Active'),
    (9, 'Electrical Engineering', 'Electrical circuits, power, and electronic systems.', 'Active');

INSERT INTO courses (course_id, department_id, course_name, course_code, duration, description, status)
VALUES
    (1, 1, 'Software Development', 'CA101', '4 years', 'Programming concepts and software application development.', 'Active'),
    (2, 2, 'Network Security Fundamentals', 'NS201', '4 years', 'Network administration, infrastructure, and cybersecurity basics.', 'Active'),
    (3, 3, 'Digital Media Production', 'CM301', '3 years', 'Digital content, multimedia design, and production techniques.', 'Active'),
    (4, 4, 'Community Health Practice', 'PH401', '4 years', 'Community health assessment and health promotion.', 'Active'),
    (5, 5, 'Fundamentals of Nursing', 'NU501', '4 years', 'Core nursing knowledge, patient care, and clinical practice.', 'Active'),
    (6, 6, 'Maternal and Newborn Care', 'MW601', '4 years', 'Midwifery care for pregnancy, birth, and newborn health.', 'Active'),
    (7, 7, 'Structural Engineering', 'CE701', '4 years', 'Structural analysis, design, and engineering materials.', 'Active'),
    (8, 8, 'Biomedical Instrumentation', 'BE801', '4 years', 'Medical devices, instrumentation, and biomedical systems.', 'Active'),
    (9, 9, 'Electrical Circuits and Systems', 'EE901', '4 years', 'Electrical circuits, electronics, and system fundamentals.', 'Active'),
    (10, 9, 'Power Systems Engineering', 'EE902', '4 years', 'Electrical power generation, transmission, and distribution.', 'Active');

INSERT INTO applications (application_id, student_id, course_id, application_date, status, remarks)
VALUES
    (1, 2, 1, '2026-08-12 09:00:00', 'Pending', 'Application received and awaiting review.'),
    (2, 3, 2, '2026-08-14 10:30:00', 'Approved', 'Application approved for the upcoming intake.'),
    (3, 4, 5, '2026-08-16 11:15:00', 'Rejected', 'Applicant may submit a new application in a future intake.'),
    (4, 5, 7, '2026-08-18 08:45:00', 'Completed', 'Sample application marked completed.'),
    (5, 6, 9, '2026-08-20 13:20:00', 'Pending', 'Application received and awaiting review.');

INSERT INTO site_content (content_id, content_key, content_value)
VALUES
    (1, 'website_title', 'Student Registration System'),
    (2, 'welcome_heading', 'Welcome to Student Registration'),
    (3, 'welcome_description', 'Explore academic programs and find information for your student journey.'),
    (4, 'about_section', 'We support students as they learn about programs and prepare their applications.'),
    (5, 'contact_email', 'info@example.com'),
    (6, 'contact_phone', '+252611234567'),
    (7, 'registration_heading', 'Start Your Academic Journey'),
    (8, 'footer_text', 'Student Registration System | Fictional local demonstration content'),
    (9, 'faculty_computer_it', '{"name":"Faculty of Computer & IT","departments":["Computer Applications","Networking & Security","Computer Multimedia"]}'),
    (10, 'faculty_medicine_health_sciences', '{"name":"Faculty of Medicine & Health Sciences","departments":["Public Health","Nursing Science","Midwifery"]}'),
    (11, 'faculty_engineering', '{"name":"Faculty of Engineering","departments":["Civil Engineering","Biomedical Engineering","Electrical Engineering"]}');
