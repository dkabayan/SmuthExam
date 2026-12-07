# SmuthExam

**SmuthExam** adalah aplikasi *Safe Exam Browser* lintas platform (Windows, Android, dan Linux) berbasis **Tauri v2** yang terintegrasi penuh dengan **Moodle** melalui plugin akses kuis dan pengawasan proktor secara *real-time*.

---

## Fitur Utama

### 1. Aplikasi Siswa (Client)
- **Windows (`smuthexam.exe` & `SmuthExam-setup.exe`)**
  - **Mode Lockdown**: memblokir `Win`, `Alt+Tab`, `Alt+F4`, `PrintScreen`, `F12` / DevTools, mem-blackout monitor sekunder, membersihkan clipboard, serta memblokir sesi Remote Desktop (RDP) dan aplikasi terlarang (AnyDesk, TeamViewer, OBS, Discord, dll.).
  - **Pembatasan WiFi (`allowed_ssids`)**: membatasi koneksi hanya ke Access Point ujian yang diizinkan.
  - **Shortcut Darurat**: `Ctrl + Alt + B` (dapat diubah di menu **Setting**) untuk membuka dialog Exit PIN jika tombol toolbar tidak terlihat.
  - **Konfigurasi Fleksibel**: mendukung pengaturan langsung lewat menu **Setting**, file `config.json`, protokol `smuthexam://`, maupun file konfigurasi **`.smb`** yang dapat dibuat menggunakan **SmuthConfigTool**.
- **Android (`smuthexam.apk`, minimal Android 7.0 / API 24)**
  - **Universal APK**: mendukung `arm64-v8a`, `armeabi-v7a`, `x86`, dan `x86_64` untuk ponsel maupun tablet.
  - **Anti-Kecurangan**: `FLAG_SECURE` (blokir screenshot/screen recording), wajib *App Pinning / LockTask*, deteksi `focus_lost` & `unpinned`, serta pembersihan sesi otomatis saat keluar.
  - **Toolbar Native**: tombol `Reload`, `Setting`, dan `Exit` di atas WebView (aman untuk layar ber-notch maupun tablet).
  - **Konfigurasi**: lewat menu **Setting** (PIN Pengawas) atau link `smuthexam://config?d=...`.
- **Linux (`.deb`, `.AppImage`, binary)**
  - Dukungan identifikasi perangkat (`/etc/machine-id`), status baterai (`/sys/class/power_supply`), WiFi (`nmcli`), serta pemindaian proses terlarang (`/proc`).

### 2. Plugin Moodle (`moodle-plugin/`)
- **`mod/quiz/accessrule/smuthexam`**: validasi `User-Agent` & `Secret Token`, pengecekan versi minimum aplikasi (`minappversion`), *device binding* + reset perangkat oleh proktor, pencatatan pelanggaran (`focus_lost`, `external_url`, `left_exam_page`, `unpinned`), *heartbeat*, *broadcast* pengawas, serta *Live Dashboard* & laporan CSV.
- **`local/smuthexam`**, **`local/smuthmanager`**, **`mod/quiz/accessrule/smuthmintime`**: plugin pendukung manajemen ujian dan durasi minimal pengerjaan.

---

## Struktur Proyek

```text
SmuthExam/
├── client/                     # Aplikasi Tauri v2 (HTML/JS toolbar + Rust + Android)
│   ├── config.json             # Konfigurasi default yang di-embed saat build
│   ├── src/                    # UI Toolbar & SmuthConfigTool
│   └── src-tauri/              # Backend Rust, modul lockdown, dan project Android
├── moodle-plugin/              # Plugin Moodle (quizaccess_smuthexam, local_smuth*, dll.)
├── scripts/
│   ├── bump-version.ps1        # Naikkan versi build serentak (tauri, Cargo, package, config)
│   └── build-linux.sh          # Script build .deb & .AppImage di Ubuntu/Debian
├── .github/workflows/
│   └── build-linux.yml         # CI GitHub Actions untuk build paket Linux
├── docs/USER_GUIDE.md          # Panduan penggunaan lengkap (Admin, Proktor, Siswa)
└── PRD.md                      # Dokumen spesifikasi & arsitektur sistem
```

---

## Panduan Build & Rilis

### 1. Naikkan Versi Build
```powershell
# Naikkan versi patch (misal 1.0.1 -> 1.0.2) di seluruh config & manifest
.\scripts\bump-version.ps1

# Atau tentukan versi manual
.\scripts\bump-version.ps1 -Version 1.1.0
```

### 2. Build Windows (`.exe` & NSIS Installer)
```powershell
cd client
npx tauri build --bundles nsis
```

### 3. Build Android (`.apk`, Universal ABI)
```powershell
cd client
npx tauri android build --apk
```
*(Pastikan `ANDROID_HOME` dan `JAVA_HOME` sudah dikonfigurasi, lalu sign APK hasil build dengan `zipalign` & `apksigner`.)*

### 4. Build Linux (`.deb` & `.AppImage`)
Jalankan di Ubuntu/Debian:
```bash
chmod +x scripts/build-linux.sh
./scripts/build-linux.sh --install-deps
```
Atau jalankan workflow **Actions → Build SmuthExam Linux** di GitHub.

### 5. Paket Plugin Moodle (`.zip`)
```powershell
.\moodle-plugin\build-zip.ps1
```

---

## Dokumentasi Tambahan
- [Panduan Pengguna (USER_GUIDE.md)](docs/USER_GUIDE.md)
- [Product Requirements Document (PRD.md)](PRD.md)
