<?php
/*
 * PENGATURAN AWAL — ubah sebelum di-upload ke hosting.
 *
 * 1. admin_password : password pertama untuk masuk ke /admin.
 *    Wajib diganti. Setelah login, password bisa diganti lagi
 *    dari menu Pengaturan (yang baru akan disimpan terenkripsi).
 *
 * 2. data_dir : folder tempat database disimpan. Default "data" di
 *    dalam folder project. Jika hosting mengizinkan, lebih aman
 *    diarahkan ke folder DI LUAR public_html, contoh:
 *    'data_dir' => '/home/namaakun/undangan-data',
 */
return [
    'admin_password' => 'gantipassword',
    'data_dir'       => __DIR__ . '/data',
    'max_upload_mb'  => 8,
];
