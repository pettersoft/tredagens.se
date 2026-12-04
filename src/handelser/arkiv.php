<?php
// /handelser/arkiv: every published event, grouped by year.
require_once __DIR__ . '/../lib/events.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== EVENTS_ARCHIVE_PATH) {
    header('Location: ' . EVENTS_ARCHIVE_PATH, true, 301);
    exit;
}

try {
    $events = events_list();
} catch (Throwable $e) {
    error_log('handelser/arkiv: ' . $e->getMessage());
    $events = null;
}
$years = [];
foreach ($events ?? [] as $e) {
    $years[substr($e['event_date'], 0, 4)][] = $e;
}

$current_page = 'handelser';
$page_title = 'Händelsearkiv | Tre Dagens';
$meta_description = 'Alla händelser och nyheter från Tre Dagens – trubadurduo och coverband i Hudiksvall.';
$meta_url = site_url() . EVENTS_ARCHIVE_PATH;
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
            <a href="/handelser/">← Senaste händelsen</a>
        </p>
        <h1>Händelsearkiv</h1>

        <?php if ($events === null): ?>
            <p>Arkivet kunde inte visas just nu. Försök igen om en stund.</p>
        <?php elseif (!$events): ?>
            <p>Inga händelser ännu.</p>
        <?php endif; ?>

        <?php foreach ($years as $year => $list): ?>
            <h2 class="ev-year"><?= htmlspecialchars((string) $year) ?></h2>
            <ul class="ev-archive">
                <?php foreach ($list as $e): ?>
                    <li>
                        <a href="<?= htmlspecialchars(events_url($e)) ?>">
                            <?php if ($e['file']): ?>
                                <img src="<?= htmlspecialchars(events_image_url($e, 'thumb')) ?>"
                                     width="<?= (int) $e['thumb_width'] ?>" height="<?= (int) $e['thumb_height'] ?>"
                                     alt="" loading="lazy" decoding="async">
                            <?php else: ?>
                                <span class="ev-noimg" aria-hidden="true"></span>
                            <?php endif; ?>
                            <span class="ev-archive-text">
                                <time datetime="<?= htmlspecialchars($e['event_date']) ?>"><?= htmlspecialchars(sv_date($e['event_date'])) ?></time>
                                <span class="ev-archive-title"><?= htmlspecialchars($e['title']) ?></span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../template/template_bot.php'; ?>
