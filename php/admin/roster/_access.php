<?php
declare(strict_types=1);

require_once __DIR__ . '/../layout.php';
require_once __DIR__ . '/../../roster.php';

// The roster holds members' home details, so only the pastor and administrators open it.
function roster_require_access(): void
{
    admin_require_login();
    if (!admin_has_role('pastor', 'admin')) {
        http_response_code(403);
        exit('Only the pastor and administrators can open the church roster.');
    }
}

function roster_admin_url(array $query = []): string
{
    $query = array_filter($query, static fn($v) => $v !== '' && $v !== null && $v !== 'all' && $v !== 1);
    return '/php/admin/roster/index.php' . ($query ? '?' . http_build_query($query) : '');
}

function roster_safe_redirect(string $path): string
{
    return str_starts_with($path, '/php/admin/roster/') && !str_contains($path, '//') ? $path : '/php/admin/roster/index.php';
}

function roster_styles(): void
{
    $path = __DIR__ . '/../../../assets/roster-admin.css';
    $version = is_file($path) ? (string)filemtime($path) : '1';
    echo '<link rel="stylesheet" href="/assets/roster-admin.css?v=' . htmlspecialchars($version) . '">';
}
