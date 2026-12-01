# Versions: AI Subdomain Guard

Diperbarui: 2026-12-01. **Belum ada versi aplikasi yang dirilis atau melewati gate rilis.**

## Perbedaan istilah

- Versi dokumen `0.1`: revisi awal spesifikasi, bukan rilis aplikasi.
- Milestone: kumpulan kebutuhan yang direncanakan.
- Kandidat versi: source yang harus diuji dan direview; belum otomatis release.
- Rilis terverifikasi: versi yang melewati gate dan persetujuan, dengan source commit, bukti, tanggal dan batasan tercatat.
- Git commit/push dokumentasi tidak berarti fitur aplikasi tersedia. Tag tidak dibuat hanya untuk membuat checklist tampak selesai.

## Status sekarang

| Area | Bukti / status |
|---|---|
| Source saat snapshot | `0d8cd23` pada `feature/beranda-dan-crawler` ditambah klarifikasi T07 di worktree; baseline `4850d45` dahulu hanya proposal/presentasi |
| Stack | Aplikasi di root repo; manifest mensyaratkan Laravel 13 dan Livewire; PRD mencatat pilihan Livewire Starter Kit dan SQLite. T02 secara historis mencatat Artisan Laravel 13.44.1 |
| Implementasi | Scaffold, model dan migrasi domain, pengelolaan target, transport fixture, serta trigger manual/command dengan database queue tersedia; ini bukan gate M1 atau rilis |
| Status task | T01-T04, gate T05-fixture, T06, dan T07 tercatat DONE; T05-publik BLOCKED, T08-T11 TODO |
| Bukti historis | T02 mencatat build dan 38 tes lulus; T04 mencatat 95 tes dan pemeriksaan browser terbatas; T05 mencatat 104 tes/395 assertion termasuk transport loopback. Angka ini historis, bukan tes baru atau verifikasi source snapshot |
| Batas jaringan | Transport hanya fixture loopback terkonfigurasi; mode publik diblokir. Allowlist, validasi DNS/IP dan pinning TLS publik serta batas laju/konkurensi lintas trigger belum terbukti atau tersedia |
| Pilot publik/AI/PDF | Tidak ada bukti pilot publik; AI dan PDF belum diimplementasikan menurut task terkait |
| Rilis terakhir | Tidak ada |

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
