<?php
declare(strict_types=1);

// Church Info: members update their household details for the church roster.
// The form walks people through numbered steps; each step is an accordion.
require_once __DIR__ . '/../php/roster.php';
require_once __DIR__ . '/../php/features.php';

function ci_esc(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

// Admin › Features controls whether this page is open.
try {
    $ciOpen = feature_is_on(db(), 'church-info');
} catch (Throwable $e) {
    $ciOpen = false;
}
if (!$ciOpen) {
    http_response_code(404);
    exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Church Info | Liberty Church</title><p style="font:16px/1.5 Inter,Arial,sans-serif;max-width:520px;margin:15vh auto;padding:0 20px;text-align:center">Church Info is not open right now. <a href="/">Return to Liberty Church</a></p>');
}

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

// After a failed send, open the step that needs fixing.
$openStep = 1;
if ($errors) {
    $openStep = 5;
    foreach ($errors as $error) {
        if (preg_match('/household name|ZIP|household email/i', $error)) { $openStep = 2; break; }
        if (preg_match('/person|people|first name|birthday|email for/i', $error)) { $openStep = 3; }
    }
}
$cssVersion = (string)@filemtime(__DIR__ . '/../assets/church-info.css');
$site = 'https://www.golibertychurch.com';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Church Info | Liberty Church</title>
<meta name="description" content="Update your family's contact details for the Liberty Church roster.">
<meta name="robots" content="noindex">
<meta name="color-scheme" content="only light">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/style.css">
<link rel="stylesheet" href="/assets/ui-preferences.css">
<link rel="stylesheet" href="/assets/church-info.css?v=<?= ci_esc($cssVersion) ?>">
<link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
</head>
<body class="church-info-page">
<header class="header">
  <div class="container nav">
    <a class="brand" href="<?= $site ?>/index.html">
      <img src="/assets/lc_logo_new_dark.png" alt="Liberty Church logo">
      <span class="name">Liberty Church</span>
    </a>
    <button class="nav-toggle" aria-expanded="false" aria-controls="mainNav">
      <span class="hamburger" aria-hidden="true"></span>
      <span class="sr-only">Open navigation</span>
    </button>
    <nav id="mainNav">
      <ul>
        <li><a href="<?= $site ?>/index.html">Home</a></li>
        <li><a href="<?= $site ?>/live.html">Live</a></li>
        <li><a href="<?= $site ?>/youth.html">Youth</a></li>
        <li><a href="<?= $site ?>/sermons.html">Sermons</a></li>
        <li><a href="<?= $site ?>/prayer.html">Prayer</a></li>
        <li><a href="<?= $site ?>/beliefs.html">Beliefs</a></li>
        <li><a href="<?= $site ?>/give.html">Give</a></li>
        <li><a class="nav-cta" href="<?= $site ?>/visit.html">Plan Visit</a></li>
      </ul>
    </nav>
  </div>
</header>

<main class="home-shell ci-shell">
<div class="ci-wrap">
<?php if ($sent): ?>
    <section class="ci-panel ci-done" role="status">
        <p class="ci-label">Church Info</p>
        <h1>Thank you!</h1>
        <p>Your information is on its way to Pastor for the church roster.</p>
        <p>Need to change something or send another household? <a href="/church-info/">Start a new update</a>.</p>
    </section>
<?php else: ?>
    <div class="ci-intro">
        <p class="ci-label">Liberty Church</p>
        <h1>Church Info</h1>
        <p>Pastor is updating the church roster. Open each step below, fill it in, then tap <strong>Next</strong>. It takes about two minutes.</p>
    </div>

    <?php if ($errors): ?>
        <div class="ci-errors" role="alert">
            <p class="ci-errors-title">Please check this before sending:</p>
            <?php foreach ($errors as $error): ?><p><?= ci_esc($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form class="ci-form" id="ciForm" method="post" action="/church-info/" novalidate>
        <input type="hidden" name="csrf_token" value="<?= ci_esc(csrf_token()) ?>">
        <div class="ci-trap" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>

        <details class="ci-step" data-step="1" <?= $openStep === 1 ? 'open' : '' ?>>
            <summary class="ci-head"><span class="ci-num">1</span><span class="ci-head-text"><span class="ci-title">How this works</span><span class="ci-sub">Read this first</span></span><span class="ci-chev" aria-hidden="true"></span></summary>
            <div class="ci-body">
                <ul class="ci-list">
                    <li><strong>Step 2:</strong> your family name, mailing address, and main phone and email.</li>
                    <li><strong>Step 3:</strong> each person who lives in your home. Only a first name is needed.</li>
                    <li><strong>Step 4:</strong> anything else Pastor should know, like a new baby or a move.</li>
                    <li><strong>Step 5:</strong> check your answers and tap <strong>Send to Pastor</strong>.</li>
                </ul>
                <p class="ci-note">Fill this out once per household. Only Pastor and church office staff see it, and it is used for the church roster.</p>
                <button type="button" class="ci-btn" data-next>Start</button>
            </div>
        </details>

        <details class="ci-step" data-step="2" <?= $openStep === 2 ? 'open' : '' ?>>
            <summary class="ci-head"><span class="ci-num">2</span><span class="ci-head-text"><span class="ci-title">Your household</span><span class="ci-sub">Name, address, phone and email</span></span><span class="ci-chev" aria-hidden="true"></span></summary>
            <div class="ci-body">
                <details class="ci-part" open>
                    <summary class="ci-part-head"><span class="ci-part-num">2a</span><span class="ci-part-title">Family name</span><span class="ci-part-tag">Required</span></summary>
                    <div class="ci-part-body">
                        <label class="ci-field" for="household_name">Family or household name
                            <input id="household_name" name="household_name" required maxlength="120" autocomplete="family-name" placeholder="Example: The Smith Family" value="<?= ci_esc($values['household_name']) ?>">
                        </label>
                        <p class="ci-help">Use the name you want on the roster.</p>
                        <button type="button" class="ci-btn ci-btn-small" data-next-part>Next</button>
                    </div>
                </details>
                <details class="ci-part">
                    <summary class="ci-part-head"><span class="ci-part-num">2b</span><span class="ci-part-title">Mailing address</span><span class="ci-part-tag">Optional</span></summary>
                    <div class="ci-part-body">
                        <label class="ci-field" for="street">Street address or PO box
                            <input id="street" name="street" maxlength="160" autocomplete="street-address" value="<?= ci_esc($values['street']) ?>">
                        </label>
                        <label class="ci-field" for="city">City
                            <input id="city" name="city" maxlength="80" autocomplete="address-level2" value="<?= ci_esc($values['city']) ?>">
                        </label>
                        <div class="ci-pair">
                            <label class="ci-field" for="state">State
                                <input id="state" name="state" maxlength="40" autocomplete="address-level1" value="<?= ci_esc($values['state']) ?>">
                            </label>
                            <label class="ci-field" for="zip">ZIP
                                <input id="zip" name="zip" maxlength="10" inputmode="numeric" autocomplete="postal-code" value="<?= ci_esc($values['zip']) ?>">
                            </label>
                        </div>
                        <button type="button" class="ci-btn ci-btn-small" data-next-part>Next</button>
                    </div>
                </details>
                <details class="ci-part">
                    <summary class="ci-part-head"><span class="ci-part-num">2c</span><span class="ci-part-title">Main phone and email</span><span class="ci-part-tag">Optional</span></summary>
                    <div class="ci-part-body">
                        <label class="ci-field" for="phone">Home or main phone
                            <input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="<?= ci_esc($values['phone']) ?>">
                        </label>
                        <label class="ci-field" for="email">Household email
                            <input id="email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= ci_esc($values['email']) ?>">
                        </label>
                        <button type="button" class="ci-btn" data-next>Next step</button>
                    </div>
                </details>
            </div>
        </details>

        <details class="ci-step" data-step="3" <?= $openStep === 3 ? 'open' : '' ?>>
            <summary class="ci-head"><span class="ci-num">3</span><span class="ci-head-text"><span class="ci-title">People in your home</span><span class="ci-sub">One section for each person</span></span><span class="ci-chev" aria-hidden="true"></span></summary>
            <div class="ci-body">
                <p class="ci-help">Start with yourself. Tap <strong>Add another person</strong> for each family member. Only the first name is required.</p>
                <div id="ciPeople">
                <?php foreach ($memberRows as $i => $m): $name = trim($m['first_name'] . ' ' . $m['last_name']); ?>
                    <details class="ci-part ci-person" <?= $i === 0 ? 'open' : '' ?>>
                        <summary class="ci-part-head"><span class="ci-part-num"><?= $i + 1 ?></span><span class="ci-part-title" data-person-title><?= $name !== '' ? ci_esc($name) : 'Person ' . ($i + 1) ?></span><span class="ci-part-tag"><?= $i === 0 ? 'Required' : 'Optional' ?></span></summary>
                        <div class="ci-part-body">
                            <div class="ci-pair">
                                <label class="ci-field">First name<input name="members[<?= $i ?>][first_name]" maxlength="60" autocomplete="<?= $i === 0 ? 'given-name' : 'off' ?>" value="<?= ci_esc($m['first_name']) ?>"></label>
                                <label class="ci-field">Last name<input name="members[<?= $i ?>][last_name]" maxlength="60" autocomplete="<?= $i === 0 ? 'family-name' : 'off' ?>" value="<?= ci_esc($m['last_name']) ?>"></label>
                            </div>
                            <label class="ci-field">Cell phone (optional)<input name="members[<?= $i ?>][phone]" type="tel" maxlength="40" value="<?= ci_esc($m['phone']) ?>"></label>
                            <label class="ci-field">Email (optional)<input name="members[<?= $i ?>][email]" type="email" maxlength="254" value="<?= ci_esc($m['email']) ?>"></label>
                            <label class="ci-field">Birthday (optional)<input name="members[<?= $i ?>][birthday]" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" value="<?= ci_esc($m['birthday']) ?>"></label>
                        </div>
                    </details>
                <?php endforeach; ?>
                </div>
                <div class="ci-actions">
                    <button type="button" class="ci-btn ci-btn-ghost" id="ciAddPerson">+ Add another person</button>
                    <button type="button" class="ci-btn" data-next>Next step</button>
                </div>
            </div>
        </details>

        <details class="ci-step" data-step="4" <?= $openStep === 4 ? 'open' : '' ?>>
            <summary class="ci-head"><span class="ci-num">4</span><span class="ci-head-text"><span class="ci-title">Anything else?</span><span class="ci-sub">Optional note for Pastor</span></span><span class="ci-chev" aria-hidden="true"></span></summary>
            <div class="ci-body">
                <label class="ci-field" for="notes">Note for Pastor (optional)
                    <textarea id="notes" name="notes" rows="3" maxlength="2000" placeholder="Example: new baby, moved, best way to reach us"><?= ci_esc($values['notes']) ?></textarea>
                </label>
                <button type="button" class="ci-btn" data-next>Next step</button>
            </div>
        </details>

        <details class="ci-step" data-step="5" <?= $openStep === 5 ? 'open' : '' ?>>
            <summary class="ci-head"><span class="ci-num">5</span><span class="ci-head-text"><span class="ci-title">Check and send</span><span class="ci-sub">Look it over, then tap Send</span></span><span class="ci-chev" aria-hidden="true"></span></summary>
            <div class="ci-body">
                <dl class="ci-review" id="ciReview"><dd>Fill in steps 2 and 3, and your answers will show here.</dd></dl>
                <p class="ci-help">Need to change something? Tap that step above to open it again.</p>
                <button class="ci-btn ci-send" type="submit">Send to Pastor</button>
            </div>
        </details>
    </form>
<?php endif; ?>
</div>
<footer class="ci-footer">Liberty Church · 100 McKeithen Dr, Alexandria, LA</footer>
</main>
<script src="/assets/site.js"></script>
<script src="/assets/js/feature.js"></script>
<?php if (!$sent): ?>
<script>
(function () {
    var form = document.getElementById('ciForm');
    if (!form) return;
    var steps = Array.prototype.slice.call(form.querySelectorAll('.ci-step'));
    var people = document.getElementById('ciPeople');
    var add = document.getElementById('ciAddPerson');
    var max = <?= ROSTER_MAX_MEMBERS ?>;
    var nextIndex = people.children.length;

    function val(el) { return el ? el.value.trim() : ''; }
    function siblingsOf(item) {
        return Array.prototype.filter.call(item.parentNode.children, function (el) { return el.tagName === 'DETAILS'; });
    }
    function openOnly(item) {
        siblingsOf(item).forEach(function (el) { if (el !== item) el.open = false; });
        item.open = true;
        setTimeout(function () { item.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 30);
    }
    function setError(container, message) {
        var box = container.querySelector(':scope > .ci-inline-error');
        if (!message) { if (box) box.remove(); return; }
        if (!box) { box = document.createElement('p'); box.className = 'ci-inline-error'; box.setAttribute('role', 'alert'); container.prepend(box); }
        box.textContent = message;
    }
    function personName(p) {
        return (val(p.querySelector('[name$="[first_name]"]')) + ' ' + val(p.querySelector('[name$="[last_name]"]'))).trim();
    }
    function stepProblem(step) {
        var n = step.dataset.step;
        if (n === '2' && val(form.household_name) === '') return 'Please enter your family or household name.';
        if (n === '3') {
            var any = Array.prototype.some.call(people.querySelectorAll('input[name$="[first_name]"]'), function (i) { return val(i) !== ''; });
            if (!any) return 'Please enter at least one first name.';
        }
        return '';
    }
    function refresh() {
        steps.forEach(function (step) {
            var n = step.dataset.step, done = false;
            if (n === '1') done = form.dataset.started === '1';
            if (n === '2') done = val(form.household_name) !== '';
            if (n === '3') done = stepProblem(step) === '';
            if (n === '4') done = val(form.notes) !== '';
            step.classList.toggle('is-done', done);
        });
        Array.prototype.forEach.call(people.children, function (p, i) {
            p.querySelector('.ci-part-num').textContent = i + 1;
            p.querySelector('[data-person-title]').textContent = personName(p) || ('Person ' + (i + 1));
        });
        renderReview();
        add.hidden = people.children.length >= max;
    }
    function renderReview() {
        var box = document.getElementById('ciReview');
        var rows = [];
        function row(label, value) { if (value) rows.push([label, value]); }
        row('Household', val(form.household_name));
        row('Address', [val(form.street), [val(form.city), val(form.state)].filter(Boolean).join(', '), val(form.zip)].filter(Boolean).join(' '));
        row('Phone', val(form.phone));
        row('Email', val(form.email));
        row('People', Array.prototype.map.call(people.children, personName).filter(Boolean).join(', '));
        row('Note', val(form.notes));
        box.textContent = '';
        if (!rows.length) { var e = document.createElement('dd'); e.textContent = 'Fill in steps 2 and 3, and your answers will show here.'; box.appendChild(e); return; }
        rows.forEach(function (r) {
            var dt = document.createElement('dt'); dt.textContent = r[0];
            var dd = document.createElement('dd'); dd.textContent = r[1];
            box.appendChild(dt); box.appendChild(dd);
        });
    }

    steps.forEach(function (step) {
        step.addEventListener('toggle', function () {
            if (step.open) steps.forEach(function (s) { if (s !== step) s.open = false; });
            refresh();
        });
    });
    form.addEventListener('click', function (e) {
        var nextPart = e.target.closest('[data-next-part]');
        if (nextPart) {
            var part = nextPart.closest('.ci-part');
            var body = part.querySelector('.ci-part-body');
            if (part.querySelector('#household_name') && val(form.household_name) === '') {
                setError(body, 'Please enter your family or household name.');
                form.household_name.focus();
                return;
            }
            setError(body, '');
            var parts = siblingsOf(part), idx = parts.indexOf(part);
            if (parts[idx + 1]) openOnly(parts[idx + 1]);
            return;
        }
        var next = e.target.closest('[data-next]');
        if (next) {
            var step = next.closest('.ci-step');
            if (step.dataset.step === '1') form.dataset.started = '1';
            var problem = stepProblem(step);
            setError(step.querySelector('.ci-body'), problem);
            if (problem) {
                if (step.dataset.step === '2') { openOnly(step.querySelector('.ci-part')); form.household_name.focus(); }
                return;
            }
            var i = steps.indexOf(step);
            if (steps[i + 1]) openOnly(steps[i + 1]);
            refresh();
        }
    });
    form.addEventListener('input', refresh);
    form.addEventListener('submit', function (e) {
        var bad = steps.filter(function (s) { return stepProblem(s) !== ''; })[0];
        if (bad) {
            e.preventDefault();
            openOnly(bad);
            setError(bad.querySelector('.ci-body'), stepProblem(bad));
        }
    });

    // People: show one empty section to start; add more on request.
    var template = people.children[people.children.length - 1].cloneNode(true);
    Array.prototype.slice.call(people.children).forEach(function (p, i) {
        var empty = Array.prototype.every.call(p.querySelectorAll('input'), function (x) { return x.value === ''; });
        if (i > 0 && empty) p.remove();
    });
    add.addEventListener('click', function () {
        if (people.children.length >= max) return;
        var copy = template.cloneNode(true);
        copy.querySelectorAll('input').forEach(function (input) {
            input.value = '';
            input.name = input.name.replace(/members\[\d+\]/, 'members[' + nextIndex + ']');
        });
        nextIndex++;
        Array.prototype.forEach.call(people.children, function (p) { p.open = false; });
        people.appendChild(copy);
        copy.open = true;
        refresh();
        setTimeout(function () { copy.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 30);
    });
    refresh();
})();
</script>
<?php endif; ?>
</body>
</html>
