<?php $account = current_account(); ?>
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <div class="footer-brand-row">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="" width="42" height="47">
                <div>
                    <strong>Aklan Catholic College</strong>
                    <span>Alumni Management System</span>
                </div>
            </div>
            <p>One home for the records of ACC graduates from Kindergarten to Postgraduate. Keep your information current and stay connected with your alma mater.</p>
        </div>
        <div>
            <h3>Quick Links</h3>
            <ul class="footer-links">
                <li><a href="<?= e(app_url('about.php')) ?>">About ACC</a></li>
                <li><a href="<?= e(app_url('announcements.php')) ?>">Announcements</a></li>
                <li><a href="<?= e(app_url('events.php')) ?>">Events</a></li>
                <li><a href="<?= e(app_url('register.php')) ?>">Register as Alumni</a></li>
                <?php if ($account === null): ?>
                    <li><a href="<?= e(app_url('admin/login.php')) ?>">Administrator Login</a></li>
                <?php endif; ?>
            </ul>
        </div>
        <div>
            <h3>Contact the School</h3>
            <ul class="footer-contact">
                <li>GM Reyes Street, Kalibo, Aklan, Philippines</li>
                <li><a href="https://mail.google.com/mail/?view=cm&fs=1&to=alumniacc6@gmail.com" target="_blank" rel="noopener">alumniacc6@gmail.com</a></li>
            </ul>
            <a class="footer-feedback" href="<?= e($account !== null ? app_url('alumni/messages.php?topic=feedback') : app_url('feedback.php')) ?>">Share Feedback</a>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container">
            <span>&copy; <?= date('Y') ?> Aklan Catholic College. All rights reserved.</span>
            <span>Alumni records are handled in line with the Data Privacy Act of 2012.</span>
        </div>
    </div>
</footer>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
