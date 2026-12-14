# 1Stop QMS — Windows Kiosk Connector (Windows 10/11 & Surface)

> Local PowerShell bridge connecting a Windows touchscreen kiosk (e.g., Surface Go 2 or Windows PC) to **1Stop QMS** and any Windows thermal printer queue (`58mm` / `80mm`), complete with a built-in **Receipt Designer (`/designer`)**.

Connector ini dijalankan pada **Windows 10/11 atau tablet Surface**. Ia menjadi jambatan antara kiosk sentuh awam, 1Stop QMS dan Windows printer queue bernama `printer-80`. Connector tidak bergantung pada jenis kabel: Windows boleh menghantar queue ini melalui USB atau LAN.

## Cara ia berfungsi

1. Pelawat sentuh Sekolah Rendah atau Sekolah Menengah pada `http://127.0.0.1:17883/`.
2. Connector menghantar permintaan berautentik ke `qms.ppd-anda.edu.my`.
3. CloudQMS menjana nombor rasmi (`1001…` untuk A, `2001…` untuk B) sekali sahaja.
4. Connector mencetak tiket melalui Windows Print Spooler kepada `printer-80`.
5. Connector melapor hasil cetakan ke QMS. Jika cetakan gagal, kiosk menawarkan **Cetak Semula Tiket Ini** tanpa menjana nombor baharu.

## Pemasangan Surface

1. Salin folder `surface-connector` ini ke `C:\PPDKU-QMS-Kiosk`.
2. Pilihan disyorkan untuk Surface Go 2: kekalkan ZY307Q pada LAN berwayar, dan sambungkan Surface ke Wi-Fi pejabat yang sama. Tambah printer sebagai Windows network printer menggunakan IP `192.168.1.50` dan driver ZYWELL yang telah disahkan.
   - Jika Windows berjaya menemuinya secara automatik, buat test print.
   - Jika perlu memasukkan port secara manual, gunakan **Standard TCP/IP Port**; `RAW 9100` ialah calon berdasarkan demo vendor, bukan nilai yang telah disahkan. Test print mesti berjaya sebelum kiosk digunakan.
   - Namakan network queue tersebut `printer-80`, atau tukar `PrinterName` dalam `config.json` kepada nama queue sebenar.
3. Jika mahu menggunakan USB sementara, test print `printer-80` yang telah berjaya masih sah. Tiada perubahan kod connector diperlukan.
4. Pada pelayan QMS, jana token sekali sahaja:

   ```bash
   cd /var/www/1stopqms
   sudo -u qms php8.3 artisan qms:kiosk-token
   ```

5. Salin `config.example.json` sebagai `config.json` pada Surface. Isi token yang dipaparkan dan kekalkan `PrinterName` sebagai `printer-80`.
6. Klik dua kali **`Start-Kiosk-Connector.bat`** (tidak perlu ubah execution policy Windows secara manual), atau jalankan PowerShell biasa:

   ```powershell
   cd C:\PPDKU-QMS-Kiosk
   powershell -NoProfile -ExecutionPolicy Bypass -File .\Start-PPDKUKioskConnector.ps1
   ```

7. Dalam Edge, buka `http://127.0.0.1:17883/`, uji satu tiket, kemudian gunakan mod kiosk/full screen.

## Operasi penting

- Jangan letakkan `config.json` dalam Git atau kongsi token. Ia mengandungi kelayakan peranti.
- Connector hanya mendengar pada `127.0.0.1`; peranti LAN lain tidak boleh menghantar cetakan.
- Jangan gunakan butang queue terbina dalam ZY307Q selepas go-live. QMS ialah sumber tunggal nombor giliran.
- Surface dalam tablet mode tidak menjadi masalah: Edge kiosk adalah skrin sentuh, connector berjalan di latar belakang, dan USB-C dock boleh kekal untuk pengecasan/keyboard semasa pemasangan. Selepas siap, operasi harian hanya memerlukan skrin sentuh dan Wi-Fi stabil.
- Jika Internet/QMS tidak tersedia, kiosk tidak akan mengeluarkan nombor baharu. Pelawat perlu rujuk petugas; ini mengelakkan nombor bercanggah.
- Untuk mula automatik, cipta Windows Task Scheduler task pada logon bagi menjalankan `Start-PPDKUKioskConnector.ps1`. Gunakan akaun Windows yang mempunyai akses kepada `printer-80`.

## Pereka Resit & Saiz Kertas Kecil (`/designer`)

- Lalai cetakan kini menggunakan saiz kertas kecil **58 mm × 95 mm** (margin 2 mm) untuk menjimatkan kertas thermal.
- Untuk melaras lebar/tinggi kertas (`58mm`, `72mm`, `80mm` atau tersuai), menukar teks/wording, gaya fon, jajaran, garis pemisah, dan melihat pratonton langsung, buka **`http://127.0.0.1:17883/designer`** pada Surface Go 2.
- Tetapan disimpan ke fail tempatan `receipt-template.json` (tidak menjejaskan `config.json` atau token).
- Gunakan butang **Cetak Ujian** dalam `/designer` untuk menguji hasil cetakan terus pada pencetak Windows **tanpa** mencipta rekod tiket baharu dalam CloudQMS.
