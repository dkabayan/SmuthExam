# SmuthExam — Rencana Pengerjaan per Batch

Acuan: [PRD.md](PRD.md). Prinsip urutan:
1. **Server dulu** — plugin Moodle adalah "gerbang". Bisa diuji tanpa app (spoof User-Agent di browser dev).
2. **Satu platform end-to-end dulu (Windows)** sebelum Android — mengurangi debugging paralel.
3. **Fitur inti sebelum fitur proktor** — dashboard/notifikasi butuh data dari log & state.
4. Setiap batch menghasilkan sesuatu yang **bisa didemokan & diuji**.

```mermaid
flowchart LR
  B0["B0 Setup & Spike"] --> B1["B1 Plugin Core"]
  B0 --> B2["B2 Tauri Core + Windows"]
  B1 --> B2
  B2 --> B3["B3 Violation Counter"]
  B3 --> B4["B4 Device Binding + Reset"]
  B4 --> B5["B5 Android"]
  B4 --> B6["B6 Fitur Proktor"]
  B5 --> B7["B7 P2 + Hardening"]
  B6 --> B7
  B7 --> B8["B8 UAT & Rilis"]
```

---

## B0 — Setup Lingkungan & Spike Teknis (2–3 hari)

**Tujuan:** menghapus risiko arsitektur sebelum menulis kode produksi.

| Item | Detail |
|---|---|
| Lingkungan | Moodle 4.1 LTS + 4.5 (Docker, PHP 8.1/8.3), Rust stable, Tauri v2 CLI, WebView2, Android SDK/NDK, emulator + 1 HP fisik |
| Repo | Monorepo: `/moodle-plugin`, `/client` (Tauri), `/docs`. CI lint (phpcs moodle, cargo clippy) |
| Spike 1 | Toolbar + Moodle: multi-webview Tauri v2 (toolbar webview + content webview) — Moodle `X-Frame-Options` tidak boleh jadi masalah |
| Spike 2 | Custom User-Agent di WebView2 & Android WebView; custom header `X-Exam-App-Token` di WebView2 (semua request) |
| Spike 3 | Inject JS ke halaman Moodle + panggil `core/ajax` dari app |
| Keputusan | Format token (statis vs HMAC timestamp), format `deviceid` (hash), skema config `.smuth` |

**Selesai jika:** PoC app Windows menampilkan toolbar + halaman Moodle, UA & header terbaca di PHP (`$_SERVER`).

---

## B1 — Plugin Moodle Core (3–4 hari)

**FR:** 12, 13, 14, 26, 27, 29, 37, 38

| Item | Detail |
|---|---|
| Kerangka | `version.php`, `rule.php`, `settings.php`, `lang/en`, `lang/id`, `db/install.xml` (tabel setting), `db/upgrade.php` |
| Setting admin | Secret Token, versi minimum app, URL download exe/apk, default kuis |
| Setting kuis | Wajibkan SmuthExam (+ kolom yang disiapkan untuk batch berikut: `maxviolations`, `violationaction`) |
| Enforcement | `prevent_access()` cek token + versi; berlaku di `view/attempt/summary/processattempt/review` |
| WS | Tolak jalur Web Service / Moodle App untuk kuis SmuthExam |
| Halaman blokir | `blocked.php` + link download |
| Backup/restore | `backup/moodle2/*` |
| Test | PHPUnit (validasi token, versi), Behat (Chrome biasa diblokir) |

**Selesai jika:** kuis bertanda SmuthExam tertolak dari Chrome biasa, lolos dengan UA spoof (dev), setting ikut saat duplicate kuis.

---

## B2 — Tauri Core + Lockdown Windows (5–6 hari)

**FR:** 01–07, 04 (startup), clipboard, multi-monitor

| Item | Detail |
|---|---|
| Core | Load config (sementara JSON lokal), URL locking, injeksi UA + header |
| Toolbar | Reload, status jaringan, baterai, jam, Exit |
| Exit | Konfirmasi + PIN lokal sementara (diganti B6) |
| Sesi | Clear cache/cookies saat startup & exit; clear clipboard |
| Lockdown | Fullscreen, alwaysOnTop, tanpa dekorasi, sembunyikan taskbar |
| Hook | `SetWindowsHookExW(WH_KEYBOARD_LL)`: Alt+Tab, Alt+F4, Win, Ctrl+Esc, Ctrl+Shift+Esc, PrintScreen |
| WebView2 | Matikan context menu, F12, Ctrl+Shift+I, Ctrl+U |
| Multi-monitor | Tutup/hitamkan monitor kedua |

**Selesai jika:** siswa bisa login & mengerjakan kuis B1 dari app Windows, tidak bisa keluar tanpa PIN, ukuran installer ≤ 15 MB.

---

## B3 — Violation Counter End-to-End (5–6 hari)

**FR:** 15–25 (Windows dulu)

| Sisi | Item |
|---|---|
| Plugin | Tabel `log` & `state`; external function `log_violation`, `heartbeat`; aksi warn/lock/autosubmit; `prevent_access()` cek `locked`; `report.php` + ekspor CSV; capability `viewreport`, `resetviolation`; event `violation_logged`, `violation_reset`; Privacy API |
| Klien | Deteksi fokus hilang (`Focused(false)` + `EVENT_SYSTEM_FOREGROUND`), grace period, hitung durasi, antrean offline, heartbeat 30 dtk, banner n/max |
| Test | Alt+Tab paksa (via Ctrl+Alt+Del) → tercatat; offline → antre → terkirim; batas 3 → terkunci → reset proktor |

**Selesai jika:** jumlah keluar aplikasi akurat di laporan, kunci & reset berfungsi.

---

## B4 — Device Binding + Reset Proktor (3–4 hari)

**FR:** 28, 28a

| Sisi | Item |
|---|---|
| Plugin | Kolom `deviceid`, `appversion` di `state`; tabel `devicelog`; bind/mismatch di `prevent_access()`; tombol Reset Perangkat (per siswa + massal) + alasan + opsi buka kunci; batas reset; capability `resetdevice`; event `device_mismatch`, `device_reset` |
| Klien | Generate `deviceid` stabil (hash hardware ID Windows) + kirim di header/UA |
| Test | Skenario §6.4 C (perangkat rusak → reset → lanjut di perangkat baru; perangkat lama ditolak) |

**Selesai jika:** attempt tidak bisa dibuka di 2 perangkat; reset tercatat di audit.

---

## B5 — Android (4–5 hari)

**FR:** 08–11, 15 (Android), 28 (Android deviceid)

| Item | Detail |
|---|---|
| Init | `tauri android init`, build APK ≤ 25 MB, minSdk 26 |
| `MainActivity.kt` | `startLockTask()`, `FLAG_SECURE`, `resizeableActivity=false` |
| Deteksi | `onPause/onStop`, `onWindowFocusChanged`, `getLockTaskModeState()` → `log_violation` |
| UA & deviceid | UA token di WebView Android; deviceid dari `ANDROID_ID` (hash) |
| Device Owner | Opsional untuk HP sekolah (LockTask tanpa dialog) |
| Test | Xiaomi, Samsung, Oppo, Vivo (minimal 1 per merek) |

**Selesai jika:** alur siswa lengkap jalan di Android; unpin & minimize tercatat.

> B5 dan B6 dapat dikerjakan **paralel** jika ada 2 developer.

---

## B6 — Fitur Proktor (5–7 hari)

**FR:** 30–36

| Item | Detail |
|---|---|
| Live Dashboard | `dashboard.php` + `dashboard_data` (polling 10 dtk), aksi cepat reset / lepas device / pesan |
| Notifikasi | `db/messages.php` — lock, suspicious, device mismatch |
| Exit PIN terpusat | Setting per kuis (hash) + `get_exit_pin`; klien cache hash saat login |
| Config `.smuth` + QR | `config_generator.php`; klien baca file / scan QR (Android) — ganti config JSON B2 |
| Broadcast | Tabel `broadcast`; dikirim via respons `heartbeat`; banner di klien |
| Massal & grup | Filter grup, reset massal |
| Token per kuis | `HMAC(secret, quizid)` opsional |

**Selesai jika:** 1 proktor bisa memantau 1 kelas (≥ 40 siswa) real-time dan bertindak tanpa reload manual.

---

## B7 — Fitur P2 + Hardening (4–5 hari)

**FR:** 39–42 (+ 43–44 opsional)

| Item | Detail |
|---|---|
| P2 | Scheduled task `cleanup_logs`, integrasi laporan nilai, statistik, peringatan konflik SEB |
| Hardening klien | Obfuscation token, TLS pinning, deteksi VM/RDP, cek proses terlarang (OBS, AnyDesk, TeamViewer) |
| Distribusi | Code signing `.exe`, signing `.apk`, installer |
| Performa | Load test heartbeat (mis. 500 siswa / 30 dtk), index DB |

---

## B8 — UAT & Rilis (3–4 hari)

| Item | Detail |
|---|---|
| Matriks uji | Windows 10/11, Android 8–15, Moodle 4.1 & terbaru |
| Simulasi ujian | 1 kelas nyata, proktor memakai dashboard |
| Dokumen | Panduan admin, guru, proktor, siswa |
| Rilis | Plugin ZIP (Moodle plugins dir / internal), installer exe, apk, config contoh |

---

## Ringkasan Estimasi

| Batch | Fokus | Estimasi |
|---|---|---|
| B0 | Setup & Spike | 2–3 hari |
| B1 | Plugin Core | 3–4 hari |
| B2 | Tauri + Windows | 5–6 hari |
| B3 | Violation Counter | 5–6 hari |
| B4 | Device Binding + Reset | 3–4 hari |
| B5 | Android | 4–5 hari |
| B6 | Fitur Proktor | 5–7 hari |
| B7 | P2 + Hardening | 4–5 hari |
| B8 | UAT & Rilis | 3–4 hari |
| **Total** | 1 developer serial | **34–44 hari** |
| | 2 developer (B5 ∥ B6, plugin ∥ klien) | **± 25–30 hari** |

**Mulai dari:** B0 (spike toolbar multi-webview + UA/header), lalu langsung B1.
