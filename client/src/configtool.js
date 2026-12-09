const { invoke } = window.__TAURI__.core;

const fUrl = document.getElementById("f-url");
const fToken = document.getElementById("f-token");
const fPin = document.getElementById("f-pin");
const fSettingsPin = document.getElementById("f-settings-pin");
const fVer = document.getElementById("f-ver");
const fSsids = document.getElementById("f-ssids");
const fLockdown = document.getElementById("f-lockdown");
const fFilename = document.getElementById("f-filename");
const fDeeplink = document.getElementById("f-deeplink");
const statusEl = document.getElementById("status");

function setStatus(msg, isErr = false) {
  statusEl.textContent = msg;
  statusEl.className = isErr ? "status err" : "status";
}

function getConfigObj() {
  const ssids = fSsids.value.split(",").map((s) => s.trim()).filter(Boolean);
  return {
    moodle_url: fUrl.value.trim(),
    secret_token: fToken.value.trim(),
    exit_pin: fPin.value.trim() || "123456",
    settings_pin: (fSettingsPin ? fSettingsPin.value.trim() : "") || "654321",
    app_version: fVer.value.trim() || "1.0",
    lockdown: fLockdown.checked,
    allowed_ssids: ssids,
  };
}

function loadConfigObj(cfg) {
  fUrl.value = cfg.moodle_url || "";
  fToken.value = cfg.secret_token || "";
  fPin.value = cfg.exit_pin || "123456";
  if (fSettingsPin) fSettingsPin.value = cfg.settings_pin || "654321";
  fVer.value = cfg.app_version || "1.0";
  fSsids.value = (cfg.allowed_ssids || []).join(", ");
  fLockdown.checked = cfg.lockdown !== false;
  updateDeeplink();
}

function toBase64Url(str) {
  const bytes = new TextEncoder().encode(str);
  let bin = "";
  bytes.forEach((b) => { bin += String.fromCharCode(b); });
  return btoa(bin).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
}

function updateDeeplink() {
  const compact = JSON.stringify(getConfigObj());
  fDeeplink.value = "smuthexam://config?d=" + toBase64Url(compact);
}

[fUrl, fToken, fPin, fSettingsPin, fVer, fSsids, fLockdown].filter(Boolean).forEach((el) => {
  el.addEventListener("input", updateDeeplink);
  el.addEventListener("change", updateDeeplink);
});

document.getElementById("btn-gen-token").addEventListener("click", () => {
  const arr = new Uint8Array(16);
  crypto.getRandomValues(arr);
  fToken.value = Array.from(arr, (b) => b.toString(16).padStart(2, "0")).join("");
  updateDeeplink();
  setStatus("Token acak 32-hex dibuat. Pastikan sama dengan Moodle.");
});

document.getElementById("file-open").addEventListener("change", async (e) => {
  const file = e.target.files[0];
  if (!file) return;
  try {
    const text = await file.text();
    loadConfigObj(JSON.parse(text));
    setStatus("Berhasil memuat: " + file.name);
  } catch (err) {
    setStatus("File tidak valid: " + err, true);
  }
});

document.getElementById("btn-save-download").addEventListener("click", () => {
  const json = JSON.stringify(getConfigObj(), null, 2);
  const blob = new Blob([json], { type: "application/json" });
  const a = document.createElement("a");
  const name = (fFilename.value.trim().replace(/\.smb$/i, "") || "smuthexam-config") + ".smb";
  a.href = URL.createObjectURL(blob);
  a.download = name;
  a.click();
  URL.revokeObjectURL(a.href);
  setStatus("File " + name + " diunduh.");
});

document.getElementById("btn-save-desktop").addEventListener("click", async () => {
  try {
    const path = await invoke("save_smuth_to_desktop", {
      cfg: getConfigObj(),
      filename: fFilename.value,
    });
    setStatus("Tersimpan di: " + path);
  } catch (err) {
    setStatus(String(err), true);
  }
});

document.getElementById("btn-apply-pc").addEventListener("click", async () => {
  try {
    const path = await invoke("apply_to_local_pc", { cfg: getConfigObj() });
    setStatus("Diterapkan ke PC ini: " + path);
  } catch (err) {
    setStatus(String(err), true);
  }
});

document.getElementById("btn-copy-link").addEventListener("click", async () => {
  updateDeeplink();
  await navigator.clipboard.writeText(fDeeplink.value);
  setStatus("Link smuthexam:// disalin ke clipboard.");
});

invoke("get_default_config").then(loadConfigObj).catch(() => {});
