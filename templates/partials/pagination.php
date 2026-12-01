<?php
/**
 * Pagination partial. Accepts either:
 *  - $pagination = ['page'=>int,'pages'=>int,'base'=>string,'query'=>array]
 *  - $page, $pages, $base (optional)
 */
$base = $pagination['base'] ?? $base ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$page = (int) ($pagination['page'] ?? $page ?? 1);
$pages = (int) ($pagination['pages'] ?? $pages ?? 1);
$query = $pagination['query'] ?? $_GET;
if ($pages < 2) {
    return;
}
$link = static function (int $target) use ($base, $query): string {
    $params = $query;
    unset($params['page']);
    $params['page'] = $target;
    return url($base) . '?' . http_build_query($params);
};
$start = max(1, $page - 2);
$end = min($pages, $page + 2);
?>
<div class="pagination">
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <div class="page-links">
        <?php if ($page > 1): ?>
            <a href="<?= e($link($page - 1)) ?>" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>
        <?php endif; ?>
        <?php if ($start > 1): ?>
            <a href="<?= e($link(1)) ?>">1</a>
            <?php if ($start > 2): ?><span>&hellip;</span><?php endif; ?>
        <?php endif; ?>
        <?php for ($i = $start; $i <= $end; $i++): ?>
            <?php if ($i === $page): ?>
                <span class="current"><?= $i ?></span>
            <?php else: ?>
                <a href="<?= e($link($i)) ?>"><?= $i ?></a>
            <?php endif; ?>
        <?php endfor; ?>
        <?php if ($end < $pages): ?>
            <?php if ($end < $pages - 1): ?><span>&hellip;</span><?php endif; ?>
            <a href="<?= e($link($pages)) ?>"><?= $pages ?></a>
        <?php endif; ?>
        <?php if ($page < $pages): ?>
            <a href="<?= e($link($page + 1)) ?>" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>
        <?php endif; ?>
    </div>
</div>
