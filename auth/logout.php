<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
auth_start_session();
auth_is_logged_in();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (auth_valid_csrf($_POST['csrf_token'] ?? null)) {
        auth_destroy_session();
        auth_start_session();
        $_SESSION['auth_notice'] = 'You have been signed out.';
        auth_redirect('auth/login.php');
    }
    http_response_code(400);
    $logoutError = 'This sign-out form expired. Please try again.';
} else {
    $logoutError = '';
}
$pageTitle = 'Sign Out';
require __DIR__ . '/page_start.php';
?>
<main id="main-content" class="auth-page"><section class="auth-card auth-card-narrow" aria-labelledby="auth-title"><p class="auth-eyebrow">STUDENT SERVICES</p><h1 id="auth-title">Sign out</h1>
    <?php if ($logoutError !== ''): ?><div class="auth-message auth-error" role="alert"><?= auth_escape($logoutError) ?></div><?php endif; ?>
    <p class="auth-intro">Sign out of your account on this device.</p><form method="post" class="auth-form"><input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>"><button class="auth-button" type="submit">Sign Out</button></form>
</section></main>
<?php require __DIR__ . '/page_end.php'; ?>
