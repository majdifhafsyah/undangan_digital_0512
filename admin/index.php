<?php
require dirname(__DIR__) . '/inc/bootstrap.php';
require dirname(__DIR__) . '/inc/admin.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

admin_session();
$pdo = db();
$page = preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? 'dashboard'));

/* =====================================================================
 * POST: semua perubahan data
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    // Upload melebihi post_max_size membuat $_POST kosong.
    if ($action === '' && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        if (logged_in()) flash('Ukuran upload terlalu besar untuk hosting. Kurangi jumlah/ukuran file lalu coba lagi.', 'err');
        go('p=' . $page);
    }

    if ($action === 'login') {
        if (too_many('login', 5, 900)) {
            flash('Terlalu banyak percobaan. Coba lagi 15 menit lagi.', 'err');
            go('');
        }
        if (default_password_in_use()) {
            flash('Password admin masih bawaan. Ubah "admin_password" di file config.php terlebih dahulu.', 'err');
            go('');
        }
        if (check_password((string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = hash('sha256', APP_ROOT);
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            go('');
        }
        record_attempt('login');
        flash('Password salah.', 'err');
        go('');
    }

    if (!logged_in()) go('');
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        flash('Sesi kedaluwarsa. Silakan ulangi.', 'err');
        go('p=' . $page);
    }

    try {
        switch ($action) {
            case 'logout':
                $_SESSION = [];
                session_destroy();
                go('');

            case 'save_data':
                $keys = ['cover_label', 'timezone', 'order', 'opening_label', 'quote_source', 'closing_label'];
                foreach (['bride', 'groom'] as $p) {
                    foreach (['name', 'nick', 'child', 'father', 'mother', 'ig'] as $f) $keys[] = "{$p}_{$f}";
                }
                foreach ($keys as $k) set_setting($k, post($k, 200));
                foreach (['quote_text', 'intro_text', 'closing_text', 'closing_family'] as $k) set_setting($k, post_multiline($k, 1500));
                if (!isset(TZ_OFFSETS[s('timezone')])) set_setting('timezone', 'WITA');
                foreach (['cover_photo', 'bride_photo', 'groom_photo'] as $k) {
                    set_setting($k . '_focus', clean_focus((string)($_POST[$k . '_focus'] ?? '50 50')));
                    if (handle_setting_file($k)) set_setting($k . '_focus', '50 50'); // foto baru: mulai dari tengah
                }
                handle_setting_file('music', 'audio');
                flash('Data undangan tersimpan.');
                go('p=data');

            case 'save_event':
                $id = (int)($_POST['id'] ?? 0);
                $date = post('date', 10);
                if (post('name') === '' || !DateTime::createFromFormat('!Y-m-d', $date)) {
                    flash('Nama acara dan tanggal wajib diisi.', 'err');
                    go('p=acara' . ($id ? "&edit=$id" : ''));
                }
                $time = fn($k) => preg_match('/^\d{2}:\d{2}$/', post($k, 5)) ? post($k, 5) : '';
                $maps = post('maps_url', 600);
                if ($maps !== '' && !preg_match('#^https?://#i', $maps)) $maps = 'https://' . $maps;
                $vals = [(int)($_POST['sort'] ?? 0), post('name', 100), $date, $time('time_start'), $time('time_end'),
                    post('venue', 200), post_multiline('address', 500), $maps];
                if ($id) {
                    $vals[] = $id;
                    $pdo->prepare('UPDATE events SET sort=?, name=?, date=?, time_start=?, time_end=?, venue=?, address=?, maps_url=? WHERE id=?')->execute($vals);
                } else {
                    $pdo->prepare('INSERT INTO events (sort, name, date, time_start, time_end, venue, address, maps_url) VALUES (?,?,?,?,?,?,?,?)')->execute($vals);
                }
                flash('Acara tersimpan.');
                go('p=acara');

            case 'delete_event':
                $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('Acara dihapus.');
                go('p=acara');

            case 'save_story':
                $id = (int)($_POST['id'] ?? 0);
                $vals = [(int)($_POST['sort'] ?? 0), post('label', 60), post('title', 120), post_multiline('body', 1000)];
                if ($vals[1] === '' && $vals[2] === '' && $vals[3] === '') {
                    flash('Isi minimal salah satu kolom cerita.', 'err');
                    go('p=cerita');
                }
                if ($id) {
                    $vals[] = $id;
                    $pdo->prepare('UPDATE stories SET sort=?, label=?, title=?, body=? WHERE id=?')->execute($vals);
                } else {
                    $pdo->prepare('INSERT INTO stories (sort, label, title, body) VALUES (?,?,?,?)')->execute($vals);
                }
                flash('Cerita tersimpan.');
                go('p=cerita');

            case 'delete_story':
                $pdo->prepare('DELETE FROM stories WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('Cerita dihapus.');
                go('p=cerita');

            case 'upload_gallery':
                $files = $_FILES['photos'] ?? null;
                $n = 0;
                $errors = [];
                if ($files && is_array($files['name'])) {
                    $max = (int)$pdo->query('SELECT COALESCE(MAX(sort), 0) FROM gallery')->fetchColumn();
                    foreach ($files['name'] as $i => $nm) {
                        $one = ['name' => $nm, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
                        try {
                            $saved = save_upload($one);
                            if ($saved !== '') {
                                $pdo->prepare('INSERT INTO gallery (sort, file) VALUES (?, ?)')->execute([++$max, $saved]);
                                $n++;
                            }
                        } catch (RuntimeException $ex) {
                            $errors[] = $nm . ': ' . $ex->getMessage();
                        }
                    }
                }
                if ($n) flash("$n foto ditambahkan ke galeri.");
                foreach ($errors as $er) flash($er, 'err');
                if (!$n && !$errors) flash('Pilih foto terlebih dahulu.', 'err');
                go('p=galeri');

            case 'gallery_order':
                $focus = (array)($_POST['focus'] ?? []);
                $fit = (array)($_POST['fit'] ?? []);
                $st = $pdo->prepare('UPDATE gallery SET sort = ?, focus = ?, fit = ? WHERE id = ?');
                foreach ((array)($_POST['sort'] ?? []) as $id => $sort) {
                    $st->execute([(int)$sort, clean_focus((string)($focus[$id] ?? '50 50')),
                        ($fit[$id] ?? '') === 'contain' ? 'contain' : 'cover', (int)$id]);
                }
                flash('Urutan dan posisi foto tersimpan.');
                go('p=galeri');

            case 'delete_photo':
                $st = $pdo->prepare('SELECT file FROM gallery WHERE id = ?');
                $st->execute([(int)$_POST['id']]);
                if ($f = $st->fetchColumn()) delete_upload($f);
                $pdo->prepare('DELETE FROM gallery WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('Foto dihapus.');
                go('p=galeri');

            case 'save_gift_info':
                set_setting('gift_text', post_multiline('gift_text', 800));
                set_setting('gift_address', post_multiline('gift_address', 500));
                set_setting('gift_recipient', post('gift_recipient', 100));
                set_setting('gift_phone', post('gift_phone', 30));
                handle_setting_file('qris_image');
                flash('Info amplop tersimpan.');
                go('p=amplop');

            case 'save_gift':
                $id = (int)($_POST['id'] ?? 0);
                $vals = [(int)($_POST['sort'] ?? 0), post('provider', 60), post('number', 60), post('holder', 100)];
                if ($vals[1] === '' || $vals[2] === '') {
                    flash('Nama bank/e-wallet dan nomor wajib diisi.', 'err');
                    go('p=amplop');
                }
                if ($id) {
                    $vals[] = $id;
                    $pdo->prepare('UPDATE gifts SET sort=?, provider=?, number=?, holder=? WHERE id=?')->execute($vals);
                } else {
                    $pdo->prepare('INSERT INTO gifts (sort, provider, number, holder) VALUES (?,?,?,?)')->execute($vals);
                }
                flash('Rekening tersimpan.');
                go('p=amplop');

            case 'delete_gift':
                $pdo->prepare('DELETE FROM gifts WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('Rekening dihapus.');
                go('p=amplop');

            case 'add_guest':
                $name = post('name', 120);
                if ($name === '') {
                    flash('Nama tamu wajib diisi.', 'err');
                    go('p=tamu');
                }
                $pdo->prepare('INSERT INTO guests (code, name, phone, category, created_at) VALUES (?,?,?,?,?)')
                    ->execute([new_guest_code(), $name, post('phone', 30), post('category', 60), now()]);
                flash("Tamu \"$name\" ditambahkan.");
                go('p=tamu&add=1');

            case 'bulk_guests':
                $lines = preg_split('/\R/', (string)($_POST['list'] ?? '')) ?: [];
                $defCat = post('bulk_category', 60);
                $n = 0;
                $st = $pdo->prepare('INSERT INTO guests (code, name, phone, category, created_at) VALUES (?,?,?,?,?)');
                $pdo->beginTransaction();
                foreach ($lines as $line) {
                    $line = clip($line, 300);
                    if ($line === '') continue;
                    $parts = preg_split('/\s*[|\t;]\s*/', $line);
                    $name = $parts[0];
                    $phone = $parts[1] ?? '';
                    $cat = $parts[2] ?? $defCat;
                    if (count($parts) === 1 && preg_match('/^(.*?)[\s,]+(\+?\d[\d\s-]{7,})$/', $line, $m)) {
                        $name = $m[1];
                        $phone = $m[2];
                    }
                    $name = mb_substr(trim($name, " ,-"), 0, 120);
                    if ($name === '') continue;
                    $st->execute([new_guest_code(), $name, mb_substr(trim($phone), 0, 30), mb_substr(trim($cat), 0, 60), now()]);
                    $n++;
                    if ($n >= 2000) break;
                }
                $pdo->commit();
                flash($n ? "$n tamu ditambahkan." : 'Tidak ada nama yang bisa dibaca.', $n ? 'ok' : 'err');
                go('p=tamu&add=1');

            case 'edit_guest':
                $id = (int)$_POST['id'];
                $name = post('name', 120);
                if ($name === '') {
                    flash('Nama tamu wajib diisi.', 'err');
                    go("p=tamu&edit=$id");
                }
                $pdo->prepare('UPDATE guests SET name=?, phone=?, category=? WHERE id=?')
                    ->execute([$name, post('phone', 30), post('category', 60), $id]);
                if (!empty($_POST['reset_sent'])) $pdo->prepare('UPDATE guests SET sent_at = NULL WHERE id = ?')->execute([$id]);
                flash('Data tamu diperbarui.');
                go('p=tamu');

            case 'delete_guest':
                $pdo->prepare('DELETE FROM guests WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('Tamu dihapus.');
                go('p=tamu');

            case 'mark_sent':
                $pdo->prepare('UPDATE guests SET sent_at = COALESCE(sent_at, ?) WHERE id = ?')->execute([now(), (int)$_POST['id']]);
                header('Content-Type: application/json');
                echo '{"ok":true}';
                exit;

            case 'wish_toggle':
                $pdo->prepare('UPDATE wishes SET hidden = 1 - hidden WHERE id = ?')->execute([(int)$_POST['id']]);
                go('p=ucapan');

            case 'wish_delete':
                $pdo->prepare('DELETE FROM wishes WHERE id = ?')->execute([(int)$_POST['id']]);
                flash('Ucapan dihapus.');
                go('p=ucapan');

            case 'save_settings':
                foreach (['show_countdown', 'show_story', 'show_gallery', 'show_gift', 'show_rsvp', 'show_music'] as $k) {
                    set_setting($k, ($_POST[$k] ?? '0') === '1' ? '1' : '0');
                }
                set_setting('default_guest', post('default_guest', 80));
                $url = rtrim(post('site_url', 200), '/');
                if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
                    flash('Alamat website harus diawali http:// atau https://', 'err');
                } else {
                    set_setting('site_url', $url);
                }
                $tpl = post_multiline('wa_template', 3000);
                if (!str_contains($tpl, '{link}')) {
                    flash('Template pesan WA harus memuat {link}. Template lama tetap dipakai.', 'err');
                } else {
                    set_setting('wa_template', $tpl);
                }
                flash('Pengaturan tersimpan.');
                go('p=pengaturan');

            case 'change_password':
                $new = (string)($_POST['new_password'] ?? '');
                if (!check_password((string)($_POST['old_password'] ?? ''))) {
                    flash('Password lama salah.', 'err');
                } elseif (mb_strlen($new) < 8) {
                    flash('Password baru minimal 8 karakter.', 'err');
                } elseif ($new !== (string)($_POST['new_password2'] ?? '')) {
                    flash('Konfirmasi password baru tidak sama.', 'err');
                } else {
                    set_setting('admin_hash', password_hash($new, PASSWORD_DEFAULT));
                    flash('Password berhasil diganti.');
                }
                go('p=pengaturan');
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'err');
        go('p=' . $page);
    }
    go('p=' . $page);
}

/* =====================================================================
 * GET: login
 * ===================================================================== */
if (!logged_in()) {
    admin_header('Masuk', 'login');
    ?>
    <section class="card login">
      <h1>Admin Undangan</h1>
      <?php if (default_password_in_use()): ?>
        <p class="flash err">Password admin masih bawaan. Buka file <code>config.php</code>, ganti nilai <code>admin_password</code>, lalu muat ulang halaman ini.</p>
      <?php endif; ?>
      <form method="post" action="./">
        <input type="hidden" name="action" value="login">
        <?= f_text('password', 'Password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
        <button class="btn" type="submit">Masuk</button>
      </form>
    </section>
    <?php
    admin_footer();
    exit;
}

/* =====================================================================
 * GET: export CSV
 * ===================================================================== */
if ($page === 'export' && csrf_ok($_GET['t'] ?? null)) {
    $which = ($_GET['what'] ?? '') === 'ucapan' ? 'ucapan' : 'tamu';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $which . '-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $att = ['hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'ragu' => 'Masih ragu'];
    $cell = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v; // cegah formula injection di Excel
    if ($which === 'tamu') {
        fputcsv($out, ['Nama', 'No. WhatsApp', 'Kategori', 'Link Undangan', 'Dikirim', 'Dibuka (kali)', 'Pertama dibuka', 'Kehadiran', 'Jumlah orang', 'Waktu konfirmasi'], ',', '"', '');
        foreach ($pdo->query('SELECT * FROM guests ORDER BY name') as $g) {
            fputcsv($out, array_map($cell, [$g['name'], $g['phone'], $g['category'], guest_link($g['code']), $g['sent_at'] ? 'Ya' : 'Belum',
                $g['open_count'], waktu_lokal($g['opened_at']), $att[$g['rsvp_status'] ?? ''] ?? 'Belum menjawab', $g['rsvp_pax'] ?? '', waktu_lokal($g['rsvp_at'])]));
        }
    } else {
        fputcsv($out, ['Nama', 'Dari daftar tamu', 'Kehadiran', 'Jumlah orang', 'Ucapan', 'Waktu', 'Disembunyikan'], ',', '"', '');
        foreach ($pdo->query('SELECT * FROM wishes ORDER BY id') as $w) {
            fputcsv($out, array_map($cell, [$w['name'], $w['guest_id'] ? 'Ya' : 'Tidak', $att[$w['attendance']] ?? '', $w['pax'] ?: '', $w['message'], waktu_lokal($w['created_at']), $w['hidden'] ? 'Ya' : 'Tidak']), ',', '"', '');
        }
    }
    exit;
}

/* =====================================================================
 * GET: halaman
 * ===================================================================== */
$titles = ['dashboard' => 'Ringkasan', 'data' => 'Data Undangan', 'acara' => 'Acara', 'galeri' => 'Galeri', 'cerita' => 'Cerita',
    'amplop' => 'Amplop Digital', 'tamu' => 'Daftar Tamu', 'ucapan' => 'RSVP & Ucapan', 'pengaturan' => 'Pengaturan'];
if (!isset($titles[$page])) $page = 'dashboard';
admin_header($titles[$page], $page);
$att = ['hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'ragu' => 'Masih ragu'];

/* ---------- Ringkasan ---------- */
if ($page === 'dashboard'):
    $g = $pdo->query("SELECT COUNT(*) total, SUM(sent_at IS NOT NULL) sent, SUM(opened_at IS NOT NULL) opened,
        SUM(rsvp_status='hadir') hadir, COALESCE(SUM(CASE WHEN rsvp_status='hadir' THEN rsvp_pax END),0) pax,
        SUM(rsvp_status='tidak') tidak, SUM(rsvp_status='ragu') ragu FROM guests")->fetch();
    $anon = $pdo->query("SELECT SUM(attendance='hadir') hadir, COALESCE(SUM(CASE WHEN attendance='hadir' THEN pax END),0) pax FROM wishes WHERE guest_id IS NULL")->fetch();
    $wcount = (int)$pdo->query("SELECT COUNT(*) FROM wishes WHERE message <> ''")->fetchColumn();
    $checklist = [
        ['Nama mempelai', s('bride_name') !== '' && s('groom_name') !== '', 'data'],
        ['Minimal satu acara', (int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn() > 0, 'acara'],
        ['Foto sampul', s('cover_photo') !== '', 'data'],
        ['Rekening / amplop digital', (int)$pdo->query('SELECT COUNT(*) FROM gifts')->fetchColumn() > 0 || s('qris_image') !== '', 'amplop'],
        ['Daftar tamu', (int)$g['total'] > 0, 'tamu'],
    ];
    ?>
    <h1>Ringkasan</h1>
    <div class="stats">
      <div class="stat"><b><?= (int)$g['total'] ?></b><span>Tamu terdaftar</span></div>
      <div class="stat"><b><?= (int)$g['sent'] ?></b><span>Sudah dikirim</span></div>
      <div class="stat"><b><?= (int)$g['opened'] ?></b><span>Sudah dibuka</span></div>
      <div class="stat good"><b><?= (int)$g['hadir'] + (int)$anon['hadir'] ?></b><span>Konfirmasi hadir (<?= (int)$g['pax'] + (int)$anon['pax'] ?> orang)</span></div>
      <div class="stat"><b><?= (int)$g['tidak'] ?></b><span>Tidak hadir</span></div>
      <div class="stat"><b><?= $wcount ?></b><span>Ucapan</span></div>
    </div>

    <section class="card">
      <h2>Link undangan</h2>
      <p>Link umum (tanpa nama tamu):</p>
      <div class="copy-row"><input readonly value="<?= e(root_url() . '/') ?>" aria-label="Link umum"><button class="btn small" type="button" data-copy="<?= e(root_url() . '/') ?>">Salin</button></div>
      <p class="muted">Untuk mengirim ke tamu, gunakan menu <a href="./?p=tamu">Tamu</a>: setiap tamu punya link pribadi sehingga nama, waktu dibuka, dan konfirmasinya tercatat.</p>
    </section>

    <section class="card">
      <h2>Kelengkapan data</h2>
      <ul class="checklist">
        <?php foreach ($checklist as [$label, $done, $to]): ?>
          <li class="<?= $done ? 'done' : '' ?>"><span aria-hidden="true"><?= $done ? '✓' : '○' ?></span> <?= e($label) ?><?php if (!$done): ?> — <a href="./?p=<?= $to ?>">lengkapi</a><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </section>

<?php
/* ---------- Data undangan ---------- */
elseif ($page === 'data'): ?>
    <h1>Data Undangan</h1>
    <form method="post" action="./?p=data" enctype="multipart/form-data" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_data">

      <section class="card">
        <h2>Sampul</h2>
        <?= f_text('cover_label', 'Tulisan kecil di atas nama', s('cover_label'), ['help' => 'Contoh: THE WEDDING OF, PAWIWAHAN, WALIMATUL URSY']) ?>
        <?= f_file('cover_photo', 'Foto sampul', 'image', 'Juga tampil sebagai gambar pratinjau saat link dibagikan di WhatsApp.') ?>
        <div class="grid2">
          <?= f_select('timezone', 'Zona waktu acara', s('timezone'), ['WIB' => 'WIB', 'WITA' => 'WITA', 'WIT' => 'WIT']) ?>
          <?= f_select('order', 'Urutan nama', s('order'), ['wanita' => 'Mempelai wanita dulu', 'pria' => 'Mempelai pria dulu']) ?>
        </div>
      </section>

      <?php foreach (['bride' => ['Mempelai Wanita', 'Putri'], 'groom' => ['Mempelai Pria', 'Putra']] as $p => [$label, $anak]): ?>
      <section class="card">
        <h2><?= $label ?></h2>
        <?= f_text("{$p}_name", 'Nama lengkap (boleh dengan gelar)', s("{$p}_name"), ['maxlength' => 120]) ?>
        <?= f_text("{$p}_nick", 'Nama panggilan', s("{$p}_nick"), ['maxlength' => 40, 'help' => 'Dipakai di sampul, misal: ' . ($p === 'bride' ? 'Nadia' : 'Rizky')]) ?>
        <?= f_text("{$p}_child", 'Keterangan anak', s("{$p}_child"), ['placeholder' => "$anak pertama dari"]) ?>
        <div class="grid2">
          <?= f_text("{$p}_father", 'Nama ayah', s("{$p}_father"), ['help' => 'Tanpa "Bapak", akan ditambahkan otomatis']) ?>
          <?= f_text("{$p}_mother", 'Nama ibu', s("{$p}_mother"), ['help' => 'Tanpa "Ibu", akan ditambahkan otomatis']) ?>
        </div>
        <?= f_text("{$p}_ig", 'Instagram (opsional)', s("{$p}_ig"), ['placeholder' => 'namapengguna']) ?>
        <?= f_file("{$p}_photo", 'Foto ' . strtolower($label)) ?>
      </section>
      <?php endforeach; ?>

      <section class="card">
        <h2>Kata pembuka</h2>
        <?= f_text('opening_label', 'Judul kecil', s('opening_label'), ['help' => 'Contoh: SELAMAT DATANG, BISMILLAH, SUGENG RAWUH']) ?>
        <?= f_area('quote_text', 'Kutipan / ayat (opsional)', s('quote_text'), ['rows' => 4]) ?>
        <?= f_text('quote_source', 'Sumber kutipan', s('quote_source'), ['placeholder' => 'QS. Ar-Rum: 21']) ?>
        <?= f_area('intro_text', 'Kalimat pengantar', s('intro_text'), ['rows' => 3]) ?>
      </section>

      <section class="card">
        <h2>Penutup</h2>
        <?= f_text('closing_label', 'Judul kecil', s('closing_label'), ['help' => 'Contoh: TERIMA KASIH, MATUR NUWUN, WASSALAMU’ALAIKUM']) ?>
        <?= f_area('closing_text', 'Kalimat penutup', s('closing_text')) ?>
        <?= f_area('closing_family', 'Turut mengundang / keluarga (opsional)', s('closing_family'), ['placeholder' => 'Keluarga Besar Bpk. Ahmad Fauzi & Keluarga Besar Bpk. Hendra Wijaya']) ?>
      </section>

      <section class="card">
        <h2>Musik latar</h2>
        <?= f_file('music', 'File musik (MP3)', 'audio', 'Diputar setelah tamu menekan "Buka Undangan". Gunakan lagu yang boleh Anda pakai.') ?>
      </section>

      <div class="sticky-save"><button class="btn" type="submit">Simpan data undangan</button></div>
    </form>

<?php
/* ---------- Acara ---------- */
elseif ($page === 'acara'):
    $events = $pdo->query('SELECT * FROM events ORDER BY date, time_start, sort, id')->fetchAll();
    $edit = ['id' => 0, 'sort' => 0, 'name' => '', 'date' => '', 'time_start' => '', 'time_end' => '', 'venue' => '', 'address' => '', 'maps_url' => ''];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM events WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    }
    ?>
    <h1>Acara</h1>
    <?php foreach ($events as $ev): ?>
      <section class="card item">
        <div>
          <h2><?= e($ev['name']) ?></h2>
          <p><?= e(tanggal_id($ev['date'])) ?><?= $ev['time_start'] ? ' · ' . e(jam_id($ev)) : '' ?></p>
          <p class="muted"><?= e(trim($ev['venue'] . ', ' . $ev['address'], ', ')) ?></p>
        </div>
        <div class="actions">
          <a class="btn ghost small" href="./?p=acara&amp;edit=<?= (int)$ev['id'] ?>#form">Ubah</a>
          <form method="post" action="./?p=acara" data-confirm="Hapus acara ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_event"><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><button class="btn danger small" type="submit">Hapus</button></form>
        </div>
      </section>
    <?php endforeach; ?>
    <?php if (!$events): ?><p class="muted">Belum ada acara. Tambahkan akad, resepsi, atau acara lain di bawah.</p><?php endif; ?>

    <form id="form" method="post" action="./?p=acara" class="card">
      <h2><?= $edit['id'] ? 'Ubah acara' : 'Tambah acara' ?></h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_event"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
      <?= f_text('name', 'Nama acara', $edit['name'], ['required' => true, 'placeholder' => 'Akad Nikah / Resepsi / Ngunduh Mantu']) ?>
      <div class="grid3">
        <?= f_text('date', 'Tanggal', $edit['date'], ['type' => 'date', 'required' => true]) ?>
        <?= f_text('time_start', 'Jam mulai', $edit['time_start'], ['type' => 'time']) ?>
        <?= f_text('time_end', 'Jam selesai', $edit['time_end'], ['type' => 'time', 'help' => 'Kosongkan untuk "selesai"']) ?>
      </div>
      <?= f_text('venue', 'Nama tempat', $edit['venue'], ['placeholder' => 'Gedung Serbaguna Melati']) ?>
      <?= f_area('address', 'Alamat', $edit['address']) ?>
      <?= f_text('maps_url', 'Link Google Maps', $edit['maps_url'], ['inputmode' => 'url', 'placeholder' => 'https://maps.app.goo.gl/...', 'help' => 'Buka Google Maps → pilih lokasi → Bagikan → Salin link']) ?>
      <?= f_text('sort', 'Urutan (jika tanggal & jam sama)', (string)$edit['sort'], ['type' => 'number']) ?>
      <div class="row-btns"><button class="btn" type="submit">Simpan acara</button><?php if ($edit['id']): ?><a class="btn ghost" href="./?p=acara">Batal</a><?php endif; ?></div>
    </form>

<?php
/* ---------- Galeri ---------- */
elseif ($page === 'galeri'):
    $photos = $pdo->query('SELECT * FROM gallery ORDER BY sort, id')->fetchAll(); ?>
    <h1>Galeri</h1>
    <form method="post" action="./?p=galeri" enctype="multipart/form-data" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="upload_gallery">
      <div class="field"><label for="photos">Tambah foto</label>
        <input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-resize="1600" required>
        <small>Bisa pilih banyak sekaligus (maksimal 20 per upload). Foto otomatis diperkecil agar undangan cepat dibuka.</small></div>
      <button class="btn" type="submit">Upload</button>
    </form>
    <?php if ($photos): ?>
      <form method="post" action="./?p=galeri" id="order-form"><?= csrf_field() ?><input type="hidden" name="action" value="gallery_order"></form>
      <p class="flash warn">Atur agar bagian penting foto tidak terpotong: <b>ketuk atau geser titik</b> ke wajah/bagian utama, atau pilih <b>Tampilkan utuh</b> untuk foto lebar (misalnya foto rombongan). Lalu tekan <b>Simpan</b>.</p>
      <div class="photo-grid">
        <?php foreach ($photos as $i => $ph): $pid = (int)$ph['id']; $fit = $ph['fit'] ?? 'cover'; ?>
          <div class="photo">
            <p class="photo-no">Foto <?= $i + 1 ?></p>
            <?= focus_picker('../' . upload_url($ph['file']), (string)($ph['focus'] ?? '50 50'), "focus[$pid]", ' form="order-form"', 'frame', $fit) ?>
            <fieldset class="fit-choice">
              <legend class="sr-only">Cara menampilkan foto <?= $i + 1 ?></legend>
              <label class="check small"><input form="order-form" type="radio" name="fit[<?= $pid ?>]" value="cover" data-fit<?= $fit !== 'contain' ? ' checked' : '' ?>> <span>Isi bingkai</span></label>
              <label class="check small"><input form="order-form" type="radio" name="fit[<?= $pid ?>]" value="contain" data-fit<?= $fit === 'contain' ? ' checked' : '' ?>> <span>Tampilkan utuh</span></label>
            </fieldset>
            <div class="photo-bar">
              <label>Urutan <input form="order-form" type="number" name="sort[<?= $pid ?>]" value="<?= (int)$ph['sort'] ?>"></label>
              <form method="post" action="./?p=galeri" data-confirm="Hapus foto ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_photo"><input type="hidden" name="id" value="<?= $pid ?>"><button class="btn danger small" type="submit" aria-label="Hapus foto <?= $i + 1 ?>">Hapus</button></form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="sticky-save"><button class="btn" type="submit" form="order-form">Simpan urutan &amp; posisi foto</button></div>
    <?php else: ?><p class="muted">Belum ada foto.</p><?php endif; ?>

<?php
/* ---------- Cerita ---------- */
elseif ($page === 'cerita'):
    $stories = $pdo->query('SELECT * FROM stories ORDER BY sort, id')->fetchAll();
    $edit = ['id' => 0, 'sort' => count($stories) + 1, 'label' => '', 'title' => '', 'body' => ''];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM stories WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    } ?>
    <h1>Cerita Kami</h1>
    <p class="muted">Opsional. Jika kosong, bagian ini tidak tampil di undangan.</p>
    <?php foreach ($stories as $sv): ?>
      <section class="card item">
        <div><p class="muted"><?= e($sv['label']) ?></p><h2><?= e($sv['title']) ?></h2><p><?= e(mb_strimwidth($sv['body'], 0, 140, '…')) ?></p></div>
        <div class="actions">
          <a class="btn ghost small" href="./?p=cerita&amp;edit=<?= (int)$sv['id'] ?>#form">Ubah</a>
          <form method="post" action="./?p=cerita" data-confirm="Hapus cerita ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_story"><input type="hidden" name="id" value="<?= (int)$sv['id'] ?>"><button class="btn danger small" type="submit">Hapus</button></form>
        </div>
      </section>
    <?php endforeach; ?>
    <form id="form" method="post" action="./?p=cerita" class="card">
      <h2><?= $edit['id'] ? 'Ubah cerita' : 'Tambah cerita' ?></h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_story"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
      <div class="grid2">
        <?= f_text('label', 'Waktu', $edit['label'], ['placeholder' => '2021']) ?>
        <?= f_text('sort', 'Urutan', (string)$edit['sort'], ['type' => 'number']) ?>
      </div>
      <?= f_text('title', 'Judul', $edit['title'], ['placeholder' => 'Pertama bertemu']) ?>
      <?= f_area('body', 'Cerita singkat', $edit['body'], ['rows' => 4]) ?>
      <div class="row-btns"><button class="btn" type="submit">Simpan cerita</button><?php if ($edit['id']): ?><a class="btn ghost" href="./?p=cerita">Batal</a><?php endif; ?></div>
    </form>

<?php
/* ---------- Amplop ---------- */
elseif ($page === 'amplop'):
    $gifts = $pdo->query('SELECT * FROM gifts ORDER BY sort, id')->fetchAll();
    $edit = ['id' => 0, 'sort' => count($gifts) + 1, 'provider' => '', 'number' => '', 'holder' => ''];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM gifts WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    } ?>
    <h1>Amplop Digital</h1>
    <p class="flash warn">Periksa ulang setiap digit nomor rekening. Tamu akan menyalin nomor persis seperti yang tertulis di sini.</p>
    <?php foreach ($gifts as $gf): ?>
      <section class="card item">
        <div><p class="muted"><?= e($gf['provider']) ?></p><h2 class="mono-num"><?= e($gf['number']) ?></h2><p>a.n. <?= e($gf['holder']) ?></p></div>
        <div class="actions">
          <a class="btn ghost small" href="./?p=amplop&amp;edit=<?= (int)$gf['id'] ?>#form">Ubah</a>
          <form method="post" action="./?p=amplop" data-confirm="Hapus rekening ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_gift"><input type="hidden" name="id" value="<?= (int)$gf['id'] ?>"><button class="btn danger small" type="submit">Hapus</button></form>
        </div>
      </section>
    <?php endforeach; ?>
    <form id="form" method="post" action="./?p=amplop" class="card">
      <h2><?= $edit['id'] ? 'Ubah rekening' : 'Tambah rekening / e-wallet' ?></h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_gift"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
      <div class="grid2">
        <?= f_text('provider', 'Bank / e-wallet', $edit['provider'], ['required' => true, 'placeholder' => 'BCA, BRI, Mandiri, DANA, GoPay']) ?>
        <?= f_text('number', 'Nomor rekening / HP', $edit['number'], ['required' => true, 'inputmode' => 'numeric']) ?>
      </div>
      <?= f_text('holder', 'Atas nama', $edit['holder']) ?>
      <?= f_text('sort', 'Urutan', (string)$edit['sort'], ['type' => 'number']) ?>
      <div class="row-btns"><button class="btn" type="submit">Simpan rekening</button><?php if ($edit['id']): ?><a class="btn ghost" href="./?p=amplop">Batal</a><?php endif; ?></div>
    </form>

    <form method="post" action="./?p=amplop" enctype="multipart/form-data" class="card">
      <h2>Teks, QRIS & alamat kado</h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_gift_info">
      <?= f_area('gift_text', 'Kalimat pengantar', s('gift_text')) ?>
      <?= f_file('qris_image', 'Gambar QRIS (opsional)', 'image', 'Upload gambar QRIS asli dari aplikasi bank/merchant, tidak diperkecil.') ?>
      <?= f_area('gift_address', 'Alamat kirim kado (opsional)', s('gift_address')) ?>
      <div class="grid2">
        <?= f_text('gift_recipient', 'Nama penerima', s('gift_recipient')) ?>
        <?= f_text('gift_phone', 'No. HP penerima', s('gift_phone')) ?>
      </div>
      <button class="btn" type="submit">Simpan</button>
    </form>

<?php
/* ---------- Tamu ---------- */
elseif ($page === 'tamu'):
    if (isset($_GET['edit'])):
        $st = $pdo->prepare('SELECT * FROM guests WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $gu = $st->fetch();
        if ($gu): ?>
        <h1>Ubah tamu</h1>
        <form method="post" action="./?p=tamu" class="card">
          <?= csrf_field() ?><input type="hidden" name="action" value="edit_guest"><input type="hidden" name="id" value="<?= (int)$gu['id'] ?>">
          <?= f_text('name', 'Nama tamu (tampil di undangan)', $gu['name'], ['required' => true]) ?>
          <div class="grid2">
            <?= f_text('phone', 'No. WhatsApp', $gu['phone'], ['inputmode' => 'tel']) ?>
            <?= f_text('category', 'Kategori', $gu['category']) ?>
          </div>
          <?php if ($gu['sent_at']): ?><?= f_check('reset_sent', 'Tandai sebagai belum dikirim', false) ?><?php endif; ?>
          <div class="row-btns"><button class="btn" type="submit">Simpan</button><a class="btn ghost" href="./?p=tamu">Batal</a></div>
        </form>
        <?php endif;
    else:
        $q = clip((string)($_GET['q'] ?? ''), 60);
        $f = (string)($_GET['f'] ?? '');
        $cat = clip((string)($_GET['c'] ?? ''), 60);
        $where = [];
        $args = [];
        if ($q !== '') { $where[] = '(name LIKE ? OR phone LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
        if ($cat !== '') { $where[] = 'category = ?'; $args[] = $cat; }
        $filters = ['' => 'Semua', 'belum_kirim' => 'Belum dikirim', 'terkirim' => 'Sudah dikirim', 'belum_buka' => 'Dikirim, belum dibuka',
            'dibuka' => 'Sudah dibuka', 'hadir' => 'Hadir', 'tidak' => 'Tidak hadir', 'ragu' => 'Masih ragu', 'belum_jawab' => 'Belum konfirmasi'];
        $map = ['belum_kirim' => 'sent_at IS NULL', 'terkirim' => 'sent_at IS NOT NULL', 'belum_buka' => 'sent_at IS NOT NULL AND opened_at IS NULL',
            'dibuka' => 'opened_at IS NOT NULL', 'hadir' => "rsvp_status = 'hadir'", 'tidak' => "rsvp_status = 'tidak'",
            'ragu' => "rsvp_status = 'ragu'", 'belum_jawab' => 'rsvp_status IS NULL'];
        if (isset($map[$f])) $where[] = $map[$f];
        $st = $pdo->prepare('SELECT * FROM guests' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC');
        $st->execute($args);
        $guests = $st->fetchAll();
        $cats = $pdo->query("SELECT DISTINCT category FROM guests WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
        $total = (int)$pdo->query('SELECT COUNT(*) FROM guests')->fetchColumn();
        ?>
        <h1>Daftar Tamu <span class="count"><?= $total ?></span></h1>

        <details class="card" <?= $total === 0 || isset($_GET['add']) ? 'open' : '' ?>>
          <summary>Tambah tamu</summary>
          <form method="post" action="./?p=tamu" class="stack-sm">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_guest">
            <?= f_text('name', 'Nama tamu (tampil di undangan)', '', ['required' => true, 'placeholder' => 'Bapak Andi & Keluarga']) ?>
            <div class="grid2">
              <?= f_text('phone', 'No. WhatsApp (opsional)', '', ['inputmode' => 'tel', 'placeholder' => '0812xxxxxxx']) ?>
              <?= f_text('category', 'Kategori (opsional)', '', ['placeholder' => 'Keluarga / Kantor / Teman']) ?>
            </div>
            <button class="btn" type="submit">Tambah</button>
          </form>
          <hr>
          <form method="post" action="./?p=tamu" class="stack-sm">
            <?= csrf_field() ?><input type="hidden" name="action" value="bulk_guests">
            <?= f_area('list', 'Tambah banyak sekaligus (satu tamu per baris)', '', ['rows' => 6, 'placeholder' => "Bapak Andi & Keluarga | 081234567890\nIbu Sari | 0813xxxxxxx | Kantor\nRina dan Pasangan"]) ?>
            <p class="muted">Format: <code>Nama | No. WA | Kategori</code>. No. WA dan kategori boleh dikosongkan. Bisa juga salin-tempel dua kolom dari Excel/Google Sheets.</p>
            <?= f_text('bulk_category', 'Kategori untuk semua baris (jika tidak ditulis)', '', ['placeholder' => 'Keluarga']) ?>
            <button class="btn" type="submit">Tambahkan semua</button>
          </form>
        </details>

        <form method="get" action="./" class="filters">
          <input type="hidden" name="p" value="tamu">
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama / nomor" aria-label="Cari tamu">
          <select name="f" aria-label="Filter status"><?php foreach ($filters as $k => $v): ?><option value="<?= $k ?>"<?= $k === $f ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
          <?php if ($cats): ?><select name="c" aria-label="Filter kategori"><option value="">Semua kategori</option><?php foreach ($cats as $c): ?><option<?= $c === $cat ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select><?php endif; ?>
          <button class="btn ghost small" type="submit">Tampilkan</button>
          <a class="btn ghost small" href="./?p=export&amp;what=tamu&amp;t=<?= e($_SESSION['csrf']) ?>">Unduh Excel (CSV)</a>
        </form>

        <p class="muted small">Tekan <b>Kirim WA</b> untuk membuka WhatsApp dengan pesan yang sudah berisi nama dan link pribadi tamu. Kirim satu per satu agar nomor Anda tidak diblokir WhatsApp.</p>

        <div class="guest-list">
        <?php foreach ($guests as $gu):
            $link = guest_link($gu['code']); ?>
          <article class="guest<?= $gu['sent_at'] ? ' sent' : '' ?>">
            <div class="g-main">
              <h3><?= e($gu['name']) ?></h3>
              <p class="muted small"><?= e($gu['phone'] ?: 'Tanpa nomor') ?><?= $gu['category'] ? ' · ' . e($gu['category']) : '' ?></p>
              <div class="pills">
                <span class="pill <?= $gu['sent_at'] ? 'on' : '' ?>"><?= $gu['sent_at'] ? 'Terkirim' : 'Belum dikirim' ?></span>
                <span class="pill <?= $gu['opened_at'] ? 'on' : '' ?>"><?= $gu['opened_at'] ? 'Dibuka ' . (int)$gu['open_count'] . '×' : 'Belum dibuka' ?></span>
                <?php if ($gu['rsvp_status']): ?><span class="pill rsvp-<?= e($gu['rsvp_status']) ?>"><?= e($att[$gu['rsvp_status']]) ?><?= $gu['rsvp_status'] === 'hadir' ? ' · ' . (int)$gu['rsvp_pax'] . ' org' : '' ?></span><?php endif; ?>
              </div>
            </div>
            <div class="g-actions">
              <a class="btn wa small" href="<?= e(wa_url($gu)) ?>" target="_blank" rel="noopener" data-mark="<?= (int)$gu['id'] ?>">Kirim WA</a>
              <button class="btn ghost small" type="button" data-copy="<?= e($link) ?>">Salin link</button>
              <button class="btn ghost small" type="button" data-copy="<?= e(wa_message($gu)) ?>">Salin pesan</button>
              <a class="btn ghost small" href="./?p=tamu&amp;edit=<?= (int)$gu['id'] ?>">Ubah</a>
              <form method="post" action="./?p=tamu" data-confirm="Hapus <?= e($gu['name']) ?> dari daftar tamu?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_guest"><input type="hidden" name="id" value="<?= (int)$gu['id'] ?>"><button class="btn danger small" type="submit">Hapus</button></form>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (!$guests): ?><p class="muted"><?= $total ? 'Tidak ada tamu yang cocok dengan filter.' : 'Belum ada tamu.' ?></p><?php endif; ?>
        </div>
        <form id="mark-form" method="post" action="./?p=tamu" hidden><?= csrf_field() ?><input type="hidden" name="action" value="mark_sent"><input type="hidden" name="id" value=""></form>
    <?php endif;

/* ---------- RSVP & ucapan ---------- */
elseif ($page === 'ucapan'):
    $g = $pdo->query("SELECT SUM(rsvp_status='hadir') hadir, COALESCE(SUM(CASE WHEN rsvp_status='hadir' THEN rsvp_pax END),0) pax,
        SUM(rsvp_status='tidak') tidak, SUM(rsvp_status='ragu') ragu, SUM(rsvp_status IS NULL) belum FROM guests")->fetch();
    $a = $pdo->query("SELECT SUM(attendance='hadir') hadir, COALESCE(SUM(CASE WHEN attendance='hadir' THEN pax END),0) pax,
        SUM(attendance='tidak') tidak, SUM(attendance='ragu') ragu FROM wishes WHERE guest_id IS NULL")->fetch();
    $wishes = $pdo->query('SELECT w.*, g.name AS guest_name FROM wishes w LEFT JOIN guests g ON g.id = w.guest_id ORDER BY w.id DESC')->fetchAll();
    ?>
    <h1>RSVP & Ucapan</h1>
    <div class="stats">
      <div class="stat good"><b><?= (int)$g['hadir'] ?></b><span>Tamu terdaftar hadir (<?= (int)$g['pax'] ?> orang)</span></div>
      <div class="stat"><b><?= (int)$g['tidak'] ?></b><span>Tidak hadir</span></div>
      <div class="stat"><b><?= (int)$g['ragu'] ?></b><span>Masih ragu</span></div>
      <div class="stat"><b><?= (int)$g['belum'] ?></b><span>Belum konfirmasi</span></div>
    </div>
    <p class="muted small">Konfirmasi dari link umum (tanpa link pribadi): <?= (int)$a['hadir'] ?> hadir (<?= (int)$a['pax'] ?> orang), <?= (int)$a['tidak'] ?> tidak hadir, <?= (int)$a['ragu'] ?> masih ragu. Bisa jadi sebagian sama dengan tamu terdaftar.</p>
    <p><a class="btn ghost small" href="./?p=export&amp;what=ucapan&amp;t=<?= e($_SESSION['csrf']) ?>">Unduh semua (CSV)</a></p>

    <?php foreach ($wishes as $w): ?>
      <article class="card wish-item<?= $w['hidden'] ? ' is-hidden' : '' ?>">
        <div>
          <h3><?= e($w['name']) ?> <?php if (isset($att[$w['attendance']])): ?><span class="pill rsvp-<?= e($w['attendance']) ?>"><?= e($att[$w['attendance']]) ?><?= $w['attendance'] === 'hadir' ? ' · ' . (int)$w['pax'] . ' org' : '' ?></span><?php endif; ?></h3>
          <p class="muted small"><?= $w['guest_id'] ? 'Dari link pribadi: ' . e($w['guest_name']) : 'Dari link umum' ?> · <?= e(waktu_lokal($w['created_at'])) ?><?= $w['hidden'] ? ' · <b>disembunyikan</b>' : '' ?></p>
          <?php if ($w['message'] !== ''): ?><p><?= nl($w['message']) ?></p><?php endif; ?>
        </div>
        <div class="actions">
          <form method="post" action="./?p=ucapan"><?= csrf_field() ?><input type="hidden" name="action" value="wish_toggle"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn ghost small" type="submit"><?= $w['hidden'] ? 'Tampilkan' : 'Sembunyikan' ?></button></form>
          <form method="post" action="./?p=ucapan" data-confirm="Hapus ucapan ini?"><?= csrf_field() ?><input type="hidden" name="action" value="wish_delete"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn danger small" type="submit">Hapus</button></form>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if (!$wishes): ?><p class="muted">Belum ada ucapan.</p><?php endif; ?>

<?php
/* ---------- Pengaturan ---------- */
elseif ($page === 'pengaturan'): ?>
    <h1>Pengaturan</h1>
    <form method="post" action="./?p=pengaturan" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
      <h2>Bagian yang ditampilkan</h2>
      <div class="checks">
        <?= f_check('show_countdown', 'Hitung mundur', s('show_countdown') === '1') ?>
        <?= f_check('show_story', 'Cerita kami', s('show_story') === '1') ?>
        <?= f_check('show_gallery', 'Galeri', s('show_gallery') === '1') ?>
        <?= f_check('show_gift', 'Amplop digital', s('show_gift') === '1') ?>
        <?= f_check('show_rsvp', 'Konfirmasi & ucapan', s('show_rsvp') === '1') ?>
        <?= f_check('show_music', 'Musik latar', s('show_music') === '1') ?>
      </div>
      <h2>Pesan WhatsApp</h2>
      <?= f_area('wa_template', 'Template pesan', s('wa_template'), ['rows' => 12, 'help' => 'Gunakan {nama}, {link}, dan {mempelai}. Teks di antara *bintang* akan tebal di WhatsApp.']) ?>
      <h2>Lainnya</h2>
      <?= f_text('default_guest', 'Sapaan jika link dibuka tanpa nama tamu', s('default_guest')) ?>
      <?= f_text('site_url', 'Alamat website (opsional)', s('site_url'), ['type' => 'url', 'placeholder' => 'https://nadia-rizky.com', 'help' => 'Isi jika link tamu yang dibuat salah alamat (misalnya di balik Cloudflare). Kosongkan untuk deteksi otomatis: ' . root_url()]) ?>
      <button class="btn" type="submit">Simpan pengaturan</button>
    </form>

    <form method="post" action="./?p=pengaturan" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="change_password">
      <h2>Ganti password admin</h2>
      <?= f_text('old_password', 'Password sekarang', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
      <?= f_text('new_password', 'Password baru (min. 8 karakter)', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
      <?= f_text('new_password2', 'Ulangi password baru', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
      <button class="btn" type="submit">Ganti password</button>
    </form>
<?php endif;

admin_footer();
