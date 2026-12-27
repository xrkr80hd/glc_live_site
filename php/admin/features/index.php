<?php
declare(strict_types=1);

// Admin › Features: turn website features on or off. A feature that is on shows
// its homepage banner, its menu tab and its page. Turning one off only hides it.
require_once __DIR__ . '/../layout.php';
require_once __DIR__ . '/../../features.php';

admin_require_login();
admin_require_role('pastor', 'admin', 'media');
$pdo = admin_db_or_setup_page('Features', 'seasonal-features');
feature_schema($pdo);
$catalog = feature_catalog();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? null);
    $slug = (string)($_POST['slug'] ?? '');
    $on = ($_POST['state'] ?? '') === 'on';
    if (!isset($catalog[$slug])) {
        admin_flash('error', 'That feature was not found.');
    } else {
        try {
            feature_set_on($pdo, $slug, $on);
            admin_flash('success', sprintf('%s is now %s.', $catalog[$slug]['title'], $on ? 'on' : 'off'));
        } catch (Throwable $e) {
            error_log('Feature switch failed: ' . $e->getMessage());
            admin_flash('error', 'Could not change that feature. Please try again.');
        }
    }
    admin_redirect('/php/admin/features/index.php');
}

function fx(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$csrf = csrf_token();
$pathRoot = dirname(__DIR__, 3);
$version = is_file($pathRoot . '/assets/features-admin.css') ? (string)filemtime($pathRoot . '/assets/features-admin.css') : '1';

admin_page_start('Features', 'seasonal-features');
?>
<link rel="stylesheet" href="/assets/features-admin.css?v=<?= fx($version) ?>">
<div class="card fx-card">
    <div>
        <h3>Features</h3>
        <p class="fx-sub">Turn a feature on to show its homepage banner, menu tab and page. Turning it off only hides it, and everything stays saved.</p>
    </div>
    <ul class="fx-list">
    <?php foreach ($catalog as $slug => $feature): $on = feature_is_on($pdo, $slug); ?>
        <li class="fx-row <?= $on ? 'is-on' : '' ?>">
            <div class="fx-info">
                <div class="fx-name"><?= fx($feature['title']) ?> <span class="fx-state"><?= $on ? 'On' : 'Off' ?></span></div>
                <p><?= fx($feature['summary']) ?></p>
                <div class="fx-links">
                    <a href="<?= fx($feature['href']) ?>" target="_blank" rel="noopener">View page ↗</a>
                    <?php if (!empty($feature['edit']) && (!str_starts_with($feature['edit'], '/php/admin/roster/') || admin_has_role('pastor', 'admin'))): ?>
                        <a href="<?= fx($feature['edit']) ?>"><?= fx($feature['edit_label']) ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <form method="post" action="/php/admin/features/index.php">
                <input type="hidden" name="csrf_token" value="<?= fx($csrf) ?>">
                <input type="hidden" name="slug" value="<?= fx($slug) ?>">
                <input type="hidden" name="state" value="<?= $on ? 'off' : 'on' ?>">
                <button type="submit" class="fx-switch" role="switch" aria-checked="<?= $on ? 'true' : 'false' ?>" aria-label="<?= fx(($on ? 'Turn off ' : 'Turn on ') . $feature['title']) ?>">
                    <span class="fx-track" aria-hidden="true"><span class="fx-knob"></span></span>
                    <span class="fx-switch-label"><?= $on ? 'Turn off' : 'Turn on' ?></span>
                </button>
            </form>
        </li>
    <?php endforeach; ?>
    </ul>
</div>
<?php
admin_page_end();
