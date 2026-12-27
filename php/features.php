<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
function feature_defaults(): array {
 return ['enabled'=>true,'title'=>'Operation Christmas Child','description'=>'Pack a shoebox. Share the love of Christ. Join Liberty Church in bringing joy and the Good News of Jesus to children through Samaritan’s Purse.','deadline'=>'Sunday, November 15, 2026','video'=>'https://www.youtube.com/watch?v=KOKtonyYIFs','share_image'=>'/assets/operation-christmas-child-share.png','organizers'=>"Ellen Winegaert | 318-613-6318\nBridget Simmons | 318-792-9597"];
}
function feature_schema(PDO $pdo): void {
 $pdo->exec("CREATE TABLE IF NOT EXISTS site_features (slug VARCHAR(100) PRIMARY KEY, settings TEXT NOT NULL)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS feature_contacts (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(254) NOT NULL, phone VARCHAR(40), message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
}
function feature_get(): array {
 $pdo=db(); feature_schema($pdo);
 $q=$pdo->prepare('SELECT settings FROM site_features WHERE slug=?'); $q->execute(['operation-christmas-child']);
 $data=json_decode((string)($q->fetchColumn() ?: '{}'),true);
 return array_replace(feature_defaults(),is_array($data)?$data:[]);
}
function feature_video(string $url): string {
 $p=parse_url($url); if (!$p || ($p['scheme']??'')!=='https') return '';
 $host=strtolower($p['host']??''); $path=$p['path']??''; $id='';
 if ($host==='youtu.be') $id=trim($path,'/');
 if (in_array($host,['youtube.com','www.youtube.com','www.youtube-nocookie.com'],true)) {
  parse_str($p['query']??'', $query); $id=$query['v']??'';
  if (preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})~',$path,$m)) $id=$m[1];
 }
 if (preg_match('/^[A-Za-z0-9_-]{11}$/',$id)) return 'https://www.youtube-nocookie.com/embed/'.$id;
 if (in_array($host,['vimeo.com','www.vimeo.com','player.vimeo.com'],true) && preg_match('~^/(?:video/)?([0-9]+)$~',$path,$m)) return 'https://player.vimeo.com/video/'.$m[1];
 return '';
}

// -----------------------------------------------------------------------------
// Feature switches: each feature can be turned on or off in Admin › Features.
// When a feature is on, the homepage shows its banner and the menu shows its tab.
// -----------------------------------------------------------------------------
function feature_catalog(): array
{
    return [
        'church-info' => [
            'title' => 'Church Info',
            'summary' => 'Members update their household details for the church roster.',
            'href' => '/church-info/',
            'nav_label' => 'Church Info',
            'nav_class' => 'ci-nav-tab',
            'edit' => '/php/admin/roster/index.php',
            'edit_label' => 'Open the roster',
            'default' => true,
        ],
        'operation-christmas-child' => [
            'title' => 'Operation Christmas Child',
            'summary' => 'Shoebox mission page with its homepage banner and contact form.',
            'href' => '/operation-christmas-child',
            'nav_label' => 'Christmas Child',
            'nav_class' => 'occ-nav-tab',
            'edit' => '/php/admin/features/christmas-child.php',
            'edit_label' => 'Edit page content',
            'default' => true,
        ],
    ];
}

function feature_settings(PDO $pdo, string $slug): array
{
    feature_schema($pdo);
    $q = $pdo->prepare('SELECT settings FROM site_features WHERE slug = ?');
    $q->execute([$slug]);
    $data = json_decode((string)($q->fetchColumn() ?: '{}'), true);
    return is_array($data) ? $data : [];
}

function feature_is_on(PDO $pdo, string $slug): bool
{
    $catalog = feature_catalog();
    if (!isset($catalog[$slug])) {
        return false;
    }
    $settings = feature_settings($pdo, $slug);
    return array_key_exists('enabled', $settings) ? (bool)$settings['enabled'] : (bool)$catalog[$slug]['default'];
}

/** Turn a feature on or off without touching its other saved content. */
function feature_set_on(PDO $pdo, string $slug, bool $on): void
{
    if (!isset(feature_catalog()[$slug])) {
        throw new InvalidArgumentException('Unknown feature.');
    }
    $settings = feature_settings($pdo, $slug);
    if ($slug === 'operation-christmas-child') {
        $settings = array_replace(feature_defaults(), $settings);
    }
    $settings['enabled'] = $on;
    $q = $pdo->prepare('INSERT INTO site_features (slug, settings) VALUES (?, ?) ON DUPLICATE KEY UPDATE settings = VALUES(settings)');
    $q->execute([$slug, json_encode($settings, JSON_THROW_ON_ERROR)]);
}

/** Features that are on, in menu order, for the public site. */
function feature_public_list(PDO $pdo): array
{
    $out = [];
    foreach (feature_catalog() as $slug => $feature) {
        if (feature_is_on($pdo, $slug)) {
            $out[] = ['slug' => $slug, 'title' => $feature['title'], 'href' => $feature['href'],
                'nav_label' => $feature['nav_label'], 'nav_class' => $feature['nav_class']];
        }
    }
    return $out;
}
