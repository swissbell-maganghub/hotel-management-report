<div align="center">

# 🏨 Hotel Management Report System

**Swiss-Belhotel Waterfront Makassar**

Sistem pelaporan internal antar-departemen dengan alur persetujuan **Staf → HOD → GM**,<br>
monitoring utilitas **POMEC**, **F&B Wastage Report**, audit trail, dan asisten AI **Bernie**.

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-8-646CFF?logo=vite&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-4-FF6384?logo=chartdotjs&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)
![Tests](https://img.shields.io/badge/tests-PHPUnit_12-366488)

[Fitur](#-fitur-utama) ·
[Arsitektur](#-arsitektur-sistem) ·
[Alur Persetujuan](#-alur-persetujuan-laporan) ·
[Quick Start](#-quick-start) ·
[Tech Stack](#-tech-stack) ·
[Panduan Tim](#-panduan-kerja-tim-di-github)

</div>

---

## 📑 Daftar Isi

1. [Fitur Utama](#-fitur-utama)
2. [Peran Pengguna (RBAC)](#-peran-pengguna-rbac)
3. [Arsitektur Sistem](#-arsitektur-sistem)
4. [Alur Persetujuan Laporan](#-alur-persetujuan-laporan)
5. [Modul per Departemen](#-modul-per-departemen)
6. [Quick Start](#-quick-start)
7. [Testing & Quality Gates](#-testing--quality-gates)
8. [Tech Stack](#-tech-stack)
9. [Deployment Produksi](#-deployment-produksi)
10. [Panduan Kerja Tim di GitHub](#-panduan-kerja-tim-di-github)

---

## ✨ Fitur Utama

| | Fitur | Ringkasan |
|:-:|---|---|
| 📋 | **Laporan Departemen** | Template tabel dinamis per departemen, lampiran, filter & pencarian, ekspor Excel (`.xlsx`) dan PDF. |
| ⚡ | **POMEC Control** | Modul Engineering: impor Excel (preview → commit) atau input manual listrik LWBP/WBP & air, grafik tren, ekspor PDF/Excel. |
| 🍽️ | **F&B Wastage Report** | Modul F&B: tab bulanan, input harian, impor Excel, grafik food waste, riwayat revisi, ekspor bulanan/per record/lengkap. |
| ✅ | **Persetujuan 3 Tingkat** | Semua laporan (termasuk POMEC & Wastage) melewati satu pipeline: Staf → HOD → GM. |
| 📊 | **Executive Dashboard** | Matriks kepatuhan lintas departemen, operational pulse, dan grafik analitik untuk GM. |
| 🛡️ | **Audit Trail** | Log terfilter (Auth, RBAC, Reports, POMEC, Wastage, Topology, Chatbot, Templates, Database), inspeksi JSON, ekspor CSV. |
| 🤖 | **Bernie AI Assistant** | Asisten *read-only* sesuai RBAC: Knowledge Base + LLM (Ollama / Gemini / OpenRouter / OpenAI / `local`) dengan circuit breaker. |
| 🌗 | **Light & Dark Mode** | Light default, toggle Obsidian Dark Mode di semua halaman termasuk grafik. |

---

## 👥 Peran Pengguna (RBAC)

| Peran | Halaman Utama | Hak Akses |
|---|---|---|
| **General Manager (GM)** | Executive Dashboard (`/?tab=dashboard`) | Melihat semua departemen, menyetujui / mengembalikan laporan final, topologi *read-only*. |
| **Head of Department (HOD)** | Halaman departemen | Mereview laporan staf, mengembalikan untuk revisi, meneruskan ke GM. Mendukung delegasi multi-departemen. |
| **Staf** | Halaman departemen | Membuat draft, mengirim laporan, memperbaiki laporan yang dikembalikan. |
| **IT Administrator** | System Overview | User & sesi, matriks RBAC, template laporan, backup database, topologi & health check, Audit Trail, Knowledge Base AI. |

> [!NOTE]
> Pengguna *read-only* hanya melihat data Wastage yang sudah **approved**. Pengguna *input-only* bisa menambah entri harian tetapi tidak bisa menghapus atau menyetujui.

---

## 🏗️ Arsitektur Sistem

```mermaid
flowchart LR
    subgraph Client["🖥️ Browser"]
        UI["Blade + Tailwind<br/>workspace.js · Chart.js"]
    end

    subgraph App["⚙️ Laravel 13"]
        direction TB
        C["Controllers<br/>Workspace · DepartmentReport<br/>Pomec · WastageReport<br/>Admin · Topology · Chatbot"]
        S["Services<br/>DepartmentReportService<br/>PomecExcelService · WastageExcelService<br/>ExportService · ChatbotService<br/>DatabaseBackupService"]
        C --> S
    end

    subgraph Data["💾 Penyimpanan"]
        DB[("MySQL 8<br/>(SQLite dev/test)")]
        FS[["storage/app/private<br/>lampiran · preview · backup"]]
    end

    subgraph AI["🤖 LLM Provider"]
        OL["Ollama (on-premise)"]
        CL["Gemini / OpenRouter / OpenAI"]
    end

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
```

</details>

---

## 🔄 Alur Persetujuan Laporan

Semua laporan — laporan departemen, **POMEC**, dan **Wastage** — memakai satu pipeline status yang sama. Status modul (mis. `WastageReport`) selalu mengikuti baris `department_reports` miliknya, jadi kedua tampilan tidak pernah berbeda.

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

| Status | Arti | Pemegang Bola |
|---|---|---|
| `draft` | Masih disusun, belum dikirim | Staf |
| `submitted` | Terkirim, menunggu HOD | HOD |
| `in_review` | Sedang diperiksa HOD | HOD |
| `returned` | Dikembalikan dengan catatan revisi | Staf |
| `reviewed` | Disetujui HOD, menunggu GM | GM |
| `approved` | **Final** — disetujui GM | — |

Setiap perpindahan status tercatat di `report_histories` dan Audit Trail.

---

## 🧭 Modul per Departemen

Halaman departemen langsung membuka modulnya — tidak ada halaman hub terpisah.

```mermaid
flowchart TD
    L([Login]) --> R{Departemen?}
    R -->|Engineering · ENG| P["⚡ POMEC Control<br/>unggah Excel / input manual<br/>grafik listrik & air"]
    R -->|Food & Beverage · FNB| W["🍽️ Wastage Report<br/>tab bulan · input harian<br/>grafik food waste"]
    R -->|Departemen lain| D["📋 Laporan Departemen<br/>tabel dinamis sesuai template"]
    P & W & D --> A["✅ Pipeline Persetujuan<br/>Staf → HOD → GM"]
```

> [!TIP]
> Laporan modul tidak ditumpuk di tabel laporan departemen — tabel hanya menautkan ringkasan modulnya.

---

## 🚀 Quick Start

**Prasyarat:** PHP `8.3+`, Composer, Node.js, MySQL `8` (atau SQLite). Di Windows paling mudah memakai **Laragon**.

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

## 🧪 Testing & Quality Gates

```bash
php artisan test        # unit & feature test (provider AI dipaksa `local` di phpunit.xml)
php artisan chatbot:eval  # opsional: evaluasi LLM live, lihat docs/chatbot.md
./vendor/bin/pint       # format kode PHP
```

Cakupan test: workflow Staf → HOD → GM, POMEC, Wastage, RBAC, dan Chatbot.

---

## 🧰 Tech Stack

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
| Chart.js | `4.6` | Grafik analitik |
| Google Fonts | — | Plus Jakarta Sans, Inter, JetBrains Mono |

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

## 🌐 Deployment Produksi

Lihat **[DEPLOYMENT.md](DEPLOYMENT.md)** untuk prasyarat server, checklist keamanan HTTPS/VLAN, hardening `APP_ENV=production`, penjadwalan `pomec:cleanup-temp`, dan prosedur backup.

Dokumentasi tambahan:
- [docs/chatbot.md](docs/chatbot.md) — konfigurasi & evaluasi Bernie

---

## 🤝 Panduan Kerja Tim di GitHub

> [!IMPORTANT]
> Branch `main` **harus selalu bersih dan siap jalan**. Kerjakan fitur/bugfix di branch terpisah, lalu gabungkan lewat **Pull Request**.

### Alur kerja

```mermaid
gitGraph
    commit id: "main terbaru"
    branch feat/nama-fitur
    checkout feat/nama-fitur
    commit id: "feat: ..."
    commit id: "fix: ..."
    checkout main
    commit id: "update teman"
    checkout feat/nama-fitur
    merge main id: "merge origin/main"
    checkout main
    merge feat/nama-fitur id: "PR di-merge"
```

### 1. Penamaan branch & commit

| Tujuan | Branch | Commit | Contoh |
|---|---|---|---|
| Fitur baru | `feat/<nama>` | `feat: ...` | `feat/ekspor-audit-csv` |
| Perbaiki bug | `fix/<nama>` | `fix: ...` | `fix/tombol-darkmode-login` |
| Rapikan kode/tampilan | `refactor/<bagian>` | `refactor: ...` | `refactor/warna-darkmode` |
| Dokumentasi | `docs/<bagian>` | `docs: ...` | `docs/panduan-tim-github` |

### 2. Langkah sehari-hari

```bash
# ① Mulai dari main terbaru, buat branch baru (jangan coding langsung di main)
git checkout main && git pull origin main
git checkout -b feat/nama-fitur

# ② Simpan pekerjaan bertahap (cek status dulu)
git status
git add .
git commit -m "feat: jelaskan singkat apa yang dibuat"

# ③ Tarik update teman sebelum upload — conflict diselesaikan di laptop sendiri
git fetch origin
git merge origin/main

# ④ Pastikan build & test hijau
npm run build
php artisan test

# ⑤ Upload & buat Pull Request
git push -u origin feat/nama-fitur
```

Di GitHub: **Compare & pull request** → minta minimal 1 rekan review → **Merge** → hapus branch.

### 3. Hindari saling timpa kode

| Bagian | Aturan |
|---|---|
| 🗄️ **Migration** | **Jangan edit** migration lama yang sudah di `main`. Buat file baru: `php artisan make:migration ...` |
| 🔀 **File rawan bentrok** | Kabari tim sebelum mengubah `routes/web.php`, `resources/js/workspace.js`, `resources/css/app.css`, `resources/views/workspace/index.blade.php` |
| 🔒 **File rahasia/sementara** | **Jangan upload** `.env`, API key, `database/*.sqlite*`, `public/hot`, `public/build`, `storage/logs/*.log`, `vendor/`, `node_modules/` |
| 📦 **Package baru** | Setelah `composer require` / `npm install`, **commit** `composer.lock` / `package-lock.json` |

### 4. Mengatasi merge conflict

<details>
<summary><b>Langkah penyelesaian</b> (klik untuk membuka)</summary>

1. `git status` → lihat file bertanda *both modified*.
2. Buka di VS Code / Antigravity, cari penanda `<<<<<<<`, `=======`, `>>>>>>>`.
3. Pilih kode yang dipakai (milikmu, milik teman, atau gabungan), lalu **hapus semua penanda**.
4. Verifikasi dan selesaikan:
   ```bash
   npm run build && php artisan test
   git add .
   git commit -m "fix: selesaikan conflict dengan main"
   git push
   ```

Ragu di tengah jalan? `git merge --abort` untuk kembali ke kondisi sebelum merge.

</details>

---

<div align="center">
<sub>Swiss-Belhotel Waterfront Makassar · Internal use only</sub>
</div>
