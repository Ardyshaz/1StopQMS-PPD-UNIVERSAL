# Changelog

All notable changes to **1Stop QMS (Universal PPD Edition)** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [v1.2.0] — 2026-12-31

### Added
- **Dedicated CSAT & Survey Management Dashboard (`/penilaian`):** Full customer satisfaction analytics (average score, CSAT %, response rate vs completed tickets, source breakdown, counter comparison, daily trend, and top visitor tags) with full admin controls and read-only access for counter staff.
- **Feedback Inbox with Ticket Correlation:** Paginated visitor feedback inbox showing linked ticket number, service type, wait/service duration, filters (date presets, counter, score, QR source, review status, comment-only, search), admin follow-up status/notes, and audited archive/restore for test or spam entries.
- **1-Tap Quick Feedback Tags & Survey Settings:** Configurable 1-tap feedback tags on `/nilai` and `/queue/{token}`, plus admin controls for enabling/disabling feedback channels, customizing the survey prompt, and configuring operating hours without code edits.
- **CSAT Exports:** Dedicated CSV export (`/penilaian/export`) and official 1-page A4 CSAT Executive PDF report (`/penilaian/pdf`).

## [v1.1.2] — 2026-12-31

### Fixed
- **PHPUnit CI (`WeeklyMonthlyReportTest`):** Reused the test admin user instance in `test_monthly_report_detects_full_month_and_exports_range_csv` to prevent a duplicate `users.email` unique constraint failure.

## [v1.1.1] — 2026-12-25

### Added
- **QR Posters & Feedback Standees:** Added A6 (105×148mm) and A4 print size selector, responsive mobile viewport layout, single-screen mobile fit, counter theme-colored pill badge, and tighter standee copy.
- **Analytics & Monthly PDF Reports:** Displayed daily ticket counts above every operating-day bar, clarified daily trend X-axis date labels with legend, and compacted monthly A4 print layout to fit cleanly on one page.

### Improved
- **Visitor Ticket QR Feedback UX:** Added waiting hint, completed-state top focus, and stopped idle background polling on `/queue/{token}`.

### Fixed
- Fixed Blade `@else` typo in PDF KPI template and scrubbed remaining internal organization references.

## [v1.1.0] — 2026-12-14

### Added
- **Visitor Satisfaction Ratings & Anti-Spam Hardening (`/nilai` & per-ticket QR ratings):** 1–5 emoji ratings, per-ticket kiosk QR links, encrypted `_ft` form-render token validation, honeypot, and rate limiting.
- **Interactive Analytics Infographics & Weekly/Monthly Reports:** Upgraded counter performance and service breakdown to interactive infographics, 12-hour AM/PM hourly charts, weekly/monthly report presets, and official system-generated colophon footer on A4 PDF reports.
- **TV Display Enhancements:** Counter-colored recent call rows and badges on `/display`, TV media panel toggle, and Linux GPU hardware acceleration flags in `linux-connector/launch-tv.sh`.
- **CI:** Added JavaScript unit test suite (`node --test tests/js/*.test.mjs`, 36 tests) to GitHub Actions alongside PHPUnit.

## [v1.0.4] — 2026-12-14

### Added
- Open-source MIT `LICENSE`, `CONTRIBUTING.md`, `SECURITY.md`, and `CHANGELOG.md`.
- GitHub Actions CI workflow (`.github/workflows/tests.yml`) for PHPUnit and Vite build verification.
- GitHub Issue and Pull Request templates.
- Bilingual (English + Bahasa Melayu) overview, badges, quick-start guide, and documentation index in `README.md`.

### Changed
- Standardized package metadata in `composer.json` and cleaned up connector/local documentation headers for public open-source release.

## [v1.0.3] — 2026-12-09

### Improved
- Mobile 1-screen ticket pass fit for visitor status view (`/queue/{token}`).
- Guaranteed HDMI TV window placement on Debian dual-screen kiosks via `wmctrl`.

## [v1.0.2] — 2026-12-09

### Fixed
- Debian unattended dual-screen autostart reliability and removed desktop screen lock prompts for lobby kiosks.

## [v1.0.1] — 2026-12-09

### Added
- Bundled official `ding-dong.mp3` chime as the default lobby TV call alert.

## [v1.0.0] — 2026-12-09

### Added
- Initial Universal PPD Edition release: Laravel 13 + SQLite (WAL) queue management system.
- Visitor QR check-in, live mobile ticket status, counter staff portal with Google Workspace SSO, lobby TV display with Bahasa Melayu neural TTS, admin analytics & A4 PDF reporting, and Linux/Windows ESC/POS thermal kiosk connectors.
