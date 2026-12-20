# Arsitektur, Model Ancaman, Alur Data, dan Reproduksi Eksperimen — Subdomain Guard

Dokumen ini menggambarkan **implementasi aktual** *Subdomain Guard* setelah revisi kesiapan penelitian (`content-rules-2.0.0`, telemetri observasi, *UA Differential Probing*, pemicu *append-only* SQLite, dan korpus evaluasi 120 fixture).

---

## 1. Model Ancaman (*Threat Model*)

| Aset / Komponen | Ancaman | Mitigasi Aktual di Kode | Batas Sisa |
|---|---|---|---|
| **Jaringan Internal & Metadata Cloud** | SSRF via input target, CNAME ke IP privat, mixed DNS, *redirect* 302 ke internal, TOCTOU *DNS rebinding* | `PublicHostPolicy`, `DnsAnswerResolver` (CNAME ≤8 hop, semua A/AAAA), `PublicIpPolicy`, `PublicTransport` (DNS segar per request di dalam `RequestMutex`), `PinnedHttpsTransport` (`CURLOPT_RESOLVE`, `CURLINFO_PRIMARY_IP`, `FOLLOWLOCATION=false`, `PROXY=''`, `CURLPROTO_HTTPS`) | Isolasi egress tingkat OS/firewall (`T05-publik`) masih perlu diterapkan saat deployment server ([OS-EGRESS-ISOLATION.md](OS-EGRESS-ISOLATION.md)). |
| **Parser HTML & UI Operator** | XXE (`<!ENTITY`), *memory/header exhaustion*, Stored XSS dari halaman terkompromi | `HtmlDocumentExtractor` (`LIBXML_NONET`, tolak `<!ENTITY` & internal DTD, strip `<script>`/`<style>`/`<noscript>`), streaming cap 2 MiB & header 64 KiB, auto-escaping Blade & DomPDF | Tidak mengeksekusi JS (SPA tanpa teks terlihat ditandai `spa_or_js_shell` → `inconclusive`). |
| **Integritas Audit Review** | Mutasi/penghapusan riwayat review, *lost update* saat 2 operator meninjau bersamaan | SQLite trigger `BEFORE UPDATE` & `BEFORE DELETE` + guard model `ReviewEvent`, *optimistic locking* `review_version` di `FindingReviewService`, FK `ON DELETE RESTRICT` | Bukan *tamper-proof* kriptografis (tidak ada *hash-chaining* / WORM storage eksternal). |
| **Akurasi Klasifikasi Konten** | *False positive* pada berita/edukasi anti-judol; *false negative* akibat navbar `"Berita"` atau spam di *footer*/>1.000 karakter | `DeterministicResponseAnalyzer` (`content-rules-2.0.0`): ekstraksi zona DOM penuh hingga 2 MiB, evaluasi tingkat klausa/kalimat, de-obfuskasi, *path-aware fingerprint* | Evaluasi kuantitatif saat ini memakai korpus sintetis 120 fixture (anotator tunggal; Cohen's Kappa belum terpenuhi). |

---

## 2. Diagram 1 — Secure Crawler Request Flow

```mermaid
flowchart TD
    A["Trigger Scan (Manual / Scheduled WIB / CLI)"] --> B["DatasetGuard & PublicPilotGate (cek izin, sesi, allowlist, path)"]
    B --> C["RequestMutex (network-request.lock, delay >= 2s)"]
    C --> D["ReservationGate (SQLite lease, concurrency = 1)"]
    D --> E["SystemDnsResolver (child process timeout 5s) + DnsAnswerResolver"]
    E --> F["PublicIpPolicy::validateAll (IPv4/IPv6 publik saja)"]
    F --> G["PinnedHttpsTransport (CURLOPT_RESOLVE, TLS ketat, Redirect OFF, Proxy OFF)"]
    G --> H{"CURLINFO_PRIMARY_IP == endpoint.ip?"}
    H -->|Tidak| I["Error pin_mismatch & kosongkan body"]
    H -->|Ya| J["ObservationWriter + HtmlDocumentExtractor (max 2 MiB, LIBXML_NONET, no ENTITY)"]
    J --> K["Simpan Telemetry ke observations (raw_body_bytes, body_sha256, raw_content_type, parse_skip_reason)"]
    K --> L["FindingSynchronizer + DeterministicResponseAnalyzer (content-rules-2.0.0)"]
```

---

## 3. Diagram 2 — DNS Validation dan IP Pinning

```mermaid
sequenceDiagram
    participant PT as PublicTransport
    participant DNS as SystemDnsResolver / DnsAnswerResolver
    participant IPP as PublicIpPolicy
    participant PHT as PinnedHttpsTransport (cURL)
    participant SRV as Target HTTPS (:443)

    PT->>DNS: resolveForTrigger(host, trigger) [fresh, no cache]
    DNS->>DNS: Walk CNAME <= 8 hops, cycle check, <= 64 records
    DNS->>IPP: validateAll(A & AAAA records)
    alt Ada IP privat / loopback / link-local / metadata / IPv4-mapped IPv6
        IPP-->>PT: DomainException (blokir sebelum soket terbuka)
    else Semua IP publik valid
        IPP-->>PT: validatedIps[0..n]
        PT->>PHT: fetch(HttpsEndpoint(host, validatedIps[0], 443, path), identity)
        PHT->>SRV: TLS + SNI(host) langsung ke CURLOPT_RESOLVE host:443:validatedIps[0]
        SRV-->>PHT: Streaming header <= 64 KiB & body <= 2 MiB (Redirect OFF)
        PHT->>PHT: Verifikasi inet_pton(CURLINFO_PRIMARY_IP) == inet_pton(endpoint.ip)
        PHT-->>PT: Response + raw_content_type + sanitized headers
    end
```

---

## 4. Diagram 3 — Deterministic Content Analysis (`content-rules-2.0.0`)

```mermaid
flowchart TD
    A["HTTP Response (status, error, truncated, raw HTML <= 2 MiB)"] --> B{"Status == 200 & tanpa error/truncation?"}
    B -->|Tidak| INC1["status: inconclusive / category: insufficient_signal"]
    B -->|Ya| C["HtmlDocumentExtractor: cek Content-Type, UTF-8, tolak ENTITY, strip script/style"]
    C --> D{"parse_skip_reason == null?"}
    D -->|Tidak| INC2["status: inconclusive + catat parse_skip_reason (mis. empty_body, spa_or_js_shell)"]
    D -->|Ya| E["Pisahkan Zona DOM: title, meta, headings, body, footer, anchors (nav dipisah)"]
    E --> F["Segmentasi Klausa + Normalisasi + De-obfuskasi (leetspeak, s.l.o.t, zero-width)"]
    F --> G["Cocokkan Leksikon: core, slang, promo_cta, hard_cta, transaction, educational"]
    G --> H{"Konteks edukasi/regulasi pada klausa TANPA hard CTA?"}
    H -->|Ya| EDU["Catat educationalMentions++ (0 skor promosi pada klausa ini saja)"]
    H -->|Tidak| SCORE["Hitung skor kombinasi multi-sinyal + bobot zona"]
    EDU --> DEC{"totalScore >= 6 & signals != []?"}
    SCORE --> DEC
    DEC -->|Ya| SUS["status: suspicious_content / category: promotional_gambling (non-vonis)"]
    DEC -->|Tidak & educationalMentions > 0| NS1["status: no_signal / category: educational_or_news"]
    DEC -->|Tidak| NS2["status: no_signal / category: benign_public_service (bukan klaim aman)"]
```

---

## 5. Diagram 4 — UA Differential Probing (Protokol A–B–A–C)

```mermaid
sequenceDiagram
    participant P as UaDifferentialProber
    participant T as Target Endpoint (Loopback Fixture / Authorized)

    loop Siklus 1 .. N (default N = 5)
        P->>T: Step A1 (standard_browser — kontrol baseline)
        T-->>P: status, headers, raw_body_bytes, body_sha256, parse_skip_reason
        P->>T: Step B (regular_user — UA pengunjung crawler)
        T-->>P: status, headers, raw_body_bytes, body_sha256, parse_skip_reason
        P->>T: Step A2 (standard_browser — kontrol stabilitas A1 == A2)
        T-->>P: status, headers, raw_body_bytes, body_sha256, parse_skip_reason
        P->>T: Step C (bot_simulated — UA probe, bukan Googlebot asli)
        T-->>P: status, headers, raw_body_bytes, body_sha256, parse_skip_reason
    end
    P->>P: Ringkas stabilitas kontrol, bedakan empty_body vs parse_skip_reason, hasilkan klasifikasi non-vonis
```

---

## 6. Diagram 5 — Finding Deduplication & Append-Only Review Lifecycle

```mermaid
flowchart LR
    OBS["observations (fakta scan + telemetri)"] --> FS["FindingSynchronizer"]
    FS --> FP["SHA-256 Fingerprint (target_id + target_path + checker_type + category + signals)"]
    FP --> F["findings (firstOrCreate; review_status, review_version)"]
    FP --> FO["finding_occurrences (UNIQUE finding_id + scan_id; observation_ids JSON)"]
    F --> FRS["FindingReviewService::transition()"]
    FRS --> OL{"WHERE id=? AND review_status=? AND review_version=?"}
    OL -->|affected == 0 / DB locked| CONF["Throw FindingReviewConflict (tidak ada lost update)"]
    OL -->|affected == 1| RE["INSERT review_events (append-only)"]
    RE --> TRG["SQLite Trigger BEFORE UPDATE / BEFORE DELETE + Model Guard -> RAISE ABORT"]
```

---

## 7. Instruksi Reproduksi Seluruh Pengujian dan Eksperimen

Jalankan perintah berikut dari root repositori pada lingkungan PHP `^8.3` dengan SQLite aktif:

```powershell
# 1. Seluruh rangkaian unit, feature, integration, dan security tests
php artisan test --compact

# 2. Khusus pengujian adversarial SSRF, DNS rebinding, audit integrity, analyzer v2.0.0, dan UA probing
php artisan test tests/Feature/Security/AdversarialCrawlerSecurityTest.php tests/Feature/AuditTrailIntegrityTest.php tests/Feature/DeterministicResponseAnalyzerV2Test.php tests/Feature/UaDifferentialProbingTest.php tests/Feature/ResearchEvaluationReproducibilityTest.php --compact

# 3. Satu perintah evaluasi korpus 120 fixture, UA Differential Probing lokal, & overhead keamanan
php artisan research:evaluate --ua-cycles=5 --overhead-iterations=20

# 4. Kualitas kode, analisis statis tipe, dan build frontend
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=512M
npm run build
```

Seluruh artefak hasil eksperimen tersimpan di `docs/reports/evidence/` beserta hash integritas pada `docs/reports/evidence/evidence-sha256.txt`.
