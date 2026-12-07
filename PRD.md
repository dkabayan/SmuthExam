# Product Requirements Document (PRD)
**Nama Proyek:** SmuthExam — Multi-Platform Safe Exam Browser & Moodle Plugin  
**Versi:** 1.0  
**Target Platform:** Windows (Desktop), Android (Mobile), Moodle LMS (Server Plugin)  
**Tech Stack Utama:** Rust (Tauri v2), WebView2, Kotlin/Android SDK, PHP (Moodle Quiz Access Rule)

---

## 1. Ringkasan Produk (Product Overview)

### 1.1 Latar Belakang
Aplikasi Safe Exam Browser (SEB) resmi tidak menyediakan dukungan untuk perangkat Android. Untuk menyelenggarakan ujian berbasis Moodle secara seragam di perangkat Windows dan Android tanpa bergantung pada aplikasi pihak ketiga, diperlukan ekosistem ujian mandiri (*full custom*) yang ringan, aman, dan terintegrasi langsung dengan server Moodle.

### 1.2 Tujuan Utama
1. Menyediakan aplikasi peramban ujian (*exam browser*) multi-platform (Windows & Android) dari satu *codebase* utama berbasis Rust (Tauri v2).
2. Mengunci perangkat siswa (*Kiosk / Lockdown Mode*) selama ujian berlangsung untuk mencegah kecurangan (berpindah aplikasi, *screenshot*, *screen recording*, dan pintasan sistem).
3. Membangun *plugin* Moodle mandiri (`quizaccess_smuthexam`) yang memblokir akses kuis dari browser umum (Chrome, Firefox, Safari, dll.) dan hanya mengizinkan akses dari aplikasi SmuthExam.

### 1.3 Target Pengguna
* **Siswa (Peserta Ujian):** Mengakses dan mengerjakan kuis Moodle melalui aplikasi SmuthExam di Windows atau Android.
* **Guru / Pembuat Soal:** Mengaktifkan opsi pembatasan SmuthExam pada pengaturan kuis di Moodle.
* **Admin IT / Proktor:** Mengelola *secret token*, mendistribusikan aplikasi (.exe / .apk), dan memegang PIN keluar darurat (*exit password*).

---

## 2. Arsitektur Sistem & Tech Stack

| Komponen | Teknologi | Fungsi Utama |
| :--- | :--- | :--- |
| **Core Client** | Rust + Tauri v2 | *Core engine*, manajemen konfigurasi, *routing* URL, dan *build* multi-platform. |
| **Windows Client** | WebView2 + `windows-rs` | Rendering halaman Moodle, mode *fullscreen*, dan *low-level keyboard hooking*. |
| **Android Client** | Android WebView + Kotlin Bridge | Rendering halaman Moodle, *Screen Pinning* (`startLockTask`), dan blokir layar (`FLAG_SECURE`). |
| **Server Integration** | PHP (Moodle `quizaccess` Plugin) | Validasi identitas klien pada setiap *request* halaman kuis Moodle. |

---

## 3. Mekanisme Keamanan & Handshake

Untuk menjamin kompatibilitas penuh di Windows dan Android (termasuk saat *redirect* login, *submit* form POST, dan AJAX Moodle):
1. **Lapisan 1 — Custom User-Agent:** Aplikasi SmuthExam menyisipkan *token* rahasia ke dalam *User-Agent* WebView (contoh: `Mozilla/5.0 ... SmuthExam/1.0 (Token: <SECRET_KEY>)`).
2. **Lapisan 2 — Custom HTTP Header (Opsional/Tambahan):** Pada *initial request* (dan setiap *request* di Windows WebView2), aplikasi menyisipkan header `X-Exam-App-Token: <SECRET_KEY>`.
3. **Validasi Server:** Plugin Moodle memeriksa kecocokan `<SECRET_KEY>` pada `$_SERVER['HTTP_USER_AGENT']` (dan/atau header). Jika tidak cocok, akses ke tombol *Start Attempt* diblokir total di level PHP.

---

## 4. Kebutuhan Fungsional (Functional Requirements)

### 4.1 Fitur Inti Aplikasi Klien (Windows & Android)
* **FR-01 (URL Locking):** Aplikasi hanya dapat mengakses domain/IP server Moodle yang telah ditentukan pada konfigurasi. Navigasi ke domain eksternal diblokir.
* **FR-02 (Minimalist Toolbar):** Menyediakan *toolbar* tipis di bagian atas yang hanya berisi: tombol *Reload*, indikator status jaringan (Online/Offline), indikator baterai, jam lokal, dan tombol *Exit*.
* **FR-03 (Exit Protection):** Tombol *Exit* tidak langsung menutup aplikasi, melainkan meminta konfirmasi (atau input PIN Proktor) untuk mencegah siswa keluar secara tidak sengaja maupun sengaja.
* **FR-04 (Clear Session on Exit & Startup):** Saat aplikasi ditutup, seluruh *cache*, *cookies*, dan *session* login Moodle otomatis dihapus. Pembersihan yang sama juga dijalankan saat aplikasi **dibuka** untuk mengantisipasi *crash* atau *force-kill*.

### 4.2 Fitur Lockdown Khusus Windows
* **FR-05 (Absolute Fullscreen):** Jendela aplikasi berjalan dalam mode `fullscreen: true`, `alwaysOnTop: true`, `decorations: false`, dan menyembunyikan *Taskbar*.
* **FR-06 (Keyboard Hooking):** Menggunakan Windows API (`SetWindowsHookExW` dengan `WH_KEYBOARD_LL`) untuk memblokir pintasan: `Alt+Tab`, `Alt+F4`, `Ctrl+Esc`, `Win Key` (kiri & kanan), `Ctrl+Shift+Esc`, dan `PrintScreen`.
* **FR-07 (Blokir DevTools & Klik Kanan):** Menonaktifkan *context menu* (klik kanan), `F12`, `Ctrl+Shift+I`, dan `Ctrl+U` pada WebView2.

### 4.3 Fitur Lockdown Khusus Android
* **FR-08 (Screen Pinning / Kiosk Mode):** Memanggil `startLockTask()` saat aplikasi aktif untuk mengunci tombol *Home*, *Recent Apps*, dan *navigation bar*.
* **FR-09 (Anti-Screenshot & Screen Record):** Menerapkan `WindowManager.LayoutParams.FLAG_SECURE` agar layar tidak dapat di-*screenshot*, direkam, atau dibagikan (*screen share*).
* **FR-10 (Blokir Split-Screen & Floating Window):** Mengatur `android:resizeableActivity="false"` pada `AndroidManifest.xml` untuk mencegah mode layar terbagi.
* **FR-11 (Deteksi Keluar Fokus):** Jika siswa berhasil memaksa keluar dari *Screen Pinning* atau meminimalkan aplikasi, aplikasi menampilkan peringatan dan/atau me-reset sesi.

### 4.4 Fitur Plugin Moodle (`quizaccess_smuthexam`)
* **FR-12 (Global Admin Settings):** Halaman pengaturan admin Moodle untuk mengubah `Secret Token` secara terpusat tanpa perlu mengedit kode PHP.
* **FR-13 (Per-Quiz Toggle):** Menambahkan opsi *dropdown* / *checkbox* **"Wajibkan Aplikasi SmuthExam"** (Ya/Tidak) pada formulir pengaturan setiap kuis.
* **FR-14 (Access Enforcement):** Memblokir halaman `view.php`, `attempt.php`, `summary.php`, `processattempt.php`, dan `review.php` kuis jika validasi token gagal, serta menampilkan pesan peringatan yang jelas bagi siswa.

### 4.5 Deteksi & Pencatatan Keluar Aplikasi (Violation Counter)

**Sisi Aplikasi Klien**
* **FR-15 (Deteksi Keluar Fokus):** Aplikasi mendeteksi setiap kali siswa meninggalkan aplikasi selama attempt berlangsung.
  * **Windows:** `WindowEvent::Focused(false)` (Tauri) + `SetWinEventHook(EVENT_SYSTEM_FOREGROUND)` untuk mengetahui aplikasi lain yang menjadi *foreground*.
  * **Android:** `onPause()` / `onStop()`, `onWindowFocusChanged(false)`, dan pengecekan `ActivityManager.getLockTaskModeState()` untuk mendeteksi *Screen Pinning* dilepas.
  * Data yang dicatat: jenis event (`focus_lost`, `unpinned`, `minimized`), waktu keluar, durasi di luar aplikasi (detik), dan platform.
* **FR-16 (Filter False Positive):** Dialog internal aplikasi (modal PIN *Exit*, konfirmasi) tidak dihitung. Kehilangan fokus di bawah *grace period* (default 1 detik, dapat diatur) diabaikan.
* **FR-17 (Pengiriman Log ke Moodle):** Aplikasi menyisipkan JavaScript ke halaman attempt untuk memanggil *external function* `quizaccess_smuthexam_log_violation` (dengan `sesskey` dan `attemptid`). Jika *offline*, log disimpan dalam antrean lokal dan dikirim ulang saat jaringan kembali.
* **FR-18 (Heartbeat):** Selama attempt, aplikasi mengirim *heartbeat* ke Moodle setiap 30 detik. Jika server tidak menerima *heartbeat* lebih dari batas waktu (default 90 detik), attempt ditandai sebagai *suspicious*.
* **FR-19 (Feedback Siswa):** Saat siswa kembali ke aplikasi, tampil *banner* peringatan berisi jumlah pelanggaran, contoh: *"Anda telah keluar aplikasi 2 dari 3 kali yang diizinkan."*

**Sisi Plugin Moodle**
* **FR-20 (Penyimpanan Log):** Setiap pelanggaran disimpan di tabel `quizaccess_smuthexam_log`. Perhitungan jumlah pelanggaran **dilakukan di server**, bukan di klien, sehingga tidak dapat dimanipulasi.
* **FR-21 (Batas Pelanggaran per Kuis):** Pengaturan kuis ditambah:
  * **Maks. keluar aplikasi** (angka, `0` = tidak dibatasi).
  * **Aksi saat batas tercapai:** `Peringatan saja` / `Kunci attempt` / `Auto-submit`.
* **FR-22 (Penguncian Attempt):** Jika aksi = *Kunci attempt*, `prevent_access()` menolak akses lanjutan dengan pesan *"Attempt dikunci. Hubungi pengawas."* sampai proktor melakukan *reset*.
* **FR-23 (Laporan Pelanggaran):** Halaman *report* per kuis (menu *Quiz administration → Results → SmuthExam Log*) berisi: nama siswa, jumlah keluar, total durasi, status (normal/terkunci/*suspicious*), detail log per event, serta ekspor CSV/Excel.
* **FR-24 (Reset oleh Proktor):** Tombol **Reset / Buka Kunci** pada laporan untuk membuka kembali attempt yang terkunci (dicatat di Moodle *event log*).
* **FR-25 (Capability & Event):** Menambahkan *capability* `quizaccess/smuthexam:viewreport` dan `quizaccess/smuthexam:resetviolation`, serta Moodle *event* `violation_logged` dan `violation_reset` untuk audit.

### 4.6 Fitur Lanjutan Plugin Moodle

**P0 — Keamanan & Kesiapan Produksi**
* **FR-26 (Backup & Restore):** Plugin mengimplementasikan `backup/moodle2/backup_quizaccess_smuthexam_subplugin.class.php` dan `restore_...` agar pengaturan SmuthExam ikut tersalin saat kuis/course di-*duplicate*, di-*backup*, atau di-*restore*.
* **FR-27 (Penutupan Jalur Web Service):** Validasi token juga berlaku untuk jalur Web Service (`mod_quiz_start_attempt`, `mod_quiz_get_attempt_data`, `mod_quiz_process_attempt`, dll.). Akses dari Moodle Mobile App atau klien WS lain ke kuis bertanda SmuthExam ditolak.
* **FR-28 (Device Binding per Attempt):** Aplikasi mengirim *device ID* (hash). Plugin menyimpan *device ID* pada awal attempt; akses attempt yang sama dari perangkat lain ditolak dengan pesan *"Attempt ini terikat pada perangkat lain. Hubungi pengawas."* (mencegah joki / pengerjaan paralel). Upaya akses dari perangkat lain dicatat sebagai event `device_mismatch` dan muncul di *dashboard* proktor.
* **FR-28a (Reset Device Binding oleh Proktor):** Untuk kasus sah (perangkat rusak, baterai habis, pindah komputer lab), proktor dapat melepas ikatan perangkat:
  * **Lokasi tombol:** halaman Laporan (`report.php`) dan *Live Dashboard* (`dashboard.php`) — tombol **Reset Perangkat** per siswa, serta aksi massal untuk beberapa siswa sekaligus.
  * **Informasi sebelum reset:** perangkat terikat (platform, versi app, waktu *binding*), serta perangkat yang mencoba masuk (jika ada `device_mismatch`).
  * **Alasan wajib:** proktor memilih/mengisi alasan (*Perangkat rusak* / *Pindah perangkat* / *Lainnya: ...*) sebelum konfirmasi.
  * **Perilaku setelah reset:** `deviceid` pada attempt dikosongkan; perangkat **berikutnya** yang membuka attempt akan terikat otomatis. Jawaban, timer, dan jumlah pelanggaran attempt **tidak berubah**. Sesi di perangkat lama otomatis ditolak pada *request* berikutnya.
  * **Opsi tambahan:** *checkbox* **"Sekaligus buka kunci attempt"** jika attempt juga sedang terkunci karena pelanggaran.
  * **Hak akses:** *capability* baru `quizaccess/smuthexam:resetdevice` (default: *Teacher*, *Manager*).
  * **Audit:** setiap reset dicatat di tabel `quizaccess_smuthexam_devicelog` dan memicu Moodle *event* `device_reset` (siapa, kapan, siswa, perangkat lama, alasan). Riwayat reset tampil di detail laporan siswa.
  * **Batas (opsional):** admin dapat mengatur maks. reset perangkat per attempt (default `0` = tidak dibatasi); jika terlampaui, reset hanya dapat dilakukan oleh *Manager*.
* **FR-29 (Versi Minimum Aplikasi):** Admin mengatur versi minimum SmuthExam. Plugin membaca `SmuthExam/x.y` dari User-Agent; versi di bawah minimum ditolak dengan pesan *"Perbarui aplikasi SmuthExam ke versi terbaru."*
* **FR-30 (Token per Kuis — Opsional):** Selain token global, guru dapat mengaktifkan kunci khusus kuis yang diturunkan dari `HMAC(secret, quizid)`, sehingga kebocoran satu kuis tidak memengaruhi kuis lain.

**P1 — Fitur Proktor**
* **FR-31 (Live Monitoring Dashboard):** Halaman `dashboard.php` per kuis dengan *polling* AJAX (default 10 detik) yang menampilkan: siswa *online/offline*, *heartbeat* terakhir, jumlah keluar aplikasi, platform, dan status (normal / terkunci / *suspicious*). Aksi cepat: *Reset*, *Lepas device*, *Kirim pesan*.
* **FR-32 (Notifikasi Proktor):** Mengirim Moodle *Message* / notifikasi *popup* ke pengguna dengan *capability* `viewreport` saat attempt terkunci atau ditandai *suspicious*.
* **FR-33 (Exit PIN Terpusat):** PIN keluar diatur per kuis atau per sesi di Moodle (disimpan dalam bentuk *hash*) dan dikirim ke aplikasi melalui *external function*; tidak di-*hardcode* di binary dan dapat diganti setiap sesi.
* **FR-34 (Generator Config `.smuth` + QR Code):** Admin dapat mengunduh file konfigurasi terenkripsi (URL Moodle, token, *hash* PIN, kebijakan) dan menampilkan QR Code untuk di-*scan* aplikasi Android, sehingga perubahan konfigurasi tidak memerlukan *rebuild* aplikasi.
* **FR-35 (Broadcast Pesan):** Proktor dapat mengirim pengumuman (contoh: *"Sisa waktu 10 menit"*) yang ditampilkan sebagai *banner* di aplikasi siswa (diambil bersamaan dengan *heartbeat*).
* **FR-36 (Aksi Massal & Filter Grup):** Laporan dan *dashboard* mendukung filter per grup/kelas serta *reset* / buka kunci massal.

**P2 — Kemudahan & Tata Kelola**
* **FR-37 (Default Setting Tingkat Site):** Admin dapat mengatur nilai *default* (wajib SmuthExam, maks. keluar aplikasi, aksi) untuk setiap kuis baru.
* **FR-38 (Halaman Blokir Informatif):** Saat kuis dibuka dari browser biasa, tampil halaman berisi alasan pemblokiran, tombol unduh `.exe` / `.apk` (URL diatur admin), dan panduan singkat.
* **FR-39 (Retensi Log):** *Scheduled task* `cleanup_logs` menghapus log pelanggaran yang lebih lama dari periode retensi (default 365 hari, dapat diatur admin).
* **FR-40 (Integrasi Laporan Hasil Kuis):** Jumlah keluar aplikasi ditampilkan sebagai kolom tambahan atau tautan pada laporan *Grades/Responses* kuis.
* **FR-41 (Statistik Pelanggaran):** Ringkasan per kuis: rata-rata pelanggaran, distribusi per siswa, dan grafik waktu kejadian.
* **FR-42 (Deteksi Konflik SEB):** Menampilkan peringatan pada form kuis jika `quizaccess_seb` dan SmuthExam diaktifkan bersamaan.

**P3 — Opsional**
* **FR-43 (Snapshot Webcam):** Pengambilan foto berkala dari kamera perangkat selama attempt. Wajib persetujuan eksplisit siswa/orang tua dan tercakup dalam Privacy API.
* **FR-44 (Pembatasan IP/Subnet):** Daftar IP/subnet yang diizinkan per kuis (contoh: jaringan lab sekolah) sebagai lapisan tambahan.

---

## 5. Kebutuhan Non-Fungsional (Non-Functional Requirements)

* **Ukuran Binary:** Aplikasi Windows (`.exe`/installer) maksimal 15 MB; aplikasi Android (`.apk`) maksimal 25 MB.
* **Kompatibilitas OS:**
  * Windows 10 (build 1809+) dan Windows 11 (64-bit) dengan WebView2 Runtime.
  * Android 8.0 (Oreo / API 26) ke atas.
* **Kompatibilitas Moodle:** Mendukung Moodle versi 4.1 LTS hingga versi terbaru (PHP 8.1+).
* **Performa:** Penggunaan RAM aplikasi klien tidak melebihi penggunaan standar satu tab browser modern (< 300 MB saat *idle* di halaman kuis).

---

## 6. Alur Pengguna (User Flows)

### 6.1 Alur Guru / Admin
1. Admin menginstal plugin `quizaccess_smuthexam` di `/mod/quiz/accessrule/smuthexam/` dan mengisi `Secret Token` di *Site Administration*.
2. Guru membuat kuis di Moodle -> membuka bagian **Extra restrictions on attempts** -> mengaktifkan **Wajibkan Aplikasi SmuthExam** -> mengisi **Maks. keluar aplikasi** dan **Aksi saat batas tercapai** -> Simpan.
3. Selama/sesudah ujian, guru/proktor membuka **SmuthExam Log** untuk memantau jumlah keluar aplikasi dan melakukan **Reset** bila perlu.

### 6.2 Alur Siswa
1. Siswa membuka aplikasi SmuthExam di Windows atau Android.
2. Aplikasi otomatis masuk ke mode *Lockdown* dan memuat halaman login Moodle.
3. Siswa login dan membuka kuis -> Moodle memvalidasi token -> tombol **Attempt quiz** muncul.
4. Jika siswa keluar aplikasi saat attempt -> aplikasi mencatat dan mengirim log -> saat kembali, tampil *banner* jumlah pelanggaran. Jika batas tercapai -> attempt diperingatkan / dikunci / di-*auto-submit* sesuai pengaturan kuis.
5. Setelah selesai dan menekan *Submit all and finish*, siswa menekan tombol **Exit**, memasukkan PIN keluar (atau konfirmasi), dan aplikasi menghapus *session* lalu tertutup.

### 6.3 Alur Deteksi Keluar Aplikasi

```mermaid
sequenceDiagram
  participant S as Siswa
  participant A as App SmuthExam
  participant M as Moodle Plugin
  S->>A: Keluar app (Alt+Tab / Home / Unpin)
  A->>A: Catat waktu keluar
  S->>A: Kembali ke app
  A->>A: Hitung durasi, cek grace period
  A->>M: log_violation(attemptid, type, duration)
  M->>M: Simpan log, hitung total di server
  alt total >= maxviolations
    M-->>A: action = lock / autosubmit
    A->>S: Attempt dikunci, hubungi pengawas
  else
    M-->>A: count = n
    A->>S: Banner peringatan n/max
  end
```

### 6.4 Alur Device Binding & Reset Perangkat oleh Proktor

**A. Keputusan akses attempt (server-side, di `prevent_access()`)**

```mermaid
flowchart TD
  A["Siswa buka attempt via SmuthExam"] --> B{"Token valid?"}
  B -- Tidak --> X1["Tolak: halaman blokir FR-38"]
  B -- Ya --> C{"Versi app >= minimum?"}
  C -- Tidak --> X2["Tolak: perbarui aplikasi"]
  C -- Ya --> D{"deviceid attempt kosong?"}
  D -- Ya --> E["Bind: simpan deviceid, platform, appversion"]
  E --> L1["devicelog action=bind"]
  L1 --> OK["Izinkan akses attempt"]
  D -- Tidak --> F{"deviceid sama?"}
  F -- Ya --> G{"Attempt terkunci pelanggaran?"}
  G -- Tidak --> OK
  G -- Ya --> X3["Tolak: attempt dikunci, hubungi pengawas"]
  F -- Tidak --> H["devicelog action=mismatch + event device_mismatch"]
  H --> N["Notifikasi proktor + tampil di dashboard"]
  N --> X4["Tolak: attempt terikat perangkat lain"]
```

**B. Proses reset oleh proktor**

```mermaid
flowchart TD
  P1["Proktor buka Laporan / Live Dashboard"] --> P2{"Punya capability resetdevice?"}
  P2 -- Tidak --> PX1["Tombol Reset Perangkat disembunyikan"]
  P2 -- Ya --> P3["Klik Reset Perangkat - per siswa atau massal"]
  P3 --> P4["Tampil info: perangkat terikat + perangkat yang mencoba masuk"]
  P4 --> P5["Isi alasan wajib + opsi Sekaligus buka kunci"]
  P5 --> P6{"Batas reset per attempt terlampaui?"}
  P6 -- Ya --> P7{"Role Manager?"}
  P7 -- Tidak --> PX2["Tolak: hanya Manager yang dapat reset"]
  P7 -- Ya --> P8
  P6 -- Tidak --> P8["Kosongkan deviceid attempt"]
  P8 --> P9{"Opsi buka kunci dicentang?"}
  P9 -- Ya --> P10["locked = 0 + event violation_reset"]
  P9 -- Tidak --> P11
  P10 --> P11["devicelog action=reset + event device_reset"]
  P11 --> P12["Jawaban, timer, jumlah pelanggaran tetap"]
  P12 --> P13["Perangkat berikutnya otomatis ter-bind"]
```

**C. Skenario end-to-end (perangkat siswa rusak)**

```mermaid
sequenceDiagram
  participant S as Siswa
  participant D1 as Perangkat Lama
  participant D2 as Perangkat Baru
  participant M as Moodle Plugin
  participant P as Proktor
  S->>D1: Mulai attempt
  D1->>M: Request + deviceid D1
  M->>M: Bind attempt ke D1
  M-->>D1: Akses diizinkan
  Note over D1: Perangkat rusak / mati
  S->>D2: Login & buka attempt
  D2->>M: Request + deviceid D2
  M->>M: Mismatch, catat devicelog
  M-->>D2: Ditolak, hubungi pengawas
  M-->>P: Notifikasi device_mismatch
  P->>M: Reset Perangkat + alasan
  M->>M: deviceid = kosong, event device_reset
  S->>D2: Reload attempt
  D2->>M: Request + deviceid D2
  M->>M: Bind attempt ke D2
  M-->>D2: Akses diizinkan, lanjut jawaban terakhir
  D1->>M: Request lama (jika hidup kembali)
  M-->>D1: Ditolak, terikat perangkat lain
```

### 6.5 Workflow Seluruh Sistem

**A. Peta Komponen & Aliran Data**

```mermaid
flowchart LR
  subgraph Klien["Aplikasi SmuthExam"]
    W["Windows: Tauri + WebView2 + keyboard hook"]
    AN["Android: Tauri + WebView + LockTask + FLAG_SECURE"]
    CFG["Config .smuth terenkripsi"]
    Q["Antrean log offline"]
  end
  subgraph Moodle["Server Moodle"]
    QZ["mod_quiz: view, attempt, summary, review"]
    RL["quizaccess_smuthexam rule.php"]
    WS["External functions: log_violation, heartbeat, get_exit_pin, dashboard_data"]
    DB[("Tabel smuthexam: setting, log, state, devicelog, broadcast")]
    RP["report.php + dashboard.php"]
    TK["Scheduled task cleanup_logs"]
  end
  subgraph Aktor["Pengguna"]
    S["Siswa"]
    G["Guru"]
    P["Proktor"]
    AD["Admin IT"]
  end
  AD -->|"Install plugin, set token, generate config/QR"| RL
  AD -->|"Distribusi exe/apk + config"| CFG
  CFG --> W
  CFG --> AN
  G -->|"Aktifkan SmuthExam per kuis"| RL
  S --> W
  S --> AN
  W -->|"UA token + header + deviceid"| QZ
  AN -->|"UA token + deviceid"| QZ
  QZ --> RL
  RL --> DB
  W --> Q
  AN --> Q
  Q -->|"Violation + heartbeat"| WS
  WS --> DB
  P --> RP
  RP --> DB
  RP -->|"Reset, buka kunci, broadcast"| WS
  TK --> DB
```

**B. Siklus Hidup End-to-End**

```mermaid
flowchart TD
  subgraph F1["1. Setup - Admin IT"]
    A1["Install quizaccess_smuthexam"] --> A2["Set Secret Token, versi minimum, grace period, retensi, URL download, default kuis"]
    A2 --> A3["Atur capability: viewreport, resetviolation, resetdevice"]
    A3 --> A4["Generate config .smuth + QR"]
    A4 --> A5["Distribusi exe ke lab, apk ke siswa"]
  end
  subgraph F2["2. Persiapan Kuis - Guru"]
    B1["Buat kuis"] --> B2["Aktifkan Wajibkan SmuthExam"]
    B2 --> B3["Set maks. keluar aplikasi, aksi, Exit PIN, token kuis, IP opsional"]
    B3 --> B4["Simpan - setting ikut backup/restore"]
  end
  subgraph F3["3. Hari Ujian - Siswa"]
    C1["Buka app"] --> C2["Clear session startup + load config"]
    C2 --> C3["Masuk Lockdown"]
    C3 --> C4["Login Moodle"]
    C4 --> C5{"Validasi token, versi, device, IP"}
    C5 -- Gagal --> C6["Halaman blokir / pesan error"]
    C5 -- Lolos --> C7["Attempt quiz"]
    C7 --> C8["Kerjakan + heartbeat tiap 30 detik"]
    C8 --> C9["Submit all and finish"]
    C9 --> C10["Exit + PIN"]
    C10 --> C11["Clear session + tutup app"]
  end
  subgraph F4["4. Pengawasan - Proktor"]
    D1["Buka Live Dashboard"] --> D2["Pantau online, heartbeat, pelanggaran, device"]
    D2 --> D3{"Ada kejadian?"}
    D3 -- "Terkunci" --> D4["Reset pelanggaran / buka kunci"]
    D3 -- "Device mismatch" --> D5["Reset perangkat + alasan"]
    D3 -- "Suspicious" --> D6["Cek siswa langsung"]
    D3 -- "Info" --> D7["Broadcast pesan"]
  end
  subgraph F5["5. Pasca Ujian - Guru/Admin"]
    E1["Laporan SmuthExam Log + ekspor CSV"] --> E2["Statistik pelanggaran"]
    E2 --> E3["Integrasi laporan nilai kuis"]
    E3 --> E4["Rotasi token tiap semester"]
    E4 --> E5["cleanup_logs sesuai retensi"]
  end
  F1 --> F2 --> F3
  F3 <--> F4
  F3 --> F5
```

**C. State Aplikasi Klien**

```mermaid
stateDiagram-v2
  [*] --> Startup
  Startup --> LoadConfig: clear cache, cookies, clipboard
  LoadConfig --> ConfigError: config tidak valid
  ConfigError --> [*]
  LoadConfig --> Lockdown: fullscreen, hook, LockTask, FLAG_SECURE
  Lockdown --> Browsing: load login Moodle
  Browsing --> Blocked: token, versi, device, IP ditolak
  Blocked --> Browsing: reload setelah reset proktor
  Browsing --> InAttempt: attempt dimulai
  InAttempt --> FocusLost: Alt+Tab, Home, unpin
  FocusLost --> InAttempt: kembali, kirim log, tampil banner
  FocusLost --> Locked: batas pelanggaran tercapai
  Locked --> InAttempt: proktor buka kunci
  InAttempt --> Offline: jaringan putus
  Offline --> InAttempt: online, flush antrean log
  InAttempt --> Browsing: submit attempt
  Browsing --> ExitPrompt: tombol Exit
  InAttempt --> ExitPrompt: tombol Exit
  ExitPrompt --> Browsing: PIN salah / batal
  ExitPrompt --> Cleanup: PIN benar
  Cleanup --> [*]: clear session, lepas hook dan LockTask
```

**D. Sequence Hari Ujian (Ringkas)**

```mermaid
sequenceDiagram
  participant S as Siswa
  participant A as App SmuthExam
  participant M as Moodle + Plugin
  participant P as Proktor
  S->>A: Buka aplikasi
  A->>A: Clear session, load config, Lockdown
  A->>M: Login (UA token + deviceid)
  S->>A: Buka kuis
  A->>M: view.php
  M->>M: prevent_access: token, versi, device, IP, locked
  M-->>A: Tombol Attempt quiz
  S->>A: Mulai attempt
  A->>M: attempt.php (bind device)
  P->>M: Buka Live Dashboard
  loop Tiap 30 detik
    A->>M: heartbeat
    M-->>A: status + broadcast
  end
  S->>A: Keluar aplikasi
  A->>M: log_violation
  M-->>A: count / lock
  M-->>P: Notifikasi jika lock / suspicious
  P->>M: Reset / buka kunci (jika perlu)
  S->>A: Submit all and finish
  A->>M: processattempt.php
  S->>A: Exit + PIN
  A->>A: Validasi PIN vs hash (cache dari get_exit_pin saat login, tetap jalan offline)
  A->>A: Clear session, tutup
```

---

## 7. Roadmap Pengembangan (Milestones)

> Rencana eksekusi detail per batch (B0–B8) ada di [BATCH_PLAN.md](BATCH_PLAN.md).

| Fase | Fokus Pekerjaan | Deliverable | Estimasi |
| :--- | :--- | :--- | :--- |
| **Fase 1** | **Moodle Plugin** | Plugin `quizaccess_smuthexam` (database XML, admin settings, rule validation). | 2–3 Hari |
| **Fase 1b** | **Violation Counter (Server)** | Tabel log, *external function* `log_violation` & `heartbeat`, pengaturan batas per kuis, laporan + reset, *capability* & *event*. | 3–4 Hari |
| **Fase 1c** | **Plugin Lanjutan (P0–P1)** | Backup/restore, penutupan jalur WS, *device binding*, versi minimum, *live dashboard*, notifikasi, Exit PIN terpusat, generator config/QR, *broadcast*. | 5–7 Hari |
| **Fase 1d** | **Plugin Lanjutan (P2–P3)** | Default site, halaman blokir, retensi log, integrasi laporan, statistik, deteksi konflik SEB, (opsional) webcam & IP. | 3–5 Hari |
| **Fase 2** | **Tauri Core & Windows** | Proyek Tauri v2, injeksi User-Agent, UI toolbar, dan modul `windows-rs` keyboard hook. | 4–5 Hari |
| **Fase 3** | **Android Build** | Inisialisasi `tauri android`, konfigurasi `MainActivity.kt` (`startLockTask`, `FLAG_SECURE`), dan build APK. | 3–4 Hari |
| **Fase 4** | **UAT & Deployment** | Pengujian di berbagai perangkat siswa (Windows 10/11 & berbagai merek HP Android), perbaikan *bug*, dan rilis. | 3 Hari |

---

## 8. Risiko & Mitigasi

| Risiko | Dampak | Strategi Mitigasi |
| :--- | :--- | :--- |
| **False Positive Antivirus di Windows** | Modul *keyboard hook* (`WH_KEYBOARD_LL`) sering dicurigai sebagai *keylogger* oleh Windows Defender. | Lakukan *code signing* pada file `.exe` atau tambahkan folder instalasi ke *exclusion list* di lab komputer sekolah. |
| **Variasi OEM Android (MIUI, ColorOS, dll.)** | Beberapa vendor Android membatasi perilaku *Screen Pinning* atau memunculkan *gesture* khusus. | Lakukan uji coba di perangkat Android populer (Xiaomi, Samsung, Oppo, Vivo) dan tambahkan deteksi `onPause()` untuk mencatat/memperingatkan jika aplikasi kehilangan fokus. |
| **Pemalsuan User-Agent (Spoofing)** | Siswa yang paham teknis dapat mengubah User-Agent di Chrome DevTools jika mengetahui *Secret Token*. | Lakukan *obfuscation* pada string token di dalam binary Rust, rotasi token secara berkala setiap semester, dan kombinasikan dengan *password* kuis dari pengawas. |
| **False Positive Deteksi Keluar** | Notifikasi sistem, dialog baterai lemah, atau panggilan masuk (Android) terhitung sebagai pelanggaran. | *Grace period*, pencatatan durasi, dan tombol **Reset** oleh proktor; aksi default kuis = *Peringatan saja*. |
| **Pemblokiran Log oleh Siswa** | Siswa memutus jaringan agar log pelanggaran tidak terkirim. | Antrean log lokal + *heartbeat*; server menandai attempt *suspicious* jika *heartbeat* hilang melebihi batas. |

---

## 9. Struktur Plugin Moodle (`quizaccess_smuthexam`)

```text
mod/quiz/accessrule/smuthexam/
├── version.php                  # Versi plugin, requires Moodle 4.1
├── rule.php                     # class quizaccess_smuthexam extends access_rule_base
│                                #  - make(), prevent_access(), add_settings_form_fields(),
│                                #    save_settings(), delete_settings(), get_settings_sql()
├── settings.php                 # Admin: Secret Token, grace period, heartbeat timeout,
│                                #  versi minimum app, URL download, retensi log, default kuis
├── backup/moodle2/              # FR-26 backup & restore setting kuis
│   ├── backup_quizaccess_smuthexam_subplugin.class.php
│   └── restore_quizaccess_smuthexam_subplugin.class.php
├── db/
│   ├── install.xml              # Tabel quizaccess_smuthexam & quizaccess_smuthexam_log
│   ├── upgrade.php              # Migrasi skema (tambah kolom maxviolations, dll.)
│   ├── access.php               # Capability viewreport, resetviolation, resetdevice
│   ├── services.php             # External function log_violation, heartbeat, get_exit_pin, dashboard_data
│   ├── tasks.php                # Registrasi scheduled task cleanup_logs
│   └── messages.php             # FR-32 message provider notifikasi proktor
├── classes/
│   ├── external/
│   │   ├── log_violation.php    # Validasi sesskey + attemptid, simpan log, kembalikan count & action
│   │   ├── heartbeat.php        # Update heartbeat, kembalikan broadcast & status
│   │   ├── get_exit_pin.php     # FR-33 hash PIN per kuis/sesi
│   │   └── dashboard_data.php   # FR-31 data polling live dashboard
│   ├── task/cleanup_logs.php    # FR-39 scheduled task retensi log
│   ├── config_generator.php     # FR-34 file .smuth terenkripsi + QR
│   ├── event/
│   │   ├── violation_logged.php
│   │   ├── violation_reset.php
│   │   ├── device_mismatch.php  # FR-28 akses dari perangkat lain
│   │   └── device_reset.php     # FR-28a reset perangkat oleh proktor
│   ├── privacy/provider.php     # GDPR / Privacy API (data log per user)
│   └── output/report_table.php  # Tabel laporan (table_sql) + ekspor
├── report.php                   # Halaman SmuthExam Log + tombol Reset
├── dashboard.php                # FR-31 live monitoring proktor
├── blocked.php                  # FR-38 halaman blokir + link download
├── lib.php                      # Navigasi: tambah menu di Quiz administration
└── lang/
    ├── en/quizaccess_smuthexam.php
    └── id/quizaccess_smuthexam.php
```

**Skema tabel:**

| Tabel | Kolom |
| :--- | :--- |
| `quizaccess_smuthexam` (setting per kuis) | `id`, `quizid`, `requireapp`, `maxviolations`, `violationaction` (`warn`/`lock`/`autosubmit`), `quizkey` (opsional), `exitpinhash`, `allowedips` |
| `quizaccess_smuthexam_log` (log pelanggaran) | `id`, `quizid`, `attemptid`, `userid`, `eventtype`, `duration`, `platform`, `timecreated` |
| `quizaccess_smuthexam_state` (status attempt) | `id`, `attemptid`, `violationcount`, `locked`, `suspicious`, `deviceid`, `appversion`, `lastheartbeat`, `timemodified` |
| `quizaccess_smuthexam_broadcast` (pesan proktor) | `id`, `quizid`, `message`, `userid` (pengirim), `timecreated`, `timeexpire` |
| `quizaccess_smuthexam_devicelog` (riwayat perangkat) | `id`, `attemptid`, `userid` (siswa), `action` (`bind`/`mismatch`/`reset`), `deviceid`, `platform`, `appversion`, `reason`, `actorid` (proktor), `timecreated` |

---

## 10. Backlog / Pengembangan Ke Depan

### 10.1 Pemblokiran Situs / URL Tertentu Saat Ujian (`blocked_urls` & `allowed_domains`)
Saat ini SmuthExam menggunakan *whitelist* ketat pada `is_url_allowed()` (hanya mengizinkan host `moodle_url`). Untuk pengembangan berikutnya:
- **Field konfigurasi baru (`AppConfig`, `config.json`, `.smb`, `SmuthConfigTool`)**:
  - `blocked_urls`: daftar domain, path Moodle (mis. `/message/`, `/mod/forum/`), atau pola URL tertentu yang diblokir selama ujian.
  - `allowed_domains` (opsional): daftar domain eksternal tambahan yang diizinkan (mis. resource pembelajaran tertentu), dengan `blocked_urls` tetap menjadi prioritas blokir tertinggi.
- **Integrasi Pengaturan & Enforcer**:
  - Tambah input **Blocked Sites / URLs** pada modal Pengaturan di `toolbar` (`index.html` / `toolbar.js`) dan di `SmuthConfigTool`.
  - Terapkan pengecekan `blocked_urls` di `is_url_allowed()` (`on_navigation` & `on_new_window`) serta interceptor klik tautan (`anti_inspect_js`), tanpa memerlukan hak Administrator Windows.