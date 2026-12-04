<?php
require_once __DIR__ . '/../app/bootstrap.php';

$account = current_account();
$totalRecords = (int) db_value('SELECT COUNT(*) FROM alumni', [], 0);
$totalPeople = (int) db_value('SELECT COUNT(DISTINCT email) FROM alumni', [], 0);
$upcomingEventCount = (int) db_value(
    'SELECT COUNT(*) FROM events WHERE is_published = 1 AND start_date >= CURDATE()',
    [],
    0
);
$latestAnnouncements = db_all(
    'SELECT * FROM announcements WHERE is_published = 1 ORDER BY created_at DESC LIMIT 3'
);
$upcomingEvents = db_all(
    'SELECT * FROM events WHERE is_published = 1 AND start_date >= CURDATE() ORDER BY start_date ASC LIMIT 3'
);
if ($upcomingEvents === []) {
    $upcomingEvents = db_all(
        'SELECT * FROM events WHERE is_published = 1 ORDER BY start_date DESC LIMIT 3'
    );
}

$pageTitle = 'Home';
$activeNav = 'home';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="hero">
    <div class="container hero-inner">
        <div class="hero-copy">
            <span class="eyebrow">Aklan Catholic College · Alumni Affairs</span>
            <h1>Your ACC story <em>continues here.</em></h1>
            <p class="hero-lead">
                One verified profile for every ACC graduate, from Kindergarten to Postgraduate.
                Register once, keep your records current, and stay connected with your alma mater.
            </p>
        </div>
    </div>
    <div class="hero-stats">
        <div class="hero-stat"><strong><?= e(number_format($totalRecords)) ?></strong><span>Alumni records</span></div>
        <div class="hero-stat"><strong><?= e(number_format($totalPeople)) ?></strong><span>Registered alumni</span></div>
        <div class="hero-stat"><strong>5</strong><span>Education levels</span></div>
    </div>
</section>

<section class="section section-white">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">From the alumni office</span>
                <h2>Latest announcements</h2>
            </div>
            <a class="btn btn-ghost" href="<?= e(app_url('announcements.php')) ?>">View all announcements</a>
        </div>
        <?php if ($latestAnnouncements): ?>
            <div class="announcement-list">
                <?php foreach ($latestAnnouncements as $announcement): ?>
                    <?php require __DIR__ . '/../app/views/announcement-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-mark">A</div>
                <h3>No announcements yet</h3>
                <p>Official announcements from the alumni office will appear here.</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Mark your calendar</span>
                <h2>Upcoming events</h2>
                <p><?= e(number_format($upcomingEventCount)) ?> upcoming event<?= $upcomingEventCount === 1 ? '' : 's' ?> posted by the school.</p>
            </div>
            <a class="btn btn-ghost" href="<?= e(app_url('events.php')) ?>">View all events</a>
        </div>
        <?php if ($upcomingEvents): ?>
            <div class="grid-3">
                <?php foreach ($upcomingEvents as $event): ?>
                    <?php require __DIR__ . '/../app/views/event-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-mark">E</div>
                <h3>No events posted yet</h3>
                <p>Homecomings, career talks and other alumni activities will be listed here.</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section section-white">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Built for our graduates</span>
                <h2>Everything about your ACC journey in one place</h2>
                <p>The system replaces scattered paper lists with one searchable, secure record managed by the school and kept current by you.</p>
            </div>
        </div>
        <div class="grid-4">
            <div class="feature-card">
                <div class="feature-icon">01</div>
                <h3>One profile, every level</h3>
                <p>Kindergarten, Elementary, High School, Junior High, Senior High, College and Postgraduate records of one person are linked by a single verified email.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">02</div>
                <h3>Keep it current</h3>
                <p>Update your contact details, education information and employment status whenever your situation changes.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">03</div>
                <h3>A direct line to ACC</h3>
                <p>Send a message to the alumni office and receive replies without leaving the portal.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">04</div>
                <h3>News and events</h3>
                <p>Read official announcements and see homecomings, career talks and other school activities.</p>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container about-split">
        <div>
            <span class="eyebrow">About Aklan Catholic College</span>
            <h2>A community formed in faith, service and excellence</h2>
            <p>
                Aklan Catholic College serves learners from Basic Education through Higher Education
                in Kalibo, Aklan. Its graduates carry the values of the college into their communities,
                workplaces and families.
            </p>
            <p>
                This alumni management system was built so the school can keep the records of its
                graduates complete and easy to find, and so alumni can correct their own information
                at any time.
            </p>
            <ul class="about-list">
                <li>Online registration with a six-digit email verification code</li>
                <li>Records for all seven education levels under one account</li>
                <li>An edit history that shows every change to a record</li>
                <li>Announcements, events and direct messages from the alumni office</li>
            </ul>
            <a class="btn btn-primary" href="<?= e(app_url('about.php')) ?>">Learn more about ACC</a>
        </div>
        <div class="about-visual">
            <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
            <blockquote>“Once an ACCian, always an ACCian. Your record is part of the story of the college.”</blockquote>
            <div class="about-caption">Alumni Management System</div>
        </div>
    </div>
</section>

<section class="section section-white">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Getting started</span>
                <h2>Three steps to your alumni account</h2>
            </div>
        </div>
        <div class="steps">
            <div class="step">
                <div class="step-num">1</div>
                <h3>Register online</h3>
                <p>Fill out your personal and education information and choose a password. Use an email address you can access.</p>
            </div>
            <div class="step">
                <div class="step-num">2</div>
                <h3>Verify your email</h3>
                <p>Type the six-digit code sent to your inbox. Your account and first education record are created only after the code is confirmed.</p>
            </div>
            <div class="step">
                <div class="step-num">3</div>
                <h3>Keep your record updated</h3>
                <p>Log in anytime to review your records, add another education level, update your employment, and message the school.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" style="padding-top: 0;">
    <div class="container">
        <div class="cta-band">
            <div>
                <span class="eyebrow" style="color: var(--gold-light);">Join the alumni directory</span>
                <h2>Your records are waiting to be completed.</h2>
                <p>Register in a few minutes. Your account is activated after you confirm the six-digit code sent to your email.</p>
            </div>
            <?php if ($account !== null): ?>
                <a class="btn btn-gold" href="<?= e(app_url('alumni/index.php')) ?>">Go to My Records</a>
            <?php else: ?>
                <a class="btn btn-gold" href="<?= e(app_url('register.php')) ?>">Register now</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
