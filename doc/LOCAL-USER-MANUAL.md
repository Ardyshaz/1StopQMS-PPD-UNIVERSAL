# Manual Pengguna Tempatan — 1Stop QMS (PPDKU CloudQMS)

Manual komprehensif ini disediakan untuk membimbing pentadbir dan petugas kaunter Pejabat Pendidikan Daerah Kinta Utara (PPDKU) dalam mengendalikan prototaip sistem giliran tempatan pada komputer Windows dan rangkaian LAN pejabat.

---

## 1. Pautan dan Alamat Sistem

### Capaian Tempatan pada Komputer Utama (Host PC)

| Antaramuka | Pautan URL | Keterangan |
|---|---|---|
| **Laman Kiosk Pelawat** | `http://127.0.0.1:8000/` | Halaman selamat datang dan panduan imbas QR |
| **Log Masuk Staf** | `http://127.0.0.1:8000/login` | Portal log masuk rasmi petugas dan pentadbir |
| **Panel Pentadbiran (Admin)** | `http://127.0.0.1:8000/admin` | Panel pengurusan penuh (Kawalan TV, Kaunter, Bahan, QR, Statistik) |
| **Panel Kawalan TV** | `http://127.0.0.1:8000/admin#tv-control` | Konfigurasi teks pita bergerak, pengumuman kilat & audio TV |
| **Pengurusan Kaunter** | `http://127.0.0.1:8000/admin#counter-management` | Tetapan pegawai bertugas, urusan, status operasi & pautan |
| **Kaunter A — Sekolah Rendah** | `http://127.0.0.1:8000/kaunter/A` | Skrin operasi petugas Kaunter A |
| **Kaunter B — Sekolah Menengah** | `http://127.0.0.1:8000/kaunter/B` | Skrin operasi petugas Kaunter B |
| **Skrin Paparan TV** | `http://127.0.0.1:8000/display` | Paparan TV lobi utama (resolusi penuh + audio seruan) |
| **Skrin Paparan TV (Mod Ringan)** | `http://127.0.0.1:8000/display?lite=1` | Paparan TV tanpa kesan latar (untuk Android TV box / peranti berkuasa rendah) |

### Pautan Khusus & API Sistem
- **Check-in Fizikal**: `http://127.0.0.1:8000/checkin/<token-aktif>` — Token dijana setiap hari oleh Admin melalui kod QR.
- **Semakan Status Tiket**: `http://127.0.0.1:8000/queue/<token-status>` — Pautan unik yang dijana sejurus tiket diambil oleh pelawat.
- **Fail Audio Tersuai**: `http://127.0.0.1:8000/display/custom-audio` — Pautan penstriman fail audio chime yang dimuat naik admin.
- **Status Masa Nyata TV**: `http://127.0.0.1:8000/display/state` — Pangkalan data JSON langsung untuk skrin TV.

---

## 2. Akaun Petugas dan Pentadbir

Tiada kata laluan lalai. Pentadbir pertama disediakan selepas migrasi menggunakan `php artisan qms:initialize`. Kata laluan dimasukkan dan disahkan secara tersembunyi dalam terminal (minimum 12 aksara, huruf besar/kecil dan nombor).

Selepas kaunter didaftarkan dalam Pengurusan Kaunter, sediakan akaun petugas dengan:

```powershell
php artisan qms:staff petugas.c@example.org C --name="Petugas C"
```

Gantikan e-mel contoh dengan e-mel petugas sebenar. Petugas hanya boleh mengendalikan kaunter yang ditetapkan; pentadbir boleh mengendalikan semua kaunter. Penyediaan berulang tidak menetapkan semula kata laluan atau penugasan. Nama pegawai paparan dan akaun log masuk adalah maklumat berasingan.

Rujuk [panduan inisialisasi dan kaunter](INITIALIZATION-AND-COUNTERS.md) untuk pemasangan baharu, seeding selamat dan penambahan Kaunter C.

> **Nota Keselamatan & Ralat 403:**  
> Jika anda melayari `/admin` dan menerima paparan **403 Forbidden**, ini menunjukkan pelayar sedang menyimpan sesi log masuk akaun kaunter. Untuk menyelesaikannya:
> 1. Pergi ke `http://127.0.0.1:8000/` dan klik butang **Log keluar** di bar atas kanan.
> 2. Buka `http://127.0.0.1:8000/login` dan log masuk menggunakan akaun pentadbir yang telah diwujudkan.

---

## 3. Menjalankan Sistem pada Rangkaian Wi-Fi / LAN Pejabat

Untuk membolehkan telefon pintar pelawat mengimbas QR dan TV memaparkan giliran tanpa wayar:

1. Dapatkan alamat IPv4 komputer utama dengan membuka PowerShell dan menaip `ipconfig` (contoh: `192.168.1.105`).
2. Mulakan pelayan Laravel dengan arahan:
   ```powershell
   php artisan serve --host=0.0.0.0 --port=8000
   ```
3. Buka pelayar web pada komputer Admin menggunakan alamat IP LAN tersebut:  
   `http://192.168.1.105:8000/admin`
4. **PENTING:** Jana kod QR check-in semasa membuka Admin melalui IP LAN. Kod QR yang terhasil akan mengandungi pautan `http://192.168.1.105:8000/checkin/...` yang membolehkan kamera telefon pelawat membuka sistem check-in secara lancar.

---

## 4. Aliran Kerja Pelawat Fizikal (Pengambilan Tiket)

1. Pelawat tiba di ruang lobi pejabat PPDKU.
2. Pelawat mengimbas kod QR check-in harian yang dipaparkan pada kiosk tablet atau dicetak di pintu masuk.
3. Skrin pelawat memaparkan antaramuka mesra telefon:
   - Ucapan selamat datang rasmi PPD Kinta Utara.
   - Pilihan kaunter berdasarkan katalog aktif yang dikonfigurasi, termasuk kaunter tambahan seperti **Kaunter C**.
   - Pilihan urusan daripada katalog bersama: *Pertukaran Murid*, *Penempatan Murid*, *Pendaftaran Sekolah* dan *Lain-lain*.
4. Pelawat menekan butang **AMBIL NOMBOR GILIRAN**.
5. Sistem menjana nombor giliran (contoh: `A-001` atau `B-002`) serta memaparkan status langsung:
   - Nombor tiket peribadi.
   - Nombor yang sedang dilayan sekarang di kaunter.
   - Bilangan orang yang sedang menunggu di hadapan.
   - Anggaran purata masa menunggu.
6. Pelawat boleh menyimpan pautan status tiket tersebut pada telefon untuk dipantau secara langsung semasa menunggu.
7. **Privasi Penuh:** Sistem tidak meminta nama, nombor kad pengenalan, nombor telefon, mahupun maklumat peribadi pelajar.

---

## 5. Aliran Operasi Petugas Kaunter (`/kaunter/{kod}`)

Petugas kaunter mengendalikan giliran pelanggan melalui antaramuka khusus:

1. **Memanggil Pelanggan Baharu**: Tekan **PANGGIL NOMBOR SETERUSNYA**. Nombor giliran teratas yang menunggu akan dipanggil (`CALLED`) dan skrin TV akan membunyikan loceng chime serta membuat pengumuman suara.
2. **Ulang Panggilan**: Jika pelanggan belum hadir ke kaunter selepas panggilan pertama, tekan **ULANG PANGGILAN** untuk membunyikan loceng dan seruan semula di TV.
3. **Mula Melayan**: Apabila pelanggan tiba di hadapan kaunter, tekan **MULA MELAYAN** (`SERVING`).
4. **Selesai Urusan**: Selepas perkhidmatan selesai diberikan, tekan **SELESAI** (`COMPLETED`).
5. **Langkau**: Jika pelanggan tidak hadir selepas panggilan diulang, tekan **LANGKAU** (`SKIPPED`).
6. **Pengurusan Mod Rehat Petugas**:
   - Petugas boleh menekan butang **Masuk Mod Rehat** apabila keluar makan/solat.
   - Status kaunter akan bertukar kepada *Sedang Rehat* dan dipaparkan secara langsung di skrin TV.
   - Apabila kembali ke kaunter, tekan **Buka Semula Kaunter** untuk menyambung tugas.

---

## 6. Pengendalian Skrin Paparan TV (`/display`)

1. Sambungkan komputer atau Android TV Box ke skrin TV lobi melalui kabel HDMI.
2. Buka pelayar web (Google Chrome / Microsoft Edge) ke alamat `http://127.0.0.1:8000/display` (atau pautan IP LAN).
3. **Aktifkan Audio & Skrin Penuh**: Klik butang biru *"Aktifkan audio & skrin penuh"* sekali selepas memuatkan halaman untuk melepaskan sekatan audio pelayar.
4. Skrin TV akan memaparkan komponen:
   - **Header Korporat**: Logo rasmi PPDKU, tarikh hari ini, jam digital masa nyata, dan penunjuk siaran hijau.
   - **Pentas Bahan Hebahan (Kiri)**: Memainkan carousel iklan gambar, video mp4 (dimainkan tanpa bunyi agar tidak mengganggu seruan), atau hebahan teks mengikut turutan.
   - **Chamber Kaunter (Kanan)**: Kotak futuristik bagi setiap kaunter yang memaparkan nama pegawai bertugas, nombor giliran gergasi, status panggilan (*DIPANGGIL / DILAYAN / BEROPERASI / SEDANG REHAT / DITUTUP*), giliran seterusnya, dan jumlah menunggu. Setiap kaunter memakai **tema warna aksen tersendiri** (biru, zamrud, indigo, amber, rose, atau sian) yang ditetapkan di panel Admin.
   - **Pita Maklumat Bergerak (Bawah)**: Ticker bergerak berterusan dengan makluman rasmi pejabat.
   - **Sepanduk Pengumuman Kilat**: Muncul di bahagian atas TV sekiranya Admin mengaktifkan hebahan segera.

> **Mod Ringan (Lite Mode) untuk Peranti Berkuasa Rendah:** Jika TV box berkuasa rendah (contohnya Android TV box bajet) mengalami kelipan atau kelewatan, gunakan `http://127.0.0.1:8000/display?lite=1`. Mod ini mematikan kesan latar bercahaya dan kabur latar untuk prestasi lebih lancar.

---

## 7. Modul Pentadbiran Panel Admin (`/admin`)

Panel Admin dibahagikan kepada 6 tab kawalan berkuasa:

### Tab 1: Panel Kawalan TV (`#tv-control`)
- **Pratonton Langsung Skrin TV**: Melihat apa yang sedang terpapar pada TV secara masa nyata.
- **Pengumuman Khas Segera (Flash Announcement)**: Taip mesej segera (contoh: *"Perhatian: Sesi taklimat bermula jam 2.30 petang di Bilik Mesyuarat Utama"*) dan klik **Aktifkan Pengumuman TV**.
- **Konfigurasi Teks Pita Bergerak (Running Ticker)**: Kemas kini teks maklumat bawah TV dengan pilihan pratetap pantas (*Waktu Pejabat, Peringatan Dokumen, Standard Greeting*).
- **Tetapan Audio & Mod Chime Loceng TV**:
  - *Harmoni 2-Nada (Default)*: Nada dwi-frekuensi Web Audio API (587Hz & 880Hz).
  - *Nada Tunggal*: Chime loceng standard (660Hz).
  - *Fail Audio Tersuai*: Memainkan fail audio mp3/wav yang dimuat naik pihak PPD.
  - *Bisu*: Tiada loceng dibunyikan.
- **Muat Naik Fail Audio Tersuai**:
  - Muat naik fail suara atau chime rasmi format MP3, WAV, OGG, M4A, AAC (maksimum 10MB).
  - Butang **`▶ Mainkan Fail Audio Tersuai`** untuk mendengar sampel bunyi serta-merta di admin.
  - Butang **`Padam Audio Tersuai`** untuk kembali ke mod lalai.
- **Suara Sebutan Bahasa Melayu (TTS)**: Pilihan mengaktifkan atau mematikan sebutan automatik *"Nombor giliran A-001 sila ke Kaunter A"*.
- **Enjin Suara AI**: Pilih antara empat enjin:
  - *Suara Pelayar* (Web Speech, percuma, tanpa konfigurasi).
  - *Azure Speech* (neural `ms-MY`, memerlukan akaun/kunci provider).
  - *Google Cloud TTS* (neural `ms-MY`, memerlukan service-account/billing provider).
  - *ElevenLabs* (neural, berkualiti tinggi; perlu kunci API).
  - Pilih suara Bahasa Melayu (untuk Azure: Yasmin/Osman; untuk Google: Wavenet A–D / Standard A–B), kemudian klik **Uji Suara AI** untuk mendengar sampel.

### Tab 2: Pengurusan Bahan Paparan TV (`#tv-materials`)
- **Suis Global Enable / Disable Panel Bahan Paparan**: Mengawal sama ada skrin TV (`/display`) memaparkan **papan giliran penuh** sahaja (*Disabled*, lalai) atau **giliran + ruangan bahan media** (*Enabled*, bertukar secara langsung tanpa muat semula skrin).
- Memuat naik **gambar** (JPG, PNG, WebP, GIF), **video** (MP4, WebM), **dokumen PDF**, **kod QR (pautan URL)**, atau **hebahan teks** melalui kotak **seret & lepas (drag-and-drop)** dengan pratonton serta-merta — had aplikasi 50MB, atau had PHP sebenar jika lebih rendah.
- **Kategori** pilihan untuk setiap bahan (cth: Pengumuman, Hebahan, Video Korporat).
- **Pilihan mengikut jenis bahan**:
  - Gambar: pilihan saiz **Muat penuh (Contain)** atau **Isi penuh (Cover - crop)**.
  - Video: pilihan **Loop berterusan** atau **main sekali**, serta **senyap** atau **dengan bunyi**.
  - PDF: dipaparkan **full-screen** dengan **auto-flip halaman** (satu halaman setiap tempoh tayangan, berulang).
- **Pratonton thumbnail** setiap bahan terus dalam senarai (gambar/video).
- **Edit bahan sedia ada** (butang *Edit*) — ubah tajuk, kategori, tempoh, atau ganti fail tanpa perlu padam & muat naik semula.
- Menyusun urutan paparan (▲/▼), mengaktifkan/menyahaktifkan bahan, atau memadam bahan.

### Tab 3: Pengurusan Kaunter & Pegawai Bertugas (`#counter-management`)
- **Kad Status Langsung**: Paparan ringkas status operasi setiap kaunter, nama pegawai bertugas, bilangan menunggu, dan pautan terus ke skrin petugas.
- **Tukar Status Pantas Satu-Klik**: Butang `Buka`, `Rehat`, `Tutup`, dan `Panggil Semula`.
- **Borang Konfigurasi Kaunter**:
  - Nama Kaunter / Tajuk Khidmat.
  - Nama Pegawai Bertugas (contoh: *Pn. Nurul Huda binti Ismail*).
  - Kategori Khidmat Utama.
  - Perincian urusan yang dikendalikan.
  - Status operasi dan nota rehat tambahan.
  - **Tema Warna Aksen**: Pilih antara *Biru Korporat*, *Hijau Zamrud*, *Indigo*, *Kuning Amber*, *Merah Rose*, atau *Sian*. Warna ini mengawal jalur aksen, nombor giliran, dan cip kaunter pada skrin TV — membolehkan setiap kaunter dibezakan secara visual. Sesuai apabila menambah lebih daripada dua kaunter.
  - Kotak pilihan: *Paparkan Kaunter Ini pada Skrin Paparan TV*.
- **Direktori Akses Petugas**: Jadual rujukan pantas pautan portal dan kredensial log masuk staf kaunter.

### Tab 4: QR Check-In & Tiket Kecemasan (`#qr-tickets`)
- **Jana Sesi Hari Ini**: Menjana kod QR check-in baharu yang sah sehingga tengah malam waktu Malaysia.
- **Cipta Tiket Kecemasan**: Digunakan oleh staf kaunter untuk menjana tiket secara manual sekiranya pelawat tidak membawa telefon pintar atau menghadapi masalah mengimbas QR.
- **QR Penilaian Kepuasan — Meja Kaunter (`/nilai/{counter}`)**: Pratonton QR secara langsung untuk setiap kaunter beserta butang **Salin Pautan** dan **Cetak Standee** bagi pengunjung yang ingin memberi penilaian 1–5 emoji walaupun tidak menyimpan tiket kertas.

### Tab 5: Prestasi Kaunter (`#counter-stats`)
- **Laporan Harian, Mingguan & Bulanan**: Pilihan pantas (*Hari Ini*, *Minggu Ini*, *Minggu Lepas*, *Bulan Ini*, *Bulan Lepas*) serta pemilih **Pilih Bulan** (`month`) dan julat tarikh tersuai.
- **Graf & Analitik**: Carta pai taburan status, beban mengikut jam (`08:00–17:00`), **Trend Giliran Harian** (hari beroperasi, purata tiket/hari & hari puncak), perbandingan kaunter, pecahan urusan, serta **Kepuasan Pelanggan (CSAT 1–5 Emoji)**.
- **Eksport Rasmi**: Muat turun **Laporan PDF (A4)** bertajuk automatik (*Harian / Mingguan / Bulanan*) dan **CSV Julat Tarikh** (`/admin/analytics/export`).

### Tab 6: Sejarah Giliran (`#ticket-history`)
- Sejarah 50 tiket setiap halaman dengan pengepala jadual melekat (*sticky header*), carian separa **Nombor Tiket**, serta penapis tarikh/asas hari operasi atau tarikh asal, kaunter, status, urusan dan muat turun CSV. Statistik kekal untuk hari operasi semasa.

### Tab Skrip Suara AI (`#voice-scripts`)
- Paparan **format panggilan giliran automatik** dan contoh ayat sebenar.
- Koleksi **ayat makluman standard Bahasa Melayu** yang kerap digunakan (Waktu rehat, Dokumen, Alu-aluan pagi/umum, Penutup hari, Kecemasan) dengan butang:
  - **Uji** — mainkan ayat melalui suara AI semasa (perlu enjin AI dipilih dan kunci API diset).
  - **Salin** — salin teks ayat ke papan keratan untuk kegunaan lain.

---

## 8. Konfigurasi Suara AI (Azure Speech / Google / ElevenLabs)

Sistem menyokong tiga enjin suara neural Bahasa Melayu selain Suara Pelayar. Semua menyimpan audio dalam cache selama 7 hari untuk mengelakkan panggilan API berulang.

### 8.1 Azure Speech

Azure Speech memerlukan akaun provider. Sahkan harga, kuota dan syarat billing semasa sebelum mengaktifkan suara cloud. Langkah konfigurasi:

1. Daftar akaun Azure percuma di [portal.azure.com](https://portal.azure.com).
2. **Create a resource** → cari **Speech** → pilih Pricing tier **`F0` (Free)** dan Region **`Southeast Asia`**.
3. Selepas resource siap, buka resource → **Keys and Endpoint** → salin **Key 1** dan **Region** (`southeastasia`).
4. Dalam fail `.env`, isi:
   ```
   AZURE_SPEECH_KEY=<Key 1 anda>
   AZURE_SPEECH_REGION=southeastasia
   AZURE_SPEECH_VOICE=ms-MY-YasminNeural
   ```
5. Di Panel Admin → **Panel Kawalan TV** → *Enjin Suara AI*, pilih **Azure Speech**, pilih suara (Yasmin/Osman), dan klik **Simpan**.
6. Klik **Uji Suara AI** untuk memastikan ia berfungsi.

Suara Bahasa Melayu Azure: `ms-MY-YasminNeural` (perempuan) dan `ms-MY-OsmanNeural` (lelaki).

### 8.2 Google Cloud TTS (Alternatif)

Google Cloud TTS memerlukan akaun provider dan konfigurasi billing. Sahkan harga/kuota semasa di console provider. Langkah konfigurasi:

1. Buka [console.cloud.google.com](https://console.cloud.google.com) dan buat projek baharu.
2. Enable API **Cloud Text-to-Speech**, enable billing, buat **Service Account** dengan peranan *Text-to-Speech User*, dan muat turun **JSON key**.
3. Letakkan fail JSON dalam folder projek (contoh: `storage/keys/gcp-tts.json`) dan isi `.env`:
   ```
   GOOGLE_APPLICATION_CREDENTIALS=storage/keys/gcp-tts.json
   GOOGLE_TTS_VOICE=ms-MY-Wavenet-A
   GOOGLE_TTS_LANGUAGE=ms-MY
   ```
4. Di Panel Admin → *Enjin Suara AI*, pilih **Google Cloud TTS**, pilih suara, dan klik **Simpan**.

### 8.3 ElevenLabs (Alternatif)

1. Dapatkan **API key** di [elevenlabs.io](https://elevenlabs.io) (Profile → API keys).
2. Tambah `ELEVENLABS_API_KEY` ke `.env`, pilih **Voice ID** suara Melayu.
3. Di Panel Admin → *Enjin Suara AI*, pilih **ElevenLabs** dan isi Voice ID.

> **Nota:** Tanpa konfigurasi, sistem kekal menggunakan Suara Pelayar (Web Speech) secara automatik — berfungsi serta-merta tanpa sebarang kunci API.

## 9. Arahan Penyelenggaraan Penting

Jalankan perintah ini di PowerShell folder projek mengikut keperluan:

```powershell
# Jalankan suite PHPUnit (keputusan semasa dalam laporan Batch 5)
php artisan test

# Mengemas kini pangkalan data tanpa memadam rekod
php artisan migrate

# Mengkompilasi fail frontend CSS & JS selepas suntingan
npm run build
```

> **Amaran:** Jangan jalankan `php artisan migrate:fresh --seed` pada pemasangan operasi atau recovery kerana arahan ini akan memadamkan keseluruhan rekod tiket dan sejarah giliran yang sedang berjalan.

## Operasi pilot LAN selepas Batch 5

Lihat [prosedur LAN dan recovery](LAN-OPERATIONS-AND-RECOVERY.md) dan [checklist penerimaan](PILOT-ACCEPTANCE.md). Tetapkan URL QR LAN sebelum menjana sesi. Bezakan **Aktifkan Operasi Kaunter**, **Terima Tiket Baharu** dan **Paparkan pada TV**: menghentikan tiket baharu membolehkan barisan sedia ada diteruskan; menyembunyikan TV tidak menutup kaunter. Kaunter tertutup/tidak aktif kekal menyimpan giliran dan perlu dibuka untuk panggilan baharu.
