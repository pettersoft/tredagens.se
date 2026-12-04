<?php
require_once __DIR__ . '/lib/guestbook.php';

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

function gb_value(array $form, string $field): string {
    return htmlspecialchars($form['values'][$field] ?? '', ENT_QUOTES);
}

function gb_error(array $form, string $field): string {
    $error = $form['errors'][$field] ?? null;
    return $error ? '<p class="field-error" id="gb-' . $field . '-error">' . htmlspecialchars($error) . '</p>' : '';
}

function gb_attrs(array $form, string $field): string {
    return isset($form['errors'][$field]) ? ' aria-invalid="true" aria-describedby="gb-' . $field . '-error"' : '';
}

$current_page = 'gastbok';
$page_title = 'Gästbok | Tre Dagens';
$meta_description = 'Skriv en hälsning i Tre Dagens gästbok – trubadurduo och coverband i Hudiksvall.';
$meta_url = 'https://tredagens.se/gastbok.php' . ($page > 1 ? '?sida=' . $page : '');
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
                    <time datetime="<?= date('c', (int) $e['created_at']) ?>"><?= htmlspecialchars(guestbook_date((int) $e['created_at'])) ?></time>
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
            <?php if (isset($form['errors']['form'])): ?>
                <p class="form-error" role="alert"><?= htmlspecialchars($form['errors']['form']) ?></p>
            <?php elseif ($form['errors']): ?>
                <p class="form-error" role="alert">Kontrollera fälten nedan.</p>
            <?php endif; ?>

            <input type="hidden" name="token" value="<?= htmlspecialchars(guestbook_form_token()) ?>">
            <div class="hp" aria-hidden="true">
                <label for="<?= GUESTBOOK_HONEYPOT ?>">Lämna tomt</label>
                <input id="<?= GUESTBOOK_HONEYPOT ?>" name="<?= GUESTBOOK_HONEYPOT ?>" type="text" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-row">
                <div class="form-field">
                    <label for="gb-name">Namn <span class="optional">(frivilligt, annars Anonym)</span></label>
                    <input id="gb-name" name="name" type="text" maxlength="50" autocomplete="nickname"
                           value="<?= gb_value($form, 'name') ?>"<?= gb_attrs($form, 'name') ?>>
                    <?= gb_error($form, 'name') ?>
                </div>
                <div class="form-field">
                    <label for="gb-website">Hemsida <span class="optional">(frivilligt)</span></label>
                    <input id="gb-website" name="website" type="text" inputmode="url" maxlength="200" autocomplete="url"
                           placeholder="https://" value="<?= gb_value($form, 'website') ?>"<?= gb_attrs($form, 'website') ?>>
                    <?= gb_error($form, 'website') ?>
                </div>
            </div>
            <div class="form-field">
                <label for="gb-message">Meddelande</label>
                <textarea id="gb-message" name="message" rows="5" maxlength="1000" required<?= gb_attrs($form, 'message') ?>><?= gb_value($form, 'message') ?></textarea>
                <?= gb_error($form, 'message') ?>
            </div>

            <div class="form-field">
                <altcha-widget challenge="/altcha-challenge.php" auto="onfocus" language="sv" name="altcha"></altcha-widget>
                <?= gb_error($form, 'captcha') ?>
            </div>

            <p class="form-privacy"><?= $auto
                    ? 'Inlägg visas offentligt, och vi tar bort inlägg som inte hör hemma här.'
                    : 'Inlägg visas offentligt när vi har godkänt dem.' ?> Skriv inget du inte vill att alla ska
                kunna läsa. Vill du att ett inlägg tas bort, mejla oss. Man kan skriva ett inlägg per dag.</p>
            <button type="submit">Skicka</button>
        </form>
        <script type="module" src="/static/js/altcha-3.5.0-sv.js"></script>
        <script type="module" src="/static/js/altcha-3.5.0.min.js"></script>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/template/template_bot.php'; ?>
