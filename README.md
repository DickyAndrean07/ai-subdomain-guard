# Subdomain Guard — panduan lokal

Panduan ini mencakup mode demo fixture sintetis loopback serta ringkasan fitur operasional yang telah terverifikasi pada branch `feature/beranda-dan-crawler`. Simulasi User-Agent bukan Googlebot asli, dan hasil fixture bukan klaim akurasi dunia nyata. Mode crawl publik memerlukan izin eksplisit, database publik terpisah, dan tetap mematuhi batas keamanan di [PRD.md](PRD.md).

Plan teknis T05/T14/T15: [docs/T05-T15-PLAN.md](docs/T05-T15-PLAN.md).
Gate izin, operasi dan checklist penerimaan: [docs/PILOT-HANDOFF.md](docs/PILOT-HANDOFF.md).

## Menyiapkan aplikasi lokal

Jalankan dari root repo setelah dependency tersedia:

```powershell
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8027
```

Migrasi berlaku pada database yang dipilih oleh `.env`. Untuk gate dan tes otomatis, gunakan database SQLite terisolasi; jangan menjalankan migrasi destruktif atau pengujian terhadap database demo.

Perubahan T05 menambah marker dataset (`scan_dataset`), bukti bootstrap
(`scan_dataset_bootstrap`), dan tabel attempt publik. Sebelum memakai source
ini pada database lama, backup dan rehearsal migrasi pada salinan dahulu.
Database lama (termasuk yang belum memiliki baris `targets`/`scans`) wajib
dimigrasi dengan `SCANNING_DATASET=fixture`; migrasi dengan
`SCANNING_DATASET=public` tanpa inisialisasi pra-migrasi melalui
`php artisan scan:init-public-database <path-baru.sqlite>` pada direktori privat
khusus operator (di luar `public/`, bukan UNC/symlink, ACL hanya operator +
`SYSTEM`/`Administrators`) akan ditolak. Bila bootstrap gagal sesudah pembuatan
file, tidak ada penghapusan otomatis; periksa artefak secara manual pada path
yang dilaporkan. Database yang sudah terlanjur berstatus `public` tanpa bukti
bootstrap dikarantina sebagai `ambiguous_existing` tanpa mengubah marker/data
(lihat jalur koreksi non-destruktif dan batas ACL Windows pada
[docs/PILOT-HANDOFF.md](docs/PILOT-HANDOFF.md)).
Sesi implementasi ini tidak menerapkan migrasi ke database demo.

## Fixture, worker, dan scheduler

Terminal fixture:

```powershell
php -S 127.0.0.1:18987 tests/Fixtures/router.php
```

Konfigurasi `.env` lokal untuk transport fixture:

```dotenv
QUEUE_CONNECTION=database
FIXTURE_TRANSPORT_HOST=127.0.0.1
FIXTURE_TRANSPORT_PORT=18987
FIXTURE_TRANSPORT_PATH=/normal
```

Terminal worker:

```powershell
php artisan queue:work database --queue=scans --tries=1 --timeout=50
```

Scheduler tetap nonaktif sampai target fixture dipilih eksplisit:

```dotenv
FIXTURE_SCHEDULER_ENABLED=true
FIXTURE_SCHEDULER_TARGET_ID=123
FIXTURE_SCHEDULER_INTERVAL=everyMinute
```

Ganti `123` dengan ID target fixture yang dipilih. Periksa jadwal dan jalankan scheduler di terminal terpisah:

```powershell
php artisan schedule:list
php artisan schedule:work
```

Scheduler hanya memasukkan scan terjadwal ke database queue. Worker tetap harus hidup. Untuk satu tick yang due, gunakan `php artisan schedule:run` sebagai smoke test. Hentikan web server, fixture server, scheduler, dan worker dengan `Ctrl+C`. Tidak ada cron sistem pada demo ini.

## Verifikasi

Tes otomatis memakai SQLite terisolasi dan fixture lokal:

```powershell
php artisan test --compact
vendor\bin\pint --test
vendor\bin\phpstan analyse --memory-limit=512M --error-format=table
npm run build
git diff --check
```

Halaman riwayat dan detail hanya tersedia bagi operator terautentikasi. Evidence remote ditampilkan sebagai teks escaped; dashboard tidak memuat iframe atau aset host target.

PHPUnit memakai batas memori 512 MiB agar regression gabungan termasuk PDF
dapat berjalan; ini bukan kenaikan limit dataset/renderer produk. DNS dan
transport publik ditolak pada testing, termasuk subprocess yang mewarisi
`GUARD_TEST_NETWORK=1`; HTTP Laravel menolak stray request. Guard aplikasi
bukan sandbox egress tingkat OS. Bukti isolasi seluruh proses tetap wajib
sebelum T05 dinyatakan DONE.

## Kesiapan publik (belum diaktifkan)

`php artisan scan:public-preflight` memeriksa konfigurasi/dataset secara offline.
Exit 1 saat izin O-02, bukti keamanan, atau database publik belum siap adalah
hasil penolakan yang diharapkan; command ini tidak melakukan DNS/HTTP.

Command `scan:public {target}` tersedia untuk satu target yang kelak disetujui,
memakai runner bersama, maksimal dua request, tanpa retry/redirect. Alur
persistensi/analisis diuji dengan transport double; command ditolak tanpa
gate T05/O-02. Belum ada run publik nyata atau scheduler publik. Jangan
mengaktifkan konfigurasi sebelum blocker di TASKS ditutup dan izin diterima.
Jeda antarcommand juga harus memenuhi cooldown global (minimal dua detik
sesudah request); penolakan tidak melakukan retry otomatis.

Satu laptop/checkout memakai mutex `storage/app/private/network-request.lock`
yang sama untuk trigger fixture/publik, terpisah dari database. Jangan menghapus
lock saat proses aktif. Operator password kini dibaca melalui konfigurasi;
set environment secara privat sebelum provisioning dan jangan menyimpan cache
konfigurasi berisi password di Git/artefak publik.

## Fitur operasional utama

- **Ringkasan & `Perlu ditinjau` (`/dashboard`):** menampilkan ringkasan pemeriksaan, peta kategori layanan, dan antrean **Perlu ditinjau** dalam 3 jalur (Indikasi Judol, Ketersediaan Akses, Sertifikat SSL/TLS), termasuk target aktif berstatus `inconclusive` (*Perlu cek manual*) serta target `partial` redirect same-host dengan tombol 1-klik `Gunakan <path>`.
- **Contacts & Eskalasi WhatsApp (`/contacts`):** pengaturan nomor WhatsApp PIC per divisi; tombol **Lapor WA →** membuka `https://wa.me/` dengan draf laporan tersanitasi (tanpa HTML/tautan judi mentah) untuk ditinjau operator sebelum dikirim.
- **Riwayat Scan & Cetak Bukti PDF (`/scans`, `/scans/{scan}/pdf`):** daftar pemeriksaan berfilter + detail bukti per observasi, serta cetak bukti formal A4 PDF per scan.
- **Pusat Laporan (`/reports`):** preset periode Harian, Mingguan (Senin–Minggu WIB), Bulanan (WIB), dan rentang manual; pemisahan jenis laporan Judol, Ketersediaan Akses, dan Sertifikat SSL/TLS; rekap harian klik-ke-detail terdeduplikasi; ekspor **Unduh PDF** (format surat resmi A4) dan **Unduh Excel** (`.xlsx` asli via OpenSpout dengan proteksi formula injection).
- **Jadwal Otomatis (`/schedule`):** pengaturan jadwal scan harian WIB dengan preview jam 24-jam dan batas tanggal izin; memerlukan `php artisan schedule:work` dan `php artisan queue:work database --queue=scans` tetap aktif.

## Laporan PDF & Excel

Setelah login operator, buka `/reports`. Filter tanggal menggunakan WIB; query laporan mengubahnya ke UTC dengan batas akhir eksklusif. Kategori dan status review hanya memfilter finding, occurrence, dan evidence; total scan tetap dihitung terpisah dari scan yang memiliki finding cocok.

Tautan `Unduh PDF` menghasilkan laporan privat format surat resmi A4 tanpa resource remote, dan `Unduh Excel` menghasilkan file `.xlsx` dengan filter serta angka yang konsisten dengan tampilan layar. Evidence tanpa relasi `finding_occurrences.observation_id` tidak dipasangkan secara tebakan.

Batas dataset laporan masih provisional: 31 hari, 1.000 findings, dan 5.000 occurrences. Batas renderer yang terbukti saat ini terpisah: 20 findings, 25 occurrences, dan 25 evidence. Rendering di atas batas ditolak sebelum pemotongan atau hydration besar; persempit filter bila pesan batas muncul. Benchmark terisolasi dijalankan dengan:

```powershell
php artisan test --compact tests/Feature/ReportBenchmarkTest.php
```

PDF menampilkan lifecycle scan, finding, occurrence, ringkasan status review saat ini, dan evidence yang benar-benar terhubung lewat `observation_id`. Occurrence tanpa observation tetap dihitung pada tabel occurrence dan ditandai `Tidak terhubung`; tidak ada riwayat `review_event` individual yang diklaim di PDF ini. Validasi PDF aktual pada gate memakai `pdfinfo` yang sudah tersedia secara lokal; Chrome accessibility text dan print preview lokal juga diperiksa. `pdftotext`/qpdf tidak tersedia dan tidak ada alat PDF tambahan yang dipasang.

## Batas beranda & perbandingan antar-identitas (FR-05)

- Ringkasan operator (`/dashboard`), detail scan (`/scans/{id}`), dan catatan PDF memuat penjelasan eksplisit bahwa pemeriksaan hanya melihat beranda saat diperiksa dan status `no_signal` tidak berarti seluruh subdomain bersih karena injeksi sering berada di path dalam.
- Detail scan (`/scans/{id}`) menampilkan perbandingan non-vonis antara `regular_user` dan `bot_simulated` (`signal_asymmetry` sebagai petunjuk tinjauan/indikasi cloaking, `response_difference` netral untuk variasi konten biasa seperti `/variation`, atau `inconclusive` bila observasi tidak lengkap) tanpa mengubah kategori, perilaku, maupun fingerprint `findings`.
- **Catatan riwayat migrasi `index_signals` (inert / de-scoped)**: fitur manual `index_signals` telah dilepas dari kode/UI (tidak ada route, tampilan, command demo, analisis, maupun integrasi laporan/PDF). Dua file migrasi yang sudah pernah `Ran` (`2026_12_03_000002_create_index_signals_table.php` dan `2026_12_03_000003_create_index_signal_review_events_table.php`) sengaja dipertahankan sebagai riwayat skema non-destruktif; kedua tabel tersebut kini **inert** dan keterbatasannya adalah instalasi database baru tetap akan membuat kedua tabel kosong tersebut saat `php artisan migrate`.

## Pemantauan ketersediaan (B03) & sertifikat TLS (B04) — modul opsional

- Kedua modul opsional ini disimpan pada tabel dan riwayat **terpisah** (`availability_checks` dan `certificate_checks`) sehingga tidak mengubah temuan, fingerprint, kategori, atau laporan judol/SEO spam. Tidak ada jadwal probe publik otomatis dan tidak ada notifikasi Telegram.
- **B03 (Availability Checker)** memeriksa hanya URL halaman exact yang terdaftar pada target. Respons HTTP `200–399` dicatat sebagai `responding` (tanpa mengikuti redirect); HTTP `403`/`429` berhenti pada percobaan pertama sesuai *stop policy* dan HTTP `5xx` dicatat sebagai `responding_with_error` (bukan situs down). Konfirmasi ulang berbatas (maks 2 percobaan dengan jeda minimal 2 detik) hanya berjalan pada kegagalan DNS/koneksi/timeout; ambang `2/2` menandai `unreachable_from_probe` beserta pemberitahuan dalam aplikasi (bukan bukti global situs down), sedangkan kegagalan tunggal tanpa konfirmasi tuntas dicatat `inconclusive`.
- **B04 (Certificate/TLS Checker)** memeriksa sertifikat satu kali pada level hostname (`host:443`) menggunakan verifikasi TLS ketat (`CURLOPT_SSL_VERIFYPEER=true`, `CURLOPT_SSL_VERIFYHOST=2`, IP pinning `CURLOPT_RESOLVE`, tanpa fallback tidak aman). Ambang peringatan `expiring_soon` adalah `<= 30` hari; kegagalan koneksi/handshake tanpa bukti cacat spesifik dicatat `inconclusive`.
- Tombol **"Scan halaman ini"** menjalankan rangkaian terpadu: indikasi judol/SEO spam + B03 untuk URL exact (memakai ulang bukti HTTP percobaan #1 scan sehingga tetap dalam batas `max_requests=2`; konfirmasi B03 ke-2 hanya dijalankan bila percobaan #1 gagal koneksi/DNS/timeout, bukan pada penolakan kebijakan/SSRF) + 1 koneksi TLS B04 pada level hostname (`host:443`). Tombol **"Scan semua halaman terdaftar"** menjalankan judol + B03 per halaman dan B04 hanya satu kali per hostname. Tombol B03/B04 terpisah tetap tersedia untuk cek ulang manual.
- Detail scan (`/scans/{id}`) menampilkan tiga label terpisah (**Indikasi judol/SEO spam**, **Ketersediaan akses**, **Sertifikat TLS**) yang dikaitkan melalui ID tersimpan (`scan_id`/`unified_run_id`), tanpa backfill riwayat scan lama dan tanpa vonis tunggal "situs aman".
- Tombol manual di halaman detail target (`/targets/{id}`) hanya tampil dan aktif bila seluruh gate publik terpenuhi (dataset `public`, skema B03/B04 tersedia, target aktif, host berada di dalam cakupan domain resmi, dan Sesi Scan Publik Terbatas aktif). Bila tabel B03/B04 belum dimigrasikan pada database yang sedang berjalan, halaman detail target tetap terbuka aman dengan pesan penolakan yang jelas.
- Sebelum menerapkan migrasi additive (`2026_12_06_000005`, `2026_12_06_000006`, `2026_12_07_000001`) ke database riil yang berisi riwayat, wajib membuat backup privat terverifikasi dan rehearsal pada salinan terlebih dahulu. Catatan metodologi dan evaluasi tersedia di [docs/B03-B04-EVALUATION.md](docs/B03-B04-EVALUATION.md).

## Jadwal Otomatis Harian WIB (terpisah dari sesi manual)

- Panel operator `/schedule` (**Jadwal Otomatis**) memungkinkan pengaktifan/penonaktifan jadwal harian sekali sehari dengan jam WIB (`Asia/Jakarta`) dan tanggal berakhir izin yang dipilih dari UI (default **Nonaktif**).
- Pemicu `scheduled` memerlukan blok kontrak privat `scheduled_daily` (`allowed: true`, referensi, batas hari, batas target/halaman) dan penerimaan risiko operasi tanpa operator yang terpisah dari sesi manual 120 menit. Setiap siklus mencakup semua target aktif dalam cakupan domain beserta seluruh halaman exact terdaftarnya (Scan Terpadu judol+B03 per halaman, B04 sekali per hostname).
- Bila perangkat mati melewati jendela 15 menit dari jam jadwal WIB, siklus hari itu dicatat sebagai `Terlewat` tanpa catch-up dan tidak pernah dijalankan dua kali pada tanggal WIB yang sama (`UNIQUE(scheduled_date_wib)`).
- Scheduler (`php artisan schedule:work`) dan queue worker (`php artisan queue:work database --queue=scans`) adalah proses terpisah dari web server. Rancangan lengkap laptop & server tersedia di [docs/SCHEDULED-DAILY-SCAN.md](docs/SCHEDULED-DAILY-SCAN.md). Tidak ada Windows Scheduled Task, cron server, atau jadwal publik live yang diaktifkan saat ini; `T05-publik` strict tetap `BLOCKED`.

## Mencoba versi Ruang Operator

Pada checkout perbandingan ini, buka http://127.0.0.1:8046/dashboard dan masuk dengan akun operator demo. SQLite berada di folder database checkout ini. Riwayat awal berasal dari salinan demo lokal. Halaman Ringkasan menampilkan scan yang dimulai sejak tengah malam WIB, target terdaftar, antrean temuan, serta aktivitas scan dan tinjauan. Dari kartu target buka detail, lalu gunakan tombol antrekan scan fixture. Periksa hasilnya di Riwayat scan. PDF dapat diunduh dari Laporan sesudah menerapkan filter.

Untuk menjalankan ulang versi ini, buka tiga terminal PowerShell di worktree yang sama, satu proses per terminal:

~~~powershell
php artisan serve --host=127.0.0.1 --port=8046
php -S 127.0.0.1:18989 tests/Fixtures/router.php
php artisan queue:work database --queue=scans --sleep=1 --tries=1 --timeout=50
~~~

Atur port fixture lokal ke 18989 dan biarkan scheduler nonaktif saat membandingkan dua versi. Hentikan tiap proses terminal dengan Ctrl+C. Khusus pratinjau yang dijalankan otomatis pada laptop ini, jalankan skrip lokal dari direktori worktree untuk menghentikan proses miliknya:

~~~powershell
& .\storage\app\private\verification\stop-preview.ps1
~~~
