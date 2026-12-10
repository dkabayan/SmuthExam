mod config;
mod lockdown_win;
mod updater;

use config::AppConfig;
use serde::Serialize;
use std::sync::Mutex;
use std::time::Instant;
use tauri::{Emitter, Manager, State, WebviewUrl};
#[cfg(not(target_os = "android"))]
use tauri::{LogicalPosition, LogicalSize, WebviewBuilder, WindowBuilder, WindowEvent};
use url::Url;

const TOOLBAR_HEIGHT: f64 = 44.0;

struct AppState {
    config: Mutex<AppConfig>,
    modal_open: Mutex<bool>,
    focus_lost_at: Mutex<Option<Instant>>,
}

#[derive(Serialize)]
struct SystemStatus {
    battery_percent: Option<u8>,
    charging: bool,
    moodle_host: String,
    lockdown: bool,
    exit_shortcut: String,
    app_version: String,
}

#[derive(Serialize)]
struct WifiStatus {
    current_ssid: Option<String>,
    allowed_ssids: Vec<String>,
    available_ssids: Vec<String>,
    is_allowed: bool,
}

#[tauri::command]
fn get_wifi_status(state: State<AppState>) -> WifiStatus {
    let current_ssid = lockdown_win::get_connected_ssid();
    let allowed_ssids = state
        .config
        .lock()
        .map(|g| g.allowed_ssids.clone())
        .unwrap_or_default();
    let available_ssids = lockdown_win::list_available_ssids();
    let is_allowed = if allowed_ssids.is_empty() {
        true
    } else if let Some(ref cur) = current_ssid {
        allowed_ssids.iter().any(|s| s.eq_ignore_ascii_case(cur))
    } else {
        false
    };
    WifiStatus {
        current_ssid,
        allowed_ssids,
        available_ssids,
        is_allowed,
    }
}

#[tauri::command]
fn connect_wifi(state: State<AppState>, ssid: String) -> Result<(), String> {
    let allowed_ssids = state
        .config
        .lock()
        .map(|g| g.allowed_ssids.clone())
        .unwrap_or_default();
    if !allowed_ssids.is_empty()
        && !allowed_ssids.iter().any(|s| s.eq_ignore_ascii_case(&ssid))
    {
        return Err("Access Point tidak diizinkan untuk ujian.".to_string());
    }
    lockdown_win::connect_wifi_ssid(&ssid)
}

#[tauri::command]
fn get_system_status(state: State<AppState>) -> SystemStatus {
    let (battery_percent, charging) = lockdown_win::battery_status();
    let cfg = state.config.lock().map(|g| g.clone()).unwrap_or_default();
    SystemStatus {
        battery_percent,
        charging,
        moodle_host: cfg.allowed_host().unwrap_or_default(),
        lockdown: cfg.lockdown,
        exit_shortcut: cfg.exit_shortcut,
        app_version: env!("CARGO_PKG_VERSION").to_string(),
    }
}

#[tauri::command]
fn get_app_settings(state: State<AppState>, pin: String) -> Result<AppConfig, String> {
    let cfg = state.config.lock().map_err(|e| e.to_string())?;
    if pin.trim() != cfg.settings_pin {
        return Err("PIN pengaturan salah.".to_string());
    }
    Ok(cfg.clone())
}

#[tauri::command]
fn save_app_settings(
    app: tauri::AppHandle,
    state: State<AppState>,
    pin: String,
    mut new_config: AppConfig,
) -> Result<(), String> {
    new_config.lockdown = true;
    {
        let mut cfg = state.config.lock().map_err(|e| e.to_string())?;
        if pin.trim() != cfg.settings_pin {
            return Err("PIN pengaturan saat ini salah.".to_string());
        }
        let dir = app.path().app_config_dir().map_err(|e| e.to_string())?;
        new_config.save_to_dir(&dir)?;
        lockdown_win::set_exit_shortcut(&new_config.exit_shortcut);
        lockdown_win::set_lockdown_keys(true);
        *cfg = new_config.clone();
    }
    if let Some(wv) = app.get_webview("moodle") {
        let target = new_config.moodle_url;
        let _ = wv.eval(&format!("window.location.href = {:?};", target));
    }
    Ok(())
}

#[tauri::command]
fn export_smuth_file(state: State<AppState>, pin: String) -> Result<String, String> {
    let cfg = state.config.lock().map_err(|e| e.to_string())?;
    if pin.trim() != cfg.settings_pin {
        return Err("PIN pengaturan salah.".to_string());
    }
    let base = std::env::var_os("USERPROFILE")
        .or_else(|| std::env::var_os("HOME"))
        .map(|p| {
            let desktop = std::path::PathBuf::from(&p).join("Desktop");
            if desktop.is_dir() {
                desktop
            } else {
                std::path::PathBuf::from(p)
            }
        })
        .unwrap_or_else(std::env::temp_dir);
    let out_path = base.join("smuthexam-config.smb");
    let json = serde_json::to_string_pretty(&*cfg).map_err(|e| e.to_string())?;
    std::fs::write(&out_path, json).map_err(|e| e.to_string())?;
    Ok(out_path.to_string_lossy().to_string())
}

#[tauri::command]
fn reload_moodle(app: tauri::AppHandle) -> Result<(), String> {
    if let Some(wv) = app.get_webview("moodle") {
        wv.eval("window.location.reload();").map_err(|e| e.to_string())?;
    }
    Ok(())
}

#[tauri::command]
fn set_moodle_zoom(app: tauri::AppHandle, factor: f64) -> Result<(), String> {
    let clamped = factor.clamp(0.5, 2.0);
    #[cfg(not(target_os = "android"))]
    if let Some(wv) = app.get_webview("moodle") {
        wv.set_zoom(clamped).map_err(|e| e.to_string())?;
    }
    #[cfg(target_os = "android")]
    if let Some(wv) = app.get_webview_window("moodle") {
        let _ = wv.set_zoom(clamped);
    }
    Ok(())
}

#[tauri::command]
fn set_exit_modal(app: tauri::AppHandle, state: State<AppState>, open: bool) -> Result<(), String> {
    *state.modal_open.lock().map_err(|e| e.to_string())? = open;
    layout_webviews(&app, open);
    Ok(())
}

#[tauri::command]
fn verify_exit_pin_and_quit(
    app: tauri::AppHandle,
    state: State<AppState>,
    pin: String,
) -> Result<bool, String> {
    let expected = state.config.lock().map_err(|e| e.to_string())?.exit_pin.clone();
    if pin.trim() != expected {
        return Ok(false);
    }

    if let Some(wv) = app.get_webview("moodle") {
        let _ = wv.clear_all_browsing_data();
    }
    lockdown_win::clear_clipboard();
    lockdown_win::stop_keyboard_hook();
    app.exit(0);
    Ok(true)
}

#[cfg(not(target_os = "android"))]
fn layout_webviews(app: &tauri::AppHandle, modal_open: bool) {
    let Some(window) = app.get_window("main") else {
        return;
    };
    let Ok(inner) = window.inner_size() else {
        return;
    };
    let scale = window.scale_factor().unwrap_or(1.0);
    let logical = inner.to_logical::<f64>(scale);
    let w = logical.width.max(320.0);
    let h = logical.height.max(240.0);

    if let Some(toolbar) = app.get_webview("toolbar") {
        let tb_h = if modal_open { h } else { TOOLBAR_HEIGHT };
        let _ = toolbar.set_position(LogicalPosition::new(0.0, 0.0));
        let _ = toolbar.set_size(LogicalSize::new(w, tb_h));
    }

    if let Some(moodle) = app.get_webview("moodle") {
        if modal_open {
            let _ = moodle.set_position(LogicalPosition::new(0.0, h));
            let _ = moodle.set_size(LogicalSize::new(w, 1.0));
        } else {
            let moodle_h = (h - TOOLBAR_HEIGHT).max(100.0);
            let _ = moodle.set_position(LogicalPosition::new(0.0, TOOLBAR_HEIGHT));
            let _ = moodle.set_size(LogicalSize::new(w, moodle_h));
        }
    }
}

#[cfg(target_os = "android")]
fn layout_webviews(_app: &tauri::AppHandle, _modal_open: bool) {}

fn is_url_allowed(url: &Url, allowed_host: &Option<String>) -> bool {
    match url.scheme() {
        "about" | "blob" | "data" => true,
        "http" | "https" => match (url.host_str(), allowed_host) {
            (Some(host), Some(allowed)) => host.eq_ignore_ascii_case(allowed),
            _ => false,
        },
        _ => false,
    }
}

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    lockdown_win::register_smuth_association();
    let app_dir_cfg = dirs_config_fallback();
    let cfg = if let Some(arg) = std::env::args().nth(1) {
        if let Some(imported) = AppConfig::from_arg(&arg) {
            if let Some(ref dir) = app_dir_cfg {
                let _ = imported.save_to_dir(dir);
            }
            imported
        } else {
            AppConfig::load_with_dir(app_dir_cfg.as_deref())
        }
    } else {
        AppConfig::load_with_dir(app_dir_cfg.as_deref())
    };
    let allowed_host = cfg.allowed_host();
    let ua = cfg.user_agent();
    let lockdown = true;
    let exit_shortcut = cfg.exit_shortcut.clone();
    let moodle_url = Url::parse(&cfg.moodle_url)
        .unwrap_or_else(|_| Url::parse("https://elearning.smaplusmuthahhari.sch.id").unwrap());

    if updater::check_and_apply_update(&cfg.moodle_url) {
        return;
    }

    lockdown_win::clear_clipboard();
    lockdown_win::set_exit_shortcut(&exit_shortcut);
    lockdown_win::set_lockdown_keys(lockdown);
    if lockdown {
        if lockdown_win::is_remote_session() {
            lockdown_win::show_error_dialog(
                "SmuthExam",
                "Sesi Remote Desktop (RDP) tidak diizinkan saat ujian.",
            );
            return;
        }
        if !lockdown_win::prompt_and_close_open_apps() {
            return;
        }
        let forbidden = lockdown_win::find_forbidden_processes();
        if !forbidden.is_empty() {
            lockdown_win::show_error_dialog(
                "SmuthExam",
                &format!(
                    "Tutup aplikasi berikut sebelum memulai ujian:\n{}",
                    forbidden.join(", ")
                ),
            );
            return;
        }
        lockdown_win::blackout_secondary_monitors();
    }
    lockdown_win::start_keyboard_hook();

    tauri::Builder::default()
        .manage(AppState {
            config: Mutex::new(cfg),
            modal_open: Mutex::new(false),
            focus_lost_at: Mutex::new(None),
        })
        .invoke_handler(tauri::generate_handler![
            get_system_status,
            get_wifi_status,
            connect_wifi,
            get_app_settings,
            save_app_settings,
            export_smuth_file,
            reload_moodle,
            set_moodle_zoom,
            set_exit_modal,
            verify_exit_pin_and_quit,
        ])
        .setup(move |app| {
            let nav_host = allowed_host.clone();
            let anti_inspect_js = r#"
                document.addEventListener('contextmenu', function(e) { e.preventDefault(); }, true);
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'F12' || (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J' || e.key === 'C')) || (e.ctrlKey && (e.key === 'u' || e.key === 'U'))) {
                        e.preventDefault();
                        e.stopPropagation();
                    }
                }, true);

                (function() {
                    const style = document.createElement('style');
                    style.textContent = 'html, body { overscroll-behavior: none !important; overscroll-behavior-y: none !important; }';
                    (document.head || document.documentElement).appendChild(style);
                    const QUEUE_KEY = 'smuthexam_violation_queue';
                    const ACTIVE_ATTEMPT_KEY = 'smuthexam_active_attempt';
                    const ATTEMPT_URL_KEY = 'smuthexam_attempt_url';
                    const PLATFORM = /Android/i.test(navigator.userAgent)
                        ? 'android'
                        : (/Linux/i.test(navigator.userAgent) ? 'linux' : 'windows');
                    function getAttemptId() {
                        const p = new URLSearchParams(window.location.search);
                        const id = parseInt(p.get('attempt') || '0', 10);
                        if (id > 0) return id;
                        return parseInt(sessionStorage.getItem(ACTIVE_ATTEMPT_KEY) || '0', 10);
                    }
                    function isExamPath(pathname) {
                        return pathname.includes('/mod/quiz/attempt.php')
                            || pathname.includes('/mod/quiz/summary.php')
                            || pathname.includes('/mod/quiz/view.php')
                            || pathname.includes('/mod/quiz/processattempt.php')
                            || pathname.includes('/mod/quiz/review.php')
                            || pathname.includes('/mod/quiz/accessrule/smuthexam/');
                    }
                    function getSesskey() {
                        if (window.M && window.M.cfg && window.M.cfg.sesskey) return window.M.cfg.sesskey;
                        const inp = document.querySelector('input[name="sesskey"]');
                        if (inp && inp.value) return inp.value;
                        const lnk = document.querySelector('a[href*="sesskey="]');
                        if (lnk) {
                            try { return new URL(lnk.href).searchParams.get('sesskey') || ''; } catch (_) {}
                        }
                        return '';
                    }
                    function showBanner(msg, locked, returnUrl) {
                        let el = document.getElementById('smuthexam-banner');
                        if (!el) {
                            el = document.createElement('div');
                            el.id = 'smuthexam-banner';
                            el.style.cssText = 'position:fixed;top:8px;right:12px;z-index:999999;padding:10px 16px;border-radius:8px;font-family:sans-serif;font-size:13px;font-weight:600;box-shadow:0 4px 12px rgba(0,0,0,0.3);color:#fff;max-width:420px;';
                            document.body.appendChild(el);
                        }
                        el.style.background = locked ? '#dc2626' : '#d97706';
                        el.textContent = msg;
                        if (returnUrl) {
                            const btn = document.createElement('button');
                            btn.textContent = 'Kembali ke Ujian';
                            btn.style.cssText = 'display:block;margin-top:8px;padding:4px 10px;border:none;border-radius:4px;background:#fff;color:#0f172a;font-weight:700;cursor:pointer;';
                            btn.onclick = () => { window.location.href = returnUrl; };
                            el.appendChild(btn);
                        }
                        if (!locked && !returnUrl) {
                            clearTimeout(window.__smuthBannerTimer);
                            window.__smuthBannerTimer = setTimeout(() => { if (el) el.remove(); }, 8000);
                        }
                    }
                    async function callMoodle(methodname, args) {
                        const sesskey = getSesskey();
                        if (!sesskey) throw new Error('no sesskey');
                        const res = await fetch('/lib/ajax/service.php?sesskey=' + encodeURIComponent(sesskey) + '&info=' + encodeURIComponent(methodname), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify([{ index: 0, methodname, args }])
                        });
                        const data = await res.json();
                        if (!Array.isArray(data) || data[0].error) {
                            throw new Error('rpc error');
                        }
                        return data[0].data;
                    }
                    function enqueue(item) {
                        const q = JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]');
                        q.push(item);
                        localStorage.setItem(QUEUE_KEY, JSON.stringify(q));
                    }
                    async function flushQueue() {
                        const q = JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]');
                        if (!q.length || !navigator.onLine) return;
                        const remaining = [];
                        for (const item of q) {
                            try {
                                const r = await callMoodle('quizaccess_smuthexam_log_violation', item);
                                handleViolationResponse(r);
                            } catch (_) {
                                remaining.push(item);
                            }
                        }
                        localStorage.setItem(QUEUE_KEY, JSON.stringify(remaining));
                    }
                    function handleViolationResponse(r) {
                        if (!r || r.ignored) return;
                        if (r.locked) {
                            showBanner('Attempt dikunci karena melebihi batas keluar aplikasi. Hubungi pengawas.', true);
                            setTimeout(() => window.location.reload(), 1500);
                        } else if (r.maxviolations > 0) {
                            showBanner('Peringatan: Anda keluar aplikasi ' + r.count + ' dari ' + r.maxviolations + ' kali yang diizinkan.', false);
                        } else {
                            showBanner('Peringatan: Anda keluar aplikasi (' + r.count + ' kali).', false);
                        }
                    }
                    let lastFocusReportAt = 0;
                    window.__smuthReportViolation = async function(eventtype, duration) {
                        const attemptid = getAttemptId();
                        if (!attemptid) return;
                        if (eventtype === 'focus_lost' || eventtype === 'unpinned') {
                            const now = Date.now();
                            if (now - lastFocusReportAt < 3000) return;
                            lastFocusReportAt = now;
                        }
                        const payload = { attemptid, eventtype, duration: Math.max(0, duration | 0), platform: PLATFORM };
                        if (!navigator.onLine) {
                            enqueue(payload);
                            showBanner('Keluar aplikasi dicatat (offline, akan dikirim saat online).', false);
                            return;
                        }
                        try {
                            const r = await callMoodle('quizaccess_smuthexam_log_violation', payload);
                            handleViolationResponse(r);
                        } catch (_) {
                            enqueue(payload);
                        }
                    };
                    window.__smuthBlockedNav = function(blockedUrl) {
                        let host = blockedUrl;
                        try { host = new URL(blockedUrl).host || blockedUrl; } catch (_) {}
                        showBanner('PERINGATAN: Akses ke halaman luar (' + host + ') diblokir! Kejadian ini dicatat.', true, sessionStorage.getItem(ATTEMPT_URL_KEY) || '');
                        if (getAttemptId() > 0) {
                            window.__smuthReportViolation('external_url', 1);
                        }
                    };
                    document.addEventListener('click', function(e) {
                        const a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
                        if (!a) return;
                        try {
                            const targetUrl = new URL(a.href, window.location.href);
                            if ((targetUrl.protocol === 'http:' || targetUrl.protocol === 'https:') && targetUrl.host.toLowerCase() !== window.location.host.toLowerCase()) {
                                e.preventDefault();
                                e.stopPropagation();
                                window.__smuthBlockedNav(targetUrl.href);
                            }
                        } catch (_) {}
                    }, true);
                    window.addEventListener('DOMContentLoaded', function() {
                        const path = window.location.pathname;
                        const p = new URLSearchParams(window.location.search);
                        const urlAttempt = parseInt(p.get('attempt') || '0', 10);
                        if ((path.includes('/mod/quiz/attempt.php') || path.includes('/mod/quiz/summary.php')) && urlAttempt > 0) {
                            sessionStorage.setItem(ACTIVE_ATTEMPT_KEY, String(urlAttempt));
                            sessionStorage.setItem(ATTEMPT_URL_KEY, window.location.href);
                        } else if (path.includes('/mod/quiz/review.php')) {
                            sessionStorage.removeItem(ACTIVE_ATTEMPT_KEY);
                            sessionStorage.removeItem(ATTEMPT_URL_KEY);
                        } else {
                            const activeId = parseInt(sessionStorage.getItem(ACTIVE_ATTEMPT_KEY) || '0', 10);
                            if (activeId > 0 && !isExamPath(path)) {
                                const retUrl = sessionStorage.getItem(ATTEMPT_URL_KEY) || '';
                                showBanner('Ujian masih berlangsung. Klik tombol untuk kembali ke halaman soal.', false, retUrl);
                            }
                        }
                    });
                    async function sendHeartbeat() {
                        const attemptid = getAttemptId();
                        if (!attemptid || !navigator.onLine) return;
                        await flushQueue();
                        try {
                            const hb = await callMoodle('quizaccess_smuthexam_heartbeat', { attemptid });
                            if (hb && hb.locked) {
                                showBanner('Attempt dikunci. Hubungi pengawas.', true);
                                setTimeout(() => window.location.reload(), 1500);
                            } else if (hb && hb.broadcast && hb.broadcast !== window.__lastBroadcast) {
                                window.__lastBroadcast = hb.broadcast;
                                showBanner('Pengumuman Pengawas: ' + hb.broadcast, false);
                            }
                        } catch (_) {}
                    }
                    let hiddenAt = 0;
                    document.addEventListener('visibilitychange', () => {
                        if (document.hidden) {
                            hiddenAt = Date.now();
                        } else if (hiddenAt > 0) {
                            const elapsedMs = Date.now() - hiddenAt;
                            hiddenAt = 0;
                            if (elapsedMs >= 2000 && !window.__smuthNativeFocusHandled) {
                                const secs = Math.max(1, Math.round(elapsedMs / 1000));
                                window.__smuthReportViolation('focus_lost', secs);
                            }
                            window.__smuthNativeFocusHandled = false;
                        }
                    });
                    let offlineSince = navigator.onLine ? 0 : Date.now();
                    let offlineAlerted = false;
                    function showOfflinePopup() {
                        if (document.getElementById('smuth-offline-modal')) return;
                        const overlay = document.createElement('div');
                        overlay.id = 'smuth-offline-modal';
                        overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483647;background:rgba(15,23,42,0.82);display:flex;align-items:center;justify-content:center;padding:16px;font-family:sans-serif;';
                        overlay.innerHTML = '<div style="max-width:400px;width:100%;background:#1e293b;color:#f8fafc;border:2px solid #ef4444;border-radius:12px;padding:20px;box-shadow:0 12px 32px rgba(0,0,0,0.5);">'
                            + '<h3 style="margin:0 0 8px;color:#fca5a5;font-size:16px;">Peringatan: Koneksi Offline > 5 Menit</h3>'
                            + '<p style="margin:0 0 14px;font-size:13px;line-height:1.5;color:#e2e8f0;">Koneksi internet Anda terputus lebih dari 5 menit. Jawaban ujian tidak dapat tersinkron ke server. Segera periksa jaringan/WiFi atau hubungi pengawas.</p>'
                            + '<button id="smuth-offline-close" style="padding:8px 14px;border:0;border-radius:6px;background:#dc2626;color:#fff;font-weight:700;cursor:pointer;">Mengerti</button>'
                            + '</div>';
                        (document.body || document.documentElement).appendChild(overlay);
                        const btn = document.getElementById('smuth-offline-close');
                        if (btn) btn.onclick = () => overlay.remove();
                    }
                    function hideOfflinePopup() {
                        const el = document.getElementById('smuth-offline-modal');
                        if (el) el.remove();
                    }
                    window.addEventListener('offline', () => {
                        if (!offlineSince) offlineSince = Date.now();
                    });
                    window.addEventListener('online', () => {
                        offlineSince = 0;
                        offlineAlerted = false;
                        hideOfflinePopup();
                        flushQueue();
                    });
                    if (window.__smuthAndroid && window.__smuthAndroid.showKeyboard) {
                        function isEditable(el) {
                            if (!el) return false;
                            const tag = (el.tagName || '').toUpperCase();
                            return tag === 'INPUT' || tag === 'TEXTAREA' || el.isContentEditable;
                        }
                        function bindKb(doc) {
                            if (!doc || doc.__smuthKbBound) return;
                            doc.__smuthKbBound = true;
                            doc.addEventListener('focusin', (e) => {
                                if (isEditable(e.target)) window.__smuthAndroid.showKeyboard();
                            }, true);
                            doc.addEventListener('touchend', (e) => {
                                if (isEditable(e.target)) window.__smuthAndroid.showKeyboard();
                            }, true);
                        }
                        bindKb(document);
                        setInterval(() => {
                            document.querySelectorAll('iframe').forEach((f) => {
                                try {
                                    if (f.contentDocument) bindKb(f.contentDocument);
                                } catch (_) {}
                            });
                        }, 1500);
                    }
                    setInterval(() => {
                        if (!navigator.onLine) {
                            if (!offlineSince) offlineSince = Date.now();
                            if (!offlineAlerted && (Date.now() - offlineSince) >= 300000) {
                                offlineAlerted = true;
                                showOfflinePopup();
                            }
                        } else {
                            offlineSince = 0;
                            offlineAlerted = false;
                            hideOfflinePopup();
                        }
                    }, 10000);
                    setTimeout(sendHeartbeat, 2000);
                    setInterval(sendHeartbeat, 15000);
                })();
            "#;

            #[cfg(target_os = "android")]
            {
                let handle_nav = app.handle().clone();
                let handle_win = app.handle().clone();
                let moodle = tauri::WebviewWindowBuilder::new(app, "moodle", WebviewUrl::External(moodle_url))
                    .user_agent(&ua)
                    .initialization_script(anti_inspect_js)
                    .on_navigation(move |url| {
                        let allowed = is_url_allowed(url, &nav_host);
                        if !allowed {
                            if let Some(wv) = handle_nav.get_webview_window("moodle") {
                                let safe = url.as_str().replace('\'', "");
                                let _ = wv.eval(&format!("window.__smuthBlockedNav && window.__smuthBlockedNav('{}');", safe));
                            }
                        }
                        allowed
                    })
                    .on_new_window(move |url, _features| {
                        if let Some(wv) = handle_win.get_webview_window("moodle") {
                            let safe = url.as_str().replace('\'', "");
                            let _ = wv.eval(&format!("window.__smuthBlockedNav && window.__smuthBlockedNav('{}');", safe));
                        }
                        tauri::webview::NewWindowResponse::Deny
                    })
                    .build()?;
                let _ = moodle.clear_all_browsing_data();
            }

            #[cfg(not(target_os = "android"))]
            {
                let mut win_builder = WindowBuilder::new(app, "main")
                    .title("SmuthExam")
                    .inner_size(1280.0, 800.0);

                if let Some(icon) = app.default_window_icon().cloned() {
                    win_builder = win_builder.icon(icon)?;
                }

                if lockdown {
                    win_builder = win_builder
                        .fullscreen(true)
                        .always_on_top(true)
                        .decorations(false)
                        .resizable(false);
                }

                let window = win_builder.build()?;

                let scale = window.scale_factor().unwrap_or(1.0);
                let logical = window.inner_size()?.to_logical::<f64>(scale);
                let w = logical.width.max(320.0);
                let h = logical.height.max(240.0);

                // Top toolbar webview
                let _toolbar = window.add_child(
                    WebviewBuilder::new("toolbar", WebviewUrl::App("index.html".into())),
                    LogicalPosition::new(0.0, 0.0),
                    LogicalSize::new(w, TOOLBAR_HEIGHT),
                )?;

                // Bottom Moodle webview (no iframe needed, bypasses X-Frame-Options)
                let handle_nav = app.handle().clone();
                let handle_win = app.handle().clone();
                let moodle = window.add_child(
                    WebviewBuilder::new("moodle", WebviewUrl::External(moodle_url))
                        .user_agent(&ua)
                        .initialization_script(anti_inspect_js)
                        .on_navigation(move |url| {
                            let allowed = is_url_allowed(url, &nav_host);
                            if !allowed {
                                if let Some(wv) = handle_nav.get_webview("moodle") {
                                    let safe = url.as_str().replace('\'', "");
                                    let _ = wv.eval(&format!("window.__smuthBlockedNav && window.__smuthBlockedNav('{}');", safe));
                                }
                            }
                            allowed
                        })
                        .on_new_window(move |url, _features| {
                            if let Some(wv) = handle_win.get_webview("moodle") {
                                let safe = url.as_str().replace('\'', "");
                                let _ = wv.eval(&format!("window.__smuthBlockedNav && window.__smuthBlockedNav('{}');", safe));
                            }
                            tauri::webview::NewWindowResponse::Deny
                        }),
                    LogicalPosition::new(0.0, TOOLBAR_HEIGHT),
                    LogicalSize::new(w, (h - TOOLBAR_HEIGHT).max(100.0)),
                )?;

                // Clear session on startup (FR-04)
                let _ = moodle.clear_all_browsing_data();

                let shortcut_handle = app.handle().clone();
                lockdown_win::set_exit_shortcut_callback(move || {
                    let main_handle = shortcut_handle.clone();
                    let _ = shortcut_handle.run_on_main_thread(move || {
                        if let Ok(mut g) = main_handle.state::<AppState>().modal_open.lock() {
                            *g = true;
                        }
                        layout_webviews(&main_handle, true);
                        if let Some(tb) = main_handle.get_webview("toolbar") {
                            let _ = tb.set_focus();
                            let _ = main_handle.emit("smuth://open-exit", ());
                            let _ = tb.eval("window.__smuthOpenExit && window.__smuthOpenExit();");
                        } else {
                            lockdown_win::stop_keyboard_hook();
                            main_handle.exit(0);
                        }
                    });
                });

                #[cfg(windows)]
                let main_hwnd: isize = window.hwnd().map(|h| h.0 as isize).unwrap_or(0);
                #[cfg(not(windows))]
                let main_hwnd: isize = 0;

                let guard_handle = app.handle().clone();
                std::thread::spawn(move || loop {
                    std::thread::sleep(std::time::Duration::from_millis(250));
                    lockdown_win::dismiss_task_view(main_hwnd);
                    if !lockdown_win::is_on_current_virtual_desktop(main_hwnd) {
                        lockdown_win::escape_other_virtual_desktop(main_hwnd);
                    }
                    if lockdown_win::is_foreground_external() {
                        let h = guard_handle.clone();
                        let _ = guard_handle.run_on_main_thread(move || {
                            if let Some(w) = h.get_window("main") {
                                let _ = w.set_always_on_top(true);
                                let _ = w.set_focus();
                            }
                        });
                    }
                });

                let handle = app.handle().clone();
                window.on_window_event(move |event| match event {
                    WindowEvent::Resized(_) => {
                        let modal_open = handle
                            .state::<AppState>()
                            .modal_open
                            .lock()
                            .map(|g| *g)
                            .unwrap_or(false);
                        layout_webviews(&handle, modal_open);
                    }
                    WindowEvent::Focused(focused) => {
                        let state = handle.state::<AppState>();
                        let modal_open = state.modal_open.lock().map(|g| *g).unwrap_or(false);
                        if !focused {
                            if !modal_open {
                                if let Ok(mut guard) = state.focus_lost_at.lock() {
                                    if guard.is_none() {
                                        *guard = Some(Instant::now());
                                    }
                                }
                            }
                        } else if let Ok(mut guard) = state.focus_lost_at.lock() {
                            if let Some(started) = guard.take() {
                                let secs = started.elapsed().as_secs().max(1);
                                if let Some(wv) = handle.get_webview("moodle") {
                                    let js = format!(
                                        "window.__smuthNativeFocusHandled = true; window.__smuthReportViolation && window.__smuthReportViolation('focus_lost', {});",
                                        secs
                                    );
                                    let _ = wv.eval(&js);
                                }
                            }
                        }
                    }
                    WindowEvent::CloseRequested { api, .. } => {
                        // Prevent Alt+F4 / taskbar close without Exit PIN
                        api.prevent_close();
                    }
                    _ => {}
                });
            }

            Ok(())
        })
        .run(tauri::generate_context!())
        .expect("error while running SmuthExam");
}

fn dirs_config_fallback() -> Option<std::path::PathBuf> {
    #[cfg(windows)]
    {
        std::env::var_os("APPDATA")
            .map(|p| std::path::PathBuf::from(p).join("id.sch.smaplusmuthahhari.smuthexam"))
    }
    #[cfg(target_os = "linux")]
    {
        std::env::var_os("XDG_CONFIG_HOME")
            .map(std::path::PathBuf::from)
            .or_else(|| std::env::var_os("HOME").map(|h| std::path::PathBuf::from(h).join(".config")))
            .map(|p| p.join("id.sch.smaplusmuthahhari.smuthexam"))
    }
    #[cfg(all(not(windows), not(target_os = "linux")))]
    {
        None
    }
}
