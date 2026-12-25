# PPDKU CloudQMS — Security Specifications & Protocols

## 1. Data Minimisation & Visitor Privacy

PPDKU CloudQMS enforces strict privacy-by-design principles:
- **Zero Personal Identifiable Information (PII)**: The system does not request, collect, or store:
  - Identity Card numbers (No. Kad Pengenalan / MyKad)
  - Full visitor names
  - Phone numbers or email addresses
  - Residential addresses
  - Student names, school records, or academic details
- **Anonymous Session Tokens**: Visitors are identified solely by a 64-character cryptographically random token.
- **Hash-Only Database Storage**: The visitor token is hashed using SHA-256 (`visitor_token_hash`) before storage in SQLite. High-entropy visitor tokens are not stored as plaintext. Database access still exposes operational data and encrypted QR tokens; protect backups and APP_KEY.

---

## 2. Check-In Token Security & Physical Boundary

- **Cryptographic Randomness**: Daily check-in tokens are generated using Laravel's cryptographically secure random string generator (`Str::random(64)`).
- **Time-Bound Validity**: Check-in tokens expire automatically at 23:59:59 daily (`Asia/Kuala_Lumpur` timezone).
- **QR Token Requirement**: New ticket generation requires an active, unexpired check-in token. The public landing page (`/`) and ticket status URLs cannot create tickets. Token possession does not prove physical presence; a copied valid QR can be used remotely wherever the application is reachable.
- **Token Invalidation on Rotation**: Generating a new daily check-in session immediately revokes prior sessions, preventing stale QR reuse.

---

## 3. File Upload & Media Asset Security

The application allows administrators to upload custom TV audio chimes and display media (images/videos). Strict security safeguards are enforced:

### A. Custom Audio Uploads (`/admin/display-audio-upload`)
- **Strict Format Whitelist**: Only valid audio extensions and MIME types are accepted:
  - Formats: `mp3`, `wav`, `ogg`, `m4a`, `aac`
  - MIME types: `audio/mpeg`, `audio/wav`, `audio/ogg`, `audio/x-m4a`, `audio/aac`
- **File Size Cap**: Maximum file size is strictly capped at **10,240 KB (10 MB)**.
- **Private Storage**: Audio files are stored on the private local disk (`storage/app/private/custom-audio/`), completely isolated from the public web root (`public/`).
- **Binary Streaming Delivery**: Files are served through the public TV endpoint (`/display/custom-audio`). Keep sensitive audio out of TV materials.
- **Orphan File Cleanup**: Previous custom audio files are deleted only after the replacement metadata commits or when the administrator clicks *Padam Audio Tersuai*.

### B. TV Display Materials (`/admin/display-materials`)
- **Images**: Content-detected MIME whitelist `jpg,jpeg,png,webp,gif`.
- **Videos**: Content-detected MIME whitelist `mp4,webm`.
- **PDFs**: Content-detected MIME whitelist `pdf`.
- **File size**: 51,200 KB (50 MB) application cap for each type, reduced to the configured PHP upload/request limit when lower. Create and replacement uploads use the same format and size rules; only new file materials require a file. PHP's total request cap also includes form fields. The upload and replacement labels show the effective file limit.
- **Text Announcements**: Escaped by default via Blade syntax (`{{ $material->body }}`) to prevent Cross-Site Scripting (XSS).
- **Counter display content**: The TV and its admin preview share a DOM renderer. Counter names, officer names, status notes, ticket values, and queue values are assigned as text, never parsed as HTML.

### C. Voice generation
- Public `/display/voice` requests require `event_id`, `ticket` (maximum 32 characters), and `counter` (maximum 5 alphanumeric characters). The event must be a real call/recall for that ticket and counter, in today's operational queue (`queue_date`, including audited carried tickets), with the ticket still CALLED or SERVING. See [the business-day policy](BUSINESS-DAY-POLICY.md).
- Speech is constructed from the stored ticket associated with the event. Random values, non-call events, and inactive historical calls do not reach a provider or create audio files.
- Public call voice and authenticated admin text samples share limits of 30 requests/minute per IP and 60 requests/minute across the application. Admin sample text is limited to 500 characters. These limits include cache hits and failed validation requests; tune them against real LAN display counts before the pilot.
- A 120-second per-audio cache lock prevents simultaneous generation of the same audio; a contending request waits at most 3 seconds. Repeated valid calls reuse the existing audio. F21 uses effective environment voice defaults, atomic cache writes, invalid/empty-file detection and seven-day retention.
- Public errors use generic Malay messages. Internal exception details are logged. The browser's local Malay speech path is preserved and does not require a provider.

---

## 4. Role-Based Access Control (RBAC) & Server-Side Authorization

All access permissions are strictly validated on the server:

| Role | Permitted Routes & Capabilities | Enforcement Mechanism |
|---|---|---|
| **Public / Visitor** | `/`, `/checkin/{token}`, `/queue/{token}`, `/queue/{token}/nilai`, `/nilai/{counter?}` | Rate limited; read-only status checks; ticket feedback limited to 1 per ticket; public `/nilai` anti-spam protected |
| **Counter Operator** | `/counter/{counter}`, `/counter/{counter}/next`, `/counter/{counter}/action/*`, `/counter/{counter}/status` | Server check: `User::canOperate($counterCode)`. Counter A cannot call or access Counter B. |
| **Administrator** | `/admin`, all sub-tabs, settings, materials, counters, ticket actions, TV controls | Server check: `User::isAdmin()`. Non-admins receive **403 Forbidden**. |

---

## 5. Rate Limiting & Abuse Prevention

Key endpoints are protected against brute-force and Denial-of-Service (DoS) attacks via Laravel route middleware:
- `throttle:login`: Protects the login endpoint (`/login`) against credential brute-forcing (5 attempts per minute).
- `throttle:checkin`: Limits repeated check-in page visits.
- `throttle:ticket-create`: Limits rapid ticket generation from the same IP address.
- **Public Desk Feedback Anti-Spam (`POST /nilai`)**:
  - `throttle:4,10` per IP (using verified `CF-Connecting-IP` real client IP behind Cloudflare) + 10-minute per-session cooldown (`feedback_last_submitted_at`).
  - Hidden honeypot field (`website`) silently drops automated bot submissions without writing to the database.
  - **Required** encrypted form-render timestamp (`_ft`): requests missing or tampering with `_ft` are rejected (`422`), blocking direct raw bot `POST` scripts; valid tokens submitted faster than 1 second (`< 1s`) are silently dropped.
  - Operating hours & counter status gate (Mon–Fri `07:30–17:30` MYT while counter is active/not closed; logged-in admins exempt for testing).
  - `X-Robots-Tag: noindex, nofollow` prevents search engines and crawlers from indexing `/nilai/*`.
  - **Recommended Cloudflare Edge WAF Rule (optional extra layer):** `URI Path starts with "/nilai" AND Country != "Malaysia (MY)"` → **Managed Challenge** (preferred over hard Block so local visitors using VPN/WARP/iCloud Private Relay are not locked out). Reduces residual automated bot/scanner risk from **Low (~2.0/10)** to **Very Low (~0.5/10)** with zero friction for Malaysian visitors.
- **Per-Ticket Feedback (`POST /queue/{token}/nilai`)**:
  - Requires valid unguessable visitor token (`visitor_token_hash`), `throttle:12,1`, ticket status in `CALLED`/`SERVING`/`COMPLETED`, and DB-enforced unique constraint on `queue_ticket_id` (1 rating per ticket).

---

## 6. Secrets & Environment Protection

- Application keys, session encryptions, and configuration parameters are loaded exclusively through `.env`.
- Database credentials and cryptographic keys are never committed to version control (`.gitignore` excludes `.env*`, SQLite files, private media, `storage/keys/` service-account JSON and `storage/backups/`).
- Passwords are securely hashed using bcrypt (`Hash::make()` / `password` cast).

---

## 7. Production Hardening Checklist

Production deployment (`qms.ppd-anda.edu.my` behind Cloudflare + Nginx + PHP-FPM):
- [x] Enforce HTTPS via reverse proxy (Nginx / Cloudflare) with `CF-Connecting-IP` real client IP restoration.
- [x] Enforce baseline HTTP security headers (`SecurityHeaders` middleware: `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`).
- [x] Run PHP-FPM processes under an unprivileged system user (`qms`).
- [ ] Configure Content Security Policy (CSP) headers.
- [ ] Enable Cloudflare WAF Custom Rule for `/nilai` (`URI Path starts with "/nilai" AND Country != "MY"` → **Managed Challenge**).
- [ ] Restrict SSH access with public key authentication and disabled password login.
- [ ] Schedule automated daily offsite encrypted database backups.

## LAN backup and recovery

[The operating procedure](LAN-OPERATIONS-AND-RECOVERY.md) requires maintenance for a consistent database/media bundle. Configuration and service-account JSON are encrypted with a separate passphrase; the database and media in the bundle remain readable and require private storage/ACLs. Restore rejects existing or operational target directories and verifies authenticated file hashes before writing. Never regenerate APP_KEY or reseed during recovery.
