#!/usr/bin/env bash
set -euo pipefail

URL="${1:-https://qms.ppd-anda.edu.my/display?autostart=1}"

# Wait up to 45 seconds for network & QMS server to become reachable after boot
CHECK_URL="$(printf '%s' "$URL" | sed -E 's#(https?://[^/]+).*#\1/up#')"
for _ in $(seq 1 45); do
    if curl -fsS --max-time 3 "$CHECK_URL" >/dev/null 2>&1; then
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

# Prefer Microsoft Edge on Linux so 'Microsoft Yasmin Online (Natural)' Malay voice works for free
BROWSER=""
PROFILE_DIR="${HOME}/.config/ppdku-chrome-tv"
if command -v microsoft-edge-stable >/dev/null 2>&1; then
    BROWSER="microsoft-edge-stable"
    PROFILE_DIR="${HOME}/.config/ppdku-edge-tv"
elif command -v microsoft-edge >/dev/null 2>&1; then
    BROWSER="microsoft-edge"
    PROFILE_DIR="${HOME}/.config/ppdku-edge-tv"
elif command -v chromium >/dev/null 2>&1; then
    BROWSER="chromium"
elif command -v chromium-browser >/dev/null 2>&1; then
    BROWSER="chromium-browser"
elif command -v google-chrome >/dev/null 2>&1; then
    BROWSER="google-chrome"
else
    echo "Microsoft Edge atau Chromium tidak ditemui. Jalankan: sudo apt install microsoft-edge-stable chromium" >&2
    exit 1
fi

# Auto-detect secondary monitor (prefer HDMI, fallback to any non-zero offset connected output)
WIN_POS="0,0"
X_OFF="0"
Y_OFF="0"
TV_W="1366"
TV_H="768"
if command -v xrandr >/dev/null 2>&1; then
    PRIMARY_OUT="$(xrandr --query 2>/dev/null | awk '/ connected primary/{print $1; exit}')"
    HDMI_OUT="$(xrandr --query 2>/dev/null | awk '/^HDMI.* connected/{print $1; exit}')"
    if [ -n "$PRIMARY_OUT" ] && [ -n "$HDMI_OUT" ]; then
        xrandr --output "$PRIMARY_OUT" --primary --auto --pos 0x0 --output "$HDMI_OUT" --auto --right-of "$PRIMARY_OUT" || true
        sleep 1
    fi
    TV_GEOM="$(xrandr --query 2>/dev/null | awk '/HDMI.* connected/ { for(i=1;i<=NF;i++) if ($i ~ /^[0-9]+x[0-9]+\+[0-9]+\+[0-9]+$/) { print $i; exit } }')"
    if [ -z "$TV_GEOM" ]; then
        TV_GEOM="$(xrandr --query 2>/dev/null | awk '/ connected/ { for(i=1;i<=NF;i++) if ($i ~ /^[0-9]+x[0-9]+\+[0-9]+\+[0-9]+$/ && $i !~ /\+0\+0$/) { print $i; exit } }')"
    fi
    if [ -n "$TV_GEOM" ]; then
        RES_PART="$(echo "$TV_GEOM" | cut -d+ -f1)"
        TV_W="$(echo "$RES_PART" | cut -dx -f1)"
        TV_H="$(echo "$RES_PART" | cut -dx -f2)"
        X_OFF="$(echo "$TV_GEOM" | cut -d+ -f2)"
        Y_OFF="$(echo "$TV_GEOM" | cut -d+ -f3)"
        WIN_POS="${X_OFF},${Y_OFF}"
    fi
fi

mkdir -p "$PROFILE_DIR"

# Background helper: force the TV browser window onto the secondary monitor and fullscreen
# (xfwm4 often ignores --window-position when --kiosk is passed, placing Edge behind Chromium at 0,0)
if command -v wmctrl >/dev/null 2>&1 && [ "$WIN_POS" != "0,0" ]; then
    (
        for _ in $(seq 1 25); do
            WIN_ID="$(wmctrl -lx 2>/dev/null | awk 'tolower($0) ~ /paparan giliran|qms\.ppd|microsoft-edge/ { print $1; exit }')"
            if [ -n "$WIN_ID" ]; then
                wmctrl -i -r "$WIN_ID" -b remove,fullscreen,maximized_vert,maximized_horz 2>/dev/null || true
                wmctrl -i -r "$WIN_ID" -e "0,${X_OFF},${Y_OFF},${TV_W},${TV_H}" 2>/dev/null || true
                sleep 0.5
                wmctrl -i -r "$WIN_ID" -b add,fullscreen 2>/dev/null || true
                break
            fi
            sleep 1
        done
    ) &
fi

exec "$BROWSER" \
    --user-data-dir="$PROFILE_DIR" \
    --password-store=basic \
    --window-position="$WIN_POS" \
    --window-size="${TV_W},${TV_H}" \
    --app="$URL" \
    --start-fullscreen \
    --ignore-gpu-blocklist \
    --enable-gpu-rasterization \
    --enable-zero-copy \
    --enable-features=VaapiVideoDecoder \
    --autoplay-policy=no-user-gesture-required \
    --noerrdialogs \
    --disable-infobars \
    --disable-session-crashed-bubble \
    --disable-features=Translate \
    --no-first-run \
    --check-for-update-interval=31536000
