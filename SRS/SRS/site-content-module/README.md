# Site Content module
ID C123324
Iqra Osman Hanaf
Class CA231


This folder is a study copy of the Student Registration System implementation. The homepage and shared dependencies are copied byte for byte. The SQL and faculty management files are excerpts from the original project. The department workflow text is provided for study and is not a runnable endpoint.

## Table

The site_content table stores public site values and faculty definitions. Its schema and seed rows are in database/site_content.sql.

| Column | Purpose |
| --- | --- |
| content_id | Auto-increment primary key and retrieval order |
| content_key | Required unique identifier, up to 100 characters |
| content_value | Nullable text holding plain text or JSON |
| updated_at | Timestamp set on insert and automatically updated on change |

## Homepage workflow

1. index.php loads includes/auth.php, starts the session and loads config/db.php. The connection file creates a strict MySQLi connection in $conn and uses utf8mb4. Connection failures are logged generically and leave $conn null.
2. The page selects content_key and content_value from site_content ordered by content_id and builds $siteContent. Keys beginning with faculty_ are decoded as associative arrays with json_decode. Entries without a string name and an array of departments are skipped. Only nonempty string department names are retained.
3. Each faculty definition is matched by department name to active rows in departments. Active courses are loaded from courses and attached by department_id. The resulting faculty groups are rendered under Explore Departments, with names, department descriptions and course details. The Available Courses section is built from courses in those groups.
4. The website_title value supplies the page title and header branding, with a fallback. The footer uses footer_text, contact_email and contact_phone. HTML output is escaped with htmlspecialchars through the page escape function or directly in the header.
5. SQL exceptions during the homepage data load are logged without exposing database details. The page clears its content and faculty data and shows availability messages. The original initializes no $courses array before use, which can cause an undefined-variable warning if no courses are added. This copy preserves that behavior.

## Faculty JSON

The seeded keys are faculty_computer_it, faculty_medicine_health_sciences and faculty_engineering. Each value contains a name string and a departments array of names. The actual names and lists are in the SQL seed. Department associations are stored by name in this JSON, rather than in a faculty column on departments.

## Management workflow

The original admin/departments.php reads faculty definitions through department_read_faculties. The extracted functions in site_content/department_faculty.php read and validate JSON, build a department association map, and update changed faculty JSON values using a prepared UPDATE. The read function can lock rows with FOR UPDATE. No INSERT into site_content or dedicated content editing page was found in the PHP implementation.

The contextual excerpt site_content/department_workflow.txt shows the original department save and delete handling. The full original endpoint also checks the active administrator and loads the faculty definitions before this block. It validates CSRF tokens, department names, description length, status and faculty selection. It locks faculty rows in a transaction, changes departments and synchronizes the JSON associations. Deletion is blocked when courses are assigned. Failures roll back the transaction and show a generic error. The excerpt requires the surrounding original department endpoint and is not a standalone admin page.

## Dynamic and static content

The homepage hero heading, subtitle, welcome section, section labels, buttons, benefit cards and callout text are hardcoded in index.php. The SQL also seeds welcome_heading, welcome_description, about_section and registration_heading, but the copied homepage does not read those keys individually. The title and footer values described above are used directly. Faculty names and associations come from site_content. Department descriptions and course details come from their own tables.

## Files and dependencies

- index.php is the original homepage, including its queries and rendering.
- config/db.php provides the MySQLi connection.
- includes/auth.php provides session, URL, escaping and CSRF helpers used by the homepage and navigation.
- includes/header.php, navbar.php and footer.php provide shared page markup. The navigation may check the users table for a signed-in student.
- assets/css/style.css and assets/js/main.js provide shared styling and the navigation toggle. The stylesheet is copied intact because the original homepage uses shared styles.
- assets/images/university-building.jpg is the hero image.
- database/site_content.sql contains only the table definition and original seed rows.
- site_content/department_faculty.php contains the original faculty helper functions. It is extracted for study and is not included by the homepage.
- site_content/department_workflow.txt contains the relevant original POST workflow, including its department operations.

## Running and scope

The copied homepage expects PHP with MySQLi and the original student_registration_system database. It also needs departments and courses with their original schemas and data. Signed-in navigation and administrative operations depend on users and the authentication module. Login, registration, dashboards and the full department management page are outside this copy. Their links and endpoints are therefore not functional here. The site_content SQL alone is insufficient to run the full homepage. Use the complete project database in a separate local test database if needed. The original database connection settings are preserved in config/db.php.