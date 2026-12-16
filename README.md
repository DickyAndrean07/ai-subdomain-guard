<div align="center">

<img src="docs/assets/logo.png" alt="Logo Subdomain Guard" width="120">

# Subdomain Guard

**Pemantauan subdomain pemerintah daerah: indikasi judi online/SEO spam, ketersediaan akses, dan sertifikat SSL/TLS dalam satu aplikasi operator.**

![PHP](https://img.shields.io/badge/PHP-%5E8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-003B57?logo=sqlite&logoColor=white)
![Pest](https://img.shields.io/badge/tested_with-Pest-F28D1A)
<!-- TODO: tambahkan badge lisensi setelah file LICENSE dibuat, mis. ![License](https://img.shields.io/badge/license-MIT-green) -->

[Lapor bug / usul fitur](https://github.com/DickyAndrean07/ai-subdomain-guard/issues) · [PRD](PRD.md) · [Task tracker](TASKS.md) · [Roadmap & changelog](VERSIONS.md)
<!-- TODO: tambahkan link demo bila sudah ada tautan demo yang dapat diakses -->

</div>

## Daftar isi

- [Tentang proyek](#tentang-proyek)
- [Screenshot](#screenshot)
- [Fitur utama](#fitur-utama)
- [Arsitektur & alur kerja](#arsitektur--alur-kerja)
- [Tech stack](#tech-stack)
- [Memulai](#memulai)
- [Environment variable](#environment-variable)
- [Struktur folder](#struktur-folder)
- [Batas keamanan & keterbatasan](#batas-keamanan--keterbatasan)
- [Dokumentasi teknis lanjutan](#dokumentasi-teknis-lanjutan)
- [Deployment](#deployment)
- [Kontribusi](#kontribusi)
- [Lisensi](#lisensi)
- [Kontak](#kontak)

## Tentang proyek

Subdomain Guard membantu operator Diskominfo memeriksa subdomain layanan publik secara terkontrol. Aplikasi ini memeriksa **halaman beranda (atau path terdaftar)** dari host yang disetujui, lalu merangkum tiga hal yang **dipisahkan secara tegas**: indikasi konten judi online/SEO spam, ketersediaan akses HTTPS, dan kondisi sertifikat SSL/TLS.

Analisis bersifat **deterministik berbasis aturan** (bukan LLM). Hasilnya adalah bahan tinjauan operator, **bukan vonis**: perbedaan respons antar-identitas bukan bukti cloaking, dan status "Tidak ada indikasi judol" hanya berlaku untuk halaman yang diperiksa, bukan klaim aman untuk halaman lain. Bila ada temuan, operator dapat meneruskan laporan ke PIC divisi terkait lewat WhatsApp dan mencetak laporan PDF/Excel.

Dikembangkan oleh Dicky dan Bagus pada program magang di Diskominfo.

## Screenshot

<table>
  <tr>
    <td align="center"><img src="docs/assets/dashboard.jpg" alt="Ringkasan dan antrean Perlu ditinjau Subdomain Guard" width="100%"><br><b>Ringkasan &amp; "Perlu ditinjau"</b><br><sub>/dashboard</sub></td>
    <td align="center"><img src="docs/assets/reports.png" alt="Pusat Laporan Subdomain Guard dengan filter WIB dan ekspor PDF/Excel" width="100%"><br><b>Pusat Laporan</b><br><sub>/reports</sub></td>
  </tr>
  <tr>
    <td align="center"><img src="docs/assets/scan-detail.jpg" alt="Detail scan dua identitas (regular_user dan bot_simulated)" width="100%"><br><b>Detail scan &amp; bukti</b><br><sub>/scans/{id}</sub></td>
    <td align="center"><img src="docs/assets/pdf-letter.jpg" alt="Laporan PDF surat resmi A4 Subdomain Guard" width="100%"><br><b>Laporan PDF surat resmi A4</b><br><sub>Unduh PDF</sub></td>
  </tr>
</table>

## Fitur utama

### Operator (semua halaman memerlukan login)

| Modul | Route | Kemampuan |
|---|---|---|
| **Ringkasan** | `/dashboard` | Statistik pemeriksaan, peta kategori layanan, dan antrean **Perlu ditinjau** dalam 3 jalur (Judol, Akses, SSL). Hasil `inconclusive` tampil sebagai *Perlu cek manual*; target `partial` karena redirect ke path lain di host yang sama tampil dengan tombol 1-klik `Gunakan <path>`. |
| **Target** | `/targets` | Kelola target (host), halaman terdaftar per target, kategori layanan, aktivasi/arsip. Target baru selalu dibuat **nonaktif**; arsip tidak menghapus riwayat. |
| **Scan & bukti** | `/scans`, `/scans/{id}` | Riwayat scan berfilter dan berpaginasi, detail bukti per identitas (`regular_user` dan `bot_simulated`), tiga label hasil terpisah, serta **Cetak Bukti PDF** per scan (`/scans/{id}/pdf`). |
| **Review temuan** | `/scans/{id}` | Tinjau temuan dengan alasan wajib dan jejak event append-only (optimistic locking). |
| **Laporan** | `/reports` | Periode Harian, Mingguan (Senin–Minggu WIB), Bulanan (WIB), dan rentang manual; jenis laporan Judol / Ketersediaan Akses / Sertifikat SSL-TLS yang dipisahkan; rekap harian yang dapat diklik ke rincian; **Unduh PDF** (surat resmi A4) dan **Unduh Excel** (`.xlsx` asli). |
| **Jadwal otomatis** | `/schedule` | Scan harian pada jam WIB dengan preview 24-jam, batas tanggal izin, status siklus terakhir, dan alasan skip/terlewat. Default **nonaktif**. |
| **Contacts** | `/contacts` | Nomor WhatsApp (laporan manual via `wa.me`) dan **Telegram Chat ID** (notifikasi otomatis via Bot API dengan cooldown anti-spam 24 jam, tombol **Kirim Tes**, dan riwayat log) per divisi (Judol, Akses, SSL/TLS). |
| **Akun** | `/settings/*` | Profil, tampilan, serta keamanan akun (2FA dan passkey). Registrasi publik dinonaktifkan. |

### Pemeriksaan yang dilakukan

| Pemeriksaan | Yang dicatat | Catatan kejujuran hasil |
|---|---|---|
| **Indikasi judol/SEO spam** | `suspicious_content`, `no_signal`, `inconclusive` per identitas | `no_signal` ditampilkan sebagai *Tidak ada indikasi judol pada halaman ini*; bukan klaim aman. |
| **Ketersediaan akses** | `responding`, `responding_with_error`, `unreachable_from_probe`, `inconclusive` | Satu kegagalan bukan berarti situs down; HTTP `403`/`429` berhenti pada percobaan pertama; konfirmasi ulang berbatas 2 percobaan hanya untuk kegagalan koneksi/DNS/timeout. |
| **Sertifikat SSL/TLS** | `valid`, `expiring_soon` (≤ 30 hari), `invalid`, `inconclusive` | Diperiksa satu kali per hostname (`host:443`) dengan verifikasi TLS ketat dan IP pinning; tanpa fallback tidak aman. |

## Arsitektur & alur kerja

```mermaid
flowchart TD
    A["Operator login (/login)"] --> B["Daftarkan target dan halaman (/targets) - Default Nonaktif"]
    B --> C{"Pemicu Scan"}
    C -->|Manual| D["Sesi Scan Publik Terbatas atau Mode Fixture"]
    C -->|Otomatis Harian WIB| E["Scheduler (schedule:work) - Jendela 15 menit, tanpa catch-up"]

    D --> F["Antrean Database Queue (queue:scans)"]
    E --> F
    F --> G["Queue Worker (queue:work)"]

    G --> H["Gerbang Keamanan: Allowlist, DNS IPv4/IPv6, Blok IP Privat, IP Pinning, TLS Ketat, Mutex"]
    H --> I["Scan Terpadu"]

    I --> J1["1. Indikasi Judol / SEO Spam (2 identitas, analyzer deterministik)"]
    I --> J2["2. Ketersediaan Akses HTTPS (reuse bukti scan, maks 2 percobaan)"]
    I --> J3["3. Sertifikat SSL/TLS (1x per hostname, ambang 30 hari)"]

    J1 --> K["Dashboard: Perlu ditinjau (/dashboard) · Laporan (/reports) · Bukti PDF"]
    J2 --> K
    J3 --> K

    K --> M1["Indikasi jelas: Notifikasi Telegram Otomatis & Lapor WA PIC (/contacts)"]
    K --> M2["Inconclusive: Perlu cek manual (tanpa Lapor WA)"]
    K --> M3["Partial redirect same-host: Tombol 1-klik Gunakan path"]
```

<details>
<summary><b>Diagram arsitektur proses &amp; lapisan keamanan jaringan</b></summary>

```mermaid
flowchart LR
    subgraph Runtime["Tiga Proses Terpisah (Lokal / Server)"]
        W["Web Server (php artisan serve) - UI Operator, Laporan, Export"]
        S["Scheduler (php artisan schedule:work) - Evaluasi Jadwal WIB"]
        Q["Queue Worker (php artisan queue:work) - Eksekusi Job Scan"]
    end

    subgraph Storage["Penyimpanan dan Sinkronisasi Lokal"]
        DB[("SQLite Database (Data, Queue, Session, Lease)")]
        LOCK["File Mutex (network-request.lock) + Cooldown >= 2s"]
    end

    subgraph Gate["Lapisan Keamanan Egress (Pre-Socket)"]
        G1["1. Dataset dan Trigger Gate (fixture/public, manual/scheduled)"]
        G2["2. Host dan DNS Policy (Allowlist, Resolve A/AAAA/CNAME)"]
        G3["3. Anti-SSRF IP Policy (Blok Private, Loopback, Metadata)"]
        G4["4. Pinned Transport (CURLOPT_RESOLVE, TLS Ketat, Redirect OFF)"]
    end

    TARGET["Subdomain Layanan Publik (HTTPS :443)"]

    W <--> DB
    S --> DB
    Q <--> DB
    Q --> LOCK
    LOCK --> G1 --> G2 --> G3 --> G4 --> TARGET
```

</details>

<details>
<summary><b>Entity-Relationship Diagram (ERD) database aktual</b></summary>

```mermaid
erDiagram
    users ||--o{ scans : "triggers"
    users ||--o{ review_events : "reviews"
    users ||--o{ availability_checks : "triggers"
    users ||--o{ certificate_checks : "triggers"
    users ||--o{ public_scan_sessions : "activates"
    users ||--o{ public_schedule_settings : "updates"

    targets ||--o{ target_pages : "has_registered_pages"
    targets ||--o{ scans : "scanned_in"
    targets ||--o{ findings : "has_findings"
    targets ||--o{ availability_checks : "checked_for_access"
    targets ||--o{ certificate_checks : "checked_for_tls"

    scans ||--o{ observations : "records_2_identities"
    scans ||--o{ finding_occurrences : "detects"
    scans ||--o{ availability_checks : "links_unified_access"
    scans ||--o{ certificate_checks : "links_unified_tls"

    observations ||--o{ finding_occurrences : "provides_evidence"
    findings ||--o{ finding_occurrences : "occurs_in"
    findings ||--o{ review_events : "audited_by"
```

Lihat rincian kolom setiap tabel dan penjelasan skema lengkap di [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

</details>

## Tech stack

| Lapisan | Teknologi |
|---|---|
| Bahasa & framework | PHP `^8.3` (CI memakai 8.6), Laravel 13 |
| UI | Livewire 4, Flux, Blade, Tailwind CSS 4 |
| Build frontend | Vite (via `vite-plus`) |
| Autentikasi | Laravel Fortify (login, reset password, verifikasi email, 2FA, passkey) |
| Database, queue, cache, session | SQLite (default), driver `database` |
| Laporan | `barryvdh/laravel-dompdf` (PDF), `openspout/openspout` (XLSX) |
| Kualitas kode | Pest, Larastan (PHPStan), Laravel Pint |
| CI | GitHub Actions ([tests.yml](.github/workflows/tests.yml)) |

## Memulai

### Prasyarat

- PHP `^8.3` dengan ekstensi `curl`, `openssl`, `dom`, `mbstring`, `sqlite3`, `pdo_sqlite`, `fileinfo`, `gd`, `intl`, `zip`
- Composer 2
- Node.js dan npm (CI memakai Node 22)
- Git

### Instalasi

```bash
git clone https://github.com/DickyAndrean07/ai-subdomain-guard.git
cd ai-subdomain-guard
composer setup
```

`composer setup` menjalankan `composer install`, menyalin `.env.example` ke `.env`, `php artisan key:generate`, `php artisan migrate --force`, `npm install`, dan `npm run build`.

### Konfigurasi akun operator

Seeder membaca password dari environment (tidak ada password default di repo). Tambahkan ke `.env` lalu jalankan seeder:

```dotenv
OPERATOR_PASSWORD=isi-password-anda
```

```bash
php artisan db:seed
```

Seeder membuat/memperbarui akun operator **`operator@diskominfo.local`** (Nama: *Operator Diskominfo*). Jika juga ingin membuat akun tim tambahan (`dicky@diskominfo.local` dan `bagus@diskominfo.local`), isi `OPERATOR_DICKY_PASSWORD` dan `OPERATOR_BAGUS_PASSWORD` di `.env`.

### Menjalankan mode demo fixture (aman, tanpa request publik)

Mode default (`SCANNING_DATASET=fixture`) hanya berkomunikasi dengan server fixture loopback. Jalankan masing-masing perintah di terminal terpisah:

```bash
# 1. Aplikasi web (http://127.0.0.1:8000)
php artisan serve --host=127.0.0.1 --port=8000

# 2. Server fixture sintetis
php -S 127.0.0.1:18987 tests/Fixtures/router.php

# 3. Queue worker
php artisan queue:work database --queue=scans --tries=1 --timeout=50
```

Masuk di `http://127.0.0.1:8000/login`, buka detail sebuah target, lalu antrekan scan fixture dan lihat hasilnya di **Riwayat scan**. Hentikan tiap proses dengan `Ctrl+C`.

> [!NOTE]
> Web server **tidak** menjalankan scheduler maupun queue worker. Untuk scan terjadwal, jalankan `php artisan schedule:work` sebagai proses terpisah.

### Pengujian dan kualitas kode

```bash
php artisan test --compact
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=512M
npm run build
```

`composer ci:check` menjalankan rangkaian yang sama dengan CI (`config:clear`, Pint, PHPStan, dan seluruh tes). Tes memakai SQLite terisolasi dan menolak DNS/transport publik. Untuk benchmark batas renderer PDF secara terisolasi, jalankan `php artisan test --compact tests/Feature/ReportBenchmarkTest.php`.

<details>
<summary><b>Mode publik (hanya dengan izin tertulis) dan database terpisah</b></summary>

Pemeriksaan ke host publik **dinonaktifkan secara default** (`enabled=false`, `transport_verified=false`, `approval=null` di `config/public-network.php`) dan hanya boleh dijalankan untuk host yang disetujui. Panduan ini bukan perintah untuk dijalankan tanpa izin.

- Dataset publik **wajib memakai file SQLite terpisah** yang diinisialisasi sebelum migrasi, pada direktori privat di luar `public/`:

  ```bash
  php artisan scan:init-public-database <path-baru.sqlite>
  ```

- Database lama yang sudah berisi data wajib dimigrasi dengan `SCANNING_DATASET=fixture`. Database yang sudah berstatus `public` tanpa bukti bootstrap dikarantina sebagai `ambiguous_existing`. Sebelum migrasi pada database berisi riwayat, buat backup dan lakukan rehearsal pada salinan.
- Cek kesiapan secara offline (tanpa DNS/HTTP): `php artisan scan:public-preflight`. Exit code 1 saat izin atau bukti keamanan belum lengkap adalah penolakan yang diharapkan.
- Konfigurasi izin privat dimuat saat runtime dari berkas yang ditunjuk `PUBLIC_NETWORK_CONFIG_FILE`; berkas ini tidak boleh masuk Git.
- Satu mesin memakai mutex `storage/app/private/network-request.lock` untuk seluruh trigger fixture/publik. Jangan menghapus lock saat proses aktif.
- Scan terjadwal memerlukan tiga proses dengan environment yang sama (`DB_DATABASE`, `SCANNING_DATASET=public`, `SCANNING_RESERVATIONS_ENABLED=true`, `PUBLIC_NETWORK_CONFIG_FILE`): web server, `php artisan queue:work database --queue=scans`, dan `php artisan schedule:work`. Bila perangkat mati melewati jendela 15 menit dari jam jadwal WIB, siklus hari itu dicatat `Terlewat` tanpa catch-up dan tidak pernah dijalankan dua kali pada tanggal WIB yang sama (`UNIQUE(scheduled_date_wib)`).

Rincian: [docs/SCHEDULED-DAILY-SCAN.md](docs/SCHEDULED-DAILY-SCAN.md) dan [docs/PILOT-HANDOFF.md](docs/PILOT-HANDOFF.md).

</details>

<details>
<summary><b>Scheduler fixture lokal (opsional)</b></summary>

Scheduler fixture nonaktif sampai target dipilih eksplisit di `.env`:

```dotenv
FIXTURE_SCHEDULER_ENABLED=true
FIXTURE_SCHEDULER_TARGET_ID=123
FIXTURE_SCHEDULER_INTERVAL=everyMinute
```

Ganti `123` dengan ID target fixture, lalu periksa dan jalankan:

```bash
php artisan schedule:list
php artisan schedule:work
```

Gunakan `php artisan schedule:run` untuk satu tick sebagai smoke test. Worker queue tetap harus hidup.

</details>

## Environment variable

Daftar ini hanya memuat variabel khusus aplikasi. Variabel standar Laravel (`APP_*`, `DB_*`, `LOG_*`, `MAIL_*`, dan sebagainya) tersedia di [.env.example](.env.example). **Jangan pernah menaruh nilai rahasia di Git.**

| Variabel | Fungsi |
|---|---|
| `OPERATOR_PASSWORD` | Password akun operator utama (`operator@diskominfo.local`) untuk `php artisan db:seed`. Isi secara lokal di `.env` tanpa menaruh nilai asli di Git. |
| `OPERATOR_DICKY_PASSWORD`, `OPERATOR_BAGUS_PASSWORD` | Opsional: password akun tim tambahan (`dicky@diskominfo.local`, `bagus@diskominfo.local`) untuk seeder. |
| `SCANNING_DATASET` | Dataset aktif: `fixture` (default) atau `public`. |
| `SCANNING_RESERVATIONS_ENABLED` | Mengaktifkan reservasi request berbasis SQLite; default aktif saat `APP_ENV=local`. |
| `SCANNING_MUTEX_PATH` | Lokasi file mutex request jaringan (default `storage/app/private/network-request.lock`). |
| `PUBLIC_NETWORK_CONFIG_FILE` | Path berkas konfigurasi izin privat untuk mode publik. Jangan di-commit. |
| `FIXTURE_TRANSPORT_HOST`, `FIXTURE_TRANSPORT_PORT`, `FIXTURE_TRANSPORT_PATH` | Alamat server fixture loopback (hanya host loopback, bukan host publik). |
| `FIXTURE_SCHEDULER_ENABLED` | Mengaktifkan scheduler fixture lokal (default `false`). |
| `FIXTURE_SCHEDULER_TARGET_ID`, `FIXTURE_SCHEDULER_INTERVAL` | Target dan interval scheduler fixture. |
| `TELEGRAM_NOTIFICATIONS_ENABLED` | Mengaktifkan notifikasi otomatis Telegram via Bot API (default `false`, opt-in eksplisit). |
| `TELEGRAM_BOT_TOKEN` | Token bot dari `@BotFather` (simpan hanya di `.env` lokal, jangan di-commit). |
| `TELEGRAM_COOLDOWN_MINUTES` | Jeda anti-spam per kasus (menit, default `1440` = 24 jam). |
| `PASSKEYS_USER_HANDLE_SECRET` | Secret handle passkey; bila kosong memakai `APP_KEY`. |
| `QUEUE_CONNECTION`, `SESSION_DRIVER`, `CACHE_STORE` | Default `database`; queue worker wajib hidup untuk memproses scan. |

## Struktur folder

```text
.
├── app/
│   ├── Console/       # Command Artisan (`scan:init-public-database`, `scan:public-preflight`, `scan:public`, `scan:public-daily-tick`)
│   ├── Health/        # Checker ketersediaan akses dan sertifikat SSL/TLS
│   ├── Http/          # Controller halaman operator
│   ├── Jobs/          # Job scan fixture/publik dan job pemeriksaan akses/SSL
│   ├── Livewire/      # Aksi Livewire (mis. logout)
│   ├── Models/        # Target, Scan, Observation, Finding, kontak insiden, dan lain-lain
│   ├── Network/       # Kebijakan target/IP/DNS, transport HTTPS ter-pinning, fixture
│   ├── Reports/       # Query laporan, filter periode WIB, ekspor XLSX
│   ├── Scanning/      # Orchestrator, analyzer deterministik, gate dataset dan jadwal
│   └── Support/       # Kategori layanan, tautan WhatsApp, dan notifikasi otomatis Telegram
├── config/            # Termasuk scanning, public-network, reports, operators, telegram
├── database/          # Migrasi, factory, seeder (SQLite lokal di database/*.sqlite, diabaikan Git)
├── docs/              # Panduan jadwal harian, handoff pilot, evaluasi B03/B04
├── resources/         # Blade (termasuk halaman Livewire di views/pages), CSS, dan JavaScript
├── routes/            # web.php, settings.php, console.php
└── tests/             # Tes Pest dan fixture loopback (tests/Fixtures)
```

Dokumen proyek di root: [PRD.md](PRD.md), [TASKS.md](TASKS.md), [VERSIONS.md](VERSIONS.md), [AGENTS.md](AGENTS.md).

## Batas keamanan & keterbatasan

- Pemeriksaan hanya menjangkau **beranda/path terdaftar**; injeksi di path dalam tidak terlihat. Simulasi User-Agent **bukan** Googlebot asli.
- Redirect tidak diikuti otomatis; HTTPS memakai IP pinning, validasi DNS/IP publik, serta batas request, byte, timeout, dan concurrency.
- Hasil `inconclusive`/`no_signal` adalah observasi, bukan vonis. Hasil pemeriksaan ketersediaan akses dan sertifikat SSL/TLS dipisahkan dari temuan judol dan bukan otomatis berarti "situs down" atau insiden terkonfirmasi.
- Evidence ditampilkan sebagai teks yang di-escape; PDF/Excel tidak memuat HTML mentah dan Excel dilindungi dari formula injection.
- Status `T05-publik` masih **BLOCKED** (isolasi egress tingkat OS belum terbukti). Versi saat ini adalah pra-rilis (`v0.2.0-beta.1`); rilis produksi `v1.0.0` dan penerimaan akhir (`T15`) belum selesai. Lihat [TASKS.md](TASKS.md).
- Batas dataset laporan masih provisional (31 hari, 1.000 findings, 5.000 occurrences); renderer PDF saat ini terbukti untuk 20 findings, 25 occurrences, dan 25 evidence.
- Dua migrasi historis fitur `index_signals` yang sudah di-de-scope (`2026_12_03_000002`, `2026_12_03_000003`) dipertahankan sebagai riwayat skema non-destruktif; kedua tabel tersebut inert dan tidak digunakan oleh aplikasi.

## Dokumentasi teknis lanjutan

| Dokumen | Isi |
|---|---|
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Flowchart alur kerja, arsitektur keamanan jaringan, dan ERD database aktual |
| [PRD.md](PRD.md) | Kebutuhan produk dan keputusan (agreed/proposed/open) |
| [TASKS.md](TASKS.md) | Status task beserta bukti pengujian |
| [VERSIONS.md](VERSIONS.md) | Roadmap dan changelog nyata |
| [docs/SCHEDULED-DAILY-SCAN.md](docs/SCHEDULED-DAILY-SCAN.md) | Arsitektur dan operasi jadwal harian WIB |
| [docs/B03-B04-EVALUATION.md](docs/B03-B04-EVALUATION.md) | Metodologi dan evaluasi pemeriksaan ketersediaan/TLS |
| [docs/PILOT-HANDOFF.md](docs/PILOT-HANDOFF.md) | Gate pilot dan serah terima |
| [docs/T05-T15-PLAN.md](docs/T05-T15-PLAN.md) | Rencana teknis T05/T14/T15 |

## Deployment

Belum ada deployment produksi. Pengembangan dan demo dilakukan di laptop (Windows/Herd); deployment ke server dinas **tidak** dilakukan tanpa izin terpisah. Rancangan operasi scheduler dan queue worker untuk server nanti ada di [docs/SCHEDULED-DAILY-SCAN.md](docs/SCHEDULED-DAILY-SCAN.md).

## Kontribusi

Proyek ini dikerjakan oleh tim magang. Untuk kontribusi atau masukan, buka [issue](https://github.com/DickyAndrean07/ai-subdomain-guard/issues) atau pull request dari branch fitur (bukan langsung ke `main`). Sebelum mengirim perubahan:

```bash
vendor/bin/pint
vendor/bin/phpstan analyse --memory-limit=512M
php artisan test --compact
```

Baca [AGENTS.md](AGENTS.md) dan [PRD.md](PRD.md) untuk batas scope dan keamanan crawler.

## Lisensi

<!-- TODO: tentukan lisensi dan tambahkan file LICENSE. Saat ini composer.json masih memuat "license": "MIT" bawaan starter kit Laravel, tetapi repo belum memiliki file LICENSE. -->
Belum ditetapkan.

## Kontak

<!-- TODO: isi kontak resmi tim, mis. nama dan email/akun GitHub pengelola -->
Dikembangkan oleh Dicky Andrean ([@DickyAndrean07](https://github.com/DickyAndrean07)) dan Bagus.
