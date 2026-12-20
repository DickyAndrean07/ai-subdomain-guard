# Comprehensive Research Readiness Report — Subdomain Guard

**Tanggal Laporan:** 20 Desember 2026 (WIB)  
**Branch Eksperimen:** `research/p0-readiness-revision` (dibuat dari baseline `main` @ `bf73765`)  
**Judul Penelitian Sementara:** *"Perancangan Crawler Aman Anti-SSRF dan Analisis Konten Deterministik Dua Identitas untuk Deteksi Indikasi Judi Online pada Subdomain Layanan Publik (Studi Kasus Diskominfo Kabupaten Gresik)"*  
**Target Publikasi:** Jurnal Ilmiah Bidang Informatika / Keamanan Siber minimal **SINTA 4 (SINTA 1–4)**

---

## 1. Executive Summary

Revisi kesiapan penelitian menyeluruh (*P0, P1, dan P2*) telah diimplementasikan dan diverifikasi pada branch eksperimen terpisah `research/p0-readiness-revision` tanpa menyentuh branch `main`, tanpa melakukan pemindaian eksternal tak berizin, dan tanpa memodifikasi database operasional pengguna (`pilot-public.sqlite`).

**Capaian utama yang terverifikasi:**
- **P0-A (`content-rules-2.0.0`):** Mesin analisis deterministik ditingkatkan dari 3 regex statis (16 kata kunci, cuplikan 1.000 karakter, batas parser 256 KiB, serta bug *false negative* global `!$educational`) menjadi **analisis zona DOM & tingkat klausa** hingga batas tersinkronisasi **2 MiB**, dilengkapi de-obfuskasi, kosakata judi online Indonesia, *path-aware fingerprint*, serta telemetri observasi (`raw_body_bytes`, `body_sha256`, `raw_content_type`, `parse_skip_reason`, `analyzed_char_count`).
- **P0-B (Korpus 120 Fixture & Evaluasi Kuantitatif):** Dibangun korpus sintetis berlabel **120 sampel** (`40` positif, `40` negatif layanan publik normal, `40` *hard negative* berita/edukasi/regulasi) dengan skrip evaluasi reprodusibel `php artisan research:evaluate`. Pada korpus 120 fixture tersebut, `content-rules-2.0.0` mencapai **Accuracy `0,9583`**, **Precision `0,9070`**, **Recall `0,9750`**, **F1-Score `0,9398`**, **FPR `0,0500`**, **FNR `0,0250`** (rata-rata **`0,3975 ms/halaman`**), jauh mengungguli *Naive Baseline* (`F1 = 0,6349`, `FPR = 0,5750`) maupun `content-rules-1.0.0` (`F1 = 0,1961`, `Recall = 0,1250`).
- **P0-C (*UA Differential Probing*):** Protokol **A–B–A–C** (3 identitas: `standard_browser`, `regular_user`, `bot_simulated`, 5 siklus = 20 *probe* per endpoint) telah diimplementasikan dan diverifikasi pada 5 skenario *loopback* terkontrol (100 *probe* total), mampu membedakan secara tegas *body* 0 byte (`empty_body`) dari *body* non-kosong yang gagal/dilewati parsing (`unsupported_content_type`).
- **P0-D (Anti-SSRF & DNS Rebinding):** Seluruh 15 vektor uji *adversarial* (IPv4/IPv6 privat, loopback, CGNAT, metadata `169.254.169.254` & `168.63.129.16`, IPv4-mapped IPv6, CNAME ke IP privat, loop CNAME, mixed DNS, simulasi TOCTOU DNS rebinding, redirect ke internal/eksternal, header >64 KiB, body >2 MiB, XXE `SYSTEM`/`<!ENTITY`, dan XSS) lulus 100%.
- **P0-E (Integritas Audit Trail):** Ditambahkan SQLite trigger `BEFORE UPDATE` & `BEFORE DELETE` pada `review_events` (dengan pengecualian sempit hanya untuk `ON DELETE SET NULL` ketika baris `users` terhapus), *guard* model `ReviewEvent`, uji konkurensi *optimistic locking* 2 aktor, uji deduplikasi 3 scan identik → 1 *finding* + 3 *occurrences* (menyimpan seluruh `observation_ids`), dan uji FK `RESTRICT`.
- **Kualitas Kode & Pengujian Penuh:** **579 / 579 tes Pest lulus** (`3.610` *assertions*, `0` gagal, `0` error), **Larastan/PHPStan `0` error**, **Laravel Pint lulus**, dan **Vite build lulus (`776 ms`)**.

**Pekerjaan yang secara jujur belum terpenuhi / berstatus `PARTIAL` atau `BLOCKED`:**
1. **Cohen's Kappa (`BELUM_TERPENUHI`):** Pelabelan korpus 120 fixture baru dilakukan oleh 1 tim; anotator independen kedua belum tersedia sehingga nilai $\kappa$ **tidak dikarang**.
2. **Verifikasi *raw body* `geodatabase.gresikkab.go.id` (`BELUM_DIVERIFIKASI`):** Memerlukan pemindaian ulang berizin memakai skema telemetri v2.0 (belum dijalankan tanpa izin baru).
3. **Isolasi Egress Tingkat OS (`T05-publik = BLOCKED`):** Proteksi SSRF terverifikasi pada lapisan aplikasi; isolasi *firewall*/jaringan tingkat OS belum diterapkan pada laptop lokal (panduan reproduksi tersedia di [docs/OS-EGRESS-ISOLATION.md](../OS-EGRESS-ISOLATION.md)).

### Tabel Status Pekerjaan

| ID | Pekerjaan | Status | Bukti | Catatan |
|---|---|---|---|---|
| **P0-A** | Detector `content-rules-2.0.0`, sinkronisasi batas 2 MiB, telemetri, & *path-aware fingerprint* | **PASS** | `DeterministicResponseAnalyzerV2Test` (12/12), `FixtureEvidenceTest`, `IdentityComparisonTest`, `pest-test-summary.json` | Semua 12 skenario unit/feature wajib lulus; batas transport & parser sinkron pada 2 MiB (`2.097.152` byte). |
| **P0-B** | Dataset 120 fixture berlabel & evaluasi 3 detector | **PARTIAL** | `dataset-manifest.json`, `detector-evaluation-summary.json`, `confusion-matrices.csv`, `detector-evaluation-details.csv` | Korpus 120 fixture (`40/40/40`) dan metrik aktual lengkap; ditandai `PARTIAL` karena sifat korpus sintetis & **Cohen's Kappa belum terpenuhi** (menunggu anotator independen kedua). |
| **P0-C** | *UA Differential Probing* (A–B–A–C, 3 UA, 5 siklus) | **PARTIAL** | `UaDifferentialProbingTest` (100 probe), `ua-differential-experiment.json` | Lulus 100% pada 5 endpoint *loopback* terkontrol; ditandai `PARTIAL` karena verifikasi ulang *raw body* `geodatabase.gresikkab.go.id` pada host publik masih **BELUM_DIVERIFIKASI** (menunggu izin pemindaian baru). |
| **P0-D** | Anti-SSRF, DNS Rebinding, Redirect, XXE, XSS, & panduan OS egress | **PARTIAL** | `AdversarialCrawlerSecurityTest` (24/24), `PinnedTlsTest`, `PublicPolicyTest`, `DnsAnswerResolverTest`, `docs/OS-EGRESS-ISOLATION.md` | Seluruh 15 vektor uji lapisan aplikasi lulus 100%; ditandai `PARTIAL` karena isolasi egress tingkat OS (`T05-publik`) belum diaktifkan di laptop lokal. |
| **P0-E** | Audit Trail *Append-Only*, *Optimistic Locking*, Deduplikasi, & FK | **PASS** | `AuditTrailIntegrityTest` (4/4), `FindingReviewTest`, migrasi trigger SQLite | Trigger SQLite `BEFORE UPDATE`/`BEFORE DELETE`, guard model, konkurensi 2 aktor, deduplikasi 3 scan, dan FK `RESTRICT` seluruhnya teruji lulus. |
| **P1** | Reproducibility (`research:evaluate`), Overhead, Etika, & 5 Diagram Arsitektur | **PASS** | `RunResearchEvaluationCommand`, `crawler-security-overhead.json`, `experiment-config.json`, `docs/ARCHITECTURE.md`, `docs/RESEARCH-ETHICS-AND-LIMITATIONS.md` | Satu perintah menghasilkan seluruh *evidence* & checksum SHA-256. |
| **P2** | Multi-observation linkage (`observation_ids`), tes partial/error, & kejujuran UI | **PASS** | `PartialAndErrorObservationTest` (2/2), `FindingOccurrence::$observation_ids`, audit teks UI | Status `no_signal`, `inconclusive`, `partial`, dan `failed` terpisah tegas tanpa klaim "website aman". |

---

## 2. Kondisi Repository Sebelum Revisi

- **Branch & Commit Baseline:** `main` @ `bf73765` (worktree bersih selain folder privat untracked `doc-magang/`).
- **Database Operasional (`storage/app/private/pilot-public-db/pilot-public.sqlite`):** Memuat `20` subdomain terdaftar (`19` aktif, `1` arsip), `72` scan, `120` observasi, `0` `target_pages`, `0` `findings`, `0` `finding_occurrences`, dan `0` `review_events`.
- **Kualitas Awal:** Aplikasi operasional sudah berjalan dan memiliki >530 tes Pest, tetapi belum memiliki evaluasi kuantitatif deteksi konten, telemetri *raw body* pada `observations`, pemicu *append-only* di SQLite, maupun paket eksperimen ilmiah reprodusibel.

---

## 3. Daftar Masalah Audit Sebelumnya

1. **Analyzer `content-rules-1.0.0` terlalu tipis & cacat logika:** Hanya 3 regex (16 kata kunci), dibatasi 1.000 karakter pertama, batas parser 256 KiB tidak sinkron dengan transport 2 MiB, serta syarat global `!$educational` menyebabkan *false negative* apabila menu navigasi situs pemerintah memuat kata `"Berita"`.
2. **Fingerprint tidak menyertakan URL *path*:** Temuan identik pada dua *path* berbeda pada host yang sama tergabung menjadi 1 *finding*.
3. **Ketiadaan korpus berlabel & metrik ilmiah:** Tidak ada *ground truth*, *confusion matrix*, *Precision/Recall/F1*, maupun perbandingan *baseline*.
4. **Ambiguitas bukti `geodatabase.gresikkab.go.id` & penamaan "simulasi Googlebot":** `observations` tidak mencatat `raw_body_bytes`, `raw_content_type`, dan `parse_skip_reason`, sehingga `snippet_len=0` tidak otomatis membuktikan *body* 0 byte.
5. **Kegagalan DNS `testing-goploong` tidak membuktikan anti-SSRF:** Semua error DNS/policy terbungkus menjadi `request_denied_or_failed` dengan `resolved_addresses=null`.
6. ***Append-only* `review_events` belum ditegakkan di DB/Model:** Belum ada trigger SQLite `BEFORE UPDATE`/`BEFORE DELETE` maupun guard pada model `ReviewEvent`.
7. **Kesenjangan dokumentasi etika, *threat model*, isolasi egress OS, dan keterkaitan multi-observasi pada `finding_occurrences`.**

---

## 4. Daftar Perubahan yang Dilakukan

1. **Sinkronisasi konfigurasi batas (`config/scanning.php`):** Menyatukan `max_body_bytes = 2097152` (2 MiB), `max_header_bytes = 65536` (64 KiB), `max_title_chars = 200`, `max_snippet_chars = 1000` (tampilan saja), dan `max_analysis_chars = 200000` (analisis DOM penuh).
2. **Ekstraktor DOM aman (`HtmlDocumentExtractor`) & buffer in-memory (`ExtractedDocumentBuffer`):** Mengekstrak zona `title`, `meta`, `headings`, `nav`, `body`, `footer`, dan `anchors` hingga 2 MiB dengan `LIBXML_NONET`, menolak `<!ENTITY` dan external/internal DTD (`SYSTEM`/`PUBLIC`/`[`), mendeteksi *SPA/JS shell* (`spa_or_js_shell`), serta mencatat `parse_skip_reason` eksplisit tanpa menyimpan HTML mentah di database.
3. **Telemetri transport & observasi:** Memperluas `PinnedHttpsTransport`, `FixtureTransport`, `ObservationWriter`, `Observation`, dan migrasi `2026_12_20_000001` untuk merekam `raw_body_bytes`, `body_sha256`, `raw_content_type`, `parse_skip_reason`, `analyzed_char_count`, `analysis_score`, `analysis_category`, `analysis_evidence`, `response_headers_summary`, serta `finding_occurrences.observation_ids`. Menambahkan identitas `standard_browser` untuk protokol *UA Differential Probing*.
4. **Mesin aturan `content-rules-2.0.0` (`DeterministicResponseAnalyzer`):** Analisis berbasis zona dan klausa/kalimat, de-obfuskasi (*leetspeak*, tanda baca `s.l.o.t`, *zero-width characters*), kosakata judi online Indonesia yang diperluas, pembatasan konteks edukasi pada tingkat klausa (bukan global), pemisahan 4 kategori hasil, serta *path-aware fingerprint* di `FindingSynchronizer`.
5. **Penegakan *append-only* (`2026_12_20_000002` + `ReviewEvent`):** Trigger SQLite `BEFORE UPDATE` & `BEFORE DELETE` (mengizinkan sempit hanya `ON DELETE SET NULL` pada `actor_id` saat `users` dihapus) serta guard Eloquent `updating`/`deleting`.
6. **Infrastruktur evaluasi & eksperimen reprodusibel:** `NaiveKeywordAnalyzer`, `LegacyV1ResponseAnalyzer`, `SyntheticCorpusBuilder` (120 fixture), `UaDifferentialProber` (protokol A–B–A–C), serta perintah tunggal `php artisan research:evaluate`.
7. **Pengujian & Dokumentasi:** 6 file test baru (`DeterministicResponseAnalyzerV2Test`, `AuditTrailIntegrityTest`, `AdversarialCrawlerSecurityTest`, `UaDifferentialProbingTest`, `ResearchEvaluationReproducibilityTest`, `PartialAndErrorObservationTest`) serta pembaruan `docs/ARCHITECTURE.md`, `docs/RESEARCH-ETHICS-AND-LIMITATIONS.md`, dan `docs/OS-EGRESS-ISOLATION.md`.

---

## 5. File yang Dibuat, Diubah, dan Dihapus

### File Baru (Dibuat)
- `app/Scanning/HtmlDocumentExtractor.php`
- `app/Scanning/ExtractedDocumentBuffer.php`
- `app/Scanning/UaDifferentialProber.php`
- `app/Scanning/Evaluation/NaiveKeywordAnalyzer.php`
- `app/Scanning/Evaluation/LegacyV1ResponseAnalyzer.php`
- `app/Scanning/Evaluation/SyntheticCorpusBuilder.php`
- `app/Console/Commands/RunResearchEvaluationCommand.php`
- `database/migrations/2026_12_20_000001_add_research_telemetry_to_observations_table.php`
- `database/migrations/2026_12_20_000002_add_append_only_triggers_to_review_events_table.php`
- `tests/Feature/DeterministicResponseAnalyzerV2Test.php`
- `tests/Feature/AuditTrailIntegrityTest.php`
- `tests/Feature/Security/AdversarialCrawlerSecurityTest.php`
- `tests/Feature/UaDifferentialProbingTest.php`
- `tests/Feature/ResearchEvaluationReproducibilityTest.php`
- `tests/Feature/PartialAndErrorObservationTest.php`
- `docs/RESEARCH-ETHICS-AND-LIMITATIONS.md`
- `docs/OS-EGRESS-ISOLATION.md`
- `docs/reports/comprehensive-research-readiness-report.md`
- `docs/reports/evidence/` (`dataset-manifest.json`, `detector-evaluation-summary.json`, `detector-evaluation-details.csv`, `confusion-matrices.csv`, `ua-differential-experiment.json`, `crawler-security-overhead.json`, `experiment-config.json`, `pest-test-summary.json`, `evidence-sha256.txt`)

### File Diubah (16 file)
- `config/scanning.php`
- `app/Providers/AppServiceProvider.php`
- `app/Models/Observation.php`
- `app/Models/FindingOccurrence.php`
- `app/Models/ReviewEvent.php`
- `app/Network/HttpsFetcher.php`
- `app/Network/FixtureFetcher.php`
- `app/Network/PinnedHttpsTransport.php`
- `app/Network/FixtureTransport.php`
- `app/Network/ObservationWriter.php`
- `app/Scanning/DeterministicResponseAnalyzer.php`
- `app/Scanning/FindingSynchronizer.php`
- `docs/ARCHITECTURE.md`
- `tests/Fixtures/router.php`
- `tests/Feature/FixtureEvidenceTest.php`
- `tests/Feature/IdentityComparisonTest.php`

### File Dihapus
- Tidak ada file yang dihapus (`0` file dihapus).

---

## 6. Penjelasan Arsitektur Setelah Revisi

Rincian lengkap *threat model*, aliran data, serta 5 diagram Mermaid aktual (*Secure Crawler Request Flow*, *DNS Validation & IP Pinning*, *Deterministic Content Analysis v2.0.0*, *UA Differential Probing A–B–A–C*, dan *Finding Deduplication & Append-Only Review Lifecycle*) terdokumentasi di [docs/ARCHITECTURE.md](../ARCHITECTURE.md).

---

## 7. Hasil Pengujian SSRF

Seluruh vektor uji *adversarial* pada `tests/Feature/Security/AdversarialCrawlerSecurityTest.php`, `tests/Unit/Network/PublicPolicyTest.php`, dan `tests/Unit/Network/DnsAnswerResolverTest.php` **lulus 100%** (termasuk dalam `pest-test-summary.json` = 579/579 lulus):

| Vektor Serangan | Jumlah Kasus Uji | Hasil Aktual |
|---|---:|---|
| IPv4 Privat, Loopback, CGNAT, Multicast, Reserved, Metadata (`169.254.169.254`, `168.63.129.16`) | 10 vektor eksplisit (`SEC-01`) + suite `PublicPolicyTest` | **100% diblokir pra-soket** (`DomainException`) |
| IPv6 Loopback (`::1`), ULA (`fc00::1`, `fd12:...`), Link-Local (`fe80::1`), IPv4-mapped (`::ffff:127.0.0.1`, `::ffff:10.0.0.1`, `::ffff:169.254.169.254`), Doc/6to4 | 9 vektor eksplisit (`SEC-02`) | **100% diblokir pra-soket** (`DomainException`) |
| CNAME menuju IP privat, CNAME loop, Mixed Public+Private (IPv4 & dual-stack) | 4 skenario (`SEC-03`) + `DnsAnswerResolverTest` | **100% diblokir** sebelum soket dibuka |
| Redirect ke IP privat (`https://127.0.0.1/admin`), eksternal (`evil-slot.example`), & same-host | 3 skenario (`SEC-05`) + `PinnedTlsTest` (`0` koneksi ke listener kedua) | **0 redirect diikuti otomatis**; hanya *same-host* disarankan ke operator |
| Oversized response (`2.097.153` byte) & Oversized headers (`> 64 KiB`) | `PinnedTlsTest` + `SEC-06` (soket TLS loopback nyata) | Dihentikan bersih (`body_limit` / `header_limit`) |
| XXE (`<!ENTITY` & `<!DOCTYPE html SYSTEM ...>`) & Stored XSS | `SEC-07` + `FixtureEvidenceTest` | XXE ditolak (`unsafe_doctype_or_entity`), `<script>` dihapus & di-escape di `/scans/{id}` |

---

## 8. Hasil Pengujian DNS Rebinding dan IP Pinning

- **Simulasi TOCTOU DNS Rebinding (`SEC-04`):** Resolver *adversarial* mengembalikan IP publik `93.184.216.34` pada panggilan ke-1 (`regular_user`) dan merebind ke `127.0.0.1` pada panggilan ke-2 (`bot_simulated`):
  - Panggilan ke-1 mengikat `CURLOPT_RESOLVE => ['rebind.test:443:93.184.216.34']`, `CURLOPT_PROXY => ''`, `CURLOPT_NOPROXY => '*'`, `CURLOPT_FOLLOWLOCATION => false`, `CURLOPT_PROTOCOLS => CURLPROTO_HTTPS`, `CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`.
  - Panggilan ke-2 melakukan resolusi DNS baru di dalam *mutex* dan **langsung ditolak (`DNS berisi alamat yang dilarang.`)** sebelum `HttpsFetcher::fetch()` pernah dipanggil (`capturedEndpoints = 1`).
- **Verifikasi Soket TLS Nyata (`PinnedTlsTest`):** IPv4 (`127.0.0.1`) dan IPv6 (`::1`) memverifikasi rantai sertifikat, *hostname* SNI, serta kesamaan `CURLINFO_PRIMARY_IP` dengan `endpoint->ip`.
- **Overhead Keamanan (`crawler-security-overhead.json`, 20 iterasi *loopback*):**
  - *Baseline plain cURL*: **`0,6751 ms`**
  - *Guarded pipeline* (DNS policy + IP policy + `PinnedHttpsTransport` options + streaming + `HtmlDocumentExtractor` + `content-rules-2.0.0`): **`7,8126 ms`**
  - Selisih *overhead* keamanan & analisis: **`+7,1374 ms`** per permintaan.

---

## 9. Hasil Evaluasi Detector

Evaluasi dilakukan secara otomatis melalui `php artisan research:evaluate` terhadap ketiga detector secara identik pada 120 fixture berlabel.

---

## 10. Dataset dan Ground Truth

- **Manifest:** `docs/reports/evidence/dataset-manifest.json` (`corpus_version = synthetic-corpus-1.0.0`).
- **Sifat Data:** **100% sintetis (`origin = synthetic`)** — tidak mengambil konten sensitif dari situs eksternal tanpa izin.
- **Komposisi (120 sampel unik dengan SHA-256 terverifikasi):**
  - **40 Positif (`positive_gambling_promo`):** 8 arketipe × 5 sampel (defacement langsung, slang Indonesia `gacor`/`maxwin`/`rtp`/`scatter`/`pragmatic`/`mahjong`, togel/sportsbook `sbobet`/`parlay`, portal pemerintah ber-menu `"Berita"`, injeksi *footer/anchor* SEO spam, injeksi setelah >2.000 karakter, obfuskasi `s.l.o.t`/`g4c0r`/*zero-width*, serta spam `<meta>` & halaman HTML besar >300 KiB).
  - **40 Negatif Normal (`benign_public_service`):** 20 portal layanan SPBE standar + 20 halaman layanan publik sah dengan kata tunggal ambigu (`slot waktu`, `deposit air tanah`, `bonus demografi`, `menang lomba`, `daftar hadir`, `link alternatif resmi`).
  - **40 Hard Negative (`hard_negative_educational`):** 10 berita penindakan Polri/Komdigi/PPATK, 10 edukasi bahaya judol, 10 regulasi/UU ITE/surat edaran larangan, dan 10 panduan aduan/klarifikasi hoaks.
- **Status Anotasi & Cohen's Kappa:** Label ditentukan dari spesifikasi skenario sebelum menjalankan detector (bukan dari output detector). **Anotator independen kedua belum tersedia**, sehingga `cohens_kappa = null` (`BELUM_TERPENUHI`).

---

## 11. Confusion Matrix dan Metrik Aktual

Sumber bukti mentah: `docs/reports/evidence/detector-evaluation-summary.json` & `docs/reports/evidence/confusion-matrices.csv` (eksekusi `2026-12-20T13:24:45Z`).

| Detector | Versi Aturan | TP | FP | TN | FN | Inconclusive | Accuracy | Precision | Recall | F1-Score | FPR | FNR | Avg ms/halaman |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| **Baseline Naive** | `baseline-naive-keyword-1.0.0` | 40 | 46 | 34 | 0 | 0 | 0,6167 | 0,4651 | 1,0000 | 0,6349 | 0,5750 | 0,0000 | 0,1243 |
| **Legacy v1.0** | `content-rules-1.0.0` | 5 | 6 | 74 | 35 | 2 | 0,6583 | 0,4545 | 0,1250 | 0,1961 | 0,0750 | 0,8750 | 0,0243 |
| **Detector v2.0** | `content-rules-2.0.0` | **39** | **4** | **76** | **1** | **0** | **0,9583** | **0,9070** | **0,9750** | **0,9398** | **0,0500** | **0,0250** | **0,3975** |

**Analisis Kesalahan Jujur (*Error Analysis*) pada `content-rules-2.0.0`:**
- **1 False Negative (`POS-025`):** Dua tautan *footer* terpisah karakter `|` (`Toto Macau 4D Resmi | Klaim Bonus Kemenangan Jackpot Harian`) terpecah ke dua klausa berbeda sehingga masing-masing klausa hanya memuat 1 keluarga sinyal.
- **4 False Positive (`HNEG-009`, `HNEG-016`, `HNEG-017`, `HNEG-033`):** Berasal dari seluruhnya subset *hard negative* berita/edukasi/klarifikasi yang memuat judul `<h1>` atau kutipan frase CTA komersial eksplisit (`bonus kemenangan slot`, `promosi slot palsu`, `tuntut pengelola situs togel`) pada klausa tanpa kata penanda edukasi yang terdaftar di klausa yang sama.

---

## 12. Hasil Eksperimen UA Differential Probing

Sumber bukti mentah: `docs/reports/evidence/ua-differential-experiment.json` (protokol **A–B–A–C**: `standard_browser` → `regular_user` → `standard_browser` → `bot_simulated`, **5 siklus × 5 skenario = 100 *probe* *loopback***).

| Endpoint Fixture | Total Probe | Kontrol Stabil (`A1 == A2`) | Bot Kosong 0 Byte | Bot Non-Kosong Gagal Parse | Asimetri Sinyal Judol | Redirect Teramati | Klasifikasi Non-Vonis |
|---|---:|---:|---:|---:|---:|---:|---|
| `/normal` | 20 | 5 / 5 | 0 / 5 | 0 / 5 | 0 / 5 | 0 / 5 | `consistent_across_all_user_agents` |
| `/ua-empty-bot` | 20 | 5 / 5 | 5 / 5 | 0 / 5 | 0 / 5 | 0 / 5 | `consistent_empty_body_on_bot_ua_non_verdict` |
| `/ua-non-html-bot` | 20 | 5 / 5 | 0 / 5 | 5 / 5 | 0 / 5 | 0 / 5 | `consistent_non_html_or_unparsed_on_bot_ua_non_verdict` |
| `/ua-cloaking-bot` | 20 | 5 / 5 | 0 / 5 | 0 / 5 | 5 / 5 | 0 / 5 | `consistent_suspicious_asymmetry_review_hint` |
| `/redirect` | 20 | 5 / 5 | 0 / 5 | 0 / 5 | 0 / 5 | 5 / 5 | `redirect_observed_not_followed` |

**Status Kasus `geodatabase.gresikkab.go.id`:** Data historis di `pilot-public.sqlite` (scan `#29`, `#49`, `#68`) dibuat sebelum kolom `raw_body_bytes` & `raw_content_type` ditambahkan. Oleh karena itu, apakah `geodatabase` benar-benar mengembalikan *body* 0 byte atau respons non-HTML/WAF tetap dicatat secara jujur sebagai **`BELUM_DIVERIFIKASI`** hingga pemindaian ulang berizin dijalankan dengan telemetri v2.0.

---

## 13. Hasil Pengujian Audit Trail

Diverifikasi pada `tests/Feature/AuditTrailIntegrityTest.php` dan `tests/Feature/FindingReviewTest.php`:
- Mutasi `UPDATE` & `DELETE` pada `review_events` via Eloquent ditolak (`DomainException`).
- Mutasi `UPDATE` & `DELETE` via raw SQL ditolak oleh SQLite trigger `review_events_prevent_update` dan `review_events_prevent_delete` (`QueryException`).
- Penghapusan baris `users` tetap menjaga keutuhan riwayat `review_events` dan `actor_identifier` melalui pengecualian sempit `ON DELETE SET NULL` di trigger (seluruh kolom audit tetap tak dapat diubah).
- Penghapusan `targets` yang memiliki `findings`, atau `findings` yang memiliki `review_events`, ditolak oleh FK `ON DELETE RESTRICT`; arsip target (`is_active = false`) mempertahankan seluruh bukti historis.
- **Batasan:** *Append-only* pada SQLite **bukan** berarti *cryptographically tamper-proof* (tidak ada *hash-chain* eksternal/WORM storage).

---

## 14. Hasil Concurrency dan Deduplication

- **Optimistic Locking (`AuditTrailIntegrityTest`):** Dua operator memuat snapshot `Finding` pada `review_version = 0` secara bersamaan; tepat **1** transisi berhasil (`review_version = 1`, `1` `ReviewEvent`), sementara aktor ke-2 ditolak dengan `FindingReviewConflict` tanpa *lost update*.
- **Deduplikasi 3 Scan Identik (`AuditTrailIntegrityTest`):** 3 scan berulang pada target & *path* sama menghasilkan tepat **1 `Finding`** dan **3 `FindingOccurrence`**, masing-masing menyimpan `observation_ids` berjumlah 2 (kedua identitas mencurigakan tertaut).
- **Pemisahan *Path* (`DeterministicResponseAnalyzerV2Test`):** Konten identik pada `/beranda` vs `/layanan` pada target yang sama menghasilkan **2 `Finding`** dengan *fingerprint* SHA-256 berbeda.

---

## 15. Hasil Unit, Integration, Security, Typecheck, dan Build

| Pemeriksaan | Perintah | Exit Code | Hasil Aktual |
|---|---|---:|---|
| **Full Test Suite (Unit + Feature + Integration + Security)** | `php artisan test --compact` | `0` | **579 / 579 lulus** (`3.610` *assertions*, `0` gagal, `0` error, `113,86 s`) |
| **Static Type Analysis** | `vendor\bin\phpstan analyse --memory-limit=512M --no-progress` | `0` | **Lulus (`0 errors`)** |
| **Code Style** | `vendor\bin\pint --test` | `0` | **Lulus** |
| **Frontend Build** | `npm run build` | `0` | **Lulus (`776 ms`)** |
| **Research Evaluation Runner** | `php artisan research:evaluate --ua-cycles=5 --overhead-iterations=20` | `0` | **Lulus** (8 berkas *evidence* + `evidence-sha256.txt`) |

Lingkungan eksekusi (`experiment-config.json`): Windows NT 10.0 (AMD64), PHP `8.6.0`, Laravel `13.45.0`.

---

## 16. Keterbatasan yang Belum Terselesaikan

1. **Cohen's Kappa belum dihitung:** Memerlukan 1 anotator independen tambahan untuk melabeli ulang korpus 120 fixture secara *blind*.
2. **Korpus 120 fixture bersifat sintetis:** Belum mencakup arsip HTML insiden *defacement* nyata dari luar (karena kendala etika/izin pengambilan konten ilegal).
3. **Nol kasus positif pada 20 subdomain operasional Pemkab Gresik (`findings = 0`):** Studi kasus lapangan tidak dapat mengukur *Recall* lapangan.
4. **Verifikasi *raw body* `geodatabase.gresikkab.go.id` masih `BELUM_DIVERIFIKASI`:** Menunggu izin eksekusi ulang *UA Differential Probing* bertelemetri v2.0 pada host publik tersebut.
5. **Isolasi egress tingkat OS (`T05-publik = BLOCKED`):** Belum diterapkan/diuji pada server Linux/container produksi.
6. **Tidak mengeksekusi JavaScript:** Halaman SPA yang merender konten sepenuhnya lewat JS ditandai `spa_or_js_shell` → `inconclusive`.

---

## 17. Risiko Teknis Tersisa

1. **Segmentasi klausa pada tanda `|` (*pipe*):** Dapat memecah *anchor* spam berdekatan menjadi dua klausa terpisah (teramati pada `POS-025`).
2. **Kutipan frase CTA dalam berita klarifikasi:** Berita yang mengutip mentah frase komersial judol (seperti `HNEG-033`) berpotensi memicu *false positive* (`FPR = 5,0%` pada korpus sintetis) sehingga tinjauan operator tetap esensial.
3. **Keterbatasan `bot_simulated` terhadap *cloaker* berbasis IP/rDNS:** Penyerang yang hanya menampilkan konten judol ke rentang IP Google AS15169 tidak akan terpicu oleh variasi header UA semata.
4. **Database operasional lokal (`pilot-public.sqlite`) belum dimigrasi ke migrasi baru `2026_12_20_*`:** Sengaja dipertahankan utuh agar tidak mengubah data operasional pengguna tanpa izin eksplisit.

---

## 18. Klaim Penelitian yang Sudah Dapat Digunakan

- Crawler menerapkan pertahanan SSRF & DNS rebinding tingkat aplikasi pada PHP (`PublicIpPolicy`, `DnsAnswerResolver`, `CURLOPT_RESOLVE`, `CURLINFO_PRIMARY_IP`, *redirect-off*, *proxy-off*, batas *streaming* 2 MiB/64 KiB, *LIBXML_NONET*, dan sanitasi XXE/XSS) yang terverifikasi 100% pada 15 vektor uji *adversarial* terkontrol dengan *overhead* terukur `+7,14 ms` di *loopback*.
- Mesin analisis deterministik `content-rules-2.0.0` (zona DOM + konteks klausa + de-obfuskasi + *path-aware fingerprint*) mencapai `Precision = 0,9070`, `Recall = 0,9750`, `F1 = 0,9398` (`FPR = 0,0500`, `FNR = 0,0250`, `0,40 ms/halaman`) pada korpus sintetis berlabel 120 fixture — meningkat tajam dibanding `content-rules-1.0.0` (`F1 = 0,1961`) dan *Naive Baseline* (`F1 = 0,6349`).
- Protokol *UA Differential Probing* (A–B–A–C, 3 UA, 5 siklus) membedakan secara terukur respons konsisten, *body* kosong 0 byte, respons non-HTML yang dilewati parser, asimetri sinyal konten (non-vonis), dan *redirect* `HTTP 302` pada 100 *probe* *loopback* terkontrol.
- Skema basis data memisahkan fakta observasi dari keputusan tinjauan manusia dengan *append-only* yang ditegakkan oleh SQLite trigger + Model guard, *optimistic locking* teruji pada konkurensi 2 aktor, dan deduplikasi *path-aware*.

---

## 19. Klaim Penelitian yang Belum Boleh Digunakan

- ❌ *"Crawler terbukti 100% kebal SSRF di lingkungan produksi."* (`T05-publik` isolasi egress OS masih `BLOCKED`).
- ❌ *"Simulasi Googlebot mendeteksi cloaking Googlebot asli secara penuh."* (Tidak memiliki IP/rDNS Google AS15169).
- ❌ *"Kasus `geodatabase.gresikkab.go.id` terbukti menerima body kosong 0 byte."* (`BELUM_DIVERIFIKASI` tanpa telemetri *raw body* v2.0).
- ❌ *"Kegagalan `testing-goploong.gresikkab.go.id` membuktikan anti-SSRF berhasil."* (Kegagalan pra-HTTP/DNS bukan bukti SSRF).
- ❌ *"Sistem telah teruji akurat pada insiden judol nyata di 20 subdomain Diskominfo / mewakili seluruh `.go.id` Indonesia."* (`findings = 0` di 20 subdomain; *purposive sampling*).
- ❌ *"Audit trail bersifat cryptographically tamper-proof / forensic-grade."* (Tidak ada *hash-chaining* / WORM storage).
- ❌ *"Reliabilitas anotasi teruji dengan Cohen's Kappa tinggi."* (`BELUM_TERPENUHI`).

---

## 20. Rekomendasi Metodologi untuk Artikel Jurnal

1. **Bingkai sebagai *Design Science Research (DSR) / Security Engineering* dengan Evaluasi Dua Tahap:** (a) Evaluasi eksperimental laboratorium (15 vektor *adversarial* SSRF/DNS rebinding, benchmark ablasi 120 fixture 3 detector, 100 probe *UA Differential* A–B–A–C, uji *append-only* & konkurensi), dan (b) studi kasus operasional eksploratif pada 20 subdomain berizin Pemkab Gresik.
2. **Sertakan *Error Analysis* Jujur (4 FP & 1 FN):** Bahas `POS-025` dan 4 *hard negative* secara transparan untuk menunjukkan objektivitas ilmiah dan justifikasi *human-in-the-loop review*.
3. **Sebelum submit final (jika sempat):** Mintalah 1 anotator independen (mis. rekan tim atau dosen) melabeli ulang 120 sampel secara *blind* untuk melengkapi nilai **Cohen's Kappa**, dan (dengan izin tertulis Diskominfo) jalankan 1 sesi *UA Differential Probing* v2.0 pada `geodatabase.gresikkab.go.id` bila ingin menutup status `BELUM_DIVERIFIKASI`.

---

## 21. Status Kesiapan Penelitian Menuju Target SINTA 4

**Status: LAYAK DISUSUN MENJADI NASKAH JURNAL SINTA 4 (DENGAN PENCANTUMAN KETERBATASAN SECARA JUJUR).**

Seluruh celah teknis kritis dari audit sebelumnya (cacat logika `content-rules-1.0.0`, batas ukuran 256 KiB vs 2 MiB, ketiadaan korpus 120 fixture & metrik Precision/Recall/F1, ketiadaan telemetri *raw body* dan protokol *UA Differential Probing* A–B–A–C, ketiadaan uji *adversarial* DNS rebinding/SSRF terstruktur, serta ketiadaan SQLite trigger *append-only*) telah diselesaikan secara nyata di kode dan diverifikasi melalui **579 / 579 tes lulus, PHPStan 0 error, Pint lulus, Vite build lulus, serta berkas *evidence* ber-hash SHA-256** di `docs/reports/evidence/`.

### Checklist Integritas Bukti (`docs/reports/evidence/evidence-sha256.txt`)
Seluruh berkas bukti di `docs/reports/evidence/` telah diaudit bebas dari rahasia/token/kredensial dan dilengkapi checksum SHA-256 untuk reproduksi penuh.
