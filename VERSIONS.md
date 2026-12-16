# Versions: Subdomain Guard

Diperbarui: 2026-12-16. **Pra-rilis terbaru: `v0.2.0-beta.1`** (belum rilis produksi `v1.0.0` dan belum melewati penerimaan akhir `T15`).

## Perbedaan istilah

- Versi dokumen `0.1`: revisi awal spesifikasi, bukan rilis aplikasi.
- Milestone: kumpulan kebutuhan yang direncanakan.
- Kandidat versi: source yang harus diuji dan direview; belum otomatis release.
- Rilis terverifikasi: versi yang melewati gate dan persetujuan, dengan source commit, bukti, tanggal dan batasan tercatat.
- Git commit/push dokumentasi tidak berarti fitur aplikasi tersedia. Tag tidak dibuat hanya untuk membuat checklist tampak selesai.

## Status sekarang

| Area | Bukti / status |
|---|---|
| Source saat snapshot | `main` @ `216f7e1` (pra-rilis `v0.2.0-beta.1`) |
| Stack | Laravel 13.45.0, PHP 8.6.0, Livewire, SQLite, `openspout/openspout` v5.15.4 (`.xlsx`), DomPDF (A4) |
| Implementasi | Subdomain Guard (tanpa LLM): CRUD target & halaman, Scan Terpadu (Judol + Akses HTTPS + SSL/TLS), Jadwal Otomatis harian WIB, Contacts & eskalasi WA 3 jalur, antrean `Perlu ditinjau` (termasuk `inconclusive` & 1-klik redirect same-host), pusat Laporan `/reports` (rekap harian, PDF surat resmi A4, Excel `.xlsx`), Cetak Bukti PDF per scan (`/scans/{scan}/pdf`), halaman `/login` bertema serasi, dan dokumentasi `docs/ARCHITECTURE.md` |
| Status task | T01-T04, T05-fixture, T06-T13, UI-01/UI-02, EV-01 DONE; fitur pascapilot diverifikasi lewat suite penuh **525/525 tes (2.995 assertion)**, Pint, PHPStan `0 errors`, Vite build, dan uji jadwal nyata `Run #4` (20/20 subdomain pada `pilot-public.sqlite`). T05-publik tetap BLOCKED pada bukti isolasi egress OS; T15 tetap BLOCKED |
| Batas jaringan | Guard aplikasi + IP pinning + TLS penuh aktif; bukti isolasi egress tingkat OS tetap belum tersedia |
| Rilis terakhir | `v0.2.0-beta.1` (pra-rilis / beta; belum rilis produksi `v1.0.0`) |

## Roadmap (semuanya PLANNED, bukan janji rilis)

### v0.1.0: demo CRUD dan crawler (M1)

Target checkpoint: Jumat **2026-12-04**, sesuai arahan CRUD + crawler runnable. Rincian engineering ada di PRD.

- T01-T11 selesai dengan bukti: aplikasi lokal, CRUD, auth minimal, dual-response homepage fetch, observasi/temuan/riwayat, manual trigger, scheduler fixture, keamanan dan tes.
- UI menyatakan batas beranda dan simulasi User-Agent. AI tidak aktif bila belum diintegrasikan.
- Pilot publik yang belum berizin tidak menghalangi demo fixture, tetapi **tidak** dapat diklaim memenuhi pilot lima host.
- Tidak otomatis mencakup PDF lengkap, AI, Telegram, screenshot, web down/SSL atau deployment.
- Release gate: seluruh task M1 DONE, reviewer menerima demo dan keterbatasan; tag/release remote perlu izin terpisah.
- Status: **PLANNED**. Commit kandidat, hasil gate, tanggal rilis: belum ada.

### v0.2.0: review, laporan dan pilot (M2)

- T12-T14: audit review, filter dan PDF konsisten, pilot minimal lima host yang disepakati.
- Deduplikasi temuan versus kemunculan ulang benar; bukti dan status jaringan tidak dicampur dengan vonis keamanan.
- Gate: tests dan PDF nyata, laporan pilot lengkap termasuk kegagalan, izin bukti jelas.
- Target tanggal: belum ditetapkan; boleh dipercepat hanya bila M1 stabil.
- Status: **PLANNED**, bukan fitur tersedia.

### v1.0.0: penerimaan luaran magang (M3)

- T15: versi teruji dan diterima, demo + source code + petunjuk reproducible + keterbatasan.
- Tidak mensyaratkan fitur opsional tanpa keputusan baru. Jika mentor menjadikan fitur opsional wajib, revisi PRD dan gate secara eksplisit.
- Fokus artikel pribadi ditentukan kemudian berdasarkan kontribusi dan hasil nyata.
- Status: **PLANNED**. Tanggal/penerimaan/commit: belum ada.

### Versi sesudahnya: belum diberi nomor

B01-B05 (AI, screenshot/Telegram, availability, TLS, halaman internal) tetap backlog. Jangan memberi nomor atau tanggal rilis seolah sudah disepakati.

## Changelog nyata

### Unreleased

- Added (Notifikasi Otomatis Telegram B02, `7d1272e`, 2026-12-16 WIB):
  - Pengiriman otomatis tersanitasi via Telegram Bot API (`TelegramNotifier`) saat indikasi terdeteksi pada jalur **Judol** (`FindingSynchronizer`), **Ketersediaan Akses** (`AvailabilityCheckRunner`), dan **Sertifikat SSL/TLS** (`CertificateCheckRunner`), dengan default opt-in (`TELEGRAM_NOTIFICATIONS_ENABLED=false`), bot token lokal-only di `.env`, redaksi token pada pesan error, fail-safe agar tidak mengganggu hasil scan, dan cooldown anti-spam default 24 jam (`telegram_notification_logs`).
  - Pengaturan **Telegram Chat ID** + toggle aktif per divisi, panduan 1 menit `@BotFather`, tombol **Kirim Tes** (`POST /contacts/{type}/test-telegram`), serta tabel riwayat pengiriman terbaru di `/contacts`.
  - **Verifikasi:** suite penuh **532/532 tes (3.037 assertion)** lulus, Pint lulus, PHPStan `0 errors`, Vite build lulus (`934ms`); backup privat `pilot-public-backup-20261216-pre-telegram.sqlite` + migrasi additive `2026_12_16_000001_add_telegram_notifications_support` diterapkan pada `pilot-public.sqlite` (`integrity_check=ok`, `fk=0`); pengiriman nyata ke akun Telegram operator terverifikasi diterima.
- Added & Fixed (Antrean `Perlu ditinjau` konten `inconclusive` + perbaikan filter tab dashboard, `d58dd5d`..`6134abf`):
  - Target aktif dengan scan `completed` yang memuat observasi `inconclusive` (mis. `bot_simulated` kosong) tampil di **Perlu ditinjau** dengan tombol **Lapor WA →** berisi draf koordinasi jujur (tanpa tuduhan judol), dan tombol filter `Semua / Judol / Akses / SSL` diperbaiki agar `.hidden` / `[hidden]` tidak tertimpa `.entry { display: flex }`.

### v0.2.0-beta.1 (Pra-rilis — 2026-12-10 WIB)

- **Status:** Pra-rilis (`beta`) yang di-merge ke `main` (berbasis implementasi hingga `216f7e1`). Bukan rilis produksi `v1.0.0`.
- **Cakupan terverifikasi:** seluruh fitur M1, M2, dan penyempurnaan operasional hingga halaman `/login` bertema **Subdomain Guard**, redirect root `/` ke `/dashboard` atau `/login`, dokumentasi arsitektur/flowchart/ERD (`docs/ARCHITECTURE.md`), serta README GitHub lengkap dengan logo dan screenshot.
- **Bukti verifikasi:** suite penuh **525/525 tes (2.995 assertion)**, Pint lulus, PHPStan `0 errors`, Vite build lulus, serta uji jadwal otomatis nyata `Run #4` (`2026-12-10 10:15 WIB`, 20/20 subdomain aktif pada `pilot-public.sqlite`).
- **Keterbatasan yang tetap berlaku:** berjalan lokal di laptop (belum deployment server), pemeriksaan fokus pada beranda/path terdaftar, simulasi User-Agent bukan Googlebot asli, `T05-publik` strict tetap `BLOCKED` pada isolasi egress tingkat OS, dan `T15` menunggu penerimaan akhir.

- Added & Improved (Antrean `Perlu ditinjau`, Contacts WA, Laporan PDF/Excel Resmi, Cetak Bukti PDF, Jadwal WIB & Rename `Subdomain Guard`, `feature/beranda-dan-crawler` `3948d56`..`93461c2`):
  - **Contacts & Eskalasi WA 3 Jalur** (`3948d56`, `5a9a7b9`): halaman `/contacts` untuk mengatur nomor WA PIC per divisi (Indikasi Judol, Ketersediaan Akses, Sertifikat SSL/TLS) dengan tautan `https://wa.me/` berisi draf laporan tersanitasi tanpa HTML/tautan judi mentah.
  - **Pusat Laporan `/reports` & Ekspor PDF/Excel** (`36e289a`): preset periode Harian, Mingguan (Senin–Minggu WIB), Bulanan (WIB), dan rentang manual; pemisahan jenis laporan Judol/Akses/SSL; rekap harian klik-ke-detail terdeduplikasi; format PDF gaya surat resmi A4; ekspor `.xlsx` asli via `openspout/openspout` `v5.15.4` dengan proteksi formula injection; serta shortcut dari `/scans`. Suite penuh lulus **519/519 tes (2.939 assertion)**, Pint lulus, PHPStan `0 errors`, Vite build lulus.
  - **Cetak Bukti PDF per Scan** (`1cc8c5c`): endpoint `GET /scans/{scan}/pdf` berformat surat resmi A4 (`ScanEvidencePdfTest` 7/7 lulus).
  - **Jadwal Otomatis WIB 24-Jam** (`3f12013`): preview jam 24-jam WIB langsung + peringatan tengah malam AM/PM di `/schedule`. Uji jadwal nyata `Run #4` (`2026-12-10 10:15 WIB`) berjalan otomatis di `pilot-public.sqlite` untuk 20/20 subdomain aktif (`16 completed`, `3 partial` HTTP 302, `1 failed` DNS/koneksi; `0` failed jobs).
  - **Rename `Subdomain Guard` & Klarifikasi `no_signal`** (`36e289a`, `3553aa9`): penghapusan label AI/LLM dari antarmuka/dokumen dan penggantian label `"Tidak ada sinyal"` menjadi *"Tidak ada indikasi judol pada halaman ini (bukan klaim aman untuk halaman lain yang tidak diperiksa)"* tanpa mengubah nilai DB `no_signal`.
  - **Antrean `Perlu ditinjau` untuk `inconclusive` & Redirect 1-Klik** (`4299d30`, `93461c2`): target aktif dengan cek akses/SSL `inconclusive` tampil dengan label netral `Perlu cek manual` (tanpa tombol `Lapor WA`), dan target aktif `partial` karena redirect same-host tampil dengan badge `Redirect` serta tombol 1-klik `Gunakan <path>` (`IncidentWhatsAppEscalationTest` + `OperatorSummaryTest` **8/8 lulus**, Pint lulus, PHPStan `0 errors`, Vite build lulus).

- Changed & Hardened (Scan manual 1-langkah & batas izin `trigger` hingga lapisan I/O, `feature/beranda-dan-crawler` pasca-`bb5f35e`):
  - **Alur Scan manual 1-langkah**: klik **"Scan halaman ini"** atau **"Scan semua halaman terdaftar"** saat sesi manual belum aktif/kedaluwarsa kini membuka dialog konfirmasi durasi + penerimaan risiko (dengan teks jujur mencakup halaman ber-path, Scan Terpadu judol+B03+B04, dan batas request aktual), lalu otomatis mengaktifkan sesi dan mengantrekan aksi exact yang dipilih tanpa klik kedua.
  - **Batas izin ketat berbasis `trigger` hingga pre-socket**: `HttpsEndpoint` membawa `$trigger` (`manual`/`scheduled`) hingga `PinnedHttpsTransport` dan `PinnedTlsCertificateInspector`; fallback silang `assertTransportAllowed()` dihapus dan diganti `assertTransportAuthorizedForTrigger()` sehingga job `manual` hanya menerima sesi manual dan job `scheduled` hanya menerima izin jadwal otomatis.
  - **Verifikasi**: suite penuh **510/510 tes / 2.394 assertion** (exit `0`), Pint exit `0`, PHPStan `0 errors` exit `0`, `npm run build` exit `0`. Tanpa migrasi baru; database riil tidak disentuh; `T05-publik` tetap `BLOCKED`, jadwal live tetap OFF.
- Added (Jadwal Otomatis Harian WIB via UI, `feature/beranda-dan-crawler` pasca-`333daf1`):
  - Panel operator `/schedule` (**Jadwal Otomatis**) dengan pengaktifan/penonaktifan, pemilihan jam WIB, tanggal berakhir izin, perhitungan anggaran terburuk (`pages*2` GET termasuk konfirmasi B03 + `targets*1` TLS B04), tampilan jadwal berikutnya, siklus terakhir, alasan skip/terlewat, serta penjelasan konsekuensi aktivasi target di UI aktivasi.
  - Gate dan izin operasi tanpa operator terpisah (`scheduled_daily` pada konfigurasi privat + `public_schedule_settings` CAS + `public_schedule_runs` ber-`UNIQUE(scheduled_date_wib)`), tanpa membypass sesi manual 120 menit, tanpa catch-up saat perangkat mati, dan tidak pernah berjalan dua kali pada tanggal WIB yang sama.
  - Terverifikasi: suite penuh **505/505 tes / 2.328 assertion** (exit `0`), Pint exit `0`, PHPStan `0 errors` exit `0`, `npm run build` exit `0`. Backup privat + rehearsal migrasi `2026_12_07_000002` pada salinan lulus (`database.sqlite` dan `pilot-public.sqlite` tidak disentuh menunggu izin terpisah). Tidak ada Windows Scheduled Task, cron server, atau jadwal live yang diaktifkan; `T05-publik` tetap `BLOCKED`.
- Added (Scan Terpadu Judol + B03 + B04, `feature/beranda-dan-crawler` pasca-`89441f9`):
  - Penyatuan tombol **"Scan halaman ini"** (judol/SEO spam + B03 untuk URL halaman exact + B04 sekali per hostname) dan **"Scan semua halaman terdaftar"** (judol + B03 per halaman, B04 hanya sekali per hostname), sambil mempertahankan tombol B03/B04 manual terpisah untuk cek ulang.
  - Migrasi additive `2026_12_07_000001_link_unified_health_checks_to_scans.php` mengaitkan observasi ke scan/run via `scan_id` dan `unified_run_id` (tanpa menebak dari waktu dan tanpa backfill riwayat scan lama); B03 memakai ulang bukti HTTP percobaan #1 scan agar tetap dalam batas `max_requests=2` (konfirmasi ke-2 hanya bila percobaan #1 gagal transport, tidak pernah retry penolakan SSRF/kebijakan).
  - Halaman detail scan (`/scans/{id}`) menampilkan 3 label mandiri (**"Indikasi judol/SEO spam"**, **"Ketersediaan akses"**, **"Sertifikat TLS"**) dengan status proses masing-masing tanpa vonis tunggal "situs aman".
  - Terverifikasi: suite penuh **500/500 tes / 2.241 assertion** (exit `0`), Pint exit `0`, PHPStan `0 errors` exit `0`, `npm run build` exit `0`; 3 migrasi additive diterapkan ke `pilot-public.sqlite` setelah backup baru & rehearsal terverifikasi (`database/database.sqlite` tidak diubah). Status `B03`/`B04` tetap `IN_PROGRESS` menunggu uji browser Dicky di `8036`; `T05-publik` tetap `BLOCKED`.
- Added (B03 & B04 opsional, `IN_PROGRESS` menunggu verifikasi browser mandiri Dicky, `feature/beranda-dan-crawler` pasca-`4846516`):
  - **Availability Checker (B03)**: pemeriksaan ketersediaan URL halaman terdaftar exact dengan tabel terpisah `availability_checks`, klasifikasi jujur (`responding`, `responding_with_error` termasuk stop policy 403/429 dan 5xx non-down, `unreachable_from_probe` pada konfirmasi ulang berbatas 2/2 percobaan + pemberitahuan dalam aplikasi, serta `inconclusive`), tanpa mengubah tabel/fingerprint `findings` dan tanpa scheduler publik otomatis.
  - **Certificate/TLS Checker (B04)**: pemeriksaan sertifikat pada level hostname (`host:443`) dengan tabel terpisah `certificate_checks`, verifikasi TLS ketat (`CURLOPT_SSL_VERIFYPEER=true`, `CURLOPT_SSL_VERIFYHOST=2`, IP pinning `CURLOPT_RESOLVE`, tanpa fallback tidak aman), klasifikasi jujur (`valid`, `expiring_soon` ambang 30 hari, `invalid` berdasarkan bukti kode verifikasi OpenSSL, serta `inconclusive`).
  - **Verifikasi**: fokus B03/B04 & TLS fixture lokal lulus (`8/8` tes, `170` assertion, exit `0`), suite penuh `php artisan test --compact` lulus (**496/496 tes, 2.139 assertion**, exit `0`), Pint exit `0`, PHPStan `0 errors` exit `0`, `npm run build` exit `0`. Backup privat + rehearsal migrasi pada salinan lulus (`integrity_check=ok`, `fk=0`); database riil tidak disentuh menunggu izin terpisah. Catatan evaluasi artikel tersedia di `docs/B03-B04-EVALUATION.md`. Status `T05-publik` tetap `BLOCKED`, `T14`/`T15` tetap `BLOCKED`, dan belum ada rilis/tag.
- Added (FR-05, `feature/beranda-dan-crawler` pasca-`8fa0e0a`): penjelasan eksplisit batas beranda pada Ringkasan, Detail scan, dan catatan PDF, serta perbandingan antar-identitas non-vonis (`IdentityComparisonAnalyzer`: `signal_asymmetry` sebagai petunjuk tinjauan/cloaking, `response_difference` netral untuk variasi U03, `inconclusive` bila observasi tidak lengkap) tanpa mengubah kategori, perilaku, fingerprint, atau skema `findings` maupun laporan/PDF lama. Fitur manual `index_signals` di-de-scope dari kode/UI; dua migrasi yang sudah `Ran` (`2026_12_03_000002`, `2026_12_03_000003`) dipertahankan sebagai riwayat skema (tabel inert; instalasi database baru tetap membuat kedua tabel kosong tersebut). Terverifikasi: **371/371 tes / 1.391 assertion**, Pint lulus, PHPStan 0 temuan, `npm run build` lulus, `scan:public-preflight` exit 1 (publik tetap `BLOCKED`).
- Kandidat UI Bento (`11bb2cc`, digabungkan dari `codex/bento-ruang-operator`): status administratif target menggunakan teks, ikon dan warna; interaksi kontrol mengikuti preferensi gerak. Bukti UI-02 di TASKS.
- Kandidat UI pembanding pada cabang `codex/bento-ruang-operator` (`276dd69`): navigasi atas operator, lima panel Ringkasan dan inventaris target. Bukti UI-01 ada di TASKS.
- Added (`5d789ec`): exact allowlist, seluruh A/AAAA/CNAME tervalidasi, blok alamat khusus, resolver bounded, HTTPS IP-pinned dengan Host/SNI dan TLS penuh, redirect/proxy/retry off, batas streaming dan Location tersanitasi. Sukses TLS dibuktikan hanya di loopback, tanpa crawl publik.
- Added (`5d789ec`): mutex lokal selama I/O dan cooldown global melengkapi lease SQLite; marker dataset immutable dan ledger attempt unik per scan/identity, stop policy serta pengecekan target ulang. Dua migrasi additive hanya diuji pada database terisolasi, belum diterapkan pada demo.
- Added (`5d789ec`): preflight offline, command/runner publik yang tetap tertutup, reuse writer evidence/analyzer, dan deny guard publik pada suite/subprocess. Guard aplikasi bukan sandbox OS; gate T05 tetap BLOCKED, bukan rilis.
- Verified: 353 tes/1.280 assertion, Pint penuh, PHPStan penuh 0 temuan, build dan diff/secret check lulus. PHPStan legacy diperbaiki tanpa suppressions. Regression awal kehabisan 128 MiB pada PDF; PHPUnit kini 512 MiB, limit renderer produk tetap. Rincian exit code dan batas bukti terdapat di TASKS.
- Prepared: plan T05/T14/T15, checklist operasi/pilot/M3 dan format O-02. T14 tetap menunggu lima host berizin serta run/review; T15 menunggu T14 dan penerimaan O-03/O-06. Tidak ada push, merge, tag/release.

- Verified: migrasi kolom analisis T08 yang tertunda direhearsal pada salinan backup dan diterapkan secara terarah ke database demo setelah izin Dicky; status Ran batch 7, integrity/FK lulus, nilai kolom lama cocok. Scan #3 tetap partial sebagai bukti kegagalan historis; tidak ada rilis atau pilot publik.
- Verified: migrasi reservasi SQLite yang sama direhearsal pada salinan backup terisolasi lalu diterapkan ke database demo lokal setelah preflight; integrity/FK dan baseline ID/count data lama cocok dengan backup. Ini bukan rilis atau bukti transport publik.
- Corrected: otorisasi lease bertoken diperbarui tepat sebelum request fixture; tes recorder membuktikan penolakan token yang sudah diganti sebelum otorisasi. Jeda arbitrer sesudah otorisasi tetap keterbatasan, sehingga tidak ada klaim fencing request penuh.
- Added: reservasi request fixture berbasis write guard SQLite, lease bertoken, cooldown lintas scan/worker, dan gate sebelum fetch pada alur manual/scheduler. Verifikasi hanya memakai SQLite file sementara dan transport double; mode publik tetap diblokir dan demo M1 adalah simulasi fixture.
- Added: PRD lengkap yang memisahkan arahan mentor, usulan engineering, pilot berizin, dan batas pengujian.
- Added: task tracker berdependensi dengan acceptance criteria dan kolom bukti.
- Added: panduan agent dan roadmap versi yang membedakan rencana dari rilis.
- Added: scaffold Laravel 13 dengan Livewire, SQLite dan autentikasi operator; registrasi publik dinonaktifkan (`ddd5f2f`).
- Added: model, migrasi dan factory target, scan, observation, finding dan occurrence (`dd4b545`); pengelolaan target dan status aktif/nonaktif (`372880f`, `dead342`).
- Added: fixture sintetis dan transport terbatas ke endpoint loopback yang dikonfigurasi, dengan dua identitas tetap, redirect nonaktif, timeout dan batas body (`5554d01`). Transport ini bukan crawler lengkap dan tidak membuka akses publik.
- Changed: sanitasi Location sebagai data teks, dengan redirect tetap tidak diikuti; gate fixture dan publik dipisahkan dalam TASKS (`dc918fc`), bukan rilis.
- Added: recorder internal fixture dengan dua observasi dan migrasi metadata User-Agent/redirect; T06 DONE untuk fetch/persistensi fixture, tetapi belum menjadi pemicu scan operasional.
- Added: judul dan cuplikan teks fixture yang dibatasi, dengan perlindungan untuk respons tidak lengkap; riwayat parsial dipertahankan dan retry sebagai scan baru direncanakan untuk T07.
- Verified: dua migrasi pending direhearsal pada salinan lalu diterapkan ke database demo setelah backup dan gate integritas; data lama dan relasi cocok dengan backup. Tes fokus T06 dan suite in-memory lulus; ini bukan rilis atau bukti transport publik.
- Changed: batas T06/T09 disepakati. Akses evidence terotorisasi, pemilihan field serialisasi, escaping dan browser security test tetap wajib di T09; belum tersedia atau teruji.
- Added: orchestrator fixture-only, tombol dan command pemicu bersama, database queue after-commit, lifecycle scan, jeda dua detik, serta partial unique index untuk mencegah scan aktif tumpang tindih per target.
- Verified: konflik transaksi SQLite lintas proses, worker database queue nyata, dua request fixture loopback, retry sebagai scan baru, suite 169 tes/773 assertion, build, dan smoke Chrome terautentikasi. Mode publik tetap diblokir; scheduler collision tetap T10 dan detail evidence tetap T09.
- Changed: exception transport fixture diisolasi per identitas menjadi observasi aman tanpa pesan mentah; identitas kedua tetap dicoba setelah exception pertama. Kegagalan persistensi tidak diklasifikasikan sebagai error transport.
- Verified: migration partial unique index T07 yang sebenarnya dijalankan pada SQLite file sementara dan diuji dengan transaksi bersaing; status terminal membuka slot baru. Gate klarifikasi lulus dengan 24 tes fokus/158 assertion dan suite 171 tes/796 assertion, Pint, serta diff check. Database demo tidak digunakan pada tes klarifikasi.
- Evidence: rincian perintah, hasil terbaru, kegagalan awal dan keterbatasan terdapat pada T02-T07 di TASKS.
- Added: T08 analyzer deterministik fixture-only dengan rule version `content-rules-1.0.0`, alasan per observasi, klasifikasi `suspicious_content`/`no_signal`/`inconclusive`, fingerprint stabil, dan occurrence idempotent; tidak ada auto-resolve atau klaim akurasi dunia nyata.
- Verified: T08 fokus 15 tes/74 assertion dan suite 179 tes/824 assertion lulus; Pint lulus; PHPStan terarah T08 lulus tanpa temuan. PHPStan penuh masih exit 1 dengan 51 temuan baseline controller/model/relation; T09 UI dan T10 scheduler belum dikerjakan.
- Changed: exception analisis pada orchestrator kini tidak dapat menghasilkan lifecycle `completed`; evidence yang sudah tersimpan tetap dipertahankan sebagai scan `partial` dengan alasan kegagalan.
- Verified: T09 fokus 19 tes/105 assertion dan suite penuh 183 tes/855 assertion lulus; Pint, build frontend, PHPStan terarah (0 temuan, sama dengan baseline terarah T08), dan diff check lulus. Database default tidak dimigrasikan; database fixture terisolasi `storage/app/private/verification/t09-browser.sqlite` sudah memiliki migrasi T08. Browser operator pada port 8028 membuktikan lifecycle/analisis terpisah, payload evidence escaped, DOM inert, Console tanpa error merah, dan guest access ditolak.
- Added: T10 scheduler fixture lokal opt-in dengan target dan interval eksplisit; callback memakai `FixtureScanDispatcher` yang sama dengan trigger manual, mencatat trigger `scheduled`, dan memasukkan job ke database queue. Default scheduler tetap nonaktif; tidak ada pemilihan implisit semua target aktif.
- Verified: T10 fokus 13 tes/70 assertion dan suite penuh 188 tes/877 assertion lulus; Pint dan PHPStan terarah lulus tanpa temuan. `schedule:list` default kosong, konfigurasi eksplisit menampilkan satu target fixture, dan scheduler nyata→worker loopback menyelesaikan satu scan scheduled. Collision manual-scheduler serta target nonaktif ditolak oleh dispatcher/invariant. Tidak ada cron sistem, crawl publik, atau database demo.
- Added: T11 README demo lokal yang hanya mendokumentasikan perintah fixture loopback, aplikasi, worker database, scheduler opt-in, verifikasi, dan penghentian proses yang sudah diuji; mode publik tetap simulasi dan tidak ada klaim lima situs publik.
- Verified: Gate CLI T11 lulus dengan suite 188 tes/877 assertion, build frontend, Pint, diff check, dan PHPStan terarah 0 temuan. PHPStan penuh exit 1 dengan 49 temuan legacy, turun dari baseline terdokumentasi 51 tanpa temuan baru pada T08-T10. Review secret tracked bersih. Smoke browser manual membuktikan scan `manual` completed dengan dua observasi dan analisis `no_signal`; scheduler nyata menghasilkan scan `#5` `scheduled/completed` dengan queue dan failed queue kosong. Console/DOM dan guest access berasal dari bukti T09; pengguna mengonfirmasi proses foreground berhenti dan pemeriksaan port tidak menunjukkan listener aktif.
- Added: T12 review petugas berjejak dengan optimistic CAS SQLite, version awal `0`, transisi tervalidasi, alasan wajib, actor snapshot nonrahasia, event append-only, reopen, dan FK actor `ON DELETE SET NULL`. Tidak ada auto-resolve atau backfill event historis.
- Verified: T12 fokus 38 tes/211 assertion lulus, termasuk dua proses bersaing pada SQLite file dengan satu CAS winner dan satu conflict tanpa event parsial. Suite penuh rerun lulus 195 tes/922 assertion setelah timeout historis fixture oversize pada percobaan pertama; Pint, PHPStan terarah 0 temuan, dan diff check lulus. PHPStan penuh tetap 49 temuan legacy, sama dengan baseline T11.
- Added: T13 laporan operator terautentikasi dengan filter kanonik target/kategori/status/periode WIB, metrik scan-versus-finding/occurrence/evidence, pagination layar, dan PDF privat tanpa resource remote. Evidence hanya mengikuti FK `finding_occurrences.observation_id` dan tetap escaped.
- Corrected: Query occurrence T13 kini terpisah dari query temuan baru; occurrence memakai `scans.started_at` dan filter target/kategori/status tanpa syarat `findings.first_seen_at` berada di periode. Pagination layar memakai query database dan PDF melakukan count guard sebelum hydration.
- Verified: Dataset limit tetap 31 hari/1.000 findings/5.000 occurrences; renderer limit direvisi menjadi 20 findings/25 evidence setelah benchmark. Boundary PDF sukses (`render_ms=653.31`, `106,954,752` peak bytes, `33,583` bytes, 3 halaman), dataset maksimum ditolak terukur, dan tes filter/limit/pagination/old finding lulus. Fokus corrective 13 tes/59 assertion, regression suite rerun lulus 207 tes/978 assertion setelah timeout historis fixture oversize pada percobaan pertama, Pint, build, PHPStan terarah 0 temuan, parser `pdfinfo`, dan print preview Chrome lokal lulus. PHPStan penuh tetap 49 temuan legacy. Tidak ada database demo, crawl publik, atau klaim pilot publik.

### T13 corrective follow-up (2026-12-02)

- PDF sekarang memiliki tabel occurrence terpisah berdasarkan schema nyata; occurrence tanpa `observation_id` tetap dihitung dan ditandai tidak terhubung. Ringkasan audit hanya status review saat ini, tanpa klaim riwayat `review_event` individual.
- Renderer limit yang berlaku: 20 findings, 25 occurrences, 25 evidence; dataset limit provisional: 31 hari, 1.000 findings, 5.000 occurrences. Boundary PDF lulus dengan `render_ms=720.18`, peak `111,149,056` bytes, `37,664` bytes, 4 halaman. Suite 208 tes/984 assertion lulus; `pdftotext` tidak tersedia, sedangkan `pdfinfo`, object-token check, dan Chrome print preview lokal lulus.

## Prosedur memperbarui versi

1. Perbarui status TASKS dari bukti nyata; jangan memindahkan semua task ke DONE saat menulis kode.
2. Catat source commit kandidat yang benar-benar diuji, command/exit code, browser/PDF evidence, blockers dan skipped.
3. Review gate milestone dan konfirmasi penerimaan/izin rilis. Commit biasa dapat tetap Unreleased.
4. Hanya setelah izin, buat tag/release pada source yang diuji; baca kembali remote untuk memastikan tag menunjuk commit yang benar.
5. Tambahkan entri dengan tanggal, commit, fitur nyata, known limitations, migration/backward compatibility bila ada.
6. Jangan menulis hash commit dokumen itu sendiri sebelum dibuat; gunakan commit implementasi yang sudah ada atau lengkapi metadata pada commit berikutnya.

Template entri rilis (belum merupakan rilis):

```text
Versi:
Tanggal rilis + zona:
Source commit:
Task yang selesai:
Hasil tes/build/browser:
Perubahan perilaku dan data:
Keterbatasan / deferred:
Penerimaan dan izin tag/release:
Remote tag/release yang telah dibaca ulang:
```

Hubungan dokumen: [PRD.md](PRD.md) menentukan kebutuhan, [TASKS.md](TASKS.md) menyimpan status rinci, [AGENTS.md](AGENTS.md) menentukan aturan eksekusi. Jangan membuat nomor versi sebagai pengganti bukti task.
