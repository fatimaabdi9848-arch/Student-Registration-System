<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_student();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$studentId = (int) ($_SESSION['user_id'] ?? 0);
$studentName = (string) ($_SESSION['name'] ?? 'Student');
$pageError = '';
$applications = [];
if (!$conn instanceof mysqli || $studentId < 1) {
    http_response_code(503);
    $pageError = 'Your applications are temporarily unavailable. Please try again later.';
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
        $_SESSION['auth_notice'] = 'An active student account is required to view applications.';
        auth_redirect('auth/login.php');
    }
    $studentName = trim((string) $firstName . ' ' . (string) $lastName);

    $applicationQuery = $conn->prepare(
        'SELECT a.application_id, c.course_name, c.course_code, a.application_date, a.status, a.remarks
         FROM applications AS a
         INNER JOIN courses AS c ON c.course_id = a.course_id
         WHERE a.student_id = ?
         ORDER BY a.application_date DESC, a.application_id DESC'
    );
    $applicationQuery->bind_param('i', $studentId);
    $applicationQuery->execute();
    $applicationQuery->bind_result($applicationId, $courseName, $courseCode, $applicationDate, $applicationStatus, $applicationRemarks);
    $applications = [];
    while ($applicationQuery->fetch()) {
        $applications[] = [
            'id' => (int) $applicationId,
            'course' => (string) $courseName,
            'code' => (string) $courseCode,
            'date' => (string) $applicationDate,
            'status' => (string) $applicationStatus,
            'remarks' => $applicationRemarks === null ? '' : (string) $applicationRemarks,
        ];
    }
    $applicationQuery->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System student applications query failed.');
    http_response_code(503);
    $pageError = 'Your application records are temporarily unavailable. Please try again later.';
}

function student_applications_escape(string $value): string
{
    return auth_escape($value);
}

function student_applications_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Date unavailable' : date('M j, Y', $timestamp);
}

function student_applications_status_class(string $status): string
{
    return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $status));
}

$notice = (string) ($_SESSION['student_notice'] ?? '');
unset($_SESSION['student_notice']);
$csrf = student_applications_escape(auth_csrf_token());
$studentNameEscaped = student_applications_escape($studentName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>My Applications | Student Registration System</title>
    <link rel="stylesheet" href="<?= student_applications_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#applications-main">Skip to your applications</a>
<?php $studentPortalHeading = 'My Applications'; require __DIR__ . '/../includes/student_portal_header.php'; ?>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Student navigation">
        <a class="admin-brand" href="<?= student_applications_escape(auth_url('index.php')) ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Student Portal</small></span></a>
        <nav class="admin-side-nav" aria-label="Student portal sections">
            <span class="admin-nav-caption">STUDENT PORTAL</span>
            <a class="admin-side-link" href="<?= student_applications_escape(auth_url('student/dashboard.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link" href="<?= student_applications_escape(auth_url('student/apply.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">+</span><span>Apply for Course</span></a>
            <a class="admin-side-link is-current" href="<?= student_applications_escape(auth_url('student/applications.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>My Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= student_applications_escape(auth_url('index.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= student_applications_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">Student registration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <main id="applications-main" class="admin-content">
            <?php if ($notice !== ''): ?><div class="users-notice" role="status"><?= student_applications_escape($notice) ?></div><?php endif; ?>
            <?php if ($pageError !== ''): ?><div class="admin-alert" role="alert"><?= student_applications_escape($pageError) ?></div><?php endif; ?>
            <section class="admin-welcome"><div><p class="admin-section-eyebrow">YOUR RECORDS</p><h2>My Applications</h2><p>Review the courses you have applied for and their current status.</p></div><a class="admin-view-site" href="<?= student_applications_escape(auth_url('student/apply.php')) ?>">Apply for a course <span aria-hidden="true">→</span></a></section>
            <section class="admin-panel" aria-label="Your applications">
                <?php if ($pageError !== ''): ?>
                    <p class="admin-empty-state">Your application records are temporarily unavailable.</p>
                <?php elseif ($applications === []): ?>
                    <p class="admin-empty-state"><strong>You have not submitted an application yet.</strong><br>When you apply for a course, its status and remarks will appear here.</p>
                <?php else: ?>
                    <div class="admin-table-wrap"><table class="admin-table student-applications-table">
                        <thead><tr><th scope="col">Application ID</th><th scope="col">Course</th><th scope="col">Application Date</th><th scope="col">Status</th><th scope="col">Remarks</th></tr></thead>
                        <tbody><?php foreach ($applications as $application): ?>
                            <tr><td data-label="Application ID">#<?= $application['id'] ?></td><td data-label="Course"><?= student_applications_escape($application['course'] . ' (' . $application['code'] . ')') ?></td><td data-label="Application Date"><?= student_applications_escape(student_applications_date($application['date'])) ?></td><td data-label="Status"><span class="admin-status admin-status-<?= student_applications_escape(student_applications_status_class($application['status'])) ?>"><?= student_applications_escape($application['status']) ?></span></td><td data-label="Remarks"><?= student_applications_escape($application['remarks'] !== '' ? $application['remarks'] : '—') ?></td></tr>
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
