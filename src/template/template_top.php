<?php
$page_title = $page_title ?? "Tre Dagens | Trubadur & coverband i Hudiksvall";
$meta_description = $meta_description ?? "Tre Dagens är en trubadurduo och ett coverband i Hudiksvall som spelar på fester, krogar och evenemang.";
$meta_robots = $meta_robots ?? "index,follow,max-image-preview:large";

$request_uri = $_SERVER["REQUEST_URI"] ?? "/";
$request_path = parse_url($request_uri, PHP_URL_PATH) ?: "/";

require_once __DIR__ . "/../lib/stats.php";
stats_track(rawurldecode($request_path));

require_once __DIR__ . "/../lib/site.php";
$site_url = site_url();
// Pages set $canonical_path (e.g. "/boka.php") or a full $meta_url.
$meta_url = $meta_url ?? ($site_url . ($canonical_path ?? $request_path));
$meta_image = $meta_image ?? ($site_url . "/static/img/bg3-16x9.JPG");
$site_logo = $site_logo ?? ($site_url . "/static/img/logo_256x256.png");
// Open Graph: pages such as an event set the type, image size and alt text.
$og_type = $og_type ?? "website";
$og_title = $og_title ?? $page_title;
$meta_image_alt = $meta_image_alt ?? "Tre Dagens livebild";
$meta_image_width = $meta_image_width ?? null;
$meta_image_height = $meta_image_height ?? null;
$og_extra = $og_extra ?? []; // e.g. ["article:published_time" => "2026-12-04T20:00:00+01:00"]

$schema = $schema ?? [
    "@context" => "https://schema.org",
    "@type" => "MusicGroup",
    "name" => "Tre Dagens",
    "url" => $site_url,
    "description" => $meta_description,
    "image" => $meta_image,
    "logo" => $site_logo,
    "genre" => ["Coverband", "Trubadur", "Klassisk rock", "Gypsy Jazz", "Pop"],
    "email" => SITE_EMAIL,
    "telephone" => SITE_PHONE,
    "address" => [
        "@type" => "PostalAddress",
        "addressLocality" => "Hudiksvall",
        "addressRegion" => "Gävleborg",
        "addressCountry" => "SE",
    ],
];
?>
<!doctype html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <title><?=htmlspecialchars($page_title)?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?=htmlspecialchars($meta_description)?>">
    <meta name="robots" content="<?=htmlspecialchars($meta_robots)?>">
    <link rel="canonical" href="<?=htmlspecialchars($meta_url)?>">

    <meta property="og:locale" content="sv_SE">
    <meta property="og:type" content="<?=htmlspecialchars($og_type)?>">
    <meta property="og:site_name" content="tredagens.se">
    <meta property="og:title" content="<?=htmlspecialchars($og_title)?>">
    <meta property="og:description" content="<?=htmlspecialchars($meta_description)?>">
    <meta property="og:url" content="<?=htmlspecialchars($meta_url)?>">
    <meta property="og:image" content="<?=htmlspecialchars($meta_image)?>">
<?php if ($meta_image_width && $meta_image_height): ?>
    <meta property="og:image:width" content="<?=(int) $meta_image_width?>">
    <meta property="og:image:height" content="<?=(int) $meta_image_height?>">
<?php endif; ?>
    <meta property="og:image:alt" content="<?=htmlspecialchars($meta_image_alt)?>">
<?php foreach ($og_extra as $property => $content): ?>
    <meta property="<?=htmlspecialchars($property)?>" content="<?=htmlspecialchars($content)?>">
<?php endforeach; ?>

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?=htmlspecialchars($og_title)?>">
    <meta name="twitter:description" content="<?=htmlspecialchars($meta_description)?>">
    <meta name="twitter:image" content="<?=htmlspecialchars($meta_image)?>">
    <meta name="twitter:image:alt" content="<?=htmlspecialchars($meta_image_alt)?>">

    <script type="application/ld+json"><?=json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)?></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,100..900;1,100..900&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,100..900;1,100..900&display=swap" rel="stylesheet">


    <link rel="stylesheet" href="https://meyerweb.com/eric/tools/css/reset/reset.css">
    
    <!-- Vår css --> 
    <!-- Bump ?v= when main.css changes; /static is cached for 30 days. -->
    <link rel="stylesheet" href="/static/css/main.css?v=6">
    <link rel="stylesheet" href="/static/css/typography.css">
    <!-- Jultema: ta bort raden efter jul -->
    <link rel="stylesheet" href="/static/css/jul.css?v=2">

    <link rel="icon" href="/static/img/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="48x48" href="/static/img/logo_48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/static/img/logo_96x96.png">
    <link rel="icon" type="image/png" sizes="128x128" href="/static/img/logo_128x128.png">
    <link rel="icon" type="image/png" sizes="256x256" href="/static/img/logo_256x256.png">
    <link rel="apple-touch-icon" href="/static/img/logo_256x256.png">
</head>
<body>
<button class="nav-toggle" id="nav-toggle" aria-label="Öppna meny" aria-expanded="false">
    <span></span><span></span><span></span>
</button>
