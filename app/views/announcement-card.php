<?php $cardAnnouncement = $announcement; ?>
<article class="announcement-item<?= !empty($cardAnnouncement['image_path']) ? ' has-image' : '' ?>">
    <div class="announcement-date">
        <strong><?= e(date('d', strtotime($cardAnnouncement['created_at']))) ?></strong>
        <span><?= e(date('M Y', strtotime($cardAnnouncement['created_at']))) ?></span>
    </div>
    <?php if (!empty($cardAnnouncement['image_path'])): ?>
        <a class="announcement-thumb" href="<?= e(app_url('announcement.php?id=' . (int) $cardAnnouncement['id'])) ?>">
            <img src="<?= e(asset_url($cardAnnouncement['image_path'])) ?>" alt="" loading="lazy">
        </a>
    <?php endif; ?>
    <div class="announcement-content">
        <?php if (($cardAnnouncement['category'] ?? 'General') !== 'General'): ?>
            <span class="badge announcement-category <?= $cardAnnouncement['category'] === 'Alumni Achievement' ? 'badge-gold' : 'badge-brand' ?>"><?= e($cardAnnouncement['category']) ?></span>
        <?php endif; ?>
        <h3><a href="<?= e(app_url('announcement.php?id=' . (int) $cardAnnouncement['id'])) ?>"><?= e($cardAnnouncement['title']) ?></a></h3>
        <p><?= e(truncate($cardAnnouncement['body'], 190)) ?></p>
        <div class="announcement-meta">
            <span><?= e(format_date($cardAnnouncement['created_at'])) ?></span>
            <span class="dot"></span>
            <a class="link-arrow" href="<?= e(app_url('announcement.php?id=' . (int) $cardAnnouncement['id'])) ?>">Read announcement</a>
        </div>
    </div>
</article>
