# 1Stop QMS — Panduan Pembangunan Tempatan & Operasi

Sistem Pengurusan Giliran Tanpa Nama (Anonymous Queue Management System) berasaskan **Laravel 13.x + PHP 8.3+ + SQLite (WAL) + Tailwind CSS/Vite**, dibangunkan khusus untuk Pejabat Pendidikan Daerah (PPD) dan kaunter perkhidmatan awam.

Sistem ini merangkumi modul lengkap:
- **Kiosk Check-In & Tiket Pelawat Tanpa Nama**: Check-in fizikal berasaskan kod QR berputar harian.
- **Paparan TV Korporat & Pro 2.0 (`/display`)**: Paparan skrin TV lobi beresolusi tinggi dengan rekabentuk korporat futuristik, maklumat pegawai bertugas, carousel hebahan (imej/video/teks), pita maklumat bergerak (running ticker), serta pengumuman audio seruan Bahasa Melayu.
- **Panel Kawalan TV (`/admin#tv-control`)**: Kawalan siaran langsung, suntingan running ticker dengan teks pratetap, hembusan pengumuman kilat (flash announcement banner), mod loceng chime (Harmoni 2-nada, nada tunggal, fail audio tersuai, bisu), dan muat naik fail audio seruan tersuai.
- **Modul Pengurusan Kaunter & Pegawai Bertugas (`/admin#counter-management`)**: Konfigurasi semua kaunter, nama pegawai bertugas, kategori perkhidmatan, urusan yang dikendalikan, mod operasi (Beroperasi / Sedang Rehat / Ditutup), pautan terus dan direktori akaun staf, serta kawalan keterlihatan di TV.
- **Portal Petugas Kaunter (`/kaunter/{kod}`)**: Antaramuka pantas staf untuk memanggil giliran, ulang panggil, mula melayan, langkau, selesai, serta kawalan satu-klik mod rehat pegawai.

Untuk deployment VPS `qms.ppd-anda.edu.my`, rujuk [Google Workspace dan Staff Access](GOOGLE-WORKSPACE-DEPLOYMENT.md). Login staf menggunakan Google Workspace MOE yang diluluskan secara eksplisit; laluan kiosk, status giliran dan paparan TV kekal awam.

## Status operasi & dokumentasi teknikal

- **Kiosk Utama (Linux — Debian 12/13 XFCE):** [`linux-connector/`](../linux-connector/README.md) — Node.js tanpa kebergantungan npm, cetakan terus USB ESC/POS (`/dev/usb/lp0`) lengkap dengan logo raster (`python3-pil`), Microsoft Edge untuk suara Melayu percuma **Yasmin**, serta 2 pintasan dual-screen (`Ticket Kiosk` VGA + `Paparan Tiket` HDMI).
- **Kiosk Sandaran (Windows 10/11 / Surface):** [`surface-connector/`](../surface-connector/README.md) — PowerShell Windows Print Spooler + Pereka Resit (`/designer`).
- **Dokumen Teknikal Lain:** [Architecture](ARCHITECTURE.md) · [User Flow](USER-FLOW.md) · [Business Day Policy](BUSINESS-DAY-POLICY.md) · [Initialization & Counters](INITIALIZATION-AND-COUNTERS.md) · [LAN Operations & Recovery](LAN-OPERATIONS-AND-RECOVERY.md) · [Security](SECURITY.md) · [Local User Manual](LOCAL-USER-MANUAL.md) · [Roadmap](ROADMAP.md).

---

## Kaunter Awal dan Kaunter Tambahan

Inisialisasi menyediakan **A — Sekolah Rendah** dan **B — Sekolah Menengah** jika belum wujud. Maklumat pegawai ditetapkan oleh pentadbir. Kaunter tambahan, termasuk **C**, boleh didaftarkan dalam Pengurusan Kaunter; tiket, portal petugas dan data TV menggunakan katalog kaunter yang sama.

---

## Had Skop Pembangunan Tempatan (Local-only boundary)

Bahagian ini hanya terpakai untuk pemasangan pembangunan atau ujian pada PC tempatan (Laragon/PHP tempatan). Produksi QMS kini berada di `qms.ppd-anda.edu.my`; jangan jadikan pelayan pembangunan tempatan sebagai salinan produksi atau dedahkannya ke internet awam. Operasi integrasi pencetak fizikal mesti menggunakan reka bentuk connector dalaman yang direkodkan dalam dokumen status ZY307Q.

---

## Panduan Pemasangan Pantas — Windows PowerShell

Buka tetingkap PowerShell dalam folder projek:

```powershell
cd C:\laragon\www\PPDKU_CloudQMS
$env:PATH = 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64;C:\laragon\bin\composer;' + $env:PATH
composer install
npm ci
if (!(Test-Path .env)) { Copy-Item .env.example .env }
if (Get-Content .env | Select-String '^APP_KEY=\s*$') { php artisan key:generate }
if (!(Test-Path database\database.sqlite)) { New-Item -ItemType File database\database.sqlite | Out-Null }
php artisan migrate
php artisan qms:initialize
npm run build
```

> **Perhatian:** Jangan jalankan `migrate:fresh --seed` semasa operasi harian kerana ia memadamkan rekod tiket dan sejarah pangkalan data. Gunakan `php artisan migrate` sahaja untuk migrasi baharu.

---

## Memulakan Pelayan Tempatan

Kekalkan tetingkap PowerShell ini dibuka semasa sistem beroperasi:

```powershell
cd C:\laragon\www\PPDKU_CloudQMS
$env:PATH = 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64;' + $env:PATH
php artisan serve --host=127.0.0.1 --port=8000
```

Untuk membenarkan capaian telefon pintar dan TV melalui Wi-Fi pejabat yang sama, jalankan dengan `--host=0.0.0.0`:

```powershell
php artisan serve --host=0.0.0.0 --port=8000
```

---

## Pautan & Antaramuka Sistem

Buka pautan berikut melalui pelayar web:

| Peranan / Paparan | URL Tempatan | Penerangan |
|---|---|---|
| Laman Kiosk Pelawat | `http://127.0.0.1:8000/` | Pintu masuk maklumat & panduan check-in |
| Log Masuk Staf | `http://127.0.0.1:8000/login` | Log masuk pentadbir dan petugas kaunter |
| Panel Pentadbiran | `http://127.0.0.1:8000/admin` | Panel kawalan TV, pengurusan kaunter & bahan hebahan |
| Portal Kaunter A | `http://127.0.0.1:8000/kaunter/A` | Kawalan panggilan Kaunter A (Sekolah Rendah) |
| Portal Kaunter B | `http://127.0.0.1:8000/kaunter/B` | Kawalan panggilan Kaunter B (Sekolah Menengah) |
| Skrin Paparan TV | `http://127.0.0.1:8000/display` | Paparan TV lobi korporat (fullscreen + audio seruan) |

---

## Akaun Pentadbir dan Petugas

Tiada akaun atau kata laluan lalai. Selepas migrasi, jalankan `php artisan qms:initialize` dalam terminal interaktif. Masukkan nama, e-mel dan kata laluan pentadbir pertama (sekurang-kurangnya 12 aksara, huruf besar/kecil dan nombor), kemudian sahkan kata laluan. Input kata laluan disembunyikan dan tidak diterima sebagai argumen arahan.

### Akaun ujian lama (pangkalan data desktop sedia ada sahaja)

Akaun berikut datang daripada seeder versi lama dan mungkin masih wujud pada pangkalan data desktop yang telah diseed sebelum commit `acac8b0`. Cuba akaun ini jika desktop tersebut masih menggunakan pangkalan data lama:

| Peranan | E-mel / nama pengguna | Kata laluan |
|---|---|---|
| Pentadbir | `admin@local.test` | `password` |
| Petugas Kaunter A | `countera@local.test` | `counter123` |
| Petugas Kaunter B | `counterb@local.test` | `counter123` |

Akaun ini tidak dicipta oleh kod atau seeder terkini dan bukan login untuk pemasangan baharu. Jika akaun tersebut tiada atau kata laluannya berbeza, gunakan akaun yang telah disediakan pada desktop; jangan jalankan seeder lama kerana ia boleh menukar kata laluan akaun sedia ada.

Untuk menyediakan petugas kaunter yang telah didaftarkan:

```powershell
php artisan qms:staff petugas.c@example.org C --name="Petugas C"
```

Gunakan e-mel sebenar dan kata laluan yang dimasukkan semasa penyediaan. Arahan berulang mengekalkan akaun, kata laluan, kaunter dan jujukan sedia ada. Seeder operasi hanya melengkapkan kaunter/jujukan yang belum wujud. Demo seed berasingan hanya dibenarkan pada pangkalan data local/testing yang kosong dan tidak mencipta akaun/kata laluan demo.

Jika menerima **403 Forbidden** di `/admin`, log keluar dan log masuk dengan akaun pentadbir yang telah diwujudkan. Arahan `composer run setup` asal adalah untuk pemasangan baharu sahaja; jangan jalankan pada pemasangan operasi kerana ia menjana semula APP_KEY. Gunakan migrasi dan arahan inisialisasi di atas untuk pemasangan sedia ada.

Panduan terperinci: [doc/INITIALIZATION-AND-COUNTERS.md](INITIALIZATION-AND-COUNTERS.md).

---

## Ciri-Ciri Utama Terkini (Versi 2.0)

1. **Paparan TV Korporat & Pro 2.0**:
   - Reka bentuk gelap moden (*Dark Mode High-Tech Chamber*) dengan kontras tinggi.
   - Jam digital masa nyata Malaysia + penunjuk status siaran langsung.
   - Panel bahan hebahan (gambar, video, dokumen PDF, teks makluman) berputar automatik dengan pilihan kategori, loop/bunyi video, dan saiz gambar.
   - Kotak nombor giliran gergasi dengan indikator giliran seterusnya & bilangan menunggu.
   - Lencana nama pegawai bertugas dan status operasi (*Beroperasi / Sedang Rehat / Ditutup*).
   - **Tema warna aksen per kaunter** (biru, zamrud, indigo, amber, rose, sian) yang membezakan setiap kaunter secara visual dan menyokong lebih daripada dua kaunter.
   - Pita bergerak (ticker bar) berterusan di bahagian bawah TV dengan teks rasmi PPDKU.
   - Sepanduk pengumuman kecemasan/kilat (*Flash Announcement Alert*).
   - **Mod Ringan** (`/display?lite=1`) untuk Android TV box / peranti berkuasa rendah.

2. **Panel Kawalan TV di Admin**:
   - Kemas kini teks pita bergerak secara langsung dengan 3 butang pilihan pratetap pantas (*Waktu Pejabat, Peringatan Dokumen, Standard Greeting*).
   - Pengaktifan pengumuman kilat segera yang dipaparkan di atas skrin TV.
   - Pilihan 4 mod bunyi chime: *Harmoni 2-Nada (Default)*, *Nada Tunggal*, *Fail Audio Tersuai*, dan *Bisu*.
   - Muat naik fail audio tersuai (*MP3, WAV, OGG, M4A, AAC*) sehingga 10MB dengan butang dengar sampel audio segera.
   - Suara seruan sebutan nombor giliran automatik Bahasa Melayu — pilihan **Suara Pelayar** (*Web Speech API*, percuma), **Azure Speech** (neural `ms-MY`, memerlukan akaun/kunci provider), **Google Cloud TTS** (neural, memerlukan akaun/service-account provider), atau **ElevenLabs** (neural; memerlukan kunci API).
   - **Tab "Skrip Suara AI"**: koleksi ayat makluman standard Bahasa Melayu (waktu rehat, dokumen, alu-aluan, kecemasan, dll.) dengan butang Uji dan Salin.

3. **Modul Pengurusan Kaunter & Pegawai Bertugas**:
   - Kemas kini nama kaunter, nama pegawai bertugas, kategori khidmat, dan urusan yang dikendalikan.
   - Kawalan status operasi kaunter: **Beroperasi (Hijau)**, **Sedang Rehat (Kuning)**, dan **Ditutup (Merah)**.
   - Nota status tambahan (contoh: *Waktu Rehat 1:00 PM - 2:00 PM*).
   - Pilihan menghidupkan atau menyembunyikan mana-mana kaunter pada skrin TV.
   - Direktori pautan terus petugas kaunter dan akaun log masuk staf.
   - Kawalan mod rehat pantas pada skrin petugas kaunter.

---

## Pengesahan & Ujian Automatik

Sistem dilengkapi dengan ujian automatik PHPUnit, termasuk regresi keselamatan, ketepatan giliran dan inisialisasi. Jalankan bila-bila masa untuk mengesahkan integriti aplikasi:

```powershell
php artisan test
npm run build
```

---

## Panduan Pengguna Lengkap

Sila rujuk dokumen terperinci di [doc/LOCAL-USER-MANUAL.md](LOCAL-USER-MANUAL.md) untuk panduan operasi fizikal, tatacara check-in QR, tetapan Wi-Fi LAN, audio TV, dan penyelesaian masalah.

## Batch 5 dan operasi LAN

Gunakan Node.js **20.19+ atau 22.12+** mengikut Vite yang dikunci; build semasa disahkan pada Node 24.14.1. Kekalkan Laravel 13, PHP 8.3 dan SQLite.

Tetapkan `VISITOR_BASE_URL` kepada origin IP/nama LAN yang telefon boleh capai (contoh `http://192.168.1.50:8000`), kemudian `php artisan config:clear`. Nama Laragon `ppdku_cloudqms.test` dengan underscore bukan origin DNS yang diterima validator; QR akan disekat sehingga URL LAN sah dikonfigurasi. QR yang disalin tidak membuktikan kehadiran fizikal.

Kaunter mempunyai kawalan operasi, penerimaan tiket baharu dan paparan TV berasingan. Hentikan penerimaan sahaja untuk menghabiskan barisan sedia ada. Anggaran pelawat ialah julat berasaskan tempoh servis terkini; rehat/data tidak mencukupi dipaparkan secara jelas. Sejarah 50 tiket setiap halaman boleh ditapis tanpa mengubah statistik hari operasi semasa.

- [Laporan Batch 5](BATCH-5-PRODUCTION-READINESS-2026-10-09.md)
- [Prosedur pembukaan, penutupan, backup dan recovery](LAN-OPERATIONS-AND-RECOVERY.md)
- [Checklist penerimaan browser/LAN/TV](PILOT-ACCEPTANCE.md)

Jalankan migrasi additive biasa selepas backup; tiada reset data atau penjanaan semula kunci. Pilot belum disahkan sehingga semakan peranti sebenar selesai.
