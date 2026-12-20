# Keterbatasan Isolasi Egress Tingkat OS dan Panduan Reproduksi Deployment Aman

## 1. Status Aktual dan Batasan Kejujuran

Pada lingkungan pengembangan lokal (Windows / Laravel Herd), proteksi anti-SSRF *Subdomain Guard* beroperasi pada **lapisan aplikasi**:
- Validasi *allowlist* host (`PublicHostPolicy`),
- Resolusi DNS segar per permintaan dengan validasi CNAME & seluruh IPv4/IPv6 (`DnsAnswerResolver`, `PublicIpPolicy`),
- *IP pinning* (`CURLOPT_RESOLVE`) + verifikasi pasca-koneksi (`CURLINFO_PRIMARY_IP`),
- Penonaktifan *redirect* (`CURLOPT_FOLLOWLOCATION = false`), *proxy* (`CURLOPT_PROXY = ''`), dan protokol non-HTTPS (`CURLPROTO_HTTPS`).

**Keterbatasan penting:** Pengujian unit dan integrasi aplikasi **tidak membuktikan** crawler 100% kebal SSRF pada lingkungan produksi apabila tidak disertai **isolasi egress tingkat sistem operasi atau jaringan (*defense-in-depth*)**. Oleh karena itu, status gate `T05-publik` pada [TASKS.md](../TASKS.md) tetap dicatat sebagai **BLOCKED** untuk klaim isolasi tingkat OS hingga aturan *firewall* di bawah ini diterapkan dan diverifikasi pada server deployment.

## 2. Instruksi Konfigurasi Reprodusibel (Deployment Server Linux — `nftables`)

Jalankan *queue worker* (`php artisan queue:work`) di bawah pengguna OS khusus (misalnya `sg-crawler`, UID terpisah dari web server), lalu terapkan aturan *egress* berikut agar soket keluar dari worker **diblokir di kernel** bila menuju alamat privat/loopback/metadata:

```nft
#!/usr/sbin/nft -f
table inet sg_egress {
    chain output {
        type filter hook output priority 0; policy accept;

        # Hanya terapkan pada UID user worker crawler (ganti sesuai `id -u sg-crawler`)
        meta skuid != "sg-crawler" accept

        # Izinkan loopback lokal ke database/IPC hanya jika diperlukan; blokir akses HTTP/S internal
        ip daddr { 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 100.64.0.0/10, 169.254.0.0/16, 168.63.129.16/32, 127.0.0.0/8 } tcp dport { 80, 443, 8000-9000 } drop
        ip6 daddr { ::1/128, fc00::/7, fe80::/10, ::ffff:0:0/96 } tcp dport { 80, 443, 8000-9000 } drop

        # Hanya izinkan DNS ke resolver yang ditentukan & HTTPS (TCP 443) keluar
        udp dport 53 accept
        tcp dport 53 accept
        tcp dport 443 accept

        # Tolak seluruh trafik egress lain dari user crawler
        counter drop
    }
}
```

### Verifikasi setelah penerapan (di server Linux)

```bash
# Harus GAGAL (connection blocked/timed out) dari user sg-crawler:
sudo -u sg-crawler curl -m 3 https://169.254.169.254/latest/meta-data/
sudo -u sg-crawler curl -m 3 https://127.0.0.1:443/
sudo -u sg-crawler curl -m 3 https://10.0.0.1/
```

## 3. Alternatif Container (Docker / Network Policy)

Jika dijalankan menggunakan container, tempatkan layanan `crawler-worker` pada jaringan *egress* terisolasi (*DMZ/egress-only VLAN*) tanpa akses *routing* ke subnet RFC1918 internal dan blokir *link-local metadata* (`169.254.169.254`) di *host firewall* (`DOCKER-USER` chain).

## 4. Alternatif Windows Server (PowerShell Outbound Firewall)

Pada Windows Server, buat aturan *Windows Defender Firewall* keluar khusus proses `php.exe` pada direktori *worker* yang memblokir alamat tujuan `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`, `100.64.0.0/10`, dan `168.63.129.16/32` pada port `80,443`:

```powershell
New-NetFirewallRule -DisplayName "SubdomainGuard Block Private Egress" `
    -Direction Outbound -Action Block -Protocol TCP -RemotePort 80,443 `
    -RemoteAddress 10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,169.254.0.0/16,100.64.0.0/10,168.63.129.16/32
```
