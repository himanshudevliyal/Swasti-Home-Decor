<?php
// Generic validation and storage for the forms described in config.php.
declare(strict_types=1);
require_once __DIR__ . '/mailer.php';

/** <option> list for one of the 'choices' in config.php */
function choice_options_html(string $list, string $placeholder = 'Select an option'): string
{
    $o = '<option value="">' . e($placeholder) . '</option>';
    foreach (config('choices')[$list] ?? [] as $value) $o .= '<option>' . e($value) . '</option>';
    return $o;
}

/** Returns the clean value; adds a message to $err when it is not acceptable. */
function validate_field(string $key, array $rule, array &$err): string
{
    $required = !empty($rule['required']);
    $max = (int) ($rule['max'] ?? 255);
    $v = input($key, $rule['type'] === 'text' ? $max : 190);
    if ($v === '') {
        if ($required) $err[$key] = 'This field is required.';
        return '';
    }
    switch ($rule['type']) {
        case 'name':
            if (mb_strlen($v) < 2 || mb_strlen($v) > 80 || !preg_match('/^[\p{L}\p{M} .\'-]+$/u', $v)) $err[$key] = 'Please enter your name (letters only).';
            break;
        case 'phone':
            $digits = strlen((string) preg_replace('/\D/', '', $v));
            if (mb_strlen($v) > 20 || !preg_match('/^\+?[0-9 ()-]+$/', $v) || $digits < 10 || $digits > 15) $err[$key] = 'Please enter a valid phone number.';
            break;
        case 'email':
            $v = mb_strtolower($v);
            if (!filter_var($v, FILTER_VALIDATE_EMAIL)) $err[$key] = 'Please enter a valid email address.';
            break;
        case 'choice':
            if (!in_array($v, config('choices')[$rule['choices'] ?? ''] ?? [], true)) $err[$key] = 'Please choose from the list.';
            break;
        case 'future_date':
            $d = DateTime::createFromFormat('!Y-m-d', $v);
            if (!$d || $d->format('Y-m-d') !== $v || $d < new DateTime('today') || $d > new DateTime('+1 year')) $err[$key] = 'Please choose a date from today onwards.';
            break;
        default:
            if (has_markup($v)) $err[$key] = 'HTML or scripts are not allowed.';
    }
    return $v;
}

/** @return array{ok:bool,message:string,errors?:array,status?:int} */
function handle_public_form(): array
{
    if (!csrf_valid()) return ['ok' => false, 'status' => 403, 'message' => 'Your session expired. Please reload the page and try again.'];
    // Honeypot: pretend success so bots learn nothing
    if (input('website') !== '') return ['ok' => true, 'message' => 'Thank you!'];
    if (!rate_limit('form', (int) env('FORM_RATE_LIMIT', '8'), 600)) {
        return ['ok' => false, 'status' => 429, 'message' => 'Too many requests. Please try again in a few minutes.'];
    }
    $type = input('form', 30);
    if ($type === 'newsletter') return save_newsletter();
    $form = config('forms')[$type] ?? null;
    return $form ? save_enquiry($type, $form) : ['ok' => false, 'status' => 400, 'message' => 'Unknown form.'];
}

function invalid(array $err): array
{
    return ['ok' => false, 'status' => 422, 'message' => 'Please correct the highlighted fields.', 'errors' => $err];
}

function save_enquiry(string $type, array $form): array
{
    $err = [];
    $values = [];
    foreach ($form['fields'] as $key => $rule) $values[$key] = validate_field($key, $rule, $err);

    $product = null;
    if (!empty($form['product'])) {
        $product = db_one("SELECT id, name FROM products WHERE id = ? AND status = 'published'", [(int) input('product_id', 10)]);
        if (!$product) return ['ok' => false, 'status' => 400, 'message' => 'This product is no longer available.'];
    }
    if ($err) return invalid($err);

    $columns = ['name', 'phone', 'email', 'area', 'service', 'date', 'message'];
    $extra = array_filter(array_diff_key($values, array_flip($columns)), fn($v) => $v !== '');
    $source = input('source', 20);
    if (!in_array($source, $form['sources'] ?? [], true)) $source = $type;

    // the same submission within 10 minutes is accepted once
    $hash = hash('sha256', $type . '|' . ($product['id'] ?? '') . '|' . implode('|', $values));
    if (!db_value('SELECT id FROM enquiries WHERE dedupe_hash = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)', [$hash])) {
        $orNull = fn(string $k) => ($values[$k] ?? '') !== '' ? $values[$k] : null;
        db_run('INSERT INTO enquiries (type, source, name, phone, email, area, service, preferred_date, product_id, message, extra, ip, dedupe_hash) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $type, $source, $values['name'] ?? '', $values['phone'] ?? '', $orNull('email'), $orNull('area'), $orNull('service'), $orNull('date'),
            $product ? (int) $product['id'] : null, $orNull('message'), $extra ? json_encode($extra, JSON_UNESCAPED_UNICODE) : null, client_ip(), $hash,
        ]);
        $id = (int) db()->lastInsertId();
        $mail = $product ? ['Product' => $product['name']] : [];
        foreach ($form['fields'] as $key => $rule) $mail[$rule['label'] ?? ucfirst($key)] = $values[$key];
        $status = notify_admin($form['subject'] . ': ' . ($product['name'] ?? $values['name'] ?? ''), $mail, $values['email'] ?? '');
        db_run('UPDATE enquiries SET mail_status = ? WHERE id = ?', [$status, $id]);
    }
    return ['ok' => true, 'message' => $form['success']];
}

function save_newsletter(): array
{
    $err = [];
    $email = validate_field('email', ['type' => 'email', 'required' => true], $err);
    if ($err) return invalid($err);
    $st = db_run('INSERT IGNORE INTO subscribers (email, ip) VALUES (?, ?)', [$email, client_ip()]);
    if ($st->rowCount() > 0) notify_admin('New newsletter subscriber', ['Email' => $email], $email);
    // same answer either way, so the form cannot be used to check who is subscribed
    return ['ok' => true, 'message' => 'Thank you for subscribing!'];
}
