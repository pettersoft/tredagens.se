<?php
// /handelser/          the newest published event
// /handelser/{id}-slug  one event (canonical URL), see the rewrite in site.conf
require_once __DIR__ . '/../lib/events.php';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$preview_token = is_string($_GET['forhandsvisa'] ?? null) ? $_GET['forhandsvisa'] : '';
$event = null;
$is_preview = false;
$failed = false;

try {
    if (preg_match('~^/handelser/(\d+)(?:-[^/]*)?/?$~', $path, $m)) {
        $event = events_find((int) $m[1]);
        if ($event && $event['status'] !== 'publicerad') {
            $is_preview = events_check_preview((int) $event['id'], $preview_token);
            $event = $is_preview ? $event : null;
        }
        if ($event && $path !== events_url($event)) {
            // Old slug, missing slug or trailing slash: send everyone to the current URL.
            $query = $is_preview ? '?forhandsvisa=' . rawurlencode($preview_token) : '';
            header('Location: ' . events_url($event) . $query, true, 301);
            exit;
        }
        if (!$event) {
            http_response_code(404);
        }
    } elseif ($path === '/handelser/' || $path === '/handelser/index.php') {
        $event = events_latest();
    } else {
        http_response_code(404);
    }
} catch (Throwable $e) {
    error_log('handelser: ' . $e->getMessage());
    $failed = true;
    http_response_code(503);
}

$images = $event ? events_images((int) $event['id']) : [];
$cover = $images[0] ?? null;
[$older, $newer] = $event ? events_neighbors($event) : [null, null];
$site = site_url();

$current_page = 'handelser';
if ($event) {
    $excerpt = events_excerpt($event['body'] !== '' ? $event['body'] : $event['title']);
    $page_title = $event['title'] . ' | Tre Dagens';
    $og_title = $event['title'];
    $meta_description = $excerpt;
    $meta_url = $site . events_url($event);
    $og_type = 'article';
    if ($cover) {
        $meta_image = $site . events_image_url($cover, 'og');
        $meta_image_width = EVENTS_OG_W;
        $meta_image_height = EVENTS_OG_H;
        $meta_image_alt = $cover['alt'] ?: $event['title'];
    }
    $og_extra = ['article:modified_time' => sv_iso((int) $event['updated_at'])];
    if ($event['published_at']) {
        $og_extra = ['article:published_time' => sv_iso((int) $event['published_at'])] + $og_extra;
    }
    if ($is_preview) {
        $meta_robots = 'noindex,nofollow';
    }
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => $event['title'],
        'description' => $excerpt,
        'url' => $meta_url,
        'mainEntityOfPage' => $meta_url,
        'datePublished' => sv_iso((int) ($event['published_at'] ?: $event['created_at'])),
        'dateModified' => sv_iso((int) $event['updated_at']),
        'image' => $cover ? [$site . events_image_url($cover, 'og'), $site . events_image_url($cover)] : $site . '/static/img/bg3-16x9.JPG',
        'author' => ['@type' => 'MusicGroup', 'name' => 'Tre Dagens', 'url' => $site],
        'publisher' => ['@type' => 'MusicGroup', 'name' => 'Tre Dagens', 'url' => $site,
                        'logo' => $site . '/static/img/logo_256x256.png'],
    ];
} else {
    $page_title = ($path === '/handelser/' || $path === '/handelser/index.php') && !$failed
        ? 'Händelser | Tre Dagens' : 'Händelsen hittades inte | Tre Dagens';
    $meta_description = 'Nyheter och händelser från Tre Dagens – trubadurduo och coverband i Hudiksvall.';
    $meta_url = $site . '/handelser/';
    if (http_response_code() !== 200) {
        $meta_robots = 'noindex,follow';
    }
}

function ev_img(array $image, string $alt, string $class = '', bool $lazy = true): string {
    return '<img' . ($class ? ' class="' . $class . '"' : '')
        . ' src="' . htmlspecialchars(events_image_url($image)) . '"'
        . ' srcset="' . htmlspecialchars(events_image_url($image, 'thumb')) . ' ' . (int) $image['thumb_width'] . 'w, '
        . htmlspecialchars(events_image_url($image)) . ' ' . (int) $image['width'] . 'w"'
        . ' sizes="(max-width: 960px) 100vw, 900px"'
        . ' width="' . (int) $image['width'] . '" height="' . (int) $image['height'] . '"'
        . ' alt="' . htmlspecialchars($image['alt'] ?: $alt, ENT_QUOTES) . '"'
        . ($lazy ? ' loading="lazy"' : '') . ' decoding="async">';
}

require_once __DIR__ . '/../template/template_top.php';
?>
<section class="page bg1">
    <header>
        <div class="header-wrapper">
            <img src="/static/img/logo_white.png" alt="Tre Dagens logga">
            <?php require __DIR__ . '/../template/nav.php'; ?>
        </div>
    </header>

    <div class="content">
        <p class="ev-top">
            <span class="ev-kicker">Händelser</span>
            <a href="<?= EVENTS_ARCHIVE_PATH ?>">Händelsearkiv</a>
        </p>

        <?php if ($is_preview): ?>
            <p class="ev-preview" role="status">Förhandsvisning – utkastet syns inte på sajten än.</p>
        <?php endif; ?>

        <?php if ($event): ?>
        <article class="event">
            <h1><?= htmlspecialchars($event['title']) ?></h1>
            <p class="ev-date"><time datetime="<?= htmlspecialchars($event['event_date']) ?>"><?= htmlspecialchars(sv_date($event['event_date'])) ?></time></p>

            <?php if ($cover): ?>
                <figure class="ev-cover">
                    <a href="<?= htmlspecialchars(events_image_url($cover)) ?>"><?= ev_img($cover, $event['title'], '', false) ?></a>
                </figure>
            <?php endif; ?>

            <div class="ev-body"><?= events_render_body($event['body']) ?></div>

            <?php if (count($images) > 1): ?>
                <ul class="ev-gallery" aria-label="Fler bilder">
                    <?php foreach (array_slice($images, 1) as $image): ?>
                        <li><a href="<?= htmlspecialchars(events_image_url($image)) ?>"><img
                            src="<?= htmlspecialchars(events_image_url($image, 'thumb')) ?>"
                            width="<?= (int) $image['thumb_width'] ?>" height="<?= (int) $image['thumb_height'] ?>"
                            alt="<?= htmlspecialchars($image['alt'] ?: $event['title'], ENT_QUOTES) ?>" loading="lazy" decoding="async"></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <?php if (!$is_preview && ($older || $newer)): ?>
            <nav class="ev-nav" aria-label="Fler händelser">
                <?php if ($older): ?>
                    <a class="ev-older" href="<?= htmlspecialchars(events_url($older)) ?>" rel="prev"><span>← Äldre</span><?= htmlspecialchars($older['title']) ?></a>
                <?php endif; ?>
                <?php if ($newer): ?>
                    <a class="ev-newer" href="<?= htmlspecialchars(events_url($newer)) ?>" rel="next"><span>Nyare →</span><?= htmlspecialchars($newer['title']) ?></a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

        <?php elseif ($failed): ?>
            <h1>Händelser</h1>
            <p>Händelserna kunde inte visas just nu. Försök igen om en stund.</p>
        <?php elseif (http_response_code() === 404): ?>
            <h1>Händelsen hittades inte</h1>
            <p>Den kan ha tagits bort eller fått en ny adress.</p>
        <?php else: ?>
            <h1>Händelser</h1>
            <p>Inga händelser ännu – titta in snart igen!</p>
        <?php endif; ?>

        <p class="ev-archive-link"><a href="<?= EVENTS_ARCHIVE_PATH ?>">Alla händelser finns i händelsearkivet →</a></p>
    </div>
</section>

<?php require_once __DIR__ . '/../template/template_bot.php'; ?>
