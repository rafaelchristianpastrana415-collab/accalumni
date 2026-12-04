<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = current_account();
$admin = current_admin();

if ($account === null && $admin === null) {
    json_response(['ok' => false, 'message' => 'Please log in to use the chat.'], 401);
}

if ($admin !== null) {
    $accountId = is_post() ? post_int('account_id') : query_int('account_id');
} else {
    $accountId = (int) $account['id'];
}

if ($accountId <= 0) {
    json_response(['ok' => false, 'message' => 'No conversation was selected.'], 422);
}

$conversation = db_one('SELECT id, email FROM alumni_accounts WHERE id = ?', [$accountId]);
if ($conversation === null) {
    json_response(['ok' => false, 'message' => 'This alumni account could not be found.'], 404);
}

$viewer = $account !== null ? 'Alumni' : 'Admin';
$other = $viewer === 'Alumni' ? 'Admin' : 'Alumni';

if (is_post()) {
    if (!csrf_is_valid()) {
        json_response(['ok' => false, 'message' => 'Your session has expired. Please refresh the page.'], 419);
    }

    $action = post('action', 'send');

    if ($action === 'edit' || $action === 'delete') {
        $id = post_int('id');
        $message = $id > 0 ? chat_owned_message($id, $accountId, $viewer) : null;

        if ($message === null) {
            json_response(['ok' => false, 'message' => 'That message could not be found.'], 404);
        }
        if (!empty($message['deleted_at'])) {
            json_response(['ok' => false, 'message' => 'That message was already deleted.'], 422);
        }

        if ($action === 'delete') {
            chat_soft_delete($message);
            $message = db_one('SELECT * FROM messages WHERE id = ?', [$id]);
            json_response(['ok' => true, 'message' => chat_message_payload($message, $viewer)]);
        }

        $body = trim((string) ($_POST['body'] ?? ''));
        if (mb_strlen($body) > 2000) {
            json_response(['ok' => false, 'message' => 'Messages must be 2,000 characters or fewer.'], 422);
        }
        if ($body === '' && empty($message['attachment_path'])) {
            json_response(['ok' => false, 'message' => 'A message needs some text. Delete it instead.'], 422);
        }

        db_run('UPDATE messages SET body = ?, edited_at = NOW() WHERE id = ?', [$body, $id]);
        $message = db_one('SELECT * FROM messages WHERE id = ?', [$id]);

        json_response(['ok' => true, 'message' => chat_message_payload($message, $viewer)]);
    }

    $topic = $viewer === 'Alumni' ? post('topic') : '';
    $body = chat_prepare_body((string) ($_POST['body'] ?? ''), $topic);
    if (mb_strlen($body) > 2000) {
        json_response(['ok' => false, 'message' => 'Messages must be 2,000 characters or fewer.'], 422);
    }

    try {
        $attachment = chat_upload_attachment('attachment');
    } catch (RuntimeException $exception) {
        json_response(['ok' => false, 'message' => $exception->getMessage()], 422);
    }

    if ($body === '' && $attachment === null) {
        json_response(['ok' => false, 'message' => 'Please type a message or attach a photo before sending.'], 422);
    }

    $row = chat_insert_message($accountId, $viewer, $body, $attachment);

    json_response(['ok' => true, 'message' => chat_message_payload($row, $viewer)]);
}

$after = query_int('after', 0);

db_run(
    'UPDATE messages SET is_read = 1 WHERE account_id = ? AND sender = ? AND is_read = 0',
    [$accountId, $other]
);

$rows = $after > 0
    ? db_all('SELECT * FROM messages WHERE account_id = ? AND id > ? ORDER BY id ASC', [$accountId, $after])
    : db_all('SELECT * FROM messages WHERE account_id = ? ORDER BY id ASC', [$accountId]);

$changes = [];
if ($after > 0) {
    $changedRows = db_all(
        'SELECT * FROM messages WHERE account_id = ? AND id <= ? AND (edited_at IS NOT NULL OR deleted_at IS NOT NULL) ORDER BY id ASC',
        [$accountId, $after]
    );
    $changes = array_map(static fn (array $row) => chat_message_payload($row, $viewer), $changedRows);
}

$messages = array_map(static fn (array $row) => chat_message_payload($row, $viewer), $rows);
$lastId = 0;
foreach ($messages as $message) {
    $lastId = max($lastId, $message['id']);
}

if ($after > 0) {
    $lastId = max($after, $lastId);
}

json_response([
    'ok'       => true,
    'messages' => $messages,
    'changes'  => $changes,
    'last_id'  => $lastId,
]);
