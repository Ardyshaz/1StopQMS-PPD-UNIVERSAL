# PPDKU CloudQMS — Roadmap

## Phase 1 — Local MVP & Enhanced Operations (Completed)

- [x] Laravel 13 + Blade + Tailwind CSS + SQLite architecture
- [x] Anonymous visitor check-in with temporary random QR token and midnight expiry
- [x] High-entropy, read-only secret visitor status token (`/queue/<hash>`)
- [x] Kaunter A (Sekolah Rendah) & Kaunter B (Sekolah Menengah) daily sequence queues with concurrency locking
- [x] Role-based authentication and server-side authorization (Admin, Counter A, Counter B)
- [x] **Lobby TV Display 2.0**:
  - [x] Dark Mode High-Tech Chamber layout with glassmorphism and pulsing call beacon
  - [x] Digital clock with real-time Malaysia time and live broadcast indicator
  - [x] Continuous broadcast ticker bar with official PPDKU announcements
  - [x] Media rotation stage supporting image adverts, silent video playback (up to 50MB), and text notices
  - [x] Urgent Flash Announcement alert banner
- [x] **Admin TV Control Panel (`/admin#tv-control`)**:
  - [x] Live ticker text editor with fast preset buttons (*Waktu Pejabat*, *Peringatan Dokumen*, *Standard Greeting*)
  - [x] Instant flash announcement activator/deactivator
  - [x] 4 Chime loceng modes: *Harmoni 2-Nada (Default)*, *Nada Tunggal*, *Fail Audio Tersuai*, *Bisu*
  - [x] Custom audio file uploader (`mp3,wav,ogg,m4a,aac` up to 10MB) with in-admin audio sample player and deletion
  - [x] Malay Text-to-Speech voice call switch (*Web Speech API*)
- [x] **Modul Pengurusan Kaunter & Pegawai Bertugas (`/admin#counter-management`)**:
  - [x] Kaunter A & B configuration forms (Counter name, officer on duty name, service category, handled tasks)
  - [x] Operational status control: `OPEN` (Beroperasi), `PAUSED` (Sedang Rehat), `CLOSED` (Ditutup)
  - [x] Custom status notes (e.g., *Waktu Rehat 1:00 PM - 2:00 PM*)
  - [x] Color theme selector and TV display order priority
  - [x] Toggle visibility on lobby TV display (Show/Hide)
  - [x] Direct staff portal links and login credential directory
  - [x] Support for registering additional counters (e.g., Kaunter C)
- [x] **Portal Petugas Kaunter (`/counter/{counter}`)**:
  - [x] Officer on duty banner and status badge
  - [x] Operator one-click status switcher (*⏸ Masuk Mod Rehat* / *▶ Buka Semula Kaunter*)
  - [x] Next, Recall, Serving, Complete, and Skip action lifecycle
- [x] **Testing & Documentation**:
  - [x] 14 automated PHPUnit feature tests passing (153 assertions)
  - [x] Comprehensive local user manual (`doc/LOCAL-USER-MANUAL.md`)
  - [x] Updated system architecture, user flow, and security specifications

---

## Phase 2 — Realistic LAN Pilot Testing

- [ ] Run application bound to `0.0.0.0` on local host PC
- [ ] Connect physical smartphone to office Wi-Fi LAN
- [ ] Generate daily check-in QR code using the host PC's LAN IP address
- [ ] Scan QR with smartphone and verify anonymous ticket creation
- [ ] Test dual-counter concurrent operation from separate staff laptops
- [ ] Connect host PC / TV box to lobby TV via HDMI; test fullscreen mode and speaker audio
- [ ] Verify custom chime audio and Malay speech call synchronization

---

## Later Phases — Future Production Deployment (Post-Pilot)

- [ ] Migration from SQLite to MariaDB / PostgreSQL
- [ ] Deployment to dedicated Cloud VPS (e.g., Hetzner / Cloudflare)
- [ ] Domain configuration (`qms.ppd-anda.edu.my`) with SSL/TLS encryption
- [ ] Optional physical thermal ticket printer support
- [ ] Dedicated kiosk tablet mode with lock-down kiosk browser
- [ ] Advanced monthly/annual reporting and CSV/Excel export
