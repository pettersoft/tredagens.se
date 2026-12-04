<?php
// HTML helpers for the public forms (contact form, guestbook).
// $form is ['values' => [...], 'errors' => [...]] as returned by *_handle().
// $prefix keeps element ids unique when a page has more than one form.

function form_value(array $form, string $field): string {
    return htmlspecialchars($form['values'][$field] ?? '', ENT_QUOTES);
}

function form_error(array $form, string $field, string $prefix = ''): string {
    $error = $form['errors'][$field] ?? null;
    return $error ? '<p class="field-error" id="' . $prefix . $field . '-error">' . htmlspecialchars($error) . '</p>' : '';
}

function form_attrs(array $form, string $field, string $prefix = ''): string {
    return isset($form['errors'][$field]) ? ' aria-invalid="true" aria-describedby="' . $prefix . $field . '-error"' : '';
}

// The summary at the top of the form: the form-wide error, or a hint that a field is wrong.
function form_error_summary(array $form): string {
    if (isset($form['errors']['form'])) {
        return '<p class="form-error" role="alert">' . htmlspecialchars($form['errors']['form']) . '</p>';
    }
    return $form['errors'] ? '<p class="form-error" role="alert">Kontrollera fälten nedan.</p>' : '';
}

// Signed form token and honeypot field (see antispam.php).
function form_antispam_fields(string $token, string $honeypot): string {
    $hp = htmlspecialchars($honeypot, ENT_QUOTES);
    return '<input type="hidden" name="token" value="' . htmlspecialchars($token, ENT_QUOTES) . '">' . "\n"
        . '<div class="hp" aria-hidden="true">'
        . '<label for="' . $hp . '">Lämna tomt</label>'
        . '<input id="' . $hp . '" name="' . $hp . '" type="text" tabindex="-1" autocomplete="off">'
        . "</div>\n";
}

// The ALTCHA widget with its error message. Add form_altcha_scripts() after the form.
function form_altcha(array $form, string $prefix = ''): string {
    return '<div class="form-field">'
        . '<altcha-widget challenge="/altcha-challenge.php" auto="onfocus" language="sv" name="altcha"></altcha-widget>'
        . form_error($form, 'captcha', $prefix)
        . "</div>\n";
}

function form_altcha_scripts(): string {
    return '<script type="module" src="/static/js/altcha-3.5.0-sv.js"></script>' . "\n"
        . '<script type="module" src="/static/js/altcha-3.5.0.min.js"></script>' . "\n";
}
