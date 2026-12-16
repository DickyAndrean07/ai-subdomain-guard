# Arsitektur, Flowchart & ERD — Subdomain Guard

Dokumen ini merangkum arsitektur sistem, alur pemantauan end-to-end, lapisan keamanan jaringan, dan struktur basis data aktual (Entity-Relationship Diagram) aplikasi **Subdomain Guard**. Seluruh diagram disusun berdasarkan kode dan skema migrasi nyata pada repository ini.

---

## 1. Flowchart Alur Pemantauan & Tindak Lanjut (End-to-End)

Diagram ini menggambarkan perjalanan data mulai dari pendaftaran target hingga tindak lanjut operator (WhatsApp PIC) dan pelaporan (PDF/Excel).

```mermaid
flowchart TD
    A["Operator login (/login)"] --> B["Daftarkan target dan halaman (/targets) - Default Nonaktif"]
    B --> C{"Pemicu Scan"}
    C -->|Manual| D["Sesi Scan Publik Terbatas atau Mode Fixture"]
    C -->|Otomatis Harian WIB| E["Scheduler (schedule:work) - Jendela 15 menit, tanpa catch-up"]

    D --> F["Antrean Database Queue (queue:scans)"]
    E --> F
    F --> G["Queue Worker (queue:work)"]

    G --> H["Gerbang Keamanan: Allowlist, DNS IPv4/IPv6, Blok IP Privat, IP Pinning, TLS Ketat, Mutex"]
    H --> I["Scan Terpadu"]

    I --> J1["1. Indikasi Judol / SEO Spam (2 identitas, analyzer deterministik)"]
    I --> J2["2. Ketersediaan Akses HTTPS (reuse bukti scan, maks 2 percobaan)"]
    I --> J3["3. Sertifikat SSL/TLS (1x per hostname, ambang 30 hari)"]

    J1 --> K1["Simpan ke scans, observations, findings, finding_occurrences"]
    J2 --> K2["Simpan ke availability_checks"]
    J3 --> K3["Simpan ke certificate_checks"]

    K1 --> L["Dashboard: Perlu ditinjau (/dashboard)"]
    K2 --> L
    K3 --> L

    L --> M1["Indikasi jelas: Notifikasi Telegram Otomatis & Tombol Lapor WA (/contacts)"]
    L --> M2["Status inconclusive: Label Perlu cek manual (tanpa Lapor WA)"]
    L --> M3["Status partial redirect same-host: Tombol 1-klik Gunakan path"]

    K1 --> N["Pelaporan dan Audit"]
    K2 --> N
    K3 --> N
    N --> O1["Pusat Laporan (/reports): Rekap harian, PDF A4 Resmi, Excel .xlsx"]
    N --> O2["Detail Scan (/scans/{id}): Review berjejak dan Cetak Bukti PDF"]
```

---

## 2. Arsitektur Proses & Lapisan Keamanan Jaringan

Web server **tidak** menjalankan crawler atau scheduler secara langsung. Tiga proses berjalan terpisah dengan satu database SQLite dan satu mutex jaringan bersama (`storage/app/private/network-request.lock`).

```mermaid
flowchart LR
    subgraph Runtime["Tiga Proses Terpisah (Lokal / Server)"]
        W["Web Server (php artisan serve) - UI Operator, Laporan, Export"]
        S["Scheduler (php artisan schedule:work) - Evaluasi Jadwal WIB"]
        Q["Queue Worker (php artisan queue:work) - Eksekusi Job Scan"]
    end

    subgraph Storage["Penyimpanan dan Sinkronisasi Lokal"]
        DB[("SQLite Database (Data, Queue, Session, Lease)")]
        LOCK["File Mutex (network-request.lock) + Cooldown >= 2s"]
    end

    subgraph Gate["Lapisan Keamanan Egress (Pre-Socket)"]
        G1["1. Dataset dan Trigger Gate (fixture/public, manual/scheduled)"]
        G2["2. Host dan DNS Policy (Allowlist, Resolve A/AAAA/CNAME)"]
        G3["3. Anti-SSRF IP Policy (Blok Private, Loopback, Metadata)"]
        G4["4. Pinned Transport (CURLOPT_RESOLVE, TLS Ketat, Redirect OFF)"]
    end

    TARGET["Subdomain Layanan Publik (HTTPS :443)"]

    W <--> DB
    S --> DB
    Q <--> DB
    Q --> LOCK
    LOCK --> G1 --> G2 --> G3 --> G4 --> TARGET
```

### Prinsip Keamanan Utama
- **Tanpa AI/LLM eksternal:** Analisis konten dilakukan oleh `DeterministicResponseAnalyzer` secara lokal sehingga tidak ada bukti instansi yang keluar ke layanan pihak ketiga.
- **Anti-SSRF dengan IP Pinning:** IP yang dikoneksi cURL (`CURLOPT_RESOLVE`) dijamin sama persis dengan IP publik yang lolos validasi DNS.
- **Redirect tidak diikuti otomatis:** Mencegah crawler terseret ke domain judi atau jaringan internal; untuk redirect sah pada host yang sama, operator mendapat saran 1-klik `Gunakan <path>`.
- **Output aman:** HTML hasil fetch tidak pernah dirender mentah (selalu di-escape), ekspor `.xlsx` dilindungi dari *formula injection*, dan draf pesan WhatsApp tidak menyertakan HTML/tautan judi mentah.

---

## 3. Entity-Relationship Diagram (ERD)

Diagram berikut mencerminkan relasi tabel inti pada skema migrasi aktual.

```mermaid
erDiagram
    users ||--o{ scans : "triggers"
    users ||--o{ review_events : "reviews"
    users ||--o{ availability_checks : "triggers"
    users ||--o{ certificate_checks : "triggers"
    users ||--o{ public_scan_sessions : "activates"
    users ||--o{ public_schedule_settings : "updates"

    targets ||--o{ target_pages : "has_registered_pages"
    targets ||--o{ scans : "scanned_in"
    targets ||--o{ findings : "has_findings"
    targets ||--o{ availability_checks : "checked_for_access"
    targets ||--o{ certificate_checks : "checked_for_tls"
    targets ||--o{ telegram_notification_logs : "notifies_via_telegram"

    scans ||--o{ observations : "records_2_identities"
    scans ||--o{ finding_occurrences : "detects"
    scans ||--o{ availability_checks : "links_unified_access"
    scans ||--o{ certificate_checks : "links_unified_tls"

    observations ||--o{ finding_occurrences : "provides_evidence"
    findings ||--o{ finding_occurrences : "occurs_in"
    findings ||--o{ review_events : "audited_by"

    users {
        int id PK
        string name
        string email UK
        string password
    }

    targets {
        int id PK
        string host UK
        string path
        string label
        string service_category
        bool is_active
        int version
    }

    target_pages {
        int id PK
        int target_id FK
        string path
        string label
    }

    scans {
        int id PK
        int target_id FK
        int user_id FK
        string target_path
        string trigger
        string status
        datetime started_at
        datetime finished_at
    }

    observations {
        int id PK
        int scan_id FK
        string identity
        string requested_url
        int response_status
        string redirect_location
        string html_title
        text selected_text_snippet
        string analysis_status
        string error_type
        bool is_truncated
    }

    findings {
        int id PK
        int target_id FK
        string checker_type
        string category
        string fingerprint UK
        string severity
        string review_status
        int review_version
        datetime first_seen_at
        datetime last_seen_at
    }

    finding_occurrences {
        int id PK
        int finding_id FK
        int scan_id FK
        int observation_id FK
        text evidence_snippet
    }

    review_events {
        int id PK
        int finding_id FK
        int actor_id FK
        string actor_identifier
        string from_status
        string to_status
        text note
    }

    availability_checks {
        int id PK
        int target_id FK
        int scan_id FK
        int user_id FK
        string target_url
        string trigger
        string status
        string classification
        int http_status
        int attempt_count
        string unified_run_id
    }

    certificate_checks {
        int id PK
        int target_id FK
        int scan_id FK
        int user_id FK
        string host_snapshot
        string trigger
        string status
        string classification
        int days_remaining
        datetime valid_to
        string issuer_cn
        string unified_run_id
    }

    public_scan_sessions {
        int id PK
        int user_id FK
        string approval_reference
        datetime starts_at
        datetime ends_at
        datetime revoked_at
    }

    public_schedule_settings {
        int id PK
        int updated_by_user_id FK
        bool is_enabled
        string run_time_wib
        datetime authorized_until
        int version
    }

    public_schedule_runs {
        int id PK
        string scheduled_date_wib UK
        string scheduled_time_wib
        string status
        string unified_run_id
        int queued_scans_count
        int completed_scans_count
        int failed_scans_count
    }

    incident_contacts {
        int id PK
        string incident_type UK
        string division_name
        string pic_name
        string whatsapp_number
        string telegram_chat_id
        bool telegram_enabled
    }

    telegram_notification_logs {
        int id PK
        string incident_type
        string dedupe_key
        int target_id FK
        string reference_type
        int reference_id
        string chat_id
        string status
        int http_status
        string error_summary
        datetime sent_at
    }
```

### Catatan Skema Tambahan
- **Tabel operasional internal Laravel & guard:** `jobs`, `failed_jobs`, `cache`, `sessions`, `scan_reservations`, `scan_dataset`, `scan_dataset_bootstrap`, dan `public_request_attempts` berfungsi sebagai mekanisme antrean, isolasi dataset (`fixture` vs `public`), dan pencatatan attempt.
- **Deduplikasi temuan:** Satu kasus pada target yang sama memiliki satu baris `findings` (diidentifikasi oleh `fingerprint`), sedangkan setiap kemunculan pada scan berikutnya dicatat di `finding_occurrences` agar laporan membedakan *Temuan Baru* dari *Kemunculan Ulang*.
- **Tabel historis inert:** `index_signals` dan `index_signal_review_events` merupakan sisa migrasi non-destruktif yang telah di-de-scope dan tidak lagi digunakan oleh aplikasi.

---

## 4. Ringkasan Pemisahan 3 Jalur Pemeriksaan

| Jalur | Tabel Penyimpanan | Klasifikasi Utama | Tindak Lanjut di Dashboard |
|---|---|---|---|
| **Indikasi Judol / SEO Spam** | `scans`, `observations`, `findings`, `finding_occurrences` | `suspicious_content`, `no_signal`, `inconclusive` | Review berjejak + **Lapor WA →** PIC Keamanan |
| **Ketersediaan Akses HTTPS** | `availability_checks` | `responding`, `responding_with_error`, `unreachable_from_probe`, `inconclusive` | **Lapor WA →** PIC Infrastruktur (`unreachable`/`error`), **Perlu cek manual** (`inconclusive`), atau **Gunakan `<path>`** (redirect same-host) |
| **Sertifikat SSL/TLS** | `certificate_checks` | `valid`, `expiring_soon` (≤ 30 hari), `invalid`, `inconclusive` | **Lapor WA →** PIC Sertifikat/Server (`expiring_soon`/`invalid`), atau **Perlu cek manual** (`inconclusive`) |
