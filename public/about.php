<?php
require_once __DIR__ . '/../app/bootstrap.php';

$pageTitle = 'About ACC';
$activeNav = 'about';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span><span>About ACC</span>
        </nav>
        <h1>About Aklan Catholic College</h1>
        <p>A Catholic institution in Kalibo, Aklan, forming learners from Kindergarten through College and walking with its graduates long after commencement.</p>
    </div>
</section>

<section class="page-section">
    <div class="container about-split">
        <div>
            <span class="eyebrow">The college</span>
            <h2>Faith, service and excellence</h2>
            <p>
                Aklan Catholic College serves the people of Aklan through its Basic Education and
                Higher Education programs. Its mission is to form men and women who are competent
                in their fields, grounded in Christian values, and committed to serving their
                communities.
            </p>
            <p>
                Because ACC educates learners at several levels, one graduate may hold records in
                Kindergarten, Elementary, High School, Junior High School, Senior High School and College. Each
                level has its own list, its own School ID and its own office. Keeping those records
                together has always been a challenge for the school.
            </p>
            <p>
                The Alumni Management System brings all of these records into one place. It gives
                the alumni office a single directory to search and update, and it gives every
                graduate a personal account where their own information can be reviewed and
                corrected.
            </p>
        </div>
        <div class="about-visual">
            <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
            <blockquote>“The school keeps the record; the alumnus keeps the story current.”</blockquote>
            <div class="about-caption">GM Reyes Street, Kalibo, Aklan</div>
        </div>
    </div>
</section>

<section class="section section-white">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">One directory</span>
                <h2>Six education levels, one alumni record</h2>
                <p>A person is identified by their verified email address. Every level completed at ACC is saved as a separate record under that email.</p>
            </div>
        </div>
        <div class="grid-3">
            <div class="feature-card">
                <span class="badge badge-pink">Basic Education</span>
                <h3 class="mt-2">Kindergarten</h3>
                <p>Kinder 1 and Kinder 2 completers, with the School ID of the level and the year completed.</p>
            </div>
            <div class="feature-card">
                <span class="badge badge-blue">Basic Education</span>
                <h3 class="mt-2">Elementary</h3>
                <p>Grade 6 graduates, including their elementary School ID and graduation year.</p>
            </div>
            <div class="feature-card">
                <span class="badge badge-muted">Basic Education</span>
                <h3 class="mt-2">High School</h3>
                <p>The four-year secondary programme before K-12, recorded as 1st to 4th Year with the high school School ID.</p>
            </div>
            <div class="feature-card">
                <span class="badge badge-teal">Basic Education</span>
                <h3 class="mt-2">Junior High School</h3>
                <p>Grade 10 completers, with the record of their junior high School ID.</p>
            </div>
            <div class="feature-card">
                <span class="badge badge-gold">Basic Education</span>
                <h3 class="mt-2">Senior High School</h3>
                <p>Grade 12 graduates, including their strand and senior high School ID.</p>
            </div>
            <div class="feature-card">
                <span class="badge badge-brand">Higher Education</span>
                <h3 class="mt-2">College</h3>
                <p>Degree completers, with course, graduation period, and optional employment information.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">✓</div>
                <h3>Verified email</h3>
                <p>Every account is confirmed with a six-digit code before the record is saved, so the email on file is real.</p>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="grid-2">
            <div class="card card-pad">
                <span class="eyebrow">What alumni can do</span>
                <h2>Manage your own record</h2>
                <ul class="about-list">
                    <li>View the complete record of every level completed at ACC</li>
                    <li>Edit your personal and contact information</li>
                    <li>Add another education level and upload a picture for it</li>
                    <li>Update your employment information if you are a College graduate</li>
                    <li>Review the edit history of your records</li>
                    <li>Send messages to the alumni office and read the reply</li>
                </ul>
                <a class="btn btn-primary" href="<?= e(app_url('register.php')) ?>">Create an alumni account</a>
            </div>
            <div class="card card-pad">
                <span class="eyebrow">What the school manages</span>
                <h2>Keep the directory complete</h2>
                <ul class="about-list">
                    <li>Search and filter alumni records across all education levels</li>
                    <li>Add older alumni who did not register online</li>
                    <li>Review the complete profile of an alumnus in one page</li>
                    <li>Edit records and keep an audit trail of every change</li>
                    <li>Post announcements and events with photos</li>
                    <li>Generate reports and export the directory to Excel</li>
                </ul>
                <a class="btn btn-outline" href="<?= e(app_url('login.php')) ?>">Alumni log in</a>
            </div>
        </div>
    </div>
</section>

<section class="section section-white">
    <div class="container">
        <div class="cta-band">
            <div>
                <h2>Questions about your records?</h2>
                <p>Contact the Office of Student Affairs, or log in and send a message through the alumni portal.</p>
            </div>
            <a class="btn btn-gold" href="https://mail.google.com/mail/?view=cm&fs=1&to=alumniacc6@gmail.com" target="_blank" rel="noopener">Email the alumni office</a>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
