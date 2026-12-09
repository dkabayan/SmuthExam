const { invoke } = window.__TAURI__.core;

const btnReload = document.getElementById("btn-reload");
const btnZoomOut = document.getElementById("btn-zoom-out");
const btnZoomIn = document.getElementById("btn-zoom-in");
const zoomLabel = document.getElementById("zoom-label");
const btnExit = document.getElementById("btn-exit");
const exitModal = document.getElementById("exit-modal");
const pinInput = document.getElementById("pin-input");
const pinError = document.getElementById("pin-error");
const btnCancelExit = document.getElementById("btn-cancel-exit");
const btnConfirmExit = document.getElementById("btn-confirm-exit");
const netStatus = document.getElementById("net-status");
const btnWifi = document.getElementById("btn-wifi");
const wifiModal = document.getElementById("wifi-modal");
const wifiCurrent = document.getElementById("wifi-current");
const wifiWarning = document.getElementById("wifi-warning");
const wifiList = document.getElementById("wifi-list");
const btnRefreshWifi = document.getElementById("btn-refresh-wifi");
const btnCloseWifi = document.getElementById("btn-close-wifi");
const btnSettings = document.getElementById("btn-settings");
const settingsModal = document.getElementById("settings-modal");
const settingsAuth = document.getElementById("settings-auth");
const settingsForm = document.getElementById("settings-form");
const settingsPinInput = document.getElementById("settings-pin-input");
const settingsAuthErr = document.getElementById("settings-auth-err");
const btnCancelSettingsAuth = document.getElementById("btn-cancel-settings-auth");
const btnUnlockSettings = document.getElementById("btn-unlock-settings");
const btnCloseSettings = document.getElementById("btn-close-settings");
const btnSaveSettings = document.getElementById("btn-save-settings");
const btnExportSmuth = document.getElementById("btn-export-smuth");
const cfgUrl = document.getElementById("cfg-url");
const cfgToken = document.getElementById("cfg-token");
const cfgPin = document.getElementById("cfg-pin");
const cfgSettingsPin = document.getElementById("cfg-settings-pin");
const cfgSsids = document.getElementById("cfg-ssids");
const cfgShortcut = document.getElementById("cfg-shortcut");
const cfgLockdown = document.getElementById("cfg-lockdown");
const settingsSaveMsg = document.getElementById("settings-save-msg");
const batteryStatus = document.getElementById("battery-status");
const clockEl = document.getElementById("clock");

document.addEventListener("contextmenu", (e) => e.preventDefault());

function updateClock() {
  const now = new Date();
  clockEl.textContent = now.toLocaleTimeString("id-ID", { hour12: false });
}

function updateNetwork() {
  if (navigator.onLine) {
    netStatus.textContent = "Online";
    netStatus.className = "pill online";
  } else {
    netStatus.textContent = "Offline";
    netStatus.className = "pill offline";
  }
}

const brandEl = document.querySelector(".brand");
let activeExitShortcut = "Ctrl+Alt+B";
let activeAppVersion = "1.0.1";

async function updateSystemStatus() {
  try {
    const status = await invoke("get_system_status");
    if (status.app_version) {
      activeAppVersion = status.app_version;
      if (brandEl) {
        brandEl.textContent = `SmuthExam v${status.app_version}`;
      }
    }
    if (status.exit_shortcut) {
      activeExitShortcut = status.exit_shortcut;
    }
    if (status.battery_percent !== null && status.battery_percent !== undefined) {
      batteryStatus.textContent = `${status.battery_percent}%${status.charging ? " ⚡" : ""}`;
    } else {
      batteryStatus.textContent = "AC";
    }
  } catch (_) {
    batteryStatus.textContent = "--";
  }
}

async function openExitModal() {
  wifiModal.classList.add("hidden");
  settingsModal.classList.add("hidden");
  pinInput.value = "";
  pinError.classList.add("hidden");
  exitModal.classList.remove("hidden");
  await invoke("set_exit_modal", { open: true });
  setTimeout(() => pinInput.focus(), 50);
}
window.__smuthOpenExit = openExitModal;

async function refreshWifi(autoOpenIfBlocked) {
  try {
    const w = await invoke("get_wifi_status");
    btnWifi.textContent = w.current_ssid ? `WiFi: ${w.current_ssid}` : "WiFi: --";
    wifiCurrent.textContent = `Terhubung: ${w.current_ssid || "(Tidak terhubung)"}`;

    const targets = w.allowed_ssids.length > 0 ? w.allowed_ssids : w.available_ssids;
    wifiList.innerHTML = "";
    if (targets.length === 0) {
      wifiList.innerHTML = '<div class="wifi-item">Tidak ada Access Point terdeteksi.</div>';
    } else {
      targets.forEach((ssid) => {
        const row = document.createElement("div");
        row.className = "wifi-item";
        const label = document.createElement("span");
        label.textContent = ssid;
        const btn = document.createElement("button");
        btn.className = "btn";
        const isCurrent = w.current_ssid && w.current_ssid.toLowerCase() === ssid.toLowerCase();
        btn.textContent = isCurrent ? "Terhubung" : "Hubungkan";
        btn.disabled = !!isCurrent;
        btn.onclick = async () => {
          btn.disabled = true;
          btn.textContent = "...";
          try {
            await invoke("connect_wifi", { ssid });
            setTimeout(() => refreshWifi(false), 1500);
          } catch (e) {
            wifiWarning.textContent = String(e);
            wifiWarning.classList.remove("hidden");
            btn.disabled = false;
            btn.textContent = "Hubungkan";
          }
        };
        row.appendChild(label);
        row.appendChild(btn);
        wifiList.appendChild(row);
      });
    }

    if (!w.is_allowed) {
      wifiWarning.textContent = "WiFi saat ini tidak diizinkan. Pilih Access Point ujian:";
      wifiWarning.classList.remove("hidden");
      btnCloseWifi.disabled = true;
      if (autoOpenIfBlocked && exitModal.classList.contains("hidden")) {
        wifiModal.classList.remove("hidden");
        await invoke("set_exit_modal", { open: true });
      }
    } else {
      wifiWarning.classList.add("hidden");
      btnCloseWifi.disabled = false;
    }
  } catch (_) {}
}

async function openWifiModal() {
  await refreshWifi(false);
  wifiModal.classList.remove("hidden");
  await invoke("set_exit_modal", { open: true });
}

async function closeWifiModal() {
  wifiModal.classList.add("hidden");
  await invoke("set_exit_modal", { open: false });
}

let unlockedPin = "";

async function openSettingsModal() {
  wifiModal.classList.add("hidden");
  exitModal.classList.add("hidden");
  settingsPinInput.value = "";
  settingsAuthErr.classList.add("hidden");
  settingsSaveMsg.classList.add("hidden");
  settingsAuth.classList.remove("hidden");
  settingsForm.classList.add("hidden");
  settingsForm.style.display = "none";
  settingsModal.classList.remove("hidden");
  await invoke("set_exit_modal", { open: true });
  setTimeout(() => settingsPinInput.focus(), 50);
}

async function closeSettingsModal() {
  unlockedPin = "";
  settingsModal.classList.add("hidden");
  await invoke("set_exit_modal", { open: false });
}

async function unlockSettings() {
  try {
    const pin = settingsPinInput.value;
    const cfg = await invoke("get_app_settings", { pin });
    unlockedPin = pin;
    cfgUrl.value = cfg.moodle_url || "";
    cfgToken.value = cfg.secret_token || "";
    cfgPin.value = cfg.exit_pin || "";
    if (cfgSettingsPin) cfgSettingsPin.value = cfg.settings_pin || "654321";
    cfgSsids.value = (cfg.allowed_ssids || []).join(", ");
    cfgShortcut.value = cfg.exit_shortcut || "Ctrl+Alt+B";
    cfgLockdown.checked = !!cfg.lockdown;
    settingsAuth.classList.add("hidden");
    settingsForm.classList.remove("hidden");
    settingsForm.style.display = "flex";
  } catch (_) {
    settingsAuthErr.classList.remove("hidden");
    settingsPinInput.select();
  }
}

async function saveSettings() {
  try {
    const ssids = cfgSsids.value.split(",").map((s) => s.trim()).filter(Boolean);
    const newShortcut = cfgShortcut.value.trim() || "Ctrl+Alt+B";
    await invoke("save_app_settings", {
      pin: unlockedPin,
      newConfig: {
        moodle_url: cfgUrl.value.trim(),
        secret_token: cfgToken.value.trim(),
        exit_pin: cfgPin.value.trim(),
        settings_pin: (cfgSettingsPin ? cfgSettingsPin.value.trim() : "") || "654321",
        app_version: activeAppVersion,
        lockdown: cfgLockdown.checked,
        allowed_ssids: ssids,
        exit_shortcut: newShortcut,
      },
    });
    activeExitShortcut = newShortcut;
    await closeSettingsModal();
    refreshWifi(true);
  } catch (e) {
    settingsSaveMsg.textContent = String(e);
    settingsSaveMsg.classList.remove("hidden");
  }
}

async function closeExitModal() {
  exitModal.classList.add("hidden");
  await invoke("set_exit_modal", { open: false });
}

async function submitExitPin() {
  const ok = await invoke("verify_exit_pin_and_quit", { pin: pinInput.value });
  if (!ok) {
    pinError.classList.remove("hidden");
    pinInput.select();
  }
}

async function exportSmuth() {
  try {
    const path = await invoke("export_smuth_file", { pin: unlockedPin });
    settingsSaveMsg.style.color = "#4ade80";
    settingsSaveMsg.textContent = "Tersimpan: " + path;
    settingsSaveMsg.classList.remove("hidden");
  } catch (e) {
    settingsSaveMsg.textContent = String(e);
    settingsSaveMsg.classList.remove("hidden");
  }
}

let currentZoom = 1.0;

async function applyZoom(nextZoom) {
  currentZoom = Math.min(1.8, Math.max(0.6, Math.round(nextZoom * 10) / 10));
  if (zoomLabel) zoomLabel.textContent = `${Math.round(currentZoom * 100)}%`;
  try {
    await invoke("set_moodle_zoom", { factor: currentZoom });
  } catch (_) {}
}

btnReload.addEventListener("click", () => invoke("reload_moodle"));
if (btnZoomOut) btnZoomOut.addEventListener("click", () => applyZoom(currentZoom - 0.1));
if (btnZoomIn) btnZoomIn.addEventListener("click", () => applyZoom(currentZoom + 0.1));
btnWifi.addEventListener("click", openWifiModal);
btnRefreshWifi.addEventListener("click", () => refreshWifi(false));
btnCloseWifi.addEventListener("click", closeWifiModal);
btnSettings.addEventListener("click", openSettingsModal);
btnCancelSettingsAuth.addEventListener("click", closeSettingsModal);
btnUnlockSettings.addEventListener("click", unlockSettings);
btnCloseSettings.addEventListener("click", closeSettingsModal);
btnSaveSettings.addEventListener("click", saveSettings);
btnExportSmuth.addEventListener("click", exportSmuth);
settingsPinInput.addEventListener("keydown", (e) => {
  if (e.key === "Enter") unlockSettings();
  if (e.key === "Escape") closeSettingsModal();
});
cfgShortcut.addEventListener("keydown", (e) => {
  if (["Control", "Alt", "Shift", "Meta"].includes(e.key)) return;
  if (!e.ctrlKey && !e.altKey && !e.shiftKey) return;
  e.preventDefault();
  const parts = [];
  if (e.ctrlKey) parts.push("Ctrl");
  if (e.altKey) parts.push("Alt");
  if (e.shiftKey) parts.push("Shift");
  const k = e.key.length === 1 ? e.key.toUpperCase() : e.key;
  parts.push(k);
  cfgShortcut.value = parts.join("+");
});
btnExit.addEventListener("click", openExitModal);
btnCancelExit.addEventListener("click", closeExitModal);
btnConfirmExit.addEventListener("click", submitExitPin);
pinInput.addEventListener("keydown", (e) => {
  if (e.key === "Enter") submitExitPin();
  if (e.key === "Escape") closeExitModal();
});

window.addEventListener("online", updateNetwork);
window.addEventListener("offline", updateNetwork);

if (window.__TAURI__ && window.__TAURI__.event && window.__TAURI__.event.listen) {
  window.__TAURI__.event.listen("smuth://open-exit", () => {
    openExitModal();
  });
}

document.addEventListener("keydown", (e) => {
  if (document.activeElement === cfgShortcut) return;
  const parts = activeExitShortcut.split("+").map((p) => p.trim().toUpperCase()).filter(Boolean);
  const needCtrl = parts.includes("CTRL") || parts.includes("CONTROL");
  const needAlt = parts.includes("ALT");
  const needShift = parts.includes("SHIFT");
  const keyTok = parts.find((p) => !["CTRL", "CONTROL", "ALT", "SHIFT"].includes(p)) || "B";
  const pressedKey = e.key.length === 1 ? e.key.toUpperCase() : e.key.toUpperCase();
  if (e.ctrlKey === needCtrl && e.altKey === needAlt && e.shiftKey === needShift && pressedKey === keyTok) {
    e.preventDefault();
    openExitModal();
  }
}, true);

updateClock();
updateNetwork();
updateSystemStatus();
refreshWifi(true);
setInterval(updateClock, 1000);
setInterval(updateSystemStatus, 15000);
setInterval(() => refreshWifi(true), 10000);
