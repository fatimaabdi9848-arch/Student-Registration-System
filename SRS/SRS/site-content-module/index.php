<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
auth_start_session();
$isAuthenticated = auth_is_logged_in();
if (!$isAuthenticated && !empty($_SESSION['auth_notice'])) {
    auth_redirect('auth/login.php');
}

require_once __DIR__ . '/config/db.php';

$siteContent = [];
$facultyDefinitions = [];
$departmentsByName = [];
$coursesByDepartment = [];
$facultyGroups = [];
$databaseAvailable = $conn instanceof mysqli;

if ($databaseAvailable) {
    try {
        $contentResult = $conn->query('SELECT content_key, content_value FROM site_content ORDER BY content_id');
        while ($row = $contentResult->fetch_assoc()) {
            $siteContent[$row['content_key']] = $row['content_value'];

            if (strpos($row['content_key'], 'faculty_') !== 0) {
                continue;
            }

            $definition = json_decode((string) $row['content_value'], true);
            if (!is_array($definition) || !is_string($definition['name'] ?? null) || !is_array($definition['departments'] ?? null)) {
                continue;
            }

            $departmentNames = array_values(array_filter(
                $definition['departments'],
                static function ($name): bool {
                    return is_string($name) && trim($name) !== '';
                }
            ));

            $facultyDefinitions[] = [
                'name' => trim($definition['name']),
                'departments' => $departmentNames,
            ];
        }
        $contentResult->free();

        $departmentResult = $conn->query(
            "SELECT department_id, department_name, description
             FROM departments
             WHERE status = 'Active'
             ORDER BY department_name"
        );
        while ($row = $departmentResult->fetch_assoc()) {
            $departmentsByName[$row['department_name']] = $row;
        }
        $departmentResult->free();

        $courseResult = $conn->query(
            "SELECT course_id, department_id, course_name, course_code, duration, description
             FROM courses
             WHERE status = 'Active'
             ORDER BY course_name"
        );
        while ($row = $courseResult->fetch_assoc()) {
            $coursesByDepartment[$row['department_id']][] = $row;
        }
        $courseResult->free();

        foreach ($facultyDefinitions as $facultyDefinition) {
            $facultyDepartments = [];
            foreach ($facultyDefinition['departments'] as $departmentName) {
                if (!isset($departmentsByName[$departmentName])) {
                    continue;
                }

                $department = $departmentsByName[$departmentName];
                $department['courses'] = $coursesByDepartment[$department['department_id']] ?? [];
                $facultyDepartments[] = $department;
            }

            $facultyGroups[] = [
                'name' => $facultyDefinition['name'],
                'departments' => $facultyDepartments,
            ];
        }

        foreach ($facultyGroups as $facultyGroup) {
            foreach ($facultyGroup['departments'] as $department) {
                foreach ($department['courses'] as $course) {
                    $course['department_name'] = $department['department_name'];
                    $courses[] = $course;
                }
            }
        }
    } catch (mysqli_sql_exception $exception) {
        // Keep database details in server logs; visitors receive a neutral availability message.
        error_log('Student Registration System homepage data could not be loaded.');
        $siteContent = [];
        $facultyDefinitions = [];
        $departmentsByName = [];
        $coursesByDepartment = [];
        $facultyGroups = [];
        $databaseAvailable = false;
    }
}

$escape = static function ($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$content = static function (string $key, string $fallback) use (&$siteContent): string {
    $value = $siteContent[$key] ?? '';
    return trim((string) $value) !== '' ? (string) $value : $fallback;
};
$siteTitle = $content('website_title', 'Student Registration System');
$pageTitle = $siteTitle;
$homepageNavigation = true;
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar.php';
?>
<div class="portal-layout homepage-layout">
    <main class="page-content" id="main-content">
        <section class="hero hero-campus" id="home" aria-labelledby="hero-title">
            <img class="hero-background" src="assets/images/university-building.jpg" alt="Wide campus view of a light concrete university building with modern windows, green lawn, trees, and blue sky" fetchpriority="high">
            <div class="hero-photo-overlay" aria-hidden="true"></div>
            <svg class="hero-curve" viewBox="0 0 1000 600" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <path class="hero-curve-desktop" d="M390 600 C520 455 700 310 1000 255 L1000 600 Z"></path>
                <path class="hero-curve-mobile" d="M0 365 C245 260 690 440 1000 290 L1000 600 L0 600 Z"></path>
            </svg>
            <div class="hero-content">
                <div class="hero-brand-lockup">
                    <span class="hero-cap-icon" aria-hidden="true">
                        <svg viewBox="0 0 64 64" focusable="false">
                            <path d="m4 23 28-13 28 13-28 13L4 23Z" fill="currentColor"></path>
                            <path d="M14 29v13c10 8 26 8 36 0V29L32 38 14 29Z" fill="currentColor" opacity=".9"></path>
                            <path d="M57 25v17" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="3"></path>
                            <circle cx="57" cy="45" r="3" fill="currentColor"></circle>
                        </svg>
                    </span>
                    <h1 id="hero-title">Student Registration System</h1>
                </div>
                <p class="hero-subtitle">Manage Students. Build Better Future.</p>
                <div class="hero-actions">
                    <a class="button button-accent" href="auth/register.php">Apply Now <span aria-hidden="true">&rarr;</span></a>
                    <a class="button button-outline" href="#courses">Explore Courses</a>
                </div>
            </div>
        </section>

        <section class="welcome-section content-section" id="about" aria-labelledby="welcome">
            <div class="section-heading">
                <div><span class="section-kicker">WELCOME</span><h2 id="welcome">Welcome to Student Registration</h2></div>
                <span class="section-index" aria-hidden="true">01</span>
            </div>
            <p class="section-intro">Discover our academic departments and courses, and take the first step toward joining our university.</p>
            <div class="homepage-guide-note">
                <span class="sidebar-kicker">YOUR UNIVERSITY GUIDE</span>
                <strong>Find Your Program</strong>
                <p>Explore our departments and courses to find the program that matches your academic interests.</p>
                <a class="text-link" href="#departments">Browse Programs</a>
            </div>
        </section>

        <section class="content-section" id="departments" aria-labelledby="departments-title">
    <div class="section-heading">
        <div><span class="section-kicker">ACADEMIC AREAS</span><h2 id="departments-title">Explore Departments</h2></div>
        <a class="text-link" href="#courses">View available courses <span aria-hidden="true">&rarr;</span></a>
    </div>
    <?php if ($facultyGroups !== []): ?>
        <div class="faculty-groups">
            <?php foreach ($facultyGroups as $facultyGroup): ?>
                <section class="faculty-group" aria-label="<?= $escape($facultyGroup['name']) ?>">
                    <div class="faculty-group-header">
                        <div><span class="faculty-section-label">FACULTY</span><h3 class="faculty-title"><?= $escape($facultyGroup['name']) ?></h3></div>
                        <span class="faculty-count"><?= $escape(str_pad((string) count($facultyGroup['departments']), 2, '0', STR_PAD_LEFT)) ?> DEPARTMENTS</span>
                    </div>
                    <h4 class="faculty-departments-title">Our Departments</h4>
                    <?php if ($facultyGroup['departments'] !== []): ?>
                        <div class="department-grid">
                            <?php foreach ($facultyGroup['departments'] as $index => $department): ?>
                                <article class="department-card">
                                    <span class="card-number"><?= $escape(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                                    <div class="department-card-mark" aria-hidden="true"><svg viewBox="0 0 32 32" focusable="false"><path d="M5 27h22M8 24V11l8-5 8 5v13M12 14h2m4 0h2m-8 5h2m4 0h2m-4 5v-5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/></svg></div>
                                    <h3><?= $escape($department['department_name']) ?></h3>
                                    <?php if (!empty($department['description'])): ?><p><?= $escape($department['description']) ?></p><?php endif; ?>
                                    <?php if ($department['courses'] !== []): ?>
                                        <ul class="department-course-list" aria-label="Courses in <?= $escape($department['department_name']) ?>">
                                            <?php foreach ($department['courses'] as $course): ?>
                                                <li><span><?= $escape($course['course_name']) ?></span><span class="department-course-meta"><?= $escape($course['course_code']) ?><?php if (!empty($course['duration'])): ?> · <?= $escape($course['duration']) ?><?php endif; ?></span></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else: ?>
                                        <p class="department-course-empty">Course information is not available yet.</p>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="faculty-empty">Department information for this faculty is not available yet.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php elseif ($databaseAvailable): ?>
        <p class="empty-state">Faculty information is not available yet.</p>
    <?php else: ?>
        <p class="empty-state">Program information is temporarily unavailable. Please try again later.</p>
    <?php endif; ?>
</section><section class="content-section courses-section" id="courses" aria-labelledby="courses-title">
            <div class="section-heading">
                <div><span class="section-kicker">FIND YOUR DIRECTION</span><h2 id="courses-title">Available Courses</h2></div>
                <span class="section-aside-label">COURSE DIRECTORY</span>
            </div>
            <?php if ($courses !== []): ?>
                <div class="course-list">
                    <?php foreach ($courses as $course): ?>
                        <article class="course-card">
                            <div class="course-symbol" aria-hidden="true"><svg viewBox="0 0 32 32" focusable="false"><path d="M6 7.5A3.5 3.5 0 0 1 9.5 4H26v21H9.5A3.5 3.5 0 0 0 6 28V7.5Zm0 0V28m5-18h10m-10 5h10" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/></svg></div>
                            <div class="course-details">
                                <span class="course-department"><?= $escape($course['department_name']) ?></span>
                                <h3><?= $escape($course['course_name']) ?></h3>
                                <?php if (!empty($course['description'])): ?><p><?= $escape($course['description']) ?></p><?php endif; ?>
                            </div>
                            <div class="course-meta"><span class="course-code"><?= $escape($course['course_code']) ?></span><?php if (!empty($course['duration'])): ?><span class="course-duration"><?= $escape($course['duration']) ?></span><?php endif; ?></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($databaseAvailable): ?>
                <p class="empty-state">Course information is not available right now.</p>
            <?php else: ?>
                <p class="empty-state">Course information is temporarily unavailable. Please try again later.</p>
            <?php endif; ?>
        </section>

        <section class="content-section benefits-section" id="why-choose" aria-labelledby="benefits-title">
            <div class="section-heading">
                <div><span class="section-kicker">A CLEARER PATH</span><h2 id="benefits-title">A helpful place to begin</h2></div>
                <span class="section-index" aria-hidden="true">02</span>
            </div>
            <div class="benefit-grid">
                <article class="benefit-card"><span class="benefit-number">01</span><h3>Find your field</h3><p>Browse academic departments and get a clear view of the areas of study available.</p></article>
                <article class="benefit-card"><span class="benefit-number">02</span><h3>Compare course details</h3><p>Review course names, codes, duration and department information in one place.</p></article>
                <article class="benefit-card"><span class="benefit-number">03</span><h3>Know your next step</h3><p>Use the program information to prepare for your academic registration journey.</p></article>
            </div>
        </section>

        <section class="callout-section" aria-labelledby="callout-title">
            <div>
                <span class="section-kicker">TAKE THE NEXT STEP</span>
                <h2 id="callout-title">Your future begins with a choice.</h2>
                <p>Explore the course directory and discover an academic direction that fits your goals.</p>
            </div>
        </section>

    </main>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>











