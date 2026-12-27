<?php
declare(strict_types=1);

require_once __DIR__ . '/_access.php';

roster_require_access();
$pdo = admin_db_or_setup_page('Church Roster', 'roster');

$perPage = 20;
$view = (string)($_GET['view'] ?? 'all');
if (!in_array($view, ['all', 'new', 'dupes'], true)) {
    $view = 'all';
}
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));

$dupes = roster_possible_duplicates($pdo);
$totalAll = (int)$pdo->query('SELECT COUNT(*) FROM roster_households')->fetchColumn();
$totalNew = (int)$pdo->query('SELECT COUNT(*) FROM roster_households WHERE is_reviewed = 0')->fetchColumn();
$totalPeople = (int)$pdo->query('SELECT COUNT(*) FROM roster_members')->fetchColumn();

$where = [];
$params = [];
if ($view === 'new') {
    $where[] = 'h.is_reviewed = 0';
}
if ($view === 'dupes') {
    $ids = array_map('intval', array_keys($dupes));
    $where[] = $ids ? 'h.id IN (' . implode(',', $ids) . ')' : '1 = 0';
}
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(h.household_name LIKE :q1 OR h.email LIKE :q2 OR h.phone LIKE :q3 OR h.street LIKE :q4 OR h.city LIKE :q5
        OR EXISTS (SELECT 1 FROM roster_members m WHERE m.household_id = h.id
            AND (CONCAT_WS(\' \', m.first_name, m.last_name) LIKE :q6 OR m.email LIKE :q7 OR m.phone LIKE :q8)))';
    for ($i = 1; $i <= 8; $i++) {
        $params[":q$i"] = $like;
    }
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$count = $pdo->prepare("SELECT COUNT(*) FROM roster_households h $whereSql");
$count->execute($params);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("SELECT h.* FROM roster_households h $whereSql
    ORDER BY h.is_reviewed ASC, h.household_name ASC, h.id ASC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$households = $stmt->fetchAll(PDO::FETCH_ASSOC);
$members = roster_members($pdo, array_column($households, 'id'));

$names = [];
foreach ($dupes as $id => $others) {
    foreach ($others as $other) {
        $names[$other] = true;
    }
}
$nameLookup = [];
if ($names) {
    $nameLookup = $pdo->query('SELECT id, household_name FROM roster_households WHERE id IN (' . implode(',', array_map('intval', array_keys($names))) . ')')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}

$here = roster_admin_url(['view' => $view, 'q' => $q, 'page' => $page]);
$csrf = csrf_token();

admin_page_start('Church Roster', 'roster');
roster_styles();
?>
<div class="card roster-card">
    <div class="roster-head">
        <div>
            <h3>Church roster</h3>
            <p class="roster-sub"><?= number_format($totalAll) ?> households · <?= number_format($totalPeople) ?> people · Members send updates at <a href="/church-info/" target="_blank" rel="noopener">/church-info</a></p>
        </div>
        <div class="roster-tools">
            <a class="btn btn-primary" href="/php/admin/roster/edit.php">Add household</a>
            <a class="btn btn-secondary" href="/php/admin/roster/print.php" target="_blank" rel="noopener">Print roster</a>
            <a class="btn btn-secondary" href="/php/admin/roster/export.php">Download spreadsheet</a>
            <a class="btn btn-secondary" href="/php/admin/roster/qr.php" target="_blank" rel="noopener">QR code</a>
        </div>
    </div>

    <form class="roster-filter" method="get" action="/php/admin/roster/index.php">
        <div class="roster-views">
            <a class="btn btn-secondary <?= $view === 'all' ? 'active-filter' : '' ?>" href="<?= htmlspecialchars(roster_admin_url(['q' => $q])) ?>">All (<?= number_format($totalAll) ?>)</a>
            <a class="btn btn-secondary <?= $view === 'new' ? 'active-filter' : '' ?>" href="<?= htmlspecialchars(roster_admin_url(['view' => 'new', 'q' => $q])) ?>">New (<?= number_format($totalNew) ?>)</a>
            <a class="btn btn-secondary <?= $view === 'dupes' ? 'active-filter' : '' ?>" href="<?= htmlspecialchars(roster_admin_url(['view' => 'dupes', 'q' => $q])) ?>">Possible duplicates (<?= number_format(count($dupes)) ?>)</a>
        </div>
        <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">
        <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search name, phone, email" aria-label="Search the roster">
        <button class="btn btn-secondary" type="submit">Search</button>
    </form>

    <?php if ($households): ?>
    <div class="table-wrapper">
        <table class="table roster-table">
            <thead><tr><th>Household</th><th>People</th><th>Contact</th><th>Updated</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($households as $h): $id = (int)$h['id']; ?>
                <tr>
                    <td>
                        <a class="roster-name" href="/php/admin/roster/edit.php?id=<?= $id ?>"><?= htmlspecialchars($h['household_name']) ?></a>
                        <div class="roster-badges">
                            <?php if (!(int)$h['is_reviewed']): ?><span class="badge">New</span><?php endif; ?>
                            <?php if ($h['source'] === 'admin'): ?><span class="badge muted">Added by staff</span><?php endif; ?>
                            <?php foreach ($dupes[$id] ?? [] as $other): ?>
                                <a class="badge danger" href="/php/admin/roster/edit.php?id=<?= $id ?>#merge">Matches <?= htmlspecialchars((string)($nameLookup[$other] ?? ('#' . $other))) ?></a>
                            <?php endforeach; ?>
                        </div>
                        <?php if (roster_address($h) !== ''): ?><small><?= htmlspecialchars(roster_address($h)) ?></small><?php endif; ?>
                    </td>
                    <td>
                        <?php $list = $members[$id] ?? []; ?>
                        <?php foreach (array_slice($list, 0, 4) as $m): ?>
                            <div><?= htmlspecialchars(trim($m['first_name'] . ' ' . $m['last_name'])) ?></div>
                        <?php endforeach; ?>
                        <?php if (count($list) > 4): ?><small>+<?= count($list) - 4 ?> more</small><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($h['phone']): ?><div><?= htmlspecialchars($h['phone']) ?></div><?php endif; ?>
                        <?php if ($h['email']): ?><div><a href="mailto:<?= htmlspecialchars($h['email']) ?>"><?= htmlspecialchars($h['email']) ?></a></div><?php endif; ?>
                    </td>
                    <td><small><?= htmlspecialchars(date('M j, Y', strtotime((string)$h['updated_at']))) ?></small></td>
                    <td class="actions">
                        <a class="btn btn-secondary btn-sm" href="/php/admin/roster/edit.php?id=<?= $id ?>">Open</a>
                        <?php if (!(int)$h['is_reviewed']): ?>
                        <form method="post" action="/php/admin/roster/action.php">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                            <input type="hidden" name="action" value="review">
                            <input type="hidden" name="id" value="<?= $id ?>">
                            <input type="hidden" name="redirect" value="<?= htmlspecialchars($here) ?>">
                            <button class="btn btn-secondary btn-sm" type="submit">Mark reviewed</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
    <nav class="roster-pages" aria-label="Roster pages">
        <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars(roster_admin_url(['view' => $view, 'q' => $q, 'page' => $page - 1])) ?>">‹ Previous</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars(roster_admin_url(['view' => $view, 'q' => $q, 'page' => $page + 1])) ?>">Next ›</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php else: ?>
        <div class="empty-state"><?= $q !== '' ? 'No households match that search.' : ($view === 'all' ? 'No households yet. Share the QR code or add a household by hand.' : 'Nothing in this view.') ?></div>
    <?php endif; ?>
</div>
<?php
admin_page_end();
