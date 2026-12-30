<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
auth_start_session();
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    if (!auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'This form expired. Please try again.';
    } elseif ($identifier === '' || mb_strlen($identifier) > 150 || (!filter_var($identifier, FILTER_VALIDATE_EMAIL) && !preg_match('/\\A[A-Za-z0-9._-]{3,50}\\z/', $identifier))) {
        $error = 'Enter your username or email address.';
    } else {
        $message = 'For your account security, password resets are handled by the university administrator. Please contact the administrator for assistance. This page does not send email or change passwords.';
    }
}
$pageTitle = 'Password Assistance';
require __DIR__ . '/page_start.php';
?>
<main id="main-content" class="auth-page">
    <section class="auth-card auth-card-narrow" aria-labelledby="auth-title">
        <p class="auth-eyebrow">ACCOUNT SUPPORT</p><h1 id="auth-title">Password assistance</h1><p class="auth-intro">Request guidance for regaining access to your account.</p>
        <?php if ($message !== ''): ?><div class="auth-message auth-info" role="status"><?= auth_escape($message) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="auth-message auth-error" role="alert"><?= auth_escape($error) ?></div><?php endif; ?>
        <form method="post" class="auth-form"><input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>"><label>Username or Email<input name="identifier" maxlength="150" autocomplete="username" required value="<?= auth_escape((string) ($_POST['identifier'] ?? '')) ?>"></label><button class="auth-button" type="submit">Request Assistance</button></form>
        <p class="auth-switch"><a href="<?= auth_escape(auth_url('auth/login.php')) ?>">Return to sign in</a></p>
    </section>
</main>
<?php require __DIR__ . '/page_end.php'; ?>


