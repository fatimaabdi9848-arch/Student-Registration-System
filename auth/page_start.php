<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth.php';
auth_is_logged_in();
$title = isset($pageTitle) ? auth_escape((string) $pageTitle) : 'Student Registration System';
$home = auth_escape(auth_url('index.php'));
$login = auth_escape(auth_url('auth/login.php'));
$register = auth_escape(auth_url('auth/register.php'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#142D4E">
    <title><?= $title ?> | Student Registration System</title>
    <link rel="stylesheet" href="<?= auth_escape(auth_url('assets/css/style.css')) ?>">
</head>
<body>
<div class="site-shell">
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="<?= $home ?>"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 48 48" focusable="false"><path d="M24 5 4 14l20 9 16-7.2V29h4V14L24 5Z" fill="currentColor"/><path d="M12 21v10c6.8 6.2 17.2 6.2 24 0V21l-12 5.4L12 21Z" fill="currentColor" opacity=".78"/></svg></span><span class="brand-name">Student Registration System</span></a>
            <div class="header-note"><span class="header-note-label">STUDENT SERVICES</span><span>Student account access</span></div>
        </div>
    </header>
    <?php require dirname(__DIR__) . '/includes/navbar.php'; ?>



