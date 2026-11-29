<?php
require __DIR__ . '/inc/bootstrap.php';

$wantsJson = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

function reply(bool $ok, string $message, ?array $wish = null, string $code = ''): never
{
    global $wantsJson;
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message, 'wish' => $wish], JSON_UNESCAPED_UNICODE);
    } else {
        $q = $code !== '' ? 'u=' . rawurlencode($code) . '&' : '';
        header('Location: ./?' . $q . ($ok ? 'terkirim=1' : '') . '#ucapan', true, 303);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || s('show_rsvp') !== '1') {
    http_response_code(405);
    reply(false, 'Formulir tidak tersedia.');
}

$code = (string)($_POST['code'] ?? '');
$code = preg_match('/^[a-z0-9]{4,16}$/', $code) ? $code : '';

// Jebakan bot: kolom tersembunyi harus kosong.
if (trim((string)($_POST['website'] ?? '')) !== '') {
    reply(true, 'Terima kasih, konfirmasi Anda sudah kami terima.', null, $code);
}

if (too_many('rsvp', 10, 600)) {
    reply(false, 'Terlalu banyak kiriman. Silakan coba lagi beberapa menit lagi.', null, $code);
}

$name = clip((string)($_POST['name'] ?? ''), 60);
$attendance = (string)($_POST['attendance'] ?? '');
$message = clip((string)($_POST['message'] ?? ''), 500);
$pax = max(1, min(5, (int)($_POST['pax'] ?? 1)));

if ($name === '') reply(false, 'Mohon isi nama Anda.', null, $code);
if (!in_array($attendance, ['hadir', 'tidak', 'ragu'], true)) reply(false, 'Mohon pilih konfirmasi kehadiran.', null, $code);
if ($attendance !== 'hadir') $pax = 0;

record_attempt('rsvp');
$pdo = db();

$guest = null;
if ($code !== '') {
    $st = $pdo->prepare('SELECT id FROM guests WHERE code = ?');
    $st->execute([$code]);
    $guest = $st->fetch() ?: null;
}

if ($guest) {
    $pdo->prepare('UPDATE guests SET rsvp_status = ?, rsvp_pax = ?, rsvp_at = ? WHERE id = ?')
        ->execute([$attendance, $pax, now(), $guest['id']]);
}

// Tamu tanpa link pribadi selalu dicatat; tamu dengan link dicatat sebagai ucapan jika menulis pesan.
$wish = null;
if (!$guest || $message !== '') {
    $pdo->prepare('INSERT INTO wishes (guest_id, name, attendance, pax, message, created_at, ip) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$guest['id'] ?? null, $name, $attendance, $pax, $message, now(), client_ip()]);
    if ($message !== '') $wish = ['name' => $name, 'attendance' => $attendance, 'message' => $message];
}

$thanks = $attendance === 'hadir'
    ? 'Terima kasih! Kami tunggu kehadiran Anda.'
    : 'Terima kasih atas konfirmasi dan doanya.';
reply(true, $thanks, $wish, $code);
