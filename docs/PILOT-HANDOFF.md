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

- Database lama ditandai fixture oleh migrasi additive. Marker tidak dapat
  diperbarui/dihapus melalui write normal. Mengubah SCANNING_DATASET saja tidak
  mengubah identitas database.
- Siapkan database SQLite **baru** untuk publik dengan SCANNING_DATASET=public,
  DB_DATABASE eksplisit, DB_URL kosong. Jangan memakai database demo fixture
  atau menyalin findings/observations fixture sebagai evidence publik.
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
