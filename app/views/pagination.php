<?php if (($pagination['pages'] ?? 1) > 1): ?>
    <nav class="pagination" aria-label="Pagination">
        <a class="<?= $pagination['page'] <= 1 ? 'disabled' : '' ?>"
           href="<?= e(app_url(current_script() . query_string(['page' => max(1, $pagination['page'] - 1)]))) ?>"
           aria-label="Previous page">&lsaquo;</a>
        <?php foreach (pagination_window((int) $pagination['page'], (int) $pagination['pages']) as $number): ?>
            <?php if ($number === null): ?>
                <span class="disabled">&hellip;</span>
            <?php elseif ($number === (int) $pagination['page']): ?>
                <span class="current" aria-current="page"><?= $number ?></span>
            <?php else: ?>
                <a href="<?= e(app_url(current_script() . query_string(['page' => $number]))) ?>"><?= $number ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <a class="<?= $pagination['page'] >= $pagination['pages'] ? 'disabled' : '' ?>"
           href="<?= e(app_url(current_script() . query_string(['page' => min($pagination['pages'], $pagination['page'] + 1)]))) ?>"
           aria-label="Next page">&rsaquo;</a>
    </nav>
<?php endif; ?>
