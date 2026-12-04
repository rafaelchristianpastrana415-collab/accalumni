<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    verify_csrf();
    $accountId = post_int('account_id');
    $body = trim((string) ($_POST['body'] ?? ''));
    $target = $accountId > 0 ? db_one('SELECT * FROM alumni_accounts WHERE id = ?', [$accountId]) : null;

    if ($target === null) {
        flash('error', 'That conversation could not be found.');
        redirect('admin/messages.php');
    }

    try {
        $attachment = chat_upload_attachment('attachment');
    } catch (RuntimeException $exception) {
        flash('error', $exception->getMessage());
        redirect('admin/messages.php?account_id=' . $accountId);
    }

    if (mb_strlen($body) > 2000) {
        remove_upload($attachment);
        flash('error', 'Messages must be 2,000 characters or fewer.');
    } elseif ($body === '' && $attachment === null) {
        flash('error', 'Please type a message or attach a photo before sending.');
    } else {
        chat_insert_message($accountId, 'Admin', $body, $attachment);
        flash('success', 'Your reply was sent.');
    }

    redirect('admin/messages.php?account_id=' . $accountId);
}

$selectedId = query_int('account_id');

$accounts = db_all(
    "SELECT acc.id, acc.email, acc.created_at,
            (SELECT TRIM(CONCAT(a.first_name, ' ', a.last_name))
             FROM alumni a
             WHERE a.email = acc.email
             ORDER BY FIELD(a.education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')
             LIMIT 1) AS display_name,
            (SELECT CASE WHEN m.deleted_at IS NOT NULL THEN 'This message was deleted.' WHEN m.body <> '' THEN m.body ELSE 'Photo attachment' END
             FROM messages m WHERE m.account_id = acc.id ORDER BY m.id DESC LIMIT 1) AS last_body,
            (SELECT m.created_at FROM messages m WHERE m.account_id = acc.id ORDER BY m.id DESC LIMIT 1) AS last_at,
            (SELECT COUNT(*) FROM messages m WHERE m.account_id = acc.id AND m.sender = 'Alumni' AND m.is_read = 0) AS unread
     FROM alumni_accounts acc
     ORDER BY COALESCE(last_at, acc.created_at) DESC, acc.email ASC"
);

$selected = null;
foreach ($accounts as $row) {
    if ((int) $row['id'] === $selectedId) {
        $selected = $row;
        break;
    }
}
if ($selected === null && $accounts) {
    $selected = $accounts[0];
    $selectedId = (int) $selected['id'];
}

$messages = [];
$lastId = 0;
if ($selected !== null) {
    db_run(
        "UPDATE messages SET is_read = 1 WHERE account_id = ? AND sender = 'Alumni' AND is_read = 0",
        [$selectedId]
    );
    foreach ($accounts as &$accountRow) {
        if ((int) $accountRow['id'] === $selectedId) {
            $accountRow['unread'] = 0;
        }
    }
    unset($accountRow);
    $selected['unread'] = 0;

    $messages = db_all('SELECT * FROM messages WHERE account_id = ? ORDER BY id ASC', [$selectedId]);
    $lastId = $messages ? (int) $messages[count($messages) - 1]['id'] : 0;

    $selectedRecords = db_all(
        "SELECT * FROM alumni WHERE email = ?
         ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')",
        [$selected['email']]
    );
    $selectedRecord = $selectedRecords[0] ?? null;
}

$pageTitle = 'Messages';
$activeNav = 'messages';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Alumni messages</h2>
        <p>Conversations between the alumni office and registered alumni, including feedback sent through Messages.</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni.php')) ?>">Find an alumnus</a>
</div>

<?php if (!$accounts): ?>
    <div class="empty-state">
        <div class="empty-mark">M</div>
        <h3>No registered accounts yet</h3>
        <p>When an alumnus registers, their conversation with the office will appear here.</p>
    </div>
<?php else: ?>
    <div class="chat-shell chat-admin<?= query_int('account_id') > 0 ? ' chat-selected' : '' ?>" data-chat data-api="<?= e(app_url('api/messages.php')) ?>" data-account="<?= $selectedId ?>" data-last="<?= $lastId ?>">
        <aside class="chat-sidebar">
            <div class="chat-sidebar-head">
                <h2>Conversations</h2>
                <p class="small muted" style="margin:.2rem 0 0;"><?= count($accounts) ?> registered account<?= count($accounts) === 1 ? '' : 's' ?></p>
            </div>
            <div class="chat-list">
                <?php foreach ($accounts as $row): ?>
                    <?php $name = $row['display_name'] ?: $row['email']; ?>
                    <a class="chat-item <?= (int) $row['id'] === $selectedId ? 'active' : '' ?>"
                       href="<?= e(app_url('admin/messages.php?account_id=' . (int) $row['id'])) ?>">
                        <span class="avatar avatar-sm avatar-brand"><?= e(strtoupper(mb_substr($name, 0, 1))) ?></span>
                        <span class="chat-item-body">
                            <strong><?= e($name) ?></strong>
                            <small><?= e($row['last_body'] ? truncate($row['last_body'], 44) : 'No messages yet') ?></small>
                        </span>
                        <?php if ((int) $row['unread'] > 0): ?>
                            <span class="count-pill"><?= (int) $row['unread'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>

        <div class="chat-main">
            <div class="chat-head">
                <span class="avatar avatar-brand"><?= e(strtoupper(mb_substr($selected['display_name'] ?: $selected['email'], 0, 1))) ?></span>
                <div class="chat-head-copy">
                    <h2><?= e($selected['display_name'] ?: $selected['email']) ?></h2>
                    <p><?= e($selected['email']) ?><?= $selectedRecord ? ' · ' . e($selectedRecord['education_level']) : '' ?></p>
                </div>
                <?php if ($selectedRecord): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/alumni-view.php?id=' . (int) $selectedRecord['id'])) ?>">View profile</a>
                <?php endif; ?>
                <a class="btn btn-ghost btn-sm chat-switch" href="<?= e(app_url('admin/messages.php')) ?>">All conversations</a>
            </div>

            <div class="chat-thread" data-chat-thread aria-live="polite">
                <?php if ($messages): ?>
                    <?php foreach ($messages as $message): ?>
                        <?php $chatViewer = 'Admin'; require __DIR__ . '/../../app/views/chat-bubble.php'; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="chat-empty">
                        <strong>No messages yet.</strong><br>
                        Send the first message to <?= e($selected['display_name'] ?: $selected['email']) ?>.
                    </div>
                <?php endif; ?>
            </div>

            <p class="chat-status" data-chat-status>Messages are checked every few seconds.</p>

            <div class="chat-attachment-preview" data-chat-attachment-preview hidden>
                <span data-chat-attachment-name></span>
                <button type="button" class="bubble-action" data-chat-attachment-clear>Remove</button>
            </div>

            <form class="chat-form" method="post" action="<?= e(app_url('admin/messages.php?account_id=' . $selectedId)) ?>" enctype="multipart/form-data" data-chat-form>
                <?= csrf_field() ?>
                <input type="hidden" name="account_id" value="<?= $selectedId ?>">
                <label class="chat-attach" title="Attach a photo">
                    <input type="file" name="attachment" accept="image/jpeg,image/png" data-chat-attachment hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.82-2.83l8.49-8.48"/></svg>
                    <span class="sr-only">Attach a photo</span>
                </label>
                <textarea name="body" maxlength="2000" placeholder="Write a reply to <?= e($selected['display_name'] ?: $selected['email']) ?>. Links become clickable…" aria-label="Reply"></textarea>
                <button class="btn btn-primary" type="submit">Send</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
