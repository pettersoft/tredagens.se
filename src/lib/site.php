<?php
// Site-wide constants and helpers shared by the templates, pages and libraries.

const SITE_TZ = 'Europe/Stockholm';
const SITE_EMAIL = 'pettersoft@gmail.com';
const SITE_PHONE = '+46725240777';          // for tel: links and structured data
const SITE_PHONE_DISPLAY = '072-52 40 777';

// Absolute base URL. Production sets SITE_URL so absolute URLs never depend on
// the Host header or on the scheme seen behind the reverse proxy.
function site_url(): string {
    $url = rtrim(getenv('SITE_URL') ?: '', '/');
    if ($url === '') {
        $scheme = (($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : ($_SERVER['REQUEST_SCHEME'] ?? 'http');
        $url = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'tredagens.se');
    }
    return $url;
}

// Swedish date in Swedish time: "4 december 2026", or with $short "4 dec 2026".
// $when is a Unix timestamp or a 'Y-m-d' date. $time adds " 20:15".
function sv_date(int|string $when, bool $short = false, bool $time = false): string {
    static $long = ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli',
                    'augusti', 'september', 'oktober', 'november', 'december'];
    $tz = new DateTimeZone(SITE_TZ);
    $dt = is_int($when)
        ? (new DateTimeImmutable('@' . $when))->setTimezone($tz)
        : DateTimeImmutable::createFromFormat('!Y-m-d', $when, $tz);
    if (!$dt) {
        return (string) $when;
    }
    $month = $long[(int) $dt->format('n') - 1];
    return $dt->format('j') . ' ' . ($short ? mb_substr($month, 0, 3) : $month) . ' ' . $dt->format('Y')
        . ($time ? $dt->format(' H:i') : '');
}

// ISO 8601 time in Swedish time, for <time datetime> and meta tags.
function sv_iso(int $ts): string {
    return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(SITE_TZ))->format('c');
}

// Normalizes user input: drops invalid UTF-8 and control characters and, for
// single-line fields, collapses whitespace.
function text_clean(mixed $value, bool $multiline = false): string {
    $value = is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace($multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $value) ?? '';
    if (!$multiline) {
        $value = preg_replace('/\s+/u', ' ', $value);
    }
    return trim($value);
}

// Today's date in Swedish time, 'Y-m-d'.
function sv_today(): string {
    return (new DateTimeImmutable('now', new DateTimeZone(SITE_TZ)))->format('Y-m-d');
}
