<?php
require __DIR__ . '/inc/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: private, no-cache');

$pdo = db();

/* ---- Tamu dari link pribadi (?u=kode) atau nama umum (?to=Nama) ---- */
$guest = null;
$code = (string)($_GET['u'] ?? '');
if ($code !== '' && preg_match('/^[a-z0-9]{4,16}$/', $code)) {
    $st = $pdo->prepare('SELECT * FROM guests WHERE code = ?');
    $st->execute([$code]);
    $guest = $st->fetch() ?: null;
    if ($guest && !is_bot()) {
        $pdo->prepare('UPDATE guests SET open_count = open_count + 1, opened_at = COALESCE(opened_at, ?) WHERE id = ?')
            ->execute([now(), $guest['id']]);
    }
}
$guestName = $guest['name'] ?? clip((string)($_GET['to'] ?? ''), 80);
if ($guestName === '') $guestName = s('default_guest');

$configured = s('bride_name') !== '' || s('groom_name') !== '';

$events  = $pdo->query('SELECT * FROM events ORDER BY date, time_start, sort, id')->fetchAll();
$gallery = $pdo->query('SELECT * FROM gallery ORDER BY sort, id')->fetchAll();
$gifts   = $pdo->query('SELECT * FROM gifts ORDER BY sort, id')->fetchAll();
$stories = $pdo->query('SELECT * FROM stories ORDER BY sort, id')->fetchAll();
$wishes  = $pdo->query("SELECT name, attendance, message, created_at FROM wishes WHERE hidden = 0 AND message <> '' ORDER BY id DESC LIMIT 200")->fetchAll();

$first = $events[0] ?? null;

function person(string $p): array
{
    return [
        'role' => $p,
        'name' => s("{$p}_name"), 'nick' => s("{$p}_nick"), 'child' => s("{$p}_child"),
        'father' => s("{$p}_father"), 'mother' => s("{$p}_mother"),
        'ig' => preg_replace('/[^A-Za-z0-9._]/', '', ltrim(s("{$p}_ig"), '@')),
        'photo' => s("{$p}_photo"),
    ];
}
$people = s('order') === 'pria' ? [person('groom'), person('bride')] : [person('bride'), person('groom')];
$nicks = array_values(array_filter(array_map(fn($p) => $p['nick'] ?: strtok($p['name'], ' '), $people)));

function safe_url(string $u): string
{
    return preg_match('#^https?://#i', $u) ? $u : '';
}

function tgl_singkat(string $utc): string
{
    $off = TZ_OFFSETS[s('timezone')] ?? '+08:00';
    try {
        $d = new DateTime($utc, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone($off));
    } catch (Exception $ex) {
        return '';
    }
    $b = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return (int)$d->format('j') . ' ' . $b[(int)$d->format('n')] . ' ' . $d->format('Y') . ', ' . $d->format('H.i');
}


/**
 * Versi kecil foto untuk tampilan (lebih ringan untuk HP). Dibuat sekali saat pertama dibutuhkan,
 * disimpan di uploads/thumbs. Jika hosting tidak punya ekstensi GD, foto asli yang dipakai.
 */
function thumb(string $file, int $w): string
{
    static $made = 0;
    if ($file === '' || !preg_match('/^[A-Za-z0-9_-]+\.(jpe?g|png|webp)$/i', $file)) return upload_url($file);
    $name = pathinfo($file, PATHINFO_FILENAME) . "-w{$w}.jpg";
    $dst = UPLOAD_DIR . '/thumbs/' . $name;
    if (is_file($dst)) return 'uploads/thumbs/' . rawurlencode($name);

    $src = UPLOAD_DIR . '/' . $file;
    if (!function_exists('imagecreatetruecolor') || !is_file($src) || $made >= 8) return upload_url($file);
    $info = @getimagesize($src);
    if (!$info || $info[0] * $info[1] > 40000000) return upload_url($file);
    if (max($info[0], $info[1]) <= $w * 1.2) return upload_url($file);

    $im = false;
    if ($info[2] === IMAGETYPE_JPEG) $im = @imagecreatefromjpeg($src);
    elseif ($info[2] === IMAGETYPE_PNG) $im = @imagecreatefrompng($src);
    elseif ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) $im = @imagecreatefromwebp($src);
    if (!$im) return upload_url($file);

    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)(@exif_read_data($src)['Orientation'] ?? 1)] ?? 0;
        if ($rot && ($r = imagerotate($im, $rot, 0))) { imagedestroy($im); $im = $r; }
    }
    $sw = imagesx($im);
    $sh = imagesy($im);
    $h = (int)round($sh * $w / $sw);
    $out = imagecreatetruecolor($w, $h);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $w, $h, $sw, $sh);
    imagedestroy($im);

    if (!is_dir(UPLOAD_DIR . '/thumbs')) @mkdir(UPLOAD_DIR . '/thumbs', 0755, true);
    $tmp = $dst . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = @imagejpeg($out, $tmp, 82) && @rename($tmp, $dst);
    imagedestroy($out);
    if (!$ok) { @unlink($tmp); return upload_url($file); }
    $made++;
    return 'uploads/thumbs/' . rawurlencode($name);
}

$attLabel = ['hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'ragu' => 'Masih ragu'];
$title = 'The Wedding of ' . implode(' & ', $nicks);
$ogImage = s('cover_photo') !== '' ? root_url() . '/' . upload_url(s('cover_photo')) : '';
$ogDesc = $first ? tanggal_id($first['date']) . ($first['venue'] ? ' · ' . $first['venue'] : '') : 'Undangan pernikahan';
$music = s('show_music') === '1' && s('music') !== '' ? upload_url(s('music')) : '';
$v = '6';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<script>
/* js = animasi aktif; lite = HP spesifikasi rendah / hemat data; rm = pengguna mematikan animasi */
(function (d, n) {
  var c = 'js', m = window.matchMedia;
  if (m && m('(prefers-reduced-motion: reduce)').matches) c += ' rm';
  else if ((n.deviceMemory && n.deviceMemory <= 2) || (n.hardwareConcurrency && n.hardwareConcurrency <= 2) || (n.connection && n.connection.saveData)) c += ' lite';
  d.documentElement.className = c;
})(document, navigator);
</script>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($configured ? $title : 'Undangan Pernikahan') ?></title>
<meta name="description" content="<?= e($ogDesc) ?>">
<meta name="robots" content="noindex">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($configured ? $title : 'Undangan Pernikahan') ?>">
<meta property="og:description" content="<?= e($ogDesc) ?>">
<?php if ($ogImage): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<meta name="theme-color" content="#4A1414">
<link rel="preload" href="assets/fonts/cinzel-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/invite.css?v=<?= $v ?>">
</head>
<body>
<?php if (!$configured): ?>
<main class="empty">
  <p class="cz gold">UNDANGAN DIGITAL</p>
  <h1 class="cz">Undangan belum diisi</h1>
  <p>Mempelai dapat mengisi data undangan melalui <a href="admin/">halaman admin</a>.</p>
</main>
<?php else: ?>

<main class="page">

<!-- SAMPUL -->
<section class="cover" id="sampul">
  <div class="sparkles" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>
  <div class="arch">
    <?php if (s('cover_photo')): ?>
      <div class="cover-photo"><img style="<?= focus_css(s('cover_photo_focus')) ?>" src="<?= e(thumb(s('cover_photo'), 600)) ?>" alt="Foto <?= e(implode(' dan ', $nicks)) ?>" fetchpriority="high"></div>
    <?php else: ?>
      <svg class="star" width="64" height="64" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M32 4 L40 24 L60 32 L40 40 L32 60 L24 40 L4 32 L24 24 Z"/><circle cx="32" cy="32" r="8"/></svg>
    <?php endif; ?>
    <p class="label"><?= e(s('cover_label')) ?></p>
    <h1 class="couple">
      <?= e(mb_strtoupper($nicks[0] ?? '')) ?>
      <?php if (count($nicks) > 1): ?><span class="amp">&amp;</span><?= e(mb_strtoupper($nicks[1])) ?><?php endif; ?>
    </h1>
    <?php if ($first): ?><p class="date-dots"><?= e(date('d · m · Y', strtotime($first['date']))) ?></p><?php endif; ?>
    <p class="to-label">Kepada Yth.</p>
    <p class="guest"><?= e($guestName) ?></p>
    <p class="sorry">Mohon maaf apabila ada kesalahan penulisan nama dan gelar</p>
    <a class="btn" href="#mempelai" id="open-invite">BUKA UNDANGAN</a>
  </div>
</section>

<!-- MEMPELAI -->
<section class="light" id="mempelai">
  <div class="orn" data-anim="fade"><i></i><span><?= e(s('opening_label')) ?></span><i></i></div>
  <?php if (s('quote_text')): ?>
    <blockquote class="quote" data-anim="up">
      <p>“<?= nl(s('quote_text')) ?>”</p>
      <?php if (s('quote_source')): ?><cite><?= e(s('quote_source')) ?></cite><?php endif; ?>
    </blockquote>
  <?php endif; ?>
  <p class="intro" data-anim="up"><?= nl(s('intro_text')) ?></p>
  <div class="couple-grid">
    <?php foreach ($people as $i => $p): ?>
      <?php if ($i === 1): ?><p class="and" aria-hidden="true" data-anim="zoom">&amp;</p><?php endif; ?>
      <div class="person" data-anim="<?= $i === 0 ? 'left' : 'right' ?>">
        <div class="frame">
          <?php if ($p['photo']): ?>
            <img style="<?= focus_css(s($p['role'] . '_photo_focus')) ?>" src="<?= e(thumb($p['photo'], 600)) ?>" alt="Foto <?= e($p['name']) ?>" loading="lazy" decoding="async">
          <?php else: ?>
            <span class="mono cz" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($p['nick'] ?: $p['name'], 0, 1))) ?></span>
          <?php endif; ?>
        </div>
        <h2 class="cz"><?= e($p['name']) ?></h2>
        <?php if ($p['father'] || $p['mother']): ?>
          <p class="parents"><?= e($p['child']) ?><br>
            <?= e(implode(' & ', array_filter([$p['father'] ? 'Bapak ' . $p['father'] : '', $p['mother'] ? 'Ibu ' . $p['mother'] : '']))) ?></p>
        <?php endif; ?>
        <?php if ($p['ig']): ?>
          <a class="ig" href="https://instagram.com/<?= e($p['ig']) ?>" target="_blank" rel="noopener">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/></svg>
            @<?= e($p['ig']) ?></a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($first && s('show_countdown') === '1'): ?>
<!-- HITUNG MUNDUR -->
<section class="dark countdown-wrap">
  <h2 class="h" data-anim="up">MENUJU HARI BAHAGIA</h2>
  <div class="countdown" data-target="<?= e(event_iso($first)) ?>" data-stagger>
    <div data-anim="zoom"><b data-u="d">0</b><span>Hari</span></div>
    <div data-anim="zoom"><b data-u="h">0</b><span>Jam</span></div>
    <div data-anim="zoom"><b data-u="m">0</b><span>Menit</span></div>
    <div data-anim="zoom"><b data-u="s">0</b><span>Detik</span></div>
  </div>
  <?php $gc = gcal_link($first, $title); if ($gc): ?>
    <a class="btn outline" href="<?= e($gc) ?>" target="_blank" rel="noopener">SIMPAN KE KALENDER</a>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($events): ?>
<!-- ACARA -->
<section class="dark" id="acara">
  <h2 class="h" data-anim="up">RANGKAIAN ACARA</h2>
  <div class="events" data-stagger>
    <?php foreach ($events as $ev): ?>
      <article class="event" data-anim="up">
        <h3 class="cz"><?= e($ev['name']) ?></h3>
        <p class="when"><?= e(tanggal_id($ev['date'])) ?></p>
        <?php if ($ev['time_start']): ?><p class="when"><?= e(jam_id($ev)) ?></p><?php endif; ?>
        <?php if ($ev['venue']): ?><p class="venue"><?= e($ev['venue']) ?></p><?php endif; ?>
        <?php if ($ev['address']): ?><p class="addr"><?= nl($ev['address']) ?></p><?php endif; ?>
        <?php if (safe_url($ev['maps_url'])): ?>
          <a class="btn outline small" href="<?= e($ev['maps_url']) ?>" target="_blank" rel="noopener">LIHAT LOKASI</a>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($stories && s('show_story') === '1'): ?>
<!-- CERITA -->
<section class="light" id="cerita">
  <h2 class="h maroon" data-anim="up">CERITA KAMI</h2>
  <ol class="timeline" data-stagger>
    <?php foreach ($stories as $st): ?>
      <li data-anim="left">
        <?php if ($st['label']): ?><p class="tl-label cz"><?= e($st['label']) ?></p><?php endif; ?>
        <?php if ($st['title']): ?><h3><?= e($st['title']) ?></h3><?php endif; ?>
        <?php if ($st['body']): ?><p><?= nl($st['body']) ?></p><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<?php if ($gallery && s('show_gallery') === '1'): $total = count($gallery); ?>
<!-- GALERI -->
<section class="dark" id="galeri">
  <h2 class="h" data-anim="up">GALERI</h2>
  <div class="carousel" data-carousel data-anim="up">
    <div class="c-track" tabindex="0" role="region" aria-label="Galeri foto<?= $total > 1 ? ', geser untuk melihat foto lainnya' : '' ?>">
      <?php foreach ($gallery as $i => $g): ?>
        <figure class="c-slide<?= $i === 0 ? ' is-active' : '' ?>">
          <button type="button" class="g-item<?= ($g['fit'] ?? '') === 'contain' ? ' fit-contain' : '' ?>" data-index="<?= $i ?>" aria-label="Lihat foto <?= $i + 1 ?> dari <?= $total ?> layar penuh">
            <img style="<?= focus_css((string)($g['focus'] ?? '50 50')) ?>" src="<?= e(thumb($g['file'], 960)) ?>" alt="" decoding="async"<?= $i < 2 ? '' : ' loading="lazy"' ?>>
          </button>
        </figure>
      <?php endforeach; ?>
    </div>
    <?php if ($total > 1): ?>
      <button type="button" class="c-nav c-prev" aria-label="Foto sebelumnya">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
      </button>
      <button type="button" class="c-nav c-next" aria-label="Foto berikutnya">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
      </button>
      <div class="c-dots">
        <?php for ($i = 0; $i < $total; $i++): ?>
          <button type="button" class="c-dot" aria-label="Foto <?= $i + 1 ?> dari <?= $total ?>" aria-current="<?= $i === 0 ? 'true' : 'false' ?>"></button>
        <?php endfor; ?>
      </div>
      <p class="c-count" aria-hidden="true">1 / <?= $total ?></p>
      <p class="c-hint" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 12h14M15 8l4 4-4 4M9 8l-4 4 4 4"/></svg>
        Geser untuk melihat foto lainnya
      </p>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php $hasGift = $gifts || s('qris_image') || s('gift_address'); if ($hasGift && s('show_gift') === '1'): ?>
<!-- AMPLOP DIGITAL -->
<section class="light" id="amplop">
  <h2 class="h maroon" data-anim="up">TANDA KASIH</h2>
  <p class="intro" data-anim="up"><?= nl(s('gift_text')) ?></p>
  <div class="gifts" data-stagger>
    <?php foreach ($gifts as $gf): ?>
      <div class="gift" data-anim="up">
        <p class="provider cz"><?= e($gf['provider']) ?></p>
        <p class="number"><?= e($gf['number']) ?></p>
        <?php if ($gf['holder']): ?><p class="holder">a.n. <?= e($gf['holder']) ?></p><?php endif; ?>
        <button type="button" class="btn small" data-copy="<?= e(preg_replace('/\s+/', '', $gf['number'])) ?>">SALIN NOMOR</button>
      </div>
    <?php endforeach; ?>
    <?php if (s('qris_image')): ?>
      <div class="qris" data-anim="up">
        <img src="<?= e(upload_url(s('qris_image'))) ?>" alt="Kode QRIS" loading="lazy">
        <p>Pindai kode QRIS ini dari aplikasi bank atau e-wallet apa saja.</p>
      </div>
    <?php endif; ?>
    <?php if (s('gift_address')): ?>
      <div class="gift address" data-anim="up">
        <p class="provider cz">KIRIM KADO</p>
        <p class="addr-text"><?= nl(s('gift_address')) ?></p>
        <?php if (s('gift_recipient') || s('gift_phone')): ?>
          <p class="holder">Penerima: <?= e(trim(s('gift_recipient') . (s('gift_phone') ? ' (' . s('gift_phone') . ')' : ''))) ?></p>
        <?php endif; ?>
        <button type="button" class="btn small" data-copy="<?= e(s('gift_address') . (s('gift_recipient') ? "\nPenerima: " . s('gift_recipient') : '') . (s('gift_phone') ? ' ' . s('gift_phone') : '')) ?>">SALIN ALAMAT</button>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (s('show_rsvp') === '1'): ?>
<!-- RSVP & UCAPAN -->
<section class="darker" id="ucapan">
  <h2 class="h" data-anim="up">KONFIRMASI &amp; UCAPAN</h2>
  <form class="rsvp" id="rsvp-form" method="post" action="rsvp.php" data-anim="up">
    <input type="hidden" name="code" value="<?= e($guest['code'] ?? '') ?>">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label for="r-name">Nama</label>
    <input id="r-name" name="name" required maxlength="60" value="<?= e($guest['name'] ?? clip((string)($_GET['to'] ?? ''), 60)) ?>" placeholder="Nama Anda">
    <fieldset>
      <legend>Konfirmasi kehadiran</legend>
      <div class="choices">
        <?php foreach ($attLabel as $k => $lbl): ?>
          <label class="choice"><input type="radio" name="attendance" value="<?= $k ?>" required <?= ($guest['rsvp_status'] ?? '') === $k ? 'checked' : '' ?>><span><?= e($lbl) ?></span></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="pax" id="pax-wrap">
      <label for="r-pax">Jumlah yang hadir</label>
      <select id="r-pax" name="pax">
        <?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)($guest['rsvp_pax'] ?? 1) === $i ? 'selected' : '' ?>><?= $i ?> orang</option><?php endfor; ?>
      </select>
    </div>
    <label for="r-msg">Ucapan &amp; doa</label>
    <textarea id="r-msg" name="message" rows="4" maxlength="500" placeholder="Tulis ucapan dan doa untuk kedua mempelai"></textarea>
    <button class="btn block" type="submit">KIRIM</button>
    <p class="form-msg" id="form-msg" role="status" aria-live="polite"><?= isset($_GET['terkirim']) ? 'Terima kasih, konfirmasi Anda sudah kami terima.' : '' ?></p>
  </form>

  <div class="wishes" id="wishes" data-anim="up">
    <p class="wish-count"><span id="wish-count"><?= count($wishes) ?></span> ucapan</p>
    <?php foreach ($wishes as $w): ?>
      <article class="wish">
        <p class="w-name cz"><?= e($w['name']) ?>
          <?php if (isset($attLabel[$w['attendance']])): ?><span class="badge b-<?= e($w['attendance']) ?>"><?= e($attLabel[$w['attendance']]) ?></span><?php endif; ?>
        </p>
        <p class="w-msg"><?= nl($w['message']) ?></p>
        <p class="w-date"><?= e(tgl_singkat($w['created_at'])) ?></p>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- PENUTUP -->
<section class="dark closing">
  <div class="orn" data-anim="fade"><i></i><span><?= e(s('closing_label')) ?></span><i></i></div>
  <p class="intro" data-anim="up"><?= nl(s('closing_text')) ?></p>
  <p class="closing-names cz" data-anim="zoom"><?= e(mb_strtoupper(implode(' & ', $nicks))) ?></p>
  <?php if (s('closing_family')): ?><p class="family" data-anim="up"><?= nl(s('closing_family')) ?></p><?php endif; ?>
</section>

</main>

<?php if ($music): ?>
<audio id="bgm" src="<?= e($music) ?>" loop preload="none"></audio>
<button type="button" class="music-btn" id="music-btn" aria-label="Putar atau hentikan musik" aria-pressed="false" hidden>
  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
</button>
<?php endif; ?>

<?php if ($gallery && s('show_gallery') === '1'): ?>
<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Foto galeri" hidden>
  <div class="lb-track">
    <?php foreach ($gallery as $g): ?>
      <figure class="lb-slide"><img data-src="<?= e(upload_url($g['file'])) ?>" alt="" decoding="async"></figure>
    <?php endforeach; ?>
  </div>
  <?php if (count($gallery) > 1): ?>
    <p class="lb-count" aria-live="polite"></p>
    <button type="button" class="lb-nav lb-prev" aria-label="Foto sebelumnya"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
    <button type="button" class="lb-nav lb-next" aria-label="Foto berikutnya"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>
  <?php endif; ?>
  <button type="button" class="lb-close" aria-label="Tutup">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
  </button>
</div>
<?php endif; ?>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script src="assets/js/invite.js?v=<?= $v ?>"></script>
<?php endif; ?>
</body>
</html>
