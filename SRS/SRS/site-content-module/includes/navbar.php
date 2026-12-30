<?php

require_once __DIR__ . '/auth.php';

$navLoggedIn = auth_is_logged_in();
$navIsAdmin = $navLoggedIn && (($_SESSION['role'] ?? '') === 'Admin');
$navIsActiveStudent = false;
if ($navLoggedIn && (($_SESSION['role'] ?? '') === 'Student') && isset($conn) && $conn instanceof mysqli) {
    try {
        $navAccountCheck = $conn->prepare('SELECT UserType, UserStatus FROM users WHERE user_id = ? LIMIT 1');
        $navUserId = (int) ($_SESSION['user_id'] ?? 0);
        $navAccountCheck->bind_param('i', $navUserId);
        $navAccountCheck->execute();
        $navAccountCheck->bind_result($navDatabaseRole, $navDatabaseStatus);
        $navIsActiveStudent = $navAccountCheck->fetch() && $navDatabaseRole === 'Student' && $navDatabaseStatus === 'Active';
        $navAccountCheck->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Student Registration System student navigation check failed.');
    }
}
$navHome = auth_escape(auth_url('index.php'));
$navLogin = auth_escape(auth_url('auth/login.php'));
$navRegister = auth_escape(auth_url('auth/register.php'));
$navLogout = auth_escape(auth_url('auth/logout.php'));
$navName = auth_escape((string) ($_SESSION['name'] ?? $_SESSION['username'] ?? 'Account'));
?>
<nav class="primary-nav" aria-label="Main navigation">
    <div class="nav-inner">
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation"><span class="nav-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span><span>Menu</span></button>
        <div class="nav-links" id="primary-navigation">
            <a class="nav-link is-active" href="<?= $navHome ?>" aria-current="page">Home</a>
            <?php if (!empty($homepageNavigation)): ?>
                <a class="nav-link" href="<?= $navHome ?>#departments">Departments</a>
                <a class="nav-link" href="<?= $navHome ?>#courses">Available courses</a>
                <a class="nav-link" href="<?= $navHome ?>#about">About</a>
                <a class="nav-link" href="<?= $navHome ?>#why-choose">Why choose us</a>
                <a class="nav-link" href="<?= $navHome ?>#contact">Contact</a>
            <?php else: ?>
            <a class="nav-link" href="<?= $navHome ?>#departments">Departments</a>
            <a class="nav-link" href="<?= $navHome ?>#courses">Courses</a>
            <a class="nav-link" href="<?= $navHome ?>#about">About</a>
            <a class="nav-link" href="<?= $navHome ?>#contact">Contact</a>
            <?php endif; ?>
            <span class="nav-actions">
                <?php if ($navLoggedIn): ?>
                    <?php if ($navIsAdmin): ?><a class="nav-login" href="<?= auth_escape(auth_url('admin/dashboard.php')) ?>">Admin Dashboard</a><?php endif; ?>
                    <?php if ($navIsActiveStudent): ?><a class="nav-login" href="<?= auth_escape(auth_url('student/dashboard.php')) ?>">Student Dashboard</a><?php endif; ?>
                    <span class="nav-login nav-user-name"><?= $navName ?></span>
                    <form class="nav-logout-form" method="post" action="<?= $navLogout ?>">
                        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
                        <button class="nav-login nav-logout" type="submit">Logout</button>
                    </form>
                <?php else: ?>
                    <a class="nav-login" href="<?= $navLogin ?>">Login</a>
                    <a class="button button-small button-light" href="<?= $navRegister ?>">Sign Up</a>
                <?php endif; ?>
            </span>
        </div>
    </div>
</nav>


