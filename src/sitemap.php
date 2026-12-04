<?php
// Served as /sitemap.xml (see site.conf): the fixed pages plus every published event.
require_once __DIR__ . '/lib/events.php';

$base = site_url();
$pages = [
    ['/', 'weekly', '1.0'],
    ['/boka.php', 'monthly', '0.9'],
    ['/om-oss.php', 'monthly', '0.8'],
    ['/v%C3%A5r-musik.php', 'monthly', '0.8'],
    ['/handelser/', 'weekly', '0.7'],
    [EVENTS_ARCHIVE_PATH, 'weekly', '0.5'],
    ['/gastbok.php', 'weekly', '0.6'],
];
try {
    $events = events_list();
} catch (Throwable $e) {
    error_log('sitemap: ' . $e->getMessage());
    $events = [];
}

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($pages as [$path, $freq, $prio]): ?>
  <url>
    <loc><?= htmlspecialchars($base . $path, ENT_XML1) ?></loc>
    <changefreq><?= $freq ?></changefreq>
    <priority><?= $prio ?></priority>
  </url>
<?php endforeach; ?>
<?php foreach ($events as $e): ?>
  <url>
    <loc><?= htmlspecialchars($base . events_url($e), ENT_XML1) ?></loc>
    <lastmod><?= gmdate('Y-m-d', (int) $e['updated_at']) ?></lastmod>
    <priority>0.6</priority>
  </url>
<?php endforeach; ?>
</urlset>
