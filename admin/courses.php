<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_admin();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$adminId = (int) ($_SESSION['user_id'] ?? 0);
if (!$conn instanceof mysqli || $adminId < 1) {
    http_response_code(503);
    exit('Course management is temporarily unavailable. Please try again later.');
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
        $_SESSION['auth_notice'] = 'Your account is not authorized to manage courses.';
        auth_redirect('auth/login.php');
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System course access check failed.');
    http_response_code(503);
    exit('Course management is temporarily unavailable. Please try again later.');
}

function course_escape(string $value): string
{
    return auth_escape($value);
}

function course_valid_id(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : 0;
}

function course_display_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? '—' : date('M j, Y', $timestamp);
}

$errors = [];
$notice = (string) ($_SESSION['course_notice'] ?? '');
unset($_SESSION['course_notice']);
$courseId = course_valid_id($_GET['edit'] ?? 0);
$mode = $courseId > 0 ? 'edit' : ((string) ($_GET['mode'] ?? '') === 'add' ? 'add' : 'list');
$formValues = ['course_name' => '', 'course_code' => '', 'department_id' => '', 'duration' => '', 'description' => '', 'status' => 'Active'];
$editingCourse = false;
$departments = [];
$pageError = '';

try {
    $departmentQuery = $conn->prepare('SELECT department_id, department_name, status FROM departments ORDER BY department_name');
    $departmentQuery->execute();
    $departmentQuery->bind_result($departmentRowId, $departmentRowName, $departmentRowStatus);
    while ($departmentQuery->fetch()) {
        $departments[(int) $departmentRowId] = ['name' => (string) $departmentRowName, 'status' => (string) $departmentRowStatus];
    }
    $departmentQuery->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System course department lookup failed.');
    $pageError = 'Department information is temporarily unavailable. Please try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $postedId = course_valid_id($_POST['course_id'] ?? 0);
    if ($action === 'save') {
        $courseId = $postedId;
        $mode = $courseId > 0 ? 'edit' : 'add';
    }
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'This form expired. Refresh the page and try again.';
    } else {
        try {
            if ($action === 'save') {
                foreach (['course_name', 'course_code', 'department_id', 'duration', 'description', 'status'] as $field) {
                    $formValues[$field] = trim((string) ($_POST[$field] ?? ''));
                }
                $editingCourse = $courseId > 0;
                $selectedDepartmentId = course_valid_id($formValues['department_id']);
                if ($formValues['course_name'] === '' || mb_strlen($formValues['course_name']) > 150) $errors[] = 'Course Name is required and must be 150 characters or fewer.';
                if ($formValues['course_code'] === '' || mb_strlen($formValues['course_code']) > 50) $errors[] = 'Course Code is required and must be 50 characters or fewer.';
                if ($selectedDepartmentId < 1 || !isset($departments[$selectedDepartmentId])) $errors[] = 'Select a valid department.';
                if (mb_strlen($formValues['duration']) > 100) $errors[] = 'Duration must be 100 characters or fewer.';
                if (mb_strlen($formValues['description']) > 10000) $errors[] = 'Description must be 10,000 characters or fewer.';
                if (!in_array($formValues['status'], ['Active', 'Inactive'], true)) $errors[] = 'Select Active or Inactive for Status.';

                $transactionStarted = false;
                if (!$errors) {
                    $conn->begin_transaction();
                    $transactionStarted = true;
                    $departmentLock = $conn->prepare('SELECT department_id FROM departments WHERE department_id = ? LIMIT 1 FOR UPDATE');
                    $departmentLock->bind_param('i', $selectedDepartmentId);
                    $departmentLock->execute();
                    $departmentLock->bind_result($lockedDepartmentId);
                    if (!$departmentLock->fetch()) $errors[] = 'The selected department could not be found. Refresh and try again.';
                    $departmentLock->close();

                    if ($editingCourse && !$errors) {
                        $existing = $conn->prepare('SELECT course_id FROM courses WHERE course_id = ? LIMIT 1 FOR UPDATE');
                        $existing->bind_param('i', $courseId);
                        $existing->execute();
                        $existing->bind_result($existingId);
                        if (!$existing->fetch()) $errors[] = 'The selected course could not be found.';
                        $existing->close();
                    }
                    if (!$errors) {
                        if ($editingCourse) {
                            $duplicate = $conn->prepare('SELECT course_id FROM courses WHERE course_code = ? AND course_id <> ? LIMIT 1');
                            $duplicate->bind_param('si', $formValues['course_code'], $courseId);
                        } else {
                            $duplicate = $conn->prepare('SELECT course_id FROM courses WHERE course_code = ? LIMIT 1');
                            $duplicate->bind_param('s', $formValues['course_code']);
                        }
                        $duplicate->execute();
                        $duplicate->bind_result($duplicateId);
                        if ($duplicate->fetch()) $errors[] = 'A course with this code already exists.';
                        $duplicate->close();
                    }
                    if (!$errors) {
                        $duration = $formValues['duration'] === '' ? null : $formValues['duration'];
                        $description = $formValues['description'] === '' ? null : $formValues['description'];
                        if ($editingCourse) {
                            $update = $conn->prepare('UPDATE courses SET course_name = ?, course_code = ?, department_id = ?, duration = ?, description = ?, status = ? WHERE course_id = ?');
                            $update->bind_param('ssisssi', $formValues['course_name'], $formValues['course_code'], $selectedDepartmentId, $duration, $description, $formValues['status'], $courseId);
                            $update->execute();
                            $update->close();
                        } else {
                            $insert = $conn->prepare('INSERT INTO courses (course_name, course_code, department_id, duration, description, status) VALUES (?, ?, ?, ?, ?, ?)');
                            $insert->bind_param('ssisss', $formValues['course_name'], $formValues['course_code'], $selectedDepartmentId, $duration, $description, $formValues['status']);
                            $insert->execute();
                            $courseId = (int) $insert->insert_id;
                            $insert->close();
                        }
                        $conn->commit();
                        $transactionStarted = false;
                        $_SESSION['course_notice'] = $editingCourse ? 'Course updated successfully.' : 'Course added successfully.';
                        auth_redirect('admin/courses.php');
                    }
                    if ($transactionStarted) {
                        $conn->rollback();
                        $transactionStarted = false;
                    }
                }
            } elseif ($action === 'delete') {
                if ($postedId < 1) {
                    $errors[] = 'Select a valid course.';
                } else {
                    $conn->begin_transaction();
                    $transactionStarted = true;
                    $lock = $conn->prepare('SELECT course_id FROM courses WHERE course_id = ? LIMIT 1 FOR UPDATE');
                    $lock->bind_param('i', $postedId);
                    $lock->execute();
                    $lock->bind_result($lockedCourseId);
                    if (!$lock->fetch()) {
                        $errors[] = 'The selected course could not be found.';
                        $lock->close();
                    } else {
                        $lock->close();
                        $applicationCheck = $conn->prepare('SELECT COUNT(*) FROM applications WHERE course_id = ?');
                        $applicationCheck->bind_param('i', $postedId);
                        $applicationCheck->execute();
                        $applicationCheck->bind_result($applicationCount);
                        $applicationCheck->fetch();
                        $applicationCheck->close();
                        if ((int) $applicationCount > 0) {
                            $errors[] = 'This course cannot be deleted because applications reference it.';
                        } else {
                            $delete = $conn->prepare('DELETE FROM courses WHERE course_id = ?');
                            $delete->bind_param('i', $postedId);
                            $delete->execute();
                            $delete->close();
                            $conn->commit();
                            $transactionStarted = false;
                            $_SESSION['course_notice'] = 'Course deleted successfully.';
                            auth_redirect('admin/courses.php');
                        }
                    }
                    if ($transactionStarted) {
                        $conn->rollback();
                        $transactionStarted = false;
                    }
                }
            } else {
                $errors[] = 'That course action is not available.';
            }
        } catch (Throwable $exception) {
            if (!empty($transactionStarted)) {
                try { $conn->rollback(); } catch (Throwable $rollbackException) { error_log('Course transaction rollback failed.'); }
            }
            error_log('Student Registration System course mutation failed.');
            if ($exception instanceof mysqli_sql_exception && (int) $exception->getCode() === 1451) {
                $errors[] = 'This course cannot be deleted because applications reference it.';
            } elseif ($exception instanceof mysqli_sql_exception && (int) $exception->getCode() === 1062) {
                $errors[] = 'A course with this code already exists.';
            } else {
                $errors[] = 'The course change could not be completed. Check the details and try again.';
            }
        }
    }
}

if ($mode === 'add' && $formValues['department_id'] === '' && $departments !== []) {
    $formValues['department_id'] = (string) array_key_first($departments);
}
if ($mode === 'edit' && $courseId > 0 && !$editingCourse) {
    try {
        $editQuery = $conn->prepare('SELECT course_name, course_code, department_id, duration, description, status FROM courses WHERE course_id = ? LIMIT 1');
        $editQuery->bind_param('i', $courseId);
        $editQuery->execute();
        $editQuery->bind_result($editName, $editCode, $editDepartmentId, $editDuration, $editDescription, $editStatus);
        if ($editQuery->fetch()) {
            $editingCourse = true;
            $formValues['course_name'] = (string) $editName;
            $formValues['course_code'] = (string) $editCode;
            $formValues['department_id'] = (string) $editDepartmentId;
            $formValues['duration'] = $editDuration === null ? '' : (string) $editDuration;
            $formValues['description'] = $editDescription === null ? '' : (string) $editDescription;
            $formValues['status'] = (string) $editStatus;
        } else {
            $errors[] = 'The selected course could not be found.';
            $mode = 'list';
        }
        $editQuery->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System course edit lookup failed.');
        $errors[] = 'The selected course could not be loaded.';
        $mode = 'list';
    }
}

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$departmentFilter = course_valid_id($_GET['department'] ?? 0);
if (!isset($departments[$departmentFilter])) $departmentFilter = 0;
$statusFilter = (string) ($_GET['status'] ?? '');
if (!in_array($statusFilter, ['', 'Active', 'Inactive'], true)) $statusFilter = '';
$currentPage = max(1, course_valid_id($_GET['page'] ?? 1));
$perPage = 20;
$courses = [];
if ($mode === 'list' && $pageError === '') {
    try {
        $listQuery = $conn->prepare('SELECT c.course_id, c.course_name, c.course_code, c.department_id, d.department_name, c.duration, c.description, c.status, c.created_at FROM courses AS c INNER JOIN departments AS d ON d.department_id = c.department_id ORDER BY c.course_id DESC');
        $listQuery->execute();
        $listQuery->bind_result($rowId, $rowName, $rowCode, $rowDepartmentId, $rowDepartmentName, $rowDuration, $rowDescription, $rowStatus, $rowCreated);
        while ($listQuery->fetch()) {
            if ($search !== '' && mb_stripos((string) $rowName, $search) === false && mb_stripos((string) $rowCode, $search) === false) continue;
            if ($departmentFilter > 0 && (int) $rowDepartmentId !== $departmentFilter) continue;
            if ($statusFilter !== '' && $rowStatus !== $statusFilter) continue;
            $courses[] = ['id' => (int) $rowId, 'name' => (string) $rowName, 'code' => (string) $rowCode, 'department' => (string) $rowDepartmentName, 'duration' => $rowDuration === null ? '' : (string) $rowDuration, 'description' => $rowDescription === null ? '' : (string) $rowDescription, 'status' => (string) $rowStatus, 'created' => (string) $rowCreated];
        }
        $listQuery->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System course list query failed.');
        $pageError = 'Course records are temporarily unavailable. Please try again later.';
        $courses = [];
    }
}
$totalCourses = count($courses);
$totalPages = max(1, (int) ceil($totalCourses / $perPage));
$currentPage = min($currentPage, $totalPages);
$courses = array_slice($courses, ($currentPage - 1) * $perPage, $perPage);
$queryBase = ['q' => $search, 'department' => $departmentFilter ?: '', 'status' => $statusFilter];
$adminName = course_escape((string) ($_SESSION['name'] ?? 'Administrator'));
$csrf = course_escape(auth_csrf_token());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>Course Management | Student Registration System</title>
    <link rel="stylesheet" href="<?= course_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#courses-main">Skip to course management</a>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Admin navigation">
        <a class="admin-brand" href="<?= course_escape(auth_url('index.php')) ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Administration</small></span></a>
        <nav class="admin-side-nav" aria-label="Dashboard sections">
            <span class="admin-nav-caption">WORKSPACE</span>
            <a class="admin-side-link" href="<?= course_escape(auth_url('admin/dashboard.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link" href="<?= course_escape(auth_url('admin/users.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">U</span><span>Users</span></a>
            <a class="admin-side-link" href="<?= course_escape(auth_url('admin/departments.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Departments</span></a>
            <a class="admin-side-link is-current" href="<?= course_escape(auth_url('admin/courses.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">C</span><span>Courses</span></a>
            <a class="admin-side-link" href="<?= course_escape(auth_url('admin/applications.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= course_escape(auth_url('index.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= course_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">University administration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <?php $adminAvatar = auth_profile_avatar($adminPicture === null ? null : (string) $adminPicture, $adminSex === null ? null : (string) $adminSex, $adminName); ?>
        <header class="admin-topbar"><div><p class="admin-kicker">ADMINISTRATION</p><h1>Course Management</h1></div><div class="admin-account"><img class="admin-avatar admin-avatar-image" src="<?= course_escape($adminAvatar['src']) ?>" alt="<?= course_escape($adminAvatar['alt']) ?>"><span class="admin-account-copy"><strong><?= $adminName ?></strong><small>Administrator</small></span><a class="admin-view-site" href="<?= course_escape(auth_url('admin/dashboard.php')) ?>">Dashboard</a></div></header>
        <main id="courses-main" class="admin-content department-management-content">
            <?php if ($notice !== ''): ?><div class="users-notice" role="status"><?= course_escape($notice) ?></div><?php endif; ?>
            <?php if ($errors !== []): ?><div class="admin-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= course_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <?php if ($pageError !== ''): ?><div class="admin-alert" role="alert"><?= course_escape($pageError) ?></div><?php endif; ?>
            <?php if ($mode === 'list'): ?>
                <section class="admin-welcome department-welcome">
                    <div><p class="admin-section-eyebrow">ACADEMIC CATALOG</p><h2>Manage courses</h2><p>Maintain course details and their department assignments.</p></div>
                    <div class="department-welcome-actions"><form method="get" action="<?= course_escape(auth_url('admin/courses.php')) ?>"><input type="hidden" name="mode" value="add"><button class="users-add-new-button" type="submit">Add New Course</button></form><span class="users-result-count"><?= number_format($totalCourses) ?> courses</span></div>
                </section>
                <section class="users-directory-panel" aria-labelledby="course-list-title">
                    <div class="users-directory-heading"><div><p class="admin-section-eyebrow">ACADEMIC DIRECTORY</p><h2 id="course-list-title">Courses</h2></div><span><?= number_format($totalCourses) ?> matching</span></div>
                    <form class="users-filter-form department-filter-form" method="get" action="<?= course_escape(auth_url('admin/courses.php')) ?>">
                        <label class="users-search-field">Search<input type="search" name="q" value="<?= course_escape($search) ?>" placeholder="Course name or code"></label>
                        <label>Department<select name="department"><option value="">All departments</option><?php foreach ($departments as $id => $department): ?><option value="<?= $id ?>" <?= $departmentFilter === $id ? 'selected' : '' ?>><?= course_escape($department['name']) ?></option><?php endforeach; ?></select></label>
                        <label>Status<select name="status"><option value="">All statuses</option><option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option><option value="Inactive" <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select></label>
                        <div class="users-filter-actions"><button class="admin-top-logout" type="submit">Apply Filters</button><a href="<?= course_escape(auth_url('admin/courses.php')) ?>">Clear</a></div>
                    </form>
                    <?php if ($pageError !== ''): ?>
                        <p class="admin-empty-state">Course records are temporarily unavailable.</p>
                    <?php elseif ($courses === []): ?>
                        <p class="admin-empty-state"><strong>No matching courses.</strong><br>Adjust the search or filters, or add a course.</p>
                    <?php else: ?>
                        <div class="department-table-wrap"><table class="department-table course-table">
                            <thead><tr><th>Course ID</th><th>Course Name</th><th>Course Code</th><th>Department</th><th>Duration</th><th>Description</th><th>Status</th><th>Created Date</th><th>Actions</th></tr></thead>
                            <tbody><?php foreach ($courses as $course): ?>
                                <tr>
                                    <td data-label="Course ID">#<?= $course['id'] ?></td>
                                    <td data-label="Course Name"><?= course_escape($course['name']) ?></td>
                                    <td data-label="Course Code"><?= course_escape($course['code']) ?></td>
                                    <td data-label="Department"><?= course_escape($course['department']) ?></td>
                                    <td data-label="Duration"><?= course_escape($course['duration'] !== '' ? $course['duration'] : '—') ?></td>
                                    <td data-label="Description"><?= course_escape($course['description'] !== '' ? $course['description'] : '—') ?></td>
                                    <td data-label="Status"><span class="admin-status <?= $course['status'] === 'Active' ? 'admin-status-approved' : 'admin-status-rejected' ?>"><?= course_escape($course['status']) ?></span></td>
                                    <td data-label="Created Date"><?= course_escape(course_display_date($course['created'])) ?></td>
                                    <td data-label="Actions" class="department-actions-cell"><a class="users-action-link" href="<?= course_escape(auth_url('admin/courses.php?edit=' . $course['id'])) ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this course? Courses with applications cannot be deleted.');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="course_id" value="<?= $course['id'] ?>"><button class="users-action-link users-action-danger" type="submit">Delete</button></form></td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                        <?php if ($totalPages > 1): ?><nav class="users-pagination" aria-label="Course list pages"><span>Page <?= $currentPage ?> of <?= $totalPages ?></span><div><?php if ($currentPage > 1): ?><a href="<?= course_escape(auth_url('admin/courses.php?' . http_build_query($queryBase + ['page' => $currentPage - 1]))) ?>">Previous</a><?php endif; ?><?php if ($currentPage < $totalPages): ?><a href="<?= course_escape(auth_url('admin/courses.php?' . http_build_query($queryBase + ['page' => $currentPage + 1]))) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="admin-welcome department-welcome department-form-heading">
                    <div><p class="admin-section-eyebrow">ACADEMIC CATALOG</p><h2><?= $mode === 'edit' ? 'Edit Course' : 'Add Course' ?></h2><p><?= $mode === 'edit' ? 'Update course details and department assignment.' : 'Add a course to an academic department.' ?></p></div>
                    <a class="users-back-button" href="<?= course_escape(auth_url('admin/courses.php')) ?>">Cancel / Back to Courses</a>
                </section>
                <section class="users-form-panel department-form-panel" aria-label="<?= $mode === 'edit' ? 'Edit Course' : 'Add Course' ?> form">
                    <?php if ($departments === []): ?><p class="admin-alert">No departments are available. Course changes are unavailable.</p><?php endif; ?>
                    <form class="users-form" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="course_id" value="<?= $mode === 'edit' ? $courseId : 0 ?>">
                        <div class="department-form-grid course-form-grid">
                            <label>Course Name<input type="text" name="course_name" maxlength="150" required value="<?= course_escape($formValues['course_name']) ?>"></label>
                            <label>Course Code<input type="text" name="course_code" maxlength="50" required value="<?= course_escape($formValues['course_code']) ?>"></label>
                            <label>Department<select name="department_id" required <?= $departments === [] ? 'disabled' : '' ?>><option value="">Select department</option><?php foreach ($departments as $id => $department): ?><option value="<?= $id ?>" <?= (string) $id === $formValues['department_id'] ? 'selected' : '' ?>><?= course_escape($department['name']) ?><?= $department['status'] === 'Inactive' ? ' (Inactive)' : '' ?></option><?php endforeach; ?></select></label>
                            <label>Duration<input type="text" name="duration" maxlength="100" value="<?= course_escape($formValues['duration']) ?>" placeholder="e.g. 4 years"></label>
                            <label>Status<select name="status" required><option value="Active" <?= $formValues['status'] === 'Active' ? 'selected' : '' ?>>Active</option><option value="Inactive" <?= $formValues['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select></label>
                            <label class="department-description-field">Description<textarea name="description" rows="5" maxlength="10000" placeholder="Describe this course."><?= course_escape($formValues['description']) ?></textarea></label>
                        </div>
                        <div class="users-form-actions"><button class="auth-button" type="submit" <?= $departments === [] ? 'disabled' : '' ?>><?= $mode === 'edit' ? 'Save Changes' : 'Add Course' ?></button></div>
                    </form>
                </section>
            <?php endif; ?>
            <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Academic administration</span></footer>
        </main>
    </div>
</div>
</body>
</html>
