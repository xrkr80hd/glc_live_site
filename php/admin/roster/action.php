<?php
declare(strict_types=1);

require_once __DIR__ . '/_access.php';

roster_require_access();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
verify_csrf($_POST['csrf_token'] ?? null);

$pdo = db();
$action = (string)($_POST['action'] ?? '');
$id = (int)($_POST['id'] ?? 0);
$redirect = roster_safe_redirect((string)($_POST['redirect'] ?? '/php/admin/roster/index.php'));

$household = $id > 0 ? roster_household($pdo, $id) : null;
if (!$household) {
    admin_flash('error', 'That household is no longer on the roster.');
    admin_redirect($redirect);
}

switch ($action) {
    case 'review':
        $pdo->prepare('UPDATE roster_households SET is_reviewed = 1 WHERE id = ?')->execute([$id]);
        admin_flash('success', sprintf('Marked %s as reviewed.', $household['household_name']));
        admin_redirect($redirect);

    case 'delete':
        $pdo->prepare('DELETE FROM roster_households WHERE id = ?')->execute([$id]);
        admin_flash('info', sprintf('Deleted %s from the roster.', $household['household_name']));
        admin_redirect('/php/admin/roster/index.php');

    case 'merge':
        $targetId = (int)($_POST['target_id'] ?? 0);
        try {
            roster_merge($pdo, $id, $targetId);
        } catch (InvalidArgumentException $e) {
            admin_flash('error', $e->getMessage());
            admin_redirect('/php/admin/roster/edit.php?id=' . $id);
        }
        admin_flash('success', sprintf('Merged %s into one record.', $household['household_name']));
        admin_redirect('/php/admin/roster/edit.php?id=' . $targetId);

    default:
        admin_flash('error', 'Unknown roster action.');
        admin_redirect($redirect);
}
