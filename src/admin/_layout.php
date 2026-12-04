<?php
// Shared page chrome for the admin pages. Not served directly (see site.conf).

require_once __DIR__ . '/../lib/contact.php';
require_once __DIR__ . '/../lib/guestbook.php';
require_once __DIR__ . '/../lib/events.php';

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES);
}

function fmt(int $n): string {
    return number_format($n, 0, ',', "\u{202F}");
}

function admin_page_start(string $title, ?string $active = null): void {
    $css_version = @filemtime(__DIR__ . '/admin.css') ?: 1;
    ?>
<!doctype html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?> | Tre Dagens</title>
    <link rel="icon" href="/static/img/favicon.ico" sizes="any">
    <link rel="stylesheet" href="/admin/admin.css?v=<?= $css_version ?>">
</head>
<body>
<main>
<?php if ($active !== null):
    $unread = contact_unread_count();
    $pending = guestbook_pending_count();
    $tab = fn(string $href, string $label, string $key, string $extra = '') =>
        '<a href="' . $href . '"' . ($key === $active ? ' class="active" aria-current="page"' : '') . '>' . h($label) . $extra . '</a>';
?>
    <header class="top">
        <div class="brand">
            <img src="/static/img/logo_96x96.png" alt="Tre Dagens">
            <nav class="tabs" aria-label="Admin">
                <?= $tab('/admin/', 'Statistik', 'stats') ?>
                <?= $tab('/admin/meddelanden.php', 'Meddelanden', 'messages',
                        $unread ? '<span class="badge" title="Nya eller misstänkta">' . $unread . '</span>' : '') ?>
                <?= $tab('/admin/gastbok.php', 'Gästbok', 'guestbook',
                        $pending ? '<span class="badge" title="Väntar på granskning">' . $pending . '</span>' : '') ?>
                <?= $tab('/admin/handelser.php', 'Händelser', 'events') ?>
            </nav>
        </div>
        <form method="post" action="/admin/">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf" value="<?= h(auth_csrf_token()) ?>">
            <button class="link-btn" type="submit">Logga ut</button>
        </form>
    </header>
<?php endif;
}

function admin_page_end(): void {
    ?>
</main>
</body>
</html>
<?php
}

// Sends anyone who isn't logged in to the login page.
function admin_require_login(): void {
    if (!auth_is_logged_in()) {
        header('Location: /admin/', true, 303);
        exit;
    }
}

// One-time messages shown after a redirect (POST/redirect/GET).
// $where lets a page show a message next to the part it's about.
function admin_flash(string $type, string $text, string $where = 'top'): void {
    $_SESSION['admin_flash'][] = ['type' => $type, 'text' => $text, 'where' => $where];
}

function admin_flash_html(string $where = 'top'): string {
    $html = '';
    foreach ($_SESSION['admin_flash'] ?? [] as $i => $f) {
        if ($f['where'] !== $where) {
            continue;
        }
        $html .= '<p class="flash flash-' . h($f['type']) . '" role="status">' . h($f['text']) . '</p>';
        unset($_SESSION['admin_flash'][$i]);
    }
    return $html;
}

// A one-button form that POSTs $action (with CSRF token) to $url. $fields are
// extra hidden inputs; $confirm asks "are you sure?" before submitting.
function admin_post_button(string $url, string $action, array $fields, string $label,
                           string $class = '', ?string $confirm = null): string {
    $html = '<form method="post" action="' . h($url) . '"'
        . ($confirm !== null ? ' onsubmit="return confirm(' . h(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>'
        . '<input type="hidden" name="csrf" value="' . h(auth_csrf_token()) . '">'
        . '<input type="hidden" name="action" value="' . h($action) . '">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . h($name) . '" value="' . h((string) $value) . '">';
    }
    return $html . '<button type="submit"' . ($class !== '' ? ' class="' . h($class) . '"' : '') . '>' . h($label) . '</button></form>';
}

// Filter tabs with counts. $filters: key => ['label' => ..., 'statuses' => [...]],
// $counts: status => number. $extra is appended inside the nav (e.g. a link).
function admin_filter_nav(array $filters, array $counts, string $current, string $extra = ''): string {
    $html = '<nav class="ranges" aria-label="Filter">';
    foreach ($filters as $key => $f) {
        $n = array_sum(array_intersect_key($counts, array_flip($f['statuses'])));
        $html .= '<a href="?visa=' . h(rawurlencode($key)) . '"' . ($key === $current ? ' class="active" aria-current="page"' : '') . '>'
            . h($f['label']) . '<span class="count">' . $n . '</span></a>';
    }
    return $html . $extra . '</nav>';
}

// Why submissions to a public form were blocked, from its *_events table.
const ADMIN_BLOCKED_LABELS = [
    'blocked:honeypot' => 'honeypot',
    'blocked:captcha' => 'captcha',
    'blocked:replay' => 'återanvänd captcha',
    'blocked:token' => 'ogiltigt formulär',
    'blocked:fast' => 'för snabbt',
];

// $blocked: kind => count. $labels adds or overrides form-specific kinds.
function admin_blocked_summary(array $blocked, array $labels = []): string {
    if (!$blocked) {
        return '';
    }
    $labels += ADMIN_BLOCKED_LABELS;
    $parts = array_map(fn($kind, $n) => ($labels[$kind] ?? $kind) . ' ' . $n, array_keys($blocked), $blocked);
    return '<p class="blocked">Blockerade inskick senaste 7 dagarna: ' . h(implode(', ', $parts)) . '</p>';
}

// <time> with a short Swedish date and time, e.g. "4 dec 2026 20:15".
function admin_time(int $ts): string {
    return '<time datetime="' . h(sv_iso($ts)) . '">' . h(sv_date($ts, true, true)) . '</time>';
}
