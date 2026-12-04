<?php
// Händelser: news posts with a title, text and images, written in /admin/.
//
// Every event has a canonical URL /handelser/{id}-{slug}. The id decides which
// event is shown; an outdated slug redirects to the current one. Images are
// re-encoded with GD into three JPEGs (large, thumbnail, 1200x630 share image),
// which drops all EXIF data including GPS position.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/site.php';

const EVENTS_STATUSES = ['utkast', 'publicerad'];
const EVENTS_MAX_IMAGES = 10;
const EVENTS_MAX_PIXELS = 32_000_000;
const EVENTS_MIN_SIDE = 200;
const EVENTS_WORK = 2400;  // intermediate copy that rotation and crops work on
const EVENTS_LARGE = 1600;
const EVENTS_THUMB = 600;
const EVENTS_OG_W = 1200;
const EVENTS_OG_H = 630;
const EVENTS_JPEG_QUALITY = 82;
const EVENTS_ARCHIVE_PATH = '/handelser/arkiv';

function events_db(): PDO {
    static $db = null;
    return $db ??= db_open(getenv('EVENTS_DB_PATH') ?: '/var/www/data/events.db', "
        CREATE TABLE IF NOT EXISTS events (
            id           INTEGER PRIMARY KEY,
            title        TEXT    NOT NULL,
            slug         TEXT    NOT NULL,
            body         TEXT    NOT NULL DEFAULT '',
            event_date   TEXT    NOT NULL,
            status       TEXT    NOT NULL DEFAULT 'utkast',
            created_at   INTEGER NOT NULL,
            updated_at   INTEGER NOT NULL,
            published_at INTEGER
        );
        CREATE INDEX IF NOT EXISTS events_listing ON events(status, event_date, id);
        CREATE TABLE IF NOT EXISTS event_images (
            id           INTEGER PRIMARY KEY,
            event_id     INTEGER NOT NULL,
            file         TEXT    NOT NULL UNIQUE,
            width        INTEGER NOT NULL,
            height       INTEGER NOT NULL,
            thumb_width  INTEGER NOT NULL,
            thumb_height INTEGER NOT NULL,
            position     INTEGER NOT NULL,
            alt          TEXT,
            created_at   INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS event_images_event ON event_images(event_id, position);
    ");
}

function events_upload_dir(): string {
    return getenv('EVENTS_UPLOAD_DIR') ?: '/var/www/data/uploads/handelser';
}

// ---------- URLs and formatting ----------

function events_slug(string $title): string {
    $s = mb_strtolower($title);
    $s = strtr($s, [
        'å' => 'a', 'ä' => 'a', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'æ' => 'ae',
        'ö' => 'o', 'ø' => 'o', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ü' => 'u', 'ú' => 'u', 'ù' => 'u', 'í' => 'i', 'ì' => 'i', 'ï' => 'i',
        'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', '&' => ' och ',
    ]);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    if (strlen($s) > 60) {
        $s = rtrim(substr($s, 0, 60), '-');
        $cut = strrpos($s, '-');
        $s = $cut > 30 ? substr($s, 0, $cut) : $s;
    }
    return $s;
}

function events_url(array $event): string {
    return '/handelser/' . (int) $event['id'] . ($event['slug'] !== '' ? '-' . $event['slug'] : '');
}

// $variant: 'large', 'thumb' or 'og'.
function events_image_url(array $image, string $variant = 'large'): string {
    $suffix = ['large' => '', 'thumb' => '-600', 'og' => '-og'][$variant];
    return '/uploads/handelser/' . $image['file'] . $suffix . '.jpg';
}

// A secret link that shows a draft, so it can be checked (or shown to someone)
// before it's published. Null when CONTACT_SECRET isn't set.
function events_preview_token(int $id): ?string {
    $secret = getenv('CONTACT_SECRET') ?: '';
    return strlen($secret) >= 32 ? substr(hash_hmac('sha256', 'event-preview-' . $id, $secret), 0, 32) : null;
}

function events_check_preview(int $id, string $token): bool {
    $expected = events_preview_token($id);
    return $expected !== null && $token !== '' && hash_equals($expected, $token);
}

function events_preview_url(array $event): ?string {
    $token = events_preview_token((int) $event['id']);
    return $token === null ? null : events_url($event) . '?forhandsvisa=' . $token;
}

// Plain text to HTML: blank line = new paragraph, newline = <br>, and
// http(s) addresses become links. Everything else is escaped.
function events_render_body(string $body): string {
    $html = '';
    foreach (preg_split("/\n\s*\n/", trim($body)) as $para) {
        if (trim($para) === '') {
            continue;
        }
        $lines = array_map('events_autolink', explode("\n", trim($para)));
        $html .= '<p>' . implode("<br>\n", $lines) . "</p>\n";
    }
    return $html;
}

function events_autolink(string $text): string {
    $out = '';
    $pos = 0;
    preg_match_all('~\bhttps?://[^\s<>"]+~i', $text, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[0] as [$url, $offset]) {
        // Punctuation right after an address belongs to the sentence.
        $url = rtrim($url, '.,!?:;)\'"');
        $out .= htmlspecialchars(substr($text, $pos, $offset - $pos));
        $out .= '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '">' . htmlspecialchars($url) . '</a>';
        $pos = $offset + strlen($url);
    }
    return $out . htmlspecialchars(substr($text, $pos));
}

// The start of the text for meta descriptions, cut at a word boundary.
function events_excerpt(string $text, int $max = 160): string {
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text) <= $max) {
        return $text;
    }
    $cut = mb_substr($text, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $max * 0.6) {
        $cut = mb_substr($cut, 0, $space);
    }
    return rtrim($cut, " ,.;:!?–-") . '…';
}

// ---------- Reading ----------

function events_find(int $id): ?array {
    $q = events_db()->prepare('SELECT * FROM events WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function events_latest(): ?array {
    return events_db()->query("SELECT * FROM events WHERE status = 'publicerad'
                               ORDER BY event_date DESC, id DESC LIMIT 1")->fetch() ?: null;
}

// Published neighbours by date: [older, newer], either may be null.
function events_neighbors(array $event): array {
    $db = events_db();
    $older = $db->prepare("SELECT id, slug, title FROM events WHERE status = 'publicerad'
                           AND (event_date, id) < (?, ?) ORDER BY event_date DESC, id DESC LIMIT 1");
    $older->execute([$event['event_date'], $event['id']]);
    $newer = $db->prepare("SELECT id, slug, title FROM events WHERE status = 'publicerad'
                           AND (event_date, id) > (?, ?) ORDER BY event_date ASC, id ASC LIMIT 1");
    $newer->execute([$event['event_date'], $event['id']]);
    return [$older->fetch() ?: null, $newer->fetch() ?: null];
}

function events_images(int $event_id): array {
    $q = events_db()->prepare('SELECT * FROM event_images WHERE event_id = ? ORDER BY position, id');
    $q->execute([$event_id]);
    return $q->fetchAll();
}

// Events with their cover image (or null columns), newest first.
// $published_only = false lists drafts too, for the admin.
function events_list(bool $published_only = true): array {
    $where = $published_only ? "WHERE e.status = 'publicerad'" : '';
    return events_db()->query("
        SELECT e.*, i.file, i.thumb_width, i.thumb_height, i.alt,
               (SELECT COUNT(*) FROM event_images WHERE event_id = e.id) AS image_count
        FROM events e
        LEFT JOIN event_images i ON i.id = (SELECT id FROM event_images WHERE event_id = e.id ORDER BY position, id LIMIT 1)
        $where
        ORDER BY e.event_date DESC, e.id DESC
    ")->fetchAll();
}

// ---------- Writing ----------

// Returns [cleaned values, errors keyed by field].
function events_validate(array $input): array {
    $v = [
        'title' => text_clean($input['title'] ?? ''),
        'body' => preg_replace("/\n{3,}/", "\n\n", text_clean($input['body'] ?? '', true)),
        'event_date' => trim((string) ($input['event_date'] ?? '')),
    ];
    $errors = [];
    if ($v['title'] === '') {
        $errors['title'] = 'Skriv en rubrik.';
    } elseif (mb_strlen($v['title']) > 120) {
        $errors['title'] = 'Rubriken får vara högst 120 tecken.';
    }
    if (mb_strlen($v['body']) > 20000) {
        $errors['body'] = 'Texten får vara högst 20 000 tecken.';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v['event_date']);
    if (!$d || $d->format('Y-m-d') !== $v['event_date']) {
        $errors['event_date'] = 'Ange ett datum.';
    }
    return [$v, $errors];
}

// Creates ($id null) or updates an event. Returns the id.
function events_save(PDO $db, ?int $id, array $v, string $status): int {
    $status = in_array($status, EVENTS_STATUSES, true) ? $status : 'utkast';
    $now = time();
    $published_at = $status === 'publicerad' ? $now : null;
    if ($id === null) {
        $db->prepare('INSERT INTO events (title, slug, body, event_date, status, created_at, updated_at, published_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$v['title'], events_slug($v['title']), $v['body'], $v['event_date'], $status, $now, $now, $published_at]);
        return (int) $db->lastInsertId();
    }
    // published_at keeps the first publication time.
    $db->prepare('UPDATE events SET title = ?, slug = ?, body = ?, event_date = ?, status = ?, updated_at = ?,
                  published_at = COALESCE(published_at, ?) WHERE id = ?')
        ->execute([$v['title'], events_slug($v['title']), $v['body'], $v['event_date'], $status, $now, $published_at, $id]);
    return $id;
}

function events_set_alt(PDO $db, int $event_id, int $image_id, string $alt): void {
    $alt = text_clean($alt);
    $db->prepare('UPDATE event_images SET alt = ? WHERE id = ? AND event_id = ?')
        ->execute([$alt !== '' ? mb_substr($alt, 0, 200) : null, $image_id, $event_id]);
}

function events_delete(PDO $db, int $id): void {
    foreach (events_images($id) as $image) {
        events_unlink_files($image['file']);
    }
    $db->prepare('DELETE FROM event_images WHERE event_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM events WHERE id = ?')->execute([$id]);
}

// ---------- Images ----------

// Re-encodes an uploaded image and attaches it to an event, last in order.
// Throws RuntimeException with a message for the admin.
function events_add_image(PDO $db, int $event_id, string $path): void {
    $q = $db->prepare('SELECT COUNT(*), COALESCE(MAX(position), -1) FROM event_images WHERE event_id = ?');
    $q->execute([$event_id]);
    [$count, $last] = array_map('intval', $q->fetch(PDO::FETCH_NUM));
    if ($count >= EVENTS_MAX_IMAGES) {
        throw new RuntimeException('En händelse kan ha högst ' . EVENTS_MAX_IMAGES . ' bilder.');
    }
    $name = bin2hex(random_bytes(8));
    $dims = events_process_image($path, events_upload_dir(), $name);
    try {
        $db->prepare('INSERT INTO event_images (event_id, file, width, height, thumb_width, thumb_height, position, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$event_id, $name, $dims['width'], $dims['height'], $dims['thumb_width'], $dims['thumb_height'], $last + 1, time()]);
    } catch (Throwable $e) {
        events_unlink_files($name);
        throw $e;
    }
    events_touch($db, $event_id);
}

function events_delete_image(PDO $db, int $event_id, int $image_id): void {
    $q = $db->prepare('SELECT file FROM event_images WHERE id = ? AND event_id = ?');
    $q->execute([$image_id, $event_id]);
    $file = $q->fetchColumn();
    if ($file === false) {
        return;
    }
    $db->prepare('DELETE FROM event_images WHERE id = ?')->execute([$image_id]);
    events_unlink_files($file);
    events_renumber($db, $event_id, array_column(events_images($event_id), 'id'));
}

// $how: 'up', 'down' or 'first' (makes it the cover).
function events_move_image(PDO $db, int $event_id, int $image_id, string $how): void {
    $ids = array_map('intval', array_column(events_images($event_id), 'id'));
    $i = array_search($image_id, $ids, true);
    if ($i === false) {
        return;
    }
    $j = match ($how) { 'up' => $i - 1, 'down' => $i + 1, default => 0 };
    if ($j < 0 || $j >= count($ids) || $j === $i) {
        return;
    }
    array_splice($ids, $i, 1);
    array_splice($ids, $j, 0, [$image_id]);
    events_renumber($db, $event_id, $ids);
}

function events_renumber(PDO $db, int $event_id, array $ids): void {
    $q = $db->prepare('UPDATE event_images SET position = ? WHERE id = ? AND event_id = ?');
    foreach (array_values($ids) as $pos => $id) {
        $q->execute([$pos, $id, $event_id]);
    }
    events_touch($db, $event_id);
}

function events_touch(PDO $db, int $event_id): void {
    $db->prepare('UPDATE events SET updated_at = ? WHERE id = ?')->execute([time(), $event_id]);
}

function events_unlink_files(string $name): void {
    if (!preg_match('/^[0-9a-f]{16}$/', $name)) {
        return;
    }
    foreach (['', '-600', '-og'] as $suffix) {
        @unlink(events_upload_dir() . '/' . $name . $suffix . '.jpg');
    }
}

// Writes {name}.jpg (max 1600 px), {name}-600.jpg and {name}-og.jpg
// (1200x630, cropped) to $dir. Returns the sizes of the first two.
function events_process_image(string $src, string $dir, string $name): array {
    $info = @getimagesize($src);
    $types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    if (!$info || !in_array($info[2], $types, true)) {
        throw new RuntimeException('Filen är inte en JPEG-, PNG- eller WebP-bild.');
    }
    [$w, $h] = $info;
    if ($w * $h > EVENTS_MAX_PIXELS) {
        throw new RuntimeException(sprintf('Bilden är för stor (%d megapixel, högst %d).',
            round($w * $h / 1e6), EVENTS_MAX_PIXELS / 1_000_000));
    }
    if ($w < EVENTS_MIN_SIDE || $h < EVENTS_MIN_SIDE) {
        throw new RuntimeException('Bilden är för liten (minst ' . EVENTS_MIN_SIDE . ' pixlar på varje led).');
    }
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Bildmappen kunde inte skapas.');
    }

    // A decoded photo takes about 4 bytes per pixel; raise the limit for this
    // request only.
    @ini_set('memory_limit', '256M');
    $img = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
        IMAGETYPE_PNG => @imagecreatefrompng($src),
        IMAGETYPE_WEBP => @imagecreatefromwebp($src),
    };
    if (!$img) {
        throw new RuntimeException('Bilden gick inte att läsa.');
    }
    $orientation = 1;
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src);
        $orientation = (int) ($exif['Orientation'] ?? 1);
    }

    // Shrink first so rotating and cropping work on a small copy.
    $work = events_resize($img, EVENTS_WORK);
    imagedestroy($img);
    $work = events_orient($work, $orientation);

    $written = [];
    try {
        $large = events_resize($work, EVENTS_LARGE);
        $thumb = events_resize($work, EVENTS_THUMB);
        $og = events_crop($work, EVENTS_OG_W, EVENTS_OG_H);
        $dims = [
            'width' => imagesx($large), 'height' => imagesy($large),
            'thumb_width' => imagesx($thumb), 'thumb_height' => imagesy($thumb),
        ];
        foreach (['' => $large, '-600' => $thumb, '-og' => $og] as $suffix => $out) {
            $file = $dir . '/' . $name . $suffix . '.jpg';
            imageinterlace($out, true);
            if (!imagejpeg($out, $file, EVENTS_JPEG_QUALITY)) {
                throw new RuntimeException('Bilden kunde inte sparas.');
            }
            $written[] = $file;
            imagedestroy($out);
        }
        imagedestroy($work);
        return $dims;
    } catch (Throwable $e) {
        foreach ($written as $file) {
            @unlink($file);
        }
        throw $e;
    }
}

// A copy with the long side at most $max px (never enlarged), on white so
// transparent PNGs don't turn black.
function events_resize(GdImage $src, int $max): GdImage {
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $dst;
}

// Crops to the target aspect ratio and scales to exactly $tw x $th. Portrait
// photos keep more of the top, where faces usually are.
function events_crop(GdImage $src, int $tw, int $th): GdImage {
    $w = imagesx($src);
    $h = imagesy($src);
    $ratio = $tw / $th;
    if ($w / $h > $ratio) {
        $cw = (int) round($h * $ratio);
        $ch = $h;
        $x = intdiv($w - $cw, 2);
        $y = 0;
    } else {
        $cw = $w;
        $ch = (int) round($w / $ratio);
        $x = 0;
        $y = (int) round(($h - $ch) * 0.35);
    }
    $dst = imagecreatetruecolor($tw, $th);
    imagecopyresampled($dst, $src, 0, 0, $x, $y, $tw, $th, $cw, $ch);
    return $dst;
}

// Applies the EXIF orientation, since the saved JPEG has no EXIF data.
function events_orient(GdImage $img, int $orientation): GdImage {
    if (in_array($orientation, [2, 4, 5, 7], true)) {
        imageflip($img, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
    }
    $angle = match ($orientation) { 3 => 180, 5, 8 => 90, 6, 7 => 270, default => 0 };
    if ($angle === 0) {
        return $img;
    }
    $rotated = imagerotate($img, $angle, 0);
    imagedestroy($img);
    return $rotated;
}
