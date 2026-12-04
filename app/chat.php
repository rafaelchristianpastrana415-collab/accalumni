<?php
declare(strict_types=1);

function chat_message_payload(array $row, string $viewer): array
{
    $deleted = !empty($row['deleted_at']);

    return [
        'id'         => (int) $row['id'],
        'sender'     => $row['sender'],
        'body'       => $deleted ? '' : (string) $row['body'],
        'time'       => format_datetime($row['created_at']),
        'is_mine'    => $row['sender'] === $viewer,
        'attachment' => (!$deleted && !empty($row['attachment_path'])) ? asset_url($row['attachment_path']) : null,
        'edited'     => !$deleted && !empty($row['edited_at']),
        'deleted'    => $deleted,
    ];
}

function chat_linkify(string $text): string
{
    $parts = preg_split('~(https?://[^\s<>"\']+)~i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        return e($text);
    }

    $html = '';
    foreach ($parts as $index => $part) {
        if ($index % 2 === 1) {
            $url = $part;
            $trail = '';
            while ($url !== '' && strpos('.,;:!?)]}\'', substr($url, -1)) !== false) {
                $trail = substr($url, -1) . $trail;
                $url = substr($url, 0, -1);
            }
            if (filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https?://[^/\s]+~i', $url)) {
                $html .= '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($url) . '</a>' . e($trail);
            } else {
                $html .= e($part);
            }
        } else {
            $html .= e($part);
        }
    }

    return $html;
}

function chat_upload_attachment(string $fieldName): ?string
{
    $error = $_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE || empty($_FILES[$fieldName]['name'])) {
        return null;
    }

    $filename = upload_image($_FILES[$fieldName], UPLOAD_DIR . '/messages');
    return 'uploads/messages/' . $filename;
}

function chat_prepare_body(string $body, string $topic): string
{
    $body = trim($body);
    return $topic === 'feedback' && $body !== '' ? 'Feedback: ' . $body : $body;
}

function chat_insert_message(int $accountId, string $viewer, string $body, ?string $attachment): array
{
    db_run(
        'INSERT INTO messages (account_id, sender, body, attachment_path, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())',
        [$accountId, $viewer, $body, $attachment]
    );

    $row = db_one('SELECT * FROM messages WHERE id = ?', [(int) db()->lastInsertId()]);
    return $row ?? [];
}

function chat_owned_message(int $id, int $accountId, string $viewer): ?array
{
    return db_one(
        'SELECT * FROM messages WHERE id = ? AND account_id = ? AND sender = ?',
        [$id, $accountId, $viewer]
    );
}

function chat_soft_delete(array $message): void
{
    remove_upload($message['attachment_path'] ?? null);
    db_run(
        "UPDATE messages SET body = '', attachment_path = NULL, deleted_at = NOW() WHERE id = ?",
        [(int) $message['id']]
    );
}
