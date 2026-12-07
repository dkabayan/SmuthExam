#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]

#[path = "../config.rs"]
mod config;

use config::AppConfig;
use tauri::{WebviewUrl, WebviewWindowBuilder};

#[tauri::command]
fn get_default_config() -> AppConfig {
    AppConfig::default()
}

#[tauri::command]
fn apply_to_local_pc(cfg: AppConfig) -> Result<String, String> {
    let dir = std::env::var_os("APPDATA")
        .map(|p| std::path::PathBuf::from(p).join("id.sch.smaplusmuthahhari.smuthexam"))
        .ok_or_else(|| "APPDATA tidak ditemukan".to_string())?;
    cfg.save_to_dir(&dir)?;
    Ok(dir.join("config.json").to_string_lossy().to_string())
}

#[tauri::command]
fn save_smuth_to_desktop(cfg: AppConfig, filename: String) -> Result<String, String> {
    let base = std::env::var_os("USERPROFILE")
        .map(|p| std::path::PathBuf::from(p).join("Desktop"))
        .unwrap_or_else(std::env::temp_dir);
    let clean = filename.trim().trim_end_matches(".smb");
    let fname = if clean.is_empty() {
        "smuthexam-config.smb".to_string()
    } else {
        format!("{clean}.smb")
    };
    let out = base.join(fname);
    let json = serde_json::to_string_pretty(&cfg).map_err(|e| e.to_string())?;
    std::fs::write(&out, json).map_err(|e| e.to_string())?;
    Ok(out.to_string_lossy().to_string())
}

fn main() {
    tauri::Builder::default()
        .invoke_handler(tauri::generate_handler![
            get_default_config,
            apply_to_local_pc,
            save_smuth_to_desktop,
        ])
        .setup(|app| {
            let mut wb = WebviewWindowBuilder::new(
                app,
                "configtool",
                WebviewUrl::App("configtool.html".into()),
            )
            .title("SmuthConfigTool — Konfigurasi Ujian SmuthExam")
            .inner_size(680.0, 650.0)
            .resizable(true);

            if let Some(icon) = app.default_window_icon().cloned() {
                wb = wb.icon(icon)?;
            }
            wb.build()?;
            Ok(())
        })
        .run(tauri::generate_context!())
        .expect("error running SmuthConfigTool");
}
