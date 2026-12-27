<?php
declare(strict_types=1);

require_once __DIR__ . '/_access.php';

roster_require_access();
$pdo = db();
$households = $pdo->query('SELECT * FROM roster_households ORDER BY household_name, id')->fetchAll(PDO::FETCH_ASSOC);
$members = roster_members($pdo, array_column($households, 'id'));
$people = array_sum(array_map('count', $members));
header('Cache-Control: no-store');
function rp(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Liberty Church Roster · <?= rp(date('F j, Y')) ?></title>
<meta name="robots" content="noindex">
<style>
body{font:13px/1.4 Arial,Helvetica,sans-serif;color:#111;margin:24px}
h1{font-size:20px;margin:0}
.meta{color:#555;margin:4px 0 14px}
.bar{margin-bottom:14px}
.bar button,.bar a{font:inherit;padding:8px 14px;border:1px solid #1f8a4c;background:#1f8a4c;color:#fff;border-radius:0;cursor:pointer;text-decoration:none}
.bar a{background:#fff;color:#16643a}
table{width:100%;border-collapse:collapse}
th,td{border:1px solid #bbb;padding:6px 8px;text-align:left;vertical-align:top}
th{background:#eef5f0}
tr{break-inside:avoid}
.people div{margin:0 0 2px}
.small{color:#444;font-size:12px}
@media print{.bar{display:none}body{margin:0}th{background:#eee !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print</button> <a href="/php/admin/roster/index.php">Back to roster</a></div>
<h1>Liberty Church Roster</h1>
<p class="meta"><?= number_format(count($households)) ?> households · <?= number_format($people) ?> people · printed <?= rp(date('F j, Y')) ?></p>
<table>
<thead><tr><th style="width:18%">Household</th><th style="width:38%">People</th><th style="width:24%">Address</th><th>Phone / email</th></tr></thead>
<tbody>
<?php foreach ($households as $h): ?>
<tr>
<td><strong><?= rp($h['household_name']) ?></strong></td>
<td class="people">
<?php foreach ($members[(int)$h['id']] ?? [] as $m): ?>
<div><?= rp(trim($m['first_name'] . ' ' . $m['last_name'])) ?><span class="small"><?= rp(implode('', array_map(static fn($x) => ' · ' . $x, array_filter([(string)$m['phone'], (string)$m['email'], roster_birthday($m['birthday']) ? 'b. ' . roster_birthday($m['birthday']) : ''])))) ?></span></div>
<?php endforeach; ?>
</td>
<td><?= rp(roster_address($h)) ?></td>
<td><?= rp((string)$h['phone']) ?><?php if ($h['email']): ?><br><?= rp($h['email']) ?><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</body>
</html>
