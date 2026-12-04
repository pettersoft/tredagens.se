<?php
require_once __DIR__ . '/lib/guestbook.php';
require_once __DIR__ . '/lib/form.php';

$form = ['values' => array_fill_keys(GUESTBOOK_FIELDS, ''), 'errors' => []];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $result = guestbook_handle($_POST);
    if ($result['ok']) {
        // Published posts land on page 1 so the writer sees their post at the top.
        header('Location: ' . (!empty($result['published']) ? '/gastbok.php?publicerat=1#inlagg' : '/gastbok.php?skickat=1#skriv'), true, 303);
        exit;
    }
    $form = $result;
}
$sent = isset($_GET['skickat']) && !$form['errors'];
$published = isset($_GET['publicerat']) && !$form['errors'];

$page = max(1, (int) ($_GET['sida'] ?? 1));
try {
    [$entries, $total] = guestbook_approved($page);
} catch (Throwable $e) {
    error_log('gastbok: ' . $e->getMessage());
    [$entries, $total] = [[], 0];
}
$pages = max(1, (int) ceil($total / GUESTBOOK_PER_PAGE));
try {
    $auto = guestbook_auto_approve();
} catch (Throwable $e) {
    $auto = false;
}

$current_page = 'gastbok';
$page_title = 'Gästbok | Tre Dagens';
$meta_description = 'Skriv en hälsning i Tre Dagens gästbok – trubadurduo och coverband i Hudiksvall.';
$canonical_path = '/gastbok.php' . ($page > 1 ? '?sida=' . $page : '');
require_once __DIR__ . '/template/template_top.php';
?>
<section class="page bg1">
    <header>
        <div class="header-wrapper">
            <img src="/static/img/logo_white.png" alt="Tre Dagens logga">
            <?php require __DIR__ . '/template/nav.php'; ?>
        </div>
    </header>

    <div class="content">
        <h1>Gästbok</h1>
        <p>Har du sett oss spela, anlitat oss eller vill bara säga hej? Skriv en rad!<?= $auto ? '' : ' Inläggen visas när vi har läst dem.' ?></p>
        <p class="gb-jump"><a href="#skriv">Skriv i gästboken ↓</a></p>

        <h2 id="inlagg">Inlägg</h2>
        <?php if ($published): ?>
            <p class="form-success" role="status">Tack för ditt inlägg! Det ligger nu överst i gästboken.</p>
        <?php endif; ?>
        <?php if (!$entries): ?>
            <p class="gb-empty">Inga inlägg ännu – <a href="#skriv">bli först!</a></p>
        <?php else: ?>
        <ol class="gb-entries">
            <?php foreach ($entries as $e):
                $name = $e['name'] ?? '';
                $label = htmlspecialchars($name !== '' ? $name : 'Anonym');
            ?>
            <li class="gb-entry">
                <div class="gb-meta">
                    <?php if ($e['website']): ?>
                        <a class="gb-name" href="<?= htmlspecialchars($e['website'], ENT_QUOTES) ?>" rel="nofollow ugc noopener" target="_blank"><?= $label ?></a>
                    <?php else: ?>
                        <span class="gb-name<?= $name === '' ? ' gb-anon' : '' ?>"><?= $label ?></span>
                    <?php endif; ?>
                    <time datetime="<?= sv_iso((int) $e['created_at']) ?>"><?= htmlspecialchars(sv_date((int) $e['created_at'])) ?></time>
                </div>
                <p class="gb-message"><?= nl2br(htmlspecialchars($e['message'])) ?></p>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($pages > 1): ?>
            <nav class="gb-pages" aria-label="Sidor">
                <?php if ($page > 1): ?><a href="/gastbok.php<?= $page > 2 ? '?sida=' . ($page - 1) : '' ?>">← Nyare</a><?php endif; ?>
                <span>Sida <?= $page ?> av <?= $pages ?></span>
                <?php if ($page < $pages): ?><a href="/gastbok.php?sida=<?= $page + 1 ?>">Äldre →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php endif; ?>

        <h2 id="skriv">Skriv i gästboken</h2>
        <?php if ($sent): ?>
            <p class="form-success" role="status">Tack! Ditt inlägg visas när det har godkänts.</p>
        <?php else: ?>
        <form class="contact-form" method="post" action="/gastbok.php#skriv">
            <?= form_error_summary($form) ?>

            <?= form_antispam_fields(guestbook_form_token(), GUESTBOOK_HONEYPOT) ?>

            <div class="form-row">
                <div class="form-field">
                    <label for="gb-name">Namn <span class="optional">(frivilligt, annars Anonym)</span></label>
                    <input id="gb-name" name="name" type="text" maxlength="50" autocomplete="nickname"
                           value="<?= form_value($form, 'name') ?>"<?= form_attrs($form, 'name', 'gb-') ?>>
                    <?= form_error($form, 'name', 'gb-') ?>
                </div>
                <div class="form-field">
                    <label for="gb-website">Hemsida <span class="optional">(frivilligt)</span></label>
                    <input id="gb-website" name="website" type="text" inputmode="url" maxlength="200" autocomplete="url"
                           placeholder="https://" value="<?= form_value($form, 'website') ?>"<?= form_attrs($form, 'website', 'gb-') ?>>
                    <?= form_error($form, 'website', 'gb-') ?>
                </div>
            </div>
            <div class="form-field">
                <label for="gb-message">Meddelande</label>
                <textarea id="gb-message" name="message" rows="5" maxlength="1000" required<?= form_attrs($form, 'message', 'gb-') ?>><?= form_value($form, 'message') ?></textarea>
                <?= form_error($form, 'message', 'gb-') ?>
            </div>

            <?= form_altcha($form, 'gb-') ?>

            <p class="form-privacy"><?= $auto
                    ? 'Inlägg visas offentligt, och vi tar bort inlägg som inte hör hemma här.'
                    : 'Inlägg visas offentligt när vi har godkänt dem.' ?> Skriv inget du inte vill att alla ska
                kunna läsa. Vill du att ett inlägg tas bort, mejla oss. Man kan skriva ett inlägg per dag.</p>
            <button type="submit">Skicka</button>
        </form>
        <?= form_altcha_scripts() ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/template/template_bot.php'; ?>
