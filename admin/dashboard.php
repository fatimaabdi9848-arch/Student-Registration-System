<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_admin();
auth_start_session();
require_once __DIR__ . '/../config/db.php';
$adminId = (int) ($_SESSION['user_id'] ?? 0);
$adminSex = null;
$adminPicture = null;

if (!$conn instanceof mysqli || $adminId < 1) {
    http_response_code(503);
    $dashboardError = 'Dashboard information is temporarily unavailable. Please try again later.';
    $adminName = (string) ($_SESSION['name'] ?? 'Administrator');
    $statistics = null;
    $recentApplications = [];
} else {
    try {
        $adminStatement = $conn->prepare('SELECT FirstName, LastName, UserType, UserStatus, Sex, ProfilePicture FROM users WHERE user_id = ? LIMIT 1');
        $adminStatement->bind_param('i', $adminId);
        $adminStatement->execute();
        $adminStatement->bind_result($adminFirstName, $adminLastName, $databaseRole, $databaseStatus, $adminSex, $adminPicture);
        $adminFound = $adminStatement->fetch();
        $adminStatement->close();

        if (!$adminFound || $databaseRole !== 'Admin' || $databaseStatus !== 'Active') {
            auth_destroy_session();
            auth_start_session();
            $_SESSION['auth_notice'] = 'Your account is not authorized to access the Admin Dashboard.';
            auth_redirect('auth/login.php');
        }

        $adminName = trim((string) $adminFirstName . ' ' . (string) $adminLastName);
        $_SESSION['name'] = $adminName;

        $statsStatement = $conn->prepare(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE UserType = 'Student') AS total_students,
                (SELECT COUNT(*) FROM departments) AS total_departments,
                (SELECT COUNT(*) FROM courses) AS total_courses,
                (SELECT COUNT(*) FROM applications WHERE status = 'Pending') AS pending_applications"
        );
        $statsStatement->execute();
        $statsStatement->bind_result($totalStudents, $totalDepartments, $totalCourses, $pendingApplications);
        $statsStatement->fetch();
        $statsStatement->close();
        $statistics = [
            'students' => (int) $totalStudents,
            'departments' => (int) $totalDepartments,
            'courses' => (int) $totalCourses,
            'pending' => (int) $pendingApplications,
        ];

        $recentStatement = $conn->prepare(
            'SELECT a.application_id, u.FirstName, u.LastName, c.course_name, a.application_date, a.status
             FROM applications AS a
             INNER JOIN users AS u ON u.user_id = a.student_id
             INNER JOIN courses AS c ON c.course_id = a.course_id
             ORDER BY a.application_date DESC, a.application_id DESC
             LIMIT 5'
        );
        $recentStatement->execute();
        $recentStatement->bind_result($applicationId, $studentFirstName, $studentLastName, $courseName, $applicationDate, $applicationStatus);
        $recentApplications = [];
        while ($recentStatement->fetch()) {
            $recentApplications[] = [
                'id' => (int) $applicationId,
                'student' => trim((string) $studentFirstName . ' ' . (string) $studentLastName),
                'course' => (string) $courseName,
                'date' => (string) $applicationDate,
                'status' => (string) $applicationStatus,
            ];
        }
        $recentStatement->close();
        $dashboardError = '';
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System admin dashboard query failed.');
        http_response_code(503);
        $dashboardError = 'Dashboard information is temporarily unavailable. Please try again later.';
        $adminName = (string) ($_SESSION['name'] ?? 'Administrator');
        $statistics = null;
        $recentApplications = [];
    }
}

function dashboard_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashboard_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Date unavailable' : date('M j, Y', $timestamp);
}

$logoutUrl = dashboard_escape(auth_url('auth/logout.php'));
$websiteUrl = dashboard_escape(auth_url('index.php'));
$csrfToken = dashboard_escape(auth_csrf_token());
$adminDisplayName = dashboard_escape($adminName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>Admin Dashboard | Student Registration System</title>
    <link rel="stylesheet" href="<?= dashboard_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
    <a class="skip-link" href="#admin-main">Skip to dashboard content</a>
    <div class="admin-dashboard-shell">
        <aside class="admin-sidebar" aria-label="Admin navigation">
            <a class="admin-brand" href="<?= $websiteUrl ?>">
                <span class="admin-brand-mark" aria-hidden="true">SR</span>
                <span><strong>Student Registration</strong><small>Administration</small></span>
            </a>
            <nav class="admin-side-nav" aria-label="Dashboard sections">
                <span class="admin-nav-caption">WORKSPACE</span>
                <a class="admin-side-link is-current" href="<?= dashboard_escape(auth_url('admin/dashboard.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
                <a class="admin-side-link" href="<?= dashboard_escape(auth_url('admin/users.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">U</span><span>Users</span></a>
                <a class="admin-side-link" href="<?= dashboard_escape(auth_url('admin/departments.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Departments</span></a>
                <a class="admin-side-link" href="<?= dashboard_escape(auth_url('admin/courses.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">C</span><span>Courses</span></a>
                <a class="admin-side-link" href="<?= dashboard_escape(auth_url('admin/applications.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>Applications</span></a>
                <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
                <a class="admin-side-link" href="<?= $websiteUrl ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
            </nav>
            <form class="admin-sidebar-logout" action="<?= $logoutUrl ?>" method="post">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button>
            </form>
            <div class="admin-sidebar-foot">University administration portal</div>
        </aside>

        <div class="admin-dashboard-main">
            <header class="admin-topbar">
                <div>
                    <p class="admin-kicker">STUDENT SERVICES</p>
                    <h1>Dashboard</h1>
                </div>
                <div class="admin-account">
                    <?php $adminAvatar = auth_profile_avatar($adminPicture === null ? null : (string) $adminPicture, $adminSex === null ? null : (string) $adminSex, $adminName); ?>
                    <img class="admin-avatar admin-avatar-image" src="<?= dashboard_escape($adminAvatar['src']) ?>" alt="<?= dashboard_escape($adminAvatar['alt']) ?>">
                    <span class="admin-account-copy"><strong><?= $adminDisplayName ?></strong><small>Administrator</small></span>
                </div>
            </header>

            <main id="admin-main" class="admin-content">
                <section class="admin-welcome" aria-labelledby="admin-welcome-title">
                    <div><p class="admin-section-eyebrow">ADMINISTRATION OVERVIEW</p><h2 id="admin-welcome-title">Welcome, <?= $adminDisplayName ?></h2><p>Here is the latest overview of student registration activity.</p></div>
                </section>

                <?php if ($dashboardError !== ''): ?>
                    <div class="admin-alert" role="alert"><?= dashboard_escape($dashboardError) ?></div>
                <?php endif; ?>

                <section class="admin-stat-grid" aria-label="Registration statistics">
                    <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">ST</span><span>Total Students</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['students']) ?></strong><p>Student accounts</p></article>
                    <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">DP</span><span>Total Departments</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['departments']) ?></strong><p>Academic departments</p></article>
                    <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">CR</span><span>Total Courses</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['courses']) ?></strong><p>Available programs</p></article>
                    <article class="admin-stat-card admin-stat-card-pending"><div class="admin-stat-label"><span class="admin-stat-mark">AP</span><span>Pending Applications</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['pending']) ?></strong><p>Awaiting review</p></article>
                </section>

                <section class="admin-panel" aria-labelledby="recent-applications-title">
                    <div class="admin-panel-heading"><div><p class="admin-section-eyebrow">STUDENT INTAKE</p><h2 id="recent-applications-title">Recent Applications</h2></div><span class="admin-panel-note">Latest 5 submissions</span></div>
                    <?php if ($dashboardError !== ''): ?>
                        <p class="admin-empty-state">Application records are temporarily unavailable.</p>
                    <?php elseif ($recentApplications === []): ?>
                        <p class="admin-empty-state"><strong>No applications yet.</strong><br>New student applications will appear here.</p>
                    <?php else: ?>
                        <div class="admin-table-wrap">
                            <table class="admin-table">
                                <thead><tr><th scope="col">Application</th><th scope="col">Student</th><th scope="col">Course</th><th scope="col">Submitted</th><th scope="col">Status</th></tr></thead>
                                <tbody>
                                    <?php foreach ($recentApplications as $application): ?>
                                        <?php $statusClass = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $application['status'])); ?>
                                        <tr>
                                            <td data-label="Application">#<?= $application['id'] ?></td>
                                            <td data-label="Student"><?= dashboard_escape($application['student']) ?></td>
                                            <td data-label="Course"><?= dashboard_escape($application['course']) ?></td>
                                            <td data-label="Submitted"><?= dashboard_escape(dashboard_date($application['date'])) ?></td>
                                            <td data-label="Status"><span class="admin-status admin-status-<?= dashboard_escape($statusClass) ?>"><?= dashboard_escape($application['status']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
                <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Academic administration</span></footer>
            </main>
        </div>
    </div>
</body>
</html>




