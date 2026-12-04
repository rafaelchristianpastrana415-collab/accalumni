<?php
$payload = chat_message_payload($message, $chatViewer);
?>
<div class="bubble <?= $payload['is_mine'] ? 'is-mine' : 'is-theirs' ?><?= $payload['deleted'] ? ' is-deleted' : '' ?>"
     data-message-id="<?= (int) $payload['id'] ?>"
     data-body="<?= e($payload['body']) ?>">
    <?php if ($payload['deleted']): ?>
        <span class="bubble-text bubble-deleted">This message was deleted.</span>
    <?php else: ?>
        <?php if ($payload['attachment'] !== null): ?>
            <a class="bubble-attachment" href="<?= e($payload['attachment']) ?>" target="_blank" rel="noopener noreferrer">
                <img src="<?= e($payload['attachment']) ?>" alt="Photo attachment" loading="lazy">
            </a>
        <?php endif; ?>
        <?php if ($payload['body'] !== ''): ?>
            <span class="bubble-text"><?= chat_linkify($payload['body']) ?></span>
        <?php endif; ?>
        <span class="bubble-time"><?= e($payload['time']) ?><?= $payload['edited'] ? ' · edited' : '' ?></span>
        <?php if ($payload['is_mine']): ?>
            <div class="bubble-actions">
                <button type="button" class="bubble-action" data-chat-edit>Edit</button>
                <button type="button" class="bubble-action" data-chat-delete>Delete</button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
