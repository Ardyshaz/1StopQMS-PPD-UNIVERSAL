#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
KIOSK_USER="${SUDO_USER:-$USER}"
KIOSK_HOME="$(getent passwd "$KIOSK_USER" | cut -d: -f6)"

echo "==> Memasang pakej diperlukan untuk PPDKU Linux Kiosk Connector (Debian 12/13)..."
sudo apt-get update
sudo apt-get install -y nodejs chromium curl cups gpg x11-xserver-utils python3-pil wmctrl

echo "==> Memasang Microsoft Edge for Linux (untuk suara Melayu percuma 'Microsoft Yasmin Online' di Paparan TV)..."
if ! command -v microsoft-edge-stable >/dev/null 2>&1; then
    curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | sudo gpg --dearmor --yes -o /usr/share/keyrings/microsoft.gpg || true
    echo "deb [arch=amd64 signed-by=/usr/share/keyrings/microsoft.gpg] https://packages.microsoft.com/repos/edge stable main" | sudo tee /etc/apt/sources.list.d/microsoft-edge.list >/dev/null
    sudo apt-get update && sudo apt-get install -y microsoft-edge-stable || echo "Amaran: Gagal pasang Microsoft Edge sekarang; Paparan TV akan guna Chromium sebagai sandaran."
fi

echo "==> Menambah pengguna '$KIOSK_USER' ke kumpulan 'lp' (akses terus pencetak USB /dev/usb/lp0)..."
sudo usermod -aG lp "$KIOSK_USER" || true

chmod +x "$SCRIPT_DIR/server.mjs" "$SCRIPT_DIR/launch-kiosk.sh" "$SCRIPT_DIR/launch-tv.sh" "$SCRIPT_DIR/start-dual-kiosk.sh"

if [ ! -f "$SCRIPT_DIR/config.json" ]; then
    cp "$SCRIPT_DIR/config.example.json" "$SCRIPT_DIR/config.json"
    chown "$KIOSK_USER:$KIOSK_USER" "$SCRIPT_DIR/config.json"
    chmod 600 "$SCRIPT_DIR/config.json"
    echo ""
    echo "PENTING: Fail $SCRIPT_DIR/config.json telah dicipta."
    echo "Sila sunting fail tersebut dan masukkan DeviceToken sebenar sebelum memulakan servis:"
    echo "  nano $SCRIPT_DIR/config.json"
    echo ""
fi

SERVICE_FILE="/etc/systemd/system/ppdku-kiosk-connector.service"
echo "==> Memasang servis systemd di $SERVICE_FILE..."
sudo tee "$SERVICE_FILE" >/dev/null <<EOF
[Unit]
Description=PPDKU CloudQMS Linux Kiosk Connector
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=$KIOSK_USER
Group=lp
WorkingDirectory=$SCRIPT_DIR
ExecStart=/usr/bin/node $SCRIPT_DIR/server.mjs $SCRIPT_DIR/config.json
Restart=always
RestartSec=3
Environment=NODE_ENV=production

[Install]
WantedBy=multi-user.target
EOF

sudo systemctl daemon-reload
sudo systemctl enable ppdku-kiosk-connector.service

echo "==> Membuang pengunci skrin (light-locker / xfce4-screensaver) & menyahaktifkan popup Keyring..."
sudo apt-get purge -y light-locker xfce4-screensaver >/dev/null 2>&1 || true

echo "==> Mengaktifkan LightDM Auto-Login untuk pengguna '$KIOSK_USER'..."
sudo mkdir -p /etc/lightdm/lightdm.conf.d
sudo tee /etc/lightdm/lightdm.conf.d/50-autologin.conf >/dev/null <<EOF
[Seat:*]
autologin-user=$KIOSK_USER
autologin-user-timeout=0
EOF

echo "==> Menyediakan XFCE Auto-Start dwi-skrin (Ticket Kiosk + Paparan TV)..."
AUTOSTART_DIR="$KIOSK_HOME/.config/autostart"
mkdir -p "$AUTOSTART_DIR"
rm -f "$AUTOSTART_DIR/ppdku-kiosk-browser.desktop" "$AUTOSTART_DIR/ppdku-tv-browser.desktop"
for f in gnome-keyring-pkcs11 gnome-keyring-secrets gnome-keyring-ssh light-locker xfce4-power-manager; do
    printf "[Desktop Entry]\nHidden=true\n" > "$AUTOSTART_DIR/${f}.desktop"
done
cat > "$AUTOSTART_DIR/ppdku-dual-kiosk.desktop" <<EOF
[Desktop Entry]
Type=Application
Name=PPDKU Dual-Screen Kiosk
Comment=Buka Ticket Kiosk (Lenovo) dan Paparan TV (Edge + Suara Yasmin) secara automatik
Exec=$SCRIPT_DIR/start-dual-kiosk.sh
Terminal=false
X-GNOME-Autostart-enabled=true
EOF
chown -R "$KIOSK_USER:$KIOSK_USER" "$AUTOSTART_DIR"

echo "==> Mencipta 3 pintasan Desktop: 'Ticket Kiosk', 'Paparan Tiket', dan 'Pereka Resit'..."
DESKTOP_DIR="$KIOSK_HOME/Desktop"
mkdir -p "$DESKTOP_DIR"

cat > "$DESKTOP_DIR/Ticket-Kiosk.desktop" <<EOF
[Desktop Entry]
Version=1.0
Type=Application
Name=Ticket Kiosk
Comment=Buka skrin ambil nombor giliran (Skrin Kaunter)
Exec=$SCRIPT_DIR/launch-kiosk.sh
Icon=printer
Terminal=false
Categories=Utility;
EOF

cat > "$DESKTOP_DIR/Paparan-Tiket.desktop" <<EOF
[Desktop Entry]
Version=1.0
Type=Application
Name=Paparan Tiket
Comment=Buka Paparan TV Giliran PPDKU CloudQMS (Edge + Suara Yasmin)
Exec=$SCRIPT_DIR/launch-tv.sh
Icon=video-display
Terminal=false
Categories=Utility;
EOF

cat > "$DESKTOP_DIR/Pereka-Resit.desktop" <<EOF
[Desktop Entry]
Version=1.0
Type=Application
Name=Pereka Resit
Comment=Buka Pereka Resit & Cetak Ujian PPDKU QMS
Exec=chromium --password-store=basic http://127.0.0.1:17883/designer
Icon=preferences-desktop-printer
Terminal=false
Categories=Utility;
EOF

chmod +x "$DESKTOP_DIR/Ticket-Kiosk.desktop" "$DESKTOP_DIR/Paparan-Tiket.desktop" "$DESKTOP_DIR/Pereka-Resit.desktop"
chown -R "$KIOSK_USER:$KIOSK_USER" "$DESKTOP_DIR"

echo ""
echo "================================================================"
echo "Pemasangan selesai!"
echo "2 pintasan Desktop telah dicipta:"
echo "  1. Ticket Kiosk   -> http://127.0.0.1:17883/ (Skrin VGA)"
echo "  2. Paparan Tiket  -> https://qms.ppd-anda.edu.my/display (Skrin HDMI TV)"
echo ""
echo "Langkah seterusnya:"
echo "  1. Sunting token & mod pencetak:  nano $SCRIPT_DIR/config.json"
echo "  2. Mulakan servis connector:      sudo systemctl restart ppdku-kiosk-connector"
echo "  3. Semak status servis:           sudo systemctl status ppdku-kiosk-connector"
echo "  4. Uji di browser / pereka resit: http://127.0.0.1:17883/designer"
echo "  5. Tetapkan HDMI TV sebagai Extended Display di XFCE Settings -> Display."
echo "  6. Reboot PC untuk uji auto-start penuh."
echo "================================================================"
