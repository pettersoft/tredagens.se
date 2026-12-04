<?php
// Guestbook: anonymous-friendly posts that are shown only after an admin has
// approved them. One post per client (hashed IP) and calendar day.

require_once __DIR__ . '/antispam.php';
require_once __DIR__ . '/stats.php';

const GUESTBOOK_FORM = 'guestbook';
const GUESTBOOK_STATUSES = ['väntar', 'godkänd', 'avvisad'];
const GUESTBOOK_FIELDS = ['name', 'website', 'message'];
const GUESTBOOK_HONEYPOT = 'hp_field';
const GUESTBOOK_GLOBAL_DAILY_LIMIT = 30;
const GUESTBOOK_PER_PAGE = 10;

function guestbook_db(): PDO {
    static $db = null;
    return $db ??= antispam_open_db(getenv('GUESTBOOK_DB_PATH') ?: '/var/www/data/guestbook.db', "
        CREATE TABLE IF NOT EXISTS guestbook_entries (
            id         INTEGER PRIMARY KEY,
            created_at INTEGER NOT NULL,
            name       TEXT,
            website    TEXT,
            message    TEXT    NOT NULL,
            status     TEXT    NOT NULL DEFAULT 'väntar',
            flags      TEXT,
            client     TEXT    NOT NULL
        );
        CREATE INDEX IF NOT EXISTS guestbook_entries_status ON guestbook_entries(status, created_at);
        CREATE TABLE IF NOT EXISTS guestbook_events (
            ts     INTEGER NOT NULL,
            day    TEXT    NOT NULL,
            client TEXT    NOT NULL,
            kind   TEXT    NOT NULL
        );
        CREATE INDEX IF NOT EXISTS guestbook_events_day ON guestbook_events(day, client);
        CREATE TABLE IF NOT EXISTS guestbook_settings (
            key   TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
    ");
}

// Auto-approve: posts that pass every check and get no spam flags are
// published at once. Flagged posts still wait for review. Off by default;
// toggled from /admin/gastbok.php.
function guestbook_auto_approve(?PDO $db = null): bool {
    $q = ($db ?? guestbook_db())->prepare("SELECT value FROM guestbook_settings WHERE key = 'auto_approve'");
    $q->execute();
    return $q->fetchColumn() === '1';
}

function guestbook_set_auto_approve(PDO $db, bool $on): void {
    $db->prepare("INSERT INTO guestbook_settings (key, value) VALUES ('auto_approve', ?)
                  ON CONFLICT(key) DO UPDATE SET value = excluded.value")->execute([$on ? '1' : '0']);
}

function guestbook_form_token(): string {
    return antispam_token(GUESTBOOK_FORM);
}

// Returns a normalized http(s) URL, or null if the value isn't one.
function guestbook_normalize_url(string $url): ?string {
    if ($url === '') {
        return null;
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $url)) {
        $url = 'https://' . $url;
    }
    if (strlen($url) > 200 || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $parts = parse_url($url);
    $scheme = strtolower($parts['scheme'] ?? '');
    $host = $parts['host'] ?? '';
    if (!in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || !str_contains($host, '.')) {
        return null;
    }
    return $url;
}

// Returns [cleaned values, errors keyed by field].
function guestbook_validate(array $input): array {
    $v = [];
    foreach (GUESTBOOK_FIELDS as $field) {
        $v[$field] = antispam_clean($input[$field] ?? '', $field === 'message');
    }
    $errors = [];

    if (mb_strlen($v['name']) > 50) {
        $errors['name'] = 'Namnet får vara högst 50 tecken.';
    }

    if ($v['website'] !== '') {
        $url = guestbook_normalize_url($v['website']);
        if ($url === null) {
            $errors['website'] = 'Adressen ser inte rätt ut, t.ex. https://example.se.';
        } else {
            $v['website'] = $url;
        }
    }

    // Collapse runs of blank lines so a post can't take up the whole page.
    $v['message'] = preg_replace("/\n{3,}/", "\n\n", $v['message']);
    if (mb_strlen($v['message']) < 3) {
        $errors['message'] = 'Skriv något i gästboken.';
    } elseif (mb_strlen($v['message']) > 1000) {
        $errors['message'] = 'Inlägget får vara högst 1000 tecken.';
    }

    return [$v, $errors];
}

function guestbook_log_event(PDO $db, string $client, string $kind): void {
    $db->prepare('INSERT INTO guestbook_events (ts, day, client, kind) VALUES (?, ?, ?, ?)')
        ->execute([time(), stats_today(), $client, $kind]);
}

function guestbook_posted_today(PDO $db, string $client): bool {
    $q = $db->prepare("SELECT COUNT(*) FROM guestbook_events WHERE kind = 'saved' AND day = ? AND client = ?");
    $q->execute([stats_today(), $client]);
    return (int) $q->fetchColumn() > 0;
}

function guestbook_over_global_limit(PDO $db): bool {
    $q = $db->prepare("SELECT COUNT(*) FROM guestbook_events WHERE kind = 'saved' AND day = ?");
    $q->execute([stats_today()]);
    return (int) $q->fetchColumn() >= GUESTBOOK_GLOBAL_DAILY_LIMIT;
}

// Handles a POST from the guestbook form. Same return shape as contact_handle(),
// plus 'published' => true when the post was auto-approved.
function guestbook_handle(array $post): array {
    $values = array_fill_keys(GUESTBOOK_FIELDS, '');
    foreach (GUESTBOOK_FIELDS as $f) {
        if (is_string($post[$f] ?? null)) {
            $values[$f] = mb_substr($post[$f], 0, 1500);
        }
    }
    $fail = fn(array $errors) => ['ok' => false, 'values' => $values, 'errors' => $errors];

    if (!antispam_configured()) {
        return $fail(['form' => 'Gästboken tar inte emot inlägg just nu. Försök igen senare.']);
    }

    try {
        $db = guestbook_db();
        $client = antispam_client(GUESTBOOK_FORM);

        if (trim((string) ($post[GUESTBOOK_HONEYPOT] ?? '')) !== '') {
            guestbook_log_event($db, $client, 'blocked:honeypot');
            return ['ok' => true];
        }

        $age = antispam_token_age(GUESTBOOK_FORM, (string) ($post['token'] ?? ''));
        if ($age === null) {
            guestbook_log_event($db, $client, 'blocked:token');
            return $fail(['form' => 'Formuläret hann bli för gammalt. Försök igen.']);
        }
        if ($age < ANTISPAM_MIN_SECONDS) {
            guestbook_log_event($db, $client, 'blocked:fast');
            return $fail(['form' => 'Det gick lite för snabbt. Vänta ett par sekunder och skicka igen.']);
        }

        [$clean, $errors] = guestbook_validate($post);
        if ($errors) {
            return $fail($errors);
        }

        if (guestbook_posted_today($db, $client)) {
            guestbook_log_event($db, $client, 'blocked:daily');
            return $fail(['form' => 'Du har redan skrivit i gästboken idag. Välkommen tillbaka imorgon!']);
        }
        if (guestbook_over_global_limit($db)) {
            guestbook_log_event($db, $client, 'blocked:rate');
            return $fail(['form' => 'Gästboken har fått väldigt många inlägg idag. Försök igen imorgon.']);
        }

        $signature = altcha_verify((string) ($post['altcha'] ?? ''));
        if ($signature === null) {
            guestbook_log_event($db, $client, 'blocked:captcha');
            return $fail(['captcha' => 'Bekräfta att du inte är en robot.']);
        }

        $db->beginTransaction();
        if (!antispam_claim_altcha($db, $signature)) {
            $db->rollBack();
            guestbook_log_event($db, $client, 'blocked:replay');
            return $fail(['captcha' => 'Bekräfta att du inte är en robot.']);
        }
        // Re-check inside the transaction so two parallel posts can't both pass.
        if (guestbook_posted_today($db, $client)) {
            $db->rollBack();
            return $fail(['form' => 'Du har redan skrivit i gästboken idag. Välkommen tillbaka imorgon!']);
        }

        $flags = antispam_text_flags($clean['name'] . ' ' . $clean['message'], $clean['message'], $age);
        $dup = $db->prepare('SELECT COUNT(*) FROM guestbook_entries WHERE message = ?');
        $dup->execute([$clean['message']]);
        if ((int) $dup->fetchColumn() > 0) {
            $flags[] = 'samma text som tidigare';
        }

        $published = !$flags && guestbook_auto_approve($db);
        $db->prepare('INSERT INTO guestbook_entries (created_at, name, website, message, status, flags, client)
                      VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                time(),
                $clean['name'] !== '' ? $clean['name'] : null,
                $clean['website'] !== '' ? $clean['website'] : null,
                $clean['message'],
                $published ? 'godkänd' : 'väntar',
                $flags ? implode(', ', $flags) : null,
                $client,
            ]);
        guestbook_log_event($db, $client, 'saved');
        $db->commit();
        return ['ok' => true, 'published' => $published];
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('guestbook_handle: ' . $e->getMessage());
        return $fail(['form' => 'Något gick fel när inlägget skulle sparas. Försök igen senare.']);
    }
}

// Approved posts for the public page, newest first. Returns [entries, total].
function guestbook_approved(int $page): array {
    $db = guestbook_db();
    $total = (int) $db->query("SELECT COUNT(*) FROM guestbook_entries WHERE status = 'godkänd'")->fetchColumn();
    $q = $db->prepare("SELECT id, created_at, name, website, message FROM guestbook_entries
                       WHERE status = 'godkänd' ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?");
    $q->bindValue(1, GUESTBOOK_PER_PAGE, PDO::PARAM_INT);
    $q->bindValue(2, max(0, $page - 1) * GUESTBOOK_PER_PAGE, PDO::PARAM_INT);
    $q->execute();
    return [$q->fetchAll(), $total];
}

// Retention: rejected posts after 30 days, events after 30 days.
function guestbook_cleanup(PDO $db): void {
    $cutoff = time() - 30 * 86400;
    $db->prepare("DELETE FROM guestbook_entries WHERE status = 'avvisad' AND created_at < ?")->execute([$cutoff]);
    $db->prepare('DELETE FROM guestbook_events WHERE ts < ?')->execute([$cutoff]);
}

function guestbook_pending_count(): int {
    try {
        return (int) guestbook_db()->query("SELECT COUNT(*) FROM guestbook_entries WHERE status = 'väntar'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function guestbook_date(int $ts): string {
    static $months = ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli',
                      'augusti', 'september', 'oktober', 'november', 'december'];
    $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(STATS_TZ));
    return $dt->format('j') . ' ' . $months[(int) $dt->format('n') - 1] . ' ' . $dt->format('Y');
}
