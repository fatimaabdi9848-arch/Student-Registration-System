<?php

declare(strict_types=1);

$studentPortalHeading = (string) ($studentPortalHeading ?? 'Student Portal');
$studentPortalName = trim((string) ($studentName ?? $_SESSION['name'] ?? 'Student'));
$studentPortalAvatar = auth_profile_avatar(isset($studentPicture) ? (string) $studentPicture : null, isset($studentSex) ? (string) $studentSex : null, $studentPortalName);
?>
<header class="admin-topbar">
    <div>
        <p class="admin-kicker">STUDENT SERVICES</p>
        <h1><?= auth_escape($studentPortalHeading) ?></h1>
    </div>
    <div class="admin-account">
        <img class="admin-avatar admin-avatar-image" src="<?= auth_escape($studentPortalAvatar['src']) ?>" alt="<?= auth_escape($studentPortalAvatar['alt']) ?>">
        <span class="admin-account-copy"><strong><?= auth_escape($studentPortalName) ?></strong><small>Student</small></span>
    </div>
</header>
