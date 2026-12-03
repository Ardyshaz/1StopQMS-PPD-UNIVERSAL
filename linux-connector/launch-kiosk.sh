#!/usr/bin/env bash
set -euo pipefail

URL="${1:-http://127.0.0.1:17883/}"
PROFILE_DIR="${HOME}/.config/ppdku-chrome-kiosk"

# Wait up to 30 seconds for local connector to become ready
for _ in $(seq 1 30); do
    if curl -fsS "http://127.0.0.1:17883/health" >/dev/null 2>&1; then
        break
    fi
    sleep 1
done

# Disable screen blanking & DPMS sleep on X11 (XFCE)
if command -v xset >/dev/null 2>&1; then
    xset s off || true
    xset -dpms || true
    xset s noblank || true
fi

BROWSER=""
if command -v chromium >/dev/null 2>&1; then
    BROWSER="chromium"
elif command -v chromium-browser >/dev/null 2>&1; then
    BROWSER="chromium-browser"
elif command -v google-chrome >/dev/null 2>&1; then
    BROWSER="google-chrome"
else
    echo "Chromium/Chrome tidak ditemui. Jalankan: sudo apt install chromium" >&2
    exit 1
fi

mkdir -p "$PROFILE_DIR"

exec "$BROWSER" \
    --user-data-dir="$PROFILE_DIR" \
    --password-store=basic \
    --window-position=0,0 \
    --kiosk \
    --noerrdialogs \
    --disable-infobars \
    --disable-session-crashed-bubble \
    --disable-features=Translate \
    --no-first-run \
    --check-for-update-interval=31536000 \
    "$URL"
