# Plan T05, T14, T15 — 2 Desember 2026 (WIB)

Baseline: `feature/beranda-dan-crawler@0a3289b`; worktree terpisah,
branch `codex/unblock-t05-public-policy`. Tidak membawa branch UI.
Dokumen ini rencana/kontrak; hasil aktual dicatat terpisah di TASKS.

Eksekusi lokal berlangsung sampai 3 Desember 2026 WIB; source implementasi
`5d789ec`. Gate isolasi egress OS tetap BLOCKED. Rincian hasil dan kegagalan
aktual ada pada bagian T05-publik di TASKS.md.

## Gap aktual

- FixtureTransport sudah membatasi endpoint loopback, identitas, redirect/proxy,
  header 64 KiB, streaming body 2 MiB dan timeout 5/15 detik.
  Location sudah menyimpan tujuan tanpa userinfo/query/fragment; panjang dan
  encoded control belum dibatasi.
- Tidak ada resolver/policy IP, allowlist literal, transport HTTPS pinned,
  konfigurasi izin pilot, atau pemicu publik. FixtureFetcher dan recorder
  sengaja menolak mode publik.
- ReservationGate memakai SQLite write guard dan token, global slot/per-host
  serta cooldown per host. Lease dapat kedaluwarsa saat proses terhenti setelah
  otorisasi. Cooldown global antar-host belum ada.
- Scan configuration menyimpan mode fixture, tetapi database belum memiliki
  identitas dataset permanen. Laporan memakai database yang sedang terhubung.
- Tes menjalankan HTTP loopback dan subprocess PHP; TestCase melindungi database
  in-memory, belum menutup seluruh egress proses. HTTP fake saja tidak cukup.
- PHPStan penuh mempunyai temuan legacy model/controller; gate pengguna
  mensyaratkan perbaikan nyata, bukan baseline ignore baru.

## Urutan eksekusi dan file

1. Tulis tes RED kebijakan host/IP/DNS, grant, transport dan mutex.
   File: tests/Unit/Network, tests/Feature/Public*, tests/Transport,
   tests/Support. Semua host sintetis; DNS memakai resolver double.
2. Kebijakan di app/Network: host ASCII kanonis exact allowlist (tanpa wildcard,
   suffix match, IP, scheme, port, path, userinfo); semua A/AAAA ditolak bila
   satu saja khusus/internal/metadata. CNAME bounded; kegagalan/empty DNS
   fail-closed; tidak menggunakan gethostbyname fallback.
3. HTTPS pinned di app/Network: URL tetap hostname/root/443, CURLOPT_RESOLVE
   memilih satu IP tervalidasi, Host/SNI asli, TLS peer dan hostname wajib,
   proxy off, fresh connection, redirect off, retry nol, cookies tidak dibawa,
   HTTP GET saja. Verifikasi primary IP; simpan error generik tanpa raw error.
   Batas body 2 MiB saat callback, header 64 KiB, connect 5s, total 15s.
4. Gate bersama di app/Scanning/Reservation: mutex OS lokal ditahan sepanjang
   request sehingga lease stale tidak dapat melewati proses lain; cooldown
   global persisted saat pelepasan. SQLite token tetap dipakai. Fail-closed
   saat lock/state tidak tersedia. Berlaku untuk fixture/manual/scheduler
   maupun fondasi transport publik; satu laptop, bukan lock lintas mesin.
5. Gate izin/dataset di config/public-network.php, config/scanning.php,
   app/Scanning dan migration additive: default publik off dan grant kosong.
   Dataset database immutable fixture/public; tidak relabel data lama.
   Public grant mencatat 5+ host unik, approval reference, GET / HTTPS:443,
   waktu UTC awal/akhir, delay >=2s, concurrency=1, max 2 request/scan,
   redirect=false, izin evidence privat. Pemeriksaan ulang sebelum request.
   Command preflight hanya membaca konfigurasi/database, tanpa DNS/HTTP.
6. Isolasi tes: Laravel stray-request guard; public resolver/transport ditutup
   saat testing; loopback TLS hanya endpoint terdaftar dan CA sementara.
   Tambahkan audit jalur jaringan dan runner isolasi jika dukungan OS tersedia.
   Bedakan isolasi aplikasi dari isolasi sistem; jangan mengklaim OS sandbox
   jika tidak terbukti. Kekurangan isolasi tetap blocker gate T05.
7. php artisan test (termasuk worker/scheduler/SQLite process), Pint penuh,
   PHPStan penuh, diff/secret review. Perbaikan generic/return type legacy
   dibatasi pada yang diperlukan agar PHPStan lulus; tanpa ignore blanket.
8. T14/T15: docs/PILOT-HANDOFF.md dan README, format izin, checklist regresi,
   backup/restore rehearsal, operasi/stop, batas bukti, acceptance. Commit
   source setelah pengujian; commit dokumentasi bukti menunjuk source tersebut.
   Tidak push/merge/tag/release.

## Matriks pembuktian

- Unit/fake: host confusion, wildcard/suffix, integer/hex IP, IPv4 mapped IPv6,
  loopback/private/link-local/multicast/unspecified/reserved/documentation,
  metadata, zone ID, mixed DNS, empty/error/CNAME loop/rebinding, grant belum
  ada/kedaluwarsa/target nonaktif/dataset mismatch; nol transport pada penolakan.
- Transport double: opsi pin IPv4/IPv6, port root HTTPS, TLS penuh, no redirects,
  proxy bypass, fixed UA, body/header exact boundary dan timeout.
- Loopback nyata: CA/cert ephemeral dengan SAN hostname .test; TLS sukses
  dengan pin loopback, Host/SNI teramati, unknown CA/wrong hostname/expired cert
  gagal tanpa downgrade; redirect listener menerima nol request; IPv4/IPv6.
  Harness test terpisah tidak menambah allow-private flag pada policy publik.
- Koordinasi: dua proses, host berbeda, cooldown setelah response, lock failure,
  stale worker, error/429/redirect berhenti; fixture regresi tetap lulus.
- Isolasi: tes adversarial public path gagal sebelum DNS/socket; subprocess
  mewarisi mode tes. Jika OS sandbox tersedia, seluruh suite di dalamnya dan
  canary IP dokumentasi ditolak tanpa outbound packet. Tidak probe host publik.

## Fallback dan keputusan tertunda

- curl/IPv6/CA/pinning tidak tersedia atau TLS test gagal: publik tetap off,
  tampilkan error aman, simpan bukti runtime. Tidak withoutVerifying, fallback
  HTTP, proxy, substitusi SNI, upgrade global atau dependency mayor diam-diam.
- OS sandbox tidak tersedia: lakukan seluruh uji loopback/guard aplikasi yang
  aman; dokumentasikan kekurangan bukti isolasi OS dan pertahankan gate publik.
- O-02: pengguna memberi 5 host literal, otorisasi pemilik, scope/metode,
  jendela waktu beserta zona, laju, redirect off, izin bukti. Belum ada izin.
- O-03: penerimaan operator, state review dan isi/limit PDF oleh pengguna/mentor;
  implementasi saat ini bukan bukti penerimaan.
- O-06: kriteria artikel, domain/artefak yang boleh dipublikasikan, retensi,
  akses dan lokasi backup. Tidak auto-delete, mengirim evidence atau publikasi.
- T14 tetap BLOCKED sampai 5 host berizin benar-benar punya run/review.
  T15 tetap BLOCKED sampai T14 dan penerimaan akhir. Tidak merekayasa hasil.
