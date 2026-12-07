# Panduan Penggunaan & UAT SmuthExam v1.0.0

## 1. Admin IT
1. **Pasang Plugin Moodle:** upload `dist/quizaccess_smuthexam.zip` di `Site administration → Plugins → Install plugins` (atau jalankan `moodle-plugin/install.sh` di AlmaLinux).
2. **Konfigurasi:** `Site administration → Plugins → Activity modules → Quiz → Access rules → SmuthExam`:
   - Isi **Secret token** (alfanumerik/hex, tanpa spasi/`}`).
   - Set **Minimum app version** (`1.0`), **Grace period** (`1` dtk), **Heartbeat timeout** (`90` dtk), **Log retention** (`365` hari).
   - Isi URL unduh `.exe` dan `.apk` untuk halaman blokir (`blocked.php`).
3. **Generate Config:** buka `/mod/quiz/accessrule/smuthexam/config_generator.php`, atur **Exit PIN**, lalu unduh `smuthexam-config.smuth`.
4. **Distribusi Klien:** letakkan `smuthexam.exe` dan `smuthexam-config.smuth` (atau `config.json`) dalam satu folder di PC lab siswa.

## 2. Guru
1. Buat/edit kuis → buka **Extra restrictions on attempts**.
2. Set **Wajibkan Aplikasi SmuthExam = Ya**.
3. Atur **Maks. keluar aplikasi** (mis. `3`), **Aksi saat batas tercapai** (`Peringatan saja` / `Kunci attempt` / `Auto-submit`), serta opsional **PIN keluar per kuis** dan **Allowed IP/subnet**.
4. Jangan aktifkan SEB resmi bersamaan (sistem akan menolak konflik).

## 3. Proktor
1. Buka menu kuis → **SmuthExam Live Dashboard** (`dashboard.php`) untuk pantau status *Online/Offline*, *heartbeat*, jumlah keluar, dan perangkat secara *real-time* (polling 10 dtk).
2. Kirim pengumuman lewat form **Broadcast** (tampil di layar siswa maks. 10 menit).
3. Jika siswa terkunci atau pindah perangkat (rusak/mati), buka **SmuthExam Log** (`report.php`) → pilih **Reset / Buka Kunci** atau **Reset Perangkat** (isi alasan wajib).

## 4. Siswa
1. Tutup aplikasi perekam/remote (`OBS`, `AnyDesk`, `TeamViewer`, `RustDesk`, `Discord`) sebelum membuka `smuthexam.exe`.
2. Buka `smuthexam.exe` → login Moodle → kerjakan kuis.
3. Setelah *Submit all and finish*, klik **Exit** pada toolbar atas → masukkan **PIN Pengawas** → aplikasi menghapus sesi dan tertutup.

## 5. Checklist UAT (Sign-off)
- [ ] Akses kuis dari Chrome/Edge biasa → terblokir & tampil `blocked.php`.
- [ ] Akses via Moodle Mobile App / WS → ditolak (`error_ws_blocked`).
- [ ] Akses dari `smuthexam.exe` → lolos, tombol *Attempt quiz* muncul.
- [ ] `Alt+Tab`, `Win`, `PrintScreen`, `F12`, klik kanan → terblokir.
- [ ] Keluar fokus > grace period → tercatat di `report.php`, banner tampil.
- [ ] Melebihi batas keluar (`lock`) → attempt terkunci; proktor reset → bisa lanjut.
- [ ] Buka attempt di PC berbeda → ditolak (`device_mismatch`); proktor reset perangkat → PC baru terikat.
- [ ] Broadcast proktor → tampil di banner siswa dalam ≤ 30 dtk.
- [ ] Duplicate/backup/restore kuis → setting SmuthExam ikut tersalin.
