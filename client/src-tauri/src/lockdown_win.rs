#[cfg(windows)]
mod imp {
    use std::sync::atomic::{AtomicBool, AtomicU16, AtomicU32, AtomicU64, Ordering};
    use std::sync::{Mutex, OnceLock};
    use std::thread;
    use std::time::{SystemTime, UNIX_EPOCH};
    use windows::core::PCWSTR;
    use windows::Win32::Foundation::{CloseHandle, BOOL, HWND, LPARAM, LRESULT, RECT, WPARAM};
    use windows::Win32::Graphics::Gdi::{
        CreateSolidBrush, EnumDisplayMonitors, GetMonitorInfoW, HDC, HMONITOR, MONITORINFO,
    };
    use windows::Win32::System::Com::{
        CoCreateInstance, CoInitializeEx, CLSCTX_ALL, COINIT_APARTMENTTHREADED,
    };
    use windows::Win32::System::DataExchange::{CloseClipboard, EmptyClipboard, OpenClipboard};
    use windows::Win32::System::Diagnostics::ToolHelp::{
        CreateToolhelp32Snapshot, Process32FirstW, Process32NextW, PROCESSENTRY32W,
        TH32CS_SNAPPROCESS,
    };
    use windows::Win32::System::Power::{GetSystemPowerStatus, SYSTEM_POWER_STATUS};
    use windows::Win32::System::Threading::{
        GetCurrentProcessId, GetCurrentThreadId, OpenProcess, TerminateProcess, PROCESS_TERMINATE,
    };
    use windows::Win32::UI::Input::KeyboardAndMouse::{
        GetAsyncKeyState, RegisterHotKey, SendInput, UnregisterHotKey, HOT_KEY_MODIFIERS, INPUT,
        INPUT_0, INPUT_KEYBOARD, KEYBDINPUT, KEYBD_EVENT_FLAGS, KEYEVENTF_EXTENDEDKEY,
        KEYEVENTF_KEYUP, MOD_ALT, MOD_CONTROL, MOD_NOREPEAT, MOD_SHIFT, VK_B, VK_CONTROL,
        VK_ESCAPE, VK_F12, VK_F4, VK_I, VK_LCONTROL, VK_LEFT, VK_LMENU, VK_LSHIFT, VK_LWIN,
        VK_MENU, VK_RCONTROL, VK_RMENU, VK_RSHIFT, VK_RWIN, VK_SHIFT, VK_SNAPSHOT, VK_TAB, VK_U,
    };
    use windows::Win32::UI::Shell::{IVirtualDesktopManager, VirtualDesktopManager};
    use windows::Win32::UI::WindowsAndMessaging::{
        CallNextHookEx, CreateWindowExW, DefWindowProcW, DispatchMessageW, EnumWindows,
        FindWindowW, GetClassNameW, GetForegroundWindow, GetMessageW, GetSystemMetrics, GetWindow,
        GetWindowTextLengthW, GetWindowThreadProcessId, IsWindowVisible, MessageBoxW,
        PostMessageW, PostThreadMessageW, RegisterClassW, SetForegroundWindow, SetWindowsHookExW,
        ShowWindow, TranslateMessage, UnhookWindowsHookEx, CS_HREDRAW, CS_VREDRAW, GW_OWNER,
        HHOOK, IDOK, KBDLLHOOKSTRUCT, MB_ICONERROR, MB_ICONWARNING, MB_OK, MB_OKCANCEL,
        MB_TOPMOST, MSG, SM_REMOTESESSION, SW_HIDE, SW_SHOW, WH_KEYBOARD_LL, WM_APP, WM_CLOSE,
        WM_HOTKEY, WM_KEYDOWN, WM_KEYUP, WM_QUIT, WM_SYSKEYDOWN, WM_SYSKEYUP, WNDCLASSW,
        WS_EX_NOACTIVATE, WS_EX_TOOLWINDOW, WS_EX_TOPMOST, WS_POPUP, WS_VISIBLE,
    };

    static HOOK_ACTIVE: AtomicBool = AtomicBool::new(false);
    static LOCKDOWN_KEYS: AtomicBool = AtomicBool::new(true);
    static HOOK_THREAD_ID: AtomicU32 = AtomicU32::new(0);
    static mut KEYBOARD_HOOK: HHOOK = HHOOK(std::ptr::null_mut());
    static EXIT_SHORTCUT_CB: OnceLock<Mutex<Option<Box<dyn Fn() + Send + Sync>>>> = OnceLock::new();

    static SHORTCUT_CTRL: AtomicBool = AtomicBool::new(true);
    static SHORTCUT_ALT: AtomicBool = AtomicBool::new(true);
    static SHORTCUT_SHIFT: AtomicBool = AtomicBool::new(false);
    static SHORTCUT_VK: AtomicU16 = AtomicU16::new(VK_B.0);
    static LAST_TRIGGER_MS: AtomicU64 = AtomicU64::new(0);

    const EXIT_HOTKEY_ID: i32 = 1;
    const WM_UPDATE_HOTKEY: u32 = WM_APP + 1;

    pub fn set_lockdown_keys(enabled: bool) {
        LOCKDOWN_KEYS.store(enabled, Ordering::SeqCst);
    }

    pub fn set_exit_shortcut(spec: &str) {
        let (c, a, s, vk) = parse_shortcut(spec);
        SHORTCUT_CTRL.store(c, Ordering::SeqCst);
        SHORTCUT_ALT.store(a, Ordering::SeqCst);
        SHORTCUT_SHIFT.store(s, Ordering::SeqCst);
        SHORTCUT_VK.store(vk, Ordering::SeqCst);
        let tid = HOOK_THREAD_ID.load(Ordering::SeqCst);
        if tid != 0 {
            unsafe {
                let _ = PostThreadMessageW(tid, WM_UPDATE_HOTKEY, WPARAM(0), LPARAM(0));
            }
        }
    }

    fn register_exit_hotkey_on_thread() {
        unsafe {
            let _ = UnregisterHotKey(HWND::default(), EXIT_HOTKEY_ID);
            let mut mods = MOD_NOREPEAT;
            if SHORTCUT_CTRL.load(Ordering::SeqCst) {
                mods |= MOD_CONTROL;
            }
            if SHORTCUT_ALT.load(Ordering::SeqCst) {
                mods |= MOD_ALT;
            }
            if SHORTCUT_SHIFT.load(Ordering::SeqCst) {
                mods |= MOD_SHIFT;
            }
            let vk = SHORTCUT_VK.load(Ordering::SeqCst) as u32;
            let _ = RegisterHotKey(HWND::default(), EXIT_HOTKEY_ID, HOT_KEY_MODIFIERS(mods.0), vk);
        }
    }

    fn trigger_exit_shortcut() {
        let now_ms = SystemTime::now()
            .duration_since(UNIX_EPOCH)
            .map(|d| d.as_millis() as u64)
            .unwrap_or(0);
        let prev = LAST_TRIGGER_MS.load(Ordering::SeqCst);
        if now_ms.saturating_sub(prev) < 400 {
            return;
        }
        LAST_TRIGGER_MS.store(now_ms, Ordering::SeqCst);
        thread::spawn(|| {
            if let Some(cell) = EXIT_SHORTCUT_CB.get() {
                if let Ok(g) = cell.lock() {
                    if let Some(ref cb) = *g {
                        cb();
                    }
                }
            }
        });
    }

    fn parse_shortcut(spec: &str) -> (bool, bool, bool, u16) {
        let mut ctrl = false;
        let mut alt = false;
        let mut shift = false;
        let mut vk: u16 = 0;

        for part in spec.split('+') {
            let tok = part.trim().to_ascii_uppercase();
            if tok.is_empty() {
                continue;
            }
            match tok.as_str() {
                "CTRL" | "CONTROL" => ctrl = true,
                "ALT" => alt = true,
                "SHIFT" => shift = true,
                "ESC" | "ESCAPE" => vk = VK_ESCAPE.0,
                "SPACE" => vk = 0x20,
                "ENTER" | "RETURN" => vk = 0x0D,
                "TAB" => vk = VK_TAB.0,
                "BACKSPACE" => vk = 0x08,
                "DELETE" | "DEL" => vk = 0x2E,
                "INSERT" | "INS" => vk = 0x2D,
                "HOME" => vk = 0x24,
                "END" => vk = 0x23,
                "PAGEUP" => vk = 0x21,
                "PAGEDOWN" => vk = 0x22,
                _ if tok.starts_with('F') && tok.len() <= 3 => {
                    if let Ok(n) = tok[1..].parse::<u16>() {
                        if (1..=12).contains(&n) {
                            vk = 0x70 + (n - 1);
                        }
                    }
                }
                _ if tok.len() == 1 => {
                    let b = tok.as_bytes()[0];
                    if b.is_ascii_uppercase() || b.is_ascii_digit() {
                        vk = b as u16;
                    }
                }
                _ => {}
            }
        }

        if (ctrl || alt || shift) && vk != 0 {
            (ctrl, alt, shift, vk)
        } else {
            (true, true, false, VK_B.0)
        }
    }

    pub fn set_exit_shortcut_callback<F>(cb: F)
    where
        F: Fn() + Send + Sync + 'static,
    {
        let cell = EXIT_SHORTCUT_CB.get_or_init(|| Mutex::new(None));
        if let Ok(mut g) = cell.lock() {
            *g = Some(Box::new(cb));
        }
    }

    fn is_key_down(vk: u16) -> bool {
        unsafe { (GetAsyncKeyState(vk as i32) as u16 & 0x8000) != 0 }
    }

    unsafe extern "system" fn keyboard_hook_proc(
        code: i32,
        wparam: WPARAM,
        lparam: LPARAM,
    ) -> LRESULT {
        if code >= 0 && HOOK_ACTIVE.load(Ordering::Relaxed) {
            let msg = wparam.0 as u32;
            let is_down = matches!(msg, WM_KEYDOWN | WM_SYSKEYDOWN);
            if is_down {
                let kb = &*(lparam.0 as *const KBDLLHOOKSTRUCT);
                let vk = kb.vkCode as u16;

                let ctrl_down = is_key_down(VK_CONTROL.0)
                    || is_key_down(VK_LCONTROL.0)
                    || is_key_down(VK_RCONTROL.0);
                let alt_down = (kb.flags.0 & 0x20) != 0
                    || is_key_down(VK_MENU.0)
                    || is_key_down(VK_LMENU.0)
                    || is_key_down(VK_RMENU.0);
                let shift_down = is_key_down(VK_SHIFT.0)
                    || is_key_down(VK_LSHIFT.0)
                    || is_key_down(VK_RSHIFT.0);

                if ctrl_down == SHORTCUT_CTRL.load(Ordering::Relaxed)
                    && alt_down == SHORTCUT_ALT.load(Ordering::Relaxed)
                    && shift_down == SHORTCUT_SHIFT.load(Ordering::Relaxed)
                    && vk == SHORTCUT_VK.load(Ordering::Relaxed)
                {
                    trigger_exit_shortcut();
                    return LRESULT(1);
                }

                if LOCKDOWN_KEYS.load(Ordering::Relaxed) {
                    let block =
                        // Win keys
                        vk == VK_LWIN.0
                        || vk == VK_RWIN.0
                        // PrintScreen
                        || vk == VK_SNAPSHOT.0
                        // Alt+Tab / Alt+F4 / Alt+Esc
                        || (alt_down && (vk == VK_TAB.0 || vk == VK_F4.0 || vk == VK_ESCAPE.0))
                        // Ctrl+Esc / Ctrl+Shift+Esc
                        || (ctrl_down && vk == VK_ESCAPE.0)
                        // DevTools / View Source: F12, Ctrl+Shift+I, Ctrl+U
                        || vk == VK_F12.0
                        || (ctrl_down && shift_down && vk == VK_I.0)
                        || (ctrl_down && vk == VK_U.0);

                    if block {
                        return LRESULT(1);
                    }
                }
            }
        }
        CallNextHookEx(KEYBOARD_HOOK, code, wparam, lparam)
    }

    /// Start WH_KEYBOARD_LL hook on a dedicated message-loop thread.
    pub fn start_keyboard_hook() {
        if HOOK_ACTIVE.swap(true, Ordering::SeqCst) {
            return;
        }
        thread::spawn(|| unsafe {
            let tid = GetCurrentThreadId();
            HOOK_THREAD_ID.store(tid, Ordering::SeqCst);
            register_exit_hotkey_on_thread();

            let hook = SetWindowsHookExW(WH_KEYBOARD_LL, Some(keyboard_hook_proc), None, 0);
            if let Ok(h) = hook {
                KEYBOARD_HOOK = h;
            }
            let mut msg = MSG::default();
            while GetMessageW(&mut msg, HWND::default(), 0, 0).into() {
                if msg.message == WM_HOTKEY && msg.wParam.0 as i32 == EXIT_HOTKEY_ID {
                    trigger_exit_shortcut();
                } else if msg.message == WM_UPDATE_HOTKEY {
                    register_exit_hotkey_on_thread();
                }
                let _ = TranslateMessage(&msg);
                DispatchMessageW(&msg);
            }
            let _ = UnregisterHotKey(HWND::default(), EXIT_HOTKEY_ID);
            if !KEYBOARD_HOOK.0.is_null() {
                let _ = UnhookWindowsHookEx(KEYBOARD_HOOK);
                KEYBOARD_HOOK = HHOOK(std::ptr::null_mut());
            }
        });
    }

    /// Stop WH_KEYBOARD_LL hook cleanly.
    pub fn stop_keyboard_hook() {
        HOOK_ACTIVE.store(false, Ordering::SeqCst);
        let tid = HOOK_THREAD_ID.swap(0, Ordering::SeqCst);
        if tid != 0 {
            unsafe {
                let _ = PostThreadMessageW(tid, WM_QUIT, WPARAM(0), LPARAM(0));
            }
        }
    }

    /// Empty Windows clipboard to prevent pasting pre-copied notes.
    pub fn clear_clipboard() {
        unsafe {
            if OpenClipboard(HWND::default()).is_ok() {
                let _ = EmptyClipboard();
                let _ = CloseClipboard();
            }
        }
    }

    /// Read battery percentage (0-100) and AC power state.
    pub fn battery_status() -> (Option<u8>, bool) {
        let mut status = SYSTEM_POWER_STATUS::default();
        unsafe {
            if GetSystemPowerStatus(&mut status).is_ok() {
                let pct = if status.BatteryLifePercent <= 100 {
                    Some(status.BatteryLifePercent)
                } else {
                    None
                };
                let charging = status.ACLineStatus == 1;
                return (pct, charging);
            }
        }
        (None, false)
    }

    unsafe extern "system" fn black_wnd_proc(
        hwnd: HWND,
        msg: u32,
        wparam: WPARAM,
        lparam: LPARAM,
    ) -> LRESULT {
        DefWindowProcW(hwnd, msg, wparam, lparam)
    }

    unsafe extern "system" fn enum_monitor_cb(
        hmonitor: HMONITOR,
        _hdc: HDC,
        _rect: *mut RECT,
        _lparam: LPARAM,
    ) -> BOOL {
        let mut info = MONITORINFO {
            cbSize: std::mem::size_of::<MONITORINFO>() as u32,
            ..Default::default()
        };
        if GetMonitorInfoW(hmonitor, &mut info).as_bool() {
            const MONITORINFOF_PRIMARY: u32 = 1;
            if (info.dwFlags & MONITORINFOF_PRIMARY) == 0 {
                let r = info.rcMonitor;
                let class_name: Vec<u16> = "SmuthExamBlackout\0".encode_utf16().collect();
                let title: Vec<u16> = "\0".encode_utf16().collect();
                let hwnd = CreateWindowExW(
                    WS_EX_TOPMOST | WS_EX_TOOLWINDOW | WS_EX_NOACTIVATE,
                    PCWSTR(class_name.as_ptr()),
                    PCWSTR(title.as_ptr()),
                    WS_POPUP | WS_VISIBLE,
                    r.left,
                    r.top,
                    r.right - r.left,
                    r.bottom - r.top,
                    None,
                    None,
                    None,
                    None,
                );
                if let Ok(h) = hwnd {
                    let _ = ShowWindow(h, SW_SHOW);
                }
            }
        }
        BOOL(1)
    }

    /// Cover all secondary monitors with black topmost windows.
    pub fn blackout_secondary_monitors() {
        thread::spawn(|| unsafe {
            let class_name: Vec<u16> = "SmuthExamBlackout\0".encode_utf16().collect();
            let brush = CreateSolidBrush(windows::Win32::Foundation::COLORREF(0));
            let wc = WNDCLASSW {
                style: CS_HREDRAW | CS_VREDRAW,
                lpfnWndProc: Some(black_wnd_proc),
                lpszClassName: PCWSTR(class_name.as_ptr()),
                hbrBackground: brush,
                ..Default::default()
            };
            RegisterClassW(&wc);
            let _ = EnumDisplayMonitors(HDC::default(), None, Some(enum_monitor_cb), LPARAM(0));

            let mut msg = MSG::default();
            while GetMessageW(&mut msg, HWND::default(), 0, 0).into() {
                let _ = TranslateMessage(&msg);
                DispatchMessageW(&msg);
            }
        });
    }

    /// Return true if current foreground window belongs to a different process.
    pub fn is_foreground_external() -> bool {
        unsafe {
            let hwnd = GetForegroundWindow();
            if hwnd.0.is_null() {
                return false;
            }
            let mut fg_pid: u32 = 0;
            GetWindowThreadProcessId(hwnd, Some(&mut fg_pid));
            fg_pid != 0 && fg_pid != GetCurrentProcessId()
        }
    }

    /// Return true if running inside a Windows Remote Desktop (RDP) session.
    pub fn is_remote_session() -> bool {
        unsafe { GetSystemMetrics(SM_REMOTESESSION) != 0 }
    }

    /// Detect forbidden screen-recording, remote-access, or VM guest processes.
    pub fn find_forbidden_processes() -> Vec<String> {
        const BLOCKED: &[&str] = &[
            "obs64.exe",
            "obs32.exe",
            "anydesk.exe",
            "teamviewer.exe",
            "rustdesk.exe",
            "discord.exe",
            "vboxservice.exe",
            "vboxtray.exe",
            "vmtoolsd.exe",
            "vmwaretray.exe",
            "vmwareuser.exe",
            "qemu-ga.exe",
            "vmsrvc.exe",
        ];
        let mut found = Vec::new();
        unsafe {
            let Ok(snap) = CreateToolhelp32Snapshot(TH32CS_SNAPPROCESS, 0) else {
                return found;
            };
            let mut entry = PROCESSENTRY32W {
                dwSize: std::mem::size_of::<PROCESSENTRY32W>() as u32,
                ..Default::default()
            };
            if Process32FirstW(snap, &mut entry).is_ok() {
                loop {
                    let len = entry
                        .szExeFile
                        .iter()
                        .position(|&c| c == 0)
                        .unwrap_or(entry.szExeFile.len());
                    let name = String::from_utf16_lossy(&entry.szExeFile[..len]).to_lowercase();
                    if BLOCKED.contains(&name.as_str()) && !found.contains(&name) {
                        found.push(name);
                    }
                    if Process32NextW(snap, &mut entry).is_err() {
                        break;
                    }
                }
            }
            let _ = CloseHandle(snap);
        }
        found
    }

    struct WindowScan {
        pids: Vec<u32>,
        explorer_hwnds: Vec<isize>,
    }

    unsafe extern "system" fn enum_visible_windows_cb(hwnd: HWND, lparam: LPARAM) -> BOOL {
        if IsWindowVisible(hwnd).as_bool()
            && GetWindow(hwnd, GW_OWNER).map(|o| o.0.is_null()).unwrap_or(true)
            && GetWindowTextLengthW(hwnd) > 0
        {
            let scan = &mut *(lparam.0 as *mut WindowScan);
            let mut cls = [0u16; 64];
            let clen = GetClassNameW(hwnd, &mut cls);
            let cls_name = String::from_utf16_lossy(&cls[..clen as usize]);
            if cls_name == "CabinetWClass" || cls_name == "ExploreWClass" {
                scan.explorer_hwnds.push(hwnd.0 as isize);
            }
            let mut pid: u32 = 0;
            GetWindowThreadProcessId(hwnd, Some(&mut pid));
            if pid != 0 && !scan.pids.contains(&pid) {
                scan.pids.push(pid);
            }
        }
        BOOL(1)
    }

    /// Warn user to save their work, then force-close all open user-windowed apps and Explorer folders.
    /// Returns false if the user cancels.
    pub fn prompt_and_close_open_apps() -> bool {
        const PROTECTED: &[&str] = &[
            "explorer.exe",
            "shellexperiencehost.exe",
            "startmenuexperiencehost.exe",
            "searchhost.exe",
            "searchapp.exe",
            "searchui.exe",
            "textinputhost.exe",
            "lockapp.exe",
            "dwm.exe",
            "csrss.exe",
            "winlogon.exe",
            "services.exe",
            "lsass.exe",
            "sihost.exe",
            "ctfmon.exe",
            "runtimebroker.exe",
            "taskhostw.exe",
            "systemsettings.exe",
            "applicationframehost.exe",
            "smuthexam.exe",
            "smuthconfigtool.exe",
        ];

        let self_pid = unsafe { GetCurrentProcessId() };
        let mut scan = WindowScan {
            pids: Vec::new(),
            explorer_hwnds: Vec::new(),
        };
        unsafe {
            let _ = EnumWindows(
                Some(enum_visible_windows_cb),
                LPARAM(&mut scan as *mut WindowScan as isize),
            );
        }

        let mut all_procs: Vec<(u32, String)> = Vec::new();
        unsafe {
            if let Ok(snap) = CreateToolhelp32Snapshot(TH32CS_SNAPPROCESS, 0) {
                let mut entry = PROCESSENTRY32W {
                    dwSize: std::mem::size_of::<PROCESSENTRY32W>() as u32,
                    ..Default::default()
                };
                if Process32FirstW(snap, &mut entry).is_ok() {
                    loop {
                        let len = entry
                            .szExeFile
                            .iter()
                            .position(|&c| c == 0)
                            .unwrap_or(entry.szExeFile.len());
                        let name = String::from_utf16_lossy(&entry.szExeFile[..len])
                            .to_ascii_lowercase();
                        all_procs.push((entry.th32ProcessID, name));
                        if Process32NextW(snap, &mut entry).is_err() {
                            break;
                        }
                    }
                }
                let _ = CloseHandle(snap);
            }
        }

        let mut app_names: Vec<String> = Vec::new();
        for pid in &scan.pids {
            if *pid == self_pid {
                continue;
            }
            if let Some((_, name)) = all_procs.iter().find(|(p, _)| p == pid) {
                if !PROTECTED.iter().any(|p| p == name) && !app_names.contains(name) {
                    app_names.push(name.clone());
                }
            }
        }

        let mut display_list = app_names.clone();
        if !scan.explorer_hwnds.is_empty() {
            display_list.push("File Explorer (jendela folder)".to_string());
        }

        if display_list.is_empty() {
            return true;
        }

        let preview: Vec<String> = display_list.iter().take(8).cloned().collect();
        let extra = if display_list.len() > 8 {
            format!("\n...dan {} aplikasi lainnya", display_list.len() - 8)
        } else {
            String::new()
        };
        let msg = format!(
            "Aplikasi berikut sedang terbuka dan akan ditutup paksa sebelum ujian dimulai:\n• {}{}\n\nHarap SIMPAN (Save) semua data/pekerjaan Anda terlebih dahulu!\n\nKlik OK untuk menutup paksa semua aplikasi di atas dan mulai ujian, atau Cancel untuk membatalkan.",
            preview.join("\n• "),
            extra
        );
        let t_w: Vec<u16> = "SmuthExam - Peringatan Tutup Aplikasi\0".encode_utf16().collect();
        let m_w: Vec<u16> = format!("{msg}\0").encode_utf16().collect();
        let res = unsafe {
            MessageBoxW(
                HWND::default(),
                PCWSTR(m_w.as_ptr()),
                PCWSTR(t_w.as_ptr()),
                MB_OKCANCEL | MB_ICONWARNING | MB_TOPMOST,
            )
        };
        if res != IDOK {
            return false;
        }

        for raw_hwnd in &scan.explorer_hwnds {
            unsafe {
                let _ = PostMessageW(HWND(*raw_hwnd as *mut _), WM_CLOSE, WPARAM(0), LPARAM(0));
            }
        }

        for (pid, name) in &all_procs {
            if *pid != self_pid && app_names.contains(name) {
                unsafe {
                    if let Ok(handle) = OpenProcess(PROCESS_TERMINATE, false, *pid) {
                        let _ = TerminateProcess(handle, 1);
                        let _ = CloseHandle(handle);
                    }
                }
            }
        }
        std::thread::sleep(std::time::Duration::from_millis(250));
        true
    }

    /// Close Windows 10/11 Task View / Task Switcher overlay if opened (e.g. via 3-finger touchpad swipe).
    pub fn dismiss_task_view(main_hwnd_raw: isize) {
        let mut closed_any = false;
        for (cls, title) in [
            ("MultitaskingViewFrame\0", None),
            ("TaskSwitcherWnd\0", None),
            ("XamlExplorerHostWindow\0", None),
            ("Windows.UI.Core.CoreWindow\0", Some("Task View\0")),
            ("Windows.UI.Core.CoreWindow\0", Some("Tampilan Tugas\0")),
        ] {
            let cw: Vec<u16> = cls.encode_utf16().collect();
            let tw: Option<Vec<u16>> = title.map(|t| t.encode_utf16().collect());
            unsafe {
                let t_ptr = tw.as_ref().map(|v| PCWSTR(v.as_ptr())).unwrap_or(PCWSTR::null());
                if let Ok(hwnd) = FindWindowW(PCWSTR(cw.as_ptr()), t_ptr) {
                    if !hwnd.0.is_null() && IsWindowVisible(hwnd).as_bool() {
                        let _ = ShowWindow(hwnd, SW_HIDE);
                        let _ = PostMessageW(hwnd, WM_CLOSE, WPARAM(0), LPARAM(0));
                        closed_any = true;
                    }
                }
            }
        }
        if closed_any && main_hwnd_raw != 0 {
            unsafe {
                let _ = SetForegroundWindow(HWND(main_hwnd_raw as *mut _));
            }
        }
    }

    /// Returns false if the main window is no longer on the active Windows 10/11 Virtual Desktop.
    pub fn is_on_current_virtual_desktop(main_hwnd_raw: isize) -> bool {
        if main_hwnd_raw == 0 {
            return true;
        }
        unsafe {
            let _ = CoInitializeEx(None, COINIT_APARTMENTTHREADED);
            let Ok(vdm) = CoCreateInstance::<_, IVirtualDesktopManager>(
                &VirtualDesktopManager,
                None,
                CLSCTX_ALL,
            ) else {
                return true;
            };
            match vdm.IsWindowOnCurrentVirtualDesktop(HWND(main_hwnd_raw as *mut _)) {
                Ok(b) => b.as_bool(),
                Err(_) => true,
            }
        }
    }

    fn key_input(vk: u16, flags: KEYBD_EVENT_FLAGS) -> INPUT {
        INPUT {
            r#type: INPUT_KEYBOARD,
            Anonymous: INPUT_0 {
                ki: KEYBDINPUT {
                    wVk: windows::Win32::UI::Input::KeyboardAndMouse::VIRTUAL_KEY(vk),
                    wScan: 0,
                    dwFlags: flags,
                    time: 0,
                    dwExtraInfo: 0,
                },
            },
        }
    }

    /// Close any non-protected windows on a newly switched Virtual Desktop and jump back to Desktop 1.
    pub fn escape_other_virtual_desktop(main_hwnd_raw: isize) {
        const PROTECTED: &[&str] = &[
            "explorer.exe",
            "shellexperiencehost.exe",
            "startmenuexperiencehost.exe",
            "searchhost.exe",
            "searchapp.exe",
            "searchui.exe",
            "textinputhost.exe",
            "lockapp.exe",
            "dwm.exe",
            "csrss.exe",
            "winlogon.exe",
            "services.exe",
            "lsass.exe",
            "sihost.exe",
            "ctfmon.exe",
            "runtimebroker.exe",
            "taskhostw.exe",
            "systemsettings.exe",
            "applicationframehost.exe",
            "smuthexam.exe",
            "smuthconfigtool.exe",
        ];

        let self_pid = unsafe { GetCurrentProcessId() };
        let mut scan = WindowScan {
            pids: Vec::new(),
            explorer_hwnds: Vec::new(),
        };
        unsafe {
            let _ = EnumWindows(
                Some(enum_visible_windows_cb),
                LPARAM(&mut scan as *mut WindowScan as isize),
            );
        }

        for raw_hwnd in &scan.explorer_hwnds {
            unsafe {
                let _ = PostMessageW(HWND(*raw_hwnd as *mut _), WM_CLOSE, WPARAM(0), LPARAM(0));
            }
        }

        unsafe {
            if let Ok(snap) = CreateToolhelp32Snapshot(TH32CS_SNAPPROCESS, 0) {
                let mut entry = PROCESSENTRY32W {
                    dwSize: std::mem::size_of::<PROCESSENTRY32W>() as u32,
                    ..Default::default()
                };
                let mut target_names: Vec<String> = Vec::new();
                let mut all_procs: Vec<(u32, String)> = Vec::new();
                if Process32FirstW(snap, &mut entry).is_ok() {
                    loop {
                        let len = entry
                            .szExeFile
                            .iter()
                            .position(|&c| c == 0)
                            .unwrap_or(entry.szExeFile.len());
                        let name = String::from_utf16_lossy(&entry.szExeFile[..len])
                            .to_ascii_lowercase();
                        all_procs.push((entry.th32ProcessID, name));
                        if Process32NextW(snap, &mut entry).is_err() {
                            break;
                        }
                    }
                }
                let _ = CloseHandle(snap);

                for pid in &scan.pids {
                    if *pid == self_pid {
                        continue;
                    }
                    if let Some((_, name)) = all_procs.iter().find(|(p, _)| p == pid) {
                        if !PROTECTED.iter().any(|p| p == name) && !target_names.contains(name) {
                            target_names.push(name.clone());
                        }
                    }
                }
                for (pid, name) in &all_procs {
                    if *pid != self_pid && target_names.contains(name) {
                        if let Ok(h) = OpenProcess(PROCESS_TERMINATE, false, *pid) {
                            let _ = TerminateProcess(h, 1);
                            let _ = CloseHandle(h);
                        }
                    }
                }
            }
        }

        // Temporarily bypass our hook to send Ctrl + Win + Left (switch back to Desktop 1).
        let was_active = HOOK_ACTIVE.swap(false, Ordering::SeqCst);
        let inputs = [
            key_input(VK_LCONTROL.0, KEYBD_EVENT_FLAGS(0)),
            key_input(VK_LWIN.0, KEYBD_EVENT_FLAGS(0)),
            key_input(VK_LEFT.0, KEYEVENTF_EXTENDEDKEY),
            key_input(VK_LEFT.0, KEYEVENTF_EXTENDEDKEY | KEYEVENTF_KEYUP),
            key_input(VK_LWIN.0, KEYBD_EVENT_FLAGS(0) | KEYEVENTF_KEYUP),
            key_input(VK_LCONTROL.0, KEYEVENTF_KEYUP),
        ];
        unsafe {
            let _ = SendInput(&inputs, std::mem::size_of::<INPUT>() as i32);
        }
        HOOK_ACTIVE.store(was_active, Ordering::SeqCst);

        if main_hwnd_raw != 0 {
            std::thread::sleep(std::time::Duration::from_millis(80));
            unsafe {
                let _ = SetForegroundWindow(HWND(main_hwnd_raw as *mut _));
            }
        }
    }

    /// Show native blocking error dialog.
    pub fn show_error_dialog(title: &str, message: &str) {
        let t: Vec<u16> = title.encode_utf16().chain(std::iter::once(0)).collect();
        let m: Vec<u16> = message.encode_utf16().chain(std::iter::once(0)).collect();
        unsafe {
            MessageBoxW(HWND::default(), PCWSTR(m.as_ptr()), PCWSTR(t.as_ptr()), MB_OK | MB_ICONERROR);
        }
    }

    fn run_netsh(args: &[&str]) -> String {
        use std::os::windows::process::CommandExt;
        const CREATE_NO_WINDOW: u32 = 0x08000000;
        let out = std::process::Command::new("netsh")
            .args(args)
            .creation_flags(CREATE_NO_WINDOW)
            .output();
        match out {
            Ok(o) => String::from_utf8_lossy(&o.stdout).to_string(),
            Err(_) => String::new(),
        }
    }

    /// Return currently connected WiFi SSID on Windows.
    pub fn get_connected_ssid() -> Option<String> {
        let out = run_netsh(&["wlan", "show", "interfaces"]);
        for line in out.lines() {
            let trimmed = line.trim();
            if let Some((k, v)) = trimmed.split_once(':') {
                if k.trim().eq_ignore_ascii_case("SSID") {
                    let ssid = v.trim();
                    if !ssid.is_empty() {
                        return Some(ssid.to_string());
                    }
                }
            }
        }
        None
    }

    /// Return visible WiFi SSIDs on Windows.
    pub fn list_available_ssids() -> Vec<String> {
        let out = run_netsh(&["wlan", "show", "networks"]);
        let mut ssids = Vec::new();
        for line in out.lines() {
            let trimmed = line.trim();
            if trimmed.starts_with("SSID ") {
                if let Some((_, v)) = trimmed.split_once(':') {
                    let s = v.trim().to_string();
                    if !s.is_empty() && !ssids.contains(&s) {
                        ssids.push(s);
                    }
                }
            }
        }
        ssids
    }

    /// Register .smb file association & smuthexam:// URL protocol under HKCU (no admin required).
    pub fn register_smuth_association() {
        use windows::Win32::System::Registry::{
            RegCloseKey, RegCreateKeyW, RegSetValueExW, HKEY, HKEY_CURRENT_USER, REG_SZ,
        };

        let Ok(exe) = std::env::current_exe() else {
            return;
        };
        let exe_str = exe.to_string_lossy();
        let cmd = format!("\"{exe_str}\" \"%1\"");

        unsafe {
            let set_default = |subkey: &str, val: &str| {
                let sk: Vec<u16> = subkey.encode_utf16().chain(std::iter::once(0)).collect();
                let mut hkey = HKEY::default();
                if RegCreateKeyW(HKEY_CURRENT_USER, PCWSTR(sk.as_ptr()), &mut hkey).is_ok() {
                    let data: Vec<u16> = val.encode_utf16().chain(std::iter::once(0)).collect();
                    let bytes = std::slice::from_raw_parts(data.as_ptr() as *const u8, data.len() * 2);
                    let _ = RegSetValueExW(hkey, None, 0, REG_SZ, Some(bytes));
                    let _ = RegCloseKey(hkey);
                }
            };

            let set_named = |subkey: &str, name: &str, val: &str| {
                let sk: Vec<u16> = subkey.encode_utf16().chain(std::iter::once(0)).collect();
                let nm: Vec<u16> = name.encode_utf16().chain(std::iter::once(0)).collect();
                let mut hkey = HKEY::default();
                if RegCreateKeyW(HKEY_CURRENT_USER, PCWSTR(sk.as_ptr()), &mut hkey).is_ok() {
                    let data: Vec<u16> = val.encode_utf16().chain(std::iter::once(0)).collect();
                    let bytes = std::slice::from_raw_parts(data.as_ptr() as *const u8, data.len() * 2);
                    let _ = RegSetValueExW(hkey, PCWSTR(nm.as_ptr()), 0, REG_SZ, Some(bytes));
                    let _ = RegCloseKey(hkey);
                }
            };

            set_default("Software\\Classes\\.smb", "SmuthExamConfig");
            set_default("Software\\Classes\\SmuthExamConfig", "SmuthExam Configuration File");
            set_default("Software\\Classes\\SmuthExamConfig\\DefaultIcon", &format!("\"{exe_str}\",0"));
            set_default("Software\\Classes\\SmuthExamConfig\\shell\\open\\command", &cmd);

            set_default("Software\\Classes\\smuthexam", "URL:SmuthExam Protocol");
            set_named("Software\\Classes\\smuthexam", "URL Protocol", "");
            set_default("Software\\Classes\\smuthexam\\shell\\open\\command", &cmd);
        }
    }

    /// Connect to a saved WiFi profile by SSID name.
    pub fn connect_wifi_ssid(ssid: &str) -> Result<(), String> {
        use std::os::windows::process::CommandExt;
        const CREATE_NO_WINDOW: u32 = 0x08000000;
        let out = std::process::Command::new("netsh")
            .args(["wlan", "connect", &format!("name={ssid}")])
            .creation_flags(CREATE_NO_WINDOW)
            .output()
            .map_err(|e| e.to_string())?;
        if out.status.success() {
            Ok(())
        } else {
            Err(String::from_utf8_lossy(&out.stderr).trim().to_string())
        }
    }
}

#[cfg(target_os = "linux")]
mod imp {
    use std::fs;
    use std::path::Path;
    use std::process::Command;

    pub fn start_keyboard_hook() {}
    pub fn stop_keyboard_hook() {}
    pub fn set_lockdown_keys(_enabled: bool) {}
    pub fn set_exit_shortcut(_spec: &str) {}
    pub fn set_exit_shortcut_callback<F>(_cb: F)
    where
        F: Fn() + Send + Sync + 'static,
    {
    }
    pub fn blackout_secondary_monitors() {}
    pub fn is_foreground_external() -> bool {
        false
    }
    pub fn register_smuth_association() {}

    pub fn clear_clipboard() {
        let _ = Command::new("xclip")
            .args(["-selection", "clipboard", "-i", "/dev/null"])
            .status();
        let _ = Command::new("wl-copy").arg("--clear").status();
    }

    pub fn battery_status() -> (Option<u8>, bool) {
        let ps_dir = Path::new("/sys/class/power_supply");
        let Ok(entries) = fs::read_dir(ps_dir) else {
            return (None, false);
        };
        let mut pct = None;
        let mut charging = false;
        for entry in entries.flatten() {
            let name = entry.file_name().to_string_lossy().to_string();
            let path = entry.path();
            if name.starts_with("BAT") && pct.is_none() {
                if let Ok(cap) = fs::read_to_string(path.join("capacity")) {
                    pct = cap.trim().parse::<u8>().ok().map(|v| v.min(100));
                }
                if let Ok(st) = fs::read_to_string(path.join("status")) {
                    if st.trim().eq_ignore_ascii_case("Charging") {
                        charging = true;
                    }
                }
            } else if (name.starts_with("AC") || name.starts_with("ADP")) && !charging {
                if let Ok(on) = fs::read_to_string(path.join("online")) {
                    if on.trim() == "1" {
                        charging = true;
                    }
                }
            }
        }
        (pct, charging)
    }

    pub fn is_remote_session() -> bool {
        std::env::var_os("SSH_CONNECTION").is_some()
            || std::env::var_os("XRDP_SESSION").is_some()
    }

    pub fn find_forbidden_processes() -> Vec<String> {
        let forbidden = [
            "anydesk",
            "teamviewer",
            "tv_w32",
            "rustdesk",
            "obs",
            "obs64",
            "simplescreenrecorder",
            "kazam",
            "discord",
            "telegram-desktop",
            "whatsapp",
            "zoom",
            "vlc",
        ];
        let mut found = Vec::new();
        let Ok(entries) = fs::read_dir("/proc") else {
            return found;
        };
        for entry in entries.flatten() {
            let name = entry.file_name();
            let s = name.to_string_lossy();
            if !s.bytes().all(|b| b.is_ascii_digit()) {
                continue;
            }
            if let Ok(comm) = fs::read_to_string(entry.path().join("comm")) {
                let proc_name = comm.trim().to_ascii_lowercase();
                if forbidden.iter().any(|f| proc_name == *f) && !found.contains(&proc_name) {
                    found.push(proc_name);
                }
            }
        }
        found
    }

    pub fn prompt_and_close_open_apps() -> bool {
        true
    }
    pub fn dismiss_task_view(_main_hwnd_raw: isize) {}
    pub fn is_on_current_virtual_desktop(_main_hwnd_raw: isize) -> bool {
        true
    }
    pub fn escape_other_virtual_desktop(_main_hwnd_raw: isize) {}
    pub fn show_error_dialog(title: &str, message: &str) {
        let z = Command::new("zenity")
            .args(["--error", "--title", title, "--text", message])
            .status();
        if z.is_err() {
            let _ = Command::new("kdialog")
                .args(["--error", message, "--title", title])
                .status();
        }
        eprintln!("{title}: {message}");
    }

    pub fn get_connected_ssid() -> Option<String> {
        let out = Command::new("nmcli")
            .args(["-t", "-f", "active,ssid", "dev", "wifi"])
            .output()
            .ok()?;
        let stdout = String::from_utf8_lossy(&out.stdout);
        for line in stdout.lines() {
            if let Some(ssid) = line.strip_prefix("yes:") {
                let trimmed = ssid.trim();
                if !trimmed.is_empty() {
                    return Some(trimmed.to_string());
                }
            }
        }
        None
    }

    pub fn list_available_ssids() -> Vec<String> {
        let Ok(out) = Command::new("nmcli")
            .args(["-t", "-f", "ssid", "dev", "wifi", "list"])
            .output()
        else {
            return Vec::new();
        };
        let stdout = String::from_utf8_lossy(&out.stdout);
        let mut list = Vec::new();
        for line in stdout.lines() {
            let ssid = line.trim();
            if !ssid.is_empty() && !list.iter().any(|x| x == ssid) {
                list.push(ssid.to_string());
            }
        }
        list
    }

    pub fn connect_wifi_ssid(ssid: &str) -> Result<(), String> {
        let out = Command::new("nmcli")
            .args(["dev", "wifi", "connect", ssid])
            .output()
            .map_err(|e| format!("Gagal menjalankan nmcli: {e}"))?;
        if out.status.success() {
            Ok(())
        } else {
            let err = String::from_utf8_lossy(&out.stderr).trim().to_string();
            Err(if err.is_empty() {
                format!("Gagal terhubung ke {ssid}.")
            } else {
                err
            })
        }
    }
}

#[cfg(all(not(windows), not(target_os = "linux")))]
mod imp {
    pub fn start_keyboard_hook() {}
    pub fn stop_keyboard_hook() {}
    pub fn clear_clipboard() {}
    pub fn battery_status() -> (Option<u8>, bool) {
        (None, false)
    }
    pub fn blackout_secondary_monitors() {}
    pub fn is_foreground_external() -> bool {
        false
    }
    pub fn is_remote_session() -> bool {
        false
    }
    pub fn find_forbidden_processes() -> Vec<String> {
        Vec::new()
    }
    pub fn prompt_and_close_open_apps() -> bool {
        true
    }
    pub fn dismiss_task_view(_main_hwnd_raw: isize) {}
    pub fn is_on_current_virtual_desktop(_main_hwnd_raw: isize) -> bool {
        true
    }
    pub fn escape_other_virtual_desktop(_main_hwnd_raw: isize) {}
    pub fn show_error_dialog(_title: &str, _message: &str) {}
    pub fn get_connected_ssid() -> Option<String> {
        None
    }
    pub fn list_available_ssids() -> Vec<String> {
        Vec::new()
    }
    pub fn connect_wifi_ssid(_ssid: &str) -> Result<(), String> {
        Ok(())
    }
    pub fn register_smuth_association() {}
    pub fn set_lockdown_keys(_enabled: bool) {}
    pub fn set_exit_shortcut(_spec: &str) {}
    pub fn set_exit_shortcut_callback<F>(_cb: F)
    where
        F: Fn() + Send + Sync + 'static,
    {
    }
}

pub use imp::*;
