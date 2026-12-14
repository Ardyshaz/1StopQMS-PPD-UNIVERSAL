# PPDKU CloudQMS — System Architecture

## 1. Overview & Operational Boundary

PPDKU CloudQMS (1Stop QMS) is an anonymous, multi-counter queue management system tailored for the Pejabat Pendidikan Daerah Kinta Utara (PPDKU). It is built with **Laravel 13**, **PHP 8.3**, **SQLite**, and **Tailwind CSS / Vite**.

### Local-Only Boundary
The current phase runs on a single Windows host PC (or within an isolated office Wi-Fi LAN). It does not depend on:
- PPD internal servers (`10.135.118.254`)
- Production VPS / Cloudflare / Public DNS
- External SMS / WhatsApp / Telegram gateways

---

## 2. Logical Components

```
┌─────────────────────────────────────────────────────────────┐
│                    PPDKU CloudQMS Architecture              │
└─────────────────────────────────────────────────────────────┘

 [Visitor Mobile]          [Counter Operator]         [Admin Portal]
  - Scan daily QR           - Call next ticket         - TV Control Panel
  - Select service          - Recall / Serve / Skip    - Counter Settings
  - Live queue tracking     - Quick break/resume mode  - QR & Media Manager
         │                          │                         │
         ▼                          ▼                         ▼
┌────────────────────────────────────────────────────────────────────────┐
│                        Laravel 13 Application Router                   │
│  - VisitorController   - CounterController    - AdminController        │
│  - DisplayController   - QueueService         - CheckinService         │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│                   State Polling & Real-time Feeds                     │
│  - /display/state (Counters metadata, active calls, broadcast settings)│
│  - /display/calls (Incremental call events for chime & speech engine)  │
│  - /display/media (Active corporate slides, silent videos, notices)    │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│                      Lobby TV Display 2.0 Engine                       │
│  - Corporate High-Tech Dark Chamber layout                             │
│  - Continuous Running Ticker Bar (Makluman PPDKU)                      │
│  - Flash Announcement Alert Banner                                     │
│  - Hybrid Audio Engine (Chime synthesizer, Custom Audio, Malay TTS)    │
│  - Counter Officer on Duty & Break Status Pills                        │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│                       Data Layer (SQLite)                    │
│  - counters            - queue_tickets        - daily_sequences        │
│  - system_settings     - display_materials    - checkin_tokens         │
│  - queue_events        - users                                         │
└────────────────────────────────────────────────────────────────────────┘
```

---

## 3. Component Details

### A. Visitor Subsystem
- **Check-in Engine**: Validates cryptographically random temporary tokens embedded in daily QR codes. Enforces midnight expiry; possession of the QR token permits creation and does not prove physical presence.
- **Queue Tracker & Turn Alerts**: Provides visitors with a separate, high-entropy secret token (`/queue/<hash>`) — also printed as a compact native ESC/POS QR code on Kiosk thermal receipts — for read-only live status monitoring, optional sound/vibration/Notification/Wake-Lock turn alerts (`ahead <= 2` or `CALLED`), and one-time **1–5 emoji satisfaction rating** once `CALLED` / `SERVING` / `COMPLETED`.
- **Counter Desk Satisfaction QR (`/nilai/{counter?}`)**: Standalone 1–5 emoji feedback form for visitors who discard paper tickets, protected by multi-layer anti-spam controls.

### B. Counter Operator Subsystem (`/kaunter/{counter}`)
- **Queue Progression**: Implements strict state machine (`WAITING` ➔ `CALLED` ➔ `SERVING` ➔ `COMPLETED` / `SKIPPED`).
- **Operational Lifecycle**: Petugas can switch their counter status between `OPEN` (Beroperasi), `PAUSED` (Sedang Rehat), and `CLOSED` (Ditutup) directly from their interface, instantly updating the TV display.

### C. Lobby TV Display Engine (`/display`)
- **Visual Presentation**: Dark theme corporate chamber design with glassmorphism, glowing status dots, active call pulse animations, and real-time clock. Each counter card is styled by a configurable **color theme** (blue/emerald/indigo/amber/rose/cyan) via CSS variables, so the counter grid scales dynamically beyond the original two counters (auto-rows distribute up to 6 counters).
- **Lite / Kiosk Mode** (`/display?lite=1`): Disables heavy backdrop-filter blur and ambient background animations for low-end TV boxes.
- **Audio Pipeline**:
  1. **Loceng Chime**: Supports 4 selectable modes:
     - *Harmonic 2-Tone* (587Hz & 880Hz pure sine synthesis via Web Audio API)
     - *Single Chime* (660Hz standard bell tone)
     - *Custom Audio File* (Streams user-uploaded audio file from `/display/custom-audio`)
     - *Mute* (Silent mode)
  2. **Speech Synthesis**: Sequential Malay voice call (*"Nombor giliran A-001, sila ke Kaunter A"*) triggered seamlessly after chime playback. Interchangeable engines via `TtsService` (`/display/voice`), audio cached on disk for 7 days and streamed from `/display/voice/{hash}.mp3`:
     - **Local** — browser `speechSynthesis` (free, offline, no API key).
     - **Azure Speech** — neural `ms-MY` (Yasmin/Osman) via REST + SSML; provider credentials required; verify current billing/quotas.
     - **Google Cloud TTS** — neural `ms-MY` WaveNet/Standard voices (provider credentials/billing required); authenticates via service-account JSON key + short-lived OAuth token.
     - **ElevenLabs** — neural Malay TTS (API key). Falls back to local voice when no engine is configured.
- **Corporate Rotating Stage (Toggleable)**: Controlled globally via `system_settings.media_panel_enabled` (`POST /admin/display-media-panel`, default OFF). When enabled, `/display` switches live to a 3-column layout rotating uploaded images (contain/cover fit), muted/looping videos, PDF documents (full-screen with auto page-flip via Mozilla PDF.js), generated QR codes (`type=qr`), and text announcements with a slide progress bar.
- **Broadcast Ticker**: Continuous ticker bar with official district announcement text.

### D. Admin Control Center (`/admin`)
- **TV Control Panel**: Live preview, flash announcement activation, running ticker editor with presets, and audio engine management (including AI voice engine selection and Voice ID).
- **AI Voice Scripts**: Preset Malay announcement scripts (break, documents, greetings, emergency, closing) with instant test/synthesis and copy-to-clipboard.
- **Custom Audio Manager**: Validates (`mp3,wav,ogg,m4a,aac`), stores audio on local storage disk, provides immediate browser audio preview, and configures TV chime playback.
- **Counter Management Module**: Edits counter names, officer names, service categories, handled tasks, status notes, separate operating, intake and TV visibility flags, and color themes.
- **Physical QR Generator**: Issues and rotates daily physical check-in QR codes.
- **Performance Analytics & Reporting**: Real-time counter metrics, daily/weekly/monthly presets + month picker, multi-day daily trend chart, 1–5 emoji CSAT analytics, auto-titled A4 PDF reports, and range CSV exports (`/admin/analytics/export`, `/laporan/analytics/export`).

---

## 4. Database Schema

- **`counters`**: `code` (PK), `name`, `staff_name`, `service_type`, `status` (OPEN/PAUSED/CLOSED), `status_note`, `services_handled`, `is_active`, `accepting_tickets`, `tv_visible`, `color_theme`, `display_order`, `timestamps`.
- **`system_settings`**: `key` (PK), `value`, `timestamps`. Stores `ticker_text`, `flash_message`, `flash_active`, `chime_sound`, `voice_enabled`, `custom_audio_path`, `custom_audio_name`, `media_panel_enabled`.
- **`queue_tickets`**: `id`, `ticket_no`, `counter_code`, `service_type`, `status`, `visitor_token_hash`, `checkin_token_id`, `sequence_number`, `business_date` (original issue date), `queue_date` (operational day), `version`, `called_at`, `serving_at`, `completed_at`, `skipped_at`, `cancelled_at`, `timestamps`.
- **`display_materials`**: `id`, `type` (image/video/pdf/qr/announcement), `category`, `title`, `body`, `file_path`, `mime_type`, `duration_seconds`, `loop`, `muted`, `image_fit`, `is_active`, `sort_order`, `timestamps`.
- **`ticket_feedbacks`**: `id`, `queue_ticket_id` (nullable unique FK), `counter_code`, `rating` (1–5), `comment`, `source` (`ticket_qr` / `counter_qr`), `feedback_date`, `timestamps`.
- **`daily_sequences`**: `counter_code` (PK), `business_date`, `last_number`, `timestamps`.
- **`checkin_tokens`**: `id`, `token_hash`, `token_ciphertext`, `expires_at`, `revoked_at`, `use_count`, `last_used_at`, `timestamps`.
- **`queue_events`**: `id`, `queue_ticket_id`, `event_type`, `user_id`, `metadata`, `created_at`.
- **`users`**: `id`, `name`, `email`, `password`, `role` (admin/counter), `counter_code`, `timestamps`.

---

## 5. Portability & Future Production Path

All database operations use Eloquent ORM, DB transactions, and standard schema migrations. The LAN pilot uses SQLite. A future database change requires separate transaction, locking, aggregation and concurrency validation; it is not part of the authorized repair.

When transitioning to production VPS:
```
Internet ➔ Cloudflare (WAF/SSL) ➔ Hetzner VPS (Nginx + PHP-FPM) ➔ MariaDB
```
No dependencies exist on legacy internal server setups.
## LAN pilot repairs

See [Batch 5 report](BATCH-5-PRODUCTION-READINESS-2026-10-09.md) and [LAN operations and recovery](LAN-OPERATIONS-AND-RECOVERY.md). QueueService retains transactions, version checks and audited carry-forward. Visitor status uses bounded JSON polling; estimates use up to 50 completed service durations from seven days, with a three-sample minimum. Admin history is paginated and statistics aggregate the operational day independently of history filters.
