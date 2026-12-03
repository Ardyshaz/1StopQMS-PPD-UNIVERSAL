# LAN pilot acceptance record

Batch 5 adds automated verification; physical and browser checks below remain pending. Record tester, date, application version, URL, device/browser, screenshots or logs, and PASS/FAIL for each check. A passing build does not establish browser/audio/LAN readiness.

| Required check | Available evidence | Remaining acceptance |
| --- | --- | --- |
| 1. Fresh setup | InitializationTest, CounterCatalogueTest: isolated migrations, first admin login, repeat-safe provisioning and counter C | Repeat the documented install on a separate PC/environment |
| 2. Queue lifecycle | QueueWorkflowTest, QueueCorrectnessTest: issue/call/recall/serve/complete/skip/cancel | Visitor phone → staff → TV workflow with actual operators |
| 3. Concurrency/stale screens | QueueConcurrencyTest: real independent SQLite processes; stale snapshot and cancellation races; eight unique parallel visitors | Two staff tabs plus delayed visitor POST/retry at office load |
| 4. Availability/midnight | QueueCorrectnessTest, LiveOperationTest, ProductionReadinessTest: WAITING/CALLED/SERVING carry, stale version, availability and disabled intake | Keep real screens open across midnight; verify carry audit and no fresh replay |
| 5. Permissions/content | Upload/voice security, cross-counter/admin checks and literal DOM tests | Inject the test strings below in authorized fixture counters; inspect real TV and preview |
| 6. Phone QR/LAN | Configured-origin, invalid URL and loopback regression tests | Scan from office Wi-Fi phone; verify DNS/IP, port and firewall; rotate old QR |
| 7. Browser/responsive/accessibility | Blade compilation; responsive source fix; DOM tab and live-update regressions | 320, 375, 430, 768 and 1280px; no document overflow; keyboard tabs, hash/bookmark/back/forward, visible focus and error originating tab |
| 8. TV/audio | Serialized chime/speech tests, preview gate, provider fallback and reconnect cursor tests | Actual TV/device: simultaneous calls, long chime, activation, local Malay voice, provider outage, preview silence, reduced-motion ticker and seating-distance legibility |
| 9. PHPUnit/Blade/build | Commands/results in the Batch 5 report | Run the same checks in the office's configured release environment |
| 10. Backup/recovery | BackupRecoveryTest: separate SQLite/media/key recovery and continuing numbering | Recover a protected office backup into a separate matching release; validate passphrase custody, Windows ACLs and off-host backup device |

## Browser flow and proof

The flow under test is: visitor check-in → issue a ticket → live status updates → staff actions → TV state; admin tabs/settings/history must retain their selected section and validation feedback.

1. Open the intended URL; record URL/title, meaningful rendered content and absence of a framework/error overlay.
2. Capture desktop and all required mobile viewport screenshots. Measure document `scrollWidth <= clientWidth`; table containers may scroll internally. Exercise both empty and long-name/large-number fixtures. Check counter configuration grid, live staff page, check-in, history and status.
3. Navigate admin direct hashes and a nested section; use keyboard arrows/Home/End, browser back/forward and refresh. Confirm selected state, parent activation, focus and visible originating-form errors.
4. Hold a staff action focused while another tab advances the queue. Submit the displayed snapshot and verify a stale rejection; it must not change the newer ticket. Disable intake, then finish waiting/current work. Hide a counter from TV and check both card and announcements disappear.
5. Slow/offline the connection. Confirm one polling request at a time, bounded retries, visible stale state, recovery and monotonic event cursor. Visitor page updates without reload, preserving its private URL and context. After a long reconnect, old calls must not sound as new.
6. Enter `<img src=x onerror=alert(1)>` and `<script>alert(1)</script>` into fixture counter/officer/status values. They must remain text in TV and preview with no inserted image/script/event handler.
7. Activate real TV audio, then make simultaneous A/B calls with a long custom chime. Record chime → speech → next announcement. Preview stays silent even when controls are invoked. Test provider failure/local fallback and mute/reduced-motion modes.
8. Capture console warnings/errors and network failures; explain each relevant error. Record interaction result and screenshots after the change.

## Current browser blocker

On 9 October 2026 the provided browser runtime returned **“No browser is available”**; its available-browser list was empty. Page identity, rendered content/overlay, console health, screenshot evidence and browser interaction proof are therefore **BLOCKED**. Browser fallback was requested; no approval was received during this work. No screenshots or browser PASS are claimed. DOM doubles exercise JavaScript behavior and are not rendered browser evidence.
