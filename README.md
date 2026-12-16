<div align="center">

# Hotel Management Report System

**Swiss-Belhotel Waterfront Makassar**

Sistem pelaporan internal hotel: **PMS Report** dari Power Pro, **Executive Dashboard**,<br>
modul operasional dengan alur persetujuan **Staf → HOD → GM**, audit trail, dan asisten AI **Bernie**.

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-8-646CFF?logo=vite&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-4-FF6384?logo=chartdotjs&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)
![Tests](https://img.shields.io/badge/tests-PHPUnit_12-366488)

[Fitur](#fitur-utama) ·
[Arsitektur](#arsitektur-sistem) ·
[Alur Persetujuan](#alur-persetujuan-laporan) ·
[Quick Start](#quick-start) ·
[Tech Stack](#tech-stack) ·
[Panduan Tim](#panduan-kerja-tim-di-github)

</div>

---

## Daftar Isi

1. [Fitur Utama](#fitur-utama)
2. [Peran Pengguna (RBAC)](#peran-pengguna-rbac)
3. [Arsitektur Sistem](#arsitektur-sistem)
4. [Alur Persetujuan Laporan](#alur-persetujuan-laporan)
5. [Modul per Departemen](#modul-per-departemen)
6. [Quick Start](#quick-start)
7. [Testing & Quality Gates](#testing--quality-gates)
8. [Tech Stack](#tech-stack)
9. [Deployment Produksi](#deployment-produksi)
10. [Panduan Kerja Tim di GitHub](#panduan-kerja-tim-di-github)

---

## Fitur Utama

| Fitur | Ringkasan |
|---|---|
| **PMS Report** | Unggah file `.XLS` asli Power Pro: Daily Revenue Report, Room Statistic Report, dan Receiving Report. Satu halaman per laporan, pemilih bulan, dan riwayat unggahan. |
| **Executive Dashboard** | Kinerja Hotel (metrik pilihan IT Admin), ringkasan departemen, tren harian, dan antrean persetujuan GM. |
| **Jelajah Data** | Angka laporan per tanggal sesuai file sumber, lengkap dengan grafik, tabel, dan ekspor Excel. |
| **POMEC Control** | Engineering: impor Excel (preview → commit) atau input manual listrik LWBP/WBP & air, grafik tren, serta ekspor PDF/Excel. |
| **Wastage Report** | F&B: tab bulanan, input harian, impor Excel, grafik food waste, riwayat revisi, serta ekspor PDF/Excel. |
| **Lost & Breakage** | F&B: input harian atau impor Excel barang hilang dan pecah, serta ekspor PDF/Excel. |
| **Receiving Analysis** | Finance: impor penerimaan barang dengan persetujuan bertahap dan analisis per supplier. |
| **Persetujuan 3 Tingkat** | Laporan modul melewati satu pipeline terpadu: Staf → HOD → GM. |
| **Audit Trail** | Log terfilter (Auth, RBAC, Reports, PowerPro, POMEC, Wastage, Topology, Chatbot, Templates, Database), inspeksi JSON, dan ekspor CSV. |
| **Bernie AI Assistant** | Asisten *read-only* sesuai RBAC: Knowledge Base + LLM (Ollama / Gemini / OpenRouter / OpenAI / `local`) dengan circuit breaker. |
| **Light & Dark Mode** | Mode terang sebagai default dengan opsi Obsidian Dark Mode di seluruh halaman termasuk grafik. |

> [!NOTE]
> Menu **Regional Report**, **WhatsApp Revenue**, dan **Online Revenue Sync** sudah tersedia pada navigasi, namun implementasi kontennya masih dalam tahap perencanaan.

---

## Peran Pengguna (RBAC)

| Peran | Halaman Utama | Hak Akses |
|---|---|---|
| **General Manager (GM)** | Executive Dashboard (`/?tab=executive`) | Melihat semua departemen, persetujuan akhir, System Overview, System Topology, User Management. Di Jelajah Data hanya melihat. |
| **IT Administrator** | Executive Dashboard & System Overview | Sama seperti GM, ditambah **Audit Trail**, hak unggah PMS Report, dan memilih angka Executive Dashboard. |
| **Head of Department (HOD)** | Halaman departemen | Mereview laporan staf, mengembalikan untuk revisi, meneruskan ke GM. Mendukung delegasi multi-departemen. |
| **Staf** | Halaman departemen | Membuat draft, mengirim laporan, memperbaiki laporan yang dikembalikan. |

> [!NOTE]
> Pengguna *read-only* hanya melihat data Wastage yang sudah **approved**. Pengguna *input-only* bisa menambah entri harian tetapi tidak bisa menghapus atau menyetujui.

---

## Arsitektur Sistem

```mermaid
flowchart LR
    PP["Power Pro<br/>file .XLS"]

    subgraph Client["Browser"]
        UI["Blade + Tailwind<br/>workspace.js · data-explorer.js · Chart.js"]
    end

    subgraph App["Laravel 13"]
        direction TB
        C["Controllers<br/>Workspace · PowerProImport · PmsReport · ReportData<br/>Pomec · WastageReport · LostBreakageReport · Receiving<br/>DepartmentReport · Admin · Topology · Chatbot"]
        S["Services<br/>PowerProImportService · MetricCatalog<br/>Pomec, Wastage, LostBreakage, Receiving ExcelService<br/>ChatbotService · DatabaseBackupService"]
        C --> S
    end

    subgraph Data["Penyimpanan"]
        DB[("MySQL 8<br/>(SQLite dev/test)")]
        FS[["storage/app/private<br/>lampiran · preview · backup"]]
    end

    subgraph AI["LLM Provider"]
        OL["Ollama (on-premise)"]
        CL["Gemini / OpenRouter / OpenAI"]
    end

    PP -->|unggah| UI
    UI <-->|HTTP / JSON| C
    S --> DB
    S --> FS
    S -.->|Bernie| OL
    S -.->|opsional| CL
```

<details>
<summary><b>Model data inti</b> (klik untuk membuka)</summary>

```mermaid
erDiagram
    DEPARTMENT ||--o{ USER : anggota
    DEPARTMENT ||--o{ REPORT_TEMPLATE : memiliki
    DEPARTMENT ||--o{ DEPARTMENT_REPORT : memiliki
    REPORT_TEMPLATE ||--o{ DEPARTMENT_REPORT : membentuk
    USER ||--o{ DEPARTMENT_REPORT : membuat
    USER ||--o{ USER_DEPARTMENT_PERMISSION : didelegasikan
    DEPARTMENT ||--o{ USER_DEPARTMENT_PERMISSION : cakupan
    DEPARTMENT_REPORT ||--o{ REPORT_HISTORY : mencatat
    WASTAGE_REPORT ||--o| DEPARTMENT_REPORT : "workflow"
    POMEC_IMPORT ||--o| DEPARTMENT_REPORT : "workflow"
    WASTAGE_REPORT ||--o{ WASTAGE_RECORD : berisi
    POMEC_IMPORT ||--o{ POMEC_RECORD : berisi
    USER ||--o{ AUDIT_LOG : memicu
    LOST_BREAKAGE_REPORT ||--o| DEPARTMENT_REPORT : "workflow"
    LOST_BREAKAGE_REPORT ||--o{ LOST_BREAKAGE_RECORD : berisi
    RECEIVING_BATCH ||--o| DEPARTMENT_REPORT : "workflow"
    RECEIVING_BATCH ||--o{ RECEIVING_DOCUMENT : berisi
    USER ||--o{ REPORT_UPLOAD_BATCH : mengunggah
    REPORT_UPLOAD_BATCH ||--o{ REPORT_UPLOAD : berisi
    REPORT_UPLOAD ||--o{ POWERPRO_DAILY_METRIC : berisi
    REPORT_UPLOAD ||--o{ POWERPRO_RECEIVING_LINE : berisi
```

</details>

---

## Alur Persetujuan Laporan

Laporan modul (**POMEC**, **Wastage**, **Lost & Breakage**, **Receiving Analysis**) dan laporan departemen menggunakan satu pipeline status yang sama. Status modul (misalnya `WastageReport`) selalu disinkronkan dengan baris `department_reports` miliknya, sehingga kedua tampilan selalu konsisten.

```mermaid
stateDiagram-v2
    direction LR
    [*] --> draft: Staf membuat
    draft --> submitted: Staf mengirim
    submitted --> in_review: HOD mulai review
    in_review --> reviewed: HOD setuju
    in_review --> returned: HOD minta revisi
    reviewed --> approved: GM setuju
    reviewed --> returned: GM minta revisi
    returned --> submitted: Staf memperbaiki & kirim ulang
    approved --> [*]
```

| Status | Keterangan | Penanggung Jawab |
|---|---|---|
| `draft` | Masih disusun, belum dikirim | Staf |
| `submitted` | Terkirim, menunggu review HOD | HOD |
| `in_review` | Sedang diperiksa oleh HOD | HOD |
| `returned` | Dikembalikan dengan catatan revisi | Staf |
| `reviewed` | Disetujui HOD, menunggu persetujuan GM | GM |
| `approved` | **Final** — disetujui GM | — |

Setiap perpindahan status tercatat di `report_histories` dan Audit Trail.

### Alur PMS Report

```mermaid
flowchart LR
    A["Pilih file .XLS"] --> B["Pratinjau"]
    B --> C{"Perlu persetujuan HOD?"}
    C -->|Tidak, atau diunggah IT Admin| T["Terbit"]
    C -->|Ya| W["Menunggu persetujuan HOD"]
    W -->|Setuju| T
    W -->|Minta revisi| R["Perlu revisi"]
    R --> A
    T --> D["Jelajah Data &<br/>Executive Dashboard"]
```

Dashboard hanya membaca data yang sudah terbit. Unggahan baru untuk tanggal yang sama menggantikan versi lama.

---

## Modul per Departemen

Halaman departemen langsung membuka modul terkait. Setiap modul memiliki tab **Dashboard** (grafik) dan **Kontrol** (input dan persetujuan).

```mermaid
flowchart TD
    L([Login]) --> R{Departemen?}
    R -->|Engineering · ENG| P["POMEC Control"]
    R -->|Food & Beverage · FNB| W["Wastage Report<br/>Lost & Breakage"]
    R -->|Finance · FIN| F["Receiving Analysis"]
    P & W & F --> A["Pipeline Persetujuan<br/>Staf → HOD → GM"]
```

> [!TIP]
> Formulir laporan departemen manual dinonaktifkan (`HOTEL_MANUAL_REPORTS=false`). Laporan lama tetap dapat dilihat dan direview.

---

## Quick Start

**Prasyarat:** PHP `8.3+`, Composer, Node.js, MySQL `8` (atau SQLite). Pada lingkungan Windows, disarankan menggunakan **Laragon**.

```bash
# 1. Install dependency
composer install
npm install

# 2. Siapkan environment
cp .env.example .env
php artisan key:generate
#    → isi koneksi database & (opsional) CHATBOT_PROVIDER di .env

# 3. Migrasi & seed data awal
php artisan migrate --seed

# 4. Build aset & jalankan server
npm run build
php artisan serve
```

> [!TIP]
> Untuk development dengan hot reload, jalankan `npm run dev` berdampingan dengan `php artisan serve`.

<details>
<summary><b>Perintah Artisan khusus aplikasi</b></summary>

| Perintah | Fungsi |
|---|---|
| `php artisan pomec:cleanup-temp` | Hapus file preview POMEC yang kedaluwarsa (dijadwalkan via Scheduler) |
| `php artisan pomec:sync-reports` | Sinkronkan data POMEC ke `department_reports` |
| `php artisan chatbot:eval` | Evaluasi kualitas jawaban Bernie terhadap fixture |
| `php artisan chatbot:prune` | Hapus riwayat chat melewati masa retensi |

</details>

---

## Testing & Quality Gates

```bash
php artisan test        # unit & feature test (provider AI dipaksa `local` di phpunit.xml)
php artisan chatbot:eval  # opsional: evaluasi LLM live, lihat docs/chatbot.md
./vendor/bin/pint       # format kode PHP
```

Cakupan test meliputi workflow Staf → HOD → GM, PMS Report, modul operasional, RBAC, dan Chatbot.

> [!IMPORTANT]
> Test PMS Report membaca file contoh Power Pro di `docs/Daily Report Revenue/`, `docs/Room Static/`, dan `docs/Receiving/`. File tersebut berisi data operasional asli hotel sehingga **tidak disertakan dalam repositori**; silakan minta salinan kepada tim terkait dan tempatkan pada direktori tersebut.

---

## Tech Stack

<table>
<tr>
<td valign="top" width="50%">

**Backend**

| Tool | Versi | Peran |
|---|---|---|
| PHP | `8.3` | Runtime |
| Laravel | `13.43` | Routing, ORM, Auth, Scheduler |
| PhpSpreadsheet | `5.11` | Impor/ekspor Excel |
| Laravel Dompdf | `3.1` | Ekspor PDF |
| MySQL / SQLite | `8.4` / — | Produksi / dev & test |

</td>
<td valign="top" width="50%">

**Frontend**

| Tool | Versi | Peran |
|---|---|---|
| Blade + ES Modules | — | Tampilan & SPA-tab |
| Tailwind CSS | `4.3` | Styling, Light/Dark |
| Vite | `8.3` | Bundler & HMR |
| Chart.js | `4.6` | Grafik analitik & 3D |
| Google Fonts | `public/fonts` | Plus Jakarta Sans, Inter, JetBrains Mono |

</td>
</tr>
<tr>
<td valign="top">

**AI Assistant (Bernie)**

| Komponen | Default |
|---|---|
| Ollama (on-premise) | `qwen3:4b-instruct` |
| Gemini / OpenRouter / OpenAI | `gemini-3.1-flash-lite` |
| Fallback | Keyword + Knowledge Base, circuit breaker |

</td>
<td valign="top">

**Dev Tooling**

| Tool | Versi |
|---|---|
| PHPUnit | `12.5` |
| Laravel Pint | `1.32` |
| Faker · Mockery | `1.23` · `1.6` |
| Concurrently · Pail · Collision | `10.0` · `1.2` · `8.6` |
| Laragon · VS Code · Antigravity | — |

</td>
</tr>
</table>

---

## Deployment Produksi

Lihat **[DEPLOYMENT.md](DEPLOYMENT.md)** untuk prasyarat server, checklist keamanan HTTPS/VLAN, hardening `APP_ENV=production`, penjadwalan `pomec:cleanup-temp`, dan prosedur backup.

Dokumentasi tambahan:
- [docs/chatbot.md](docs/chatbot.md) — konfigurasi & evaluasi Bernie

---

## Panduan Kerja Tim di GitHub

> [!IMPORTANT]
> Branch `main` **harus selalu stabil dan siap dijalankan**. Kerjakan setiap fitur maupun perbaikan bug pada branch terpisah, lalu gabungkan melalui **Pull Request**.

### Alur Kerja

```mermaid
gitGraph
    commit id: "main terbaru"
    branch feat/nama-fitur
    checkout feat/nama-fitur
    commit id: "feat: ..."
    commit id: "fix: ..."
    checkout main
    commit id: "pembaruan tim"
    checkout feat/nama-fitur
    merge main id: "merge origin/main"
    checkout main
    merge feat/nama-fitur id: "PR di-merge"
```

### 1. Penamaan Branch & Commit

| Tujuan | Branch | Commit | Contoh |
|---|---|---|---|
| Fitur baru | `feat/<nama>` | `feat: ...` | `feat/ekspor-audit-csv` |
| Perbaikan bug | `fix/<nama>` | `fix: ...` | `fix/tombol-darkmode-login` |
| Refactoring kode/UI | `refactor/<bagian>` | `refactor: ...` | `refactor/warna-darkmode` |
| Dokumentasi | `docs/<bagian>` | `docs: ...` | `docs/panduan-tim-github` |

### 2. Alur Kerja Harian

```bash
# 1. Mulai dari branch main terbaru, buat branch baru (jangan bekerja langsung di main)
git checkout main && git pull origin main
git checkout -b feat/nama-fitur

# 2. Simpan perubahan secara bertahap (periksa status terlebih dahulu)
git status
git add .
git commit -m "feat: jelaskan singkat perubahan yang dibuat"

# 3. Sinkronkan pembaruan terbaru sebelum push — selesaikan conflict secara lokal
git fetch origin
git merge origin/main

# 4. Pastikan build dan seluruh test lulus
npm run build
php artisan test

# 5. Push branch dan buat Pull Request
git push -u origin feat/nama-fitur
```

Di GitHub: buka **Compare & pull request**, minta minimal 1 rekan tim untuk review, lakukan **Merge**, lalu hapus branch yang sudah selesai.

### 3. Pencegahan Konflik Kode

| Area | Aturan |
|---|---|
| **Migration** | **Jangan mengubah** migration lama yang sudah masuk ke `main`. Buat file baru dengan `php artisan make:migration ...`. |
| **File rawan konflik** | Koordinasikan dengan tim sebelum mengubah `routes/web.php`, `resources/js/workspace.js`, `resources/css/app.css`, atau `resources/views/workspace/index.blade.php`. |
| **File sensitif/sementara** | **Jangan commit atau push** `.env`, API key, `database/*.sqlite*`, `public/hot`, `public/build`, `storage/logs/*.log`, `vendor/`, `node_modules/`, dan laporan Excel asli hotel (repositori ini bersifat publik). |
| **Package baru** | Setelah menjalankan `composer require` atau `npm install`, **commit** `composer.lock` / `package-lock.json`. |

### 4. Penanganan Merge Conflict

<details>
<summary><b>Langkah penyelesaian</b> (klik untuk membuka)</summary>

1. Jalankan `git status` untuk melihat file berstatus *both modified*.
2. Buka file terkait di editor, lalu cari penanda `<<<<<<<`, `=======`, `>>>>>>>`.
3. Pilih kode yang akan dipertahankan (perubahan lokal, perubahan dari `main`, atau gabungan keduanya), lalu **hapus seluruh penanda conflict**.
4. Verifikasi dan selesaikan proses merge:
   ```bash
   npm run build && php artisan test
   git add .
   git commit -m "fix: selesaikan conflict dengan main"
   git push
   ```

Jika perlu membatalkan proses merge di tengah jalan, jalankan `git merge --abort` untuk kembali ke kondisi sebelum merge.

</details>

---

<div align="center">
<sub>Swiss-Belhotel Waterfront Makassar · Internal use only</sub>
</div>
