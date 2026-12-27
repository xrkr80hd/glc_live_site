<?php
declare(strict_types=1);

require_once __DIR__ . '/_access.php';

roster_require_access();
$pdo = admin_db_or_setup_page('Church Roster', 'roster');

$id = max(0, (int)($_GET['id'] ?? $_POST['id'] ?? 0));
$existing = $id ? roster_household($pdo, $id) : null;
if ($id && !$existing) {
    admin_flash('error', 'That household is no longer on the roster.');
    admin_redirect('/php/admin/roster/index.php');
}

$errors = [];
$values = $existing ?? ['household_name' => '', 'street' => '', 'city' => '', 'state' => 'LA', 'zip' => '', 'phone' => '', 'email' => '', 'notes' => ''];
$rows = $existing['members'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? null);
    [$household, $members, $errors] = roster_validate($_POST);
    $values = $household;
    $rows = array_values(array_filter($members, static fn(array $m): bool => !$m['remove']));
    if (!$errors) {
        $saved = roster_save($pdo, $household, $members, 'admin', $id);
        if ($id) {
            $pdo->prepare('UPDATE roster_households SET is_reviewed = 1 WHERE id = ?')->execute([$saved]);
        }
        admin_flash('success', sprintf('Saved %s.', $household['household_name']));
        admin_redirect('/php/admin/roster/index.php');
    }
}

// Blank rows so staff can add people without extra clicks.
$rows[] = ['id' => 0, 'first_name' => '', 'last_name' => '', 'phone' => '', 'email' => '', 'birthday' => ''];
if (count($rows) < 3) {
    $rows[] = ['id' => 0, 'first_name' => '', 'last_name' => '', 'phone' => '', 'email' => '', 'birthday' => ''];
}

$matches = [];
if ($existing) {
    $dupes = roster_possible_duplicates($pdo);
    foreach ($dupes[$id] ?? [] as $other) {
        $match = roster_household($pdo, (int)$other);
        if ($match) {
            $matches[] = $match;
        }
    }
}
$csrf = csrf_token();
$title = $existing ? $existing['household_name'] : 'Add household';

admin_page_start('Church Roster', 'roster');
roster_styles();
?>
<div class="card roster-card">
    <div class="roster-head">
        <div>
            <p class="roster-crumb"><a href="/php/admin/roster/index.php">Church roster</a> ›</p>
            <h3><?= htmlspecialchars($title) ?></h3>
            <?php if ($existing): ?>
            <p class="roster-sub">
                <?= $existing['source'] === 'admin' ? 'Added by staff' : 'Sent from the Church Info page' ?>
                on <?= htmlspecialchars(date('M j, Y', strtotime((string)$existing['created_at']))) ?> · last updated <?= htmlspecialchars(date('M j, Y g:i A', strtotime((string)$existing['updated_at']))) ?>
            </p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="flash flash-error"><?php foreach ($errors as $error): ?><div><?= htmlspecialchars($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($matches): ?>
    <section class="roster-merge" id="merge">
        <h4>This looks like a family already on the roster</h4>
        <p>Merging keeps one record. Filled-in details from <strong><?= htmlspecialchars($title) ?></strong> replace the older ones, people with the same name are combined, and new people are added.</p>
        <?php foreach ($matches as $match): ?>
            <div class="roster-match">
                <div>
                    <strong><?= htmlspecialchars($match['household_name']) ?></strong>
                    <small><?= htmlspecialchars(implode(', ', array_map(static fn($m) => trim($m['first_name'] . ' ' . $m['last_name']), $match['members']))) ?></small>
                    <small><?= htmlspecialchars(implode(' · ', array_filter([roster_address($match), (string)$match['phone'], (string)$match['email']]))) ?></small>
                    <small>Last updated <?= htmlspecialchars(date('M j, Y', strtotime((string)$match['updated_at']))) ?></small>
                </div>
                <form method="post" action="/php/admin/roster/action.php" onsubmit="return confirm('Merge this record into <?= htmlspecialchars(addslashes($match['household_name'])) ?>? The two become one record.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="hidden" name="action" value="merge">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="target_id" value="<?= (int)$match['id'] ?>">
                    <button class="btn btn-primary btn-sm" type="submit">Merge into this one</button>
                </form>
            </div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <form method="post" action="/php/admin/roster/edit.php<?= $id ? '?id=' . $id : '' ?>" class="roster-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="form-grid">
            <label>Household name<input name="household_name" required maxlength="120" value="<?= htmlspecialchars((string)$values['household_name']) ?>"></label>
            <label>Mailing address<input name="street" maxlength="160" value="<?= htmlspecialchars((string)$values['street']) ?>"></label>
        </div>
        <div class="roster-grid-3">
            <label>City<input name="city" maxlength="80" value="<?= htmlspecialchars((string)$values['city']) ?>"></label>
            <label>State<input name="state" maxlength="40" value="<?= htmlspecialchars((string)$values['state']) ?>"></label>
            <label>ZIP<input name="zip" maxlength="10" value="<?= htmlspecialchars((string)$values['zip']) ?>"></label>
        </div>
        <div class="form-grid">
            <label>Home or main phone<input name="phone" maxlength="40" value="<?= htmlspecialchars((string)$values['phone']) ?>"></label>
            <label>Household email<input name="email" type="email" maxlength="254" value="<?= htmlspecialchars((string)$values['email']) ?>"></label>
        </div>

        <h4 class="roster-section-title">People</h4>
        <div class="table-wrapper">
            <table class="table roster-people">
                <thead><tr><th>First name</th><th>Last name</th><th>Cell phone</th><th>Email</th><th>Birthday</th><th>Remove</th></tr></thead>
                <tbody id="rosterPeople">
                <?php foreach ($rows as $i => $m): ?>
                    <tr>
                        <td><input type="hidden" name="members[<?= $i ?>][id]" value="<?= (int)($m['id'] ?? 0) ?>"><input name="members[<?= $i ?>][first_name]" maxlength="60" value="<?= htmlspecialchars((string)$m['first_name']) ?>" aria-label="First name"></td>
                        <td><input name="members[<?= $i ?>][last_name]" maxlength="60" value="<?= htmlspecialchars((string)$m['last_name']) ?>" aria-label="Last name"></td>
                        <td><input name="members[<?= $i ?>][phone]" maxlength="40" value="<?= htmlspecialchars((string)$m['phone']) ?>" aria-label="Cell phone"></td>
                        <td><input name="members[<?= $i ?>][email]" type="email" maxlength="254" value="<?= htmlspecialchars((string)$m['email']) ?>" aria-label="Email"></td>
                        <td><input name="members[<?= $i ?>][birthday]" type="date" value="<?= htmlspecialchars((string)$m['birthday']) ?>" aria-label="Birthday"></td>
                        <td class="roster-remove"><?php if ((int)($m['id'] ?? 0) > 0): ?><input type="checkbox" name="members[<?= $i ?>][remove]" value="1" aria-label="Remove this person"><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" id="rosterAddPerson">+ Add person</button>

        <label class="roster-notes">Notes<textarea name="notes" rows="3" maxlength="2000"><?= htmlspecialchars((string)$values['notes']) ?></textarea></label>

        <div class="roster-actions">
            <button class="btn btn-primary" type="submit"><?= $existing ? 'Save changes' : 'Add to roster' ?></button>
            <a class="btn btn-secondary" href="/php/admin/roster/index.php">Cancel</a>
        </div>
    </form>

    <?php if ($existing): ?>
    <form method="post" action="/php/admin/roster/action.php" class="roster-delete" onsubmit="return confirm('Delete <?= htmlspecialchars(addslashes($existing['household_name'])) ?> and everyone in it from the roster? This cannot be undone.');">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn btn-danger btn-sm" type="submit">Delete household</button>
    </form>
    <?php endif; ?>
</div>
<script>
(function () {
    var body = document.getElementById('rosterPeople');
    var add = document.getElementById('rosterAddPerson');
    var max = <?= ROSTER_MAX_MEMBERS + 1 ?>;
    function sync() { add.hidden = body.rows.length >= max; }
    add.addEventListener('click', function () {
        var index = body.rows.length;
        if (index >= max) return;
        var row = body.rows[body.rows.length - 1].cloneNode(true);
        row.querySelectorAll('input').forEach(function (input) {
            input.name = input.name.replace(/members\[\d+\]/, 'members[' + index + ']');
            if (input.type === 'hidden') input.value = '0'; else input.value = '';
        });
        row.querySelector('.roster-remove').innerHTML = '';
        body.appendChild(row);
        row.querySelector('input:not([type=hidden])').focus();
        sync();
    });
    sync();
})();
</script>
<?php
admin_page_end();
