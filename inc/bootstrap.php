<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . '/uploads');

$CONFIG = require APP_ROOT . '/config.php';

/* ---------- Database ---------- */

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo) return $pdo;

    $dir = rtrim($CONFIG['data_dir'], '/');
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $isNew = !is_file($dir . '/undangan.sqlite');
    $pdo = new PDO('sqlite:' . $dir . '/undangan.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    migrate($pdo);
    if ($isNew) seed_defaults($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL DEFAULT '');
    CREATE TABLE IF NOT EXISTS events (
        id INTEGER PRIMARY KEY AUTOINCREMENT, sort INTEGER NOT NULL DEFAULT 0,
        name TEXT NOT NULL, date TEXT NOT NULL, time_start TEXT NOT NULL DEFAULT '',
        time_end TEXT NOT NULL DEFAULT '', venue TEXT NOT NULL DEFAULT '',
        address TEXT NOT NULL DEFAULT '', maps_url TEXT NOT NULL DEFAULT '');
    CREATE TABLE IF NOT EXISTS gallery (
        id INTEGER PRIMARY KEY AUTOINCREMENT, sort INTEGER NOT NULL DEFAULT 0, file TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS gifts (
        id INTEGER PRIMARY KEY AUTOINCREMENT, sort INTEGER NOT NULL DEFAULT 0,
        provider TEXT NOT NULL, number TEXT NOT NULL, holder TEXT NOT NULL DEFAULT '');
    CREATE TABLE IF NOT EXISTS stories (
        id INTEGER PRIMARY KEY AUTOINCREMENT, sort INTEGER NOT NULL DEFAULT 0,
        label TEXT NOT NULL DEFAULT '', title TEXT NOT NULL DEFAULT '', body TEXT NOT NULL DEFAULT '');
    CREATE TABLE IF NOT EXISTS guests (
        id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL, phone TEXT NOT NULL DEFAULT '', category TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL, sent_at TEXT, opened_at TEXT, open_count INTEGER NOT NULL DEFAULT 0,
        rsvp_status TEXT, rsvp_pax INTEGER, rsvp_at TEXT);
    CREATE TABLE IF NOT EXISTS wishes (
        id INTEGER PRIMARY KEY AUTOINCREMENT, guest_id INTEGER REFERENCES guests(id) ON DELETE SET NULL,
        name TEXT NOT NULL, attendance TEXT NOT NULL DEFAULT '', pax INTEGER NOT NULL DEFAULT 0,
        message TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, ip TEXT NOT NULL DEFAULT '',
        hidden INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS attempts (ip TEXT NOT NULL, kind TEXT NOT NULL, at INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS idx_attempts ON attempts (ip, kind, at);
    ");
    // Posisi fokus & mode tampilan foto galeri (ditambahkan belakangan; aman untuk database lama)
    $cols = array_column($pdo->query('PRAGMA table_info(gallery)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('focus', $cols, true)) $pdo->exec("ALTER TABLE gallery ADD COLUMN focus TEXT NOT NULL DEFAULT '50 50'");
    if (!in_array('fit', $cols, true)) $pdo->exec("ALTER TABLE gallery ADD COLUMN fit TEXT NOT NULL DEFAULT 'cover'");
}

/** Titik fokus foto "x y" (0–100). Nilai tidak valid menjadi tengah. */
function clean_focus(string $f): string
{
    if (!preg_match('/^(\d{1,3}(?:\.\d+)?)\s+(\d{1,3}(?:\.\d+)?)$/', trim($f), $m)) return '50 50';
    return min(100, (int)round((float)$m[1])) . ' ' . min(100, (int)round((float)$m[2]));
}

function focus_css(string $f): string
{
    [$x, $y] = explode(' ', clean_focus($f));
    return "object-position:$x% $y%";
}

function default_settings(): array
{
    return [
        'cover_label'     => 'THE WEDDING OF',
        'cover_photo'     => '',
        'timezone'        => 'WITA',
        'order'           => 'wanita',
        'bride_name' => '', 'bride_nick' => '', 'bride_child' => 'Putri dari',
        'bride_father' => '', 'bride_mother' => '', 'bride_ig' => '', 'bride_photo' => '',
        'groom_name' => '', 'groom_nick' => '', 'groom_child' => 'Putra dari',
        'groom_father' => '', 'groom_mother' => '', 'groom_ig' => '', 'groom_photo' => '',
        'opening_label'   => 'SELAMAT DATANG',
        'quote_text'      => '',
        'quote_source'    => '',
        'intro_text'      => 'Dengan memohon rahmat dan ridho Tuhan Yang Maha Esa, kami bermaksud menyelenggarakan pernikahan putra-putri kami:',
        'gift_text'       => 'Doa restu Anda merupakan karunia yang sangat berarti bagi kami. Namun jika ingin memberikan tanda kasih, dapat melalui:',
        'gift_address'    => '', 'gift_recipient' => '', 'gift_phone' => '',
        'qris_image'      => '',
        'closing_label'   => 'TERIMA KASIH',
        'closing_text'    => 'Merupakan suatu kehormatan dan kebahagiaan bagi kami apabila Bapak/Ibu/Saudara/i berkenan hadir dan memberikan doa restu.',
        'closing_family'  => '',
        'default_guest'   => 'Bapak/Ibu/Saudara/i',
        'music'           => '',
        'show_countdown'  => '1', 'show_story' => '1', 'show_gallery' => '1',
        'show_gift'       => '1', 'show_rsvp' => '1', 'show_music' => '1',
        'site_url'        => '',
        'wa_template'     => "Kepada Yth.\nBapak/Ibu/Saudara/i *{nama}*\n\nTanpa mengurangi rasa hormat, perkenankan kami mengundang Bapak/Ibu/Saudara/i untuk menghadiri acara pernikahan kami.\n\nInformasi lengkap acara dapat dilihat melalui tautan berikut:\n{link}\n\nMerupakan suatu kebahagiaan bagi kami apabila Bapak/Ibu/Saudara/i berkenan hadir dan memberikan doa restu.\n\nTerima kasih.\n\nKami yang berbahagia,\n*{mempelai}*",
        'admin_hash'      => '',
    ];
}

function seed_defaults(PDO $pdo): void
{
    $st = $pdo->prepare('INSERT OR IGNORE INTO settings (k, v) VALUES (?, ?)');
    foreach (default_settings() as $k => $v) $st->execute([$k, $v]);
}

function settings(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = default_settings();
        foreach (db()->query('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v'];
    }
    return $cache;
}

function s(string $key): string
{
    return (string)(settings()[$key] ?? '');
}

function set_setting(string $key, string $value): void
{
    db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')
        ->execute([$key, $value]);
}

/* ---------- Output helpers ---------- */

function e(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function nl(?string $v): string
{
    return nl2br(e($v), false);
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function clip(string $v, int $max): string
{
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '');
    return mb_substr($v, 0, $max);
}

/* ---------- URLs ---------- */

function root_url(): string
{
    $custom = rtrim(s('site_url'), '/');
    if ($custom !== '') return $custom;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $path = preg_replace('#/admin$#', '', $path);
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}

function upload_url(string $file): string
{
    return $file === '' ? '' : 'uploads/' . rawurlencode($file);
}

function guest_link(string $code): string
{
    return root_url() . '/?u=' . rawurlencode($code);
}

/* ---------- Dates (Indonesian) ---------- */

const TZ_OFFSETS = ['WIB' => '+07:00', 'WITA' => '+08:00', 'WIT' => '+09:00'];

function tanggal_id(string $ymd): string
{
    $d = DateTime::createFromFormat('!Y-m-d', $ymd);
    if (!$d) return $ymd;
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $hari[(int)$d->format('w')] . ', ' . (int)$d->format('j') . ' ' . $bulan[(int)$d->format('n')] . ' ' . $d->format('Y');
}

function jam_id(array $ev): string
{
    $tz = s('timezone');
    $a = str_replace(':', '.', $ev['time_start']);
    $b = str_replace(':', '.', $ev['time_end']);
    if ($a === '') return '';
    return $b !== '' ? "$a – $b $tz" : "$a $tz – selesai";
}

function event_iso(array $ev): string
{
    $t = $ev['time_start'] !== '' ? $ev['time_start'] : '00:00';
    return $ev['date'] . 'T' . $t . ':00' . (TZ_OFFSETS[s('timezone')] ?? '+08:00');
}

function gcal_link(array $ev, string $title): string
{
    try {
        $start = new DateTime(event_iso($ev));
        $end = clone $start;
        if ($ev['time_end'] !== '') {
            $end = new DateTime($ev['date'] . 'T' . $ev['time_end'] . ':00' . (TZ_OFFSETS[s('timezone')] ?? '+08:00'));
        } else {
            $end->modify('+2 hours');
        }
        $start->setTimezone(new DateTimeZone('UTC'));
        $end->setTimezone(new DateTimeZone('UTC'));
    } catch (Exception $ex) {
        return '';
    }
    return 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE',
        'text' => $title,
        'dates' => $start->format('Ymd\THis\Z') . '/' . $end->format('Ymd\THis\Z'),
        'location' => trim($ev['venue'] . ', ' . $ev['address'], ', '),
    ]);
}

function waktu_lokal(?string $utc): string
{
    if (!$utc) return '';
    try {
        $d = new DateTime($utc, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone(TZ_OFFSETS[s('timezone')] ?? '+08:00'));
        return $d->format('d/m/Y H.i') . ' ' . s('timezone');
    } catch (Exception $ex) {
        return $utc;
    }
}

/* ---------- Couple ---------- */

function couple_short(): string
{
    $b = s('bride_nick') ?: s('bride_name');
    $g = s('groom_nick') ?: s('groom_name');
    $pair = s('order') === 'pria' ? [$g, $b] : [$b, $g];
    $pair = array_filter($pair, fn($x) => $x !== '');
    return implode(' & ', $pair);
}

/* ---------- Guests ---------- */

function new_guest_code(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    do {
        $code = '';
        for ($i = 0; $i < 7; $i++) $code .= $chars[random_int(0, strlen($chars) - 1)];
        $st = db()->prepare('SELECT 1 FROM guests WHERE code = ?');
        $st->execute([$code]);
    } while ($st->fetchColumn());
    return $code;
}

function normalize_phone(string $p): string
{
    $p = preg_replace('/\D+/', '', $p) ?? '';
    if ($p === '') return '';
    if (str_starts_with($p, '0')) $p = '62' . substr($p, 1);
    elseif (str_starts_with($p, '8')) $p = '62' . $p;
    return $p;
}

function wa_message(array $guest): string
{
    return strtr(s('wa_template'), [
        '{nama}' => $guest['name'],
        '{link}' => guest_link($guest['code']),
        '{mempelai}' => couple_short(),
    ]);
}

function wa_url(array $guest): string
{
    $text = rawurlencode(wa_message($guest));
    $phone = normalize_phone($guest['phone']);
    return $phone !== '' ? "https://wa.me/$phone?text=$text" : "https://wa.me/?text=$text";
}

/* ---------- Requests ---------- */

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

function is_bot(): bool
{
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') return true;
    foreach (['whatsapp', 'facebookexternalhit', 'facebot', 'telegrambot', 'twitterbot', 'slackbot',
                 'discordbot', 'linkedinbot', 'bot', 'crawler', 'spider', 'preview', 'curl', 'wget', 'python'] as $b) {
        if (str_contains($ua, $b)) return true;
    }
    return false;
}

function too_many(string $kind, int $max, int $windowSec): bool
{
    $pdo = db();
    $pdo->prepare('DELETE FROM attempts WHERE at < ?')->execute([time() - 86400]);
    $st = $pdo->prepare('SELECT COUNT(*) FROM attempts WHERE ip = ? AND kind = ? AND at > ?');
    $st->execute([client_ip(), $kind, time() - $windowSec]);
    return (int)$st->fetchColumn() >= $max;
}

function record_attempt(string $kind): void
{
    db()->prepare('INSERT INTO attempts (ip, kind, at) VALUES (?, ?, ?)')->execute([client_ip(), $kind, time()]);
}

/* ---------- Uploads ---------- */

function max_upload_bytes(): int
{
    global $CONFIG;
    return (int)($CONFIG['max_upload_mb'] ?? 8) * 1024 * 1024;
}

/** Returns stored filename, '' when no file was chosen. Throws RuntimeException on bad file. */
function save_upload(array $f, string $kind = 'image'): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload gagal (kode ' . (int)$f['error'] . '). File mungkin terlalu besar untuk hosting.');
    }
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('File upload tidak valid.');
    if ($f['size'] > max_upload_bytes()) {
        throw new RuntimeException('File terlalu besar. Maksimal ' . (max_upload_bytes() / 1048576) . ' MB.');
    }

    if ($kind === 'audio') {
        $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 3);
        $isMp3 = str_starts_with($head, 'ID3') || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0);
        if (!$isMp3) throw new RuntimeException('Musik harus berformat MP3.');
        $ext = 'mp3';
    } else {
        $info = @getimagesize($f['tmp_name']);
        $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($map[$info[2]])) throw new RuntimeException('Foto harus berformat JPG, PNG, atau WEBP.');
        $ext = $map[$info[2]];
    }

    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('Tidak bisa menyimpan file. Periksa izin folder uploads.');
    }
    @chmod(UPLOAD_DIR . '/' . $name, 0644);
    return $name;
}

function delete_upload(string $name): void
{
    if ($name !== '' && preg_match('/^[a-f0-9]{20}\.(jpg|png|webp|mp3)$/', $name)) {
        @unlink(UPLOAD_DIR . '/' . $name);
    }
}
