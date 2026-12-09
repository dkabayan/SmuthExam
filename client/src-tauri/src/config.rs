use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};
use std::fs;
use std::path::{Path, PathBuf};
use url::Url;

const EMBEDDED_CONFIG: &str = include_str!("../../config.json");

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct AppConfig {
    pub moodle_url: String,
    pub secret_token: String,
    pub exit_pin: String,
    #[serde(default = "default_settings_pin")]
    pub settings_pin: String,
    #[serde(default = "default_app_version")]
    pub app_version: String,
    #[serde(default = "default_lockdown")]
    pub lockdown: bool,
    #[serde(default)]
    pub allowed_ssids: Vec<String>,
    #[serde(default = "default_exit_shortcut")]
    pub exit_shortcut: String,
}

fn default_app_version() -> String {
    env!("CARGO_PKG_VERSION").to_string()
}

fn default_lockdown() -> bool {
    true
}

fn default_exit_shortcut() -> String {
    "Ctrl+Alt+B".to_string()
}

fn default_settings_pin() -> String {
    "654321".to_string()
}

impl Default for AppConfig {
    fn default() -> Self {
        serde_json::from_str::<AppConfig>(EMBEDDED_CONFIG).unwrap_or_else(|_| Self {
            moodle_url: "https://elearning.smaplusmuthahhari.sch.id".to_string(),
            secret_token: "CHANGE_ME_TO_MATCH_MOODLE".to_string(),
            exit_pin: "123456".to_string(),
            settings_pin: default_settings_pin(),
            app_version: default_app_version(),
            lockdown: true,
            allowed_ssids: Vec::new(),
            exit_shortcut: default_exit_shortcut(),
        })
    }
}

impl AppConfig {
    /// Load config: 1) external file next to exe, 2) app_config_dir/config.json, 3) embedded config.json.
    pub fn load_with_dir(app_config_dir: Option<&Path>) -> Self {
        for path in Self::candidate_paths(app_config_dir) {
            if let Ok(raw) = fs::read_to_string(&path) {
                if let Ok(cfg) = serde_json::from_str::<AppConfig>(&raw) {
                    return cfg;
                }
            }
        }
        Self::default()
    }

    pub fn save_to_dir(&self, app_config_dir: &Path) -> Result<(), String> {
        fs::create_dir_all(app_config_dir).map_err(|e| e.to_string())?;
        let path = app_config_dir.join("config.json");
        let json = serde_json::to_string_pretty(self).map_err(|e| e.to_string())?;
        fs::write(path, json).map_err(|e| e.to_string())
    }

    pub fn from_arg(arg: &str) -> Option<Self> {
        let trimmed = arg.trim();
        if trimmed.starts_with("smuthexam://") {
            return Self::from_deeplink(trimmed);
        }
        let path = Path::new(trimmed);
        if path.is_file() {
            if let Ok(raw) = fs::read_to_string(path) {
                if let Ok(cfg) = serde_json::from_str::<AppConfig>(&raw) {
                    return Some(cfg);
                }
            }
        }
        None
    }

    pub fn from_deeplink(uri: &str) -> Option<Self> {
        let parsed = Url::parse(uri).ok()?;
        if parsed.scheme() != "smuthexam" {
            return None;
        }
        for (k, v) in parsed.query_pairs() {
            if k == "d" {
                let bytes = decode_base64url(&v)?;
                let raw = String::from_utf8(bytes).ok()?;
                return serde_json::from_str::<AppConfig>(&raw).ok();
            }
        }
        None
    }

    fn candidate_paths(app_config_dir: Option<&Path>) -> Vec<PathBuf> {
        let mut paths = Vec::new();
        let names = ["smuthexam-config.smb", "config.json"];
        if let Ok(exe) = std::env::current_exe() {
            if let Some(dir) = exe.parent() {
                for n in &names {
                    paths.push(dir.join(n));
                }
            }
        }
        if let Some(dir) = app_config_dir {
            paths.push(dir.join("config.json"));
        }
        paths
    }

    pub fn allowed_host(&self) -> Option<String> {
        Url::parse(&self.moodle_url)
            .ok()
            .and_then(|u| u.host_str().map(|h| h.to_lowercase()))
    }

    pub fn user_agent(&self) -> String {
        let dev = Self::device_id();
        let platform = if cfg!(target_os = "android") {
            "android"
        } else if cfg!(target_os = "linux") {
            "linux"
        } else {
            "windows"
        };
        let os_ua = if cfg!(target_os = "linux") {
            "X11; Linux x86_64"
        } else {
            "Windows NT 10.0; Win64; x64"
        };
        format!(
            "Mozilla/5.0 ({}) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 SmuthExam/{} (Token: {}; Device: {}; Platform: {})",
            os_ua, env!("CARGO_PKG_VERSION"), self.secret_token, dev, platform
        )
    }

    /// Generate a stable, privacy-safe hardware device hash (32 hex chars).
    pub fn device_id() -> String {
        let raw = read_machine_guid().unwrap_or_else(|| {
            let host = std::env::var("COMPUTERNAME")
                .or_else(|_| std::env::var("HOSTNAME"))
                .unwrap_or_else(|_| "unknown".into());
            let user = std::env::var("USERNAME")
                .or_else(|_| std::env::var("USER"))
                .unwrap_or_else(|_| "user".into());
            format!("{host}:{user}")
        });
        let mut hasher = Sha256::new();
        hasher.update(b"smuthexam-device:");
        hasher.update(raw.as_bytes());
        let digest = hasher.finalize();
        digest.iter().take(16).map(|b| format!("{b:02x}")).collect()
    }
}

#[cfg(windows)]
fn read_machine_guid() -> Option<String> {
    use windows::core::PCWSTR;
    use windows::Win32::System::Registry::{RegGetValueW, HKEY_LOCAL_MACHINE, RRF_RT_REG_SZ};

    let subkey: Vec<u16> = "SOFTWARE\\Microsoft\\Cryptography\0".encode_utf16().collect();
    let value: Vec<u16> = "MachineGuid\0".encode_utf16().collect();
    let mut buf = [0u16; 128];
    let mut size = (buf.len() * 2) as u32;
    let status = unsafe {
        RegGetValueW(
            HKEY_LOCAL_MACHINE,
            PCWSTR(subkey.as_ptr()),
            PCWSTR(value.as_ptr()),
            RRF_RT_REG_SZ,
            None,
            Some(buf.as_mut_ptr() as *mut _),
            Some(&mut size),
        )
    };
    if status.is_ok() {
        let len = (size as usize / 2).saturating_sub(1);
        let guid = String::from_utf16_lossy(&buf[..len]);
        if !guid.trim().is_empty() {
            return Some(guid.trim().to_string());
        }
    }
    None
}

#[cfg(target_os = "linux")]
fn read_machine_guid() -> Option<String> {
    for path in ["/etc/machine-id", "/var/lib/dbus/machine-id"] {
        if let Ok(raw) = fs::read_to_string(path) {
            let trimmed = raw.trim();
            if !trimmed.is_empty() {
                return Some(trimmed.to_string());
            }
        }
    }
    None
}

#[cfg(all(not(windows), not(target_os = "linux")))]
fn read_machine_guid() -> Option<String> {
    None
}

fn decode_base64url(input: &str) -> Option<Vec<u8>> {
    let mut out = Vec::with_capacity(input.len() * 3 / 4);
    let mut buf: u32 = 0;
    let mut bits: u8 = 0;
    for b in input.bytes() {
        let val = match b {
            b'A'..=b'Z' => b - b'A',
            b'a'..=b'z' => b - b'a' + 26,
            b'0'..=b'9' => b - b'0' + 52,
            b'-' | b'+' => 62,
            b'_' | b'/' => 63,
            b'=' => break,
            _ => return None,
        };
        buf = (buf << 6) | (val as u32);
        bits += 6;
        if bits >= 8 {
            bits -= 8;
            out.push(((buf >> bits) & 0xFF) as u8);
        }
    }
    Some(out)
}
