<?php $cardEvent = $event; ?>
<article class="event-card">
    <a class="event-thumb" href="<?= e(app_url('event.php?id=' . (int) $cardEvent['id'])) ?>" aria-label="<?= e($cardEvent['title']) ?>">
        <?php if (!empty($cardEvent['image_path'])): ?>
            <img src="<?= e(asset_url($cardEvent['image_path'])) ?>" alt="">
        <?php else: ?>
            <span class="thumb-mark">ACC</span>
        <?php endif; ?>
        <span class="event-date-chip">
            <strong><?= e(date('d', strtotime($cardEvent['start_date']))) ?></strong>
            <span><?= e(date('M', strtotime($cardEvent['start_date']))) ?></span>
        </span>
    </a>
    <div class="event-card-body">
        <span class="badge badge-green"><?= e($cardEvent['category']) ?></span>
        <h3><a href="<?= e(app_url('event.php?id=' . (int) $cardEvent['id'])) ?>"><?= e($cardEvent['title']) ?></a></h3>
        <p><?= e(truncate($cardEvent['description'], 120)) ?></p>
        <div class="event-meta">
            <span><?= e(format_date($cardEvent['start_date'])) ?></span>
            <?php if (!empty($cardEvent['start_time'])): ?>
                <span><?= e(format_time($cardEvent['start_time'])) ?></span>
            <?php endif; ?>
            <?php if (!empty($cardEvent['location'])): ?>
                <span><?= e($cardEvent['location']) ?></span>
            <?php endif; ?>
        </div>
        <div class="event-card-foot">
            <span class="small muted"><?= strtotime($cardEvent['start_date']) < strtotime('today') ? 'Past event' : 'Upcoming' ?></span>
            <a class="btn btn-ghost btn-sm" href="<?= e(app_url('event.php?id=' . (int) $cardEvent['id'])) ?>">View details</a>
        </div>
    </div>
</article>
