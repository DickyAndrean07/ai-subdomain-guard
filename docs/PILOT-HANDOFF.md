# Gate pilot T14 dan serah terima T15

Status: **belum diterima dan belum ada pilot publik**. Plan implementasi ada di
[T05-T15-PLAN.md](T05-T15-PLAN.md). Hasil aktual ada di TASKS.md.

## T14 — Data O-02 yang diperlukan

Isi secara privat; nama host nyata dan evidence tidak perlu dimasukkan Git.

| Field | Yang harus diberikan/disepakati |
|---|---|
| Host | Sedikitnya 5 host literal kanonis, satu per baris; tanpa wildcard, URL, port, path atau IP |
| Dasar izin | Referensi dan pihak pemberi izin untuk setiap host; konfirmasi host masih dalam scope |
| Metode/scope | HTTPS port 443, GET / saja, dua identitas tetap (simulasi Googlebot, bukan bot asli) |
| Waktu | Awal/akhir dan zona waktu (WIB); akan dikonversi ke UTC, tidak dijadwalkan diam-diam |
| Laju | Jeda minimal 2 detik sesudah request, concurrency global 1, maksimal 2 request per scan, tanpa retry |
| Redirect | Tidak diikuti; jika perlu follow-up host/path, perlu keputusan scope baru |
| Bukti | Izin menyimpan metadata, judul/cuplik terbatas secara privat, siapa yang boleh meninjau |
| Stop | Error/DNS/TLS/limit/redirect/403/429 menghentikan sisa request target; jangan bypass proteksi |

Konfigurasi shipped tetap `enabled=false`, `transport_verified=false`, approval
kosong. Jangan menyalakan flag sebelum bukti keamanan dan O-02 direview.
`scan:public-preflight` hanya memeriksa gate lokal; tidak melakukan DNS/HTTP.
Lolos preflight bukan izin tambahan atau bukti lima host telah diperiksa.

## Pemisahan dataset dan operasi lokal

- Database lama (termasuk yang kosong `targets`/`scans` tetapi sudah pernah
  dimigrasi atau memiliki `users`) **tidak** dinilai dari jumlah baris.
  `php artisan migrate` dengan `SCANNING_DATASET=public` pada database yang
  belum di-bootstrap secara eksplisit akan ditolak (fail-closed).
- Marker `scan_dataset` dan bukti bootstrap `scan_dataset_bootstrap` tidak dapat
  disisipi ulang, diperbarui, atau dihapus melalui write normal. Mengubah
  `SCANNING_DATASET` saja tidak mengubah identitas database.
- Untuk menyiapkan database SQLite **baru** khusus publik (hanya setelah gate
  T05 dan izin O-02 terpenuhi), siapkan terlebih dahulu **direktori privat**
  khusus operator (di luar `public/`, bukan path jaringan/UNC, bukan symlink,
  dan hanya mengizinkan SID pengguna operator saat ini, `NT AUTHORITY\SYSTEM`,
  serta `BUILTIN\Administrators` — tanpa `BUILTIN\Users`, `Authenticated Users`,
  `Everyone`, atau akun lain), lalu jalankan bootstrap eksplisit **sebelum
  migrasi** pada path file `.sqlite` baru yang belum ada (bukan
  `database/database.sqlite`):
  `php artisan scan:init-public-database <path-baru.sqlite>` (dengan `DB_URL`
  kosong). Lalu set `DB_CONNECTION=sqlite`, `DB_DATABASE=<path tersebut>`,
  `DB_URL=`, `SCANNING_DATASET=public`, dan jalankan `php artisan migrate --no-interaction`.
  `DatasetGuard` memverifikasi kecocokan `scan_dataset`, `scan_dataset_bootstrap`
  (`provenance=explicit_fresh_public`), hash path kanonis file SQLite dari
  `PRAGMA database_list`, serta privasi ACL direktori induk dan file secara
  fail-closed; menyalin file ke path lain, menempatkan di web root, atau
  melonggarkan ACL akan ditolak.
- **Gagal bootstrap tidak menghapus file secara otomatis:** jika terjadi
  kegagalan sesudah file dibuat eksklusif (`fopen('xb')`), proses fail-closed
  dan melaporkan path artefak yang wajib diperiksa manual oleh operator; tidak
  ada `@unlink` otomatis agar file pengganti tidak pernah terhapus diam-diam.
- **Keterbatasan pemeriksaan ACL Windows:** (1) `NT AUTHORITY\SYSTEM` dan
  `BUILTIN\Administrators` tetap diizinkan sebagai standar OS, sehingga akun
  administrator lain pada mesin yang sama tetap dapat mengakses file; (2) ada
  celah TOCTOU bila ACL diubah proses eksternal sesudah verifikasi; (3)
  pemeriksaan bergantung pada `powershell.exe` (`Get-Acl` + `.NET
  SecurityIdentifier`, timeout 5 detik) dan akan fail-closed bila diblokir atau
  gagal; (4) pemeriksaan mencakup file dan direktori induk langsung, bukan audit
  menyeluruh direktori leluhur, mount/junction, VSS/shadow copy, atau ACL
  individual file pendamping `-wal`/`-shm`/`-journal`.
- **Jalur koreksi non-destruktif bila migrasi lama `2026_12_02_000006` sudah
  pernah terlanjur berjalan:**
  1. Jangan diam-diam mengubah marker, mematikan trigger, atau menghapus data.
  2. Jika suatu database lama terlanjur memiliki `scan_dataset.mode=public`
     tanpa bootstrap pra-migrasi, `DatasetGuard` langsung menolak mode publik
     bahkan sebelum migrasi tambahan dijalankan; migrasi additive
     `2026_12_03_000001_create_scan_dataset_bootstrap_table` mencatat
     `provenance=ambiguous_existing` tanpa mengubah `scan_dataset` atau data
     lainnya sehingga database tersebut terkarantina (ditolak untuk `public`
     maupun `fixture`).
  3. Buat backup konsisten dengan SQLite backup API, audit isi tabel
     (`users`, `targets`, `scans`, `observations`, `findings`, `migrations`),
     lalu untuk kebutuhan publik buat file SQLite **baru** lewat
     `scan:init-public-database <path-baru.sqlite>`. Jika database terkarantina
     tersebut sebenarnya database demo/fixture lama, pulihkan pada jalur
     terpisah dari backup pra-migrasi yang sudah diverifikasi lalu jalankan
     migrasi dengan `SCANNING_DATASET=fixture`; simpan arsip backup lama untuk
     jejak audit.
- Backup konsisten dengan SQLite backup API, periksa integrity/FK dan ID/count,
  lalu rehearsal migrasi pada salinan sebelum menerapkan ke database pengguna.
  Migrasi sesi ini hanya dijalankan oleh tes pada database terisolasi.
- Gunakan satu checkout/laptop dan path mutex lokal yang sama untuk setiap
  trigger/dataset. File default storage/app/private/network-request.lock.
  Jangan menghapus/mengganti file lock saat worker aktif; jangan pakai network
  share/NFS atau dua checkout untuk pilot bersamaan.
- Mutex ditahan sepanjang DNS + HTTP. SQLite lease tetap melindungi kepemilikan;
  request attempt unik membuat retry scan lama tertolak. Crash meninggalkan
  attempt stop; recovery harus menghasilkan scan baru dengan izin yang masih aktif.
- Worker/scheduler fixture mengikuti README. Scheduler publik tidak didaftarkan.
  Setelah task selesai, hentikan proses milik sesi dengan Ctrl+C; jangan
  menghentikan proses lain tanpa izin. Laptop sleep memutus jaminan waktu pilot.
- PHPStan/pengujian memakai dependency lock yang ada; tidak ada upgrade runtime.
  Limit memori PHPUnit 512 MiB adalah kapasitas runner regression/PDF gabungan,
  bukan perubahan limit renderer produk.

## Bukti pilot yang harus dicatat setelah O-02

Untuk masing-masing host: referensi izin, window, source commit, versi
PHP/cURL/OpenSSL, dataset dan target/scan ID, trigger, waktu UTC, hostname + IP
tervalidasi, identitas, HTTP/error/redirect/truncation, hasil analisis dan alasan,
review petugas, batasan. Status jaringan dan indikasi konten dipisahkan.
Jika target blocked atau gagal, catat kegagalan tersebut; jangan mengisi hasil
positif atau label aman. Ringkasan akhir memuat jumlah host yang benar-benar
diperiksa dan batas cakupan beranda.

## T15 — Checklist penerimaan akhir

- [ ] T14: lima host berizin memiliki run nyata dan review; semua error dicatat.
- [ ] O-03: operator/mentor menerima alur, transisi review, field/filter PDF,
      serta limit dataset/renderer; catat siapa, kapan, feedback dan tindak lanjut.
- [ ] Regression: auth/CSRF, CRUD/arsip, kedua identitas, network/policy/limits,
      lease/mutex/duplikasi, disable target, worker/scheduler fixture, lifecycle,
      analisis, review conflict, filter WIB dan PDF kosong/boundary.
- [ ] Full suite, Pint, PHPStan, build dan diff/secret check pada source commit
      kandidat; simpan exit code, bukan hanya daftar command.
- [ ] Demo lokal dan PDF nyata dapat dibuka; jumlah layar/PDF cocok.
- [ ] Rehearsal setup dari dependency locks, backup/restore terisolasi, prosedur
      stop/restart dan pemulihan scan terputus telah dipraktikkan.
- [ ] O-06: kriteria artikel, izin publikasi host/evidence, retensi, akses backup
      disepakati. Tidak auto-delete dan tidak mengunggah artefak mentah.
- [ ] AI eksternal, screenshot, Telegram, down/SSL, discovery dan deployment
      masih di luar implementasi ini; batasan dikomunikasikan ke mentor.
- [ ] Serah terima source + dokumentasi + feedback tercatat. M3/v1.0.0 hanya
      setelah penerimaan; push/merge/tag/release tetap butuh izin tersendiri.

## Batas bukti keamanan saat ini

TLS/pinning dapat dibuktikan tanpa host publik melalui CA sementara, SNI .test,
dan socket loopback IPv4/IPv6. Uji policy/resolver memakai jawaban sintetis.
GUARD_TEST_NETWORK menutup resolver/transport publik, Laravel menolak stray HTTP.
Ini bukan firewall atau sandbox seluruh proses: raw socket, ekstensi lain, atau
subprocess non-PHP tidak dibatasi oleh guard aplikasi. Akun sesi Windows bukan
administrator dan WSL/container terisolasi belum tersedia. Gate isolasi OS tetap
terbuka; tidak ada klaim seluruh suite mustahil mengirim paket publik.

Fallback: pertahankan transport_verified=false. Sebelum pilot, ulangi seluruh
suite di lingkungan dengan egress diblokir OS (loopback diizinkan), sertakan
subprocess, verifikasi aturan/canary tanpa koneksi ke host publik, lalu review
bukti. Jangan mematikan TLS, memakai proxy, fallback HTTP, memasang runtime global
atau mengubah firewall/PATH tanpa persetujuan yang sesuai.
