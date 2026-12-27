<?php
declare(strict_types=1);

// Church Info roster: shared logic for the public form and the admin roster.
// Deployment loads the host's own config first, so only load ours when it has not run.
if (!function_exists('db')) {
    require_once __DIR__ . '/config.php';
}

const ROSTER_MAX_MEMBERS = 12;

function roster_schema(PDO $pdo): void
{
    $sql = file_get_contents(__DIR__ . '/../database/church_roster.sql');
    if ($sql === false) {
        throw new RuntimeException('Roster schema file is missing.');
    }
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }
}

function roster_text(mixed $value, int $max): string
{
    $value = is_string($value) ? $value : '';
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    return mb_substr($value, 0, $max);
}

function roster_phone_digits(?string $phone): string
{
    $digits = preg_replace('/\D+/', '', (string)$phone) ?? '';
    return strlen($digits) > 10 ? substr($digits, -10) : $digits;
}

/**
 * Clean and check one household submission.
 * Returns [household, members, errors]. Blank member rows are dropped.
 */
function roster_validate(array $input): array
{
    $errors = [];
    $household = [
        'household_name' => roster_text($input['household_name'] ?? '', 120),
        'street' => roster_text($input['street'] ?? '', 160),
        'city' => roster_text($input['city'] ?? '', 80),
        'state' => roster_text($input['state'] ?? '', 40),
        'zip' => roster_text($input['zip'] ?? '', 10),
        'phone' => roster_text($input['phone'] ?? '', 40),
        'email' => strtolower(roster_text($input['email'] ?? '', 254)),
        'notes' => mb_substr(trim(is_string($input['notes'] ?? null) ? $input['notes'] : ''), 0, 2000),
    ];

    if ($household['household_name'] === '') {
        $errors[] = 'Please enter your family or household name.';
    }
    if ($household['email'] !== '' && !filter_var($household['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'The household email address does not look right.';
    }
    if ($household['zip'] !== '' && !preg_match('/^\d{5}(-\d{4})?$/', $household['zip'])) {
        $errors[] = 'Please enter a 5-digit ZIP code.';
    }

    $members = [];
    $rows = is_array($input['members'] ?? null) ? $input['members'] : [];
    foreach (array_slice($rows, 0, ROSTER_MAX_MEMBERS + 20) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $member = [
            'id' => (int)($row['id'] ?? 0),
            'first_name' => roster_text($row['first_name'] ?? '', 60),
            'last_name' => roster_text($row['last_name'] ?? '', 60),
            'phone' => roster_text($row['phone'] ?? '', 40),
            'email' => strtolower(roster_text($row['email'] ?? '', 254)),
            'birthday' => roster_text($row['birthday'] ?? '', 10),
            'remove' => !empty($row['remove']),
        ];
        $filled = $member['first_name'] . $member['last_name'] . $member['phone'] . $member['email'] . $member['birthday'];
        if ($filled === '' || $member['remove']) {
            if ($member['remove'] && $member['id'] > 0) {
                $members[] = $member;
            }
            continue;
        }
        $label = $member['first_name'] !== '' ? $member['first_name'] : 'one person';
        if ($member['first_name'] === '') {
            $errors[] = 'Each person needs a first name.';
        }
        if ($member['email'] !== '' && !filter_var($member['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = sprintf('The email for %s does not look right.', $label);
        }
        if ($member['birthday'] !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $member['birthday']);
            if (!$date || $date->format('Y-m-d') !== $member['birthday'] || $date->format('Y') < 1900 || $date > new DateTimeImmutable('today')) {
                $errors[] = sprintf('The birthday for %s does not look right.', $label);
            }
        }
        $members[] = $member;
    }

    $kept = array_filter($members, static fn(array $m): bool => !$m['remove']);
    if (!$kept) {
        $errors[] = 'Please list at least one person in your household.';
    }
    if (count($kept) > ROSTER_MAX_MEMBERS) {
        $errors[] = sprintf('Please list up to %d people. Add the rest in the notes box.', ROSTER_MAX_MEMBERS);
    }

    return [$household, $members, array_values(array_unique($errors))];
}

function roster_null(string $value): ?string
{
    return $value === '' ? null : $value;
}

/** Insert or update a household with its members. Returns the household id. */
function roster_save(PDO $pdo, array $household, array $members, string $source, int $id = 0): int
{
    $params = [
        ':household_name' => $household['household_name'],
        ':street' => roster_null($household['street']),
        ':city' => roster_null($household['city']),
        ':state' => roster_null($household['state']),
        ':zip' => roster_null($household['zip']),
        ':phone' => roster_null($household['phone']),
        ':email' => roster_null($household['email']),
        ':notes' => roster_null($household['notes']),
    ];

    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE roster_households SET household_name=:household_name, street=:street, city=:city, state=:state,
                zip=:zip, phone=:phone, email=:email, notes=:notes, updated_at=NOW() WHERE id=:id')->execute($params);
        } else {
            $params[':source'] = $source === 'admin' ? 'admin' : 'form';
            $params[':is_reviewed'] = $source === 'admin' ? 1 : 0;
            $pdo->prepare('INSERT INTO roster_households (household_name, street, city, state, zip, phone, email, notes, source, is_reviewed)
                VALUES (:household_name, :street, :city, :state, :zip, :phone, :email, :notes, :source, :is_reviewed)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }

        $order = 0;
        $update = $pdo->prepare('UPDATE roster_members SET first_name=?, last_name=?, phone=?, email=?, birthday=?, sort_order=? WHERE id=? AND household_id=?');
        $insert = $pdo->prepare('INSERT INTO roster_members (household_id, first_name, last_name, phone, email, birthday, sort_order) VALUES (?,?,?,?,?,?,?)');
        $delete = $pdo->prepare('DELETE FROM roster_members WHERE id=? AND household_id=?');
        foreach ($members as $member) {
            $memberId = $id > 0 && $source === 'admin' ? (int)$member['id'] : 0;
            if ($member['remove']) {
                if ($memberId > 0) {
                    $delete->execute([$memberId, $id]);
                }
                continue;
            }
            $values = [$member['first_name'], roster_null($member['last_name']), roster_null($member['phone']),
                roster_null($member['email']), roster_null($member['birthday']), $order++];
            if ($memberId > 0) {
                $update->execute([...$values, $memberId, $id]);
            } else {
                $insert->execute([$id, ...$values]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $id;
}

function roster_household(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM roster_households WHERE id = ?');
    $stmt->execute([$id]);
    $household = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$household) {
        return null;
    }
    $household['members'] = roster_members($pdo, [$id])[$id] ?? [];
    return $household;
}

/** Members keyed by household id. */
function roster_members(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM roster_members WHERE household_id IN ($marks) ORDER BY household_id, sort_order, id");
    $stmt->execute($ids);
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $out[(int)$row['household_id']][] = $row;
    }
    return $out;
}

function roster_name_key(string $value): string
{
    $value = strtolower($value);
    $value = preg_replace('/\b(the|family|household|and|&)\b/', ' ', $value) ?? $value;
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '');
}

/**
 * Find households that look like the same family: same email, same phone,
 * or the same family name in the same ZIP code. Returns id => [matching ids].
 */
function roster_possible_duplicates(PDO $pdo): array
{
    $households = $pdo->query('SELECT id, household_name, zip, phone, email FROM roster_households')->fetchAll(PDO::FETCH_ASSOC);
    $members = $pdo->query('SELECT household_id, last_name, phone, email FROM roster_members')->fetchAll(PDO::FETCH_ASSOC);

    $keys = [];
    $add = static function (string $key, int $id) use (&$keys): void {
        $keys[$key][$id] = true;
    };
    foreach ($households as $h) {
        $id = (int)$h['id'];
        if ($h['email']) $add('e:' . strtolower($h['email']), $id);
        $digits = roster_phone_digits($h['phone']);
        if (strlen($digits) >= 7) $add('p:' . $digits, $id);
        $name = roster_name_key((string)$h['household_name']);
        if ($name !== '') $add('n:' . $name . '|' . substr((string)$h['zip'], 0, 5), $id);
    }
    foreach ($members as $m) {
        $id = (int)$m['household_id'];
        if ($m['email']) $add('e:' . strtolower($m['email']), $id);
        $digits = roster_phone_digits($m['phone']);
        if (strlen($digits) >= 7) $add('p:' . $digits, $id);
    }

    $matches = [];
    foreach ($keys as $ids) {
        if (count($ids) < 2) continue;
        foreach (array_keys($ids) as $id) {
            foreach (array_keys($ids) as $other) {
                if ($other !== $id) $matches[$id][$other] = true;
            }
        }
    }
    return array_map(static fn(array $set): array => array_keys($set), $matches);
}

/**
 * Fold $sourceId (usually the newer form) into $targetId (the existing record).
 * Filled-in details from the source replace the target's; people are matched by name.
 */
function roster_merge(PDO $pdo, int $sourceId, int $targetId): void
{
    if ($sourceId === $targetId) {
        throw new InvalidArgumentException('Pick a different household to merge into.');
    }
    $source = roster_household($pdo, $sourceId);
    $target = roster_household($pdo, $targetId);
    if (!$source || !$target) {
        throw new InvalidArgumentException('One of those households no longer exists.');
    }

    $pdo->beginTransaction();
    try {
        $fields = ['household_name', 'street', 'city', 'state', 'zip', 'phone', 'email'];
        $set = [];
        $params = [':id' => $targetId];
        foreach ($fields as $field) {
            if (trim((string)$source[$field]) !== '') {
                $set[] = "$field = :$field";
                $params[":$field"] = $source[$field];
            }
        }
        $notes = array_filter([trim((string)$target['notes']), trim((string)$source['notes'])]);
        $set[] = 'notes = :notes';
        $params[':notes'] = $notes ? implode("\n\n", array_unique($notes)) : null;
        $set[] = 'is_reviewed = 1';
        $set[] = 'updated_at = NOW()';
        $pdo->prepare('UPDATE roster_households SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($params);

        $byName = [];
        foreach ($target['members'] as $m) {
            $byName[strtolower(trim($m['first_name'] . ' ' . $m['last_name']))] = $m;
        }
        $order = count($target['members']);
        $insert = $pdo->prepare('INSERT INTO roster_members (household_id, first_name, last_name, phone, email, birthday, sort_order) VALUES (?,?,?,?,?,?,?)');
        foreach ($source['members'] as $m) {
            $key = strtolower(trim($m['first_name'] . ' ' . $m['last_name']));
            if (isset($byName[$key])) {
                $existing = $byName[$key];
                $pdo->prepare('UPDATE roster_members SET phone = ?, email = ?, birthday = ? WHERE id = ?')->execute([
                    $m['phone'] ?: $existing['phone'],
                    $m['email'] ?: $existing['email'],
                    $m['birthday'] ?: $existing['birthday'],
                    $existing['id'],
                ]);
            } else {
                $insert->execute([$targetId, $m['first_name'], $m['last_name'], $m['phone'], $m['email'], $m['birthday'], $order++]);
            }
        }
        $pdo->prepare('DELETE FROM roster_households WHERE id = ?')->execute([$sourceId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function roster_address(array $h): string
{
    $line2 = trim(implode(' ', array_filter([
        trim(implode(', ', array_filter([(string)$h['city'], (string)$h['state']]))),
        (string)$h['zip'],
    ])));
    return implode(', ', array_filter([(string)$h['street'], $line2]));
}

function roster_birthday(?string $date): string
{
    if (!$date) return '';
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $dt ? $dt->format('M j, Y') : '';
}

/** Spreadsheet cells that start with these characters can run as formulas. */
function roster_csv_cell(?string $value): string
{
    $value = (string)$value;
    return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
}
