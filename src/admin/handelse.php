<?php
// Create or edit one event, and manage its images.
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/_layout.php';

auth_start_session();
admin_require_login();

$id = (int) ($_GET['id'] ?? 0);
$self = '/admin/handelse.php' . ($id ? '?id=' . $id : '');
$error = null;
$errors = [];

// Moves the uploaded files to the event, one at a time. Returns the number saved.
function ev_handle_uploads(PDO $db, int $id): int {
    $files = $_FILES['images'] ?? null;
    if (!is_array($files) || !is_array($files['name'] ?? null)) {
        admin_flash('error', 'Välj en eller flera bilder att ladda upp.', 'images');
        return 0;
    }
    $saved = 0;
    $failed = 0;
    foreach (array_keys($files['name']) as $i) {
        $name = (string) $files['name'][$i];
        $code = (int) $files['error'][$i];
        if ($code === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $problem = match ($code) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'filen är större än 20 MB',
            UPLOAD_ERR_PARTIAL => 'uppladdningen avbröts',
            default => 'uppladdningen misslyckades (fel ' . $code . ')',
        };
        if ($problem === null && !is_uploaded_file($files['tmp_name'][$i])) {
            $problem = 'uppladdningen misslyckades';
        }
        if ($problem === null && preg_match('/\.(heic|heif)$/i', $name)) {
            $problem = 'HEIC-bilder stöds inte. Spara bilden som JPEG först, eller ladda upp den direkt från iPhonen.';
        }
        try {
            if ($problem !== null) {
                throw new RuntimeException($problem);
            }
            events_add_image($db, $id, $files['tmp_name'][$i]);
            $saved++;
        } catch (RuntimeException $e) {
            admin_flash('error', $name . ': ' . $e->getMessage(), 'images');
            $failed++;
        } catch (Throwable $e) {
            error_log('event upload: ' . $e->getMessage());
            admin_flash('error', $name . ': bilden kunde inte sparas.', 'images');
            $failed++;
        }
    }
    if ($saved > 0) {
        admin_flash('ok', $saved === 1 ? 'Bilden har laddats upp.' : $saved . ' bilder har laddats upp.', 'images');
    } elseif ($failed === 0) {
        admin_flash('error', 'Välj en eller flera bilder att ladda upp.', 'images');
    }
    return $saved;
}

try {
    $db = events_db();
    $event = $id ? events_find($id) : null;
    if ($id && !$event) {
        http_response_code(404);
        admin_page_start('Händelsen finns inte', 'events');
        echo '<div class="card"><p>Händelsen finns inte. <a href="/admin/handelser.php">Till alla händelser</a></p></div>';
        admin_page_end();
        exit;
    }
    $values = $event
        ? ['title' => $event['title'], 'body' => $event['body'], 'event_date' => $event['event_date']]
        : ['title' => '', 'body' => '', 'event_date' => sv_today()];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        $image_id = (int) ($_POST['image'] ?? 0);
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            // PHP drops the whole request when it's over post_max_size.
            $error = 'Bilderna var för stora tillsammans (högst 64 MB per uppladdning). Ladda upp färre åt gången.';
        } elseif (!auth_check_csrf()) {
            $error = 'Sessionen har gått ut. Ladda om sidan och försök igen.';
        } elseif ($action === 'save') {
            [$values, $errors] = events_validate($_POST);
            if (!$errors) {
                $status = (string) ($_POST['status'] ?? 'utkast');
                $was_published = $event && $event['status'] === 'publicerad';
                $id = events_save($db, $event ? $id : null, $values, $status);
                foreach ((array) ($_POST['alt'] ?? []) as $img => $alt) {
                    events_set_alt($db, $id, (int) $img, is_string($alt) ? $alt : '');
                }
                admin_flash('ok', match (true) {
                    $status === 'publicerad' && !$was_published => 'Händelsen är publicerad.',
                    $status !== 'publicerad' && $was_published => 'Händelsen är nu ett utkast och syns inte på sajten.',
                    !$event => 'Utkastet är sparat. Nu kan du lägga till bilder.',
                    default => 'Ändringarna är sparade.',
                });
                header('Location: /admin/handelse.php?id=' . $id, true, 303);
                exit;
            }
        } elseif ($event && $action === 'upload') {
            ev_handle_uploads($db, $id);
        } elseif ($event && $action === 'image_delete') {
            events_delete_image($db, $id, $image_id);
            admin_flash('ok', 'Bilden är borttagen.', 'images');
        } elseif ($event && in_array($action, ['image_up', 'image_down', 'image_first'], true)) {
            events_move_image($db, $id, $image_id, substr($action, 6));
        } elseif ($event && $action === 'delete') {
            events_delete($db, $id);
            admin_flash('ok', 'Händelsen ”' . $event['title'] . '” är raderad.');
            header('Location: /admin/handelser.php', true, 303);
            exit;
        }
        if ($error === null && !$errors) {
            header('Location: ' . $self . ($action === 'upload' ? '#bilder' : ''), true, 303);
            exit;
        }
    }

    $images = $event ? events_images($id) : [];
} catch (Throwable $e) {
    error_log('admin event: ' . $e->getMessage());
    $error = 'Något gick fel med databasen.';
    $event = $event ?? null;
    $values = $values ?? ['title' => '', 'body' => '', 'event_date' => sv_today()];
    $images = [];
}

$published = $event && $event['status'] === 'publicerad';
$preview_url = $event ? events_preview_url($event) : null;

function ev_field_error(array $errors, string $field): string {
    return isset($errors[$field]) ? '<p class="error">' . h($errors[$field]) . '</p>' : '';
}

admin_page_start($event ? $event['title'] : 'Ny händelse', 'events');
?>
    <p class="crumbs"><a href="/admin/handelser.php">← Alla händelser</a></p>
    <?= admin_flash_html() ?>
    <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

    <div class="ev-head">
        <h1><?= $event ? h($event['title']) : 'Ny händelse' ?>
            <?php if ($event): ?><span class="status status-<?= h($event['status']) ?>"><?= h($event['status']) ?></span><?php endif; ?>
        </h1>
        <?php if ($published): ?>
            <a href="<?= h(events_url($event)) ?>" target="_blank" rel="noopener">Visa på sajten ↗</a>
        <?php elseif ($preview_url): ?>
            <a href="<?= h($preview_url) ?>" target="_blank" rel="noopener"
               title="Länken visar utkastet. Du kan skicka den till någon som ska läsa innan du publicerar.">Förhandsvisa ↗</a>
        <?php endif; ?>
    </div>

    <form id="event-form" class="card ev-form" method="post" action="<?= h($self) ?>">
        <input type="hidden" name="csrf" value="<?= h(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="save">

        <div class="ev-form-row">
            <label class="ev-grow">Rubrik
                <input name="title" maxlength="120" required value="<?= h($values['title']) ?>"
                       placeholder="t.ex. Julspelning hos Voith!"<?= isset($errors['title']) ? ' aria-invalid="true"' : '' ?>>
                <?= ev_field_error($errors, 'title') ?>
            </label>
            <label>Datum
                <input type="date" name="event_date" required value="<?= h($values['event_date']) ?>">
                <?= ev_field_error($errors, 'event_date') ?>
            </label>
        </div>
        <label>Text
            <textarea name="body" rows="12" maxlength="20000"><?= h($values['body']) ?></textarea>
            <?= ev_field_error($errors, 'body') ?>
        </label>
        <p class="hint">En tom rad ger nytt stycke. Webbadresser som börjar med https:// blir länkar.
            Början av texten används som beskrivning när händelsen delas.</p>

        <div class="ev-buttons">
            <?php if ($published): ?>
                <button class="primary-btn" type="submit" name="status" value="publicerad">Spara ändringar</button>
                <button class="link-btn" type="submit" name="status" value="utkast">Gör till utkast</button>
            <?php else: ?>
                <button class="primary-btn" type="submit" name="status" value="publicerad">Publicera</button>
                <button class="link-btn" type="submit" name="status" value="utkast">Spara utkast</button>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($event): ?>
    <section class="card ev-images-card" id="bilder">
        <h2>Bilder <span class="count"><?= count($images) ?> av <?= EVENTS_MAX_IMAGES ?></span></h2>
        <?= admin_flash_html('images') ?>
        <p class="hint">Den första bilden är omslag: den visas överst och när händelsen delas på Facebook
            (beskuren till 1200×630). Bildtexterna läses upp för den som inte ser bilden och sparas med knapparna ovan.</p>

        <?php if ($images): ?>
        <ol class="ev-images">
            <?php foreach ($images as $i => $img): ?>
            <li>
                <a href="<?= h(events_image_url($img)) ?>" target="_blank" rel="noopener">
                    <img src="<?= h(events_image_url($img, 'thumb')) ?>" alt="" loading="lazy">
                </a>
                <div class="ev-image-side">
                    <?php if ($i === 0): ?><span class="cover-label">Omslag</span><?php endif; ?>
                    <label>Bildtext
                        <input name="alt[<?= (int) $img['id'] ?>]" form="event-form" maxlength="200"
                               value="<?= h($img['alt'] ?? '') ?>" placeholder="<?= h($event['title']) ?>">
                    </label>
                    <div class="msg-actions">
                        <?php if ($i > 0): ?>
                            <?= admin_post_button($self . '#bilder', 'image_up', ['image' => $img['id']], '↑ Flytta upp') ?>
                            <?= admin_post_button($self . '#bilder', 'image_first', ['image' => $img['id']], 'Gör till omslag') ?>
                        <?php endif; ?>
                        <?php if ($i < count($images) - 1): ?>
                            <?= admin_post_button($self . '#bilder', 'image_down', ['image' => $img['id']], '↓ Flytta ner') ?>
                        <?php endif; ?>
                        <span class="spacer"></span>
                        <?= admin_post_button($self . '#bilder', 'image_delete', ['image' => $img['id']], 'Ta bort', 'danger', 'Ta bort bilden?') ?>
                    </div>
                </div>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>

        <?php if (count($images) < EVENTS_MAX_IMAGES): ?>
        <form class="ev-upload" method="post" action="<?= h($self) ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= h(auth_csrf_token()) ?>">
            <input type="hidden" name="action" value="upload">
            <input type="file" name="images[]" multiple required accept="image/jpeg,image/png,image/webp">
            <button class="primary-btn" type="submit">Ladda upp</button>
        </form>
        <p class="hint">JPEG, PNG eller WebP, högst 20 MB per bild och 64 MB per uppladdning. Bilderna skalas ner
            och platsinformation (EXIF/GPS) tas bort. Laddar du upp direkt från iPhonen blir bilderna JPEG automatiskt.</p>
        <?php endif; ?>
    </section>

    <form class="card ev-danger" method="post" action="<?= h($self) ?>"
          onsubmit="return confirm('Radera händelsen och alla dess bilder permanent?')">
        <input type="hidden" name="csrf" value="<?= h(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="delete">
        <div>
            <div class="setting-title">Radera händelsen</div>
            <div class="setting-help">Händelsen och bilderna tas bort permanent. Vill du bara dölja den, gör den till ett utkast.</div>
        </div>
        <button class="danger-btn" type="submit">Radera</button>
    </form>
    <?php else: ?>
        <p class="note">Spara händelsen först, som utkast eller publicerad, så kan du lägga till bilder.</p>
    <?php endif; ?>
<?php admin_page_end();
