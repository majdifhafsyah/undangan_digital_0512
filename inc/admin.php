<?php
/* Fungsi bersama untuk halaman admin. */

function admin_session(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    // Nama & path cookie unik per instalasi, supaya beberapa undangan di satu domain tidak saling berbagi login.
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')), '/') . '/';
    session_name('ua_' . substr(hash('sha256', APP_ROOT), 0, 10));
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => $path]);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function logged_in(): bool
{
    return ($_SESSION['admin'] ?? '') === hash('sha256', APP_ROOT);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function csrf_ok(?string $token): bool
{
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function go(string $query): never
{
    header('Location: ./' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
}

function default_password_in_use(): bool
{
    global $CONFIG;
    return s('admin_hash') === '' && ($CONFIG['admin_password'] ?? '') === 'gantipassword';
}

function check_password(string $pw): bool
{
    global $CONFIG;
    if (s('admin_hash') !== '') return password_verify($pw, s('admin_hash'));
    $cfg = (string)($CONFIG['admin_password'] ?? '');
    if ($cfg === '' || $cfg === 'gantipassword') return false;
    return hash_equals($cfg, $pw);
}

function post(string $k, int $max = 2000): string
{
    return clip((string)($_POST[$k] ?? ''), $max);
}

function post_multiline(string $k, int $max = 4000): string
{
    $v = str_replace("\r\n", "\n", (string)($_POST[$k] ?? ''));
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

/** Handles one image/audio setting upload with optional removal. */
function handle_setting_file(string $key, string $kind = 'image'): bool
{
    $old = s($key);
    if (!empty($_POST['remove_' . $key])) {
        delete_upload($old);
        set_setting($key, '');
        $old = '';
    }
    if (isset($_FILES[$key])) {
        $new = save_upload($_FILES[$key], $kind);
        if ($new !== '') {
            delete_upload($old);
            set_setting($key, $new);
            return true;
        }
    }
    return false;
}

/**
 * Pemilih titik fokus: foto utuh yang bisa diketuk/digeser + pratinjau bingkai seperti di undangan.
 * $shape: 'arch' (sampul/mempelai) atau 'frame' (galeri 4:5).
 */
function focus_picker(string $url, string $focus, string $inputName, string $inputAttrs = '', string $shape = 'arch', string $fit = 'cover'): string
{
    [$x, $y] = explode(' ', clean_focus($focus));
    $fitCls = $fit === 'contain' ? ' is-contain' : '';
    return '<div class="focus-wrap' . $fitCls . '" data-focus>'
        . '<div class="focus-pick" title="Ketuk atau geser ke bagian foto yang penting">'
        . '<img src="' . e($url) . '" alt="" draggable="false" loading="lazy">'
        . '<span class="focus-dot" style="left:' . $x . '%;top:' . $y . '%" aria-hidden="true"></span></div>'
        . '<div class="focus-prev"><span class="focus-prev-box shape-' . e($shape) . '"><img src="' . e($url) . '" alt="" loading="lazy" style="object-position:' . $x . '% ' . $y . '%"></span><small>Tampilan di undangan</small></div>'
        . '<input type="hidden" name="' . e($inputName) . '" value="' . $x . ' ' . $y . '"' . $inputAttrs . '>'
        . '</div>';
}

/* ---------- Form fields ---------- */

function f_text(string $name, string $label, string $value, array $o = []): string
{
    $type = $o['type'] ?? 'text';
    $id = 'f_' . $name;
    $attrs = '';
    foreach (['placeholder', 'maxlength', 'required', 'pattern', 'inputmode', 'autocomplete'] as $a) {
        if (isset($o[$a])) $attrs .= $o[$a] === true ? " $a" : " $a=\"" . e((string)$o[$a]) . '"';
    }
    $help = isset($o['help']) ? '<small>' . e($o['help']) . '</small>' : '';
    return "<div class=\"field\"><label for=\"$id\">" . e($label) . "</label>"
        . "<input id=\"$id\" type=\"$type\" name=\"" . e($name) . "\" value=\"" . e($value) . "\"$attrs>$help</div>";
}

function f_area(string $name, string $label, string $value, array $o = []): string
{
    $id = 'f_' . $name;
    $rows = $o['rows'] ?? 3;
    $ph = isset($o['placeholder']) ? ' placeholder="' . e($o['placeholder']) . '"' : '';
    $help = isset($o['help']) ? '<small>' . e($o['help']) . '</small>' : '';
    return "<div class=\"field\"><label for=\"$id\">" . e($label) . "</label>"
        . "<textarea id=\"$id\" name=\"" . e($name) . "\" rows=\"$rows\"$ph>" . e($value) . "</textarea>$help</div>";
}

function f_select(string $name, string $label, string $value, array $options): string
{
    $id = 'f_' . $name;
    $h = "<div class=\"field\"><label for=\"$id\">" . e($label) . "</label><select id=\"$id\" name=\"" . e($name) . "\">";
    foreach ($options as $k => $v) {
        $h .= '<option value="' . e((string)$k) . '"' . ((string)$k === $value ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $h . '</select></div>';
}

function f_check(string $name, string $label, bool $checked): string
{
    return '<label class="check"><input type="hidden" name="' . e($name) . '" value="0">'
        . '<input type="checkbox" name="' . e($name) . '" value="1"' . ($checked ? ' checked' : '') . '> <span>' . e($label) . '</span></label>';
}

function f_file(string $key, string $label, string $kind = 'image', string $help = ''): string
{
    $id = 'f_' . $key;
    $cur = s($key);
    $accept = $kind === 'audio' ? 'audio/mpeg,.mp3' : 'image/jpeg,image/png,image/webp';
    $resize = $kind === 'image' && $key !== 'qris_image' ? ' data-resize="1600"' : '';
    $prev = '';
    if ($cur !== '') {
        $url = '../' . upload_url($cur);
        if ($kind === 'audio') {
            $prev = '<audio controls preload="none" src="' . e($url) . '"></audio>';
        } elseif (in_array($key, ['cover_photo', 'bride_photo', 'groom_photo'], true)) {
            $prev = focus_picker($url, s($key . '_focus'), $key . '_focus')
                . '<small>Ketuk atau geser titik ke bagian terpenting (misalnya wajah) agar tidak terpotong.</small>';
        } else {
            $prev = '<img class="thumb" src="' . e($url) . '" alt="">';
        }
        $prev .= '<label class="check small"><input type="checkbox" name="remove_' . e($key) . '" value="1"> <span>Hapus file ini</span></label>';
    }
    return "<div class=\"field file\"><label for=\"$id\">" . e($label) . "</label>$prev"
        . "<input id=\"$id\" type=\"file\" name=\"" . e($key) . "\" accept=\"$accept\"$resize>"
        . ($help ? '<small>' . e($help) . '</small>' : '') . '</div>';
}

/* ---------- Layout ---------- */

function admin_header(string $title, string $page): void
{
    $nav = [
        'dashboard' => 'Ringkasan', 'data' => 'Data Undangan', 'acara' => 'Acara',
        'galeri' => 'Galeri', 'cerita' => 'Cerita', 'amplop' => 'Amplop',
        'tamu' => 'Tamu', 'ucapan' => 'RSVP & Ucapan', 'pengaturan' => 'Pengaturan',
    ];
    ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · Admin Undangan</title>
<link rel="stylesheet" href="../assets/css/admin.css?v=4">
</head>
<body>
<?php if (logged_in()): ?>
<header class="top">
  <div class="top-row">
    <a class="brand" href="./">Admin Undangan<?= couple_short() ? ' · ' . e(couple_short()) : '' ?></a>
    <div class="top-actions">
      <a class="btn ghost small" href="../" target="_blank" rel="noopener">Lihat undangan</a>
      <form method="post" action="./"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="btn ghost small" type="submit">Keluar</button></form>
    </div>
  </div>
  <nav class="tabs" aria-label="Menu admin">
    <?php foreach ($nav as $k => $v): ?>
      <a href="./?p=<?= $k ?>"<?= $k === $page ? ' aria-current="page"' : '' ?>><?= e($v) ?></a>
    <?php endforeach; ?>
  </nav>
</header>
<?php endif; ?>
<main class="wrap">
<?php
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        echo '<p class="flash ' . e($type) . '" role="status">' . e($msg) . '</p>';
    }
    unset($_SESSION['flash']);
}

function admin_footer(): void
{
    echo '</main><div class="toast" id="toast" role="status" aria-live="polite"></div><script src="../assets/js/admin.js?v=4"></script></body></html>';
}
