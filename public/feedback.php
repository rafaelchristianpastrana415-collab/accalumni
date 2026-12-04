<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$account = current_account();
$categories = ['Suggestion', 'Question', 'Problem', 'Compliment', 'Other'];
$errors = [];
$submitted = query('submitted') === '1';
$data = [
    'name'     => '',
    'email'    => $account !== null ? strtolower($account['email']) : '',
    'category' => '',
    'message'  => '',
];

if ($account !== null) {
    $alumni = db_one('SELECT * FROM alumni WHERE email = ? ORDER BY id DESC LIMIT 1', [$data['email']]);
    if ($alumni !== null) {
        $data['name'] = full_name($alumni);
    }
}

if (is_post()) {
    verify_csrf();
    $data['name'] = post('name');
    $data['email'] = strtolower(post('email'));
    $data['category'] = post('category');
    $data['message'] = post('message');

    if ($account !== null) {
        $data['email'] = strtolower($account['email']);
    }

    if (too_many_attempts('feedback', 5, 600)) {
        $errors['general'] = 'Too many feedback submissions. Please wait 10 minutes and try again.';
    } else {
        record_attempt('feedback');

        if ($data['name'] === '') {
            $errors['name'] = 'Please enter your name.';
        } elseif (mb_strlen($data['name']) > 150) {
            $errors['name'] = 'Name must not be longer than 150 characters.';
        }

        if ($data['email'] === '') {
            $errors['email'] = 'Please enter your email address.';
        } elseif (mb_strlen($data['email']) > 150 || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if (!in_array($data['category'], $categories, true)) {
            $errors['category'] = 'Please choose a feedback category.';
        }

        if ($data['message'] === '') {
            $errors['message'] = 'Please write your feedback.';
        } elseif (mb_strlen($data['message']) < 10) {
            $errors['message'] = 'Please add a little more detail (at least 10 characters).';
        } elseif (mb_strlen($data['message']) > 5000) {
            $errors['message'] = 'Feedback must not be longer than 5,000 characters.';
        }

        if ($errors === []) {
            db_run(
                'INSERT INTO feedback (account_id, name, email, category, message, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())',
                [
                    $account !== null ? (int) $account['id'] : null,
                    $data['name'],
                    $data['email'],
                    $data['category'],
                    $data['message'],
                ]
            );
            clear_attempts('feedback');
            flash('success', 'Thank you. Your feedback was sent privately to the ACC alumni office.');
            redirect('feedback.php?submitted=1');
        }
    }
}

$pageTitle = 'Share Feedback';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span><span>Share Feedback</span>
        </nav>
        <h1>Share Feedback</h1>
        <p>Tell the alumni office what is working, what needs attention, or how we can make the alumni system more useful.</p>
    </div>
</section>

<section class="page-section">
    <div class="container feedback-layout">
        <div class="card feedback-form-card">
            <?php if ($submitted): ?>
                <div class="card-body feedback-success">
                    <div class="feedback-success-mark" aria-hidden="true">&#10003;</div>
                    <h2>Thank you for sharing your thoughts.</h2>
                    <p>Your feedback was received and will be reviewed privately by the ACC alumni office. If you included an email address, the office can contact you about your message.</p>
                    <div class="feedback-success-actions">
                        <a class="btn btn-primary" href="<?= e(app_url('index.php')) ?>">Back to home</a>
                        <a class="btn btn-ghost" href="<?= e(app_url('feedback.php')) ?>">Send another feedback</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="card-head">
                    <div>
                        <h2>Feedback form</h2>
                        <p class="small muted mb-0">Fields marked <span class="req">*</span> are required.</p>
                    </div>
                </div>
                <form method="post" action="<?= e(app_url('feedback.php')) ?>" class="feedback-form">
                    <?= csrf_field() ?>
                    <div class="card-body">
                        <?php if (isset($errors['general'])): ?>
                            <div class="alert alert-error mb-2" role="alert">
                                <span><?= e($errors['general']) ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if ($account !== null): ?>
                            <div class="alert alert-info mb-2" role="status">
                                <span>You are submitting as <strong><?= e($data['email']) ?></strong>. Your feedback will be linked to your alumni account. You can also <a href="<?= e(app_url('alumni/messages.php?topic=feedback')) ?>">send feedback through Messages</a> to chat with the office.</span>
                            </div>
                        <?php endif; ?>

                        <div class="form-grid">
                            <div class="field">
                                <label for="name">Your name <span class="req">*</span></label>
                                <input class="input <?= isset($errors['name']) ? 'has-error' : '' ?>" type="text" id="name" name="name" value="<?= e($data['name']) ?>" maxlength="150" autocomplete="name" required <?= isset($errors['name']) ? 'aria-invalid="true"' : '' ?>>
                                <?php if (isset($errors['name'])): ?><span class="error"><?= e($errors['name']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="email">Email address <span class="req">*</span></label>
                                <input class="input <?= isset($errors['email']) ? 'has-error' : '' ?>" type="email" id="email" name="email" value="<?= e($data['email']) ?>" maxlength="150" autocomplete="email" required <?= $account !== null ? 'readonly' : '' ?> <?= isset($errors['email']) ? 'aria-invalid="true"' : '' ?>>
                                <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
                            </div>
                            <div class="field full">
                                <label for="category">Feedback category <span class="req">*</span></label>
                                <select class="input <?= isset($errors['category']) ? 'has-error' : '' ?>" id="category" name="category" required <?= isset($errors['category']) ? 'aria-invalid="true"' : '' ?>>
                                    <option value="">Choose a category</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= e($category) ?>" <?= selected($category, $data['category']) ?>><?= e($category) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['category'])): ?><span class="error"><?= e($errors['category']) ?></span><?php endif; ?>
                            </div>
                            <div class="field full">
                                <label for="message">Your feedback <span class="req">*</span></label>
                                <textarea class="input <?= isset($errors['message']) ? 'has-error' : '' ?>" id="message" name="message" rows="7" maxlength="5000" placeholder="Please include enough detail for the alumni office to understand your feedback." required <?= isset($errors['message']) ? 'aria-invalid="true"' : '' ?>><?= e($data['message']) ?></textarea>
                                <span class="hint">Maximum 5,000 characters. Please do not include passwords or other sensitive information.</span>
                                <?php if (isset($errors['message'])): ?><span class="error"><?= e($errors['message']) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions feedback-form-actions">
                        <span class="small muted">Only the alumni office can read your feedback.</span>
                        <button class="btn btn-primary" type="submit">Submit feedback</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <aside class="feedback-aside">
            <div class="card card-pad">
                <h3>Before you send</h3>
                <ul class="about-list">
                    <li>Feedback is private and is not shown on the public website.</li>
                    <li>Use Messages in your alumni account for record-specific conversations.</li>
                    <li>Do not include passwords, verification codes, or identity documents.</li>
                    <li>The office reviews submissions and marks them as reviewed.</li>
                </ul>
            </div>
            <div class="card card-pad mt-2">
                <h3>Need direct assistance?</h3>
                <p class="small muted">Contact the Office of Student Affairs at GM Reyes Street, Kalibo, Aklan.</p>
                <a class="btn btn-outline btn-block" href="https://mail.google.com/mail/?view=cm&fs=1&to=alumniacc6@gmail.com" target="_blank" rel="noopener">Email the alumni office</a>
            </div>
        </aside>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
