<?php
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/_layout.php';

auth_start_session();
admin_require_login();

$error = null;
try {
    $events = events_list(false);
} catch (Throwable $e) {
    error_log('admin events: ' . $e->getMessage());
    $error = 'Kunde inte läsa händelserna från databasen.';
    $events = [];
}

admin_page_start('Händelser', 'events');
?>
    <?= admin_flash_html() ?>
    <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

    <div class="toolbar">
        <a class="primary-btn" href="/admin/handelse.php">+ Ny händelse</a>
        <a href="/handelser/" target="_blank" rel="noopener">Visa händelser ↗</a>
    </div>

    <?php if (!$events && !$error): ?>
        <div class="card"><p class="empty">Inga händelser ännu. Skriv den första med knappen ovan.</p></div>
    <?php endif; ?>

    <div class="ev-list">
    <?php foreach ($events as $e): ?>
        <a class="card ev-row" href="/admin/handelse.php?id=<?= (int) $e['id'] ?>">
            <?php if ($e['file']): ?>
                <img src="<?= h(events_image_url($e, 'thumb')) ?>" alt="">
            <?php else: ?>
                <span class="ev-noimg" aria-hidden="true"></span>
            <?php endif; ?>
            <span class="ev-row-text">
                <span class="ev-row-title"><?= h($e['title']) ?>
                    <span class="status status-<?= h($e['status']) ?>"><?= h($e['status']) ?></span></span>
                <span class="ev-row-meta"><?= h(sv_date($e['event_date'])) ?> ·
                    <?= (int) $e['image_count'] ?> <?= (int) $e['image_count'] === 1 ? 'bild' : 'bilder' ?></span>
            </span>
        </a>
    <?php endforeach; ?>
    </div>

    <p class="note">Publicerade händelser visas på /handelser/, med den senaste först, och i händelsearkivet.
        Utkast syns bara här och via förhandsvisningslänken.</p>
<?php admin_page_end();
