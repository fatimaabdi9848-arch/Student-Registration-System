<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_admin();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$adminId = (int) ($_SESSION['user_id'] ?? 0);
if (!$conn instanceof mysqli || $adminId < 1) {
    http_response_code(503);
    exit('Department management is temporarily unavailable. Please try again later.');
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
        $_SESSION['auth_notice'] = 'Your account is not authorized to manage departments.';
        auth_redirect('auth/login.php');
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System department access check failed.');
    http_response_code(503);
    exit('Department management is temporarily unavailable. Please try again later.');
}

function department_escape(string $value): string { return auth_escape($value); }

function department_valid_id(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : 0;
}

function department_read_faculties(mysqli $connection, bool $lockRows = false): array
{
    $sql = 'SELECT content_id, content_key, content_value FROM site_content ORDER BY content_id' . ($lockRows ? ' FOR UPDATE' : '');
    $statement = $connection->prepare($sql);
    $statement->execute();
    $statement->bind_result($contentId, $contentKey, $contentValue);
    $faculties = [];
    while ($statement->fetch()) {
        $key = (string) $contentKey;
        if (!str_starts_with($key, 'faculty_')) continue;
        $data = json_decode((string) $contentValue, true);
        if (!is_array($data) || !is_string($data['name'] ?? null) || !is_array($data['departments'] ?? null)) {
            $statement->close();
            throw new RuntimeException('A faculty definition is not valid JSON.');
        }
        $departmentNames = [];
        foreach ($data['departments'] as $name) {
            if (is_string($name) && trim($name) !== '') $departmentNames[] = trim($name);
        }
        $faculties[$key] = ['id' => (int) $contentId, 'key' => $key, 'data' => $data, 'departments' => $departmentNames, 'name' => trim($data['name'])];
    }
    $statement->close();
    return $faculties;
}

function department_association_map(array $faculties): array
{
    $map = [];
    foreach ($faculties as $key => $faculty) {
        foreach ($faculty['departments'] as $name) {
            $map[$name]['keys'][] = $key;
            $map[$name]['names'][] = $faculty['name'];
        }
    }
    foreach ($map as &$association) {
        $association['keys'] = array_values(array_unique($association['keys']));
        $association['names'] = array_values(array_unique($association['names']));
    }
    unset($association);
    return $map;
}

function department_save_faculty_associations(mysqli $connection, array $faculties, ?string $oldName, ?string $newName, ?string $newFacultyKey): void
{
    if ($newName !== null && ($newFacultyKey === null || !isset($faculties[$newFacultyKey]))) {
        throw new RuntimeException('Select a valid faculty.');
    }
    $namesToRemove = array_values(array_filter([$oldName, $newName], static fn ($name): bool => is_string($name) && trim($name) !== ''));
    $normalized = array_map(static fn (string $name): string => mb_strtolower(trim($name)), $namesToRemove);
    foreach ($faculties as $key => $faculty) {
        $updatedNames = [];
        foreach ($faculty['departments'] as $departmentName) {
            if (in_array(mb_strtolower(trim($departmentName)), $normalized, true)) continue;
            $updatedNames[] = $departmentName;
        }
        if ($newName !== null && $key === $newFacultyKey) $updatedNames[] = $newName;
        if ($updatedNames === $faculty['departments']) continue;
        $data = $faculty['data'];
        $data['departments'] = array_values($updatedNames);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $update = $connection->prepare('UPDATE site_content SET content_value = ? WHERE content_key = ?');
        $update->bind_param('ss', $json, $key);
        $update->execute();
        $update->close();
    }
}

function department_display_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? '—' : date('M j, Y', $timestamp);
}

try {
    $faculties = department_read_faculties($conn);
} catch (Throwable $exception) {
    error_log('Student Registration System faculty definitions could not be read.');
    http_response_code(503);
    exit('Faculty information is temporarily unavailable. Please try again later.');
}

$errors = [];
$notice = (string) ($_SESSION['department_notice'] ?? '');
unset($_SESSION['department_notice']);
$departmentId = department_valid_id($_GET['edit'] ?? 0);
$mode = $departmentId > 0 ? 'edit' : ((string) ($_GET['mode'] ?? '') === 'add' ? 'add' : 'list');
$formValues = ['department_name' => '', 'description' => '', 'faculty_key' => '', 'status' => 'Active'];
$editingDepartment = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $postedId = department_valid_id($_POST['department_id'] ?? 0);
    if ($action === 'save') {
        $departmentId = $postedId;
        $mode = $departmentId > 0 ? 'edit' : 'add';
    }
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'This form expired. Refresh the page and try again.';
    } else {
        try {
            if ($action === 'save') {
                foreach (['department_name', 'description', 'faculty_key', 'status'] as $field) {
                    $formValues[$field] = trim((string) ($_POST[$field] ?? ''));
                }
                $editingDepartment = $departmentId > 0;
                if ($formValues['department_name'] === '' || mb_strlen($formValues['department_name']) > 150) $errors[] = 'Department Name is required and must be 150 characters or fewer.';
                if (mb_strlen($formValues['description']) > 10000) $errors[] = 'Description must be 10,000 characters or fewer.';
                if (!in_array($formValues['status'], ['Active', 'Inactive'], true)) $errors[] = 'Select Active or Inactive for Status.';
                if (!isset($faculties[$formValues['faculty_key']])) $errors[] = 'Select a valid faculty from the available faculty definitions.';

                $transactionStarted = false;
                if (!$errors) {
                    $conn->begin_transaction();
                    $transactionStarted = true;
                    $lockedFaculties = department_read_faculties($conn, true);
                    if (!isset($lockedFaculties[$formValues['faculty_key']])) {
                        $errors[] = 'The selected faculty is no longer available. Refresh and try again.';
                    }
                    $oldName = null;
                    if ($editingDepartment && !$errors) {
                        $current = $conn->prepare('SELECT department_name FROM departments WHERE department_id = ? LIMIT 1 FOR UPDATE');
                        $current->bind_param('i', $departmentId);
                        $current->execute();
                        $current->bind_result($oldName);
                        if (!$current->fetch()) $errors[] = 'The selected department could not be found.';
                        $current->close();
                    }
                    if (!$errors) {
                        if ($editingDepartment) {
                            $duplicate = $conn->prepare('SELECT department_id FROM departments WHERE department_name = ? AND department_id <> ? LIMIT 1');
                            $duplicate->bind_param('si', $formValues['department_name'], $departmentId);
                        } else {
                            $duplicate = $conn->prepare('SELECT department_id FROM departments WHERE department_name = ? LIMIT 1');
                            $duplicate->bind_param('s', $formValues['department_name']);
                        }
                        $duplicate->execute();
                        $duplicate->bind_result($duplicateId);
                        if ($duplicate->fetch()) $errors[] = 'A department with this name already exists.';
                        $duplicate->close();
                    }
                    if (!$errors) {
                        $description = $formValues['description'] === '' ? null : $formValues['description'];
                        if ($editingDepartment) {
                            $update = $conn->prepare('UPDATE departments SET department_name = ?, description = ?, status = ? WHERE department_id = ?');
                            $update->bind_param('sssi', $formValues['department_name'], $description, $formValues['status'], $departmentId);
                            $update->execute();
                            $update->close();
                        } else {
                            $insert = $conn->prepare('INSERT INTO departments (department_name, description, status) VALUES (?, ?, ?)');
                            $insert->bind_param('sss', $formValues['department_name'], $description, $formValues['status']);
                            $insert->execute();
                            $departmentId = (int) $insert->insert_id;
                            $insert->close();
                        }
                        department_save_faculty_associations($conn, $lockedFaculties, $oldName, $formValues['department_name'], $formValues['faculty_key']);
                        $conn->commit();
                        $transactionStarted = false;
                        $_SESSION['department_notice'] = $editingDepartment ? 'Department updated successfully.' : 'Department added successfully.';
                        auth_redirect('admin/departments.php');
                    }
                    if ($transactionStarted) {
                        $conn->rollback();
                        $transactionStarted = false;
                    }
                }
            } elseif ($action === 'delete') {
                if ($postedId < 1) {
                    $errors[] = 'Select a valid department.';
                } else {
                    $conn->begin_transaction();
                    $transactionStarted = true;
                    $lockedFaculties = department_read_faculties($conn, true);
                    $current = $conn->prepare('SELECT department_name FROM departments WHERE department_id = ? LIMIT 1 FOR UPDATE');
                    $current->bind_param('i', $postedId);
                    $current->execute();
                    $current->bind_result($oldName);
                    if (!$current->fetch()) {
                        $errors[] = 'The selected department could not be found.';
                        $current->close();
                    } else {
                        $current->close();
                        $courseCount = $conn->prepare('SELECT COUNT(*) FROM courses WHERE department_id = ?');
                        $courseCount->bind_param('i', $postedId);
                        $courseCount->execute();
                        $courseCount->bind_result($assignedCourses);
                        $courseCount->fetch();
                        $courseCount->close();
                        if ((int) $assignedCourses > 0) {
                            $errors[] = 'This department cannot be deleted while courses are assigned to it.';
                        } else {
                            $delete = $conn->prepare('DELETE FROM departments WHERE department_id = ?');
                            $delete->bind_param('i', $postedId);
                            $delete->execute();
                            $delete->close();
                            department_save_faculty_associations($conn, $lockedFaculties, (string) $oldName, null, null);
                            $conn->commit();
                            $transactionStarted = false;
                            $_SESSION['department_notice'] = 'Department deleted successfully.';
                            auth_redirect('admin/departments.php');
                        }
                    }
                    if ($transactionStarted) {
                        $conn->rollback();
                        $transactionStarted = false;
                    }
                }
            } else {
                $errors[] = 'That department action is not available.';
            }
        } catch (Throwable $exception) {
            if (!empty($transactionStarted)) {
                try { $conn->rollback(); } catch (Throwable $rollbackException) { error_log('Department transaction rollback failed.'); }
            }
            error_log('Student Registration System department mutation failed.');
            if ($exception instanceof mysqli_sql_exception && (int) $exception->getCode() === 1451) {
                $errors[] = 'This department cannot be deleted while courses are assigned to it.';
            } else {
                $errors[] = 'The department change could not be completed. Check the name and faculty selection, then try again.';
            }
        }
    }
}

$facultyMap = department_association_map($faculties);
if ($mode === 'add' && $formValues['faculty_key'] === '' && $faculties !== []) {
    $formValues['faculty_key'] = (string) array_key_first($faculties);
}
if ($mode === 'edit' && $departmentId > 0 && !$editingDepartment) {
    try {
        $editQuery = $conn->prepare('SELECT department_name, description, status FROM departments WHERE department_id = ? LIMIT 1');
        $editQuery->bind_param('i', $departmentId);
        $editQuery->execute();
        $editQuery->bind_result($editName, $editDescription, $editStatus);
        if ($editQuery->fetch()) {
            $editingDepartment = true;
            $formValues['department_name'] = (string) $editName;
            $formValues['description'] = $editDescription === null ? '' : (string) $editDescription;
            $formValues['status'] = (string) $editStatus;
            $formValues['faculty_key'] = (string) ($facultyMap[$formValues['department_name']]['keys'][0] ?? '');
        } else {
            $errors[] = 'The selected department could not be found.';
            $mode = 'list';
        }
        $editQuery->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System department edit lookup failed.');
        $errors[] = 'The selected department could not be loaded.';
        $mode = 'list';
    }
}

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$facultyFilter = (string) ($_GET['faculty'] ?? '');
$statusFilter = (string) ($_GET['status'] ?? '');
if (!isset($faculties[$facultyFilter])) $facultyFilter = '';
if (!in_array($statusFilter, ['', 'Active', 'Inactive'], true)) $statusFilter = '';
$currentPage = max(1, department_valid_id($_GET['page'] ?? 1));
$perPage = 20;
$departments = [];
$pageError = '';
try {
    $listQuery = $conn->prepare('SELECT department_id, department_name, description, status, created_at FROM departments ORDER BY department_id DESC');
    $listQuery->execute();
    $listQuery->bind_result($rowId, $rowName, $rowDescription, $rowStatus, $rowCreated);
    while ($listQuery->fetch()) {
        $name = (string) $rowName;
        $associatedKeys = $facultyMap[$name]['keys'] ?? [];
        if ($search !== '' && mb_stripos($name, $search) === false) continue;
        if ($facultyFilter !== '' && !in_array($facultyFilter, $associatedKeys, true)) continue;
        if ($statusFilter !== '' && $rowStatus !== $statusFilter) continue;
        $departments[] = [
            'id' => (int) $rowId,
            'name' => $name,
            'description' => $rowDescription === null ? '' : (string) $rowDescription,
            'faculty' => implode(', ', $facultyMap[$name]['names'] ?? []),
            'keys' => $associatedKeys,
            'status' => (string) $rowStatus,
            'created' => (string) $rowCreated,
        ];
    }
    $listQuery->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System department list query failed.');
    $pageError = 'Department records are temporarily unavailable. Please try again later.';
    $departments = [];
}
$totalDepartments = count($departments);
$totalPages = max(1, (int) ceil($totalDepartments / $perPage));
$currentPage = min($currentPage, $totalPages);
$departments = array_slice($departments, ($currentPage - 1) * $perPage, $perPage);
$queryBase = ['q' => $search, 'faculty' => $facultyFilter, 'status' => $statusFilter];
$adminName = department_escape((string) ($_SESSION['name'] ?? 'Administrator'));
$csrf = department_escape(auth_csrf_token());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>Department Management | Student Registration System</title>
    <link rel="stylesheet" href="<?= department_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#departments-main">Skip to department management</a>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Admin navigation">
        <a class="admin-brand" href="<?= department_escape(auth_url('index.php')) ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Administration</small></span></a>
        <nav class="admin-side-nav" aria-label="Dashboard sections">
            <span class="admin-nav-caption">WORKSPACE</span>
            <a class="admin-side-link" href="<?= department_escape(auth_url('admin/dashboard.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link" href="<?= department_escape(auth_url('admin/users.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">U</span><span>Users</span></a>
            <a class="admin-side-link is-current" href="<?= department_escape(auth_url('admin/departments.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Departments</span></a>
            <a class="admin-side-link" href="<?= department_escape(auth_url('admin/courses.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">C</span><span>Courses</span></a>
            <a class="admin-side-link" href="<?= department_escape(auth_url('admin/applications.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= department_escape(auth_url('index.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= department_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">University administration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <?php $adminAvatar = auth_profile_avatar($adminPicture === null ? null : (string) $adminPicture, $adminSex === null ? null : (string) $adminSex, $adminName); ?>
        <header class="admin-topbar"><div><p class="admin-kicker">ADMINISTRATION</p><h1>Department Management</h1></div><div class="admin-account"><img class="admin-avatar admin-avatar-image" src="<?= department_escape($adminAvatar['src']) ?>" alt="<?= department_escape($adminAvatar['alt']) ?>"><span class="admin-account-copy"><strong><?= $adminName ?></strong><small>Administrator</small></span><a class="admin-view-site" href="<?= department_escape(auth_url('admin/dashboard.php')) ?>">Dashboard</a></div></header>
        <main id="departments-main" class="admin-content department-management-content">
            <?php if ($notice !== ''): ?><div class="users-notice" role="status"><?= department_escape($notice) ?></div><?php endif; ?>
            <?php if ($errors !== []): ?><div class="admin-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= department_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <?php if ($pageError !== ''): ?><div class="admin-alert" role="alert"><?= department_escape($pageError) ?></div><?php endif; ?>
            <?php if ($mode === 'list'): ?>
                <section class="admin-welcome department-welcome">
                    <div><p class="admin-section-eyebrow">ACADEMIC STRUCTURE</p><h2>Manage departments</h2><p>Organize university departments and their faculty associations.</p></div>
                    <div class="department-welcome-actions"><form method="get" action="<?= department_escape(auth_url('admin/departments.php')) ?>"><input type="hidden" name="mode" value="add"><button class="users-add-new-button" type="submit">Add New Department</button></form><span class="users-result-count"><?= number_format($totalDepartments) ?> departments</span></div>
                </section>
                <section class="users-directory-panel" aria-labelledby="department-list-title">
                    <div class="users-directory-heading"><div><p class="admin-section-eyebrow">ACADEMIC DIRECTORY</p><h2 id="department-list-title">Departments</h2></div><span><?= number_format($totalDepartments) ?> matching</span></div>
                    <form class="users-filter-form department-filter-form" method="get" action="<?= department_escape(auth_url('admin/departments.php')) ?>">
                        <label class="users-search-field">Search<input type="search" name="q" value="<?= department_escape($search) ?>" placeholder="Department name"></label>
                        <label>Faculty<select name="faculty"><option value="">All faculties</option><?php foreach ($faculties as $key => $faculty): ?><option value="<?= department_escape($key) ?>" <?= $facultyFilter === $key ? 'selected' : '' ?>><?= department_escape($faculty['name']) ?></option><?php endforeach; ?></select></label>
                        <label>Status<select name="status"><option value="">All statuses</option><option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option><option value="Inactive" <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select></label>
                        <div class="users-filter-actions"><button class="admin-top-logout" type="submit">Apply Filters</button><a href="<?= department_escape(auth_url('admin/departments.php')) ?>">Clear</a></div>
                    </form>
                    <?php if ($pageError !== ''): ?>
                        <p class="admin-empty-state">Department records are temporarily unavailable.</p>
                    <?php elseif ($departments === []): ?>
                        <p class="admin-empty-state"><strong>No matching departments.</strong><br>Adjust the search or filters, or add a department.</p>
                    <?php else: ?>
                        <div class="department-table-wrap"><table class="department-table">
                            <thead><tr><th>Department ID</th><th>Department Name</th><th>Description</th><th>Faculty</th><th>Status</th><th>Created Date</th><th>Actions</th></tr></thead>
                            <tbody><?php foreach ($departments as $department): ?>
                                <tr>
                                    <td data-label="Department ID">#<?= $department['id'] ?></td>
                                    <td data-label="Department Name"><?= department_escape($department['name']) ?></td>
                                    <td data-label="Description"><?= department_escape($department['description'] !== '' ? $department['description'] : '—') ?></td>
                                    <td data-label="Faculty"><?= department_escape($department['faculty'] !== '' ? $department['faculty'] : 'Not assigned') ?></td>
                                    <td data-label="Status"><span class="admin-status <?= $department['status'] === 'Active' ? 'admin-status-approved' : 'admin-status-rejected' ?>"><?= department_escape($department['status']) ?></span></td>
                                    <td data-label="Created Date"><?= department_escape(department_display_date($department['created'])) ?></td>
                                    <td data-label="Actions" class="department-actions-cell"><a class="users-action-link" href="<?= department_escape(auth_url('admin/departments.php?edit=' . $department['id'])) ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this department?');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="department_id" value="<?= $department['id'] ?>"><button class="users-action-link users-action-danger" type="submit">Delete</button></form></td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                        <?php if ($totalPages > 1): ?><nav class="users-pagination" aria-label="Department list pages"><span>Page <?= $currentPage ?> of <?= $totalPages ?></span><div><?php if ($currentPage > 1): ?><a href="<?= department_escape(auth_url('admin/departments.php?' . http_build_query($queryBase + ['page' => $currentPage - 1]))) ?>">Previous</a><?php endif; ?><?php if ($currentPage < $totalPages): ?><a href="<?= department_escape(auth_url('admin/departments.php?' . http_build_query($queryBase + ['page' => $currentPage + 1]))) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="admin-welcome department-welcome department-form-heading">
                    <div><p class="admin-section-eyebrow">ACADEMIC STRUCTURE</p><h2><?= $mode === 'edit' ? 'Edit Department' : 'Add Department' ?></h2><p><?= $mode === 'edit' ? 'Update the department details and faculty association.' : 'Create a department and associate it with a faculty.' ?></p></div>
                    <a class="users-back-button" href="<?= department_escape(auth_url('admin/departments.php')) ?>">Cancel / Back to Departments</a>
                </section>
                <section class="users-form-panel department-form-panel" aria-label="<?= $mode === 'edit' ? 'Edit Department' : 'Add Department' ?> form">
                    <?php if ($faculties === []): ?><p class="admin-alert">No valid faculty definitions are available in site content. Department changes are unavailable.</p><?php endif; ?>
                    <form class="users-form" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="department_id" value="<?= $mode === 'edit' ? $departmentId : 0 ?>">
                        <div class="department-form-grid">
                            <label>Department Name<input type="text" name="department_name" maxlength="150" required value="<?= department_escape($formValues['department_name']) ?>"></label>
                            <label>Faculty<select name="faculty_key" required <?= $faculties === [] ? 'disabled' : '' ?>><option value="">Select faculty</option><?php foreach ($faculties as $key => $faculty): ?><option value="<?= department_escape($key) ?>" <?= $formValues['faculty_key'] === $key ? 'selected' : '' ?>><?= department_escape($faculty['name']) ?></option><?php endforeach; ?></select></label>
                            <label>Status<select name="status" required><option value="Active" <?= $formValues['status'] === 'Active' ? 'selected' : '' ?>>Active</option><option value="Inactive" <?= $formValues['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select></label>
                            <label class="department-description-field">Description<textarea name="description" rows="5" maxlength="10000" placeholder="Describe this academic department."><?= department_escape($formValues['description']) ?></textarea></label>
                        </div>
                        <div class="users-form-actions"><button class="auth-button" type="submit" <?= $faculties === [] ? 'disabled' : '' ?>><?= $mode === 'edit' ? 'Save Changes' : 'Add Department' ?></button></div>
                    </form>
                </section>
            <?php endif; ?>
            <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Academic administration</span></footer>
        </main>
    </div>
</div>
</body>
</html>

