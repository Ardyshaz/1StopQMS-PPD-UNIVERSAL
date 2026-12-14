#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LOG_FILE="/tmp/ppdku-dual-kiosk.log"

{
    echo "[$(date '+%F %T')] Memulakan PPDKU Dual-Screen Kiosk..."

    # Ensure screen never blanks or locks
    if command -v xset >/dev/null 2>&1; then
        xset s off || true
        xset -dpms || true
        xset s noblank || true
    fi
    pkill -x light-locker 2>/dev/null || true
    pkill -x xfce4-screensaver 2>/dev/null || true

    # Wait briefly for XFCE window manager (xfwm4) to finish initializing
    for _ in $(seq 1 15); do
        if pgrep -x xfwm4 >/dev/null 2>&1; then
            break
        fi
        sleep 1
    done

    # Auto-arrange Primary (DP/VGA Lenovo) + Secondary (HDMI TV) if both connected
    if command -v xrandr >/dev/null 2>&1; then
        PRIMARY_OUT="$(xrandr --query 2>/dev/null | awk '/ connected primary/{print $1; exit}')"
        if [ -z "$PRIMARY_OUT" ]; then
            PRIMARY_OUT="$(xrandr --query 2>/dev/null | awk '/ connected/ && $1 !~ /^HDMI/{print $1; exit}')"
        fi
        HDMI_OUT="$(xrandr --query 2>/dev/null | awk '/^HDMI.* connected/{print $1; exit}')"
        if [ -n "$PRIMARY_OUT" ] && [ -n "$HDMI_OUT" ]; then
            echo "[$(date '+%F %T')] Tetap dwi-skrin: primary=$PRIMARY_OUT, tv=$HDMI_OUT (--right-of $PRIMARY_OUT)"
            xrandr --output "$PRIMARY_OUT" --primary --auto --pos 0x0 --output "$HDMI_OUT" --auto --right-of "$PRIMARY_OUT" || true
            sleep 2
        fi
    fi

    # 1. Wait for local kiosk connector before launching Chromium (avoid cold-boot race)
    for _ in $(seq 1 30); do
        if curl -fsS --max-time 2 "http://127.0.0.1:17883/health" >/dev/null 2>&1; then
            break
        fi
        sleep 1
    done

    # Start Ticket Kiosk (Chromium) on Primary screen (Lenovo)
    if ! pgrep -f "ppdku-chrome-kiosk" >/dev/null 2>&1; then
        echo "[$(date '+%F %T')] Melancarkan Ticket Kiosk..."
        nohup "$SCRIPT_DIR/launch-kiosk.sh" >/tmp/ppdku-kiosk.log 2>&1 &
    fi

    # 2. Stagger Edge launch (8s) so spinning HDD cold-boot I/O does not crash Chromium NetworkService
    sleep 8
    if ! pgrep -f "ppdku-edge-tv" >/dev/null 2>&1; then
        echo "[$(date '+%F %T')] Melancarkan Paparan TV (Edge + Yasmin)..."
        nohup "$SCRIPT_DIR/launch-tv.sh" >/tmp/ppdku-tv.log 2>&1 &
    fi

    echo "[$(date '+%F %T')] Selesai melancarkan kedua-dua skrin."
} >>"$LOG_FILE" 2>&1
