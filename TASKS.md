# Task tracker: AI Subdomain Guard

Diperbarui: 2026-12-05 | Baseline historis: `4850d45` (dokumen proposal saja).

Baca [PRD.md](PRD.md) dan [AGENTS.md](AGENTS.md). Rencana versi ada di [VERSIONS.md](VERSIONS.md). Ini tracker hidup, bukan daftar fitur yang telah dibuat.

## Status dan tata cara

- `TODO`: belum dikerjakan; `IN_PROGRESS`: satu task aktif; `BLOCKED`: ada blocker spesifik; `REVIEW`: implementasi tersedia tetapi belum lolos bukti/review; `DONE`: semua acceptance criteria task terbukti.
- Status dan bukti tiap task tercatat di bawah; runtime saja bukan bukti implementasi atau pengujian.
- Isi status, tanggal, branch/commit, bukti perintah dan hasil aktual pada setiap task. Tidak boleh mencentang selesai dari rencana atau file kode saja.
- Jangan mengubah scope/acceptance criteria untuk menyembunyikan kegagalan. Tulis blocker dan dampaknya. Satu task boleh dipecah menjadi subtask ber-ID konsisten.
- Kerja tim Dicky + Bagus tanpa pembagian modul individual yang dikunci. Simpan kontribusi nyata dan hasil uji, bukan klaim peran untuk artikel.

## Snapshot

- T01-T04, gate T05-fixture, T06-T13, UI-01/UI-02, dan EV-01 tercatat DONE; revisi UI pascapilot (auto-submit filter laporan tanpa tombol `Terapkan`, filter + paginasi 15/halaman riwayat scan, dashboard Bento satu layar desktop dengan scroll internal `.tile-scroll`) lulus suite penuh **380/380 tes (1.495 assertion)** pada `feature/beranda-dan-crawler` di atas `3cd149e`. Fitur manual `index_signals` di-de-scope dari kode/UI (dua migrasi historisnya inert). Pilot terbatas 5 host berizin Mas Aris (`T14` → `REVIEW`) telah dijalankan pada database publik terpisah (`storage/app/private/pilot-public-db/pilot-public.sqlite`) dengan risk acceptance terbatas Dicky, lalu file O-02 sementara dihapus dan server review `8035` dihentikan; `enabled=false`, `transport_verified=false`, `approval=null` tetap dipertahankan. **T05-publik tetap BLOCKED** menurut kriteria penuh isolasi egress OS; **T15 tetap BLOCKED** menunggu O-03/O-06 dan penerimaan akhir.
- Source terbaru yang diuji: `feature/beranda-dan-crawler` di atas `3cd149e` (pilot 5 host dijalankan pada `3cd149e`; revisi UI diverifikasi penuh sebelum commit lokal). Belum ada versi aplikasi dirilis.
- Status checkpoint: pengguna melaporkan checkpoint Jumat 4 Desember 2026 dibatalkan.
- Tidak ada hasil benchmark/scan/AI yang boleh dianggap sudah tersedia.

## M1: alur demo inti (kandidat v0.1.0)

### T01 | DONE | Inventaris repo dan lingkungan laptop
- Depends: tidak ada. Requirement: PRD 1, O-01.
- Periksa remote/branch/status tanpa menimpa perubahan; fetch dokumen; catat source revision. Repo remote saat baseline hanya dokumen, tetapi laptop mungkin punya scaffold belum dipush.
- Periksa PHP/Composer/Laravel installer/Git/Node dan manifest bila ada. Cek ekstensi terkait HTTP, TLS, DOM, mbstring dan database; versi installer tidak sama dengan framework.
- Selesai bila laporan lingkungan, lokasi aktual dan konflik lokal diketahui. Jangan menginstal/menghapus global tanpa izin.
- Catatan dan bukti:
  - Tanggal/waktu + zona: 2026-11-30 02:48:00 +07:00 (WIB)
  - Status sebelumnya -> sekarang: TODO -> DONE
  - Branch / commit sumber yang diuji: `feature/beranda-dan-crawler` @ `758a60a0681644362d9f7c67953faac9fca778e0`
  - File yang berubah: `TASKS.md`
  - Perintah tes/build + exit code:
    - `git status` (exit 0)
    - `git branch -vv` (exit 0)
    - `git remote -v` (exit 0)
    - `git fetch origin` (exit 0)
    - `php -v` (exit 0)
    - `composer --version` (exit 0)
    - `laravel -v` (exit 0)
    - `node -v` (exit 0)
    - `npm -v` (exit 0)
    - `php -m` (exit 0)
    - `composer show laravel/framework --all` (exit 0)
  - Browser/CLI yang benar-benar dijalankan + hasil:
    - Repo lokal bersih, remote `origin` menunjuk `https://github.com/DickyAndrean07/ai-subdomain-guard.git`.
    - Baseline commit `4850d45`, commit dokumen `758a60a` pada `origin/docs/prd-tasks-agent-context`.
    - Branch fitur baru `feature/beranda-dan-crawler` dibuat langsung dari commit dokumen tersebut.
    - Lingkungan laptop (Herd): PHP 8.6.0 (NTS x64, Zend OPcache), Composer 2.11.2, Laravel Installer 5.33.0, Node v26.13.0, npm 11.20.0.
    - Ekstensi PHP aktif: curl, openssl, dom, mbstring, sqlite3, pdo_sqlite, pdo_mysql, fileinfo, gd, intl, json, xml, zip, dll.
    - Ketersediaan framework: Packagist menyediakan rilis `laravel/framework` v13.x (terbaru v13.44.1). Belum ada manifest/scaffold di direktori proyek.
  - Path bukti privat / ringkasan tersanitasi: Ringkasan di atas dan output CLI tercatat di log turn.
  - Blocker / skipped / alasan: Tidak ada blocker pada T01. Pilihan scaffold (O-01) menunggu konfirmasi pengguna sebelum T02.
  - Langkah berikutnya: Minta keputusan pengguna untuk O-01 (lokasi scaffold, starter kit/auth, dan database) sebelum menjalankan T02.

### T02 | DONE | Sepakati pilihan dasar dan scaffold aman
- Depends: T01. Requirement: PRD 8, O-01.
- Konfirmasi lokasi, starter kit/auth, database. Usulan: root repo, Blade, SQLite; bukan keputusan final.
- Jika ada aplikasi, lanjutkan yang ada setelah review. Jika belum, buat scaffold Laravel 13 pada branch fitur; karena repo tidak kosong, jangan menjalankan generator yang overwrite dokumen. Jika staging di sibling perlu, minta izin lokasi dan salin hanya file yang tidak bentrok dengan review diff.
- Commit dependency lockfile, `.env.example` tanpa secret; abaikan `.env`, database/bukti/log, dependency hasil install. Jangan `migrate:fresh` pada database pengguna.
- Selesai bila `php artisan --version` menunjukkan Laravel 13, halaman awal terbuka, migration lokal aman, test bawaan berjalan; build asset hanya bila manifest membutuhkannya. Laporkan output, bukan asumsi.
- Catatan dan bukti:
  - Tanggal/waktu + zona: 2026-11-30 03:22:00 +07:00 (WIB)
  - Status sebelumnya -> sekarang: TODO -> DONE
  - Branch / commit sumber yang diuji: `feature/beranda-dan-crawler`
  - File yang berubah: file scaffold aplikasi Laravel 13 (`app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/`, `.editorconfig`, `.env.example`, `.gitattributes`, `.gitignore`, `.npmrc`, `artisan`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `phpstan.neon`, `phpunit.xml`, `pint.json`, `vite.config.js`), `PRD.md`, `TASKS.md`.
  - Perintah tes/build + exit code:
    - `laravel new ai-subdomain-guard-staging --livewire --database=sqlite --pest --no-interaction` (exit 0)
    - `composer install` (exit 0)
    - `php artisan --version` (exit 0, Laravel Framework 13.44.1)
    - `php artisan key:generate` (exit 0)
    - `npm install` (exit 0, 119 packages, 0 vulnerabilities)
    - `npm run build` (exit 0, built in 1.09s)
    - `php artisan migrate --force` (exit 0, 5 migrations run)
    - `php artisan db:seed` (exit 0, seeded Dicky & Bagus)
    - `php artisan test` (exit 0, 38 passed, 95 assertions)
    - `curl.exe http://127.0.0.1:8000/register` (exit 0, HTTP 404 Not Found)
    - `curl.exe http://127.0.0.1:8000/login` (exit 0, HTTP 200 OK)
    - `curl.exe http://127.0.0.1:8000/dashboard` (exit 0, HTTP 302 redirect to /login)
  - Browser/CLI yang benar-benar dijalankan + hasil:
    - Scaffold digenerate di staging `D:\2026\ai-subdomain-guard-staging`, diinventarisasi, lalu file aplikasi disalin bersih tanpa `.git`, `.env`, `vendor`, `node_modules`, cache, atau overwrite dokumen repo. Folder staging dipertahankan menunggu persetujuan penghapusan.
    - `.env` dibuat dari `.env.example` dan diabaikan git bersama `database/database.sqlite`.
    - Registrasi publik (`/register`) dinonaktifkan di `config/fortify.php` dan link registrasi disembunyikan di `login.blade.php`. Teruji mengembalikan HTTP 404 pada unit/feature test dan request live HTTP.
    - Akun operator Dicky & Bagus disiapkan via seeder tanpa hardcoded password di repo.
    - Test suite bawaan + custom registration test berjalan 100% lulus (38/38 tests passed).
  - Path bukti privat / ringkasan tersanitasi: Log turn dan ringkasan di atas.
  - Blocker / skipped / alasan: Tidak ada blocker. Remote debugging Chrome tidak aktif saat invokasi browser agent, diverifikasi live melalui `curl.exe` dan Feature tests.
  - Langkah berikutnya: Minta izin penghapusan folder staging `D:\2026\ai-subdomain-guard-staging`, lalu lanjut ke T03 (Model data target/scan/observasi/finding dan akses operator).

### T03 | DONE | Model data dan akses operator minimal
- Depends: T02. Requirement: FR-01, PRD 8.
- Tulis skema minimal target/scan/observation/finding/occurrence, constraint dan indeks. Jangan buat seluruh tabel ekstensi opsional; review_events saat T12.
- Sediakan login sesi dan provisioning operator lokal tanpa password default di repo; mutating actions dan evidence perlu auth/CSRF.
- Tulis dan jalankan tes akses guest/operator serta constraint dasar. Selesai bila model mendukung riwayat immutable dan arsip target tanpa menghapus bukti.
- Catatan dan bukti:
  - Tanggal/waktu + zona: 2026-11-30 07:36 +07:00 (WIB)
  - Status sebelumnya -> sekarang: TODO -> DONE
  - Branch / commit sumber yang diuji: `feature/beranda-dan-crawler` @ `dd4b545`
  - File yang berubah (19 file, 834 baris):
    - `app/Models/Target.php`, `Scan.php`, `Observation.php`, `Finding.php`, `FindingOccurrence.php`
    - `database/migrations/` — 5 migration baru: targets, scans, observations, findings, finding_occurrences
    - `database/factories/` — TargetFactory, ScanFactory, ObservationFactory, FindingFactory, FindingOccurrenceFactory
    - `tests/Feature/Auth/OperatorLoginWorkflowTest.php` — uji alur login→dashboard→logout CLI nyata
    - `tests/Unit/Models/TargetModelTest.php` — normalisasi host, unique, arsip, cascade
    - `tests/Unit/Models/ScanObservationFindingTest.php` — unique per scan/identitas, deduplikasi occurrence
    - `phpunit.xml` — APP_KEY test-only ditambahkan agar suite jalan tanpa `.env`
  - Perintah tes + exit code:
    - `php artisan migrate` (exit 0, 5 tabel baru)
    - `php artisan test --filter=OperatorLoginWorkflowTest` (exit 0, 1/1 passed, 12 assertions)
    - `php artisan test tests/Unit/Models/` (exit 0, 8/8 passed, 18 assertions)
    - `php artisan test` full suite (exit 0, **47/47 passed, 125 assertions**)
  - Browser/CLI yang benar-benar dijalankan + hasil:
    - Alur HTTP live `curl.exe`: GET /login `HTTP 200`, POST /login `HTTP 302 → /dashboard`, GET /dashboard (autentikasi) `HTTP 200`, POST /logout `HTTP 302 → /`, GET /dashboard (setelah logout) `HTTP 302 → /login`.
    - Link sign-up tidak ditemukan di HTML halaman `/login` (tidak ada teks "Sign up" atau "register").
    - Upstream tracking branch fitur dilepas dari `origin/docs/prd-tasks-agent-context`. Kelak `git push` wajib disetel ke `origin/feature/beranda-dan-crawler` secara eksplisit setelah izin.
  - Arsitektur skema yang diimplementasikan:
    - `targets`: host unik lowercase, label, scope_notes, is_active; `restrictOnDelete` mencegah hapus target berdata.
    - `scans`: FK ke targets + users, lifecycle status (queued/running/completed/partial/failed/cancelled), checker_version, configuration JSON, failure_reason.
    - `observations`: unik per scan+identity, 2 identitas (regular_user, bot_simulated), URL/status/durasi/snippet/sinyal/error_type/is_truncated.
    - `findings`: fingerprint per target+checker+kategori, severity, review_status (needs_review/confirmed/dismissed/resolved).
    - `finding_occurrences`: unique(finding_id, scan_id) mencegah duplikasi retry; evidence terhubung ke scan dan observation.
  - Path bukti privat / ringkasan tersanitasi: Ringkasan di atas; output CLI tercatat di log turn.
  - Blocker / skipped / alasan: `APP_KEY` kosong setelah server restart menyebabkan 36 tes gagal; diperbaiki dengan `php artisan key:generate` dan dikunci di `phpunit.xml` sebagai testing key (bukan kunci produksi). `review_events` ditunda ke T12 sesuai PRD.
  - Langkah berikutnya: T04 — CRUD target teruji (Livewire component, validasi host, arsip, dan tes browser).

### T04 | DONE | CRUD target teruji
- Depends: T03. Requirement: FR-02, U01, U12.
- Validasi input host, unique, label/catatan, scope/approval, default inactive; arsip/nonaktif alih-alih hard delete.
- Host berubah menjadi target baru; riwayat tidak pindah ke host baru. Daftar/detail/edit dapat digunakan di browser.
- Selesai bila CRUD, error validasi, target duplikat, nonaktif, histori tetap ada dan auth diuji.
- Catatan dan bukti (2026-11-30):
  - Branch/source: `feature/beranda-dan-crawler` @ `7ed9fe5` ditambah perubahan worktree yang belum di-commit.
  - Implementasi: daftar, tambah, detail, edit metadata, aktifkan dan nonaktifkan target; target baru nonaktif dan host tidak diubah melalui edit. Aktivasi memerlukan catatan scope, bukan izin crawl. Versi target menolak perubahan dari formulir usang.
  - `php artisan test --compact` (exit 0): 95 tes, 311 assertion lulus. Tes CSRF menjalankan pemeriksaan middleware sesungguhnya, termasuk request tanpa token dan token valid. Database tes SQLite in-memory; host sintetis, tanpa crawl publik. Tes interleaving memakai model basi, bukan proses paralel nyata.
  - Pengguna melaporkan login, tambah, edit dan penolakan host duplikat berhasil di browser; logout manual tidak dikonfirmasi. Chrome headless/CDP dengan operator dan database sintetis terisolasi membuktikan aktivasi dan nonaktivasi: status Nonaktif -> Aktif -> Nonaktif. Request halaman nonlokal diblokir; tidak ada request nonlokal teramati di CDP. Tidak ada pemantauan jaringan tingkat sistem. Proses dan database uji sementara telah dihentikan/dihapus.
  - `php artisan migrate:status` pada database demo sebelum perubahan T04 (exit 0): 10 migrasi berstatus Ran, batch 1 dan 2. Migrasi baru `2026_11_30_000001_add_version_to_targets_table` diuji pada database terisolasi, tetapi belum diterapkan ke database demo; perlu `php artisan migrate` sebelum memakai CRUD baru pada database tersebut.
  - Audit keamanan: penyebab historis APP_KEY kosong setelah restart belum terbukti; saat diperiksa tidak kosong. Key PHPUnit dipaksa untuk pengujian; APP_ENV dan SQLite in-memory kini dipaksa dan dijaga pada TestCase. Cache konfigurasi nyata belum diuji.
  - Koreksi catatan T02: seeder sebelumnya ternyata memakai fallback password statis. Fallback dihapus; kedua password environment wajib tersedia sebelum perubahan akun. Tes meliputi password hilang dan akun lama/baru. Seeder tidak dijalankan pada database demo saat audit; password yang mungkin pernah dipakai sebelumnya perlu ditinjau operator secara privat.
  - Langkah berikutnya: terapkan migrasi non-destruktif pada database demo ketika siap, lalu T05 untuk fixture dan kebijakan jaringan. Aktivasi tidak menggantikan validasi izin, DNS/IP dan transport sebelum scan.

### T05 | BLOCKED | Fixture dan kebijakan jaringan
- Depends: T02. Requirement: PRD 7, U02-U08, U11.
- Buat fixture sintetis lokal: normal sama, perbedaan wajar, indikasi satu/kedua identitas, berita edukasi, timeout/error/redirect/body besar. Semua jelas berlabel sintetis, tanpa link judi aktif.
- Implementasikan allowlist publik dan mode fixture terpisah; validasi IPv4/IPv6 dan koneksi IP tervalidasi. Redirect default off. Timeout/ukuran/rate limits berlaku. Jangan memakai `.withoutVerifying()` sebagai jalan pintas TLS.
- Selesai bila test SSRF/redirect/limit lulus dan suite tidak bisa mengakses host publik tak sengaja. Bila pinning IP belum terbukti, tandai mode publik BLOCKED, bukan membuka akses.
- Catatan dan bukti (2026-11-30):
  - Branch/source: `feature/beranda-dan-crawler` @ `1e30c7a` ditambah perubahan T05 yang belum di-commit.
  - Fixture sintetis berdiri sendiri pada loopback: normal, variasi, sinyal satu/kedua identitas, edukasi, error, timeout, redirect dan body besar. Penggunaan dan penghentian server ada di `tests/Fixtures/README.md`; server uji dimulai dan dihentikan oleh tes.
  - Transport hanya menerima satu host loopback literal, port dan path yang dikonfigurasi eksplisit, dengan dua identitas tetap. Mode publik selalu ditolak; redirect dan proxy nonaktif. Callback cURL membatasi body maksimal 2 MiB saat transfer dan menghentikan respons berlebih; buffer jaringan/chunk yang sudah diterima dapat melebihi batas body tersimpan. Timeout dan batas header juga diterapkan.
  - `php artisan test --compact` (exit 0): 104 tes, 395 assertion lulus, termasuk tes transport nyata terhadap server loopback, identitas, timeout, redirect dan batas streaming. Listener loopback kedua memeriksa redirect tidak diikuti selama jendela tes. `vendor\\bin\\pint --test` untuk file PHP T05 (exit 0), `git diff --check` (exit 0). Tes menggunakan SQLite in-memory dan fixture sintetis.
  - Tidak ada request publik yang disengaja; semua tujuan request nyata dalam tes transport menggunakan loopback. Tidak ada pemantauan jaringan tingkat sistem, sehingga belum terbukti seluruh proses/suite tidak dapat mengakses jaringan publik. IPv6 loopback belum diuji dengan server nyata.
  - BLOCKED: allowlist publik, validasi seluruh DNS/IP dan pinning koneksi/TLS publik belum diimplementasikan atau dibuktikan; publik tetap tertutup. Batas laju dan konkurensi lintas trigger belum tersedia. Header Location hanya dicatat sebagai `[redacted]`, bukan tujuan tersanitasi yang informatif. Kriteria isolasi jaringan seluruh suite juga belum terbukti.
  - Langkah berikutnya: persiapan T06 hanya menggunakan fixture; sebelum crawler dapat dijalankan, terapkan dan uji batas laju/konkurensi bersama serta sanitasi Location. Jangan membuka mode publik tanpa bukti transport dan izin terpisah.

#### T05-fixture | DONE | Gate transport fixture lokal
- Migrasi demo lokal 2026-12-02 pada source `db8a94f`: runtime Laravel dan `PRAGMA database_list` menunjuk `D:\2026\ai-subdomain-guard\database\database.sqlite`; sebelum perubahan migrasi Pending, tabel reservasi belum ada, integrity `ok`, FK 0, proses app/worker/scheduler 0, dan write lock probe berhasil tanpa perubahan data. Backup SQLite baru di `storage/app/private/verification/m1-demo-preflight-db8a94f-20261202-01.sqlite` dibuka ulang dan dibandingkan: skema lama serta ID/count seluruh tabel lama cocok. Salinan terisolasi `m1-demo-rehearsal-db8a94f-20261202-01.sqlite` berhasil dimigrasi dengan `php artisan migrate --path=database/migrations/2026_12_02_000005_create_scan_reservations_table.php --force --no-interaction` (exit 0), integrity `ok`, FK 0, guard 1, reservasi 0, baseline cocok. Perintah yang sama pada database demo exit 0; `migrate:status` Ran batch 6, integrity `ok`, FK 0, guard 1, reservasi 0, baseline tetap cocok. Backup, staging, dan file rehearsal lama dipertahankan. Tidak ada browser test, worker/scheduler, DNS, request jaringan, atau perubahan `.env`; smoke test browser milik Dicky setelah review.
- Koreksi lease 2026-12-02 di atas `358db62`: `authorizeForRequest` mengecek token/scan dan memperpanjang lease di bawah write guard tepat sebelum fetch; kegagalan otorisasi menghentikan recorder tanpa memanggil transport atau melepas lease pengganti. Tes deterministik mengganti lease A dengan B sebelum otorisasi A dan memeriksa transport A tidak terpanggil serta token B tetap utuh. Tes offline fokus (ReservationGate, FixtureScanJob, FixtureScanDispatch, FixtureFindingAnalysis) exit 0: 29 tes/156 assertion; Pint tiga file PHP exit 0; diff check exit 0; secret scan diff tanpa nilai rahasia. Batas: worker yang tertunda secara arbitrer *setelah* commit otorisasi tetapi *sebelum* fetch masih dapat memulai request setelah lease menjadi stale; tanpa menahan transaksi selama I/O, fencing request penuh belum terbukti.
- Penguatan 2026-12-02: gate reservasi request ditempatkan sebelum `FixtureFetcher::fetch` dalam jalur bersama manual/scheduler. Transaksi singkat memakai UPDATE pada baris write guard sebagai statement database pertama, tanpa transaksi saat network I/O. Release mempertahankan cooldown; token kedaluwarsa tidak dapat renew/release lease pengganti. Kegagalan lock/guard/reservasi menghentikan request. Tidak memakai `BEGIN IMMEDIATE` karena dukungan koneksi Laravel proyek belum dibuktikan.
- Tes offline `php artisan test --compact tests/Feature/ReservationGateTest.php tests/Feature/FixtureScanJobTest.php tests/Feature/FixtureScanDispatchTest.php tests/Feature/FixtureFindingAnalysisTest.php` exit 0: 27 tes, 145 assertion. Tes reservasi memakai SQLite file sementara dengan dua proses PHP independen, SQLite busy, guard hilang, global/per-host, cooldown, expiry, token stale, serta transport double untuk manual/scheduler, penolakan sebelum fetch, 429, error dan redirect. `vendor\\bin\\pint --test` pada enam file PHP terkait exit 0; `git diff --check` exit 0. Tidak ada DNS publik, request jaringan, atau database demo. Tes loopback/TLS nyata ditunda untuk sesi bersama.
- Gate ini hanya mencakup endpoint loopback terkonfigurasi, dua identitas tetap, penolakan tujuan lain, batas body/header/timeout dan Location sebagai teks tersanitasi tanpa mengikuti redirect. Ini bukan bukti crawler lengkap, isolasi jaringan seluruh suite, atau keamanan publik.
- Bukti 2026-12-01: `feature/beranda-dan-crawler` @ `5554d01` ditambah perubahan worktree pada `app/Network/FixtureTransport.php` dan tes fixture. HTTP server dan listener sintetis memakai IPv4 loopback; tidak ada crawl publik yang disengaja. Server tes dihentikan oleh cleanup tes.
- `php artisan test --compact tests/Feature/FixtureTransportContractTest.php tests/Feature/FixtureTransportIntegrationTest.php tests/Feature/FixtureTransportBindingTest.php` (exit 0): 13 tes, 89 assertion sebelum penambahan kasus batas tepat.
- `php artisan test --compact tests/Feature/FixtureTransportContractTest.php` (exit 0): 10 tes, 53 assertion, termasuk body 127/128/129 byte dan header 65536/65537 byte.
- `php artisan test --compact` (exit 0): 127 tes, 495 assertion; SQLite in-memory dan fixture sintetis. Percobaan sebelumnya gagal pada timeout pembacaan fixture besar (`FixtureServerTest`); tes tersebut lulus saat dijalankan sendiri (1 tes, 27 assertion), kemudian suite lulus dua kali. Penyebab timeout awal belum terbukti.
- Risiko timeout belum terjelaskan dan suite tidak dapat diklaim pasti stabil. Ringkasan output tool kegagalan awal disimpan di `storage/app/private/verification/t05-fixture-timeout.txt` (diabaikan Git); ini salinan output sesi, bukan log runner mentah. Investigasi jika terulang; jangan menaikkan timeout tanpa diagnosis.
- Tes menggunakan listener kedua untuk memeriksa redirect tidak diikuti selama jendela observasi; Location mempertahankan path atau URL HTTP(S) tanpa userinfo/query/fragment dan menolak karakter kontrol/format tidak valid. Tidak ada tampilan atau tautan aktif Location yang dibuat. Bukti penolakan tujuan sebelum koneksi juga menggunakan fake cURL.
- Batas: IPv6 loopback nyata dan isolasi jaringan tingkat sistem seluruh suite belum dibuktikan; buffer jaringan dapat melebihi body yang disimpan. Batas dua request per scan, jeda dan lock lintas tombol/scheduler belum diimplementasikan atau diuji: implementasi dan verifikasi integrasinya di T07 sebelum crawler dapat dipicu.

#### T05-publik | BLOCKED | Gate keamanan transport publik

**Uji offline terbatas Windows (`PASS_LIMITED_OFFLINE`) & persiapan penyimpanan publik terpisah — 2026-12-04 00:38–07:18 +07:00 (WIB)**

- Status: **tetap `BLOCKED`** menurut kriteria penuh T05-publik (isolasi egress tingkat OS penuh tidak dijalankan di WSL2/container/firewall; Dicky memutuskan lanjut persiapan pilot terbatas dengan risiko residual egress OS online dicatat apa adanya). Flag publik tetap nonaktif (`enabled=false`, `transport_verified=false`, `approval=null`); jendela waktu O-02 belum diisi; tidak ada DNS/HTTP atau scan ke 5 host Gresik.
- Branch / source yang diuji: `feature/beranda-dan-crawler` @ `09a934db66775d38c59ceb8ad4f9716f6c2509c0` (`ahead 6`, worktree bersih sebelum pencatatan `TASKS.md`, `bootstrap/cache/config.php` tidak ada).
- Bukti uji offline terbatas Windows (`PASS_LIMITED_OFFLINE`, 2026-12-04 00:38:16–00:40:27 WIB, Airplane Mode):
  - Skrip & harness lokal ter-ignore: `storage/app/private/verification/run-t05-offline-proof.ps1` (7-bit ASCII, `NON_ASCII_BYTES=0`, `PARSE_ERRORS=0`) dan `test-t05-offline-proof.ps1` (**24/24 kasus lulus**, exit `0`).
  - Log ringkasan non-sensitif: `storage/app/private/verification/t05-offline-egress-proof.log` (tanpa output mentah tes/error, tanpa kredensial/proxy/approval).
  - `PRE-NETWORK` & `POST-NETWORK`: `OfflineConfirmed=True` (`BlockingAdapters=0`, `ConnectedIpIf=0`, `RoutableNonLoopbackRoutes=0`, `NonLoopbackActiveIPs=0`, `ProxyEnvSet=False`, `WinHTTPDirect=True`, `WinINETDirect=True`; keterbatasan Windows tercatat eksplisit: `UnboundHiddenVirtual=8`, `DormantRoutesOnDisconnectedIf=2`).
  - `PRE-CANARY-NEGATIVE` & `POST-CANARY-NEGATIVE`: `AllNegativeCanariesBlocked=True` (`.NET TcpClient 1.1.1.1:443` `socket_error_HostUnreachable`; `curl.exe https://1.1.1.1/` exit `7`; `curl.exe https://example.com/` exit `6`; PHP tanpa `GUARD_TEST_NETWORK` `guard_env_empty=True`, `socket_ok=False`, `socket_errno=10065`, `dns_ok=False`, `dns_count=0`).
  - `LOOPBACK-POSITIVE`: `ipv4_ok=True`, `ipv6_ok=True`.
  - Full suite offline (`php artisan test --compact`): **exit `0`, `371/371` lulus (`0` gagal), `1.391` assertion, `122.040 ms`**.
  - `php artisan scan:public-preflight`: exit `1` (`blocked_as_expected=True`).
- Risiko residual yang dicatat jujur:
  1. `PASS_LIMITED_OFFLINE` adalah bukti point-in-time selama Airplane Mode di Windows, **bukan** isolasi firewall/network-namespace OS permanen, sehingga tidak menandai T05-publik `DONE`.
  2. Ketika pilot kelak dijalankan **online** di laptop Windows/Herd, **tidak ada** pembatasan egress firewall/sandbox OS yang memblokir proses atau subprocess non-PHP; pengamanan bertumpu pada kontrak aplikasi (`PublicPilotGate`, allowlist 5 host literal, validasi DNS/IP, pinning `CURLOPT_RESOLVE` + verifikasi TLS, `DatasetGuard` + `PrivatePathGuard`, jendela 2 jam O-02, batas 2 request/host, jeda 2 detik, redirect off) dan uji bertahap mulai 1 host dulu.
  3. Keterbatasan bawaan Windows: 8 adapter virtual tersembunyi tanpa binding IP/rute dan 2 rute cache pada interface `Disconnected` saat Airplane Mode, serta keterbatasan ACL Windows yang telah tercatat pada entri 2026-12-03 (`SYSTEM`/`Administrators`, jendela TOCTOU, pemeriksaan direktori induk langsung).
- Persiapan penyimpanan database publik terpisah (2026-12-04 07:17–07:18 WIB, tanpa UAC, tanpa ubah ACL induk/global, tanpa ubah `.env`):
  - Folder privat baru: `storage/app/private/pilot-public-db` (diabaikan Git melalui `storage/app/private/.gitignore`; bukan `public/` dan bukan folder bersama).
  - Pembatasan ACL hanya pada folder baru: `icacls.exe` (`/inheritance:r`, exit `0`; `PARENT_ACL_UNCHANGED=True`; `PROTECTED_INHERITANCE=True`; tepat 3 ACE `Allow FullControl` untuk akun operator lokal saat ini, `NT AUTHORITY\SYSTEM`, dan `BUILTIN\Administrators`). Lolos `PrivatePathGuard::assertPrivateParentDirectory` (exit `0`).
  - Bootstrap SQLite publik baru: `php artisan scan:init-public-database storage/app/private/pilot-public-db/pilot-public.sqlite --no-interaction` (exit `0`). Path kanonis `d:/2026/ai-subdomain-guard/storage/app/private/pilot-public-db/pilot-public.sqlite` (hash SHA256 path kanonis terverifikasi), `DISTINCT_FROM_DEMO=true`, `scan_dataset.mode=public`, `scan_dataset_bootstrap.provenance=explicit_fresh_public`, `DatasetGuard::diagnose('public')=null`, `PrivatePathGuard::assertPrivateFile` OK (exit `0`).
  - Migrasi terisolasi hanya pada file baru (via env scoped sesi, setelah `PRAGMA database_list` terbukti menunjuk file baru): `php artisan migrate --force --no-interaction` (exit `0`) dan `php artisan migrate:status` (exit `0`; **23/23 migrasi `Ran`** pada batch 1, termasuk 2 tabel historis `index_signals` / `index_signal_review_events` sebagai tabel inert dengan 0 baris tanpa mengaktifkan fiturnya).
  - Verifikasi integritas database publik baru: `PRAGMA integrity_check=["ok"]`, `PRAGMA foreign_key_check=[]`, seluruh tabel operasional 0 baris (`users=0`, `targets=0`, `scans=0`, `observations=0`, `findings=0`, `finding_occurrences=0`, `review_events=0`, `scan_reservations=0`, `public_request_attempts=0`, `index_signals=0`, `index_signal_review_events=0`; `scan_dataset=1`, `scan_dataset_bootstrap=1`).
  - `php artisan scan:public-preflight` terhadap koneksi publik baru (env scoped): exit `1` yang diharapkan — tidak ada error dataset/ACL, hanya 3 gerbang sengaja terkunci (`enabled=false`, gate T05, O-02).
  - Baseline database demo `database/database.sqlite` diverifikasi tidak berubah sebelum dan sesudah persiapan: ukuran `278.528` byte, `LastWriteUtc=2026-12-03T03:25:33.0648171Z`, SHA256 `FAE0AC72D943F96106C1876120CDA55D82B58D78B1F8EEC3D6AF6E96C7231CC5`, `PRAGMA integrity_check=["ok"]`, `PRAGMA foreign_key_check=[]`, 23 migrasi `Ran`, koneksi default tetap `fixture` ke `database/database.sqlite`; tidak ada backup/data yang dihapus.
- Loader konfigurasi pilot lokal sementara (`PublicNetworkConfigLoader`, 2026-12-04 07:45–08:10 WIB):
  - `config/public-network.php` dipertahankan tetap literal `false`/`false`/`null`/`null`; seluruh pembaca (`PublicPilotGate`, `PinnedHttpsTransport`, `PublicScanRunner`, `AppServiceProvider`/`RequestMutex`, `PublicPreflight`) memakai `PublicNetworkConfigLoader::resolve()` secara konsisten.
  - File JSON pilot hanya dibaca pada `APP_ENV=local` di luar `GUARD_TEST_NETWORK=1` dan di luar `config:cache`, wajib lolos `PrivatePathGuard::assertPrivateFile()`, wajib diabaikan/tidak terlacak Git (dengan preservasi case path), ukuran ≤ 64 KiB, boolean ketat, skema root ketat, dan error tidak membocorkan isi/path sensitif.
  - Bukti Artisan terisolasi (`tests/Feature/PublicNetworkConfigLoaderTest.php`): `php artisan config:cache` dengan `PUBLIC_NETWORK_CONFIG_FILE` aktif tetap menyerialkan `enabled=false`, `transport_verified=false`, `approval=null` tanpa referensi/host privat; saat config cache aktif, `scan:public-preflight` dan `scan:public` keduanya gagal fail-closed (`0` scan tercipta); jendela berakhir gagal fail-closed.
  - Verifikasi akhir: fokus `43/43` (`221` assertion, exit `0`), full suite `377/377` (`1.476` assertion, `127.615 ms`, exit `0`), Pint exit `0`, PHPStan `0` error (exit `0`), `npm run build` exit `0`, `git diff --check` exit `0`. Operator privat pada `pilot-public.sqlite` (`dicky@diskominfo.local`, `bagus@diskominfo.local`) disiapkan dengan kredensial privat ter-ignore Git; tidak ada file approval aktif dibuat dan `T05-publik` tetap `BLOCKED`.

**Tindak lanjut review 1b5f990 (hapus cleanup `@unlink` & privasi ACL Windows) — 2026-12-03 02:15 +07:00 (WIB)**

- Status: tetap `BLOCKED` (isolasi egress tingkat OS dan izin `O-02` belum selesai; `enabled=false`, `transport_verified=false`, `approval=null` dipertahankan).
- Verifikasi lanjutan pada commit `1b5f99059d561ff31e444c3725ee9bd29c61ccfc` (sebelum perbaikan di bawah):
  - Setelah Poppler (`oschwartz10612.Poppler` v26.09.0-0, `pdfinfo version 26.09.0`) tersedia atas izin Dicky, agent melaporkan pada `1b5f990`: `2/2 ReportTest` lulus (`16 assertion`, exit `0`) dan full suite `359/359` lulus (`1.324 assertion`, exit `0`).
- Perbaikan pada commit sesudah `1b5f990`:
  - **Hapus cleanup `@unlink` buta (`PublicDatasetBootstrapper.php`):** menghapus `@unlink($targetPath)` pada blok `catch`. Saat gagal sesudah `fopen('xb')`, proses fail-closed dan melaporkan path artefak yang wajib diperiksa manual tanpa menghapus file secara diam-diam. Diuji secara deterministik untuk dua skenario path diganti antara `fopen('xb')` dan pembukaan `PDO` (SQLite sentinel & file biner mentah sentinel di direktori tes terisolasi); kedua file pengganti tetap utuh dan tidak dihapus.
  - **Privasi lokasi & verifikasi ACL Windows (`PrivatePathGuard.php`, `PublicDatasetBootstrapper.php`, `DatasetGuard.php`):** menolak path di web root (`public/`), `database/database.sqlite`, path jaringan/UNC, symlink, direktori/file yang memiliki aturan `Allow` untuk SID selain pengguna operator saat ini, `NT AUTHORITY\SYSTEM` (`S-1-5-18`), atau `BUILTIN\Administrators` (`S-1-5-32-544`), serta fail-closed bila ACL tidak dapat diverifikasi dengan yakin. Pemeriksaan Windows memakai `powershell.exe` + `Get-Acl -LiteralPath` (path lewat env var tanpa interpolasi shell, timeout 5 detik, berbasis SID kanonis) dan ditegakkan saat bootstrap maupun saat runtime `DatasetGuard::diagnose('public')`.
  - Diuji pada direktori/file tes terisolasi: menolak web root `public/`, direktori permisif (`BUILTIN\Users`), ACL yang tidak dapat diverifikasi, dan pelonggaran ACL pasca-bootstrap; menerima direktori privat terisolasi khusus operator.
- Bukti perintah & exit code pascaperbaikan (berbeda dari run `1b5f990` di atas):
  - RED: `php artisan test --compact tests/Feature/DatasetIdentityGateTest.php` (exit `1`; 2 gagal + 1 error sebelum perbaikan, membuktikan web root dan ACL longgar belum ditolak pada `1b5f990`).
  - Fokus GREEN: `php artisan test --compact tests/Feature/DatasetIdentityGateTest.php tests/Feature/PublicNetworkGateTest.php tests/Feature/PublicRequestGateTest.php` (exit `0`; **35/35 lulus, 132 assertion**).
  - Full suite GREEN (dengan `pdfinfo version 26.09.0`): `php artisan test --compact` (exit `0`; **360/360 lulus, 1.339 assertion**, `99,08s`).
  - `php vendor/bin/pint --test` (exit `0`, passed).
  - `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress` (exit `0`, **0 errors**).
  - `git diff --check` (exit `0`). Database demo, backup, `.env`, dan konfigurasi publik tidak diubah.
- Keterbatasan pemeriksaan ACL Windows: (1) `SYSTEM` dan `Administrators` tetap diizinkan sebagai standar OS, sehingga akun administrator lain di laptop yang sama tetap dapat membaca file; (2) jendela TOCTOU tetap mungkin bila proses eksternal mengubah ACL sesudah verifikasi; (3) pemeriksaan bergantung pada `powershell.exe` (`Get-Acl`, timeout 5 detik) dan akan fail-closed bila diblokir/gagal; (4) pemeriksaan mencakup file dan direktori induk langsung, bukan audit menyeluruh direktori leluhur, junction/mount, shadow copy (VSS), atau ACL individual file pendamping `-wal`/`-shm`/`-journal`.

**Perbaikan gate identitas dataset — 2026-12-03 01:13 +07:00 (WIB)**

- Status: tetap `BLOCKED` (isolasi egress OS dan O-02 belum selesai; `enabled=false`, `transport_verified=false`, `approval=null` dipertahankan).
- Branch / source sebelum commit: `codex/unblock-t05-public-policy` di atas `736b152`.
- Perbaikan fail-closed:
  - Menghapus heuristik jumlah baris `targets`/`scans` pada `database/migrations/2026_12_02_000006_create_scan_dataset_table.php`. Migrasi biasa menolak `SCANNING_DATASET=public` pada database yang belum di-bootstrap secara eksplisit sebelum migrasi.
  - Menambah `App\Scanning\PublicDatasetBootstrapper` dan command offline `php artisan scan:init-public-database {path}` untuk inisialisasi eksklusif file SQLite baru (`fopen(..., 'xb')`, menolak file yang sudah ada, menolak `database/database.sqlite`, menolak `DB_URL`, verifikasi `sqlite_master` kosong, mencatat `scan_dataset` + `scan_dataset_bootstrap` immutable dengan `provenance=explicit_fresh_public` dan `database_path_hash` kanonis).
  - Menambah migrasi additive `database/migrations/2026_12_03_000001_create_scan_dataset_bootstrap_table.php` untuk database yang sudah terlanjur menjalankan `2026_12_02_000006`: `fixture` mendapat `provenance=fixture_migration`; `public` tanpa bootstrap dikarantina sebagai `provenance=ambiguous_existing` tanpa mengubah `scan_dataset` atau data lain.
  - Memperketat `App\Scanning\DatasetGuard` (`diagnose`/`assertMode`) dan `PublicPreflight` agar memverifikasi `scan_dataset`, `scan_dataset_bootstrap` (`explicit_fresh_public`), `DB_URL` kosong, serta hash path aktual dari `PRAGMA database_list` (menolak salinan file ke path lain atau ke `database/database.sqlite`); memperbarui `PublicPilotGate` mengecek driver koneksi aktif.
  - Memperbarui `tests/Feature/PublicRequestGateTest.php` memakai bootstrap in-memory testing pra-migrasi pada koneksi terisolasi; mendokumentasikan jalur koreksi non-destruktif di `docs/PILOT-HANDOFF.md` dan `README.md`.
- Bukti perintah & exit code:
  - RED: `php artisan test --compact tests/Feature/DatasetIdentityGateTest.php` (exit 1; 5 tes gagal, membuktikan database lama kosong terlabel `public` pada kode sebelumnya).
  - Fokus GREEN: `php artisan test --compact tests/Feature/DatasetIdentityGateTest.php tests/Feature/PublicNetworkGateTest.php tests/Feature/PublicRequestGateTest.php` (exit 0; **34/34 lulus, 117 assertion**).
  - `php vendor/bin/pint --test` (exit 0, passed).
  - `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress` (exit 0, **0 errors**).
  - Suite penuh: `php artisan test --compact` (exit 1; **357/359 lulus, 1.322 assertion**; 2 gagal di `ReportTest` semata karena binary eksternal `pdfinfo` tidak ditemukan pada `PATH` PowerShell sesi ini — `ReportTest`/template PDF tidak diubah dan PATH global tidak dimodifikasi).
  - Offline CLI: `php artisan scan:public-preflight` (exit 1 sesuai harapan); `php artisan migrate:status` mengonfirmasi migrasi `000006`/`000007`/`000001` masih `Pending` pada database demo (database demo & backup tidak disentuh); `git diff --check` (exit 0).
- Sisa risiko: (1) isolasi egress OS dan izin O-02 tetap terbuka (`T05-publik` tetap `BLOCKED`); (2) 2 tes `ReportTest` yang memanggil `pdfinfo` perlu dijalankan di shell yang menyediakan binary `pdfinfo` pada `PATH`; (3) database SQLite yang dimodifikasi paksa lewat `PRAGMA writable_schema`/eksternal di luar aplikasi tetap di luar ancaman normal write trigger SQLite; (4) `database_path_hash` mengikat file publik ke path kanonis saat bootstrap (memindahkan file publik yang sah memerlukan bootstrap baru atau migrasi terkontrol, disengaja agar salinan file tidak dapat menggantikan database lain).

**Bukti terbaru — sesi 2–3 Desember 2026 WIB**

- Status: BLOCKED -> IN_PROGRESS -> BLOCKED. Implementasi dan gate CLI lokal lulus; acceptance isolasi jaringan tingkat OS belum terbukti. Tidak menandai DONE dengan mengurangi acceptance.
- Branch/source: `codex/unblock-t05-public-policy`, source `5d789ecc937e870ebbdbd489a0344eba078f4067`. Hash ini memuat pohon source identik dengan run terakhir sebelum commit; `git diff HEAD -- app config database tests phpunit.xml` sesudah commit kosong. Worktree terpisah dari `feature/beranda-dan-crawler@0a3289b`; `feat/ui-bento-dashboard` tetap bersih. Fetch origin berhasil tanpa pull/merge.
- Plan lengkap: `docs/T05-T15-PLAN.md`; kontrak pilot dan handoff: `docs/PILOT-HANDOFF.md`. AGENTS, PRD, TASKS, VERSIONS dan source aktual dibaca sebelum implementasi. Fokus implementasi T05, dengan fondasi aman T14/checklist T15 sesuai permintaan.
- File utama: policy/resolver/transport/writer di `app/Network/`; `DatasetGuard`, `PublicPilotGate`, `PublicScanRunner`, `Reservation/RequestMutex` di `app/Scanning/`; command `scan:public-preflight` / `scan:public`; konfigurasi, dua migrasi additive dan tes unit/feature/TLS.
- Kontrak: exact allowlist host ASCII kanonis; seluruh jawaban A/AAAA dan CNAME bounded divalidasi, mixed-safe/unsafe dan alamat khusus/metadata/transition ditolak. Resolver subprocess dibatasi 5 detik. HTTPS root/443, CURLOPT_RESOLVE satu IP tervalidasi, Host/SNI hostname, peer+hostname TLS wajib; proxy/redirect/retry off, fresh handle, tanpa cookie operator. Connect 5 detik, HTTP total 15 detik, body streaming 2 MiB, header 64 KiB; Location maksimal 2048 byte tanpa credentials/query/fragment/control.
- Mutex OS lokal ditahan sepanjang DNS+HTTP dan cooldown global disimpan setelah I/O; recorder fixture dan runner publik menggunakan mutex yang sama ditambah lease SQLite. Tes waktu sintetis memakai mutex fake; tes dua proses dan worker/scheduler subprocess memakai implementasi nyata. Batas satu laptop/checkout/path mutex, bukan lock terdistribusi.
- Attempt unik per scan+identity, default stop sebelum resolusi, menyimpan IP pin/seluruh alamat tervalidasi/waktu. Maksimal dua identitas, tanpa retry scan lama; error/redirect/403/429/500 menghentikan identitas berikutnya. Target aktif/scan dibaca ulang sebelum DNS dan koneksi. Bukti/cuplik dan analisis reuse layanan fixture.
- Dataset: marker fixture/public immutable; database lama berdata ditandai fixture. Publik memerlukan database baru dan konfigurasi cocok. Migrasi hanya diuji pada SQLite in-memory/file sementara; database demo, `.env`, dan data pengguna tidak dimigrasi/disalin.
- Guard suite: `GUARD_TEST_NETWORK=1` diwariskan ke subprocess; resolver/transport publik menolak sebelum DNS/socket, termasuk APP_ENV child local; Laravel HTTP menolak stray request. Host `.invalid` dan IP dalam tes negatif hanya data. **Ini bukan isolasi egress OS terhadap raw socket/ekstensi/subprocess lain.**
- RED: tes awal policy/gate exit 1 (23 tes gagal karena kelas belum ada); tes request gate menangkap duplikasi, stop-policy dan inactive target sebelum perbaikan; tes runner/command exit 1 (2 error kelas/command belum ada). Tidak ada request publik untuk membuktikan RED.
- GREEN final: `php artisan test --compact` exit 0, **353 tes / 1.280 assertion**, 70,53 detik. Termasuk worker database/scheduler fixture nyata, SQLite lintas proses, TLS IPv4/IPv6, SSRF, izin/dataset, persistensi, review, filter dan PDF. Run sebelumnya 352 tes/1.269 assertion; satu reserved IPv6 dan assertion grant-base ditambahkan setelah review.
- Fokus TLS: `php artisan test --compact tests/Feature/PinnedTlsTest.php` exit 0, 9 tes/34 assertion. CA/key ephemeral tidak di-commit. Cert default server memakai hostname lain sehingga sukses membutuhkan SNI benar; wrong-hostname/unknown-CA/expired cert ditolak. Boundary 2 MiB, redirect listener tanpa koneksi dan timeout terbukti. Harness awal exit 1 karena nama konstanta cURL dan days=-1; diperbaiki ke error 60 dan cert days=0 yang benar-benar expired.
- Fokus gate/worker: `php artisan test --compact tests/Feature/NetworkIsolationTest.php tests/Feature/DatabaseQueueWorkerTest.php tests/Feature/FixtureSchedulerTest.php tests/Feature/PublicRequestGateTest.php` exit 0, 30 tes/85 assertion sebelum tambahan runner-429 akhir. Worker/scheduler memakai reservasi enabled dan mutex file sementara, bukan bypass test-only.
- `php vendor/bin/pint --test` exit 0; `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress -v` exit 0, 0 temuan. Generic/return-type legacy diperbaiki tanpa baseline/ignore; provisioning password memakai config; factory menggunakan `.fixture.test`, bukan domain pemerintah.
- `npm run build` exit 0 (peringatan opsional fontaine, tidak dipasang); `git diff --check` dan staged diff check exit 0. Added-lines scan: nol literal private-key PEM atau assignment secret-like. Manifest/locks/frontend/routes tidak berubah; dependency lokal sesuai lock, tanpa upgrade runtime/dependency.
- Runtime: PHP 8.6.0, Laravel 13.45.0 dari lock/vendor yang sudah ada, Composer 2.11.2, cURL 8.23.0/OpenSSL 4.0.3; `composer check-platform-reqs` exit 0. Laravel 13.44.1 dalam bukti historis bukan runtime sesi ini.
- Regression awal exit 1: limit PHP 128 MiB habis di PDF boundary. Runner PHPUnit ditetapkan 512 MiB; batas dataset/renderer produk tidak berubah. Run akhir boundary: render 1206,80 ms, peak runner 134.217.728 byte, PDF 37.659 byte/4 halaman. Ini benchmark suite gabungan, bukan penerimaan memori produksi.
- CLI offline `php artisan scan:public-preflight` exit **1 yang diharapkan**: runtime lokal/reservasi, enabled, bukti T05, O-02 dan dataset publik belum siap. `php artisan schedule:list` exit 0: tidak ada event default. `scan:public` diuji dengan doubles dan ditolak tanpa O-02; belum ada run atau scheduler publik.
- BLOCKER: suite belum dijalankan dalam sandbox/firewall egress OS yang mencakup subprocess. Akun sesi Windows bukan administrator; WSL bukan runtime siap pakai. Tidak memasang runtime atau mengubah firewall/PATH global. `enabled=false`, `transport_verified=false`, approval=null dipertahankan.
- Data: fixture sintetis, DNS doubles, CA ephemeral, SQLite sementara. Build/log/lock diabaikan Git. Tidak ada browser/pilot publik baru, AI eksternal, Telegram, deploy, push, merge, tag/release. Proses uji worktree berhenti; proses aplikasi sesi lain tidak dihentikan.
- Berikutnya: buktikan isolasi OS suite dan review keamanan; tutup O-02 sebelum pilot. O-03/O-06 dan penerimaan T14/T15 tetap terbuka.

Catatan historis sebelum sesi ini:
- Riwayat BLOCKED T05 di atas tetap berlaku. Allowlist host literal, validasi semua DNS IPv4/IPv6, pinning IP dengan Host/SNI dan verifikasi TLS, batas transport, serta bukti isolasi dan SSRF publik belum selesai. Mode publik tetap ditolak; O-02 dan izin spesifik tetap diperlukan sebelum request publik.
- Penguatan reservasi SQLite untuk alur fixture tidak mengubah status ini. Bukti transport publik dan tes loopback/TLS nyata bersama pengguna masih tertunda; tidak ada request publik dalam verifikasi offline.

### T06 | DONE | Fetcher dua identitas dan penyimpanan bukti
- Depends: T03, T05-fixture DONE. Scope T06 hanya fixture; T05-publik tetap BLOCKED dan tidak menjadi izin atau kemampuan crawl publik. Requirement: FR-04, FR-06, U02-U08.
- Satu URL beranda, dua User-Agent tercatat, konfigurasi sebanding, state cookie terpisah.
- Simpan respons dan kegagalan dengan status/URL/time/error/truncation serta selected text/metadata terbatas, bukan dump body, cookie, secret atau header sensitif. Teks remote tetap data tidak tepercaya; akses privat, pemilihan field serialisasi dan escaping saat ditampilkan menjadi acceptance T09, bukan dihapus dari proyek.
- Selesai bila request fixture nyata (server terpisah) dan fake unit/feature tests membuktikan dua observasi tersimpan, kegagalan satu identitas tetap menyimpan hasil lainnya, evidence parsial tidak ditimpa, dan retry scan lama tidak membuat duplikat.
- Bukti 2026-12-01: `feature/beranda-dan-crawler` @ `5554d01` ditambah worktree T05/T06. Recorder internal hanya menggunakan transport fixture dan mensyaratkan konfigurasi scan `mode=fixture`; belum ada tombol, command atau scheduler. Migrasi nullable `user_agent` dan `redirect_location` diuji pada SQLite in-memory, belum diterapkan pada database demo.
- `php artisan test --compact tests/Feature/FixtureObservationRecorderTest.php` (exit 0): 5 tes, 78 assertion. Fake dan server IPv4 loopback terpisah membuktikan dua observasi tersimpan ketika kedua respons berhasil dan ketika salah satu gagal; User-Agent aktual dibandingkan dengan request nyata. Pemanggilan ulang setelah ada observasi ditolak tanpa request baru. Server tes dihentikan oleh cleanup.
- `php artisan test --compact` (exit 0): 132 tes, 573 assertion. Timeout historis T05 tidak terulang pada run ini, tetapi penyebabnya belum diketahui. Tidak ada monitoring jaringan tingkat sistem atau bukti IPv6 nyata; tidak ada crawl publik yang disengaja.
- Batas pada bukti sebelumnya: cuplikan konten dan exception setelah persistensi parsial saat itu belum diuji; lihat lanjutan berikut. Tampilan evidence, lifecycle dan lock belum tersedia.
- Lanjutan 2026-12-01: source `dc918fc` ditambah perubahan worktree. Respons fixture HTML UTF-8 lengkap dengan Content-Type eksplisit dan tunggal diekstrak tanpa jaringan: judul maksimal 200 karakter dan teks body maksimal 1.000 karakter, dari input maksimal 256 KiB. Script/style dan atribut tidak disimpan; teks tersembunyi dalam body tetap dapat tercakup. Bukti ini hanya cuplikan, bukan salinan lengkap konteks/metadata atau analisis sinyal. Respons ber-error, terpotong, encoding/type tidak didukung, deklarasi entity/DOCTYPE eksternal, atau body terlalu besar tidak diekstrak; observasi jaringan tetap disimpan. Nilai tersimpan tetap data tidak tepercaya dan harus di-escape saat ditampilkan.
- `php artisan test --compact` (exit 0): 156 tes, 701 assertion; termasuk HTTP sintetis pada server IPv4 loopback terpisah, dua observasi dan cuplikan, serta fake exception pada request kedua setelah observasi pertama tersimpan. Tidak ada crawl publik yang disengaja; tidak ada monitoring jaringan tingkat sistem. Server tes dihentikan oleh cleanup. Timeout fixture besar sebelumnya tidak terulang, tetapi tetap risiko belum terjelaskan, bukan bukti suite pasti stabil.
- Keputusan retry: recorder menolak pemanggilan ulang scan yang sudah memiliki observasi, termasuk satu observasi parsial, sebelum request baru. Bukti pertama tetap utuh; retry kelak harus membuat scan baru dan mempertahankan scan lama. Implementasi lifecycle, recovery, pembatasan dan lock tetap T07; tidak ada klaim aman untuk pemicu paralel sekarang.
- Status sebelumnya masih IN_PROGRESS karena batas T06/T09 belum disepakati dan migrasi saat itu belum diterapkan ke database demo; lihat verifikasi dan keputusan terbaru berikut. T05-publik tetap BLOCKED.
- Verifikasi database demo 2026-12-01 pada source `4f9eb0e`: backup SQLite konsisten dibuat lewat `SQLite3::backup` dan dipertahankan di `storage/app/private/verification/demo-backup-20261201-isolated.sqlite` (diabaikan Git). Dua migrasi pending direhearsal pada salinan terisolasi, lalu diterapkan ke demo dengan `php artisan migrate --no-interaction` (exit 0). `migrate:status` sesudahnya (exit 0) mencatat keduanya batch 4. `integrity_check` bernilai `ok`, `foreign_key_check` kosong, hash data lama dan relasi cocok dengan backup; target ID 1 tetap aktif, ID 2 tetap nonaktif, pengguna ID 1 dan 2 tetap ada. Default target baru `false` hanya diuji pada salinan dalam transaksi yang dibatalkan. Tidak ada `migrate:fresh`, rollback atau restore.
- Verifikasi test database sebelum suite: tes bootstrap privat awal exit 1 karena assertion mengharuskan URL `null`, sementara runtime memberi string kosong; output tetap menunjukkan `testing`, SQLite `:memory:`, DB URL tidak terisi dan `PRAGMA main` tanpa file. Setelah assertion menerima kedua representasi kosong, perintah yang sama exit 0 (1 tes, 5 assertion). Tes privat dan backup diabaikan Git; database demo tidak dipakai tes.
- `php artisan test --compact tests/Feature/FixtureObservationRecorderTest.php tests/Feature/FixtureEvidenceTest.php tests/Feature/FixtureTransportContractTest.php tests/Feature/FixtureTransportIntegrationTest.php tests/Feature/FixtureTransportBindingTest.php` (exit 0): 47 tes, 316 assertion.
- `php artisan test --compact` (exit 0): 156 tes, 701 assertion. Timeout fixture besar historis tidak terulang pada run ini, tetapi penyebab awal tetap belum diketahui dan stabilitas tidak diklaim pasti. Tidak ada crawl publik yang disengaja atau monitoring jaringan tingkat sistem.
- Penilaian acceptance yang disepakati: dua observasi fixture, dua identitas/User-Agent, judul dan cuplikan terbatas, kegagalan satu request, serta preservasi riwayat parsial dan penolakan duplikat telah dibuktikan. Lifecycle, trigger, batas dua request, jeda dan lock bukan bagian T06 dan belum dimulai.
- Pemeriksaan route runtime baca-saja: `php artisan route:list --json` (exit 0) tidak memuat route aplikasi untuk scan/observation/evidence. Perintah terpisah `route:list --path=observation --json`, `--path=evidence`, dan `--path=scan` masing-masing exit 0 dengan hasil `[]`. Route framework generik `storage/{path}` tersedia, tetapi tidak ditemukan route aplikasi atau penerbit URL yang menghubungkannya ke evidence. Ini bukti registrasi route saat ini, bukan uji akses HTTP, otorisasi atau browser; kewajiban tersebut tetap T09.
- Status DONE ditetapkan setelah persetujuan batas T06/T09 dan review diff. Bukti tes lokal: fokus T06 47 tes/316 assertion dan suite 156 tes/701 assertion, keduanya exit 0. Risiko timeout historis dan keterbatasan isolasi jaringan tingkat sistem tetap berlaku. T05-publik tetap BLOCKED.

### T07 | DONE | Orkestrasi, manual trigger, dan idempotensi
- Depends: T04, T06. Requirement: FR-03, U09.
- Implementasikan orchestrator fixture-only yang sama untuk command dan tombol manual; state lifecycle, failure cleanup dan batas durasi tidak boleh diduplikasi di controller/command.
- Terapkan dan uji tepat dua request per scan, jeda yang disepakati, serta lock atomik lintas proses untuk pemicu manual dan command. Uji benturan manual-scheduler baru dilakukan di T10 setelah scheduler tersedia; jangan mengklaimnya lulus pada T07.
- Jika queue dipilih, dokumentasikan worker; retry tidak menggandakan occurrence dan nonaktifkan target dihormati tepat sebelum fetch.
- Selesai bila browser memicu scan fixture, job nyata diproses, double-click/overlap ditolak aman, tidak ada scan stuck tanpa status error.
- Bukti 2026-12-02, branch `feature/beranda-dan-crawler`, source `653526f` ditambah worktree T07:
  - RED: `php artisan test --compact tests/Feature/FixtureScanDispatchTest.php tests/Feature/FixtureScanJobTest.php` exit 1, 9 tes gagal karena route, dispatcher, command, dan orchestrator belum ada. Setelah implementasi, fokus akhir exit 0: 12 tes, 63 assertion.
  - Invariant atomik memakai partial unique index SQLite untuk satu status `queued/running` per target. Tes dua proses/koneksi dengan transaksi bersaing menghasilkan konflik SQLSTATE `23000`; status terminal membuka slot baru. Dispatcher memetakan konflik aplikasi menjadi penolakan normal tanpa scan/job kedua.
  - Job database dipublikasikan lewat callback `DB::afterCommit`; tes membuktikan tabel jobs kosong selama transaksi scan dan berisi job setelah commit. Klaim `queued -> running` memakai conditional update; pemrosesan ulang job tidak fetch ulang. Job timeout/exception dan target yang dinonaktifkan sebelum proses berakhir pada status terminal.
  - Recorder T07 melakukan maksimal dua request dengan urutan regular_user lalu bot_simulated dan jeda produksi tepat dua detik memakai `Illuminate\Support\Sleep`, yang di-fake pada tes. Kegagalan transport satu identitas disimpan dan identitas lain tetap diproses; retry memakai scan baru tanpa mengubah bukti lama.
  - Auth/CSRF/target nonaktif, tombol, command `scan:fixture`, double trigger, lifecycle completed/partial/failed/cancelled, exception, dan preservasi retry diuji. Tes CSRF mengaktifkan middleware nyata dan membuktikan request tanpa token mendapat HTTP 419.
  - `php artisan test --compact tests/Feature/TargetCrudTest.php tests/Feature/FixtureObservationRecorderTest.php tests/Feature/FixtureEvidenceTest.php tests/Feature/FixtureTransportContractTest.php tests/Feature/FixtureTransportIntegrationTest.php tests/Feature/FixtureTransportBindingTest.php` exit 0: 87 tes, 471 assertion. Suite akhir `php artisan test --compact` exit 0: 169 tes, 773 assertion.
  - `php artisan test --compact tests/Feature/DatabaseQueueWorkerTest.php` exit 0: 1 tes, 9 assertion. Proses nyata melakukan migrate pada SQLite sementara, queue command setelah commit, worker database `--once`, dua request ke fixture IPv4 loopback, lalu membuktikan status completed, dua observation, jobs kosong, dan failed_jobs kosong. Percobaan pertama mencapai seluruh assertion tetapi cleanup Windows gagal melepas handle sesaat; cleanup diperbaiki dengan penutupan handle dan retry terbatas.
  - Smoke Chrome headless/CDP terautentikasi pada database sementara dan fixture loopback: login, detail target, klik tombol scan, worker nyata, reload status completed, dua request, dan tidak ada exception browser. Bukti privat: `storage/app/private/verification/t07-browser-1796146247683.png`; script privat di lokasi sama dan diabaikan Git. Dua percobaan awal gagal sebelum scan karena path PHP dan email verification pada data sementara, lalu diperbaiki dan proses dibersihkan.
  - `vendor\bin\pint --test` exit 0; `npm run build` exit 0 (peringatan opsional `fontaine`, build berhasil). `git diff --check` exit 0. PHPStan awal kehabisan batas 128 MiB; ulang `--memory-limit=512M` berjalan tetapi full repo exit 1 dengan 53 temuan lama terutama generic model/return type. Fokus file T07 menyisakan dua temuan null-safe DOM lama pada recorder T06; null-safety dipertahankan agar HTML tanpa elemen tidak fatal.
  - Database demo dipreflight dengan 0 scan aktif dan 0 target duplikat, lalu dibackup melalui SQLite backup API ke `storage/app/private/verification/demo-backup-20261202-t07.sqlite` tanpa menghapus backup lama; backup `integrity_check=ok`. Migrasi T07 diterapkan sebagai batch 5. Sesudahnya `integrity_check=ok`, `foreign_key_check` kosong, index unique+partial tersedia, dan jumlah users/targets/scans/observations/findings/occurrences sama dengan backup.
  - Tidak ada crawl publik atau monitoring jaringan tingkat sistem. Fixture, aplikasi, worker, dan Chrome smoke telah dihentikan. Collision dengan scheduler tetap T10; tampilan detail evidence, serialisasi privat, dan escaping browser tetap T09 sesuai pembagian yang disetujui.
  - Demo: jalankan fixture sesuai `tests/Fixtures/README.md`, web app, lalu `php artisan queue:work database --queue=scans --tries=1 --timeout=50`; hentikan tiap proses dengan Ctrl+C. Laptop dan ketiga proses harus tetap hidup.
  - Klarifikasi 2026-12-02 pada source `0d8cd23` ditambah worktree: exception dari `FixtureFetcher::fetch()` ditangani per identitas. Sistem menyimpan observasi dengan `error_type=transport_exception` tanpa pesan exception, tetap menjalankan jeda dua detik setelah identitas pertama, lalu mencoba identitas berikutnya. Exception pada ekstraksi/persistensi berada di luar catch transport dan tidak menghasilkan observasi transport palsu.
  - RED klarifikasi: tes fokus exit 1 dengan 24 tes, 21 lulus, dua kegagalan dan satu error yang membuktikan exception identitas pertama menghentikan loop serta exception identitas kedua tidak disimpan. GREEN akhir: `php artisan test --compact tests/Feature/FixtureScanJobTest.php tests/Feature/FixtureEvidenceTest.php tests/Feature/FixtureScanDispatchTest.php` exit 0, 24 tes dan 158 assertion.
  - Kedua urutan exception diuji: regular_user exception lalu bot_simulated sukses, serta regular_user sukses lalu bot_simulated exception. Keduanya menghasilkan dua observasi, satu error aman dan satu sukses, lifecycle `partial`, bukti sukses tetap utuh, tepat satu jeda dua detik, dan tidak ada pesan exception mentah tersimpan. Exception persistensi sintetis menghasilkan status gagal generik, nol observasi transport palsu, dan request berikutnya tidak dijalankan.
  - Tes constraint kini mengonfigurasi koneksi SQLite file sementara, membuat tabel scan terisolasi, lalu memuat dan menjalankan langsung migration `2026_12_02_000001_prevent_overlapping_active_scans.php`. Dua proses/transaksi bersaing membuktikan konflik SQLSTATE `23000`; perubahan scan pertama ke status terminal membuka slot scan aktif baru. Koneksi dan file sementara dibersihkan; database demo tidak digunakan atau diubah.
  - Gate klarifikasi akhir: suite `php artisan test --compact` exit 0, 171 tes dan 796 assertion; `vendor\bin\pint --test` exit 0; `git diff --check` exit 0. Percobaan Pint sebelumnya exit 1 hanya karena formatting dua file tes baru, lalu diperbaiki dan seluruh gate diulang. Tidak ada crawl publik, proses jaringan baru, perubahan database demo, atau penghapusan backup/staging.

### T08 | DONE | Analisis respons dan deduplikasi temuan
- Koreksi kesiapan demo 2026-12-02 pada source `345466f`: scan manual fixture #3 dari Dicky tersimpan dengan dua observasi HTTP 200 tetapi lifecycle `partial`, karena migrasi `2026_12_02_000002_add_analysis_results_to_observations_table.php` masih Pending dan tiga kolom analisis belum ada. Worker dihentikan; tidak ada scan ulang otomatis. Backup privat baru `storage/app/private/verification/m1-analysis-preflight-scan3-20261202-01.sqlite` cocok dengan nilai kolom lama demo; salinan rehearsal `m1-analysis-rehearsal-scan3-20261202-01.sqlite` lulus migrasi, integrity/FK, dan analisis offline dua observasi menjadi `no_signal`. Preflight pertama gagal karena quoting perintah inspeksi (exit 1), sehingga tidak ada apply saat itu. Setelah izin ulang Dicky, `php artisan db:table observations` membuktikan tiga kolom/indeks belum ada, runtime/PRAGMA menunjuk database demo yang benar, migrasi Pending, backup/rehearsal valid, tidak ada worker/scheduler atau penulis aktif. `php artisan migrate --path=database/migrations/2026_12_02_000002_add_analysis_results_to_observations_table.php --force --no-interaction` hanya pada demo exit 0. Pascamigrasi status Ran batch 7; tiga kolom dan indeks tersedia; integrity `ok`, FK 0; semua nilai kolom lama cocok dengan backup. Scan #3 tetap `partial` dengan dua observasi dan nilai analisis `null`; tidak dianalisis ulang. Tes analisis offline 4 tes/16 assertion exit 0. T05-publik tetap BLOCKED, O-02 terbuka; T14/T15 tidak dijalankan.
- Depends: T06, T07. Requirement: FR-05, FR-06, U02-U06.
- Definisikan rule dan alasan, versioning rule, normalisasi yang tidak membuang bukti; cek setiap respons selain diff.
- Fixture punya label harapan; uji false positive berita edukasi dan true signal kedua identitas sama. Tampilkan inconclusive saat bukti tidak cukup.
- Hubungkan kemunculan baru ke finding yang relevan dengan fingerprint stabil; tidak auto-resolve dari satu hasil tanpa sinyal.
- Selesai bila hasil rule sesuai skenario yang terdokumentasi dan tidak ada klaim akurasi dunia nyata dari fixture.
- Bukti 2026-12-02, branch `feature/beranda-dan-crawler`, source `078de2d` ditambah worktree T08:
  - Status: TODO -> DONE. Analyzer deterministik terpisah memakai rule version `content-rules-1.0.0`. Setiap observasi diberi `analysis_status`, `analysis_reason`, `analysis_rule_version`, dan `signals_detected`; status `inconclusive` dipakai saat error/status/truncation/cuplikan tidak cukup.
  - Rule konservatif mendeteksi pola promosi perjudian pada isi respons individual, bukan hanya perbedaan User-Agent. Fixture `signal-both` menghasilkan dua hasil `suspicious_content` tetapi satu finding/fingerprint dan satu occurrence per scan; `signal-bot` menguji sinyal satu identitas; `education` menghasilkan `no_signal` pada kedua identitas dan tidak membuat finding.
  - Fingerprint mencakup target, tipe checker, kategori, dan daftar sinyal yang dinormalisasi. Occurrence di-upsert dengan pasangan finding+scan sehingga retry tidak menggandakan occurrence. Scan ulang tanpa sinyal tidak mengubah `review_status` atau menghapus finding lama. Tidak ada auto-resolve.
  - `php artisan test --compact tests/Unit/Scanning/DeterministicResponseAnalyzerTest.php tests/Feature/FixtureFindingAnalysisTest.php tests/Feature/FixtureScanJobTest.php` (exit 0): 15 tes, 74 assertion.
  - `php artisan test --compact` (exit 0): 179 tes, 824 assertion. Seluruh tes memakai SQLite `:memory:` dan fixture/fake loopback sintetis; tidak ada host publik atau database demo yang diubah.
  - `vendor\bin\pint --test` (exit 0). PHPStan terarah pada file T08/T07 (exit 0, 0 temuan). PHPStan penuh (exit 1, 51 temuan lama pada controller/model/relation; baseline terdokumentasi sebelumnya 53, tidak ada temuan pada file T08). `git diff --check` (exit 0).
  - Tidak ada UI/evidence browser yang diklaim (T09), scheduler/worker terjadwal tidak dijalankan (T10), dan tidak ada klaim akurasi dunia nyata dari fixture sintetis. Database demo, backup/staging, commit, push, merge, release tetap tidak disentuh.
  - Langkah berikutnya: T09 — riwayat dan detail bukti privat/escaped di browser.

### T09 | DONE | Riwayat dan detail bukti di browser
- Depends: T07, T08. Requirement: FR-06, U11-U12.
- Tampilkan riwayat, status job vs penilaian konten secara terpisah, bukti kedua klien, alasan flag/error/truncation.
- Route dan halaman evidence wajib terotorisasi dan privat. Pilih field response/serialisasi secara eksplisit; jangan mengembalikan model `Observation` atau relasinya langsung sebagai JSON. Jangan menerbitkan signed URL evidence tanpa desain akses yang diuji.
- Empty/loading/error, akses keyboard, HTML escaping untuk semua teks remote, tidak ada raw HTML, iframe atau asset remote. Uji feature guest/operator dan browser dengan judul/cuplik berbahaya untuk membuktikan teks tampil inert, tidak dieksekusi, dan tidak ada console error terkait implementasi.
- Selesai bila alur tambah target fixture → scan → detail hasil benar-benar diklik; akses tanpa sesi ditolak, field privat tidak bocor, dan konten remote berbahaya tetap escaped.
- Bukti sementara 2026-12-02, branch `feature/beranda-dan-crawler`, source `078de2d` ditambah perubahan T08/T09 di worktree:
  - Feature T09 terarah lulus: `php artisan test --compact tests/Feature/FixtureFindingAnalysisTest.php tests/Feature/FixtureScanJobTest.php tests/Feature/ScanEvidencePageTest.php tests/Unit/Scanning/DeterministicResponseAnalyzerTest.php` (exit 0, 19 tes, 105 assertion).
  - Ditemukan pada smoke scan #2 bahwa migrasi `2026_12_02_000002_add_analysis_results_to_observations_table` masih Pending di database default, sehingga observasi belum dapat menyimpan hasil analisis. Database default tidak dimigrasikan atau diubah.
  - Database tes terisolasi `storage/app/private/verification/t09-browser.sqlite` sudah memiliki migrasi tersebut dan berisi fixture lokal sintetis; server aplikasi terisolasi disiapkan pada `http://127.0.0.1:8028` untuk uji browser operator. Fixture transport tetap loopback `127.0.0.1:18987`; tidak ada host publik.
  - Diperbaiki agar exception analisis tidak dilaporkan sebagai lifecycle `completed`; regresi membuktikan status menjadi `partial` dengan alasan kegagalan dan evidence tetap tersimpan.
  - Setelah perbaikan: `php artisan test --compact` (exit 0, 183 tes, 855 assertion), `vendor\bin\pint --test` (exit 0), PHPStan terarah pada controller/orchestrator/analyzer/synchronizer (exit 0, 0 temuan; baseline terarah T08 sebelumnya 0), `npm run build` (exit 0), dan `git diff --check` (exit 0; hanya peringatan line ending Git pada dokumen).
  - Browser operator manual berhasil pada `http://127.0.0.1:8028/scans/1` dengan database fixture terisolasi: scan `partial` dan alasan lifecycle timeout tampil terpisah dari `regular_user=no_signal` serta `bot_simulated=inconclusive`; versi `content-rules-1.0.0` dan alasan analisis tampil.
  - Judul/cuplik payload sintetis `<svg onload>`, `<script>`, dan `<img onerror>` terlihat sebagai teks escaped. Pemeriksaan DOM menghasilkan `0` untuk `[onload]/[onerror]` dan raw `<svg onload=` tidak ditemukan; Console tidak memiliki error merah; akses guest melalui Incognito/logout ditolak dan diarahkan ke login.
  - Bukti T09 lengkap: route terautentikasi, field eksplisit tanpa konfigurasi/token, lifecycle terpisah dari hasil analisis, empty/loading/error dan navigasi keyboard tersedia. Database default tidak dimigrasikan; tidak ada host publik.

### T10 | DONE | Scheduler lokal
- Depends: T07, T09. Requirement: FR-07, U09-U10.
- Command schedule memanggil orchestrator yang sama. Jadwal publik off secara default; fixture memakai interval demo eksplisit. UTC untuk bukti, WIB untuk jadwal/tampilan.
- Jalankan scheduler nyata dan worker jika perlu; tes overlap manual, stop/restart, target inactive.
- Selesai bila minimal satu scheduled scan fixture selesai dan ada timestamp/log; jelaskan proses berhenti saat laptop/proses mati. Jadwal publik belum aktif.
- Bukti 2026-12-02, branch `feature/beranda-dan-crawler`, source `078de2d` ditambah perubahan T08-T10 di worktree:
  - Scheduler fixture opt-in melalui `FIXTURE_SCHEDULER_ENABLED=true`, `FIXTURE_SCHEDULER_TARGET_ID=<id>`, dan interval eksplisit `everyMinute`/`everyFiveMinutes`; default tanpa konfigurasi menghasilkan `No scheduled tasks have been defined`.
  - `php artisan schedule:list` dengan konfigurasi eksplisit menampilkan satu event `fixture scan target 1`; tidak ada enumerasi semua target aktif. Scheduler memakai callback `FixtureScheduler` yang memanggil `FixtureScanDispatcher` bersama tombol/command dan trigger tersimpan sebagai `scheduled`.
  - Tes nyata membuat SQLite sementara, menjalankan fixture server loopback, `schedule:run`, memverifikasi metadata trigger `scheduled` dan satu job database, lalu menjalankan `queue:work database --queue=scans --once`; worker menyelesaikan scan `completed` dengan dua observasi dan queue kosong.
  - Collision manual-scheduler ditolak oleh invariant satu scan aktif per target; target nonaktif juga ditolak. Ini diuji melalui dispatcher, bukan hanya `withoutOverlapping` scheduler.
  - Fokus `php artisan test --compact tests/Feature/FixtureSchedulerTest.php tests/Feature/FixtureScanDispatchTest.php tests/Feature/DatabaseQueueWorkerTest.php` (exit 0): 13 tes, 70 assertion. Suite penuh (exit 0): 188 tes, 877 assertion. Pint (exit 0), PHPStan terarah T10 (exit 0, 0 temuan), dan `git diff --check` (exit 0).
  - Demo laptop membutuhkan web app, fixture server loopback, `schedule:work`, dan worker database di foreground; semua dihentikan dengan Ctrl+C. Tidak ada scheduler publik, cron sistem, database demo, atau browser yang diperlukan untuk T10.

### T11 | DONE | Gate demo M1
- Depends: T04, T05, T06, T07, T08, T09, T10. Requirement: semua U01-U12.
- Review diff/secrets, jalankan semua tes relevan, build bila ada, dan smoke browser nyata. Jangan menjalankan test destruktif pada database demo pengguna.
- Lengkapi README menjalankan aplikasi, fixture, worker, scheduler, stop proses; jelaskan limit dan status AI. README bukan dibuat dari asumsi command.
- Demo CRUD + hasil scan tersimpan + jadwal fixture; jika pilot publik belum siap, demo disebut simulasi, bukan lima situs dinas telah diuji.
- Selesai bila bukti bernama tersedia, kegagalan/skipped diungkap, M1 diterima untuk kandidat versi. Update VERSIONS tanpa membuat tag/release remote sebelum izin.
- Bukti sementara 2026-12-02, branch `feature/beranda-dan-crawler`, source `078de2d` ditambah perubahan T08-T11 di worktree:
  - README root ditambahkan dengan perintah yang sudah diuji untuk aplikasi, fixture loopback, database queue worker, scheduler opt-in, `schedule:list`, `schedule:work`, `schedule:run`, verifikasi dan penghentian proses. Demo secara eksplisit disebut simulasi fixture; mode publik dan cron sistem tidak digunakan.
  - Review diff/secret: `git diff --check` exit 0; pencarian pola secret pada file tracked tidak menemukan password, private key, APP_KEY atau API key. Artefak verifikasi tetap berada di path yang di-ignore dan database demo tidak disentuh.
  - `php artisan test --compact` exit 0: 188 tes, 877 assertion. `npm run build` exit 0 dengan peringatan opsional `fontaine` dari plugin font. `vendor\bin\pint --test` exit 0. PHPStan terarah T08-T10 exit 0 dengan 0 temuan.
  - PHPStan penuh dijalankan dan exit 1 dengan 49 temuan legacy pada `TargetController` dan model/relation generik; baseline T08 sebelumnya 51, sehingga tidak ada kenaikan. Temuan penuh tidak ditambahkan ke baseline atau disembunyikan.
  - Smoke browser manual pengguna membuktikan login operator, target `fixture.localhost`, scan `#2` dengan trigger `manual`, status lifecycle `completed`, worker selesai, dua observasi `regular_user`/`bot_simulated`, dan analisis `no_signal` beralasan pada keduanya. Detail tersedia di `http://127.0.0.1:8028/scans/2` pada database fixture terisolasi.
  - Eksekusi scheduler nyata pada database fixture membuat scan `#5` dengan `trigger=scheduled`; pemeriksaan akhir menunjukkan status `completed`, `started_at`/`finished_at` terisi, 2 observasi baru, `jobs=0`, dan `failed_jobs=0`. Scheduler mutex dibersihkan sebelum rerun; tidak ada scan manual yang dipakai untuk menggantikan bukti scheduled.
  - Console/DOM dan guest access sudah dibuktikan pada T09 dan tetap berlaku pada aplikasi/fixture yang sama. Tidak ada screenshot baru diambil. Pengguna mengonfirmasi seluruh proses foreground sudah dihentikan; pemeriksaan port 8027/8028/18987 tidak menunjukkan listener aktif.

## M2: operasional dan pilot (kandidat v0.2.0)

### T12 | DONE | Review petugas berjejak
- Depends: T11. Requirement: FR-06.
- Implementasikan transisi needs_review/confirmed/dismissed/resolved, note wajib, actor/time dan re-open.
- Uji autorisasi, perubahan bersamaan, audit tidak hilang, tidak auto-resolve karena scan gagal/tanpa sinyal.
- Selesai bila browser dan tes menunjukkan histori keputusan yang benar.
- Bukti 2026-12-02, branch `feature/beranda-dan-crawler`, source `078de2d` ditambah perubahan T08-T12 di worktree:
  - Migration additive `review_version` dimulai dari `0` dan `review_events` append-only memakai `actor_id` nullable `ON DELETE SET NULL` serta `actor_identifier` snapshot `operator:<id>`. Tidak ada event historis yang dibuat untuk finding lama.
  - Service review memakai optimistic CAS `id + review_status asal + review_version`; affected rows harus `1`, version naik atomik, lalu event dibuat dalam transaksi yang sama. Status transisi sah, alasan wajib, actor sesi, timestamp UTC, reopen sebagai event baru, dan auto-resolve dari scan tetap dilarang.
  - Konflik CAS dan SQLite `database is locked/busy` dikembalikan sebagai konflik; error database lain tetap dilempar. Kegagalan insert event membuktikan rollback status/version tanpa event parsial.
  - UI detail evidence menyediakan form review, histori event escaped, status berikutnya, alasan wajib, dan pesan konflik; route tetap berada di middleware `auth, verified`. Request tidak dapat memalsukan actor, timestamp, atau version.
  - `php artisan test --compact tests/Feature/FindingReviewTest.php tests/Feature/FixtureFindingAnalysisTest.php tests/Feature/FixtureSchedulerTest.php tests/Feature/FixtureScanDispatchTest.php tests/Feature/FixtureScanJobTest.php tests/Feature/ScanEvidencePageTest.php tests/Unit/Scanning/DeterministicResponseAnalyzerTest.php` exit 0: 38 tes, 211 assertion.
  - Dua proses review bersamaan pada SQLite file sementara yang dimigrasikan memakai migration aplikasi menghasilkan tepat satu `won`, satu `conflict`, satu CAS sukses, satu event, dan tanpa event parsial. Penghapusan user mempertahankan event dan men-null-kan FK actor.
  - Suite penuh percobaan pertama exit 1 pada timeout historis fixture `/oversize` setelah 194 tes lulus; rerun exit 0: 195 tes, 922 assertion. Pint exit 0, PHPStan terarah T12 exit 0 dengan 0 temuan, `git diff --check` exit 0. PHPStan penuh tetap exit 1 dengan 49 temuan legacy, sama dengan baseline T11.
  - Tidak ada database demo, crawl publik, commit, push, merge, rilis, atau penghapusan backup/staging.

### T13 | DONE | Filter, ringkasan dan PDF
- Depends: T12. Requirement: FR-08.
- Sepakati field laporan; pilih library yang kompatibel dan disetujui. Satu query/filter source untuk layar dan PDF, tidak fetch asset remote.
- Uji tanggal WIB/UTC, target, category/status, kosong, occurrence vs temuan baru; buka PDF hasil nyata dan bandingkan jumlah dengan data.
- Selesai bila semua filter konsisten dan file PDF dapat dibaca/cetak; tidak menulis hasil yang tidak tercatat.
- Bukti 2026-12-02, branch `feature/beranda-dan-crawler`, source `078de2d` ditambah perubahan T13 di worktree:
  - Dependency ter-resolve melalui Composer: `barryvdh/laravel-dompdf v3.1.2` dan `dompdf/dompdf v3.1.6` tercatat di `composer.lock`; runtime PHP 8.6.0 dengan `dom`, `mbstring`, dan `gd`.
  - `ReportFilter` menormalisasi tanggal `Asia/Jakarta` ke UTC dengan interval akhir eksklusif. `ScanReportQuery` menjadi dataset kanonik untuk layar/PDF; scan lifecycle tetap dihitung terpisah dari finding, occurrence, dan evidence.
  - Filter kategori/status hanya memengaruhi finding/occurrence/evidence. `Total scan` dan `Scan dengan finding cocok` dilaporkan sebagai metrik berbeda. Evidence hanya diambil melalui `finding_occurrences.observation_id`; occurrence tanpa relasi observation tidak dipasangkan secara tebakan.
  - Route laporan/PDF berada di middleware `auth, verified`. Template evidence memakai escaping Blade standar, tanpa raw HTML/URI, iframe, atau aset remote. Download memakai `private, no-store` dan config efektif runtime memverifikasi `enable_remote=false`, `enable_php=false`, `enable_javascript=false`, `allowed_remote_hosts=[]`.
  - Pagination layar sekarang memakai `paginate()` database: 50 finding/halaman dan 100 occurrence/halaman, bukan hydration seluruh koleksi lalu `forPage()`. PDF menghitung agregat/count lebih dahulu dan baru hydrate findings/evidence/occurrences bila semua guard lulus.
  - PDF memiliki tabel occurrence terpisah dengan `id`, `finding_id`, `scan_id`, `observation_id`, dan cuplikan tersimpan. Occurrence tanpa observation tetap dihitung dan ditampilkan `Tidak terhubung`; tabel evidence hanya berisi occurrence yang memiliki observation nyata. Ringkasan audit yang ditampilkan adalah status review saat ini; PDF tidak mengklaim riwayat event individual karena `review_events` tidak dirender.
  - Batas dataset tetap provisional 31 hari/1.000 findings/5.000 occurrences. Batas renderer terpisah dan direvisi berdasarkan benchmark menjadi 20 findings/25 occurrences/25 evidence. Dataset di atas batas ditolak tanpa pemotongan. Benchmark maksimum fixture terisolasi mencatat `query_ms=60.83`, `render_status=rejected_renderer_limit`, `render_ms=0.02`, `peak_memory_bytes=62,914,560`, `pdf_bytes=0`, `pages=0`; PDF boundary terbaru berhasil dengan `render_ms=720.18`, `peak_memory_bytes=111,149,056`, `pdf_bytes=37,664`, `pages=4`.
  - Query regresi membuktikan finding dengan `first_seen_at` sebelum periode tetap menghasilkan `new_findings=0`, `occurrences=1`, dan `matching_scans=1` bila occurrence terkait scan di dalam periode. Filter target/kategori/status diterapkan pada occurrence tanpa mensyaratkan first_seen berada dalam periode.
  - Tes fokus `php artisan test --compact tests/Feature/ReportTest.php tests/Feature/ReportBenchmarkTest.php` exit 0: 14 tes, 65 assertion. Regression suite `php artisan test --compact --exclude-group=benchmark` exit 0: 208 tes, 984 assertion. Tes PDF menghasilkan PDF nyata, memeriksa escaping/config/header/filter/limit, occurrence tanpa observation, dan membuka hasil melalui `pdfinfo`; pemeriksaan raw object tidak menemukan JavaScript/JS/Launch/OpenAction/URI. `pdftotext` tidak tersedia; Chrome accessibility text dan print preview lokal berhasil diperiksa lalu dibatalkan tanpa mencetak.
  - `npm run build` exit 0 dengan peringatan opsional `fontaine`; Pint exit 0; PHPStan terarah T13 exit 0 dengan 0 temuan. PHPStan penuh exit 1 dengan 49 temuan legacy yang sama dengan baseline T12/T11 pada `TargetController` dan model/relation generik.
  - `git diff --check` exit 0. Secret scan hanya menemukan nama property `password` pada komponen settings, bukan nilai secret; tidak ada key/private key/APP_KEY/password value yang masuk diff. Database demo dan host publik tidak digunakan.
  - Keterbatasan: PDF besar di atas renderer cap ditolak sebelum hydration/render; batas renderer masih provisional dan perlu benchmark ulang bila runtime/memori berubah. Mode tetap simulasi fixture, bukan pilot publik.

### T14 | REVIEW | Pilot sedikitnya lima host publik berizin
- Depends: T11, T05-publik; O-02 harus ditutup. Requirement: PRD 3, 7, 9.
- Sebelum request: catat daftar host literal, izin/metode/jam/laju/bukti, konfigurasi SSRF, redirect policy. Persetujuan konsep bukan izin semua host.
- Jalankan bounded check sesuai izin; hentikan saat block/rate-limit/di luar scope. Tidak mengikuti link judi.
- Pisahkan dataset pilot dari fixture. Laporkan tiap hasil/kegagalan tanpa klaim 'bersih'; jangan mengarang temuan positif jika tidak ditemukan.
- Selesai bila lima host yang disepakati punya bukti run dan review terbatas; jika kurang atau blocked, tulis apa adanya.
- **Bukti pilot terbatas 5 host (2026-12-05 02:00–03:19 WIB, `feature/beranda-dan-crawler` @ `3cd149e`)**:
  - Status: `BLOCKED -> REVIEW` (5/5 host berizin Mas Aris selesai dijalankan dan ditinjau di UI lokal oleh Dicky; tetap `REVIEW` dan bukan `DONE` penuh karena `T05-publik` menurut kriteria penuh isolasi egress OS masih `BLOCKED` dan pilot berjalan dengan risk acceptance terbatas Dicky berbasis `PASS_LIMITED_OFFLINE` + guard aplikasi).
  - Kontrak & jendela O-02 privat: izin mentor Mas Aris (konfirmasi Dicky 2026-12-03), jendela 2 jam `2026-12-05 02:00:40–04:00:40 WIB` (`2026-12-04T19:00:40Z–21:00:40Z`), `HTTPS:443 GET /` saja (`/cekpbb/` dikecualikan), 2 identitas tetap (`regular_user`, `bot_simulated`), `max_requests=2`, `delay_seconds=2`, `concurrency=1`, `redirects=false`, `private_evidence=true`. Preflight offline `php artisan scan:public-preflight --no-interaction` dengan env sesi terkontrol exit `0` sebelum setiap host.
  - Dataset terpisah: `storage/app/private/pilot-public-db/pilot-public.sqlite` (`scan_dataset.mode=public`, `provenance=explicit_fresh_public`, ACL privat 3 SID lulus `PrivatePathGuard`).
  - Hasil aktual 5 host (`checker_version=content-rules-1.0.0`, seluruh DNS tervalidasi 6 IP publik, TLS peer+hostname penuh, `CURLOPT_RESOLVE` pinning):
    1. `poedak.gresikkab.go.id` (Target `#1`, Scan `#1`, `SCAN_PUBLIC_EXIT=0`): `completed`, 2 attempt (`104.26.7.83`), keduanya HTTP `200`, judul `"POEDAK V 3.2 ONLINE | Pelayanan Online Administrasi Kependudukan"`, `no_signal`, perbandingan `response_difference` netral (`cloaking_hint=false`), `0` findings.
    2. `silopinter.gresikkab.go.id` (Target `#2`, Scan `#2`, `SCAN_PUBLIC_EXIT=1`): `partial` (stop policy), 1 attempt (`104.26.6.83`), HTTP `302` ke `https://silopinter.gresikkab.go.id/portal/` — **redirect tidak diikuti**, `/cekpbb/` tidak disentuh, identitas kedua dihentikan, `inconclusive`, `not_comparable`, `0` findings.
    3. `gresikerja.gresikkab.go.id` (Target `#3`, Scan `#3`, `SCAN_PUBLIC_EXIT=0`): `completed`, 2 attempt (`104.26.7.83`), keduanya HTTP `200`, judul `"DISNAKER - PEMKAB GRESIK"`, `no_signal`, perbandingan `consistent`, `0` findings.
    4. `ppid.gresikkab.go.id` (Target `#4`, Scan `#4`, `SCAN_PUBLIC_EXIT=0`): `completed`, 2 attempt (`104.26.6.83`), keduanya HTTP `200`, judul `"PPID Gresik - Home"`, `no_signal`, perbandingan `consistent`, `0` findings.
    5. `sepekan.gresikkab.go.id` (Target `#5`, Scan `#5`, `SCAN_PUBLIC_EXIT=0`): `completed`, 2 attempt (`104.26.7.83`), keduanya HTTP `200`, judul `"Sepekan | Bappeda Kab. Gresik"`, `no_signal`, perbandingan `consistent`, `0` findings.
  - Audit akhir `pilot-public.sqlite` (`AUDIT_EXIT=0`): `PRAGMA integrity_check=["ok"]`, `foreign_key_check=[]`, `targets=5`, `scans=5` (`completed=4`, `partial=1`, `failed=0`), `attempts=9`, `observations=9`, `findings=0`, `finding_occurrences=0`.
  - Tinjauan browser & penutupan sesi: Dicky meninjau hasil di UI loopback khusus review (`http://127.0.0.1:8035`, tanpa `PUBLIC_NETWORK_CONFIG_FILE`, tanpa worker/scheduler). Sesudahnya file sementara `storage/app/private/pilot-public-db/pilot-o02.local.json` dihapus (`TEMP_O02_REMOVED=True`), server review `8035` dihentikan (`PORT_8035_LISTENING=0`), `php artisan scan:public-preflight` default kembali exit `1`, dan baseline database demo sesi 2026-12-05 (`SHA256=0FE53453...3211D9`) tidak berubah (`DEMO_DB_UNCHANGED=True`; perubahan historis demo `FAE0... -> 0FE5...` antara 2026-12-04 08:39 WIB dan 2026-12-05 01:59 WIB dicatat sebagai belum diketahui penyebab proses eksternalnya).
  - Catatan batas jujur: hasil `no_signal` hanya berlaku untuk beranda `HTTPS:443 GET /` saat diperiksa (`2026-12-05 02:19–03:18 WIB`), bukan klaim seluruh subdomain bersih/aman; `T05-publik` penuh tetap `BLOCKED`.
- **Revisi UX ruang operator pascapilot (2026-12-05 03:33–05:55 WIB)**:
  - Filter `/reports` auto-submit saat `change`/`Enter` tanpa tombol `Terapkan` (`resources/views/reports/index.blade.php`, `resources/js/app.js`).
  - Filter target/status/pemicu/tanggal WIB auto-submit + paginasi `15` baris/halaman pada `/scans` (`app/Http/Controllers/ScanEvidenceController.php`, `resources/views/scans/index.blade.php`).
  - Dashboard Bento `/dashboard` satu layar penuh desktop (`100dvh`, `guard-shell-home`) dengan scroll internal `.tile-scroll` dan perampingan paragraf kartu ringkasan (`resources/views/layouts/app.blade.php`, `resources/views/dashboard.blade.php`, `resources/css/operator.css`; catatan batas beranda tetap di `/scans/{id}` dan PDF).
  - Verifikasi penuh: `npm run build` exit `0` (`503ms`), `php artisan test --compact` exit `0` (**380/380 tes lulus, `1.495` assertion, `139.377 ms`**), `php vendor/bin/pint --test` exit `0`, `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress` exit `0` (`0 errors`), `git diff --check` exit `0`.
- **Alur browser `Scan Publik` berbatas cakupan domain (`*.gresikkab.go.id`) + sesi terbatas (2026-12-06 00:10–00:38 WIB, `feature/beranda-dan-crawler` di atas `b934245`)**:
  - Perubahan inti: migrasi additive `2026_12_06_000001_create_public_scan_sessions_table.php`, model `PublicScanSession`, validasi domain dasar & subdomain ketat pada `PublicHostPolicy` (`validBaseDomain`, `isSubdomainOf`, `assertAllowedInDomains`), mode ganda `PublicPilotGate` (tetap kompatibel dengan daftar 5 host literal lama, plus mode `allowed_domains` + sesi UI aktif berbatas waktu maks 120 menit dengan `risk_accepted` tercatat), reuse penuh `PublicTransport`/`PinnedHttpsTransport`/`PublicScanRunner::runQueued`, `PublicScanDispatcher`, job antrean `RunPublicScan` (`queue=scans`), controller `PublicScanSessionController` & `PublicScanController`, serta panel sesi & tombol `Scan Publik` hanya pada dataset publik (`DatasetGuard::diagnose('public') === null`).
  - Status keamanan jujur: **`T05-publik` tetap `BLOCKED`** (bukan `DONE`); izin cakupan domain dari Mas Aris dipisahkan dari isolasi egress OS penuh, dan operator harus mencentang konfirmasi penerimaan risiko operasional per sesi terbatas yang dapat diakhiri kapan saja (`Akhiri Sesi Sekarang`).
  - Bukti RED -> GREEN & kualitas (semua pada SQLite terisolasi, nol request ke host publik baru):
    - RED awal: `php artisan test tests/Unit/Network/PublicHostPolicyDomainScopeTest.php tests/Feature/PublicUiScanWorkflowTest.php` exit `2` (0/26 lulus sebelum implementasi).
    - GREEN terarah: `php artisan test tests/Unit/Network/PublicHostPolicyDomainScopeTest.php tests/Feature/PublicUiScanWorkflowTest.php tests/Feature/PublicNetworkConfigLoaderTest.php tests/Feature/PublicRequestGateTest.php tests/Feature/PublicNetworkGateTest.php tests/Feature/DatasetIdentityGateTest.php` exit `0` (**70/70 lulus, 363 assertion**), mencakup subdomain valid, penolakan apex/suffix spoofing/wildcard/domain luar/IP/URL, CSRF `PreventRequestForgery` (HTTP 419), jendela sesi habis/dicabut (termasuk pembatalan job terantre sebelum DNS), target nonaktif, dataset fixture menyembunyikan UI & menolak endpoint, klik ganda, DNS private IP tetap diblokir `PinnedHttpsTransport` dengan 0 HTTP fetch, dan pemuatan file JSON privat via `PublicNetworkConfigLoader::loadFromFile()`.
    - Suite penuh: `php artisan test --compact` exit `0` (**409/409 lulus, `1.641` assertion, `152.415 ms`**).
    - `php vendor/bin/pint --test`: exit `0` (passed).
    - `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress`: exit `0` (`0 errors`).
    - `npm run build`: exit `0` (`649ms`, peringatan opsional `fontaine`).
    - `git diff --check`: exit `0`.
  - Uji browser & integritas DB: persiapan server uji terisolasi dihentikan dan folder sementaranya dihapus sesuai arahan Dicky untuk melakukan pengujian browser secara mandiri; kedua database riil tetap tidak disentuh (`database/database.sqlite` `SHA256=0FE53453...3211D9`, `storage/app/private/pilot-public-db/pilot-public.sqlite` `SHA256=4DB361FA...AD5F0`, `bootstrap/cache/config.php` tidak ada).
- **Fitur "Halaman Utama Target" (`targets.path` + snapshot scan imutabel, 2026-12-06 02:33–02:51 WIB, `feature/beranda-dan-crawler` di atas `4830628`)**:
  - Perubahan inti: migrasi additive `2026_12_06_000002_add_path_to_targets_table.php` (`path` default `'/'`), kebijakan tunggal `App\Network\TargetEntryPolicy` (satu kolom menerima host saja → `/` atau URL penuh `https://host/path` tanpa port/kredensial/query/fragment/path ambigu), pembaruan `Target` (`normalizedPath()`, `entryUrl()`), `HttpsEndpoint::$path`, `PublicPilotGate::assertReady($host, $path)`, `PinnedHttpsTransport`, `PublicTransport`, snapshot `target_path`/`target_url` pada `PublicScanDispatcher` & `PublicScanRunner` (edit target belakangan tidak mengubah job terantre maupun riwayat scan lama), edit path pada target existing tanpa duplikat (`TargetController`), tampilan `Akan diperiksa: <URL>` sebelum tombol **Scan Publik**, dan pelabelan path snapshot pada `/scans` & `/scans/{id}`.
  - Bukti RED -> GREEN & kualitas (0 request ke host publik baru):
    - RED awal: `php artisan test tests/Unit/Network/TargetEntryPolicyTest.php tests/Feature/TargetEntryPathScanTest.php` exit `1` (0/50 lulus sebelum implementasi).
    - GREEN fokus (`TargetEntryPolicyTest`, `TargetEntryPathScanTest`, `TargetCrudTest`, `PublicUiScanWorkflowTest`, `ScanEvidencePageTest`, `PublicRequestGateTest`): exit `0` (**129/129 lulus, 513 assertion**).
    - Suite penuh `php artisan test --compact`: exit `0` (**459/459 lulus, `1.781` assertion, `106.263 ms`**; temuan regresi awal pada `DatasetIdentityGateTest` skema lama diperbaiki dengan mengandalkan default kolom DB `'/'` alih-alih `$attributes` Eloquent).
    - `php vendor/bin/pint --test`: exit `0`; `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress`: exit `0` (`0 errors`); `npm run build`: exit `0` (`534ms`, peringatan opsional `fontaine`); `git diff --check`: exit `0`.
  - Migrasi DB publik & preview lokal: backup privat `storage/app/private/pilot-public-db/pilot-public-backup-20261206-pre-path-mig.sqlite` dibuat (`integrity=ok`, `targets=8`, `scans=7`, `attempts=13`, `obs=13`, `jobs=0`); rehearsal lulus (`9,88 ms`) lalu salinan rehearsal dihapus; migrasi diterapkan pada `pilot-public.sqlite` (`8,34 ms`, seluruh 8 target default `path='/'` dan 7 scan lama utuh); database demo tidak disentuh (`SHA256=0FE53453...3211D9`). Uji browser otomatis pada server sementara dihentikan & dibersihkan sesuai permintaan Dicky untuk menguji langsung di browser; isu kegagalan resolusi identitas `bot_simulated` pada Scan `#7` MPP sebelumnya dicatat sebagai isu terpisah dan tidak diklaim terselesaikan oleh fitur path ini.
- **Saran path dari redirect tersimpan HTTP 301/302 same-host ("Gunakan alamat ini", 2026-12-06 03:25–03:32 WIB, `feature/beranda-dan-crawler` di atas `0e500b1`)**:
  - Perubahan inti: layanan baca-saja `App\Network\SameHostRedirectSuggestion` (0 I/O jaringan; hanya menyarankan bila scan tersimpan benar-benar mencatat HTTP `301`/`302` ke URL HTTPS pada host yang persis sama dan lulus `TargetEntryPolicy`, menolak HTTP downgrade, cross-host, port eksplisit, query/fragment, path ambigu, atau observasi bertentangan), endpoint terautentikasi+CSRF `POST targets/{target}/apply-redirect-path` (validasi ulang server-side dari `scan_id` + optimistic lock `version`, hanya memperbarui `targets.path` tanpa otomatis mengikuti redirect atau menjalankan scan ulang), dukungan tempel URL penuh host-sama pada form edit target (`TargetEntryPolicy::normalizePathForHost`), `autocomplete="off"` tanpa saran tebakan, dan kartu tombol `Gunakan alamat ini` pada detail target (`/targets/{id}`) serta detail scan (`/scans/{id}`).
  - Tidak memerlukan migrasi DB baru (`targets.path` sudah terpasang pada `pilot-public.sqlite`; seluruh `10` target & `9` scan publik yang ada tetap utuh, database demo tidak disentuh `SHA256=0FE53453...3211D9`).
  - Bukti RED -> GREEN & kualitas (0 request ke host publik baru):
    - RED awal: `php artisan test tests/Unit/Network/SameHostRedirectSuggestionTest.php tests/Feature/SameHostRedirectSuggestionWorkflowTest.php` exit `1` (`0/21` lulus).
    - GREEN fokus (`SameHostRedirectSuggestionTest`, `SameHostRedirectSuggestionWorkflowTest`, `TargetEntryPolicyTest`, `TargetEntryPathScanTest`, `TargetCrudTest`, `ScanEvidencePageTest`): exit `0` (**116/116 lulus, 394 assertion**).
    - Suite penuh `php artisan test --compact`: exit `0` (**480/480 lulus, `1.837` assertion, `108.315 ms`**).
    - `php vendor/bin/pint --test`: exit `0`; `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress`: exit `0` (`0 errors`); `npm run build`: exit `0` (`495ms`, peringatan opsional `fontaine`); `git diff --check`: exit `0`.
    - Uji browser diserahkan ke pengujian mandiri Dicky pada server preview lokal sesuai arahan pengguna.
- **Kartu horizontal daftar Target & multi-halaman terdaftar per target (2026-12-06 04:07–04:16 WIB, `feature/beranda-dan-crawler` di atas `aecf1a2`)**:
  - Perubahan inti: ubah `.registry` di `resources/css/operator.css` & `resources/views/targets/index.blade.php` dari grid 6 kolom kotak menjadi daftar kartu horizontal lebar satu baris per subdomain dengan judul utama tebal dari `label` (fallback `host`), status, hostname, path halaman utama, dan jumlah halaman terdaftar dari data nyata (`registeredPageCount()`); tambah migrasi additive `2026_12_06_000003_create_target_pages_and_per_page_scan_lock.php` (`target_pages` + `scans.target_path` + indeks unik parsial per `(target_id, target_path)`), model `TargetPage`, controller `TargetPageController` (tambah/hapus halaman publik pada host sama tanpa auto-discovery dan tanpa menghapus histori scan lama), `PublicScanDispatcher::dispatchAllRegisteredPages()`, penanganan cooldown antar scan batch di `PublicScanRunner::runQueued()`, serta dua aksi nyata pada `targets/show.blade.php`: **"Scan halaman ini"** dan **"Scan semua halaman terdaftar"** (mengantre scan terpisah per halaman dengan jumlah halaman sebelum konfirmasi dan progres/hasil masing-masing).
  - Bukti RED -> GREEN & kualitas (0 request ke host publik baru):
    - RED awal: `php artisan test tests/Feature/TargetPagesAndListUiTest.php` exit `1` (`0/4` lulus).
    - GREEN fokus (`TargetPagesAndListUiTest`, `TargetEntryPathScanTest`, `PublicUiScanWorkflowTest`, `TargetCrudTest`, `FixtureScanDispatchTest`, `SameHostRedirectSuggestionWorkflowTest`): exit `0` (**69/69 lulus, 509 assertion**).
    - Suite penuh `php artisan test --compact`: exit `0` (**484/484 lulus, `1.915` assertion, `101.757 ms`**).
    - `php vendor/bin/pint --test`: exit `0`; `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress`: exit `0` (`0 errors`); `npm run build`: exit `0` (`649ms`, peringatan opsional `fontaine`); `git diff --check`: exit `0`.
  - Backup & migrasi DB publik: backup privat `storage/app/private/pilot-public-db/pilot-public-backup-20261206-pre-pages-mig.sqlite` dibuat (`integrity=ok`, `targets=11`, `scans=11`, `attempts=18`, `obs=18`, `jobs=0`); rehearsal lulus (`27,29 ms`) lalu salinan rehearsal dihapus; migrasi diterapkan pada `pilot-public.sqlite` (`32,96 ms`, `integrity=ok`, `fk=0`, `Scan #7` tetap `/`, `Scan #11` terbackfill `/web/website`); database demo tetap utuh (`SHA256=0FE53453...3211D9`). Uji browser (desktop & ponsel) diserahkan ke pengujian mandiri Dicky sesuai arahan pengguna.
- Persiapan historis 2026-12-03, source `5d789ec`: preflight offline, command publik tertutup, dataset terpisah, attempt ledger dan runner dua identitas tersedia/diuji sintetis. Preflight exit 1 tanpa izin; tidak melakukan DNS/HTTP.

### T15 | BLOCKED | Gate akhir dan serah terima
- Depends: T12, T13, T14. Requirement: PRD 3, 9, O-06.
- Ulangi regression, demo, PDF; README setup reproducible di laptop, backup/prosedur dan batasan, dependency locks.
- Jelaskan scope AI/screenshot/Telegram yang belum diterapkan kepada mentor. Catat feedback/penerimaan, bukan menganggap demo sukses berarti disetujui.
- Evidence privat untuk artikel; buat ringkasan sanitasi sesuai izin. Jangan menetapkan dua judul artikel tanpa diskusi.
- Selesai bila deliverable dan keterbatasan diterima, bukti tes tersimpan dan kandidat v1.0.0 memenuhi VERSIONS.
- Bukti penerimaan: belum ada; menunggu T14, tidak ditandai selesai.
- Persiapan 2026-12-03, source `5d789ec`: regression lokal, Pint/PHPStan/build lulus sebagaimana bukti T05; README dan `docs/PILOT-HANDOFF.md` memuat operasi, dataset, backup/rehearsal, stop/restart, batas runner dan checklist M3.
- O-03 (operator/review/PDF), O-06 (artikel/publikasi/retensi/backup) dan penerimaan mentor belum ditutup. Tidak ada rehearsal backup/restore database pengguna, demo browser baru, penerimaan akhir atau rilis yang diklaim. T14 belum selesai; T15 tetap BLOCKED.

## Backlog opsional, bukan janji Jumat

- B01 | TODO | AI teks: izin provider/data/biaya, skema output, redaksi, prompt-injection isolation, fallback, evaluasi baseline vs AI. Depends: T11 + O-04.
- B02 | TODO | Screenshot & Telegram: penerima, kebijakan bukti, sanitasi dan persetujuan; browser runtime hanya jika perlu. Depends: O-04.
- B03 | IN_PROGRESS | Availability checker: diagnosis koneksi versus down, konfirmasi ulang bounded, threshold/notification; reuse data HTTP tanpa mencampur insiden keamanan. Depends: T11.
  - Tanggal/waktu + zona: 2026-12-06 08:45 WIB (+07:00)
  - Status sebelumnya -> sekarang: TODO -> IN_PROGRESS (implementasi, tes otomatis, backup & rehearsal migrasi, dan demo terisolasi selesai; menunggu verifikasi browser mandiri oleh Dicky sebelum ditandai DONE).
  - Branch / commit sumber yang diuji: `feature/beranda-dan-crawler` di atas `4846516` (worktree sebelum commit B03/B04).
  - File yang berubah: `database/migrations/2026_12_06_000005_create_availability_checks_table.php`, `app/Models/AvailabilityCheck.php`, `app/Models/Target.php`, `app/Health/AvailabilityClassifier.php`, `app/Health/AvailabilityCheckDispatcher.php`, `app/Health/AvailabilityCheckRunner.php`, `app/Jobs/RunAvailabilityCheck.php`, `app/Http/Controllers/TargetHealthCheckController.php`, `app/Http/Controllers/TargetController.php`, `routes/web.php`, `resources/views/targets/show.blade.php`, `tests/Unit/Health/HealthClassifiersTest.php`, `tests/Feature/AvailabilityAndCertificateWorkflowTest.php`, `docs/B03-B04-EVALUATION.md`.
  - Perintah tes/build + exit code:
    - RED awal: `php artisan test tests/Unit/Health/HealthClassifiersTest.php tests/Feature/CertificateTlsProbeIntegrationTest.php tests/Feature/AvailabilityAndCertificateWorkflowTest.php` exit `1` (`0/7` lulus).
    - GREEN fokus: `php artisan test tests/Unit/Health/HealthClassifiersTest.php tests/Feature/CertificateTlsProbeIntegrationTest.php tests/Feature/AvailabilityAndCertificateWorkflowTest.php` exit `0` (**8/8 lulus, 170 assertion, `4,475 ms`**).
    - Suite penuh: `php artisan test --compact` exit `0` (**496/496 lulus, 2.139 assertion, `111,38 s`**).
    - Kualitas & build: `php vendor/bin/pint --test` exit `0`; `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress` exit `0` (`0 errors`); `npm run build` exit `0` (`709 ms`, peringatan opsional `fontaine`).
  - Browser/CLI yang benar-benar dijalankan + hasil: Server & queue worker demo terisolasi aktif di `http://127.0.0.1:8041` (`storage/app/private/b03-b04-demo/demo-b03-b04.sqlite`, 5 target sintetis, 0 sesi aktif, 0 probe publik live). Sesuai arahan Dicky ("kalau ada tes browser biar saya saja yang tes, kamu yang menunjukan stepnya"), uji browser diserahkan kepada Dicky sebelum status dinaikkan ke `DONE`.
  - Path bukti privat / ringkasan tersanitasi: backup pra-migrasi `storage/app/private/pilot-public-db/pilot-public-backup-20261206-pre-b03-b04-mig.sqlite` & `demo-backup-20261206-pre-b03-b04-mig.sqlite`; rehearsal migrasi pada salinan sementara exit `0` (`PRAGMA database_list` menunjuk salinan, `integrity_check=ok`, `fk=0`, 11 target/11 scan utuh, lalu salinan sementara dihapus); kedua DB riil 100% tidak berubah (`pilot-public.sqlite` SHA256 `C6F814C3...4368FFD1`, `database.sqlite` SHA256 `0FE53453...3211D9`). Ringkasan evaluasi artikel: `docs/B03-B04-EVALUATION.md`.
  - Blocker / skipped / alasan: Uji browser manual oleh Dicky belum selesai dikonfirmasi; migrasi ke database riil (`database.sqlite` / `pilot-public.sqlite`) ditahan menunggu izin terpisah; tidak ada probe publik live; `T05-publik` tetap `BLOCKED`; `T14`/`T15` tidak diubah.
  - Langkah berikutnya: Dicky memverifikasi UI B03/B04 pada `http://127.0.0.1:8041`, mengonfirmasi kelayakan status `DONE`, dan memberi izin terpisah bila ingin menerapkan 2 migrasi additive ke database riil.
  - **Pembaruan Scan Terpadu & migrasi additive `pilot-public.sqlite` (2026-12-07 01:20 WIB, `feature/beranda-dan-crawler` pasca-`89441f9`)**:
    - Integrasi: migrasi additive `2026_12_07_000001_link_unified_health_checks_to_scans.php` (menambah `scan_id`, `unified_run_id`, `reused_from_scan` dan membangun ulang 2 partial unique index `WHERE status IN ('queued', 'running')`), `PublicScanDispatcher` menyatukan **"Scan halaman ini"** (judol + B03 untuk URL exact + B04 sekali untuk hostname) dan **"Scan semua halaman terdaftar"** (judol + B03 per halaman, B04 hanya sekali per hostname), `AvailabilityCheckRunner::completeFromScan()` memakai ulang bukti HTTP percobaan #1 scan (0 GET tambahan saat HTTP 200..599; maks 1 konfirmasi berbatas saat gagal transport, tidak pernah retry penolakan SSRF/kebijakan `request_denied_or_failed`, tetap dalam budget `max_requests=2`), `CertificateCheckRunner` mematuhi cooldown lintas job, dan `scans/show.blade.php` menampilkan 3 label terpisah (**"Indikasi judol/SEO spam"**, **"Ketersediaan akses"**, **"Sertifikat TLS"**) berdasarkan ID tersimpan tanpa backfill riwayat lama dan tanpa vonis tunggal "situs aman".
    - Verifikasi: RED awal `UnifiedPublicScanWorkflowTest` exit `1` (`0/4`); GREEN fokus (`30/30`, `469` assertion, exit `0`); suite penuh `php artisan test --compact` exit `0` (**500/500 lulus, 2.241 assertion, `151,77 s`**); `pint --test` exit `0`; `phpstan` `0 errors` exit `0`; `npm run build` exit `0` (`870 ms`).
    - Preflight, backup baru & migrasi `pilot-public.sqlite` (atas izin eksplisit Dicky): `CONFIG_CACHE=False`, `jobs=0`, `active_sessions=0`, `active_scans=0`; backup baru `storage/app/private/pilot-public-db/pilot-public-backup-20261207-pre-unified-b03-b04-mig.sqlite` terverifikasi (`ic=ok`, `fk=0`, 11 target/11 scan/18 obs); rehearsal pada salinan sementara (`PRAGMA database_list` menunjuk salinan) exit `0` lalu salinan dihapus; penerapan 3 migrasi additive (`2026_12_06_000005`, `000006`, `2026_12_07_000001`, batch 6) ke `pilot-public.sqlite` exit `0` (`ic=ok`, `fk=0`, 30/30 Ran, 11 target/11 scan/18 obs/0 findings/0 jobs/0 B03/0 B04 utuh, kedua partial unique index utuh); database demo `database/database.sqlite` tetap 100% tidak berubah (`SHA256=0FE53453...3211D9`).
    - Browser & proses: `http://127.0.0.1:8036` + queue worker `scans` aktif pada `pilot-public.sqlite` dengan `0` job & `0` sesi aktif (tidak ada scan publik otomatis). Uji klik browser nyata diserahkan kepada Dicky sesuai arahannya; status `B03`/`B04` tetap `IN_PROGRESS` sampai Dicky mengonfirmasi hasil uji riilnya. `T05-publik` tetap `BLOCKED`.
  - **Jadwal Otomatis Harian WIB via UI (2026-12-07 02:42 WIB, `feature/beranda-dan-crawler` pasca-`333daf1`)**:
    - Implementasi: migrasi additive `2026_12_07_000002_create_public_schedule_tables.php` (`public_schedule_settings` singleton CAS + `public_schedule_runs` dengan `UNIQUE(scheduled_date_wib)`), model `PublicScheduleSetting` & `PublicScheduleRun`, gate kontrak privat terpisah `scheduled_daily` pada `PublicPilotGate` (`assertScheduledReady`, `assertReadyForTrigger`, `assertTransportAllowed`) tanpa membypass sesi manual 120 menit, `PublicDailyScheduler` (jendela 15 menit WIB, tanpa catch-up -> `missed`, izin kedaluwarsa -> `skipped`, semua target aktif + semua halaman exact + B04 sekali per hostname, budget terburuk `pages*2` GET + `targets*1` TLS), command `scan:public-daily-tick` terdaftar opt-in di `bootstrap/app.php`, panel UI `/schedule` (`PublicScheduleController` + `resources/views/schedule/index.blade.php`), catatan konsekuensi aktivasi target di `targets/show.blade.php` & `targets/form.blade.php`, dan dokumentasi operasi laptop/server di `docs/SCHEDULED-DAILY-SCAN.md`.
    - Verifikasi: RED `PublicDailyScheduleWorkflowTest` exit `1` (`0/5`); GREEN fokus (`23/23`, `322` assertion, exit `0`); suite penuh `php artisan test --compact` exit `0` (**505/505 lulus, 2.328 assertion, `229,58 s`**); `pint --test` exit `0`; `phpstan` `0 errors` exit `0`; `npm run build` exit `0` (`1,69 s`).
    - Backup & rehearsal migrasi (DB riil tidak diubah): backup baru `storage/app/private/pilot-public-db/pilot-public-backup-20261207-pre-daily-schedule-mig.sqlite` (`ic=ok`, `11` target, `12` scan, `1` B03, `2` B04); rehearsal `2026_12_07_000002` pada salinan sementara (`PRAGMA database_list` menunjuk salinan) exit `0` (`50,18 ms`, `31/31 Ran`, `ic=ok`, `fk=0`), lalu salinan dihapus. Kedua DB riil terbukti 100% tidak berubah (`pilot-public.sqlite` SHA256 `8CA23B4A...635EBC1`, `database.sqlite` SHA256 `0FE53453...3211D9`).
    - Demo & batasan: server demo terisolasi `http://127.0.0.1:8042` aktif memakai `schedule-demo.sqlite` (jadwal default nonaktif, 0 scheduler daemon, 0 probe publik). Tidak ada Windows Scheduled Task, cron server, atau jadwal publik live yang diaktifkan; `T05-publik` tetap `BLOCKED`; migrasi `2026_12_07_000002` ke `pilot-public.sqlite` menunggu izin terpisah dari Dicky.
- B04 | IN_PROGRESS | Certificate checker: hostname/chain/time/expiry, kegagalan verifikasi sebagai observasi, tidak menonaktifkan TLS global. Depends: T11.
  - Tanggal/waktu + zona: 2026-12-06 08:45 WIB (+07:00)
  - Status sebelumnya -> sekarang: TODO -> IN_PROGRESS (implementasi, tes lokal OpenSSL TLS nyata, tes alur kerja, backup & rehearsal migrasi, dan demo terisolasi selesai; menunggu verifikasi browser mandiri oleh Dicky sebelum ditandai DONE).
  - Branch / commit sumber yang diuji: `feature/beranda-dan-crawler` di atas `4846516` (worktree sebelum commit B03/B04).
  - File yang berubah: `database/migrations/2026_12_06_000006_create_certificate_checks_table.php`, `app/Models/CertificateCheck.php`, `app/Models/Target.php`, `app/Network/TlsCertificateInspector.php`, `app/Network/PinnedTlsCertificateInspector.php`, `app/Providers/AppServiceProvider.php`, `app/Health/CertificateClassifier.php`, `app/Health/CertificateCheckDispatcher.php`, `app/Health/CertificateCheckRunner.php`, `app/Jobs/RunCertificateCheck.php`, `app/Http/Controllers/TargetHealthCheckController.php`, `app/Http/Controllers/TargetController.php`, `routes/web.php`, `resources/views/targets/show.blade.php`, `tests/Support/TlsFixture.php`, `tests/Unit/Health/HealthClassifiersTest.php`, `tests/Feature/CertificateTlsProbeIntegrationTest.php`, `tests/Feature/AvailabilityAndCertificateWorkflowTest.php`, `docs/B03-B04-EVALUATION.md`.
  - Perintah tes/build + exit code:
    - Integrasi TLS lokal nyata (`tests/Feature/CertificateTlsProbeIntegrationTest.php`, bagian dari run fokus `16/16` bersama `PinnedTlsTest` lalu `8/8` fokus B03/B04): exit `0` — membuktikan sertifikat valid (>30 hari), `expiring_soon` (<=30 hari), expired (`cert_expired`), hostname mismatch (`hostname_mismatch`), untrusted CA (`untrusted_chain`, OpenSSL verify `7`), dan timeout (`inconclusive`) tanpa mematikan verifikasi TLS atau fallback tidak aman.
    - Suite penuh `php artisan test --compact` exit `0` (**496/496 lulus, 2.139 assertion**), Pint exit `0`, PHPStan `0 errors` exit `0`, `npm run build` exit `0`.
  - Browser/CLI yang benar-benar dijalankan + hasil: Sama dengan B03 — server demo terisolasi `http://127.0.0.1:8041` aktif untuk pengujian browser mandiri Dicky; 0 request ke host publik.
  - Path bukti privat / ringkasan tersanitasi: Sama dengan B03 (`docs/B03-B04-EVALUATION.md`, backup & rehearsal terverifikasi, DB riil tidak tersentuh).
  - Blocker / skipped / alasan: Menunggu konfirmasi uji browser mandiri Dicky untuk menandai `DONE`, serta izin terpisah sebelum migrasi DB riil.
  - Langkah berikutnya: Verifikasi browser oleh Dicky pada `http://127.0.0.1:8041`.
- B05 | TODO | Internal-page crawling/discovery: hanya jika scope baru disetujui; batas host/path/depth/pages, revisi ancaman SSRF dan pengujian. Depends: persetujuan cakupan baru.

## Format bukti dan handoff per sesi

Untuk setiap task yang diubah tambahkan catatan berikut di bawah task itu (jangan isi contoh sebagai hasil):

```text
Tanggal/waktu + zona:
Status sebelumnya -> sekarang:
Branch / commit sumber yang diuji:
File yang berubah:
Perintah tes/build + exit code:
Browser/CLI yang benar-benar dijalankan + hasil:
Path bukti privat / ringkasan tersanitasi:
Blocker / skipped / alasan:
Langkah berikutnya:
```

Simpan artefak runtime di lokasi privat yang diabaikan Git (usulan `storage/app/private/verification/`). Repo hanya menerima ringkasan sanitasi yang diizinkan. Bukti per-task harus menunjuk source revision yang diuji; jangan menyatakan commit hash self-referential sebelum commit ada.

### UI-01 | DONE | Ruang operator Bento
- O-05. Navigasi, ringkasan dan halaman operator. Verifikasi data, akses, build dan browser.
- Source 276dd69, branch codex/bento-ruang-operator, baseline 0a3289b. Tes baru gagal pada tahap merah karena dashboard awal belum memasok ringkasan dan aksi keadaan kosong. Setelah perbaikan kompilasi Blade, tes OperatorSummaryTest lulus 2/2 dengan 7 assertion.
- npm run build, Pint terarah, git diff --check exit 0. Build memberi peringatan opsional fontaine. Chrome headless terautentikasi memuat dashboard, target, form tambah, riwayat, laporan, profil pada viewport 1366 dan 390 px tanpa overflow halaman. Tautan riwayat membuka detail bukti. Bukti lokal di storage/app/private/verification/dashboard-{1366,390}.png. Akun uji sementara dihapus.
- Demo lokal memakai snapshot SQLite terpisah, integrity_check ok, dua migrasi review diterapkan pada salinan. Web 8046, fixture 18989, worker queue scans tersedia, schedule:list kosong. Petunjuk start/stop di README. Pilihan di antara desain kandidat tetap pada pengguna.
- php artisan test --compact pada source 276dd69: percobaan pertama 220/221 (timeout fixture oversize), rerun penuh exit 0 dengan 221/221 tes dan 1.046 assertion. Validasi layar ponsel memakai viewport Chrome, belum perangkat fisik.

### UI-02 | DONE | Status target dan respons kontrol Bento
- Dari UI-01. Uji status pada Ringkasan, inventaris, detail, serta hover, keyboard, dan preferensi gerak di Chrome.
- Source 11bb2cc, codex/bento-ruang-operator. Komponen target-state dipakai di Ringkasan, Target dan detail target. CSS operator memberi respons hover, tekan, fokus serta menghormati prefers-reduced-motion.
- Chrome pada snapshot demo lokal: node storage/app/private/verification/ui02.cjs exit 1 sebelum perubahan (status tidak dibedakan), exit 0 sesudahnya. Memeriksa warna, ikon, teks, lebar 1366/390, detail target, hover, fokus Tab dan reduced motion. Ponsel fisik belum diuji. Akun browser sementara dihapus.
- npm run build exit 0 (peringatan opsional fontaine); php artisan test --compact tests/Feature/OperatorSummaryTest.php tests/Feature/TargetCrudTest.php exit 0 (42 tes, 162 assertion); git diff --check exit 0. Preview dan proses demo memakai konfigurasi UI-01.

### EV-01 | DONE | Batas beranda UI & perbandingan antar-identitas FR-05 (de-scope `index_signals` dari kode/UI)
- Status requirement: Tahap 1 (teks batas beranda) dan Tahap 2 (`response_difference` non-vonis) berada dalam koridor FR-05 PRD. Fitur manual `index_signals` di-de-scope dari kode/UI atas keputusan Dicky; **dua file migrasi yang sudah `Ran` (`2026_12_03_000002_create_index_signals_table.php` dan `2026_12_03_000003_create_index_signal_review_events_table.php`) dipertahankan sebagai riwayat skema**, sehingga kedua tabel kini **inert** (tanpa route, UI, command demo, analisis, atau laporan). Keterbatasan: pada instalasi database baru, kedua tabel historis inert tersebut masih akan dibuat saat `php artisan migrate`.
- Bukti 2026-12-03 +07:00 (WIB), branch `feature/beranda-dan-crawler` di atas `8fa0e0a`:
  - **Tahap 1 (teks batas beranda di UI)**: ditambahkan di `resources/views/dashboard.blade.php`, `resources/views/scans/show.blade.php`, dan catatan `resources/views/reports/pdf.blade.php`; diuji di `OperatorSummaryTest` dan `ScanEvidencePageTest`.
  - **Tahap 2 (`response_difference` FR-05 non-vonis)**: ditambahkan `app/Scanning/IdentityComparisonAnalyzer.php` dan ditampilkan di `ScanEvidenceController::show` / `scans/show.blade.php` tanpa mengubah `FindingSynchronizer`, `DeterministicResponseAnalyzer`, `ScanReportQuery`, kategori, maupun fingerprint `findings` atau skema tabel lama. Tes (`tests/Unit/Scanning/IdentityComparisonAnalyzerTest.php`, `tests/Feature/IdentityComparisonTest.php`) membuktikan `/signal-bot` tertandai asimetri/indikasi cloaking dengan fingerprint identik baseline, `/signal-both` simetris tanpa penanda cloaking dan tanpa duplikasi finding, `/variation` (U03) tetap `no_signal` dengan `response_difference` netral, dan observasi `inconclusive` tidak menyimpulkan asimetri.
  - **De-scope selektif `index_signals` (kode/UI saja)**: 18 file non-migrasi khusus `index_signals` dilepas, 7 file modified khusus fitur dikembalikan ke baseline, 5 file campuran dibersihkan bagian `index_signals`-nya; 0 referensi aktif di `app/`, `routes/`, `config/`, `resources/views/`, `tests/`, `route:list`, maupun `artisan list`.
  - **Verifikasi akhir pasca-de-scope**:
    - Tes fokus Tahap 1/2 (`OperatorSummaryTest`, `ScanEvidencePageTest`, `IdentityComparisonAnalyzerTest`, `IdentityComparisonTest`, `FixtureFindingAnalysisTest`, `ReportTest`): exit `0`, **31/31 lulus, 158 assertion**.
    - Suite penuh `php artisan test --compact`: exit `0`, **371/371 tes lulus, 1.391 assertion**, `97,61s` (memakai database testing terisolasi).
    - `php vendor/bin/pint --test`: exit `0` (passed).
    - `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress`: exit `0` (**0 errors**).
    - `npm run build`: exit `0` (built in `583ms`, peringatan opsional `fontaine`).
    - `php artisan scan:public-preflight`: exit `1` sesuai harapan (mode publik tetap `BLOCKED`, offline).
    - `git diff --check`: exit `0`.
  - **Verifikasi read-only database demo (`database/database.sqlite`) sebelum & sesudah perubahan**: tidak ada mutasi/rollback/drop/delete; 5 migrasi batch `9` tetap `Ran` (`2026_12_02_000006`, `000007`, `2026_12_03_000001`, `000002`, `000003`), `integrity_check=["ok"]`, `foreign_key_check=[]`, `index_signals=2`, `index_signal_review_events=0`, `targets=5` (termasuk target demo `id=4` & `id=5` tetap utuh), `scans=7`, `observations=12`, `findings=0`.
  - **Bukti visual Chrome (Tahap 1 & 2, sesi 2026-12-03 pada server uji terisolasi)**: login, `/dashboard` (teks batas beranda, 0 overflow), `/scans/3` (`/signal-bot` badge cloaking + `signal_asymmetry`), `/scans/4` (`/variation` `response_difference` netral tanpa cloaking), 0 console error; duplikasi teks `(response_difference)` pada `scans/show.blade.php` telah diperbaiki dan diverifikasi ulang.
