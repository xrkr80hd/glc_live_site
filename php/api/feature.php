<?php
require_once __DIR__.'/../features.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
try {
 $pdo = db();
 $f = feature_get();
 // "enabled" and "title" stay for pages that still load the older script.
 echo json_encode(['enabled' => feature_is_on($pdo, 'operation-christmas-child'), 'title' => $f['title'], 'features' => feature_public_list($pdo)]);
}
catch (Throwable $e) { http_response_code(503); echo json_encode(['enabled'=>false,'features'=>[]]); }
