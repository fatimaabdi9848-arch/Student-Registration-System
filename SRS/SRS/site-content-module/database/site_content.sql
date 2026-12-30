CREATE TABLE site_content (
    content_id INT AUTO_INCREMENT PRIMARY KEY,
    content_key VARCHAR(100) NOT NULL UNIQUE,
    content_value TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
