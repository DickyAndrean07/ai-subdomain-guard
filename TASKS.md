# Task tracker: AI Subdomain Guard

Diperbarui: 2026-11-30 | Baseline source: `4850d45` (dokumen proposal saja).

Baca [PRD.md](PRD.md) dan [AGENTS.md](AGENTS.md). Rencana versi ada di [VERSIONS.md](VERSIONS.md). Ini tracker hidup, bukan daftar fitur yang telah dibuat.

## Status dan tata cara

- `TODO`: belum dikerjakan; `IN_PROGRESS`: satu task aktif; `BLOCKED`: ada blocker spesifik; `REVIEW`: implementasi tersedia tetapi belum lolos bukti/review; `DONE`: semua acceptance criteria task terbukti.
- Semua task implementasi di bawah **TODO**. Runtime laptop yang dilaporkan bekerja bukan bukti scaffold/test aplikasi.
- Isi status, tanggal, branch/commit, bukti perintah dan hasil aktual pada setiap task. Tidak boleh mencentang selesai dari rencana atau file kode saja.
- Jangan mengubah scope/acceptance criteria untuk menyembunyikan kegagalan. Tulis blocker dan dampaknya. Satu task boleh dipecah menjadi subtask ber-ID konsisten.
- Kerja tim Dicky + Bagus tanpa pembagian modul individual yang dikunci. Simpan kontribusi nyata dan hasil uji, bukan klaim peran untuk artikel.

## Snapshot

- Dokumen kebutuhan dan tracker disiapkan; belum ada versi aplikasi dirilis.
- Berikutnya: **T01**, setelah itu konfirmasi O-01 pada PRD sebelum T02.
- Checkpoint mentor: Jumat 4 Desember 2026, CRUD + crawler runnable.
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

### T06 | TODO | Fetcher dua identitas dan penyimpanan bukti
- Depends: T03, T05. Requirement: FR-04, FR-06, U02-U08.
- Satu URL beranda, dua User-Agent tercatat, konfigurasi sebanding, state cookie terpisah.
- Simpan respons dan kegagalan dengan status/URL/time/error/truncation; evidence escaped dan privat. Simpan selected text/metadata, bukan dump cookie/secret.
- Selesai bila request fixture nyata (server terpisah) dan fake HTTP unit/feature tests membuktikan dua observasi tersimpan; kegagalan satu identitas tetap menyimpan hasil lainnya.
- Bukti: belum ada.

### T07 | TODO | Orkestrasi, manual trigger, dan idempotensi
- Depends: T04, T06. Requirement: FR-03, U09.
- Implementasikan service/job yang dipakai command dan tombol; state lifecycle, lock per target lintas trigger, failure cleanup dan batas durasi.
- Jika queue dipilih, dokumentasikan worker; retry tidak menggandakan occurrence dan nonaktifkan target dihormati tepat sebelum fetch.
- Selesai bila browser memicu scan fixture, job nyata diproses, double-click/overlap ditolak aman, tidak ada scan stuck tanpa status error.
- Bukti: belum ada.

### T08 | TODO | Analisis respons dan deduplikasi temuan
- Depends: T06, T07. Requirement: FR-05, FR-06, U02-U06.
- Definisikan rule dan alasan, versioning rule, normalisasi yang tidak membuang bukti; cek setiap respons selain diff.
- Fixture punya label harapan; uji false positive berita edukasi dan true signal kedua identitas sama. Tampilkan inconclusive saat bukti tidak cukup.
- Hubungkan kemunculan baru ke finding yang relevan dengan fingerprint stabil; tidak auto-resolve dari satu hasil tanpa sinyal.
- Selesai bila hasil rule sesuai skenario yang terdokumentasi dan tidak ada klaim akurasi dunia nyata dari fixture.
- Bukti: belum ada.

### T09 | TODO | Riwayat dan detail bukti di browser
- Depends: T07, T08. Requirement: FR-06, U11-U12.
- Tampilkan riwayat, status job vs penilaian konten secara terpisah, bukti kedua klien, alasan flag/error/truncation.
- Empty/loading/error, akses keyboard, auth, HTML escaping; tidak ada iframe/asset remote. Tidak ada tombol fitur yang belum berjalan.
- Selesai bila alur tambah target fixture → scan → detail hasil benar-benar diklik dan tidak ada console error terkait implementasi.
- Bukti: belum ada.

### T10 | TODO | Scheduler lokal
- Depends: T07, T09. Requirement: FR-07, U09-U10.
- Command schedule memanggil orchestrator yang sama. Jadwal publik off secara default; fixture memakai interval demo eksplisit. UTC untuk bukti, WIB untuk jadwal/tampilan.
- Jalankan scheduler nyata dan worker jika perlu; tes overlap manual, stop/restart, target inactive.
- Selesai bila minimal satu scheduled scan fixture selesai dan ada timestamp/log; jelaskan proses berhenti saat laptop/proses mati. Jadwal publik belum aktif.
- Bukti: belum ada.

### T11 | TODO | Gate demo M1
- Depends: T04, T05, T06, T07, T08, T09, T10. Requirement: semua U01-U12.
- Review diff/secrets, jalankan semua tes relevan, build bila ada, dan smoke browser nyata. Jangan menjalankan test destruktif pada database demo pengguna.
- Lengkapi README menjalankan aplikasi, fixture, worker, scheduler, stop proses; jelaskan limit dan status AI. README bukan dibuat dari asumsi command.
- Demo CRUD + hasil scan tersimpan + jadwal fixture; jika pilot publik belum siap, demo disebut simulasi, bukan lima situs dinas telah diuji.
- Selesai bila bukti bernama tersedia, kegagalan/skipped diungkap, M1 diterima untuk kandidat versi. Update VERSIONS tanpa membuat tag/release remote sebelum izin.
- Bukti: belum ada.

## M2: operasional dan pilot (kandidat v0.2.0)

### T12 | TODO | Review petugas berjejak
- Depends: T11. Requirement: FR-06.
- Implementasikan transisi needs_review/confirmed/dismissed/resolved, note wajib, actor/time dan re-open.
- Uji autorisasi, perubahan bersamaan, audit tidak hilang, tidak auto-resolve karena scan gagal/tanpa sinyal.
- Selesai bila browser dan tes menunjukkan histori keputusan yang benar.
- Bukti: belum ada.

### T13 | TODO | Filter, ringkasan dan PDF
- Depends: T12. Requirement: FR-08.
- Sepakati field laporan; pilih library yang kompatibel dan disetujui. Satu query/filter source untuk layar dan PDF, tidak fetch asset remote.
- Uji tanggal WIB/UTC, target, category/status, kosong, occurrence vs temuan baru; buka PDF hasil nyata dan bandingkan jumlah dengan data.
- Selesai bila semua filter konsisten dan file PDF dapat dibaca/cetak; tidak menulis hasil yang tidak tercatat.
- Bukti: belum ada.

### T14 | TODO | Pilot sedikitnya lima host publik berizin
- Depends: T11; O-02 harus ditutup. Requirement: PRD 3, 7, 9.
- Sebelum request: catat daftar host literal, izin/metode/jam/laju/bukti, konfigurasi SSRF, redirect policy. Persetujuan konsep bukan izin semua host.
- Jalankan bounded check sesuai izin; hentikan saat block/rate-limit/di luar scope. Tidak mengikuti link judi.
- Pisahkan dataset pilot dari fixture. Laporkan tiap hasil/kegagalan tanpa klaim 'bersih'; jangan mengarang temuan positif jika tidak ditemukan.
- Selesai bila lima host yang disepakati punya bukti run dan review terbatas; jika kurang atau blocked, tulis apa adanya.
- Bukti: belum ada; menunggu scope pilot.

### T15 | TODO | Gate akhir dan serah terima
- Depends: T12, T13, T14. Requirement: PRD 3, 9, O-06.
- Ulangi regression, demo, PDF; README setup reproducible di laptop, backup/prosedur dan batasan, dependency locks.
- Jelaskan scope AI/screenshot/Telegram yang belum diterapkan kepada mentor. Catat feedback/penerimaan, bukan menganggap demo sukses berarti disetujui.
- Evidence privat untuk artikel; buat ringkasan sanitasi sesuai izin. Jangan menetapkan dua judul artikel tanpa diskusi.
- Selesai bila deliverable dan keterbatasan diterima, bukti tes tersimpan dan kandidat v1.0.0 memenuhi VERSIONS.
- Bukti: belum ada.

## Backlog opsional, bukan janji Jumat

- B01 | TODO | AI teks: izin provider/data/biaya, skema output, redaksi, prompt-injection isolation, fallback, evaluasi baseline vs AI. Depends: T11 + O-04.
- B02 | TODO | Screenshot & Telegram: penerima, kebijakan bukti, sanitasi dan persetujuan; browser runtime hanya jika perlu. Depends: O-04.
- B03 | TODO | Availability checker: diagnosis koneksi versus down, konfirmasi ulang bounded, threshold/notification; reuse data HTTP tanpa mencampur insiden keamanan. Depends: T11.
- B04 | TODO | Certificate checker: hostname/chain/time/expiry, kegagalan verifikasi sebagai observasi, tidak menonaktifkan TLS global. Depends: T11.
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
