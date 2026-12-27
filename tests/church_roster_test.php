<?php
declare(strict_types=1);

// Run against an isolated _test database only:
// ROSTER_TEST_DSN='mysql:host=localhost;dbname=glc_test' ROSTER_TEST_USER=... php tests/church_roster_test.php
require_once __DIR__ . '/../php/roster.php';

function check(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }

$dsn = getenv('ROSTER_TEST_DSN');
if (!$dsn || !str_contains($dsn, '_test')) throw new RuntimeException('Use an isolated _test database via ROSTER_TEST_DSN. Never run against production.');
if (!str_contains($dsn, 'charset=')) $dsn .= ';charset=utf8mb4';
$pdo = new PDO($dsn, getenv('ROSTER_TEST_USER') ?: 'root', getenv('ROSTER_TEST_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);

$pdo->exec('DROP TABLE IF EXISTS roster_members');
$pdo->exec('DROP TABLE IF EXISTS roster_households');
roster_schema($pdo);
roster_schema($pdo); // Running twice must be harmless.

// Validation
[, , $errors] = roster_validate([]);
check(in_array('Please enter your family or household name.', $errors, true), 'Household name required');
check(in_array('Please list at least one person in your household.', $errors, true), 'One person required');
[, , $errors] = roster_validate(['household_name' => 'X', 'zip' => 'abc', 'email' => 'nope', 'members' => [['first_name' => 'A', 'birthday' => '2999-01-01']]]);
check(count($errors) === 3, 'ZIP, email and future birthday are rejected: ' . implode(' | ', $errors));
[$h, $m, $errors] = roster_validate(['household_name' => '  The   Smith Family ', 'email' => 'SMITH@Example.com',
    'members' => [['first_name' => 'John', 'last_name' => 'Smith', 'birthday' => '1980-05-02'], ['first_name' => '', 'last_name' => ''], 'junk']]);
check(!$errors && $h['household_name'] === 'The Smith Family' && $h['email'] === 'smith@example.com' && count($m) === 1, 'Cleaning and blank rows');
$many = ['household_name' => 'Big', 'members' => array_fill(0, ROSTER_MAX_MEMBERS + 1, ['first_name' => 'Kid'])];
[, , $errors] = roster_validate($many);
check((bool)$errors, 'Member cap enforced');

// Form submission, then a second update from the same family
[$h, $m] = roster_validate(['household_name' => 'Smith Family', 'street' => '1 Old Rd', 'city' => 'Pineville', 'state' => 'LA', 'zip' => '71360',
    'phone' => '(318) 555-0101', 'members' => [['first_name' => 'John', 'last_name' => 'Smith'], ['first_name' => 'Jane', 'last_name' => 'Smith', 'email' => 'jane@example.com']]]);
$old = roster_save($pdo, $h, $m, 'form');
[$h, $m] = roster_validate(['household_name' => 'The Smith Family', 'street' => '22 New St', 'city' => 'Alexandria', 'state' => 'LA', 'zip' => '71301',
    'phone' => '318-555-0101', 'notes' => 'We moved', 'members' => [['first_name' => 'John', 'last_name' => 'Smith', 'phone' => '318-555-0199'], ['first_name' => 'Baby', 'last_name' => 'Smith', 'birthday' => '2026-06-01']]]);
$new = roster_save($pdo, $h, $m, 'form');
[$h, $m] = roster_validate(['household_name' => 'Jones', 'members' => [['first_name' => 'Ann', 'last_name' => 'Jones']]]);
$other = roster_save($pdo, $h, $m, 'admin');

$row = roster_household($pdo, $old);
check((int)$row['is_reviewed'] === 0 && $row['source'] === 'form', 'Form entries arrive as new');
check((int)roster_household($pdo, $other)['is_reviewed'] === 1, 'Staff entries are reviewed');

$dupes = roster_possible_duplicates($pdo);
check(($dupes[$new] ?? []) === [$old] && ($dupes[$old] ?? []) === [$new], 'Same phone flags both Smith records');
check(!isset($dupes[$other]), 'Jones has no match');

roster_merge($pdo, $new, $old);
$merged = roster_household($pdo, $old);
check(roster_household($pdo, $new) === null, 'Newer record folded away');
check($merged['street'] === '22 New St' && $merged['city'] === 'Alexandria' && $merged['household_name'] === 'The Smith Family', 'Newer address wins');
check(count($merged['members']) === 3, 'John combined, Jane kept, baby added');
$john = array_values(array_filter($merged['members'], fn($x) => $x['first_name'] === 'John'))[0];
check($john['phone'] === '318-555-0199', 'John gets the newer phone');
$jane = array_values(array_filter($merged['members'], fn($x) => $x['first_name'] === 'Jane'))[0];
check($jane['email'] === 'jane@example.com', 'Jane keeps her email');
check(str_contains((string)$merged['notes'], 'We moved'), 'Notes carried over');
check(!roster_possible_duplicates($pdo), 'No duplicates left');

// Staff edit: rename, remove a person, add a person
$members = array_map(fn($x) => $x + ['remove' => false], $merged['members']);
foreach ($members as &$x) { if ($x['first_name'] === 'Jane') $x['remove'] = '1'; }
unset($x);
$members[] = ['id' => 0, 'first_name' => 'Sam', 'last_name' => 'Smith'];
[$h, $m, $errors] = roster_validate(['household_name' => 'Smith Household', 'members' => $members]);
check(!$errors, 'Edit validates');
roster_save($pdo, $h, $m, 'admin', $old);
$edited = roster_household($pdo, $old);
check(array_column($edited['members'], 'first_name') === ['John', 'Baby', 'Sam'], 'Remove and add on edit');

// A member id from another household cannot be changed through this one
[$h, $m] = roster_validate(['household_name' => 'Smith Household', 'members' => [['id' => roster_household($pdo, $other)['members'][0]['id'], 'first_name' => 'Hacked']]]);
roster_save($pdo, $h, $m, 'admin', $old);
check(roster_household($pdo, $other)['members'][0]['first_name'] === 'Ann', 'Other household untouched');

check(roster_csv_cell('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")" && roster_csv_cell('John') === 'John', 'Spreadsheet formula guard');
check(roster_address(['street' => '1 A St', 'city' => 'Pineville', 'state' => 'LA', 'zip' => '71360']) === '1 A St, Pineville, LA 71360', 'Address line');

$pdo->exec('DROP TABLE roster_members');
$pdo->exec('DROP TABLE roster_households');
echo "Church roster checks passed.\n";
