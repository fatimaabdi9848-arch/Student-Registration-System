<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';

auth_start_session();
if (auth_is_logged_in()) {
    auth_redirect('index.php');
}

$errors = [];
$success = '';
$values = ['first_name' => '', 'last_name' => '', 'sex' => '', 'username' => '', 'phone' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $key => $_) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'This form expired. Please try again.';
    }
    if ($values['first_name'] === '' || mb_strlen($values['first_name']) > 75) $errors[] = 'Enter a first name of 1 to 75 characters.';
    if ($values['last_name'] === '' || mb_strlen($values['last_name']) > 75) $errors[] = 'Enter a last name of 1 to 75 characters.';
    if (!in_array($values['sex'], ['Male', 'Female'], true)) $errors[] = 'Select a valid sex option.';
    if (!preg_match('/\A[A-Za-z0-9._-]{3,50}\z/', $values['username'])) $errors[] = 'Username must be 3 to 50 characters using letters, numbers, dots, underscores, or hyphens.';
    if ($values['phone'] !== '' && mb_strlen($values['phone']) > 30) $errors[] = 'Phone must be 30 characters or fewer.';
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 150) $errors[] = 'Enter a valid email address of 150 characters or fewer.';
    if (strlen($password) < 8 || strlen($password) > 72) $errors[] = 'Password must be between 8 and 72 bytes.';
    if ($password !== $confirmPassword) $errors[] = 'Passwords do not match.';

    $uploadedPath = null;
    $file = $_FILES['profile_picture'] ?? null;
    if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            $errors[] = 'The profile picture could not be uploaded.';
        } elseif ((int) $file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Profile picture must be 2 MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file((string) $file['tmp_name']);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $imageInfo = @getimagesize((string) $file['tmp_name']);
            if (!isset($extensions[$mime]) || $imageInfo === false || ($imageInfo['mime'] ?? '') !== $mime) {
                $errors[] = 'Use a valid JPEG, PNG, or WebP image.';
            } else {
                $uploadDirectory = dirname(__DIR__) . '/assets/uploads';
                if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                    $errors[] = 'Profile picture uploads are temporarily unavailable.';
                } else {
                    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                    if (move_uploaded_file((string) $file['tmp_name'], $uploadDirectory . '/' . $fileName)) {
                        $uploadedPath = 'assets/uploads/' . $fileName;
                    } else {
                        $errors[] = 'The profile picture could not be saved.';
                    }
                }
            }
        }
    }

    if (!$errors && $conn instanceof mysqli) {
        try {
            $duplicate = $conn->prepare('SELECT user_id FROM users WHERE Username = ? OR Email = ? LIMIT 1');
            $duplicate->bind_param('ss', $values['username'], $values['email']);
            $duplicate->execute();
            $duplicate->store_result();
            if ($duplicate->num_rows > 0) {
                $errors[] = 'That username or email is already in use.';
            }
            $duplicate->close();

            if (!$errors) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $phone = $values['phone'] === '' ? null : $values['phone'];
                $profilePicture = $uploadedPath;
                $userType = 'Student';
                $userStatus = 'Active';
                $insert = $conn->prepare('INSERT INTO users (FirstName, LastName, Sex, Username, Password, Phone, Email, ProfilePicture, UserType, UserStatus) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insert->bind_param('ssssssssss', $values['first_name'], $values['last_name'], $values['sex'], $values['username'], $passwordHash, $phone, $values['email'], $profilePicture, $userType, $userStatus);
                $insert->execute();
                $insert->close();
                $success = 'Your student account has been created. You can now sign in.';
                $values = ['first_name' => '', 'last_name' => '', 'sex' => '', 'username' => '', 'phone' => '', 'email' => ''];
            }
        } catch (mysqli_sql_exception $exception) {
            error_log('Student Registration System registration query failed.');
            $errors[] = 'Registration is temporarily unavailable. Please try again later.';
        }
    } elseif (!$errors) {
        $errors[] = 'Registration is temporarily unavailable. Please try again later.';
    }
}

$pageTitle = 'Create Student Account';
require __DIR__ . '/page_start.php';
?>
<main id="main-content" class="auth-page">
    <section class="auth-card" aria-labelledby="auth-title">
        <p class="auth-eyebrow">STUDENT SERVICES</p>
        <h1 id="auth-title">Create your account</h1>
        <p class="auth-intro">Register as a student to get started.</p>
        <?php if ($success !== ''): ?><div class="auth-message auth-success" role="status"><?= auth_escape($success) ?> <a href="<?= auth_escape(auth_url('auth/login.php')) ?>">Sign in</a>.</div><?php endif; ?>
        <?php if ($errors): ?><div class="auth-message auth-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= auth_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="auth-form">
            <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
            <div class="auth-grid">
                <label>First Name<input name="first_name" maxlength="75" autocomplete="given-name" required value="<?= auth_escape($values['first_name']) ?>"></label>
                <label>Last Name<input name="last_name" maxlength="75" autocomplete="family-name" required value="<?= auth_escape($values['last_name']) ?>"></label>
                <label>Sex<select name="sex" required><option value="">Select an option</option><?php foreach (['Male', 'Female'] as $sex): ?><option value="<?= auth_escape($sex) ?>" <?= $values['sex'] === $sex ? 'selected' : '' ?>><?= auth_escape($sex) ?></option><?php endforeach; ?></select></label>
                <label>Username<input name="username" maxlength="50" autocomplete="username" required value="<?= auth_escape($values['username']) ?>"></label>
                <label>Password<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                <label>Confirm Password<input type="password" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                <label>Phone <span class="auth-optional">(optional)</span><input name="phone" maxlength="30" autocomplete="tel" value="<?= auth_escape($values['phone']) ?>"></label>
                <label>Email<input type="email" name="email" maxlength="150" autocomplete="email" required value="<?= auth_escape($values['email']) ?>"></label>
                <label class="auth-full">Profile Picture <span class="auth-optional">(optional, JPEG/PNG/WebP, up to 2 MB)</span><input type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp"></label>
            </div>
            <div class="auth-actions"><button class="auth-button" type="submit">Create Account</button><button class="auth-button auth-button-secondary" type="reset">Reset</button></div>
        </form>
        <p class="auth-switch">Already registered? <a href="<?= auth_escape(auth_url('auth/login.php')) ?>">Sign in</a></p>
    </section>
</main>
<?php require __DIR__ . '/page_end.php'; ?>


