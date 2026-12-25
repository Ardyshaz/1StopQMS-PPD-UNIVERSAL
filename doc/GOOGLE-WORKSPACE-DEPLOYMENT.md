# Google Workspace and Staff Access Deployment

This QMS deployment uses Google Workspace sign-in for staff and keeps the visitor kiosk and TV display public.

## Access model

- `/`, `/checkin/...`, `/queue/...` and `/display` are public visitor/TV routes. Queue tickets are anonymous; do not add visitor names, IC numbers or other personal data to public display responses.
- `/admin`, `/admin/staff` and `/kaunter/{code}` require an approved Google Workspace account.
- A staff account is approved explicitly by an administrator. An `@moe.gov.my` address alone does not grant access.
- A counter staff account is assigned to one counter at a time. The QMS administrator can reassign or revoke it from **Urus Akses Petugas**.

## Live production links

| Purpose | Link | Access |
| --- | --- | --- |
| Admin dashboard | `https://qms.ppd-anda.edu.my/admin` | Approved administrator |
| Add, assign, reassign or revoke counter staff | `https://qms.ppd-anda.edu.my/admin/staff` | Approved administrator |
| Counter A operator portal | `https://qms.ppd-anda.edu.my/kaunter/A` | Staff assigned to Counter A, or an administrator |
| Counter B operator portal | `https://qms.ppd-anda.edu.my/kaunter/B` | Staff assigned to Counter B, or an administrator |
| Lobby/TV display | `https://qms.ppd-anda.edu.my/display?lite=1` | Public |
| Visitor kiosk | `https://qms.ppd-anda.edu.my/` | Public |

After signing in as an administrator, select **Urus akses petugas** in the header, or open `/admin/staff` directly. Add each officer's name and MOE email, choose their assigned counter, then select **Tambah akses petugas**. The officer signs in through `/login` and is taken to their assigned counter. An administrator can open either counter portal for supervision.

## Domain and Cloudflare sequence

Use the final hostname `qms.ppd-anda.edu.my`. The Google OAuth client can be configured now, but do **not** create the DNS record until the QMS web site has been configured and tested on this server.

1. Create the Google OAuth Web application client below. This does not require the DNS record to exist yet.
2. After the QMS site is ready, create one Cloudflare DNS record:

   | Type | Name | Target | Proxy |
   | --- | --- | --- | --- |
   | `A` | `qms` | This server's public IPv4 address | **Proxied** (orange cloud) |

3. Set Cloudflare SSL/TLS mode to **Full (strict)**. Keep the proxy enabled while issuing the origin TLS certificate when the server firewall admits web traffic only from Cloudflare.
4. Verify the origin certificate, public display and approved-login flow at `https://qms.ppd-anda.edu.my`.
5. Keep Cloudflare caching disabled for application responses and preserve all existing `ppd-anda.edu.my` records, especially MX and TXT records.

The lobby desktop/TV should open `https://qms.ppd-anda.edu.my/display?lite=1`. It needs no staff login; staff controls remain protected by Google Workspace access.

## Google Cloud setup

Create a separate Google OAuth **Web application** client for QMS. Do not reuse another application client or copy its secret.

1. Configure the OAuth consent screen for the PPDKU Workspace organisation.
2. Add this authorised redirect URI exactly:

   ```text
   https://qms.ppd-anda.edu.my/auth/google/callback
   ```

3. Store its client ID and client secret only in the protected production `.env` file:

   ```dotenv
   APP_URL=https://qms.ppd-anda.edu.my
   VISITOR_BASE_URL=https://qms.ppd-anda.edu.my
   GOOGLE_WORKSPACE_CLIENT_ID=
   GOOGLE_WORKSPACE_CLIENT_SECRET=
   GOOGLE_WORKSPACE_DOMAIN=moe.gov.my
   ```

The application requires HTTPS configuration and rejects incomplete OAuth configuration. The OAuth request uses state, nonce and PKCE. The callback validates a signed Google ID token, issuer, audience, expiry, nonce, verified MOE email and hosted domain. The first successful sign-in binds the approved account to the immutable Google subject. A later mismatched subject is rejected.

## First administrator

After the fresh SQLite database is migrated, provision the initial approved administrator once:

```bash
php artisan qms:initialize --email=ahmad.abdullah@moe.gov.my --name='Ahmad Bin Abdullah'
```

This command creates no usable local password. It creates only the initial approved Workspace administrator and missing operational counters/sequences. Do not run `migrate:fresh`, seed demo data, or regenerate `APP_KEY` on an operational installation.

After Ardy has completed the first Google sign-in, open `/admin/staff` to add or reassign approved counter staff. Changing a staff email unbinds its old Google subject. Disabling **Benarkan log masuk** immediately denies the next authenticated request.

## Required verification before DNS cutover

1. Confirm `/display?lite=1` works anonymously and contains no personal visitor data.
2. Confirm an unapproved MOE account is denied.
3. Confirm the approved administrator can sign in, add/reassign/revoke a counter staff account, and sign out.
4. Confirm a counter account can operate only its assigned counter.
5. Confirm revoking a currently signed-in counter account denies its next protected request.
6. Test the public kiosk QR flow and TV display on the real office devices.
