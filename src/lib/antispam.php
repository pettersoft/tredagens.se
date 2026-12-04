<?php
// Bot protection shared by the public forms (contact form, guestbook).
//
// Layers, cheapest first: honeypot field, signed form token (CSRF + minimum
// fill time), rate limits (per form), ALTCHA proof-of-work. Every key is
// derived from CONTACT_SECRET per form, so a token or client hash from one
// form means nothing to another.

require_once __DIR__ . '/altcha.php';

const ANTISPAM_MIN_SECONDS = 3;
const ANTISPAM_SUSPICIOUS_SECONDS = 8;
const ANTISPAM_TOKEN_TTL = 2 * 3600;

function antispam_configured(): bool {
    return strlen(getenv('CONTACT_SECRET') ?: '') >= 32;
}

function antispam_key(string $form): string {
    return hash_hmac('sha256', $form . '-form', getenv('CONTACT_SECRET') ?: '');
}

// Identifies a client for rate limiting without storing the IP address.
function antispam_client(string $form): string {
    return substr(hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', antispam_key($form)), 0, 16);
}

function antispam_token(string $form): string {
    $ts = (string) time();
    return $ts . '.' . hash_hmac('sha256', $ts, antispam_key($form));
}

// Seconds since the form was rendered, or null if the token is invalid.
function antispam_token_age(string $form, string $token): ?int {
    if (!preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $token, $m)) {
        return null;
    }
    if (!hash_equals(hash_hmac('sha256', $m[1], antispam_key($form)), $m[2])) {
        return null;
    }
    $age = time() - (int) $m[1];
    return ($age < 0 || $age > ANTISPAM_TOKEN_TTL) ? null : $age;
}

// Opens a SQLite database in the data volume and creates its tables.
function antispam_open_db(string $path, string $schema): PDO {
    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout = 2000');
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('PRAGMA synchronous = NORMAL');
    $db->exec($schema . '
        CREATE TABLE IF NOT EXISTS altcha_used (
            signature TEXT PRIMARY KEY,
            expires   INTEGER NOT NULL
        );
    ');
    return $db;
}

// Records a solved ALTCHA challenge; false if it was already used. Call inside
// the transaction that stores the submission.
function antispam_claim_altcha(PDO $db, string $signature): bool {
    $db->prepare('DELETE FROM altcha_used WHERE expires < ?')->execute([time()]);
    $used = $db->prepare('INSERT OR IGNORE INTO altcha_used (signature, expires) VALUES (?, ?)');
    $used->execute([$signature, time() + ALTCHA_TTL]);
    return $used->rowCount() === 1;
}

// Normalizes user input: strips control characters and, for single-line
// fields, collapses whitespace.
function antispam_clean(mixed $value, bool $multiline = false): string {
    $value = is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace($multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $value) ?? '';
    if (!$multiline) {
        $value = preg_replace('/\s+/u', ' ', $value);
    }
    return trim($value);
}

// Reasons a submission that passed every check still looks like spam.
function antispam_text_flags(string $text, string $shouty, int $age): array {
    $flags = [];
    $links = preg_match_all('~https?://|www\.|\[url~i', $text);
    if ($links > 0) {
        $flags[] = $links > 1 ? "{$links} länkar" : 'länk';
    }
    if (preg_match('/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Thai}]/u', $text)) {
        $flags[] = 'främmande skrift';
    }
    if ($age < ANTISPAM_SUSPICIOUS_SECONDS) {
        $flags[] = "ifyllt på {$age} s";
    }
    if (preg_match('/\p{L}{3}/u', $shouty) && $shouty === mb_strtoupper($shouty)) {
        $flags[] = 'bara versaler';
    }
    return $flags;
}
