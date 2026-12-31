# 1Stop QMS — Universal Digital Queue Management System (PPD Edition)

[![Tests](https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL/actions/workflows/tests.yml/badge.svg)](https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL/actions/workflows/tests.yml)
[![Release](https://img.shields.io/github/v/release/Ardyshaz/1StopQMS-PPD-UNIVERSAL)](https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](composer.json)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](composer.json)
[![Database](https://img.shields.io/badge/SQLite-WAL-003B57?logo=sqlite&logoColor=white)](doc/ARCHITECTURE.md)

> **Open-source, white-label digital queue management system built for Malaysian District Education Offices (*Pejabat Pendidikan Daerah*, PPD) and public-sector service counters.**

[English Overview](#english-overview) · [Quick Start](#quick-start-local-development) · [Documentation](#documentation-index) · [Dokumentasi Bahasa Melayu](#dokumentasi-bahasa-melayu) · [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md)

---

## English Overview

**1Stop QMS** is a production-tested, self-hostable queue management platform built with **Laravel 13, PHP 8.3+, SQLite (WAL mode), Blade, and Tailwind CSS v4 (Vite)**. It enables public-sector service counters to run a complete paperless or thermal-ticket queue system on low-cost hardware with zero external database server overhead.

### Key Capabilities
- **Visitor Check-In (QR & Touch Kiosk):** Anonymous check-in via daily rotating QR codes or physical touchscreens, live mobile wait-time tracking (`/queue/{token}`), and audio/vibration call alerts.
- **Counter Staff Portal (`/kaunter/{code}` & `/laporan`):** Zero-reload AJAX queue controls (`Serve Next`, `Transfer`, `Recall Skipped`, `Break/Close`, keyboard shortcuts `N`/`R`/`C`) secured by **Google Workspace SSO (`@moe.gov.my`)** with explicit admin allowlisting.
- **Lobby TV Display (`/display`):** Full-screen corporate display with Active Call Spotlight, running ticker, flash announcements, ding-dong chime, and **Bahasa Melayu neural TTS** (free Microsoft Edge `Yasmin` voice on Linux & Windows, plus optional Azure Speech, Google Cloud TTS, and ElevenLabs).
- **Physical Thermal Kiosk Connectors:**
  - [**Linux Connector (`linux-connector/`)**](linux-connector/README.md) — Zero-dependency Node.js connector for Debian 12/13 & Ubuntu with direct ESC/POS printing over USB (`/dev/usb/lp0`), LAN TCP (`9100`), or CUPS, plus unattended dual-screen (VGA kiosk + HDMI TV) autostart.
  - [**Windows Connector (`surface-connector/`)**](surface-connector/README.md) — PowerShell bridge for Windows 10/11 tablets/PCs via Windows Print Spooler, with a visual **Receipt Designer (`/designer`)**.
- **Admin Analytics & Official Reporting (`/admin`):** Date-range infographics (pie charts, peak-hour graphs, counter comparisons), CSV exports, printable A6/A4 QR posters & standees, and 1-page official A4 PDF reports.
- **Customer Satisfaction (CSAT) & Survey Management (`/penilaian` & `/nilai`):** 1–5 emoji ratings via per-ticket QR codes or counter desk standees with configurable **1-Tap Quick Tags**, dedicated CSAT dashboard (admin full control + counter staff read-only), ticket wait/service time correlation, follow-up notes, audited archive/restore for test entries, and CSV/PDF CSAT exports.
- **Automated Verification:** 177 PHPUnit tests + 36 JavaScript tests running on in-memory SQLite (verified in GitHub Actions on PHP 8.3 & 8.4).

### Screenshots

![1Stop QMS Reception Desk Kiosk Setup — Tablet & Thermal Printer](doc/screenshots/kiosk-desk-setup.jpg)
*Illustrative office reception counter setup: touchscreen tablet running the 1Stop QMS ticket kiosk paired with an ESC/POS thermal receipt printer issuing QR queue tickets.*

| Lobby TV Display (`/display`) | Counter Staff Portal (`/kaunter/A`) |
| :---: | :---: |
| ![Lobby TV Display](doc/screenshots/tv-display.png) | ![Counter Staff Portal](doc/screenshots/counter-portal.png) |

| Visitor Public Status (`/`) | Official A4 Analytics Report (`/admin/report/pdf`) |
| :---: | :---: |
| ![Visitor Public Status](doc/screenshots/visitor-home.png) | ![Official A4 Analytics Report](doc/screenshots/analytics-report.png) |

| Thermal Receipt Designer (`/designer`) | Sample Printed 58mm Thermal Ticket with QR |
| :---: | :---: |
| ![Thermal Receipt Designer](doc/screenshots/receipt-designer.png) | <img src="doc/screenshots/printed-ticket-sample.png" alt="Sample Printed 58mm Thermal Ticket with QR" width="320"> |

### Tested Hardware & Production Devices

Verified in daily public-sector lobby operations:

| Category | Tested Hardware / Model | OS / Connection | Role & Connector |
| :--- | :--- | :--- | :--- |
| **Thermal Receipt Printer** | **ZYWELL ZY307Q** *(also compatible with EML POS-80C / standard 58mm & 80mm ESC/POS printers)* | Direct USB (`/dev/usb/lp0`) & LAN RAW TCP (`9100`) | Driverless ESC/POS ticket printing with raster crest logo & QR code |
| **Linux Kiosk & TV Host** | **Debian 13 (XFCE) Desktop PC** *(tested on Dell SFF)* | Debian 12/13 XFCE · VGA + HDMI dual-screen | Primary unattended kiosk + HDMI lobby TV via [`linux-connector/`](linux-connector/README.md) (Node.js, `xrandr`/`wmctrl`, Edge Malay neural TTS) |
| **Windows Kiosk Tablet** | **Microsoft Surface Go 2** | Windows 10/11 (Tablet / Edge Kiosk mode) · USB or LAN | Touchscreen ticket kiosk & `/designer` via [`surface-connector/`](surface-connector/README.md) (PowerShell + Windows Print Spooler) |
| **Optional LAN Touch Client** | **Apple iPad Mini** | iPadOS Safari (Add to Home Screen + Guided Access) | Wireless counter-top touch screen connected over LAN to the Debian connector |

### Quick Start (Local Development)

```bash
git clone https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL.git
cd 1StopQMS-PPD-UNIVERSAL
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan qms:initialize
php artisan test
php artisan serve
```

### Documentation Index

| Document | Description |
| :--- | :--- |
| [Architecture](doc/ARCHITECTURE.md) | System architecture, SQLite WAL concurrency, and component boundaries |
| [User Flow](doc/USER-FLOW.md) | End-to-end visitor, counter staff, TV display, and admin workflows |
| [Google Workspace SSO](doc/GOOGLE-WORKSPACE-DEPLOYMENT.md) | OAuth setup and explicit staff approval policy |
| [Initialization & Counters](doc/INITIALIZATION-AND-COUNTERS.md) | First-time bootstrap and dynamic counter management |
| [LAN Operations & Recovery](doc/LAN-OPERATIONS-AND-RECOVERY.md) | Local network QR origins, kiosk resilience, and recovery steps |
| [Security Architecture](doc/SECURITY.md) | Threat model, token scoping, and hardening notes |
| [Linux Kiosk Connector](linux-connector/README.md) | Debian 12/13 & Ubuntu thermal kiosk + HDMI TV setup |
| [Windows Kiosk Connector](surface-connector/README.md) | Windows 10/11 / Surface thermal kiosk & receipt designer |
| [Contributing](CONTRIBUTING.md) | How to contribute, run tests, and submit pull requests |
| [Changelog](CHANGELOG.md) | Release history (`v1.0.0` – `v1.2.0`) |

---

## Dokumentasi Bahasa Melayu

**Sistem pengurusan giliran moden khusus untuk Pejabat Pendidikan Daerah (PPD) di bawah Kementerian Pendidikan Malaysia.**

Dibina menggunakan **Laravel 13, PHP 8.3+, SQLite (WAL), Blade, Tailwind CSS v4 (Vite)**, lengkap dengan integrasi **Google Workspace MOE (`@moe.gov.my`)**, **Paparan TV Skrin Penuh + Suara Bahasa Melayu**, **Infografik & Laporan PDF A4 Rasmi**, serta **Kiosk Tiket Fizikal (Debian 12/13 & Windows)** untuk pencetak terma ESC/POS 58mm/80mm.

---

## Status Projek

- **Versi:** `v1.2.0` (Edisi Universal PPD — *White-Label Ready*)
- **Status:** Sedia Produksi (*Production-Ready*, diuji secara langsung dalam operasi harian pejabat PPD)
- **Keperluan Pangkalan Data:** SQLite (mod `WAL` aktif — tiada MySQL/MariaDB diperlukan)
- **Pengesahan Automatik:** 177 ujian PHPUnit + 36 ujian JavaScript
- **Lesen:** [MIT License](LICENSE)

---

## Ciri Utama

- **Pelawat (QR & Kiosk Fizikal):** Check-in tanpa nama melalui QR harian berputar atau skrin sentuh/kiosk fizikal, lihat bilangan menunggu masa nyata, terima amaran bunyi/getar di telefon (`/queue/{token}`), dan hantar **Penilaian 1–5 Emoji + Tag Pantas 1-Tap** melalui QR tiket atau standee meja kaunter (`/nilai/{kod}`).
- **Portal Petugas Kaunter (`/kaunter/{kod}`, `/laporan` & `/penilaian`):** Tindakan AJAX tanpa muat semula, `Selesai & Panggil Seterusnya`, `Pindah Kaunter`, `Panggil Semula Dilangkau`, `Kosongkan Menunggu`, pintasan kekunci (`N`, `R`, `C`), mod rehat/tutup kaunter, serta akses baca sahaja kepada **Prestasi Kaunter**, **Sejarah Giliran** (`/laporan`), dan **Penilaian CSAT** (`/penilaian`).
- **Papan Pemuka CSAT & Pengurusan Tinjauan (`/penilaian`):** Skor purata, indeks CSAT (4–5), kadar respon berbanding tiket selesai, korelasi masa tunggu/servis tiket, status semakan & nota susulan admin, arkib beraudit untuk rekod ujian/spam, kawalan tetapan tinjauan & tag 1-tap tanpa ubah kod, Pusat QR Standee A6/A4, serta eksport CSV & Laporan PDF CSAT A4.
- **Panel Pentadbir (`/admin` & `/admin/staff`):**
  - Pengurusan akses petugas Google Workspace MOE (`@moe.gov.my`).
  - Pengurusan kaunter (Kaunter A, B dan kaunter tambahan C, D, …).
  - **Infografik Analisis Visual** (carian julat tarikh, Carta Pai, Graf Jam Puncak, Trend Harian, Perbandingan Kaunter & Urusan) dan **Muat Turun Laporan PDF A4 Rasmi** (1 muka surat A4, muat penuh di desktop & telefon).
  - Poster QR & standee penilaian A6/A4 boleh cetak (`/admin/qr-poster`, `/admin/feedback-qr-poster`), eksport CSV, dan `Batal Kelompok` beraudit.
- **Paparan TV (`/display`):** Papan giliran skrin penuh + `Panggilan Terkini` (reset automatik tengah malam), *Active Call Spotlight* 4.8 saat, ticker makluman, pengumuman kilat, dan mod `/display?autostart=1`.
- **Suara Bahasa Melayu:** Suara neural percuma melalui **Microsoft Edge** (`Microsoft Yasmin Online (Natural)` di Windows & Linux), serta sokongan pilihan **Azure Speech**, **Google Cloud TTS**, dan **ElevenLabs**.
- **Kiosk Pencetak Terma (`linux-connector/` & `surface-connector/`):** Cetak terus ESC/POS + logo raster (Jata Malaysia) melalui USB (`/dev/usb/lp0`), LAN TCP (`9100`), atau Windows Print Spooler, lengkap dengan **Pereka Resit (`/designer`)** dan auto-sekat kaunter yang ditutup/rehat.

---

## Rujukan Pemboleh Ubah `.env` (Environment Variables)

Salin `.env.example` kepada `.env` dan isi nilai mengikut PPD anda:

| Pemboleh Ubah | Contoh Nilai | Penerangan |
| :--- | :--- | :--- |
| `APP_NAME` | `"1Stop QMS"` | Nama aplikasi |
| `APP_ENV` | `production` | Persekitaran (`local` / `production`) |
| `APP_KEY` | *(dijana `artisan key:generate`)* | Kunci penyulitan Laravel — **jangan tukar selepas operasi bermula** |
| `APP_DEBUG` | `false` | Wajib `false` pada server produksi |
| `APP_URL` | `https://qms.ppd-anda.edu.my` | URL rasmi sistem (HTTPS) |
| `VISITOR_BASE_URL` | `https://qms.ppd-anda.edu.my` | URL asas untuk kod QR pelawat |
| `QMS_ORG_MINISTRY` | `"Kementerian Pendidikan Malaysia"` | Nama kementerian pada kepala surat PDF |
| `QMS_ORG_NAME` | `"Pejabat Pendidikan Daerah Contoh"` | Nama penuh PPD pada TV, poster QR & laporan PDF |
| `QMS_ORG_SHORT_NAME` | `"PPD Contoh"` | Nama ringkas PPD pada bar navigasi & tajuk |
| `DB_CONNECTION` | `sqlite` | Enjin pangkalan data lalai |
| `DB_JOURNAL_MODE` | `WAL` | Mod serentak pantas untuk SQLite |
| `DB_SYNCHRONOUS` | `NORMAL` | Keseimbangan kelajuan & keselamatan transaksi |
| `SESSION_DRIVER` | `file` | Elak kesesakan tulis pada fail SQLite |
| `SESSION_LIFETIME` | `540` | Tempoh sesi (540 min = 9 jam syif pejabat) |
| `SESSION_SECURE_COOKIE` | `true` | Wajib `true` di bawah HTTPS |
| `CACHE_STORE` | `file` | Storan cache & rate limiter berasingan |
| `LOG_STACK` | `daily` | Putaran fail log harian automatik |
| `LOG_DAILY_DAYS` | `14` | Simpan log selama 14 hari |
| `LOG_LEVEL` | `warning` | Tahap log produksi |
| `GOOGLE_WORKSPACE_CLIENT_ID` | `xxxx.apps.googleusercontent.com` | Client ID OAuth daripada Google Cloud Console |
| `GOOGLE_WORKSPACE_CLIENT_SECRET` | `GOCSPX-xxxx` | Client Secret OAuth daripada Google Cloud Console |
| `GOOGLE_WORKSPACE_DOMAIN` | `moe.gov.my` | Domain e-mel staf yang dibenarkan log masuk |
| `AZURE_SPEECH_KEY` *(pilihan)* | *(kosong jika guna suara Edge)* | Kunci Azure Speech TTS jika mahu suara awan |
| `GOOGLE_APPLICATION_CREDENTIALS` *(pilihan)* | *(kosong jika guna suara Edge)* | Laluan fail JSON Service Account Google TTS |
| `ELEVENLABS_API_KEY` *(pilihan)* | *(kosong jika guna suara Edge)* | Kunci API ElevenLabs jika digunakan |

---

## Panduan Deployment Server Langkah Demi Langkah (Ubuntu / Debian VPS)

### Keperluan Server
- VPS Linux (minimum **2 vCPU, 2–4 GB RAM**, Ubuntu 22.04/24.04 atau Debian 12/13)
- **PHP 8.3+** dengan extension: `pdo_sqlite`, `sqlite3`, `mbstring`, `xml`, `curl`, `zip`, `bcmath`, `fileinfo`
- **Composer 2**, **Node.js 20+ / 22+**, **Nginx** (atau CloudPanel / Apache) dengan **HTTPS (SSL)**

### Langkah 1: Klon Repositori & Pasang Kebergantungan
```bash
git clone https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL.git /var/www/1stopqms
cd /var/www/1stopqms
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

### Langkah 2: Konfigurasi `.env` & Kunci Aplikasi
```bash
cp .env.example .env
nano .env
```
Isi sekurang-kurangnya `APP_URL`, `VISITOR_BASE_URL`, `QMS_ORG_NAME`, `QMS_ORG_SHORT_NAME`, `GOOGLE_WORKSPACE_CLIENT_ID`, dan `GOOGLE_WORKSPACE_CLIENT_SECRET`, kemudian jana `APP_KEY`:
```bash
php artisan key:generate
```

### Langkah 3: Cipta Pangkalan Data SQLite & Jalankan Migrasi
```bash
touch database/database.sqlite
php artisan migrate --force
```
*(Semua **18 migrasi** akan membina jadual `users`, `counters`, `queue_tickets`, `queue_events`, `daily_sequences`, `checkin_tokens`, `display_materials`, `system_settings`, `ticket_feedbacks` (termasuk pengurusan tinjauan & tag 1-tap), dan medan audit cetakan).*

### Langkah 4: Inisialisasi Pentadbir Pertama & Kaunter Asas (A & B)
Jalankan arahan inisialisasi interaktif (tiada akaun atau kata laluan lalai):
```bash
php artisan qms:initialize
```
Masukkan nama pentadbir (contoh: `Ahmad bin Abdullah`), e-mel MOE pentadbir (contoh: `ahmad.abdullah@moe.gov.my`), dan kata laluan sandaran (minimum 12 aksara). Arahan ini juga akan mencipta **Kaunter A (Sekolah Rendah)** dan **Kaunter B (Sekolah Menengah)** secara automatik.

### Langkah 5: Cache Produksi & Keizinan Folder
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache database
```
*(Gantikan `www-data` dengan pengguna PHP-FPM anda jika menggunakan CloudPanel/cPanel).*

### Langkah 6: Konfigurasi Google Cloud Console (SSO E-mel MOE)
1. Buka **Google Cloud Console → APIs & Services → Credentials → Create OAuth 2.0 Client ID (Web application)**.
2. Masukkan **Authorized redirect URI**:
   ```text
   https://qms.ppd-anda.edu.my/auth/google/callback
   ```
3. Salin `Client ID` & `Client Secret` ke dalam `.env`, kemudian jalankan `php artisan config:cache`.

### Langkah 7: Konfigurasi Backup SQLite Automatik Malam (Cron)
```bash
mkdir -p /var/backups/1stopqms
crontab -e
```
Tambah baris ini (backup automatik tanpa henti setiap malam jam 10:00 PM dan simpan 30 hari):
```cron
0 22 * * * sqlite3 /var/www/1stopqms/database/database.sqlite ".backup '/var/backups/1stopqms/qms-$(date +\%F).sqlite'" && find /var/backups/1stopqms -name "qms-*.sqlite" -mtime +30 -delete
```

---

## Pengurusan Staf & Kaunter (Contoh Nama Rekaan)

1. Log masuk sebagai Pentadbir di **`https://qms.ppd-anda.edu.my/login`** menggunakan akaun Google MOE pentadbir.
2. Buka menu **`Petugas`** (`/admin/staff`) untuk mendaftar petugas kaunter yang dibenarkan:
   - **Kaunter A (Sekolah Rendah):** `Siti binti Rahman` — `siti.rahman@moe.gov.my`
   - **Kaunter B (Sekolah Menengah):** `Mohd Faizal bin Ismail` — `faizal.ismail@moe.gov.my`
3. Sebaik didaftarkan, hanya e-mel MOE dalam senarai `/admin/staff` sahaja boleh log masuk. Petugas akan terus dibawa ke portal kaunter masing-masing (`/kaunter/A` atau `/kaunter/B`) dan turut mendapat akses baca sahaja ke **`/laporan`**.

*(Pilihan CLI jika mahu tambah petugas melalui terminal:)*
```bash
php artisan qms:staff siti.rahman@moe.gov.my A --name="Siti binti Rahman"
```

---

## Persediaan Kiosk Tiket Fizikal (Pencetak Terma 58mm / 80mm)

1. Jana token peranti kiosk sekali sahaja di server:
   ```bash
   php artisan qms:kiosk-token
   ```
2. Pilih platform PC Kiosk anda:
   - **Linux Desktop (Debian 12/13 XFCE — Disyorkan untuk PC lama):** Rujuk [`linux-connector/README.md`](linux-connector/README.md) (Node.js tulen, cetak USB ESC/POS `/dev/usb/lp0` tanpa driver + logo raster + Microsoft Edge untuk suara **Yasmin** percuma).
   - **Windows 10/11 (Tablet / PC Windows):** Rujuk [`surface-connector/README.md`](surface-connector/README.md).
3. Tukar logo di `public/images/ppdku-crest-cropped.png` dan `surface-connector/public/logo.png` jika PPD anda menggunakan jata/logo tersendiri.

---

## Kemas Kini Daripada Keluaran Baharu (`git pull`)

Apabila versi baharu dilepaskan ke repositori ini, jalankan di server anda (tanpa memadam data atau `.env`):

```bash
cd /var/www/1stopqms
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

> **Amaran:** Jangan sekali-kali jalankan `php artisan migrate:fresh` atau `php artisan key:generate` pada pemasangan yang sudah beroperasi.

---

## Peta Laluan Aplikasi

| Skrin | Laluan | Akses |
| :--- | :--- | :--- |
| Laman Pelawat & Semakan Menunggu | `/` | Awam |
| Check-In QR Pelawat | `/checkin/{token}` | Awam (QR harian) |
| Status Tiket Pelawat & Penilaian QR Tiket | `/queue/{token}` | Awam (token tiket) |
| Penilaian Kepuasan (QR Standee Meja Kaunter) | `/nilai` / `/nilai/{kod}` | Awam (waktu operasi) |
| Paparan TV Lobi | `/display` (`?autostart=1` untuk Linux TV) | Awam |
| Log Masuk Staf / Admin | `/login` | Google MOE |
| Portal Operasi Kaunter | `/kaunter/{kod}` | Staf Kaunter & Admin |
| Laporan & Sejarah Petugas (Baca Sahaja) | `/laporan` | Staf Kaunter & Admin |
| Papan Pemuka CSAT & Pengurusan Tinjauan | `/penilaian` | Admin (penuh) / Staf (baca sahaja) |
| Laporan PDF CSAT A4 Rasmi | `/penilaian/pdf` | Admin / Staf |
| Panel Pentadbir & Infografik | `/admin` | Admin Sahaja |
| Pengurusan Akses Petugas MOE | `/admin/staff` | Admin Sahaja |
| Laporan PDF A4 Rasmi | `/admin/report/pdf` / `/laporan/pdf` | Admin / Staf |
| Semakan Kesihatan Server | `/up` | Awam (Uptime Monitor) |
