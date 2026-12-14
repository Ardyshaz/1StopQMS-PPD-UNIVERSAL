# Security Policy

## Supported Versions

| Version | Supported |
| :--- | :--- |
| `1.0.x` | Yes |

## Reporting a Vulnerability

If you discover a security vulnerability in **1Stop QMS**, please **do not** open a public GitHub issue.

Instead, report it privately using **GitHub Private Vulnerability Reporting** (under the repository's **Security → Advisories** tab) or contact the maintainer directly via GitHub (`@Ardyshaz`).

Please include:
- A clear description of the vulnerability and potential impact
- Steps to reproduce or proof-of-concept details
- Any suggested remediation if known

We aim to acknowledge reports within **72 hours** and release fixes promptly for confirmed issues.

## Security Architecture Highlights

- **Explicit Staff Allowlisting:** Google Workspace OAuth (`@moe.gov.my`) alone does not grant access; staff accounts must be explicitly approved in `/admin/staff`.
- **Anonymous Visitor Flow:** Visitor check-in uses daily rotating QR tokens and opaque ticket tokens without collecting visitor PII.
- **Localhost-Bound Kiosk Connectors:** Both `linux-connector/` and `surface-connector/` bind to `127.0.0.1` by default and authenticate to the QMS server via revocable device tokens (`php artisan qms:kiosk-token`).
- **Detailed Threat Model:** See [doc/SECURITY.md](doc/SECURITY.md).
