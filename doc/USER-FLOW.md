# User Flow & Operational Workflows — 1Stop QMS

## 1. Visitor Flow (Pelawat)

```
[Arrival at PPD Office]
       │
       ▼
[Scan Physical Daily QR Code]
       │
       ▼
[System Validates Daily Token] ──(Expired)──> [Display Expired Notice: Ask for Today's QR]
       │ (Valid)
       ▼
[Select Counter Category & Service]
  - Kaunter A: Sekolah Rendah
  - Kaunter B: Sekolah Menengah
  - Service: Pertukaran Murid / Penempatan Murid / Lain-lain
       │
       ▼
[System Generates Anonymous Queue Ticket]
  - Issues ticket number (e.g., A-001 or B-002)
  - Issues private high-entropy status URL (/queue/<token>)
       │
       ▼
[Visitor Queue Status Screen]
  - Displays current ticket number
  - Displays counter currently serving
  - Displays count of visitors ahead & estimated waiting range (recent service duration; pauses/data insufficiency shown)
  - Polls lightweight /queue/<token>/state with a connection indicator
       │
       ▼
[Ticket Called on Lobby TV Display]
  - Visual beacon flash + Counter chamber highlight
  - Chime sound playback (Harmonic / Single / Custom audio)
  - Malay TTS Voice: "Nombor giliran A-001, sila ke Kaunter A"
       │
       ▼
[Visitor Steps Forward to Counter]
```

> **Peraturan Keselamatan Pelawat:**  
> Laman utama `/` tidak mencipta tiket. Tiket memerlukan token QR aktif; pemilikan token tidak membuktikan kehadiran fizikal, dan QR yang disalin boleh digunakan jika aplikasi boleh dicapai. Pautan status tiket adalah capaian baca sahaja (*read-only*).

---

## 2. Counter Operator Flow (Petugas Kaunter)

```
[Staff Login at /login]
       │
       ▼
[Open Counter Portal: /kaunter/A or /kaunter/B]
       │
 ┌─────┴───────────────────────────────────────────────────────┐
 │ Operational Status Switcher:                                 │
 │  - [▶ Buka Semula Kaunter]                                  │
 │  - [⏸ Masuk Mod Rehat] (Sets PAUSED + Officer Break note)    │
 │  - [✕ Tutup Kaunter]    (Sets CLOSED)                       │
 └─────┬───────────────────────────────────────────────────────┘
       │
       ▼
[Click "PANGGIL NOMBOR SETERUSNYA"]
  - First waiting ticket in queue transitions: WAITING ➔ CALLED
  - TV Display fires chime bell and voice call
       │
       ├─────────────────────────────────┐
       │ (If visitor delayed)            │ (Visitor arrives)
       ▼                                 ▼
[Click "ULANG PANGGILAN"]        [Click "MULA MELAYAN"]
  - Fires chime + voice again     - Status transitions: CALLED ➔ SERVING
       │                                 │
       │                                 ▼
       │                         [Service Conducted]
       │                                 │
       │ (Visitor absent)                ▼
       ├────────────────────────> [Click "SELESAI"]
       ▼                          - Status transitions: SERVING ➔ COMPLETED
[Click "LANGKAU"]
  - Status transitions: CALLED ➔ SKIPPED
```

---

## 3. Admin TV Control & Broadcasting Flow

```
[Admin Logged In at /admin]
       │
       ├─────────────────────────────────────────────────────────────┐
       │                                                             │
       ▼                                                             ▼
[Panel Kawalan TV (#tv-control)]              [Pengurusan Kaunter (#counter-management)]
  │                                             │
  ├─► Ticker Text Editor                        ├─► Kad Status Langsung Kaunter A & B
  │   - Type custom announcement                │   - Lihat pegawai bertugas & status
  │   - Or click fast presets:                  │   - Tindakan satu-klik: Buka/Rehat/Tutup
  │     [+ Waktu Pejabat]                       │   - Butang panggil semula pantas
  │     [+ Peringatan Dokumen]                  │
  │     [+ Standard Greeting]                   ├─► Borang Konfigurasi Terperinci
  │                                             │   - Nama Kaunter / Tajuk Khidmat
  ├─► Flash Announcement Banner                 │   - Nama Pegawai Bertugas
  │   - Type urgent flash text                  │   - Kategori & Perincian Urusan
  │   - Toggle Active / Inactive                │   - Status Operasi (OPEN/PAUSED/CLOSED)
  │   - Instantly shows on top of TV screen     │   - Nota Status (cth: Waktu Rehat)
  │                                             │   - Tema Warna Aksen
  ├─► Audio & Chime Configuration               │   - Checkbox: Paparkan di Skrin TV
  │   - Select chime mode:                      │
  │     * Harmoni 2-Nada (Default)              └─► Direktori Kredensial Log Masuk
  │     * Nada Tunggal                              - Senarai login petugas & URL operasi
  │     * Fail Audio Tersuai
  │     * Bisu
  │   - Toggle Malay Speech Synthesis (TTS)
  │
  └─► Custom Audio Manager
      - Upload audio file (MP3/WAV/OGG/M4A/AAC, max 10MB)
      - Click "▶ Mainkan Fail Audio Tersuai" to test
      - Click "Padam Audio Tersuai" to reset
```

---

## 4. Lobby TV Lifecycle (`/display`)

1. **Inisialisasi**: TV dibuka pada pelayar; petugas klik *"Aktifkan audio & skrin penuh"*.
2. **Polling Data**: Polling `/display/state` setiap ~1.5 saat untuk mengesan perubahan nombor, status kaunter, teks ticker, dan sepanduk kilat.
3. **Panggilan Baharu**: Mengesan `latest_call_id`. Apabila tiket dipanggil:
   - Kotak kaunter chamber memulakan animasi denies (*beacon pulse*).
   - Memainkan audio chime terpilih (*Harmoni*, *Nada Tunggal*, atau *Fail Audio Tersuai*).
   - Memainkan suara seruan Bahasa Melayu selepas chime selesai.
4. **Giliran Bahan Hebahan**: Carousel memaparkan poster imej, video taklimat tanpa suara, dan mesej teks secara bergilir-gilir di pentas kiri TV.
