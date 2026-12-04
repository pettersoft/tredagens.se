<?php
require_once __DIR__ . '/lib/contact.php';
require_once __DIR__ . '/lib/form.php';
require_once __DIR__ . '/lib/site.php';

$form = ['values' => array_fill_keys(CONTACT_FIELDS, ''), 'errors' => []];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $result = contact_handle($_POST);
    if ($result['ok']) {
        header('Location: /boka.php?skickat=1#kontakt', true, 303);
        exit;
    }
    $form = $result;
}
$sent = isset($_GET['skickat']) && !$form['errors'];

$current_page = 'boka';
$page_title = 'Boka Tre Dagens | Trubadur & coverband i Hudiksvall';
$meta_description = 'Boka Tre Dagens till fest, kräftskiva, krog eller företagsevent i Hudiksvall och Enånger. Kontakta oss för pris och lediga datum.';
$canonical_path = '/boka.php';
require_once __DIR__ . '/template/template_top.php';
?>
<section class="page bg3">
    <header>
        <div class="header-wrapper">
            <img src="/static/img/logo_white.png" alt="Tre Dagens logga">
            <?php require __DIR__ . '/template/nav.php'; ?>
        </div>
    </header>

    <div class="content">
        <h1>Kontakta oss</h1>
        <p>För bokningar och förfrågningar, vänligen kontakta oss via e-post på <a
                href="mailto:<?= SITE_EMAIL ?>"><?= SITE_EMAIL ?></a>
            eller ring oss på <a href="tel:<?= SITE_PHONE ?>"><?= SITE_PHONE_DISPLAY ?></a>. Vi ser fram emot att höra från dig och göra
            ditt evenemang oförglömligt!</p>

        <h2 id="kontakt">Skicka ett meddelande</h2>
        <?php if ($sent): ?>
            <p class="form-success" role="status">Tack för ditt meddelande! Vi hör av oss så snart vi kan.</p>
        <?php else: ?>
        <form class="contact-form" method="post" action="/boka.php#kontakt">
            <?= form_error_summary($form) ?>

            <?= form_antispam_fields(contact_form_token(), 'website') ?>

            <div class="form-row">
                <div class="form-field">
                    <label for="name">Namn</label>
                    <input id="name" name="name" type="text" maxlength="100" autocomplete="name" required
                           value="<?= form_value($form, 'name') ?>"<?= form_attrs($form, 'name') ?>>
                    <?= form_error($form, 'name') ?>
                </div>
                <div class="form-field">
                    <label for="phone">Telefon</label>
                    <input id="phone" name="phone" type="tel" maxlength="30" autocomplete="tel" required
                           value="<?= form_value($form, 'phone') ?>"<?= form_attrs($form, 'phone') ?>>
                    <?= form_error($form, 'phone') ?>
                </div>
            </div>
            <div class="form-row">
                <div class="form-field">
                    <label for="email">E-post <span class="optional">(frivilligt)</span></label>
                    <input id="email" name="email" type="email" maxlength="254" autocomplete="email"
                           value="<?= form_value($form, 'email') ?>"<?= form_attrs($form, 'email') ?>>
                    <?= form_error($form, 'email') ?>
                </div>
                <div class="form-field">
                    <label for="company">Företag <span class="optional">(frivilligt)</span></label>
                    <input id="company" name="company" type="text" maxlength="100" autocomplete="organization"
                           value="<?= form_value($form, 'company') ?>"<?= form_attrs($form, 'company') ?>>
                    <?= form_error($form, 'company') ?>
                </div>
            </div>
            <div class="form-field">
                <label for="message">Meddelande</label>
                <textarea id="message" name="message" rows="6" maxlength="3000" required
                          placeholder="Datum, plats, typ av tillställning, ungefär hur många gäster…"<?= form_attrs($form, 'message') ?>><?= form_value($form, 'message') ?></textarea>
                <?= form_error($form, 'message') ?>
            </div>

            <?= form_altcha($form) ?>

            <p class="form-privacy">Vi sparar uppgifterna du skickar för att kunna svara dig, och raderar dem senast efter
                ett år. De delas inte med någon annan.</p>
            <button type="submit">Skicka</button>
        </form>
        <?= form_altcha_scripts() ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/template/template_bot.php'; ?>
