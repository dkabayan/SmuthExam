<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Aturan akses SmuthExam';
$string['smuthexam_section'] = 'SmuthExam';
$string['requireapp'] = 'Wajibkan Aplikasi SmuthExam';
$string['requireapp_help'] = 'Jika diaktifkan, siswa hanya dapat mengerjakan kuis menggunakan aplikasi peramban resmi SmuthExam.';
$string['maxviolations'] = 'Maks. keluar aplikasi';
$string['violationaction'] = 'Aksi saat batas tercapai';
$string['action_warn'] = 'Peringatan saja';
$string['action_lock'] = 'Kunci attempt';
$string['action_autosubmit'] = 'Auto-submit';
$string['quizdescription'] = 'Kuis ini mewajibkan penggunaan aplikasi SmuthExam.';

$string['settings_general'] = 'Pengaturan umum';
$string['settings_secrettoken'] = 'Secret token';
$string['settings_secrettoken_desc'] = 'Token rahasia yang disisipkan pada User-Agent dan header aplikasi SmuthExam.';
$string['settings_minappversion'] = 'Versi minimum aplikasi';
$string['settings_minappversion_desc'] = 'Versi minimum aplikasi SmuthExam yang diizinkan (contoh: 1.0). Kosongkan untuk menonaktifkan.';
$string['settings_downloadurl_windows'] = 'URL unduh Windows';
$string['settings_downloadurl_windows_desc'] = 'Tautan unduh installer SmuthExam Windows (.exe).';
$string['settings_downloadurl_android'] = 'URL unduh Android';
$string['settings_downloadurl_android_desc'] = 'Tautan unduh paket SmuthExam Android (.apk).';
$string['settings_defaults'] = 'Pengaturan default kuis';
$string['settings_default_requireapp'] = 'Wajibkan SmuthExam secara default';
$string['settings_default_requireapp_desc'] = 'Aktifkan kewajiban SmuthExam secara otomatis untuk kuis baru.';
$string['settings_default_maxviolations'] = 'Default maks. keluar aplikasi';
$string['settings_default_maxviolations_desc'] = 'Batas default keluar aplikasi sebelum aksi dijalankan (0 = tidak dibatasi).';
$string['settings_default_violationaction'] = 'Default aksi saat batas tercapai';
$string['settings_default_violationaction_desc'] = 'Aksi default saat siswa melebihi batas keluar aplikasi.';

$string['error_app_required'] = 'Kuis ini hanya dapat diakses menggunakan aplikasi SmuthExam.';
$string['error_outdated_version'] = 'Versi aplikasi SmuthExam Anda sudah usang. Perbarui aplikasi SmuthExam ke versi terbaru.';
$string['error_token_not_configured'] = 'Secret token SmuthExam belum diisi oleh admin di pengaturan Moodle.';
$string['error_invalid_token'] = 'Token aplikasi SmuthExam tidak cocok dengan server. Perbarui file config (.smb / config.json).';
$string['error_ws_blocked'] = 'Kuis ini tidak dapat diakses melalui Web Service atau Moodle Mobile App. Gunakan aplikasi SmuthExam.';
$string['view_download_page'] = 'Unduh SmuthExam';

$string['blocked_title'] = 'Wajib Aplikasi SmuthExam';
$string['blocked_minversion'] = 'Versi minimum yang diperlukan: {$a}';
$string['blocked_download_heading'] = 'Unduh SmuthExam';
$string['blocked_guide'] = 'Pasang dan buka aplikasi SmuthExam, lalu login untuk mengakses kuis ini.';
$string['download_windows'] = 'Unduh untuk Windows (.exe)';
$string['download_android'] = 'Unduh untuk Android (.apk)';
$string['blocked_contact_admin'] = 'Hubungi admin IT atau pengawas untuk mendapatkan file instalasi SmuthExam.';
$string['back_to_quiz'] = 'Kembali ke kuis';

$string['settings_graceperiod'] = 'Grace period keluar fokus (detik)';
$string['settings_graceperiod_desc'] = 'Abaikan keluar fokus yang durasinya lebih singkat dari nilai ini untuk mencegah salah hitung.';
$string['settings_heartbeattimeout'] = 'Batas waktu heartbeat (detik)';
$string['settings_heartbeattimeout_desc'] = 'Tandai attempt sebagai mencurigakan jika heartbeat tidak diterima melebihi batas ini.';
$string['error_attempt_locked'] = 'Attempt dikunci karena melebihi batas keluar aplikasi. Hubungi pengawas.';
$string['event_violation_logged'] = 'Pelanggaran SmuthExam dicatat';
$string['event_violation_reset'] = 'Kunci pelanggaran SmuthExam di-reset';
$string['report_nav'] = 'SmuthExam Log';
$string['report_title'] = 'Laporan Keluar Aplikasi SmuthExam';
$string['report_attempt'] = 'Attempt';
$string['report_violations'] = 'Jumlah keluar';
$string['report_duration'] = 'Total durasi';
$string['report_status'] = 'Status';
$string['report_heartbeat'] = 'Heartbeat terakhir';
$string['report_export_csv'] = 'Ekspor CSV';
$string['report_reset_btn'] = 'Reset / Buka Kunci';
$string['report_reset_done'] = 'Kunci attempt berhasil di-reset.';
$string['status_normal'] = 'Normal';
$string['status_locked'] = 'Terkunci';
$string['status_suspicious'] = 'Mencurigakan';
$string['privacy:metadata:quizaccess_smuthexam_log'] = 'Catatan pelanggaran keluar aplikasi selama pengerjaan kuis.';
$string['privacy:metadata:quizaccess_smuthexam_log:quizid'] = 'ID kuis';
$string['privacy:metadata:quizaccess_smuthexam_log:attemptid'] = 'ID attempt';
$string['privacy:metadata:quizaccess_smuthexam_log:userid'] = 'ID pengguna';
$string['privacy:metadata:quizaccess_smuthexam_log:eventtype'] = 'Jenis kejadian pelanggaran';
$string['privacy:metadata:quizaccess_smuthexam_log:duration'] = 'Durasi di luar aplikasi dalam detik';
$string['privacy:metadata:quizaccess_smuthexam_log:platform'] = 'Platform klien';
$string['privacy:metadata:quizaccess_smuthexam_log:timecreated'] = 'Waktu kejadian pelanggaran';

$string['settings_maxdeviceresets'] = 'Maks. reset perangkat per attempt';
$string['settings_maxdeviceresets_desc'] = 'Batas reset perangkat oleh guru/proktor (0 = tidak dibatasi). Jika terlampaui, hanya Manager yang dapat reset.';
$string['error_device_mismatch'] = 'Attempt ini terikat pada perangkat lain. Hubungi pengawas.';
$string['event_device_mismatch'] = 'Terdeteksi perangkat berbeda pada SmuthExam';
$string['event_device_reset'] = 'Ikatan perangkat SmuthExam di-reset';
$string['report_device'] = 'Perangkat';
$string['report_resetdevice_btn'] = 'Reset Perangkat';
$string['report_resetdevice_reason'] = 'Alasan reset perangkat';
$string['report_resetdevice_also_unlock'] = 'Sekaligus buka kunci attempt';
$string['report_resetdevice_done'] = 'Ikatan perangkat berhasil di-reset ({$a} attempt).';
$string['report_resetdevice_limit'] = 'Batas reset perangkat terlampaui; hanya Manager yang dapat melakukan reset.';
$string['reason_broken'] = 'Perangkat rusak / baterai habis';
$string['reason_moved'] = 'Pindah komputer lab';
$string['reason_other'] = 'Lainnya';

$string['exitpin'] = 'PIN keluar per kuis (opsional)';
$string['exitpin_help'] = 'PIN opsional untuk keluar dari SmuthExam pada kuis ini. Disimpan sebagai hash bcrypt.';
$string['usequizkey'] = 'Gunakan token khusus per kuis';
$string['dashboard_nav'] = 'SmuthExam Live Dashboard';
$string['dashboard_title'] = 'Live Monitoring SmuthExam';
$string['broadcast_label'] = 'Kirim pengumuman ke siswa aktif';
$string['broadcast_placeholder'] = 'Contoh: Sisa waktu 10 menit...';
$string['broadcast_send'] = 'Kirim Pengumuman';
$string['broadcast_sent'] = 'Pengumuman terkirim.';
$string['notify_locked_subject'] = 'Peringatan SmuthExam: Attempt {$a} terkunci';
$string['notify_locked_body'] = 'Siswa {$a} melebihi batas keluar aplikasi dan attempt-nya dikunci.';
$string['notify_suspicious_subject'] = 'Peringatan SmuthExam: {$a} mencurigakan';
$string['notify_suspicious_body'] = 'Siswa {$a} kehilangan heartbeat melebihi batas waktu dan ditandai mencurigakan.';
$string['configgen_title'] = 'Generator Config SmuthExam (.smb)';
$string['configgen_refresh'] = 'Perbarui Pratinjau';
$string['configgen_download'] = 'Unduh Config .smb';

$string['settings_logretentiondays'] = 'Retensi log (hari)';
$string['settings_logretentiondays_desc'] = 'Hapus otomatis log pelanggaran dan perangkat yang lebih lama dari jumlah hari ini (0 = simpan selamanya).';
$string['task_cleanup_logs'] = 'Pembersihan log lama SmuthExam';
$string['allowedips'] = 'Daftar IP / subnet yang diizinkan (opsional)';
$string['allowedips_help'] = 'Daftar alamat IP atau subnet CIDR dipisahkan koma (contoh: 192.168.1.0/24).';
$string['error_seb_conflict'] = 'Tidak dapat mengaktifkan SmuthExam bersamaan dengan Safe Exam Browser (SEB) pada kuis yang sama.';
$string['error_ip_not_allowed'] = 'Akses ditolak dari alamat IP / jaringan Anda saat ini.';
$string['report_stats'] = 'Ringkasan: {$a->attempts} attempt | {$a->violations} total keluar (rata-rata {$a->avg}) | {$a->locked} terkunci | {$a->suspicious} mencurigakan';
$string['course_overview_nav'] = 'SmuthExam Monitoring';
$string['course_overview_title'] = 'Daftar Kuis SmuthExam';
$string['course_overview_all'] = 'Semua Pelajaran (SmuthExam Monitoring)';
$string['course_overview_empty'] = 'Belum ada kuis yang mengaktifkan SmuthExam.';
$string['mintime'] = 'Waktu minimal sebelum submit';
$string['mintime_help'] = 'Tentukan durasi minimal pengerjaan kuis sebelum tombol "Submit all and finish" (Kumpulkan semua dan selesai) dapat diklik oleh siswa. Biarkan tidak dicentang jika tidak ada batasan minimal.';
$string['mintimedescription'] = 'Waktu minimal pengerjaan sebelum dapat mengumpulkan: {$a}.';
$string['error_negative'] = 'Waktu minimal tidak boleh bernilai negatif.';
$string['error_exceedstimelimit'] = 'Waktu minimal sebelum submit harus lebih kecil dari batas waktu (Time limit) kuis.';
$string['lockedmessage'] = 'Anda belum dapat mengumpulkan kuis ini. Sisa waktu minimal pengerjaan:';
$string['unlockedmessage'] = 'Waktu minimal pengerjaan telah terpenuhi. Anda sekarang dapat mengumpulkan kuis.';
$string['waitlabel'] = 'Tunggu';
$string['settings_sha256_windows'] = 'Hash SHA-256 Windows (opsional)';
$string['settings_sha256_windows_desc'] = 'Checksum SHA-256 (64 karakter hex) untuk memverifikasi integritas file smuthexam.exe saat auto-update.';
$string['settings_sha256_android'] = 'Hash SHA-256 Android (opsional)';
$string['settings_sha256_android_desc'] = 'Checksum SHA-256 (64 karakter hex) untuk memverifikasi integritas file smuthexam.apk saat auto-update.';
