<footer class="site-footer" id="contact">
    <div class="footer-main">
        <div class="footer-brand-block"><a class="footer-brand" href="index.php"><?= $escape($siteTitle) ?></a><p><?= $escape($siteContent['footer_text'] ?? 'Student Registration System') ?></p></div>
        <div class="footer-links-block"><h2>Explore</h2><a href="index.php#departments">Departments</a><a href="index.php#courses">Courses</a><a href="index.php#about">About</a></div>
        <div class="footer-contact-block">
            <h2>Contact</h2>
            <?php if (!empty($siteContent['contact_email'])): ?><a href="mailto:<?= $escape($siteContent['contact_email']) ?>"><?= $escape($siteContent['contact_email']) ?></a><?php endif; ?>
            <?php if (!empty($siteContent['contact_phone'])): ?><a href="tel:<?= $escape($siteContent['contact_phone']) ?>"><?= $escape($siteContent['contact_phone']) ?></a><?php endif; ?>
            <?php if (empty($siteContent['contact_email']) && empty($siteContent['contact_phone'])): ?><span>Contact information is currently unavailable.</span><?php endif; ?>
        </div>
    </div>
    <div class="footer-bottom"><span>&copy; <?= date('Y') ?> <?= $escape($siteTitle) ?></span><span>University information and student services</span></div>
</footer>
    </div>
</body>
</html>

