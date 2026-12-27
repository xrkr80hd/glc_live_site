<?php
declare(strict_types=1);

require_once __DIR__ . '/_access.php';

roster_require_access();
$pdo = db();

$households = $pdo->query('SELECT * FROM roster_households ORDER BY household_name, id')->fetchAll(PDO::FETCH_ASSOC);
$members = roster_members($pdo, array_column($households, 'id'));

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="liberty-church-roster-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // Lets Excel read accented names correctly.
fputcsv($out, ['Household', 'First name', 'Last name', 'Cell phone', 'Email', 'Birthday', 'Household phone', 'Household email',
    'Street', 'City', 'State', 'ZIP', 'Notes', 'Last updated'], ',', '"', '');
foreach ($households as $h) {
    $list = $members[(int)$h['id']] ?? [['first_name' => '', 'last_name' => '', 'phone' => '', 'email' => '', 'birthday' => '']];
    foreach ($list as $m) {
        fputcsv($out, array_map('roster_csv_cell', [
            $h['household_name'], $m['first_name'], $m['last_name'], $m['phone'], $m['email'], $m['birthday'],
            $h['phone'], $h['email'], $h['street'], $h['city'], $h['state'], $h['zip'], $h['notes'],
            date('Y-m-d', strtotime((string)$h['updated_at'])),
        ]), ',', '"', '');
    }
}
fclose($out);
