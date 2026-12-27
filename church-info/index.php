<?php
declare(strict_types=1);

// Church Info: members update their household details for the church roster.
require_once __DIR__ . '/../php/roster.php';

function ci_esc(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$errors = [];
$values = ['household_name' => '', 'street' => '', 'city' => '', 'state' => 'LA', 'zip' => '', 'phone' => '', 'email' => '', 'notes' => ''];
$memberRows = [];
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$household, $members, $errors] = roster_validate($_POST);
    $values = $household;
    $memberRows = $members;
    $token = (string)($_POST['csrf_token'] ?? '');

    if (!empty($_POST['website'])) {
        // Bots fill the hidden field. Show the normal thank-you and save nothing.
        $_SESSION['church_info_sent'] = true;
        header('Location: /church-info/?sent=1');
        exit;
    }
    if ($token === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $errors = ['This page was open for a while, so please press Send again.'];
    } elseif (!$errors && time() - (int)($_SESSION['church_info_last'] ?? 0) < 30) {
        $errors = ['Please wait a few seconds before sending another update.'];
    }

    if (!$errors) {
        try {
            roster_save(db(), $household, $members, 'form');
            $_SESSION['church_info_last'] = time();
            $_SESSION['church_info_sent'] = true;
            header('Location: /church-info/?sent=1');
            exit;
        } catch (Throwable $e) {
            error_log('Church Info save failed: ' . $e->getMessage());
            $errors = ['Your update could not be saved right now. Please try again in a minute or let the church office know.'];
        }
    }
}

if (isset($_GET['sent']) && !empty($_SESSION['church_info_sent'])) {
    unset($_SESSION['church_info_sent']);
    $sent = true;
}

$memberRows = array_values(array_filter($memberRows, static fn(array $m): bool => empty($m['remove'])));
while (count($memberRows) < 3) {
    $memberRows[] = ['first_name' => '', 'last_name' => '', 'phone' => '', 'email' => '', 'birthday' => ''];
}
$cssVersion = (string)@filemtime(__DIR__ . '/../assets/church-info.css');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Church Info | Liberty Church</title>
<meta name="description" content="Update your family's contact details for the Liberty Church roster.">
<meta name="robots" content="noindex">
<link rel="stylesheet" href="/assets/style.css">
<link rel="stylesheet" href="/assets/ui-preferences.css">
<link rel="stylesheet" href="/assets/church-info.css?v=<?= ci_esc($cssVersion) ?>">
</head>
<body class="church-info-page">
<?php require __DIR__ . '/../includes/header.php'; ?>
<main class="ci-wrap">
<?php if ($sent): ?>
    <section class="ci-card ci-done" role="status">
        <p class="ci-label">Liberty Church</p>
        <h1>Thank you!</h1>
        <p>Your information is on its way to Pastor and the church office for the updated roster.</p>
        <p>Need to change something? <a href="/church-info/">Send another update</a>.</p>
    </section>
<?php else: ?>
    <p class="ci-label">Liberty Church</p>
    <h1>Church Info</h1>
    <p class="ci-intro">Pastor is updating the church roster. Please fill in your household once, then press Send.</p>

    <?php if ($errors): ?>
        <div class="ci-errors" role="alert">
            <?php foreach ($errors as $error): ?><p><?= ci_esc($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form class="ci-form" method="post" action="/church-info/" novalidate>
        <input type="hidden" name="csrf_token" value="<?= ci_esc(csrf_token()) ?>">
        <div class="ci-trap" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>

        <fieldset class="ci-card">
            <legend>Your household</legend>
            <label for="household_name">Family or household name</label>
            <input id="household_name" name="household_name" required maxlength="120" placeholder="The Smith Family" value="<?= ci_esc($values['household_name']) ?>">

            <label for="street">Mailing address</label>
            <input id="street" name="street" maxlength="160" autocomplete="street-address" value="<?= ci_esc($values['street']) ?>">
            <div class="ci-row ci-row-3">
                <div><label for="city">City</label><input id="city" name="city" maxlength="80" autocomplete="address-level2" value="<?= ci_esc($values['city']) ?>"></div>
                <div><label for="state">State</label><input id="state" name="state" maxlength="40" autocomplete="address-level1" value="<?= ci_esc($values['state']) ?>"></div>
                <div><label for="zip">ZIP</label><input id="zip" name="zip" maxlength="10" inputmode="numeric" autocomplete="postal-code" value="<?= ci_esc($values['zip']) ?>"></div>
            </div>
            <div class="ci-row">
                <div><label for="phone">Home or main phone</label><input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="<?= ci_esc($values['phone']) ?>"></div>
                <div><label for="email">Household email</label><input id="email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= ci_esc($values['email']) ?>"></div>
            </div>
        </fieldset>

        <fieldset class="ci-card">
            <legend>People in your household</legend>
            <p class="ci-hint">List each person. Phone, email and birthday are optional.</p>
            <div id="ciMembers">
            <?php foreach ($memberRows as $i => $m): ?>
                <div class="ci-person">
                    <p class="ci-person-title">Person <?= $i + 1 ?></p>
                    <div class="ci-row">
                        <div><label>First name<input name="members[<?= $i ?>][first_name]" maxlength="60" value="<?= ci_esc($m['first_name']) ?>"></label></div>
                        <div><label>Last name<input name="members[<?= $i ?>][last_name]" maxlength="60" value="<?= ci_esc($m['last_name']) ?>"></label></div>
                    </div>
                    <div class="ci-row ci-row-3">
                        <div><label>Cell phone<input name="members[<?= $i ?>][phone]" type="tel" maxlength="40" value="<?= ci_esc($m['phone']) ?>"></label></div>
                        <div><label>Email<input name="members[<?= $i ?>][email]" type="email" maxlength="254" value="<?= ci_esc($m['email']) ?>"></label></div>
                        <div><label>Birthday<input name="members[<?= $i ?>][birthday]" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" value="<?= ci_esc($m['birthday']) ?>"></label></div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
            <button type="button" class="ci-button ci-secondary" id="ciAddPerson">+ Add another person</button>
        </fieldset>

        <fieldset class="ci-card">
            <legend>Anything else?</legend>
            <label for="notes">Notes for Pastor (optional)</label>
            <textarea id="notes" name="notes" rows="3" maxlength="2000" placeholder="New baby, moved, best way to reach you…"><?= ci_esc($values['notes']) ?></textarea>
            <p class="ci-hint">Only Pastor and church office staff see this information. It is used for the church roster.</p>
            <button class="ci-button" type="submit">Send</button>
        </fieldset>
    </form>
<?php endif; ?>
</main>
<footer class="ci-footer">Liberty Church · Alexandria, Louisiana</footer>
<script src="/assets/site.js"></script>
<script>
(function () {
    var box = document.getElementById('ciMembers');
    var add = document.getElementById('ciAddPerson');
    if (!box || !add) return;
    var max = <?= ROSTER_MAX_MEMBERS ?>;
    function sync() { add.hidden = box.children.length >= max; }
    add.addEventListener('click', function () {
        var count = box.children.length;
        if (count >= max) return;
        var copy = box.children[0].cloneNode(true);
        copy.querySelector('.ci-person-title').textContent = 'Person ' + (count + 1);
        copy.querySelectorAll('input').forEach(function (input) {
            input.value = '';
            input.name = input.name.replace(/members\[\d+\]/, 'members[' + count + ']');
        });
        box.appendChild(copy);
        copy.querySelector('input').focus();
        sync();
    });
    sync();
})();
</script>
</body>
</html>
