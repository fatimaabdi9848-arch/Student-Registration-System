<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_student();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$studentId = (int) ($_SESSION['user_id'] ?? 0);
$studentName = (string) ($_SESSION['name'] ?? 'Student');
$statistics = null;
$recentApplications = [];
$dashboardError = '';
if (!$conn instanceof mysqli || $studentId < 1) {
    http_response_code(503);
    $dashboardError = 'Student dashboard information is temporarily unavailable. Please try again later.';
} else try {
    $accountCheck = $conn->prepare('SELECT FirstName, LastName, UserType, UserStatus, Sex, ProfilePicture FROM users WHERE user_id = ? LIMIT 1');
    $accountCheck->bind_param('i', $studentId);
    $accountCheck->execute();
    $accountCheck->bind_result($firstName, $lastName, $userType, $userStatus, $studentSex, $studentPicture);
    $accountIsActiveStudent = $accountCheck->fetch() && $userType === 'Student' && $userStatus === 'Active';
    $accountCheck->close();
    if (!$accountIsActiveStudent) {
        auth_destroy_session();
        auth_start_session();
        $_SESSION['auth_notice'] = 'An active student account is required to access the Student Dashboard.';
        auth_redirect('auth/login.php');
    }
    $studentName = trim((string) $firstName . ' ' . (string) $lastName);

    $summary = $conn->prepare(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed
         FROM applications WHERE student_id = ?"
    );
    $summary->bind_param('i', $studentId);
    $summary->execute();
    $summary->bind_result($totalApplications, $pendingApplications, $approvedApplications, $completedApplications);
    $summary->fetch();
    $summary->close();
    $statistics = [
        'total' => (int) $totalApplications,
        'pending' => (int) ($pendingApplications ?? 0),
        'approved' => (int) ($approvedApplications ?? 0),
        'completed' => (int) ($completedApplications ?? 0),
    ];

    $recentQuery = $conn->prepare(
        'SELECT c.course_name, c.course_code, a.application_date, a.status, a.remarks
         FROM applications AS a
         INNER JOIN courses AS c ON c.course_id = a.course_id
         WHERE a.student_id = ?
         ORDER BY a.application_date DESC, a.application_id DESC
         LIMIT 5'
    );
    $recentQuery->bind_param('i', $studentId);
    $recentQuery->execute();
    $recentQuery->bind_result($courseName, $courseCode, $applicationDate, $applicationStatus, $applicationRemarks);
    $recentApplications = [];
    while ($recentQuery->fetch()) {
        $recentApplications[] = [
            'course' => (string) $courseName,
            'code' => (string) $courseCode,
            'date' => (string) $applicationDate,
            'status' => (string) $applicationStatus,
            'remarks' => $applicationRemarks === null ? '' : (string) $applicationRemarks,
        ];
    }
    $recentQuery->close();
    $dashboardError = '';
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System student dashboard query failed.');
    http_response_code(503);
    $dashboardError = 'Student dashboard information is temporarily unavailable. Please try again later.';
}

function student_dashboard_escape(string $value): string
{
    return auth_escape($value);
}

function student_dashboard_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Date unavailable' : date('M j, Y', $timestamp);
}

function student_dashboard_status_class(string $status): string
{
    return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $status));
}

$csrf = student_dashboard_escape(auth_csrf_token());
$studentNameEscaped = student_dashboard_escape($studentName);
$websiteUrl = student_dashboard_escape(auth_url('index.php'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>Student Dashboard | Student Registration System</title>
    <link rel="stylesheet" href="<?= student_dashboard_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#student-main">Skip to dashboard content</a>
<?php $studentPortalHeading = 'Student Dashboard'; require __DIR__ . '/../includes/student_portal_header.php'; ?>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Student navigation">
        <a class="admin-brand" href="<?= $websiteUrl ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Student Portal</small></span></a>
        <nav class="admin-side-nav" aria-label="Student portal sections">
            <span class="admin-nav-caption">STUDENT PORTAL</span>
            <a class="admin-side-link is-current" href="<?= student_dashboard_escape(auth_url('student/dashboard.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link" href="<?= student_dashboard_escape(auth_url('student/apply.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">+</span><span>Apply for Course</span></a>
            <a class="admin-side-link" href="<?= student_dashboard_escape(auth_url('student/applications.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>My Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= $websiteUrl ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= student_dashboard_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">Student registration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <main id="student-main" class="admin-content">
            <section class="admin-welcome" aria-labelledby="student-welcome-title"><div><p class="admin-section-eyebrow">STUDENT SERVICES</p><h2 id="student-welcome-title">Welcome, <?= $studentNameEscaped ?></h2><p>Track your applications and explore your next academic step.</p></div><a class="admin-view-site" href="<?= student_dashboard_escape(auth_url('student/apply.php')) ?>">Apply for a course <span aria-hidden="true">→</span></a></section>
            <?php if ($dashboardError !== ''): ?><div class="admin-alert" role="alert"><?= student_dashboard_escape($dashboardError) ?></div><?php endif; ?>
            <section class="admin-stat-grid" aria-label="Your application summary">
                <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">AP</span><span>Total Applications</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['total']) ?></strong><p>Submitted by you</p></article>
                <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">PE</span><span>Pending</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['pending']) ?></strong><p>Awaiting review</p></article>
                <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">AP</span><span>Approved</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['approved']) ?></strong><p>Approved applications</p></article>
                <article class="admin-stat-card"><div class="admin-stat-label"><span class="admin-stat-mark">CO</span><span>Completed</span></div><strong><?= $statistics === null ? '—' : number_format($statistics['completed']) ?></strong><p>Completed applications</p></article>
            </section>
            <section class="admin-panel" aria-labelledby="student-recent-title">
                <div class="admin-panel-heading"><div><p class="admin-section-eyebrow">YOUR RECORDS</p><h2 id="student-recent-title">Recent Applications</h2></div><a class="users-action-link" href="<?= student_dashboard_escape(auth_url('student/applications.php')) ?>">View all</a></div>
                <?php if ($dashboardError !== ''): ?>
                    <p class="admin-empty-state">Your application records are temporarily unavailable.</p>
                <?php elseif ($recentApplications === []): ?>
                    <p class="admin-empty-state"><strong>You have not submitted an application yet.</strong><br>Choose a course to begin your application.</p>
                <?php else: ?>
                    <div class="admin-table-wrap"><table class="admin-table">
                        <thead><tr><th scope="col">Course</th><th scope="col">Application Date</th><th scope="col">Status</th><th scope="col">Remarks</th></tr></thead>
                        <tbody><?php foreach ($recentApplications as $application): ?>
                            <tr><td data-label="Course"><?= student_dashboard_escape($application['course'] . ' (' . $application['code'] . ')') ?></td><td data-label="Application Date"><?= student_dashboard_escape(student_dashboard_date($application['date'])) ?></td><td data-label="Status"><span class="admin-status admin-status-<?= student_dashboard_escape(student_dashboard_status_class($application['status'])) ?>"><?= student_dashboard_escape($application['status']) ?></span></td><td data-label="Remarks"><?= student_dashboard_escape($application['remarks'] !== '' ? $application['remarks'] : '—') ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
            </section>
            <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Student portal</span></footer>
        </main>
    </div>
</div>
</body>
</html>
