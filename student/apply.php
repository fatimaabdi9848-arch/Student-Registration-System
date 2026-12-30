<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_student();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$studentId = (int) ($_SESSION['user_id'] ?? 0);
$studentName = (string) ($_SESSION['name'] ?? 'Student');
$errors = [];
$selectedCourseId = 0;
$courses = [];
$pageError = '';
$studentBecameInactive = false;
$studentAccessVerified = false;
if (!$conn instanceof mysqli || $studentId < 1) {
    http_response_code(503);
    $pageError = 'Course applications are temporarily unavailable. Please try again later.';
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
        $_SESSION['auth_notice'] = 'An active student account is required to apply for a course.';
        auth_redirect('auth/login.php');
    }
    $studentName = trim((string) $firstName . ' ' . (string) $lastName);
    $studentAccessVerified = true;
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System student account check failed.');
    http_response_code(503);
    $pageError = 'Course applications are temporarily unavailable. Please try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $studentAccessVerified) {
    $rawCourseId = trim((string) ($_POST['course_id'] ?? ''));
    $validatedCourseId = filter_var($rawCourseId, FILTER_VALIDATE_INT);
    $selectedCourseId = $validatedCourseId !== false && $validatedCourseId > 0 ? (int) $validatedCourseId : 0;
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'This form expired. Refresh the page and try again.';
    } elseif ($selectedCourseId < 1) {
        $errors[] = 'Select an active course to continue.';
    } else {
        $transactionStarted = false;
        try {
            $conn->begin_transaction();
            $transactionStarted = true;

            // Lock the student's row so simultaneous submissions serialize before checking unfinished applications.
            $studentLock = $conn->prepare('SELECT UserType, UserStatus FROM users WHERE user_id = ? LIMIT 1 FOR UPDATE');
            $studentLock->bind_param('i', $studentId);
            $studentLock->execute();
            $studentLock->bind_result($lockedUserType, $lockedUserStatus);
            $studentIsActive = $studentLock->fetch() && $lockedUserType === 'Student' && $lockedUserStatus === 'Active';
            $studentLock->close();
            if (!$studentIsActive) {
                $studentBecameInactive = true;
                $errors[] = 'Your account is no longer active. Please sign in again.';
            }

            if ($errors === []) {
                $courseCheck = $conn->prepare("SELECT course_id FROM courses WHERE course_id = ? AND status = 'Active' LIMIT 1 FOR UPDATE");
                $courseCheck->bind_param('i', $selectedCourseId);
                $courseCheck->execute();
                $courseCheck->bind_result($activeCourseId);
                $courseIsActive = $courseCheck->fetch();
                $courseCheck->close();
                if (!$courseIsActive) $errors[] = 'That course is no longer available. Select an active course.';
            }

            if ($errors === []) {
                $unfinishedCheck = $conn->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ? AND status IN ('Pending', 'Approved')");
                $unfinishedCheck->bind_param('i', $studentId);
                $unfinishedCheck->execute();
                $unfinishedCheck->bind_result($unfinishedCount);
                $unfinishedCheck->fetch();
                $unfinishedCheck->close();
                if ((int) $unfinishedCount > 0) {
                    $errors[] = 'You already have an unfinished application. You can apply again after it is Completed or Rejected.';
                }
            }

            if ($errors === []) {
                $pendingStatus = 'Pending';
                $insert = $conn->prepare('INSERT INTO applications (student_id, course_id, status) VALUES (?, ?, ?)');
                $insert->bind_param('iis', $studentId, $selectedCourseId, $pendingStatus);
                $insert->execute();
                $insert->close();
                $conn->commit();
                $transactionStarted = false;
                $_SESSION['student_notice'] = 'Your course application was submitted and is Pending review.';
                auth_redirect('student/applications.php');
            }

            if ($transactionStarted) {
                $conn->rollback();
                $transactionStarted = false;
            }
        } catch (Throwable $exception) {
            if ($transactionStarted) {
                try { $conn->rollback(); } catch (Throwable $rollbackException) { error_log('Student application rollback failed.'); }
            }
            error_log('Student Registration System application submission failed.');
            $errors[] = 'Your application could not be submitted. Please try again later.';
        }
        if ($studentBecameInactive) {
            auth_destroy_session();
            auth_start_session();
            $_SESSION['auth_notice'] = 'Your account is no longer active. Please sign in again.';
            auth_redirect('auth/login.php');
        }
    }
}

if ($studentAccessVerified) try {
    $courseQuery = $conn->prepare("SELECT c.course_id, c.course_name, c.course_code, c.duration, d.department_name FROM courses AS c INNER JOIN departments AS d ON d.department_id = c.department_id WHERE c.status = 'Active' ORDER BY d.department_name, c.course_name");
    $courseQuery->execute();
    $courseQuery->bind_result($courseId, $courseName, $courseCode, $courseDuration, $departmentName);
    while ($courseQuery->fetch()) {
        $courses[] = ['id' => (int) $courseId, 'name' => (string) $courseName, 'code' => (string) $courseCode, 'duration' => $courseDuration === null ? '' : (string) $courseDuration, 'department' => (string) $departmentName];
    }
    $courseQuery->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System active course lookup failed.');
    $pageError = 'Active courses are temporarily unavailable. Please try again later.';
    $courses = [];
}

function student_apply_escape(string $value): string
{
    return auth_escape($value);
}

$csrf = student_apply_escape(auth_csrf_token());
$studentNameEscaped = student_apply_escape($studentName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>Apply for a Course | Student Registration System</title>
    <link rel="stylesheet" href="<?= student_apply_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#apply-main">Skip to course application</a>
<?php $studentPortalHeading = 'Apply for a Course'; require __DIR__ . '/../includes/student_portal_header.php'; ?>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Student navigation">
        <a class="admin-brand" href="<?= student_apply_escape(auth_url('index.php')) ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Student Portal</small></span></a>
        <nav class="admin-side-nav" aria-label="Student portal sections">
            <span class="admin-nav-caption">STUDENT PORTAL</span>
            <a class="admin-side-link" href="<?= student_apply_escape(auth_url('student/dashboard.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link is-current" href="<?= student_apply_escape(auth_url('student/apply.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">+</span><span>Apply for Course</span></a>
            <a class="admin-side-link" href="<?= student_apply_escape(auth_url('student/applications.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>My Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= student_apply_escape(auth_url('index.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= student_apply_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">Student registration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <main id="apply-main" class="admin-content">
            <section class="admin-welcome"><div><p class="admin-section-eyebrow">COURSE APPLICATION</p><h2>Choose your course</h2><p>Applications are submitted for review and begin with Pending status.</p></div></section>
            <?php if ($errors !== []): ?><div class="admin-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= student_apply_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <?php if ($pageError !== ''): ?><div class="admin-alert" role="alert"><?= student_apply_escape($pageError) ?></div><?php endif; ?>
            <section class="users-form-panel department-form-panel" aria-label="Course application form">
                <?php if ($pageError !== ''): ?><p class="admin-empty-state">Course selection is unavailable until student and course information can be loaded.</p>
                <?php elseif ($courses === []): ?><p class="admin-empty-state"><strong>No active courses are available.</strong><br>Please check again later.</p><?php else: ?>
                    <form class="users-form" method="post" action="<?= student_apply_escape(auth_url('student/apply.php')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <div class="department-form-grid">
                            <label>Course<select name="course_id" required <?= $courses === [] ? 'disabled' : '' ?>><option value="">Select an active course</option><?php foreach ($courses as $course): ?><option value="<?= $course['id'] ?>" <?= $selectedCourseId === $course['id'] ? 'selected' : '' ?>><?= student_apply_escape($course['name'] . ' (' . $course['code'] . ') — ' . $course['department'] . ($course['duration'] !== '' ? ' · ' . $course['duration'] : '')) ?></option><?php endforeach; ?></select></label>
                        </div>
                        <p class="application-workflow-note">You can have one Pending or Approved application at a time. You may submit another application after the current one is Completed or Rejected.</p>
                        <div class="users-form-actions"><button class="auth-button" type="submit" <?= $courses === [] ? 'disabled' : '' ?>>Submit Application</button><a class="users-back-button" href="<?= student_apply_escape(auth_url('student/dashboard.php')) ?>">Cancel / Back</a></div>
                    </form>
                <?php endif; ?>
            </section>
            <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Student portal</span></footer>
        </main>
    </div>
</div>
</body>
</html>
