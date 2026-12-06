# Rancangan & Panduan Operasional: Jadwal Otomatis Harian (WIB)

Dokumen ini menjelaskan arsitektur, kontrak keamanan, cara menjalankan scheduler & queue worker secara terpisah di laptop Windows, serta rancangan deployment di server nanti.

> [!IMPORTANT]
> **Status saat ini:** Tidak ada jadwal publik otomatis yang diaktifkan, tidak ada Windows Scheduled Task atau cron server yang dipasang, dan status **T05-publik strict tetap `BLOCKED`**.

---

## 1. Kontrak Izin Terpisah (`trigger = 'scheduled'`)

Pemicu `scheduled` **tidak** membypass sesi manual 120 menit dan berdiri di atas dua lapis otorisasi eksplisit (*fail-closed*):

1. **Blok `scheduled_daily` pada file konfigurasi privat (`PUBLIC_NETWORK_CONFIG_FILE`)**:
   ```json
   "scheduled_daily": {
     "allowed": true,
     "reference": "Persetujuan tertulis jadwal harian tanpa operator ...",
     "max_days": 30,
     "max_targets_per_run": 25,
     "max_pages_per_run": 100
   }
   ```
   Bila `scheduled_daily.allowed` bukan `true` atau salah satu batas tidak valid, panel UI **Jadwal Otomatis** menolak aktivasi dan `PublicDailyScheduler` melewatkan siklus.
2. **Pengaturan operator di database (`public_schedule_settings`) melalui panel `/schedule`**:
   - Default selalu **Nonaktif (`is_enabled = false`)**.
   - Memerlukan jam harian WIB (`HH:MM`, `Asia/Jakarta`), tanggal berakhir izin (`authorized_until`, maks `max_days` hari), serta centang persetujuan risiko operasi terjadwal tanpa operator yang tercatat bersama identitas operator dan `version` CAS.
   - Setiap job antrean (`RunPublicScan`, `RunCertificateCheck`, `AvailabilityCheckRunner`, `PublicTransport`, `PinnedHttpsTransport`, `PinnedTlsCertificateInspector`) memverifikasi ulang gate `scheduled` sebelum setiap DNS/HTTP/TLS; menonaktifkan jadwal atau melewati `authorized_until` di tengah antrean langsung membatalkan sisa job dengan 0 request.

---

## 2. Aturan Siklus Harian, Budget Terburuk & Tanpa Catch-Up

- **Cakupan siklus**: mencakup **seluruh target aktif (`is_active = true`)** di dalam cakupan domain publik resmi beserta seluruh halaman exact terdaftarnya (Scan Terpadu: judol/SEO spam + B03 per halaman, B04 satu kali per hostname; tanpa discovery dan tanpa follow redirect). Target baru yang diaktifkan otomatis ikut siklus harian berikutnya.
- **Anggaran terburuk (*worst-case budget*)**:
  - HTTP GET = $\text{jumlah halaman aktif} \times 2$ (termasuk kemungkinan 1 konfirmasi ulang B03 saat percobaan #1 gagal transport; penolakan kebijakan/SSRF tidak pernah diulang).
  - Koneksi TLS B04 = $\text{jumlah target aktif} \times 1$ (port 443, sekali per hostname).
  - Seluruh request tetap tunduk pada `concurrency = 1`, jeda `delay_seconds >= 2`, `RequestMutex`, `ReservationGate`, validasi DNS/IP publik, pinning IP, dan verifikasi TLS penuh.
- **Tanpa catch-up & anti-duplikasi WIB**:
  - Jendela pemicu adalah **15 menit** sejak jam jadwal WIB (`slot <= nowWib < slot + 15m`).
  - Bila perangkat mati melewati jendela 15 menit, tick pertama setelah menyala mencatat siklus hari itu sebagai **`Terlewat` (`missed`)** tanpa mengantrekan scan apa pun.
  - Kolom `public_schedule_runs.scheduled_date_wib` memiliki constraint **`UNIQUE`**, sehingga mustahil menjalankan dua siklus pada tanggal WIB yang sama meskipun terjadi restart, perubahan jam di hari yang sama, atau tick bersamaan.

---

## 3. Cara Menjalankan di Laptop Windows (Proses Terpisah)

Web server (`php artisan serve`) **tidak** menjalankan scheduler maupun queue worker. Ketika kelak izin dan migrasi pada database publik sudah disetujui, jalankan **tiga terminal terpisah** dengan environment scoped yang sama (`DB_DATABASE`, `SCANNING_DATASET=public`, `SCANNING_RESERVATIONS_ENABLED=true`, `PUBLIC_NETWORK_CONFIG_FILE`):

1. **Terminal 1 — Web server**:
   ```powershell
   php artisan serve --host=127.0.0.1 --port=8036 --no-reload
   ```
2. **Terminal 2 — Queue worker (`scans`)**:
   ```powershell
   php artisan queue:work database --queue=scans --tries=1 --timeout=60 --sleep=2
   ```
3. **Terminal 3 — Laravel Scheduler (hanya bila Jadwal Otomatis memang ingin dijalankan)**:
   ```powershell
   php artisan schedule:work
   ```

> [!NOTE]
> - Bila laptop mati atau sleep melewati jendela 15 menit dari jam jadwal WIB, siklus hari itu otomatis ditandai `Terlewat` tanpa catch-up.
> - Hentikan masing-masing proses dengan `Ctrl+C`.

---

## 4. Rancangan Deployment di Server Nanti (Belum Dipasang)

Bila aplikasi kelak diizinkan dipindah ke server Linux dinas (setelah persetujuan deployment dan penutupan gate keamanan/egress T05-publik):

1. **Cron server (1 baris untuk memicu Laravel Scheduler setiap menit)**:
   ```cron
   * * * * * cd /srv/ai-subdomain-guard && php artisan schedule:run >> /var/log/ai-subdomain-guard/schedule.log 2>&1
   ```
   Command `scan:public-daily-tick` hanya terdaftar dan dievaluasi bila operator mengaktifkan **Jadwal Otomatis** di UI (`/schedule`) serta kontrak privat `scheduled_daily` valid.
2. **Supervisor / systemd untuk Queue Worker terpisah**:
   - Jalankan tepat **1 proses worker (`numprocs=1`)** untuk antrean `scans` (`php artisan queue:work database --queue=scans --tries=1 --timeout=60 --sleep=2`) agar sejalan dengan batas `concurrency = 1` dan `RequestMutex`.
3. **Keamanan server**:
   - Isolasi egress firewall/namespace OS (menutup blocker `T05-publik`), hak akses file privat `0600`/`0700` untuk SQLite dan file konfigurasi JSON, serta rotasi log privat tanpa membocorkan kredensial.
