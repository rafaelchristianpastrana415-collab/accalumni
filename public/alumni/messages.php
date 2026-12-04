<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = require_alumni();
$email = $account['email'];
$accountId = (int) $account['id'];
$errors = [];
$topic = query('topic') === 'feedback' ? 'feedback' : '';
$body = '';

if (is_post()) {
    verify_csrf();
    $topic = post('topic') === 'feedback' ? 'feedback' : '';
    $body = trim((string) ($_POST['body'] ?? ''));
    $messageBody = chat_prepare_body($body, $topic);
    $attachment = null;
    $uploadError = null;

    try {
        $attachment = chat_upload_attachment('attachment');
    } catch (RuntimeException $exception) {
        $uploadError = $exception->getMessage();
    }

    if ($uploadError !== null) {
        $errors['body'] = $uploadError;
    } elseif (mb_strlen($messageBody) > 2000) {
        remove_upload($attachment);
        $errors['body'] = 'Messages must be 2,000 characters or fewer.';
    } elseif ($messageBody === '' && $attachment === null) {
        $errors['body'] = 'Please type a message or attach a photo before sending.';
    } else {
        chat_insert_message($accountId, 'Alumni', $messageBody, $attachment);
        flash('success', $topic === 'feedback' ? 'Thank you. Your feedback was sent to the alumni office.' : 'Your message was sent.');
        redirect('alumni/messages.php' . ($topic === 'feedback' ? '?topic=feedback' : ''));
    }
}

db_run("UPDATE messages SET is_read = 1 WHERE account_id = ? AND sender = 'Admin' AND is_read = 0", [$accountId]);

$messages = db_all(
    'SELECT * FROM messages WHERE account_id = ? ORDER BY id ASC',
    [$accountId]
);
$lastId = $messages ? (int) $messages[count($messages) - 1]['id'] : 0;
$records = db_all(
    "SELECT * FROM alumni WHERE email = ?
     ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')",
    [$email]
);
$firstRecord = $records[0] ?? null;

$feedbackMode = $topic === 'feedback';
$pageTitle = $feedbackMode ? 'Share Feedback' : 'Messages';
$activeNav = 'messages';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('alumni/index.php')) ?>">My Records</a><span>/</span>
            <span><?= $feedbackMode ? 'Feedback' : 'Messages' ?></span>
        </nav>
        <h1><?= $feedbackMode ? 'Share Feedback' : 'Messages' ?></h1>
        <p><?= $feedbackMode ? 'Send feedback privately to the ACC alumni office and follow up in your conversation.' : 'Send a message to the ACC alumni office and read their reply.' ?></p>
    </div>
</section>

<section class="page-section">
    <div class="container" style="max-width: 880px;">
        <div class="chat-shell chat-single" data-chat data-api="<?= e(app_url('api/messages.php')) ?>" data-account="<?= $accountId ?>" data-last="<?= $lastId ?>">
            <div class="chat-main">
                <div class="chat-head">
                    <span class="avatar avatar-brand" aria-hidden="true">AC</span>
                    <div class="chat-head-copy">
                        <div class="chat-title-line">
                            <h2><?= $feedbackMode ? 'Feedback to the Alumni Office' : 'Alumni Office' ?></h2>
                            <span class="chat-office-badge">Official</span>
                        </div>
                        <p><?= $feedbackMode ? 'Your feedback and the office’s reply stay in this private conversation.' : 'Aklan Catholic College &middot; messages refresh automatically' ?></p>
                    </div>
                </div>

                <?php if ($feedbackMode): ?>
                    <div class="alert alert-info" style="border-radius:0;">
                        <span>Share a suggestion, question, problem, compliment, or other feedback. Your message is sent privately to the alumni office as <strong>Feedback</strong>.</span>
                    </div>
                <?php endif; ?>

                <div class="chat-thread" data-chat-thread aria-live="polite">
                    <?php if ($messages): ?>
                        <?php foreach ($messages as $message): ?>
                            <?php $chatViewer = 'Alumni'; require __DIR__ . '/../../app/views/chat-bubble.php'; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="chat-empty">
                            <span class="chat-empty-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                            </span>
                            <strong>No messages yet</strong>
                            <span><?= $feedbackMode ? 'Share your first feedback with the alumni office. Replies and follow-up messages will appear here.' : 'Ask about your records, request documents, or send a question to the alumni office. Replies appear here.' ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="chat-composer">
                    <p class="chat-status" data-chat-status><?= $errors ? '' : ($feedbackMode ? 'Your feedback is private and replies appear in this conversation.' : 'Messages are checked every few seconds.') ?></p>
                    <?php if (isset($errors['body'])): ?>
                        <p class="chat-status" style="color: var(--red);"><?= e($errors['body']) ?></p>
                    <?php endif; ?>

                    <div class="chat-attachment-preview" data-chat-attachment-preview hidden>
                        <span data-chat-attachment-name></span>
                        <button type="button" class="bubble-action" data-chat-attachment-clear>Remove</button>
                    </div>

                    <form class="chat-form" method="post" action="<?= e(app_url('alumni/messages.php' . ($feedbackMode ? '?topic=feedback' : ''))) ?>" enctype="multipart/form-data" data-chat-form>
                        <?= csrf_field() ?>
                        <?php if ($feedbackMode): ?>
                            <input type="hidden" name="topic" value="feedback">
                        <?php endif; ?>
                        <label class="chat-attach" title="Attach a photo">
                            <input type="file" name="attachment" accept="image/jpeg,image/png" data-chat-attachment hidden>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.82-2.83l8.49-8.48"/></svg>
                            <span class="sr-only">Attach a photo</span>
                        </label>
                        <textarea name="body" maxlength="<?= $feedbackMode ? 1990 : 2000 ?>" placeholder="<?= $feedbackMode ? 'Write your feedback. Suggestions, questions, problems, and compliments are welcome…' : 'Write your message to the alumni office. You can attach a photo or paste a link…' ?>" aria-label="<?= $feedbackMode ? 'Feedback' : 'Message' ?>"><?= e($body) ?></textarea>
                        <button class="btn btn-primary" type="submit">
                            <span><?= $feedbackMode ? 'Send Feedback' : 'Send' ?></span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <p class="chat-privacy small muted mt-2">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>
                The chat is between you and the administrator only. Messages are checked every few seconds, not in real time.
                <?php if ($firstRecord): ?>
                    Your message is linked to <?= e($email) ?>.
                <?php endif; ?>
            </span>
        </p>
    </div>
</section>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
