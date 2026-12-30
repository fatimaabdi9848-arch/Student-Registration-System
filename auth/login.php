<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
auth_start_session();
if (auth_is_logged_in()) {
    auth_redirect('index.php');
}
$notice = (string) ($_SESSION['auth_notice'] ?? '');
unset($_SESSION['auth_notice']);
$error = '';
$username = (string) ($_COOKIE[AUTH_REMEMBER_COOKIE] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'This form expired. Please try again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } elseif ($conn instanceof mysqli) {
        try {
            $statement = $conn->prepare('SELECT user_id, FirstName, LastName, Username, Password, UserType, UserStatus FROM users WHERE Username = ? LIMIT 1');
            $statement->bind_param('s', $username);
            $statement->execute();
            $statement->bind_result($userId, $firstName, $lastName, $dbUsername, $passwordHash, $userType, $userStatus);
            $found = $statement->fetch();
            $statement->close();
            if ($found && $userStatus === 'Active' && password_verify($password, (string) $passwordHash)) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $userId;
                $_SESSION['name'] = trim((string) $firstName . ' ' . (string) $lastName);
                $_SESSION['username'] = (string) $dbUsername;
                $_SESSION['role'] = (string) $userType;
                $_SESSION['last_activity'] = time();
                if (!empty($_POST['remember_username'])) {
                    $secure = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
                    setcookie(AUTH_REMEMBER_COOKIE, (string) $dbUsername, ['expires' => time() + 30 * 86400, 'path' => auth_base_path(), 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
                } else {
                    auth_clear_remember_cookie();
                }
                $_SESSION['login_success'] = 'You are signed in.';
                auth_redirect($userType === 'Admin' ? 'admin/dashboard.php' : ($userType === 'Student' ? 'student/dashboard.php' : 'index.php'));
            }
            $error = 'Sign-in details were not accepted. Check your username and password, or contact the administrator if your account is inactive.';
        } catch (mysqli_sql_exception $exception) {
            error_log('Student Registration System login query failed.');
            $error = 'Sign-in is temporarily unavailable. Please try again later.';
        }
    } else {
        $error = 'Sign-in is temporarily unavailable. Please try again later.';
    }
}
$pageTitle = 'Sign In';
require __DIR__ . '/page_start.php';
?>
<main id="main-content" class="auth-page">
    <section class="auth-card auth-card-narrow" aria-labelledby="auth-title">
        <p class="auth-eyebrow">STUDENT SERVICES</p><h1 id="auth-title">Welcome back</h1><p class="auth-intro">Sign in to your Student Registration System account.</p>
        <?php if ($notice !== ''): ?><div class="auth-message auth-info" role="status"><?= auth_escape($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="auth-message auth-error" role="alert"><?= auth_escape($error) ?></div><?php endif; ?>
        <form method="post" class="auth-form">
            <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
            <label>Username<input name="username" maxlength="50" autocomplete="username" required value="<?= auth_escape($username) ?>"></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <label class="auth-check"><input type="checkbox" name="remember_username" value="1" <?= $username !== '' && isset($_COOKIE[AUTH_REMEMBER_COOKIE]) ? 'checked' : '' ?>> Remember Me</label>
            <button class="auth-button" type="submit">Sign In</button>
        </form>
        <div class="auth-links"><a href="<?= auth_escape(auth_url('auth/forgot_password.php')) ?>">Forgot Password?</a><span>New student? <a href="<?= auth_escape(auth_url('auth/register.php')) ?>">Sign Up</a></span></div>
    </section>
</main>
<?php require __DIR__ . '/page_end.php'; ?>


