<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_admin();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$adminId = (int) ($_SESSION['user_id'] ?? 0);
if (!$conn instanceof mysqli || $adminId < 1) {
    http_response_code(503);
    exit('Application management is temporarily unavailable. Please try again later.');
}

try {
    $adminCheck = $conn->prepare('SELECT UserType, UserStatus, Sex, ProfilePicture FROM users WHERE user_id = ? LIMIT 1');
    $adminCheck->bind_param('i', $adminId);
    $adminCheck->execute();
    $adminCheck->bind_result($currentRole, $currentStatus, $adminSex, $adminPicture);
    $activeAdmin = $adminCheck->fetch() && $currentRole === 'Admin' && $currentStatus === 'Active';
    $adminCheck->close();
    if (!$activeAdmin) {
        auth_destroy_session();
        auth_start_session();
        $_SESSION['auth_notice'] = 'Your account is not authorized to manage applications.';
        auth_redirect('auth/login.php');
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System application access check failed.');
    http_response_code(503);
    exit('Application management is temporarily unavailable. Please try again later.');
}

function application_escape(string $value): string
{
    return auth_escape($value);
}

function application_valid_id(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : 0;
}

function application_display_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Date unavailable' : date('M j, Y g:i A', $timestamp);
}

function application_status_class(string $status): string
{
    return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $status));
}

$validStatuses = ['Pending', 'Approved', 'Rejected', 'Completed'];
$errors = [];
$notice = (string) ($_SESSION['application_notice'] ?? '');
unset($_SESSION['application_notice']);
$applicationId = application_valid_id($_GET['view'] ?? $_GET['manage'] ?? 0);
$requestedMode = $applicationId > 0 ? (isset($_GET['manage']) ? 'manage' : 'details') : 'list';
$mode = $requestedMode;
$formValues = ['status' => '', 'remarks' => ''];
$currentApplication = null;
$pageError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $postedId = application_valid_id($_POST['application_id'] ?? 0);
    $applicationId = $postedId;
    $mode = 'manage';
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'This form expired. Refresh the page and try again.';
    } elseif ($action !== 'update') {
        $errors[] = 'That application action is not available.';
    } elseif ($postedId < 1) {
        $errors[] = 'Select a valid application.';
    } else {
        $requestedStatus = trim((string) ($_POST['status'] ?? ''));
        $remarks = trim((string) ($_POST['remarks'] ?? ''));
        $formValues = ['status' => $requestedStatus, 'remarks' => $remarks];
        if (!in_array($requestedStatus, $validStatuses, true)) $errors[] = 'Select a valid application status.';
        if (mb_strlen($remarks) > 10000) $errors[] = 'Remarks must be 10,000 characters or fewer.';

        $transactionStarted = false;
        if ($errors === []) {
            try {
                $conn->begin_transaction();
                $transactionStarted = true;
                $lock = $conn->prepare('SELECT student_id, status FROM applications WHERE application_id = ? LIMIT 1 FOR UPDATE');
                $lock->bind_param('i', $postedId);
                $lock->execute();
                $lock->bind_result($lockedStudentId, $oldStatus);
                if (!$lock->fetch()) {
                    $errors[] = 'The selected application could not be found.';
                    $lock->close();
                } else {
                    $studentId = (int) $lockedStudentId;
                    $oldStatus = (string) $oldStatus;
                    $lock->close();

                    $allowedTransitions = [
                        'Pending' => ['Pending', 'Approved', 'Rejected'],
                        'Approved' => ['Approved', 'Completed'],
                        'Rejected' => ['Rejected'],
                        'Completed' => ['Completed'],
                    ];
                    if (!in_array($oldStatus, $validStatuses, true) || !in_array($requestedStatus, $allowedTransitions[$oldStatus] ?? [], true)) {
                        $errors[] = 'That status change is not allowed. Rejected and Completed applications cannot be reopened.';
                    }

                    if ($errors === [] && $oldStatus === 'Pending' && $requestedStatus === 'Approved') {
                        // Serialize approvals for the same student before checking other unfinished applications.
                        $studentLock = $conn->prepare('SELECT user_id FROM users WHERE user_id = ? LIMIT 1 FOR UPDATE');
                        $studentLock->bind_param('i', $studentId);
                        $studentLock->execute();
                        $studentLock->bind_result($lockedUserId);
                        $studentExists = $studentLock->fetch();
                        $studentLock->close();
                        if (!$studentExists) {
                            $errors[] = 'The student associated with this application could not be found.';
                        } else {
                            $unfinishedCheck = $conn->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ? AND application_id <> ? AND status IN ('Pending', 'Approved')");
                            $unfinishedCheck->bind_param('ii', $studentId, $postedId);
                            $unfinishedCheck->execute();
                            $unfinishedCheck->bind_result($otherUnfinishedCount);
                            $unfinishedCheck->fetch();
                            $unfinishedCheck->close();
                            if ((int) $otherUnfinishedCount > 0) {
                                $errors[] = 'This application cannot be approved while the student has another Pending or Approved application.';
                            }
                        }
                    }

                    if ($errors === []) {
                        $remarksValue = $remarks === '' ? null : $remarks;
                        $update = $conn->prepare('UPDATE applications SET status = ?, remarks = ? WHERE application_id = ?');
                        $update->bind_param('ssi', $requestedStatus, $remarksValue, $postedId);
                        $update->execute();
                        $update->close();
                        $conn->commit();
                        $transactionStarted = false;
                        $_SESSION['application_notice'] = 'Application updated successfully.';
                        auth_redirect('admin/applications.php?manage=' . $postedId);
                    }
                }
                if ($transactionStarted) {
                    $conn->rollback();
                    $transactionStarted = false;
                }
            } catch (Throwable $exception) {
                if ($transactionStarted) {
                    try { $conn->rollback(); } catch (Throwable $rollbackException) { error_log('Application transaction rollback failed.'); }
                }
                error_log('Student Registration System application update failed.');
                $errors[] = 'The application change could not be completed. Please review the details and try again.';
            }
        }
    }
}

if (($mode === 'details' || $mode === 'manage') && $applicationId > 0) {
    try {
        $detailQuery = $conn->prepare(
            'SELECT a.application_id, a.student_id, a.course_id, a.application_date, a.status, a.remarks,
                    u.FirstName, u.LastName, u.Username, u.Email, u.Phone,
                    c.course_name, c.course_code, d.department_name
             FROM applications AS a
             INNER JOIN users AS u ON u.user_id = a.student_id
             INNER JOIN courses AS c ON c.course_id = a.course_id
             INNER JOIN departments AS d ON d.department_id = c.department_id
             WHERE a.application_id = ? LIMIT 1'
        );
        $detailQuery->bind_param('i', $applicationId);
        $detailQuery->execute();
        $detailQuery->bind_result($detailId, $detailStudentId, $detailCourseId, $detailDate, $detailStatus, $detailRemarks, $detailFirstName, $detailLastName, $detailUsername, $detailEmail, $detailPhone, $detailCourseName, $detailCourseCode, $detailDepartmentName);
        if ($detailQuery->fetch()) {
            $currentApplication = [
                'id' => (int) $detailId,
                'student_id' => (int) $detailStudentId,
                'course_id' => (int) $detailCourseId,
                'student' => trim((string) $detailFirstName . ' ' . (string) $detailLastName),
                'username' => (string) $detailUsername,
                'email' => (string) $detailEmail,
                'phone' => $detailPhone === null ? '' : (string) $detailPhone,
                'course' => (string) $detailCourseName,
                'code' => (string) $detailCourseCode,
                'department' => (string) $detailDepartmentName,
                'date' => (string) $detailDate,
                'status' => (string) $detailStatus,
                'remarks' => $detailRemarks === null ? '' : (string) $detailRemarks,
            ];
            if ($mode === 'manage' && $errors === [] && $formValues['status'] === '') {
                $formValues = ['status' => $currentApplication['status'], 'remarks' => $currentApplication['remarks']];
            }
        } else {
            $errors[] = 'The selected application could not be found.';
            $mode = 'list';
        }
        $detailQuery->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System application details lookup failed.');
        $errors[] = 'Application details are temporarily unavailable. Please try again later.';
        $mode = 'list';
    }
}

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$statusFilter = (string) ($_GET['status'] ?? '');
if (!in_array($statusFilter, ['', 'Pending', 'Approved', 'Rejected', 'Completed'], true)) $statusFilter = '';
$courseFilter = application_valid_id($_GET['course'] ?? 0);
$courseOptions = [];
$applications = [];
$totalApplications = 0;
$currentPage = max(1, application_valid_id($_GET['page'] ?? 1));
$perPage = 20;

if ($mode === 'list') {
    try {
        $courseQuery = $conn->prepare('SELECT course_id, course_name, course_code FROM courses ORDER BY course_name');
        $courseQuery->execute();
        $courseQuery->bind_result($courseOptionId, $courseOptionName, $courseOptionCode);
        while ($courseQuery->fetch()) {
            $courseOptions[(int) $courseOptionId] = ['name' => (string) $courseOptionName, 'code' => (string) $courseOptionCode];
        }
        $courseQuery->close();
        if ($courseFilter > 0 && !isset($courseOptions[$courseFilter])) $courseFilter = 0;

        $listQuery = $conn->prepare(
            'SELECT a.application_id, a.application_date, a.status, a.remarks,
                    u.FirstName, u.LastName, u.Username, c.course_name, c.course_code, c.course_id
             FROM applications AS a
             INNER JOIN users AS u ON u.user_id = a.student_id
             INNER JOIN courses AS c ON c.course_id = a.course_id
             ORDER BY a.application_date DESC, a.application_id DESC'
        );
        $listQuery->execute();
        $listQuery->bind_result($rowId, $rowDate, $rowStatus, $rowRemarks, $rowFirstName, $rowLastName, $rowUsername, $rowCourseName, $rowCourseCode, $rowCourseId);
        while ($listQuery->fetch()) {
            $studentName = trim((string) $rowFirstName . ' ' . (string) $rowLastName);
            if ($search !== '') {
                $idMatches = ctype_digit($search) && (string) $rowId === ltrim($search, '0');
                $nameMatches = mb_stripos($studentName, $search) !== false;
                $usernameMatches = mb_stripos((string) $rowUsername, $search) !== false;
                if (!$idMatches && !$nameMatches && !$usernameMatches) continue;
            }
            if ($statusFilter !== '' && $rowStatus !== $statusFilter) continue;
            if ($courseFilter > 0 && (int) $rowCourseId !== $courseFilter) continue;
            $applications[] = [
                'id' => (int) $rowId,
                'student' => $studentName,
                'username' => (string) $rowUsername,
                'course' => (string) $rowCourseName,
                'code' => (string) $rowCourseCode,
                'date' => (string) $rowDate,
                'status' => (string) $rowStatus,
                'remarks' => $rowRemarks === null ? '' : (string) $rowRemarks,
            ];
        }
        $listQuery->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System application list query failed.');
        $pageError = 'Application records are temporarily unavailable. Please try again later.';
        $applications = [];
    }
}
$totalApplications = count($applications);
$totalPages = max(1, (int) ceil($totalApplications / $perPage));
$currentPage = min($currentPage, $totalPages);
$applications = array_slice($applications, ($currentPage - 1) * $perPage, $perPage);
$queryBase = ['q' => $search, 'status' => $statusFilter, 'course' => $courseFilter ?: ''];
$adminName = application_escape((string) ($_SESSION['name'] ?? 'Administrator'));
$csrf = application_escape(auth_csrf_token());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>Application Management | Student Registration System</title>
    <link rel="stylesheet" href="<?= application_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#applications-main">Skip to application management</a>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Admin navigation">
        <a class="admin-brand" href="<?= application_escape(auth_url('index.php')) ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Administration</small></span></a>
        <nav class="admin-side-nav" aria-label="Dashboard sections">
            <span class="admin-nav-caption">WORKSPACE</span>
            <a class="admin-side-link" href="<?= application_escape(auth_url('admin/dashboard.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link" href="<?= application_escape(auth_url('admin/users.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">U</span><span>Users</span></a>
            <a class="admin-side-link" href="<?= application_escape(auth_url('admin/departments.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Departments</span></a>
            <a class="admin-side-link" href="<?= application_escape(auth_url('admin/courses.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">C</span><span>Courses</span></a>
            <a class="admin-side-link is-current" href="<?= application_escape(auth_url('admin/applications.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= application_escape(auth_url('index.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= application_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">University administration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <?php $adminAvatar = auth_profile_avatar($adminPicture === null ? null : (string) $adminPicture, $adminSex === null ? null : (string) $adminSex, $adminName); ?>
        <header class="admin-topbar"><div><p class="admin-kicker">ADMINISTRATION</p><h1>Application Management</h1></div><div class="admin-account"><img class="admin-avatar admin-avatar-image" src="<?= application_escape($adminAvatar['src']) ?>" alt="<?= application_escape($adminAvatar['alt']) ?>"><span class="admin-account-copy"><strong><?= $adminName ?></strong><small>Administrator</small></span><a class="admin-view-site" href="<?= application_escape(auth_url('admin/dashboard.php')) ?>">Dashboard</a></div></header>
        <main id="applications-main" class="admin-content department-management-content">
            <?php if ($notice !== ''): ?><div class="users-notice" role="status"><?= application_escape($notice) ?></div><?php endif; ?>
            <?php if ($errors !== []): ?><div class="admin-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= application_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <?php if ($pageError !== ''): ?><div class="admin-alert" role="alert"><?= application_escape($pageError) ?></div><?php endif; ?>
            <?php if ($mode === 'list'): ?>
                <section class="admin-welcome department-welcome">
                    <div><p class="admin-section-eyebrow">STUDENT INTAKE</p><h2>Manage applications</h2><p>Review student submissions and maintain their application status.</p></div>
                    <span class="users-result-count"><?= number_format($totalApplications) ?> applications</span>
                </section>
                <section class="users-directory-panel" aria-labelledby="application-list-title">
                    <div class="users-directory-heading"><div><p class="admin-section-eyebrow">APPLICATION RECORDS</p><h2 id="application-list-title">Applications</h2></div><span><?= number_format($totalApplications) ?> matching</span></div>
                    <form class="users-filter-form department-filter-form application-filter-form" method="get" action="<?= application_escape(auth_url('admin/applications.php')) ?>">
                        <label class="users-search-field">Search<input type="search" name="q" value="<?= application_escape($search) ?>" placeholder="ID, student name, or username"></label>
                        <label>Status<select name="status"><option value="">All statuses</option><?php foreach ($validStatuses as $status): ?><option value="<?= application_escape($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= application_escape($status) ?></option><?php endforeach; ?></select></label>
                        <label>Course<select name="course"><option value="">All courses</option><?php foreach ($courseOptions as $id => $course): ?><option value="<?= $id ?>" <?= $courseFilter === $id ? 'selected' : '' ?>><?= application_escape($course['name'] . ' (' . $course['code'] . ')') ?></option><?php endforeach; ?></select></label>
                        <div class="users-filter-actions"><button class="admin-top-logout" type="submit">Apply Filters</button><a href="<?= application_escape(auth_url('admin/applications.php')) ?>">Clear</a></div>
                    </form>
                    <?php if ($pageError !== ''): ?>
                        <p class="admin-empty-state">Application records are temporarily unavailable.</p>
                    <?php elseif ($applications === []): ?>
                        <p class="admin-empty-state"><strong>No matching applications.</strong><br>Adjust the search or filters and try again.</p>
                    <?php else: ?>
                        <div class="department-table-wrap"><table class="department-table application-table">
                            <thead><tr><th>Application ID</th><th>Student</th><th>Username</th><th>Course</th><th>Course Code</th><th>Application Date</th><th>Status</th><th>Remarks</th><th>Actions</th></tr></thead>
                            <tbody><?php foreach ($applications as $application): ?>
                                <tr>
                                    <td data-label="Application ID">#<?= $application['id'] ?></td>
                                    <td data-label="Student Name"><?= application_escape($application['student']) ?></td>
                                    <td data-label="Username"><?= application_escape($application['username']) ?></td>
                                    <td data-label="Course Name"><?= application_escape($application['course']) ?></td>
                                    <td data-label="Course Code"><?= application_escape($application['code']) ?></td>
                                    <td data-label="Application Date"><?= application_escape(application_display_date($application['date'])) ?></td>
                                    <td data-label="Status"><span class="admin-status admin-status-<?= application_escape(application_status_class($application['status'])) ?>"><?= application_escape($application['status']) ?></span></td>
                                    <td data-label="Remarks" class="application-remarks-cell"><?= application_escape($application['remarks'] !== '' ? $application['remarks'] : '—') ?></td>
                                    <td data-label="Actions" class="department-actions-cell"><a class="users-action-link" href="<?= application_escape(auth_url('admin/applications.php?view=' . $application['id'])) ?>">View Details</a><a class="users-action-link" href="<?= application_escape(auth_url('admin/applications.php?manage=' . $application['id'])) ?>">Manage</a></td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                        <?php if ($totalPages > 1): ?><nav class="users-pagination" aria-label="Application list pages"><span>Page <?= $currentPage ?> of <?= $totalPages ?></span><div><?php if ($currentPage > 1): ?><a href="<?= application_escape(auth_url('admin/applications.php?' . http_build_query($queryBase + ['page' => $currentPage - 1]))) ?>">Previous</a><?php endif; ?><?php if ($currentPage < $totalPages): ?><a href="<?= application_escape(auth_url('admin/applications.php?' . http_build_query($queryBase + ['page' => $currentPage + 1]))) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php elseif ($currentApplication !== null && $mode === 'details'): ?>
                <section class="admin-welcome department-welcome application-form-heading"><div><p class="admin-section-eyebrow">STUDENT INTAKE</p><h2>Application Details</h2><p>Review the student, course, and current application information.</p></div><a class="users-back-button" href="<?= application_escape(auth_url('admin/applications.php')) ?>">Back to Applications</a></section>
                <section class="users-form-panel application-detail-panel" aria-label="Application details">
                    <div class="application-detail-grid">
                        <div><span>Application ID</span><strong>#<?= $currentApplication['id'] ?></strong></div>
                        <div><span>Student Name</span><strong><?= application_escape($currentApplication['student']) ?></strong></div>
                        <div><span>Username</span><strong><?= application_escape($currentApplication['username']) ?></strong></div>
                        <div><span>Email</span><strong><?= application_escape($currentApplication['email']) ?></strong></div>
                        <div><span>Phone</span><strong><?= application_escape($currentApplication['phone'] !== '' ? $currentApplication['phone'] : 'Not provided') ?></strong></div>
                        <div><span>Course</span><strong><?= application_escape($currentApplication['course'] . ' (' . $currentApplication['code'] . ')') ?></strong></div>
                        <div><span>Department</span><strong><?= application_escape($currentApplication['department']) ?></strong></div>
                        <div><span>Application Date</span><strong><?= application_escape(application_display_date($currentApplication['date'])) ?></strong></div>
                        <div><span>Current Status</span><strong><span class="admin-status admin-status-<?= application_escape(application_status_class($currentApplication['status'])) ?>"><?= application_escape($currentApplication['status']) ?></span></strong></div>
                        <div class="application-detail-wide"><span>Remarks</span><p><?= nl2br(application_escape($currentApplication['remarks'] !== '' ? $currentApplication['remarks'] : 'No remarks recorded.')) ?></p></div>
                    </div>
                    <div class="users-form-actions"><a class="users-action-link" href="<?= application_escape(auth_url('admin/applications.php?manage=' . $currentApplication['id'])) ?>">Manage Application</a><a class="users-back-button" href="<?= application_escape(auth_url('admin/applications.php')) ?>">Back to Applications</a></div>
                </section>
            <?php elseif ($currentApplication !== null && $mode === 'manage'): ?>
                <?php
                    $allowedStatuses = [
                        'Pending' => ['Pending', 'Approved', 'Rejected'],
                        'Approved' => ['Approved', 'Completed'],
                        'Rejected' => ['Rejected'],
                        'Completed' => ['Completed'],
                    ][$currentApplication['status']] ?? [$currentApplication['status']];
                ?>
                <section class="admin-welcome department-welcome application-form-heading"><div><p class="admin-section-eyebrow">STUDENT INTAKE</p><h2>Manage Application #<?= $currentApplication['id'] ?></h2><p><?= application_escape($currentApplication['student'] . ' · ' . $currentApplication['course']) ?></p></div><a class="users-back-button" href="<?= application_escape(auth_url('admin/applications.php')) ?>">Cancel / Back to Applications</a></section>
                <section class="users-form-panel department-form-panel application-manage-panel" aria-label="Manage application form">
                    <form class="users-form" method="post" action="<?= application_escape(auth_url('admin/applications.php?manage=' . $currentApplication['id'])) ?>">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="application_id" value="<?= $currentApplication['id'] ?>">
                        <div class="department-form-grid application-manage-grid">
                            <label>Application Status<select name="status" required><?php foreach ($allowedStatuses as $status): ?><option value="<?= application_escape($status) ?>" <?= $formValues['status'] === $status ? 'selected' : '' ?>><?= application_escape($status) ?></option><?php endforeach; ?></select></label>
                            <label class="department-description-field">Remarks<textarea name="remarks" rows="6" maxlength="10000" placeholder="Add an administrative note about this application."><?= application_escape($formValues['remarks']) ?></textarea></label>
                        </div>
                        <p class="application-workflow-note">Workflow: Pending may be approved or rejected; Approved may be completed. Rejected and Completed applications cannot be reopened.</p>
                        <div class="users-form-actions"><button class="auth-button" type="submit">Save Application</button><a class="users-back-button" href="<?= application_escape(auth_url('admin/applications.php')) ?>">Cancel / Back</a></div>
                    </form>
                </section>
            <?php else: ?>
                <section class="admin-welcome department-welcome"><div><p class="admin-section-eyebrow">STUDENT INTAKE</p><h2>Application unavailable</h2><p>Return to the list and choose an application to view or manage.</p></div><a class="users-back-button" href="<?= application_escape(auth_url('admin/applications.php')) ?>">Back to Applications</a></section>
            <?php endif; ?>
            <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Academic administration</span></footer>
        </main>
    </div>
</div>
</body>
</html>
