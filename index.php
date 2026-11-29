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

$attLabel = ['hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'ragu' => 'Masih ragu'];
$title = 'The Wedding of ' . implode(' & ', $nicks);
$ogImage = s('cover_photo') !== '' ? root_url() . '/' . upload_url(s('cover_photo')) : '';
$ogDesc = $first ? tanggal_id($first['date']) . ($first['venue'] ? ' · ' . $first['venue'] : '') : 'Undangan pernikahan';
$music = s('show_music') === '1' && s('music') !== '' ? upload_url(s('music')) : '';
$v = '3';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<script>document.documentElement.className='js'</script>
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
  <div class="arch">
    <?php if (s('cover_photo')): ?>
      <img class="cover-photo" src="<?= e(upload_url(s('cover_photo'))) ?>" alt="Foto <?= e(implode(' dan ', $nicks)) ?>">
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
  <div class="orn"><i></i><span><?= e(s('opening_label')) ?></span><i></i></div>
  <?php if (s('quote_text')): ?>
    <blockquote class="quote reveal">
      <p>“<?= nl(s('quote_text')) ?>”</p>
      <?php if (s('quote_source')): ?><cite><?= e(s('quote_source')) ?></cite><?php endif; ?>
    </blockquote>
  <?php endif; ?>
  <p class="intro reveal"><?= nl(s('intro_text')) ?></p>
  <div class="couple-grid">
    <?php foreach ($people as $i => $p): ?>
      <?php if ($i === 1): ?><p class="and" aria-hidden="true">&amp;</p><?php endif; ?>
      <div class="person reveal">
        <div class="frame">
          <?php if ($p['photo']): ?>
            <img src="<?= e(upload_url($p['photo'])) ?>" alt="Foto <?= e($p['name']) ?>" loading="lazy">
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
  <h2 class="h">MENUJU HARI BAHAGIA</h2>
  <div class="countdown" data-target="<?= e(event_iso($first)) ?>">
    <div><b data-u="d">0</b><span>Hari</span></div>
    <div><b data-u="h">0</b><span>Jam</span></div>
    <div><b data-u="m">0</b><span>Menit</span></div>
    <div><b data-u="s">0</b><span>Detik</span></div>
  </div>
  <?php $gc = gcal_link($first, $title); if ($gc): ?>
    <a class="btn outline" href="<?= e($gc) ?>" target="_blank" rel="noopener">SIMPAN KE KALENDER</a>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($events): ?>
<!-- ACARA -->
<section class="dark" id="acara">
  <h2 class="h">RANGKAIAN ACARA</h2>
  <div class="events">
    <?php foreach ($events as $ev): ?>
      <article class="event reveal">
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
  <h2 class="h maroon">CERITA KAMI</h2>
  <ol class="timeline">
    <?php foreach ($stories as $st): ?>
      <li class="reveal">
        <?php if ($st['label']): ?><p class="tl-label cz"><?= e($st['label']) ?></p><?php endif; ?>
        <?php if ($st['title']): ?><h3><?= e($st['title']) ?></h3><?php endif; ?>
        <?php if ($st['body']): ?><p><?= nl($st['body']) ?></p><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<?php if ($gallery && s('show_gallery') === '1'): ?>
<!-- GALERI -->
<section class="dark" id="galeri">
  <h2 class="h">GALERI</h2>
  <div class="gallery">
    <?php foreach ($gallery as $g): ?>
      <button type="button" class="g-item" data-full="<?= e(upload_url($g['file'])) ?>" aria-label="Perbesar foto">
        <img src="<?= e(upload_url($g['file'])) ?>" alt="" loading="lazy">
      </button>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php $hasGift = $gifts || s('qris_image') || s('gift_address'); if ($hasGift && s('show_gift') === '1'): ?>
<!-- AMPLOP DIGITAL -->
<section class="light" id="amplop">
  <h2 class="h maroon">TANDA KASIH</h2>
  <p class="intro"><?= nl(s('gift_text')) ?></p>
  <div class="gifts">
    <?php foreach ($gifts as $gf): ?>
      <div class="gift reveal">
        <p class="provider cz"><?= e($gf['provider']) ?></p>
        <p class="number"><?= e($gf['number']) ?></p>
        <?php if ($gf['holder']): ?><p class="holder">a.n. <?= e($gf['holder']) ?></p><?php endif; ?>
        <button type="button" class="btn small" data-copy="<?= e(preg_replace('/\s+/', '', $gf['number'])) ?>">SALIN NOMOR</button>
      </div>
    <?php endforeach; ?>
    <?php if (s('qris_image')): ?>
      <div class="qris reveal">
        <img src="<?= e(upload_url(s('qris_image'))) ?>" alt="Kode QRIS">
        <p>Pindai kode QRIS ini dari aplikasi bank atau e-wallet apa saja.</p>
      </div>
    <?php endif; ?>
    <?php if (s('gift_address')): ?>
      <div class="gift address reveal">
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
  <h2 class="h">KONFIRMASI &amp; UCAPAN</h2>
  <form class="rsvp" id="rsvp-form" method="post" action="rsvp.php">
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

  <div class="wishes" id="wishes">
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
  <div class="orn"><i></i><span><?= e(s('closing_label')) ?></span><i></i></div>
  <p class="intro"><?= nl(s('closing_text')) ?></p>
  <p class="closing-names cz"><?= e(mb_strtoupper(implode(' & ', $nicks))) ?></p>
  <?php if (s('closing_family')): ?><p class="family"><?= nl(s('closing_family')) ?></p><?php endif; ?>
</section>

</main>

<?php if ($music): ?>
<audio id="bgm" src="<?= e($music) ?>" loop preload="none"></audio>
<button type="button" class="music-btn" id="music-btn" aria-label="Putar atau hentikan musik" aria-pressed="false" hidden>
  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
</button>
<?php endif; ?>

<div class="lightbox" id="lightbox" hidden>
  <button type="button" class="lb-close" aria-label="Tutup">&times;</button>
  <img alt="">
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script src="assets/js/invite.js?v=<?= $v ?>"></script>
<?php endif; ?>
</body>
</html>
