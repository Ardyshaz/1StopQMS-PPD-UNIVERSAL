# 1Stop QMS — Linux Kiosk Connector (Debian 12/13 & Ubuntu)

> Lightweight, zero-dependency **Node.js** thermal kiosk connector for Debian 12/13 (XFCE) and Ubuntu desktops. Supports driverless ESC/POS printing over **USB (`/dev/usb/lp0`)**, **LAN TCP (`9100`)**, or **CUPS**, plus unattended dual-screen (kiosk + HDMI TV) autostart.

Connector ringan berasaskan **Node.js tulen (tiada `npm install`)** khusus untuk Desktop PC (seperti Dell SFF HDD) yang menjalankan **Debian 12/13 XFCE** atau **Xubuntu**.

Ia menggunakan paparan kiosk & Pereka Resit (`/designer`) yang sama dari `../surface-connector/public/` dan menyokong **3 mod cetakan terma ESC/POS** tanpa memerlukan driver Windows:
1. **`usb`** — Terus ke pencetak terma USB (`/dev/usb/lp0`), paling pantas & plug-and-play.
2. **`tcp`** — Terus ke pencetak terma LAN RAW TCP (`192.168.1.50:9100`).
3. **`cups`** — Melalui giliran pencetak CUPS Linux (`cups://POS-80`).

---

## Pemasangan Pantas di Debian 13 (XFCE)

1. Klon repositori ke PC Debian:
   ```bash
   sudo apt update && sudo apt install -y git
   git clone https://github.com/Ardyshaz/1StopQMS-PPD-UNIVERSAL.git ~/1StopQMS
   ```

2. Jalankan skrip pemasang 1-klik:
   ```bash
   cd ~/1StopQMS/linux-connector
   bash install-debian.sh
   ```

3. Masukkan `DeviceToken` sebenar (yang dijana melalui `php artisan qms:kiosk-token` di server `qms.ppd-anda.edu.my`):
   ```bash
   nano ~/1StopQMS/linux-connector/config.json
   ```
   - Jika pencetak dicucuk **USB** pada PC Debian: kekalkan `"PrinterMode": "usb"` dan `"PrinterDevice": "/dev/usb/lp0"`.
   - Jika pencetak bersambung **LAN** (`192.168.1.50`): tukar `"PrinterMode": "tcp"`.

4. Mulakan dan semak servis:
   ```bash
   sudo systemctl restart ppdku-kiosk-connector
   sudo systemctl status ppdku-kiosk-connector
   curl http://127.0.0.1:17883/health
   ```

5. Uji cetak di Pereka Resit (tanpa cipta tiket QMS):
   - Buka **`http://127.0.0.1:17883/designer`** dalam Chromium → pilih pencetak → tekan **Cetak Ujian**.

6. Reboot PC (`sudo reboot`) — connector akan hidup automatik (`systemd`) dan Chromium akan buka skrin penuh kiosk secara automatik.

---

## 2 Pintasan Desktop (Dual-Screen: VGA + HDMI TV)

`install-debian.sh` turut mencipta 2 pintasan di `~/Desktop`:
1. **`Ticket Kiosk`** (`launch-kiosk.sh`) — Buka skrin ambil tiket (`http://127.0.0.1:17883/`) pada skrin utama **VGA** menggunakan profil Chromium berasingan (`~/.config/ppdku-chrome-kiosk`).
2. **`Paparan Tiket`** (`launch-tv.sh`) — Buka Paparan TV (`https://qms.ppd-anda.edu.my/display`) dengan mengutamakan **Microsoft Edge for Linux** (`microsoft-edge-stable`, dipasang automatik oleh `install-debian.sh`) supaya suara Melayu semula jadi **`Microsoft Yasmin Online (Natural)`** berfungsi percuma seperti di Windows, lengkap dengan `--autoplay-policy=no-user-gesture-required`. Jika HDMI TV ditetapkan sebagai **Extended Display** di *XFCE Settings → Display*, skrip akan mengesan kedudukan HDMI secara automatik melalui `xrandr` dan membukanya terus di skrin TV!

*(Nota XFCE: Kali pertama klik pintasan Desktop, pilih **Mark Executable / Trust** jika diminta).*

---

## Pilihan Tambahan: Guna iPad Mini sebagai Skrin Sentuh Hadapan (LAN)

Jika mahu letak **Desktop PC di bawah meja** (bersambung ke pencetak terma) dan guna **iPad Mini di atas meja**:
1. Dalam `config.json`, tukar:
   ```json
   "ListenAddress": "0.0.0.0"
   ```
2. Restart servis:
   ```bash
   sudo systemctl restart ppdku-kiosk-connector
   ```
3. Semak IP Desktop PC (`hostname -I`), kemudian pada **iPad Mini** buka Safari ke `http://<IP-DESKTOP-PC>:17883/` → **Share → Add to Home Screen** → aktifkan **Guided Access**.

---

## Semakan Masalah & Tip Operasi Debian 13 (Disahkan pada Dell SFF)
- **Pencetak Terma USB (`ZYWELL ZY307Q` / `EML POS-80C`):** Abaikan notifikasi desktop CUPS *"Missing printer driver"* — `server.mjs` mencetak terus ESC/POS + logo raster (`logo-to-escpos.py` + `python3-pil`) ke `/dev/usb/lp0` tanpa driver.
- **Auto-Login Tanpa Kata Laluan (LightDM):**
  ```bash
  sudo mkdir -p /etc/lightdm/lightdm.conf.d
  printf "[Seat:*]\nautologin-user=%s\nautologin-user-timeout=0\n" "$USER" | sudo tee /etc/lightdm/lightdm.conf.d/50-autologin.conf
  rm -f ~/.local/share/keyrings/login.keyring
  ```
- **Jika ZeroTier menyekat DNS KPM (`10.x.x.56` / `.58`):** Tambah laluan kekal LAN pejabat dengan metrik lebih tinggi daripada ZeroTier:
  ```bash
  CON="$(nmcli -t -f NAME,DEVICE con show --active | awk -F: '$2=="enp2s0"{print $1; exit}')"
  sudo nmcli con mod "$CON" +ipv4.routes "10.46.0.0/16 192.168.1.1 50" && sudo nmcli con up "$CON"
  ```
- **Lihat log langsung connector:** `journalctl -u ppdku-kiosk-connector -f`
- **Semak peranti USB pencetak:** `ls -l /dev/usb/lp*` dan `curl http://127.0.0.1:17883/health`
- **Kemas kini kod terkini:**
  ```bash
  cd ~/1StopQMS && git checkout -- linux-connector/ && git pull origin main && chmod +x linux-connector/*.sh linux-connector/server.mjs && sudo systemctl restart ppdku-kiosk-connector
  ```
