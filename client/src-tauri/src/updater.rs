#[cfg(windows)]
mod imp {
    use serde_json::Value;
    use sha2::{Digest, Sha256};
    use std::os::windows::process::CommandExt;
    use std::process::Command;
    use windows::core::PCWSTR;
    use windows::Win32::Foundation::HWND;
    use windows::Win32::UI::WindowsAndMessaging::{
        MessageBoxW, IDYES, MB_ICONERROR, MB_ICONINFORMATION, MB_OK, MB_TOPMOST, MB_YESNO,
    };

    const CREATE_NO_WINDOW: u32 = 0x08000000;
    const GH_API_LATEST: &str = "https://api.github.com/repos/dkabayan/SmuthExam/releases/latest";
    const GH_FALLBACK_EXE: &str =
        "https://github.com/dkabayan/SmuthExam/releases/latest/download/smuthexam.exe";

    fn parse_semver(v: &str) -> Option<(u64, u64, u64)> {
        let clean = v.trim().trim_start_matches(['v', 'V']);
        let mut parts = clean.split('.');
        let maj = parts.next()?.parse::<u64>().ok()?;
        let min = parts.next().unwrap_or("0").parse::<u64>().ok()?;
        let pat_str = parts.next().unwrap_or("0").split('-').next().unwrap_or("0");
        let pat = pat_str.parse::<u64>().ok()?;
        Some((maj, min, pat))
    }

    fn is_newer(remote: &str, current: &str) -> bool {
        match (parse_semver(remote), parse_semver(current)) {
            (Some(r), Some(c)) => r > c,
            _ => false,
        }
    }

    fn fetch_text(url: &str) -> Option<String> {
        let out = Command::new("curl.exe")
            .args([
                "-fsSL",
                "--max-time",
                "4",
                "-H",
                "User-Agent: SmuthExam-Updater",
                url,
            ])
            .creation_flags(CREATE_NO_WINDOW)
            .output()
            .ok()?;
        if !out.status.success() {
            return None;
        }
        String::from_utf8(out.stdout).ok()
    }

    fn fetch_json(url: &str) -> Option<Value> {
        let txt = fetch_text(url)?;
        serde_json::from_str::<Value>(&txt).ok()
    }

    fn normalize_sha256(s: &str) -> Option<String> {
        let clean = s.trim().to_ascii_lowercase();
        if clean.len() == 64 && clean.bytes().all(|b| b.is_ascii_hexdigit()) {
            Some(clean)
        } else {
            None
        }
    }

    fn parse_sha256_for(sums_txt: &str, filename: &str) -> Option<String> {
        for line in sums_txt.lines() {
            let mut parts = line.split_whitespace();
            let Some(hash) = parts.next() else { continue };
            let Some(name) = parts.next() else { continue };
            let trimmed_name = name.trim_start_matches('*');
            if trimmed_name.eq_ignore_ascii_case(filename) {
                if let Some(valid) = normalize_sha256(hash) {
                    return Some(valid);
                }
            }
        }
        None
    }

    fn fetch_latest_info(moodle_url: &str) -> Option<(String, String, Option<String>, String)> {
        let base = moodle_url.trim_end_matches('/');
        if !base.is_empty() {
            let moodle_ep = format!("{base}/mod/quiz/accessrule/smuthexam/update_check.php");
            if let Some(v) = fetch_json(&moodle_ep) {
                let ver = v["version"].as_str().unwrap_or("").trim().to_string();
                let url = v["windows_url"]
                    .as_str()
                    .unwrap_or(GH_FALLBACK_EXE)
                    .trim()
                    .to_string();
                let sha = v["windows_sha256"]
                    .as_str()
                    .and_then(normalize_sha256);
                let notes = v["notes"].as_str().unwrap_or("").trim().to_string();
                if !ver.is_empty() && !url.is_empty() {
                    return Some((ver, url, sha, notes));
                }
            }
        }

        if let Some(v) = fetch_json(GH_API_LATEST) {
            let tag = v["tag_name"].as_str().unwrap_or("").trim().to_string();
            let notes = v["body"].as_str().unwrap_or("").trim().to_string();
            let mut dl = String::new();
            let mut sums_url = String::new();
            if let Some(assets) = v["assets"].as_array() {
                for a in assets {
                    let name = a["name"].as_str().unwrap_or("");
                    if name.eq_ignore_ascii_case("smuthexam.exe") {
                        if let Some(u) = a["browser_download_url"].as_str() {
                            dl = u.to_string();
                        }
                    } else if name.eq_ignore_ascii_case("SHA256SUMS.txt") {
                        if let Some(u) = a["browser_download_url"].as_str() {
                            sums_url = u.to_string();
                        }
                    }
                }
            }
            if dl.is_empty() {
                dl = GH_FALLBACK_EXE.to_string();
            }
            let sha = if !sums_url.is_empty() {
                fetch_text(&sums_url).and_then(|t| parse_sha256_for(&t, "smuthexam.exe"))
            } else {
                None
            };
            if !tag.is_empty() {
                return Some((tag, dl, sha, notes));
            }
        }

        None
    }

    fn file_sha256_hex(path: &std::path::Path) -> Option<String> {
        let bytes = std::fs::read(path).ok()?;
        let digest = Sha256::digest(&bytes);
        Some(digest.iter().map(|b| format!("{b:02x}")).collect())
    }

    fn ask_yes_no(title: &str, message: &str) -> bool {
        let t: Vec<u16> = title.encode_utf16().chain(std::iter::once(0)).collect();
        let m: Vec<u16> = message.encode_utf16().chain(std::iter::once(0)).collect();
        unsafe {
            MessageBoxW(
                HWND::default(),
                PCWSTR(m.as_ptr()),
                PCWSTR(t.as_ptr()),
                MB_YESNO | MB_ICONINFORMATION | MB_TOPMOST,
            ) == IDYES
        }
    }

    fn show_err(title: &str, message: &str) {
        let t: Vec<u16> = title.encode_utf16().chain(std::iter::once(0)).collect();
        let m: Vec<u16> = message.encode_utf16().chain(std::iter::once(0)).collect();
        unsafe {
            MessageBoxW(
                HWND::default(),
                PCWSTR(m.as_ptr()),
                PCWSTR(t.as_ptr()),
                MB_OK | MB_ICONERROR | MB_TOPMOST,
            );
        }
    }

    /// Check Moodle endpoint first, then GitHub Releases fallback.
    /// Returns true if an update installer was launched and the app should exit immediately.
    pub fn check_and_apply_update(moodle_url: &str) -> bool {
        let current = env!("CARGO_PKG_VERSION");
        let Some((remote, dl_url, expected_sha, notes)) = fetch_latest_info(moodle_url) else {
            return false;
        };
        if !is_newer(&remote, current) {
            return false;
        }

        let clean_ver = remote.trim_start_matches(['v', 'V']);
        let short_notes: String = if notes.is_empty() {
            "Pembaruan aplikasi siap dipasang. Pengaturan Anda akan tetap tersimpan.".to_string()
        } else {
            let s: String = notes.chars().take(480).collect();
            if notes.chars().count() > 480 {
                format!("{s}...")
            } else {
                s
            }
        };
        let prompt = format!(
            "SmuthExam {clean_ver} is available (current: {current}).\n\n{short_notes}\n\nKlik Yes untuk Install sekarang (file sementara otomatis dihapus), atau No untuk Update later."
        );
        if !ask_yes_no("Ready to install - SmuthExam", &prompt) {
            return false;
        }

        let target = std::env::temp_dir().join(format!("smuthexam-update-{clean_ver}.exe"));
        let target_str = target.to_string_lossy().to_string();
        let dl_ok = Command::new("curl.exe")
            .args(["-fL", "--max-time", "120", "-o", &target_str, &dl_url])
            .creation_flags(CREATE_NO_WINDOW)
            .status()
            .map(|s| s.success())
            .unwrap_or(false);

        let valid_size = std::fs::metadata(&target)
            .map(|m| m.len() > 100_000)
            .unwrap_or(false);

        if !dl_ok || !valid_size {
            let _ = std::fs::remove_file(&target);
            show_err(
                "SmuthExam - Gagal Unduh Update",
                "Gagal mengunduh file pembaruan. Aplikasi akan tetap dilanjutkan dengan versi saat ini.",
            );
            return false;
        }

        if let Some(ref exp) = expected_sha {
            let actual = file_sha256_hex(&target).unwrap_or_default();
            if actual != *exp {
                let _ = std::fs::remove_file(&target);
                show_err(
                    "SmuthExam - Verifikasi Keamanan Gagal",
                    "Hash SHA-256 file pembaruan tidak cocok! Pembaruan dibatalkan demi keamanan.",
                );
                return false;
            }
        }

        if let Ok(cur_exe) = std::env::current_exe() {
            let cur_str = cur_exe.to_string_lossy().to_string();
            let bat_path = std::env::temp_dir().join("smuthexam-selfupdate.bat");
            let bat = format!(
                "@echo off\r\nping 127.0.0.1 -n 2 > nul\r\ncopy /Y \"{target_str}\" \"{cur_str}\" > nul\r\ndel /Q \"{target_str}\" > nul\r\nstart \"\" \"{cur_str}\"\r\ndel \"%~f0\"\r\n"
            );
            if std::fs::write(&bat_path, bat).is_ok()
                && Command::new("cmd")
                    .args(["/C", &bat_path.to_string_lossy()])
                    .creation_flags(CREATE_NO_WINDOW)
                    .spawn()
                    .is_ok()
            {
                return true;
            }
        }

        false
    }
}

#[cfg(not(windows))]
mod imp {
    pub fn check_and_apply_update(_moodle_url: &str) -> bool {
        false
    }
}

pub use imp::check_and_apply_update;
