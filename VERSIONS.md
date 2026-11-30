# Versions: AI Subdomain Guard

Diperbarui: 2026-11-30. **Belum ada versi aplikasi yang dirilis atau diverifikasi.**

## Perbedaan istilah

- Versi dokumen `0.1`: revisi awal spesifikasi, bukan rilis aplikasi.
- Milestone: kumpulan kebutuhan yang direncanakan.
- Kandidat versi: source yang harus diuji dan direview; belum otomatis release.
- Rilis terverifikasi: versi yang melewati gate dan persetujuan, dengan source commit, bukti, tanggal dan batasan tercatat.
- Git commit/push dokumentasi tidak berarti fitur aplikasi tersedia. Tag tidak dibuat hanya untuk membuat checklist tampak selesai.

## Status sekarang

| Area | Bukti / status |
|---|---|
| Baseline repo | `4850d45`, dokumen proposal/presentasi; belum aplikasi Laravel |
| Konteks baru | PRD.md, TASKS.md, VERSIONS.md, AGENTS.md disusun sebagai baseline dokumentasi |
| Laptop | Agent laptop melaporkan PHP 8.6.0, Composer 2.11.2, Laravel Installer 5.33.0; agent implementasi wajib memeriksa ulang di proyek |
| Framework aplikasi | Laravel 13 diminta mentor, belum dibuktikan melalui composer/artisan di repo |
| Starter kit/database/lokasi | Usulan Blade/SQLite; belum dipilih secara eksplisit |
| Tes aplikasi/build/browser | Belum dijalankan karena repo belum berisi aplikasi |
| Pilot publik/AI/PDF | Belum dilaksanakan |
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

### Unreleased: dokumentasi

- Added: PRD lengkap yang memisahkan arahan mentor, usulan engineering, pilot berizin, dan batas pengujian.
- Added: task tracker berdependensi dengan acceptance criteria dan kolom bukti.
- Added: panduan agent dan roadmap versi yang tidak mengklaim implementasi.
- Tidak ada source aplikasi, dependency install, migration, crawl, atau perubahan deployment dalam perubahan dokumentasi ini.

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
