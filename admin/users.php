<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
auth_require_admin();
auth_start_session();
require_once __DIR__ . '/../config/db.php';

$adminId = (int) ($_SESSION['user_id'] ?? 0);
if (!$conn instanceof mysqli || $adminId < 1) {
    http_response_code(503);
    exit('User management is temporarily unavailable. Please try again later.');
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
        $_SESSION['auth_notice'] = 'Your account is not authorized to manage users.';
        auth_redirect('auth/login.php');
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System user-management access check failed.');
    http_response_code(503);
    exit('User management is temporarily unavailable. Please try again later.');
}

function users_escape(string $value): string { return auth_escape($value); }

function users_bind_params(mysqli_stmt $statement, string $types, array &$values): void
{
    if ($types === '') return;
    $references = [];
    foreach ($values as $index => &$value) $references[$index] = &$value;
    $statement->bind_param($types, ...$references);
}

function users_valid_id(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : 0;
}

function users_save_picture(?array $file): array
{
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) return [null, 'The profile picture could not be uploaded.'];
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) return [null, 'Profile pictures must be 2 MB or smaller.'];
    $temporaryPath = (string) $file['tmp_name'];
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $imageInfo = @getimagesize($temporaryPath);
    if (!isset($allowedTypes[$mimeType]) || $imageInfo === false || ($imageInfo['mime'] ?? '') !== $mimeType) return [null, 'Use a valid JPEG, PNG, or WebP profile picture.'];
    $directory = dirname(__DIR__) . '/assets/uploads';
    if (!is_dir($directory) || !is_writable($directory)) return [null, 'Profile picture uploads are temporarily unavailable.'];
    $fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    if (!move_uploaded_file($temporaryPath, $directory . '/' . $fileName)) return [null, 'The profile picture could not be saved.'];
    return ['assets/uploads/' . $fileName, null];
}

function users_picture_url(?string $storedPath): ?string
{
    if ($storedPath === null || !preg_match('#\Aassets/uploads/[a-f0-9]{32}\.(?:jpg|png|webp)\z#i', $storedPath)) return null;
    if (!is_file(dirname(__DIR__) . '/' . $storedPath)) return null;
    return auth_url('assets/uploads/' . rawurlencode(basename($storedPath)));
}

function users_display_date(string $date): string
{
    $timestamp = strtotime($date);
    return $timestamp === false ? '—' : date('M j, Y', $timestamp);
}

$errors = [];
$notice = (string) ($_SESSION['users_notice'] ?? '');
unset($_SESSION['users_notice']);
$editingId = users_valid_id($_GET['edit'] ?? 0);
$formValues = ['FirstName' => '', 'LastName' => '', 'Sex' => '', 'Username' => '', 'Phone' => '', 'Email' => '', 'UserType' => 'Student', 'UserStatus' => 'Active', 'ProfilePicture' => null];
$editingUser = false;
$formMode = $editingId > 0 ? 'edit' : (((string) ($_GET['mode'] ?? '')) === 'add' ? 'add' : 'list');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'This form expired. Refresh the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $targetId = users_valid_id($_POST['user_id'] ?? 0);
        try {
            if ($action === 'save') {
                $editingId = $targetId;
                foreach (['FirstName', 'LastName', 'Sex', 'Username', 'Phone', 'Email', 'UserType', 'UserStatus'] as $field) {
                    $formValues[$field] = trim((string) ($_POST[$field] ?? ''));
                }
                $password = (string) ($_POST['Password'] ?? '');
                $confirmPassword = (string) ($_POST['ConfirmPassword'] ?? '');
                $editingUser = $editingId > 0;
                $formMode = $editingUser ? 'edit' : 'add';
                if ($formValues['FirstName'] === '' || mb_strlen($formValues['FirstName']) > 75) $errors[] = 'First Name is required and must be 75 characters or fewer.';
                if ($formValues['LastName'] === '' || mb_strlen($formValues['LastName']) > 75) $errors[] = 'Last Name is required and must be 75 characters or fewer.';
                if (!in_array($formValues['Sex'], ['Male', 'Female'], true)) $errors[] = 'Select Male or Female for Sex.';
                if (!preg_match('/\A[A-Za-z0-9._-]{3,50}\z/', $formValues['Username'])) $errors[] = 'Username must be 3 to 50 characters using letters, numbers, dots, underscores, or hyphens.';
                if ($formValues['Phone'] !== '' && mb_strlen($formValues['Phone']) > 30) $errors[] = 'Phone must be 30 characters or fewer.';
                if (!filter_var($formValues['Email'], FILTER_VALIDATE_EMAIL) || mb_strlen($formValues['Email']) > 150) $errors[] = 'Enter a valid email address of 150 characters or fewer.';
                if (!in_array($formValues['UserType'], ['Admin', 'Student'], true)) $errors[] = 'Select a valid User Type.';
                if (!in_array($formValues['UserStatus'], ['Active', 'Not Active'], true)) $errors[] = 'Select a valid User Status.';
                if (!$editingUser && (strlen($password) < 8 || strlen($password) > 72)) $errors[] = 'Password must be between 8 and 72 bytes.';
                if (!$editingUser && $password !== $confirmPassword) $errors[] = 'Passwords do not match.';

                $existingPicture = null;
                if ($editingUser) {
                    $currentUser = $conn->prepare('SELECT ProfilePicture FROM users WHERE user_id = ? LIMIT 1');
                    $currentUser->bind_param('i', $editingId);
                    $currentUser->execute();
                    $currentUser->bind_result($existingPicture);
                    if (!$currentUser->fetch()) {
                        $errors[] = 'The selected user could not be found.';
                    } else {
                        $formValues['ProfilePicture'] = $existingPicture === null ? null : (string) $existingPicture;
                    }
                    $currentUser->close();
                }
                if (!$errors) {
                    if ($editingUser) {
                        $duplicate = $conn->prepare('SELECT user_id FROM users WHERE (Username = ? OR Email = ?) AND user_id <> ? LIMIT 1');
                        $duplicate->bind_param('ssi', $formValues['Username'], $formValues['Email'], $editingId);
                    } else {
                        $duplicate = $conn->prepare('SELECT user_id FROM users WHERE Username = ? OR Email = ? LIMIT 1');
                        $duplicate->bind_param('ss', $formValues['Username'], $formValues['Email']);
                    }
                    $duplicate->execute();
                    $duplicate->store_result();
                    if ($duplicate->num_rows > 0) $errors[] = 'That username or email address is already in use.';
                    $duplicate->close();
                }

                $newPicturePath = null;
                $picturePath = $existingPicture;
                if (!$errors) {
                    [$newPicturePath, $uploadError] = users_save_picture($_FILES['ProfilePicture'] ?? null);
                    if ($uploadError !== null) $errors[] = $uploadError;
                    elseif ($newPicturePath !== null) $picturePath = $newPicturePath;
                }
                if (!$errors) {
                    $phone = $formValues['Phone'] === '' ? null : $formValues['Phone'];
                    if ($editingUser) {
                        $update = $conn->prepare('UPDATE users SET FirstName = ?, LastName = ?, Sex = ?, Username = ?, Phone = ?, Email = ?, ProfilePicture = ?, UserType = ?, UserStatus = ? WHERE user_id = ?');
                        $update->bind_param('sssssssssi', $formValues['FirstName'], $formValues['LastName'], $formValues['Sex'], $formValues['Username'], $phone, $formValues['Email'], $picturePath, $formValues['UserType'], $formValues['UserStatus'], $editingId);
                        $update->execute();
                        $update->close();
                        $_SESSION['users_notice'] = 'User account updated successfully.';
                    } else {
                        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                        $insert = $conn->prepare('INSERT INTO users (FirstName, LastName, Sex, Username, Password, Phone, Email, ProfilePicture, UserType, UserStatus) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $insert->bind_param('ssssssssss', $formValues['FirstName'], $formValues['LastName'], $formValues['Sex'], $formValues['Username'], $passwordHash, $phone, $formValues['Email'], $picturePath, $formValues['UserType'], $formValues['UserStatus']);
                        $insert->execute();
                        $insert->close();
                        $_SESSION['users_notice'] = 'User account created successfully.';
                    }
                    auth_redirect('admin/users.php');
                }
                if ($newPicturePath !== null) @unlink(dirname(__DIR__) . '/' . $newPicturePath);
            } elseif ($action === 'status') {
                if ($targetId < 1) {
                    $errors[] = 'Select a valid user account.';
                } else {
                    $statusQuery = $conn->prepare('SELECT UserStatus FROM users WHERE user_id = ? LIMIT 1');
                    $statusQuery->bind_param('i', $targetId);
                    $statusQuery->execute();
                    $statusQuery->bind_result($targetStatus);
                    if (!$statusQuery->fetch()) {
                        $errors[] = 'The selected user could not be found.';
                        $statusQuery->close();
                    } else {
                        $nextStatus = $targetStatus === 'Active' ? 'Not Active' : 'Active';
                        $statusQuery->close();
                        $statusUpdate = $conn->prepare('UPDATE users SET UserStatus = ? WHERE user_id = ?');
                        $statusUpdate->bind_param('si', $nextStatus, $targetId);
                        $statusUpdate->execute();
                        $statusUpdate->close();
                        $_SESSION['users_notice'] = $nextStatus === 'Active' ? 'User account activated.' : 'User account deactivated.';
                        auth_redirect('admin/users.php');
                    }
                }
            } elseif ($action === 'delete') {
                if ($targetId < 1) {
                    $errors[] = 'Select a valid user account.';
                } elseif ($targetId === $adminId) {
                    $errors[] = 'You cannot delete your own currently logged-in account.';
                } else {
                    $referenceCheck = $conn->prepare('SELECT COUNT(*) FROM applications WHERE student_id = ?');
                    $referenceCheck->bind_param('i', $targetId);
                    $referenceCheck->execute();
                    $referenceCheck->bind_result($applicationCount);
                    $referenceCheck->fetch();
                    $referenceCheck->close();
                    if ((int) $applicationCount > 0) {
                        $errors[] = 'This user has application records and cannot be deleted. Deactivate the account instead.';
                    } else {
                        $delete = $conn->prepare('DELETE FROM users WHERE user_id = ?');
                        $delete->bind_param('i', $targetId);
                        $delete->execute();
                        $deleted = $delete->affected_rows;
                        $delete->close();
                        if ($deleted !== 1) $errors[] = 'The selected user could not be deleted.';
                        else {
                            $_SESSION['users_notice'] = 'User account deleted.';
                            auth_redirect('admin/users.php');
                        }
                    }
                }
            } else {
                $errors[] = 'That user-management action is not available.';
            }
        } catch (mysqli_sql_exception $exception) {
            if (isset($newPicturePath) && $newPicturePath !== null) @unlink(dirname(__DIR__) . '/' . $newPicturePath);
            error_log('Student Registration System user-management query failed.');
            $errors[] = 'The requested change could not be completed. Check for duplicate account details or related application records.';
        }
    }
}

if ($editingId > 0 && !$editingUser) {
    try {
        $editQuery = $conn->prepare('SELECT FirstName, LastName, Sex, Username, Phone, Email, ProfilePicture, UserType, UserStatus FROM users WHERE user_id = ? LIMIT 1');
        $editQuery->bind_param('i', $editingId);
        $editQuery->execute();
        $editQuery->bind_result($editFirst, $editLast, $editSex, $editUsername, $editPhone, $editEmail, $editPicture, $editType, $editStatus);
        if ($editQuery->fetch()) {
            $editingUser = true;
            $formMode = 'edit';
            $formValues = ['FirstName' => (string) $editFirst, 'LastName' => (string) $editLast, 'Sex' => (string) $editSex, 'Username' => (string) $editUsername, 'Phone' => (string) $editPhone, 'Email' => (string) $editEmail, 'ProfilePicture' => $editPicture === null ? null : (string) $editPicture, 'UserType' => (string) $editType, 'UserStatus' => (string) $editStatus];
        } else {
            $errors[] = 'The selected user could not be found.';
            $editingId = 0;
$formMode = 'list';
        }
        $editQuery->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System user edit lookup failed.');
        $errors[] = 'The selected user could not be loaded.';
        $editingId = 0;
$formMode = 'list';
    }
}

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$typeFilter = (string) ($_GET['type'] ?? '');
$statusFilter = (string) ($_GET['status'] ?? '');
if (!in_array($typeFilter, ['', 'Admin', 'Student'], true)) $typeFilter = '';
if (!in_array($statusFilter, ['', 'Active', 'Not Active'], true)) $statusFilter = '';
$currentPage = max(1, users_valid_id($_GET['page'] ?? 1));
$perPage = 20;
$filters = [];
$filterTypes = '';
$filterValues = [];
if ($search !== '') {
    $filters[] = "(FirstName LIKE ? OR LastName LIKE ? OR CONCAT(FirstName, ' ', LastName) LIKE ? OR Username LIKE ? OR Email LIKE ?)";
    $like = '%' . $search . '%';
    $filterTypes .= 'sssss';
    array_push($filterValues, $like, $like, $like, $like, $like);
}
if ($typeFilter !== '') { $filters[] = 'UserType = ?'; $filterTypes .= 's'; $filterValues[] = $typeFilter; }
if ($statusFilter !== '') { $filters[] = 'UserStatus = ?'; $filterTypes .= 's'; $filterValues[] = $statusFilter; }
$whereSql = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
$users = [];
$totalUsers = 0;
$pageError = '';
try {
    $countQuery = $conn->prepare('SELECT COUNT(*) FROM users' . $whereSql);
    users_bind_params($countQuery, $filterTypes, $filterValues);
    $countQuery->execute();
    $countQuery->bind_result($totalUsers);
    $countQuery->fetch();
    $countQuery->close();
    $totalUsers = (int) $totalUsers;
    $totalPages = max(1, (int) ceil($totalUsers / $perPage));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $perPage;
    $listQuery = $conn->prepare('SELECT user_id, ProfilePicture, FirstName, LastName, Username, Email, Phone, Sex, UserType, UserStatus, CreatedAt FROM users' . $whereSql . ' ORDER BY user_id DESC LIMIT ? OFFSET ?');
    $listTypes = $filterTypes . 'ii';
    $listValues = $filterValues;
    $listValues[] = $perPage;
    $listValues[] = $offset;
    users_bind_params($listQuery, $listTypes, $listValues);
    $listQuery->execute();
    $listQuery->bind_result($rowId, $rowPicture, $rowFirst, $rowLast, $rowUsername, $rowEmail, $rowPhone, $rowSex, $rowType, $rowStatus, $rowCreated);
    while ($listQuery->fetch()) {
        $users[] = ['id' => (int) $rowId, 'picture' => $rowPicture === null ? null : (string) $rowPicture, 'first' => (string) $rowFirst, 'last' => (string) $rowLast, 'username' => (string) $rowUsername, 'email' => (string) $rowEmail, 'phone' => $rowPhone === null ? '' : (string) $rowPhone, 'sex' => $rowSex === null ? '' : (string) $rowSex, 'type' => (string) $rowType, 'status' => (string) $rowStatus, 'created' => (string) $rowCreated];
    }
    $listQuery->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Student Registration System user list query failed.');
    $pageError = 'User accounts are temporarily unavailable. Please try again later.';
    $users = [];
    $totalUsers = 0;
    $totalPages = 1;
}

$queryBase = ['q' => $search, 'type' => $typeFilter, 'status' => $statusFilter];
$adminName = users_escape((string) ($_SESSION['name'] ?? 'Administrator'));
$csrf = users_escape(auth_csrf_token());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title>User Management | Student Registration System</title>
    <link rel="stylesheet" href="<?= users_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body class="admin-dashboard-body">
<a class="skip-link" href="#users-main">Skip to user management</a>
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar" aria-label="Admin navigation">
        <a class="admin-brand" href="<?= users_escape(auth_url('index.php')) ?>"><span class="admin-brand-mark" aria-hidden="true">SR</span><span><strong>Student Registration</strong><small>Administration</small></span></a>
        <nav class="admin-side-nav" aria-label="Dashboard sections">
            <span class="admin-nav-caption">WORKSPACE</span>
            <a class="admin-side-link" href="<?= users_escape(auth_url('admin/dashboard.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Dashboard</span></a>
            <a class="admin-side-link is-current" href="<?= users_escape(auth_url('admin/users.php')) ?>" aria-current="page"><span class="admin-nav-symbol" aria-hidden="true">U</span><span>Users</span></a>
            <a class="admin-side-link" href="<?= users_escape(auth_url('admin/departments.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">D</span><span>Departments</span></a>
            <a class="admin-side-link" href="<?= users_escape(auth_url('admin/courses.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">C</span><span>Courses</span></a>
            <a class="admin-side-link" href="<?= users_escape(auth_url('admin/applications.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">A</span><span>Applications</span></a>
            <span class="admin-nav-caption admin-nav-caption-secondary">PORTAL</span>
            <a class="admin-side-link" href="<?= users_escape(auth_url('index.php')) ?>"><span class="admin-nav-symbol" aria-hidden="true">↗</span><span>View Home</span></a>
        </nav>
        <form class="admin-sidebar-logout" action="<?= users_escape(auth_url('auth/logout.php')) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button type="submit"><span class="admin-nav-symbol" aria-hidden="true">↪</span> Logout</button></form>
        <div class="admin-sidebar-foot">University administration portal</div>
    </aside>
    <div class="admin-dashboard-main">
        <?php $adminAvatar = auth_profile_avatar($adminPicture === null ? null : (string) $adminPicture, $adminSex === null ? null : (string) $adminSex, $adminName); ?>
        <header class="admin-topbar"><div><p class="admin-kicker">ADMINISTRATION</p><h1>User Management</h1></div><div class="admin-account"><img class="admin-avatar admin-avatar-image" src="<?= users_escape($adminAvatar['src']) ?>" alt="<?= users_escape($adminAvatar['alt']) ?>"><span class="admin-account-copy"><strong><?= $adminName ?></strong><small>Administrator</small></span><a class="admin-view-site" href="<?= users_escape(auth_url('admin/dashboard.php')) ?>">Dashboard</a></div></header>
        <main id="users-main" class="admin-content users-management-content">
            <?php if ($notice !== ''): ?><div class="users-notice" role="status"><?= users_escape($notice) ?></div><?php endif; ?>
            <?php if ($errors !== []): ?><div class="admin-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= users_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <?php if ($pageError !== ''): ?><div class="admin-alert" role="alert"><?= users_escape($pageError) ?></div><?php endif; ?>
            <?php if ($formMode === 'list'): ?>
                <section class="admin-welcome users-welcome">
                    <div><p class="admin-section-eyebrow">ACCOUNT DIRECTORY</p><h2>Manage user accounts</h2><p>Search, update access, and maintain student and administrator accounts.</p></div>
                    <div class="users-welcome-actions"><form method="get" action="<?= users_escape(auth_url('admin/users.php')) ?>"><input type="hidden" name="mode" value="add"><button class="users-add-new-button" type="submit">Add New User</button></form><span class="users-result-count"><?= number_format($totalUsers) ?> users</span></div>
                </section>
                <section class="users-directory-panel" aria-labelledby="users-list-title">
                    <div class="users-directory-heading"><div><p class="admin-section-eyebrow">ACCOUNT DIRECTORY</p><h2 id="users-list-title">Users</h2></div><span><?= number_format($totalUsers) ?> matching</span></div>
                    <form class="users-filter-form" method="get" action="<?= users_escape(auth_url('admin/users.php')) ?>">
                        <label class="users-search-field">Search<input type="search" name="q" value="<?= users_escape($search) ?>" placeholder="Name, username, or email"></label>
                        <label>User Type<select name="type"><option value="">All types</option><option value="Admin" <?= $typeFilter === 'Admin' ? 'selected' : '' ?>>Admin</option><option value="Student" <?= $typeFilter === 'Student' ? 'selected' : '' ?>>Student</option></select></label>
                        <label>User Status<select name="status"><option value="">All statuses</option><option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option><option value="Not Active" <?= $statusFilter === 'Not Active' ? 'selected' : '' ?>>Not Active</option></select></label>
                        <div class="users-filter-actions"><button class="admin-top-logout" type="submit">Apply Filters</button><a href="<?= users_escape(auth_url('admin/users.php')) ?>">Clear</a></div>
                    </form>
                    <?php if ($pageError !== ''): ?>
                        <p class="admin-empty-state">User records are temporarily unavailable.</p>
                    <?php elseif ($users === []): ?>
                        <p class="admin-empty-state"><strong>No matching user accounts.</strong><br>Adjust the search or filters, or add a new user.</p>
                    <?php else: ?>
                        <div class="users-table-wrap"><table class="users-table">
                            <thead><tr><th>User ID</th><th>Picture</th><th>First Name</th><th>Last Name</th><th>Username</th><th>Email</th><th>Phone</th><th>Sex</th><th>User Type</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
                            <tbody><?php foreach ($users as $user): ?>
                                <?php $userAvatar = auth_profile_avatar($user['picture'], $user['sex'], $user['first'] . ' ' . $user['last']); ?>
                                <tr>
                                    <td data-label="User ID">#<?= $user['id'] ?></td>
                                    <td data-label="Profile Picture"><img class="users-profile-picture" src="<?= users_escape($userAvatar['src']) ?>" alt="<?= users_escape($userAvatar['alt']) ?>"></td>
                                    <td data-label="First Name"><?= users_escape($user['first']) ?></td><td data-label="Last Name"><?= users_escape($user['last']) ?></td>
                                    <td data-label="Username"><?= users_escape($user['username']) ?></td><td data-label="Email"><a href="mailto:<?= users_escape($user['email']) ?>"><?= users_escape($user['email']) ?></a></td>
                                    <td data-label="Phone"><?= users_escape($user['phone'] !== '' ? $user['phone'] : '—') ?></td><td data-label="Sex"><?= users_escape($user['sex'] !== '' ? $user['sex'] : '—') ?></td>
                                    <td data-label="User Type"><?= users_escape($user['type']) ?></td><td data-label="User Status"><span class="admin-status <?= $user['status'] === 'Active' ? 'admin-status-approved' : 'admin-status-rejected' ?>"><?= users_escape($user['status']) ?></span></td>
                                    <td data-label="Created Date"><?= users_escape(users_display_date($user['created'])) ?></td>
                                    <td data-label="Actions" class="users-actions-cell">
                                        <a class="users-action-link" href="<?= users_escape(auth_url('admin/users.php?edit=' . $user['id'])) ?>">Edit</a>
                                        <form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="user_id" value="<?= $user['id'] ?>"><button class="users-action-link" type="submit"><?= $user['status'] === 'Active' ? 'Deactivate' : 'Activate' ?></button></form>
                                        <?php if ($user['id'] === $adminId): ?><span class="users-self-label">Current account</span><?php else: ?><form method="post" onsubmit="return confirm('Delete this user account? This cannot be undone.');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= $user['id'] ?>"><button class="users-action-link users-action-danger" type="submit">Delete</button></form><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                        <?php if ($totalPages > 1): ?><nav class="users-pagination" aria-label="User list pages"><span>Page <?= $currentPage ?> of <?= $totalPages ?></span><div><?php if ($currentPage > 1): ?><a href="<?= users_escape(auth_url('admin/users.php?' . http_build_query($queryBase + ['page' => $currentPage - 1]))) ?>">Previous</a><?php endif; ?><?php if ($currentPage < $totalPages): ?><a href="<?= users_escape(auth_url('admin/users.php?' . http_build_query($queryBase + ['page' => $currentPage + 1]))) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="admin-welcome users-welcome users-form-mode-heading">
                    <div><p class="admin-section-eyebrow">ACCOUNT DIRECTORY</p><h2><?= $formMode === 'edit' ? 'Edit User' : 'Add New User' ?></h2><p><?= $formMode === 'edit' ? 'Update this account’s details and access.' : 'Create a user account with the appropriate role and status.' ?></p></div>
                    <a class="users-back-button" href="<?= users_escape(auth_url('admin/users.php')) ?>">Cancel / Back to Users</a>
                </section>
                <section class="users-form-panel" aria-label="<?= $formMode === 'edit' ? 'Edit User' : 'Add New User' ?> form">
                    <form class="users-form" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="user_id" value="<?= $editingUser ? $editingId : 0 ?>">
                        <?php if ($editingUser): ?>
                            <?php $editAvatar = auth_profile_avatar($formValues['ProfilePicture'], $formValues['Sex'], $formValues['FirstName'] . ' ' . $formValues['LastName']); ?>
                            <section class="users-edit-profile-section" aria-label="Profile picture">
                                <div class="users-edit-picture-current">
                                    <img class="users-edit-picture-preview" src="<?= users_escape($editAvatar['src']) ?>" alt="<?= users_escape($editAvatar['alt']) ?>">
                                    <span class="users-edit-picture-caption">Current Profile Picture</span>
                                </div>
                                <label class="users-edit-picture-upload">Change Photo
                                    <input type="file" name="ProfilePicture" accept="image/jpeg,image/png,image/webp">
                                </label>
                                <span class="users-optional">Optional, JPEG/PNG/WebP, up to 2 MB</span>
                            </section>
                            <section class="users-edit-section" aria-labelledby="users-personal-heading">
                                <h3 id="users-personal-heading">Personal Information</h3>
                                <div class="users-form-grid">
                                    <label>First Name<input name="FirstName" maxlength="75" required value="<?= users_escape($formValues['FirstName']) ?>"></label>
                                    <label>Last Name<input name="LastName" maxlength="75" required value="<?= users_escape($formValues['LastName']) ?>"></label>
                                    <label>Sex<select name="Sex" required><option value="">Select sex</option><?php foreach (['Male', 'Female'] as $sex): ?><option value="<?= $sex ?>" <?= $formValues['Sex'] === $sex ? 'selected' : '' ?>><?= $sex ?></option><?php endforeach; ?></select></label>
                                    <label>Phone <span class="users-optional">(optional)</span><input name="Phone" maxlength="30" value="<?= users_escape($formValues['Phone']) ?>"></label>
                                    <label>Email<input type="email" name="Email" maxlength="150" required value="<?= users_escape($formValues['Email']) ?>"></label>
                                </div>
                            </section>
                            <section class="users-edit-section" aria-labelledby="users-account-heading">
                                <h3 id="users-account-heading">Account Information</h3>
                                <div class="users-form-grid">
                                    <label>Username<input name="Username" maxlength="50" autocomplete="off" required value="<?= users_escape($formValues['Username']) ?>"></label>
                                    <label>User Type<select name="UserType" required><?php foreach (['Admin', 'Student'] as $userType): ?><option value="<?= $userType ?>" <?= $formValues['UserType'] === $userType ? 'selected' : '' ?>><?= $userType ?></option><?php endforeach; ?></select></label>
                                    <label>User Status<select name="UserStatus" required><?php foreach (['Active', 'Not Active'] as $userStatus): ?><option value="<?= $userStatus ?>" <?= $formValues['UserStatus'] === $userStatus ? 'selected' : '' ?>><?= $userStatus ?></option><?php endforeach; ?></select></label>
                                </div>
                            </section>
                        <?php else: ?>
                            <div class="users-form-grid">
                                <label>First Name<input name="FirstName" maxlength="75" required value="<?= users_escape($formValues['FirstName']) ?>"></label>
                                <label>Last Name<input name="LastName" maxlength="75" required value="<?= users_escape($formValues['LastName']) ?>"></label>
                                <label>Sex<select name="Sex" required><option value="">Select sex</option><?php foreach (['Male', 'Female'] as $sex): ?><option value="<?= $sex ?>" <?= $formValues['Sex'] === $sex ? 'selected' : '' ?>><?= $sex ?></option><?php endforeach; ?></select></label>
                                <label>Username<input name="Username" maxlength="50" autocomplete="off" required value="<?= users_escape($formValues['Username']) ?>"></label>
                                <label>Password<input type="password" name="Password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                                <label>Confirm Password<input type="password" name="ConfirmPassword" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                                <label>Phone <span class="users-optional">(optional)</span><input name="Phone" maxlength="30" value="<?= users_escape($formValues['Phone']) ?>"></label>
                                <label>Email<input type="email" name="Email" maxlength="150" required value="<?= users_escape($formValues['Email']) ?>"></label>
                                <label>Profile Picture <span class="users-optional">(optional, up to 2 MB)</span><input type="file" name="ProfilePicture" accept="image/jpeg,image/png,image/webp"></label>
                                <label>User Type<select name="UserType" required><?php foreach (['Admin', 'Student'] as $userType): ?><option value="<?= $userType ?>" <?= $formValues['UserType'] === $userType ? 'selected' : '' ?>><?= $userType ?></option><?php endforeach; ?></select></label>
                                <label>User Status<select name="UserStatus" required><?php foreach (['Active', 'Not Active'] as $userStatus): ?><option value="<?= $userStatus ?>" <?= $formValues['UserStatus'] === $userStatus ? 'selected' : '' ?>><?= $userStatus ?></option><?php endforeach; ?></select></label>
                            </div>
                        <?php endif; ?>
                        <div class="users-form-actions"><button class="auth-button" type="submit"><?= $editingUser ? 'Save Changes' : 'Create User' ?></button></div>
                    </form>
                </section>
            <?php endif; ?>
            <footer class="admin-content-footer"><span>&copy; <?= date('Y') ?> Student Registration System</span><span>Academic administration</span></footer>
        </main>
    </div>
</div>
</body>
</html>
