<?php
/**
 * @var array $listing
 *   title, subtitle, actions (html), filters?, search?, columns[{label,render}], rows, empty, pagination?
 */
$filters = $listing['filters'] ?? [];
$search = $listing['search'] ?? null;
?>
<div class="page-head">
    <div>
        <h1><?= e($listing['title']) ?></h1>
        <p><?= e($listing['subtitle'] ?? '') ?></p>
    </div>
    <?php if (!empty($listing['actions'])): ?>
        <div class="page-actions"><?= $listing['actions'] ?></div>
    <?php endif; ?>
</div>

<div class="card">
    <?php if ($filters !== [] || $search !== null): ?>
        <form class="table-toolbar" method="get">
            <div class="filters">
                <?php foreach ($filters as $filter): ?>
                    <select class="select" name="<?= e($filter['name']) ?>" data-auto-submit aria-label="<?= e($filter['label']) ?>" style="width:auto;height:40px;">
                        <?php foreach ($filter['options'] as $value => $label): ?>
                            <option value="<?= e((string) $value) ?>" <?= (string) ($_GET[$filter['name']] ?? '') === (string) $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endforeach; ?>
                <?php if ($search !== null): ?>
                    <div class="table-search">
                        <i class="bi bi-search"></i>
                        <input class="input" type="search" name="<?= e($search['name']) ?>" value="<?= e($search['value']) ?>" placeholder="<?= e($search['placeholder']) ?>" aria-label="Search">
                    </div>
                    <button class="btn btn-outline" type="submit">Search</button>
                <?php endif; ?>
            </div>
            <div class="tiny muted"><?= count($listing['rows']) ?> row(s) on this page</div>
        </form>
    <?php endif; ?>

    <?php if ($listing['rows'] === []): ?>
        <div class="empty">
            <div class="ei"><i class="bi bi-inbox"></i></div>
            <h4>Nothing to show</h4>
            <p><?= e($listing['empty'] ?? 'No records match the current filters.') ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <?php foreach ($listing['columns'] as $column): ?>
                        <th><?= e($column['label']) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($listing['rows'] as $row): ?>
                    <tr>
                        <?php foreach ($listing['columns'] as $column): ?>
                            <td><?= $column['render']($row) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($listing['pagination'])): ?>
            <?= \App\Core\View::partial('pagination', ['pagination' => $listing['pagination']]) ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
