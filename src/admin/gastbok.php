<?php
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/_layout.php';

auth_start_session();
admin_require_login();

$filters = [
    'väntar' => ['label' => 'Väntar', 'statuses' => ['väntar']],
    'godkänd' => ['label' => 'Godkända', 'statuses' => ['godkänd']],
    'avvisad' => ['label' => 'Avvisade', 'statuses' => ['avvisad']],
    'alla' => ['label' => 'Alla', 'statuses' => GUESTBOOK_STATUSES],
];
$filter = (string) ($_GET['visa'] ?? 'väntar');
if (!isset($filters[$filter])) {
    $filter = 'väntar';
}
$self = '/admin/gastbok.php?visa=' . rawurlencode($filter);

$error = null;
try {
    $db = guestbook_db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int) ($_POST['id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        if (!auth_check_csrf()) {
            $error = 'Sessionen har gått ut. Ladda om sidan och försök igen.';
        } elseif ($action === 'status' && in_array($_POST['status'] ?? '', GUESTBOOK_STATUSES, true)) {
            $db->prepare('UPDATE guestbook_entries SET status = ? WHERE id = ?')->execute([$_POST['status'], $id]);
        } elseif ($action === 'delete') {
            $db->prepare('DELETE FROM guestbook_entries WHERE id = ?')->execute([$id]);
        } elseif ($action === 'auto_approve') {
            guestbook_set_auto_approve($db, ($_POST['value'] ?? '') === '1');
        }
        if ($error === null) {
            header('Location: ' . $self, true, 303);
            exit;
        }
    }

    guestbook_cleanup($db);
    $auto = guestbook_auto_approve($db);

    $counts = array_fill_keys(GUESTBOOK_STATUSES, 0);
    foreach ($db->query('SELECT status, COUNT(*) AS n FROM guestbook_entries GROUP BY status') as $row) {
        $counts[$row['status']] = (int) $row['n'];
    }

    $statuses = $filters[$filter]['statuses'];
    $placeholders = implode(',', array_fill(0, count($statuses), '?'));
    $q = $db->prepare("SELECT * FROM guestbook_entries WHERE status IN ($placeholders) ORDER BY created_at DESC, id DESC LIMIT 200");
    $q->execute($statuses);
    $entries = $q->fetchAll();

    $blocked = $db->prepare("SELECT kind, COUNT(*) AS n FROM guestbook_events
                             WHERE kind LIKE 'blocked:%' AND ts > ? GROUP BY kind");
    $blocked->execute([time() - 7 * 86400]);
    $blocked = array_column($blocked->fetchAll(), 'n', 'kind');
} catch (Throwable $e) {
    error_log('admin guestbook: ' . $e->getMessage());
    $error = 'Kunde inte läsa gästboken från databasen.';
    $counts = array_fill_keys(GUESTBOOK_STATUSES, 0);
    $entries = [];
    $blocked = [];
    $auto = null;
}

$actions = ['godkänd' => 'Godkänn', 'avvisad' => 'Avvisa', 'väntar' => 'Ångra'];

admin_page_start('Gästbok', 'guestbook');
?>
    <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

    <?php if ($auto !== null): ?>
    <form class="card setting<?= $auto ? ' setting-on' : '' ?>" method="post" action="<?= h($self) ?>">
        <input type="hidden" name="csrf" value="<?= h(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="auto_approve">
        <input type="hidden" name="value" value="<?= $auto ? '0' : '1' ?>">
        <div>
            <div class="setting-title">Automatiskt godkännande: <strong><?= $auto ? 'På' : 'Av' ?></strong></div>
            <div class="setting-help">
                <?= $auto
                    ? 'Nya inlägg publiceras direkt. Inlägg som ser misstänkta ut (länkar, främmande skrift, samma text som tidigare …) väntar ändå på granskning.'
                    : 'Alla nya inlägg väntar på att du godkänner dem innan de visas.' ?>
            </div>
        </div>
        <button type="submit" class="<?= $auto ? 'link-btn' : 'primary-btn' ?>"><?= $auto ? 'Slå av' : 'Slå på' ?></button>
    </form>
    <?php endif; ?>

    <?= admin_filter_nav($filters, $counts, $filter, '<a href="/gastbok.php" target="_blank" rel="noopener">Visa gästboken ↗</a>') ?>
    <?= admin_blocked_summary($blocked, ['blocked:daily' => 'redan skrivit idag', 'blocked:rate' => 'dagstaket nått']) ?>

    <?php if (!$entries): ?>
        <div class="card"><p class="empty">Inga inlägg här.</p></div>
    <?php endif; ?>

    <div class="messages">
    <?php foreach ($entries as $e): ?>
        <article class="card">
            <div class="msg-head">
                <div class="who">
                    <?= h($e['name'] ?? '') !== '' ? h($e['name']) : '<span class="company">Anonym</span>' ?>
                    <span class="status status-<?= h($e['status']) ?>"><?= h($e['status']) ?></span>
                </div>
                <?= admin_time((int) $e['created_at']) ?>
            </div>
            <?php if ($e['website']): ?>
                <div class="msg-contact">Hemsida: <span class="url"><?= h($e['website']) ?></span></div>
            <?php endif; ?>
            <?php if ($e['flags']): ?><div class="msg-flags">Misstänkt: <?= h($e['flags']) ?></div><?php endif; ?>
            <p class="msg-body"><?= h($e['message']) ?></p>
            <div class="msg-actions">
                <?php foreach ($actions as $status => $label) {
                    if ($status !== $e['status'] && ($status !== 'väntar' || $e['status'] !== 'väntar')) {
                        echo admin_post_button($self, 'status', ['id' => $e['id'], 'status' => $status], $label,
                                               $status === 'godkänd' ? 'primary' : '');
                    }
                } ?>
                <span class="spacer"></span>
                <?= admin_post_button($self, 'delete', ['id' => $e['id']], 'Radera', 'danger', 'Radera inlägget permanent?') ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>

    <p class="note">Bara godkända inlägg visas på gästbokssidan. Avvisade inlägg raderas automatiskt efter 30 dagar.
        Hemsidan visas som en länk på namnet, med rel="nofollow ugc".</p>
<?php admin_page_end();
