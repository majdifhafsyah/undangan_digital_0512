# Undangan Digital Pernikahan — Maroon & Emas

Website undangan pernikahan + dashboard mempelai. Dibuat dengan PHP + SQLite,
tanpa framework, tanpa database MySQL, dan tanpa instalasi tambahan.

## Fitur

**Halaman tamu**

- Sampul dengan nama tamu sesuai link pribadi, tombol "Buka Undangan", musik latar
- Kutipan/ayat, profil kedua mempelai & orang tua, Instagram
- Hitung mundur + "Simpan ke Kalender" (Google Calendar)
- Rangkaian acara (akad, resepsi, dll) + tombol Google Maps
- Cerita kami (timeline), galeri foto dengan tampilan perbesar
- Amplop digital: rekening/e-wallet dengan tombol salin, QRIS, alamat kirim kado
- Konfirmasi kehadiran (RSVP) + jumlah orang, ucapan & doa yang tampil langsung
- Pratinjau link di WhatsApp memakai foto sampul
- Galeri slider: geser dengan jari, titik penanda, tombol panah di laptop, geser otomatis, layar penuh yang bisa digeser
- Animasi halus (otomatis lebih ringan di HP spesifikasi rendah, mati jika "kurangi animasi" aktif)
- Foto otomatis dibuatkan versi kecil (`uploads/thumbs`) agar cepat dibuka

**Dashboard mempelai (`/admin`)**

- Isi semua data undangan, upload foto (otomatis diperkecil) & musik MP3
- Kelola acara, galeri, cerita, rekening, QRIS, alamat kado
- Atur titik fokus setiap foto (galeri, sampul, mempelai) atau pilih "Tampilkan utuh" agar tidak terpotong
- Daftar tamu: tambah satu per satu atau tempel banyak sekaligus dari Excel
- Setiap tamu mendapat link pribadi, tombol **Kirim WA** dengan pesan otomatis
- Status per tamu: terkirim / sudah dibuka (berapa kali) / hadir / tidak / ragu
- Ringkasan jumlah tamu hadir, kelola ucapan (sembunyikan/hapus)
- Unduh daftar tamu & ucapan sebagai CSV (bisa dibuka di Excel/Google Sheets)
- Template pesan WhatsApp bisa diubah, tampilkan/sembunyikan tiap bagian

## Kebutuhan hosting

- PHP **8.1 atau lebih baru** dengan ekstensi `pdo_sqlite` (umumnya sudah aktif di hosting cPanel)
- Disarankan web server Apache/LiteSpeed (file `.htaccess` dipakai untuk melindungi folder data)
- HTTPS (SSL) aktif — hampir semua hosting menyediakan SSL gratis

## Cara pasang (hosting cPanel)

1. **Ganti password admin.** Buka `config.php`, ubah `'gantipassword'` menjadi password Anda.
   Halaman admin tidak bisa dibuka selama password masih bawaan.
2. **Upload** seluruh isi folder ini ke `public_html` (atau ke subfolder/subdomain,
   misalnya `public_html/nadia-rizky`). Cara termudah: upload file ZIP lewat
   File Manager, lalu klik _Extract_.
3. Pastikan folder `data` dan `uploads` bisa ditulis (izin **755**; jika gagal, coba 775).
4. Buka `https://domainanda.com/admin`, masuk dengan password tadi.
5. Isi **Data Undangan**, **Acara**, **Amplop**, lalu **Tamu**.
6. Di menu **Pengaturan**, ganti password lagi (yang baru disimpan terenkripsi).
7. Uji: tambah diri Anda sebagai tamu, tekan **Kirim WA**, buka link-nya dari HP,
   isi RSVP, lalu cek apakah tercatat di dashboard.

## Cara kerja link tamu

- Link pribadi: `https://domainanda.com/?u=kode7hrf` — nama, waktu dibuka, dan RSVP tercatat ke tamu itu.
- Link umum dengan nama: `https://domainanda.com/?to=Keluarga+Besar+PT+ABC` — nama tampil, tapi tidak tercatat per tamu.
- Link tanpa parameter memakai sapaan default ("Bapak/Ibu/Saudara/i").
- Pembukaan oleh pratinjau WhatsApp/Telegram/Facebook tidak dihitung sebagai "dibuka".

## Keamanan & cadangan

- Database ada di `data/undangan.sqlite`. Folder ini diblokir lewat `.htaccess`.
  Jika hosting memakai **Nginx** (tidak membaca `.htaccess`), pindahkan database ke luar
  `public_html` lewat pengaturan `data_dir` di `config.php`.
- Folder `uploads` tidak bisa menjalankan file PHP; upload hanya menerima JPG/PNG/WEBP dan MP3.
- **Cadangkan** secara berkala: unduh file `data/undangan.sqlite` dan folder `uploads`.
- Login dibatasi 5 percobaan salah per 15 menit; ucapan dibatasi 10 kiriman per 10 menit per perangkat.

## Tips mengirim lewat WhatsApp

Kirim **satu per satu** menggunakan tombol Kirim WA. Mengirim ratusan pesan sekaligus
dari satu nomor (apalagi dengan aplikasi broadcast pihak ketiga) berisiko membuat
nomor diblokir WhatsApp. Lebih aman dicicil beberapa puluh pesan per sesi.

## Menjual sebagai jasa

Satu folder = satu pasangan. Untuk klien berikutnya, salin folder project yang masih
bersih (belum ada `data/undangan.sqlite` dan isi `uploads`) ke subdomain/folder baru,
lalu ganti password di `config.php`.

## Struktur file

```
index.php          halaman undangan untuk tamu
rsvp.php           penerima konfirmasi & ucapan
admin/index.php    dashboard mempelai
config.php         password awal & lokasi database
inc/               fungsi bersama (tidak bisa diakses langsung)
assets/            CSS, JavaScript, font (Cinzel & Lora, lisensi OFL)
uploads/           foto, QRIS, musik yang di-upload
data/              database SQLite (dibuat otomatis)
```
