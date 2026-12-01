<?php
/**
 * @var array $roles
 * @var array $permissions
 * @var array $matrix
 */
$grouped = [];
foreach ($permissions as $permission) {
    $grouped[(string) $permission['group_name']][] = $permission;
}
?>
<div class="page-head">
    <div>
        <h1>Admin roles</h1>
        <p>Administrators always have full access. Support and finance roles are limited to the permissions selected below.</p>
    </div>
    <div class="page-actions"><span class="badge badge-muted"><?= count($permissions) ?> permissions</span></div>
</div>

<?php foreach ($roles as $role): ?>
    <div class="card mb-3">
        <div class="card-head">
            <div>
                <h3 class="card-title"><?= e($role['name']) ?></h3>
                <p class="card-sub"><?= e($role['description'] ?? '') ?> · slug <span class="mono"><?= e($role['slug']) ?></span></p>
            </div>
            <span class="badge badge-info"><?= count($matrix[$role['slug']] ?? []) ?> granted</span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('/admin/roles/' . $role['slug'])) ?>">
                <?= csrf_field() ?>
                <div class="perm-grid">
                    <?php foreach ($grouped as $group => $items): ?>
                        <?php foreach ($items as $permission): ?>
                            <label class="perm-item">
                                <input type="checkbox" name="permissions[]" value="<?= e($permission['slug']) ?>"
                                       <?= in_array($permission['slug'], $matrix[$role['slug']] ?? [], true) ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= e($permission['name']) ?></strong><br>
                                    <span class="tiny muted mono"><?= e($permission['slug']) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-primary mt-2" type="submit">Save permissions</button>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<div class="notice"><i class="bi bi-shield-lock"></i><span>Role changes take effect on the next request. Every change is written to the audit log with your administrator ID.</span></div>
