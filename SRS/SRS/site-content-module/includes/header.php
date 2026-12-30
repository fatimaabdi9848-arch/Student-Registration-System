<?php

$pageTitle = $pageTitle ?? 'Student Registration System';
$siteTitle = $siteTitle ?? 'Student Registration System';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Explore departments and courses through the Student Registration System university portal.">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/main.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <div class="site-shell">
        <header class="site-header">
            <div class="header-inner">
                <a class="brand" href="index.php" aria-label="<?= htmlspecialchars($siteTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> home">
                    <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 48 48" focusable="false"><path d="M24 5 4 14l20 9 16-7.2V29h4V14L24 5Z" fill="currentColor"/><path d="M12 21v10c6.8 6.2 17.2 6.2 24 0V21l-12 5.4L12 21Z" fill="currentColor" opacity=".78"/></svg></span>
                    <span class="brand-name"><?= htmlspecialchars($siteTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                </a>
            </div>
        </header>


