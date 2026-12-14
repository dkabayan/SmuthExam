package id.sch.smaplusmuthahhari.smuthexam

import android.app.ActivityManager
import android.app.AlertDialog
import android.app.NotificationManager
import android.app.admin.DevicePolicyManager
import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.PowerManager
import android.provider.Settings
import android.text.InputType
import android.util.Base64
import android.util.TypedValue
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.view.WindowManager
import android.view.inputmethod.InputMethodManager
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.WebStorage
import android.webkit.WebView
import android.widget.Button
import android.widget.CheckBox
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.enableEdgeToEdge
import androidx.core.content.FileProvider
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import org.json.JSONObject
import java.io.File
import java.io.FileOutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

class MainActivity : TauriActivity() {
  private var focusLostAtMs: Long = 0L
  private var wasPaused: Boolean = false
  private var pausedByScreenOff: Boolean = false
  private var isExitDialogOpen: Boolean = false
  private var isPinGateDialogOpen: Boolean = false
  private var isExiting: Boolean = false
  private var dndPromptShown: Boolean = false
  private var prevInterruptionFilter: Int? = null
  private var pinGateDialog: AlertDialog? = null
  private var toolbarBar: LinearLayout? = null
  private var webViewConfigured: Boolean = false
  private val handler = Handler(Looper.getMainLooper())

  private fun prefs() = getSharedPreferences("smuthexam_prefs", Context.MODE_PRIVATE)

  private fun getMoodleUrl(): String =
    prefs().getString("moodle_url", "https://elearning.smaplusmuthahhari.sch.id") ?: "https://elearning.smaplusmuthahhari.sch.id"

  private fun getSecretToken(): String =
    prefs().getString("secret_token", "CHANGE_ME_TO_MATCH_MOODLE") ?: "CHANGE_ME_TO_MATCH_MOODLE"

  private fun getExitPin(): String =
    prefs().getString("exit_pin", "123456") ?: "123456"

  private fun getSettingsPin(): String =
    prefs().getString("settings_pin", "654321") ?: "654321"

  private fun buildUserAgent(): String {
    val dev = getDeviceIdHash()
    val token = getSecretToken()
    return "Mozilla/5.0 (Linux; Android ${Build.VERSION.RELEASE}) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36 SmuthExam/${BuildConfig.VERSION_NAME} (Token: $token; Device: $dev; Platform: android)"
  }

  override fun onCreate(savedInstanceState: Bundle?) {
    enableEdgeToEdge()
    super.onCreate(savedInstanceState)
    handleDeepLink(intent)
    window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
      try {
        window.setHideOverlayWindows(true)
      } catch (_: Exception) {
      }
    }
    enableImmersiveMode()
    enableAutoDnd()
    enableDeviceOwnerLockTask()
    tryStartLockTask()
    checkForUpdates()

    onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
      override fun handleOnBackPressed() {
        val wv = findWebView(window.decorView)
        if (wv != null && wv.canGoBack()) {
          wv.goBack()
        }
      }
    })

    window.decorView.post {
      attachNativeToolbar()
      ensureWebViewLoop()
      schedulePinCheck(1200L)
    }
  }

  override fun onWebViewCreate(webView: WebView) {
    super.onWebViewCreate(webView)
    webView.post {
      attachNativeToolbar()
      ensureWebViewLoop()
    }
  }

  private fun ensureWebViewLoop() {
    if (isExiting || isFinishing || isDestroyed) return
    val rootContent = findViewById<ViewGroup>(android.R.id.content)
    val wv = if (rootContent != null) findWebView(rootContent) else null
    if (wv != null && rootContent?.findViewWithTag<View>("SMUTH_SHELL") == null) {
      attachNativeToolbar()
    }
    if (wv != null && !webViewConfigured) {
      webViewConfigured = true
      wv.isFocusable = true
      wv.isFocusableInTouchMode = true
      wv.overScrollMode = View.OVER_SCROLL_NEVER
      wv.settings.setSupportZoom(true)
      wv.settings.builtInZoomControls = true
      wv.settings.displayZoomControls = false
      wv.addJavascriptInterface(object {
        @JavascriptInterface
        fun showKeyboard() {
          wv.post {
            wv.requestFocus()
            val imm = getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
            imm?.showSoftInput(wv, InputMethodManager.SHOW_IMPLICIT)
          }
        }
      }, "__smuthAndroid")
      wv.settings.userAgentString = buildUserAgent()
      if (prefs().contains("secret_token")) {
        wv.loadUrl(getMoodleUrl())
      }
      if (!isAppPinned()) {
        wv.visibility = View.INVISIBLE
      }
    }
    if (!webViewConfigured) {
      handler.postDelayed({ ensureWebViewLoop() }, 250L)
    }
  }

  override fun onNewIntent(intent: Intent) {
    super.onNewIntent(intent)
    handleDeepLink(intent)
  }

  private fun enableDeviceOwnerLockTask() {
    try {
      val dpm = getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager
      if (dpm.isDeviceOwnerApp(packageName)) {
        dpm.setLockTaskPackages(AdminReceiver.getComponentName(this), arrayOf(packageName))
      }
    } catch (_: Exception) {
    }
  }

  private fun handleDeepLink(intent: Intent?) {
    val data: Uri = intent?.data ?: return
    if (data.scheme == "smuthexam" && data.host == "config") {
      val encoded = data.getQueryParameter("d") ?: return
      applyEncodedConfig(encoded)
    }
  }

  private fun applyEncodedConfig(rawInput: String): Boolean {
    return try {
      val trimmed = rawInput.trim()
      val jsonStr = if (trimmed.startsWith("smuthexam://")) {
        val d = Uri.parse(trimmed).getQueryParameter("d") ?: return false
        String(Base64.decode(d, Base64.URL_SAFE or Base64.NO_WRAP or Base64.NO_PADDING))
      } else if (trimmed.startsWith("{")) {
        trimmed
      } else {
        String(Base64.decode(trimmed, Base64.URL_SAFE or Base64.NO_WRAP or Base64.NO_PADDING))
      }
      val obj = JSONObject(jsonStr)
      val url = obj.optString("moodle_url", getMoodleUrl())
      val token = obj.optString("secret_token", getSecretToken())
      val pin = obj.optString("exit_pin", getExitPin())
      val settingsPin = obj.optString("settings_pin", getSettingsPin())
      prefs().edit()
        .putString("moodle_url", url)
        .putString("secret_token", token)
        .putString("exit_pin", pin)
        .putString("settings_pin", settingsPin)
        .apply()
      val wv = findWebView(window.decorView)
      if (wv != null) {
        wv.settings.userAgentString = buildUserAgent()
        wv.loadUrl(url)
      }
      Toast.makeText(this, "Config berhasil diterapkan", Toast.LENGTH_SHORT).show()
      true
    } catch (_: Exception) {
      false
    }
  }

  private fun enableImmersiveMode() {
    val controller = WindowCompat.getInsetsController(window, window.decorView)
    controller.systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
    controller.hide(WindowInsetsCompat.Type.navigationBars())
  }

  private fun dp(value: Int): Int {
    return TypedValue.applyDimension(
      TypedValue.COMPLEX_UNIT_DIP,
      value.toFloat(),
      resources.displayMetrics
    ).toInt()
  }

  private fun makeBarButton(label: String, bgHex: String, textHex: String = "#FFFFFF", onClick: () -> Unit): Button {
    return Button(this).apply {
      text = label
      setTextColor(Color.parseColor(textHex))
      setBackgroundColor(Color.parseColor(bgHex))
      textSize = 11f
      setPadding(dp(8), 0, dp(8), 0)
      minWidth = 0
      minimumWidth = 0
      val lp = LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, dp(32))
      lp.marginEnd = dp(6)
      layoutParams = lp
      setOnClickListener { onClick() }
    }
  }

  private fun attachNativeToolbar() {
    if (isExiting || isFinishing || isDestroyed) return
    val rootContent = findViewById<ViewGroup>(android.R.id.content) ?: return
    if (rootContent.findViewWithTag<View>("SMUTH_SHELL") != null) return
    if (rootContent.childCount == 0 || findWebView(rootContent) == null) {
      handler.postDelayed({ attachNativeToolbar() }, 100L)
      return
    }

    val existingChildren = ArrayList<View>(rootContent.childCount)
    for (i in 0 until rootContent.childCount) {
      existingChildren.add(rootContent.getChildAt(i))
    }
    rootContent.removeAllViews()

    val bar = LinearLayout(this).apply {
      orientation = LinearLayout.HORIZONTAL
      setBackgroundColor(Color.parseColor("#0F172A"))
      gravity = Gravity.CENTER_VERTICAL
      setPadding(dp(10), dp(4), dp(10), dp(4))
      minimumHeight = dp(44)
    }
    toolbarBar = bar

    val title = TextView(this).apply {
      text = "SmuthExam v${BuildConfig.VERSION_NAME}"
      setTextColor(Color.parseColor("#38BDF8"))
      textSize = 13f
      setTypeface(null, android.graphics.Typeface.BOLD)
      layoutParams = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f)
    }

    val btnZoomOut = makeBarButton("-", "#1E293B") {
      findWebView(window.decorView)?.let { wv ->
        wv.settings.textZoom = (wv.settings.textZoom - 15).coerceIn(70, 200)
      }
    }
    val btnZoomIn = makeBarButton("+", "#1E293B") {
      findWebView(window.decorView)?.let { wv ->
        wv.settings.textZoom = (wv.settings.textZoom + 15).coerceIn(70, 200)
      }
    }
    val btnKb = makeBarButton("KB", "#1E293B") {
      findWebView(window.decorView)?.let { wv ->
        wv.requestFocus()
        val imm = getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
        imm?.showSoftInput(wv, InputMethodManager.SHOW_FORCED)
      }
    }
    val btnReload = makeBarButton("Reload", "#1E293B") { findWebView(window.decorView)?.reload() }
    val btnSetting = makeBarButton("Setting", "#1E293B") { showSettingsAuthDialog(findWebView(window.decorView)) }
    val btnExit = makeBarButton("Exit", "#DC2626") { showExitPinDialog(findWebView(window.decorView)) }.apply {
      (layoutParams as LinearLayout.LayoutParams).marginEnd = 0
    }

    bar.addView(title)
    bar.addView(btnZoomOut)
    bar.addView(btnZoomIn)
    bar.addView(btnKb)
    bar.addView(btnReload)
    bar.addView(btnSetting)
    bar.addView(btnExit)

    val contentHolder = FrameLayout(this)
    for (child in existingChildren) {
      contentHolder.addView(
        child,
        FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
      )
    }

    val shell = LinearLayout(this).apply {
      tag = "SMUTH_SHELL"
      orientation = LinearLayout.VERTICAL
      setBackgroundColor(Color.parseColor("#0F172A"))
      addView(
        bar,
        LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
      )
      addView(
        contentHolder,
        LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1f)
      )
    }

    rootContent.addView(
      shell,
      FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
    )

    ViewCompat.setOnApplyWindowInsetsListener(shell) { _, insets ->
      val statusTop = insets.getInsets(WindowInsetsCompat.Type.statusBars()).top
      val cutoutTop = insets.getInsets(WindowInsetsCompat.Type.displayCutout()).top
      val topInset = maxOf(statusTop, cutoutTop)
      val imeBottom = insets.getInsets(WindowInsetsCompat.Type.ime()).bottom
      bar.setPadding(dp(10), topInset + dp(4), dp(10), dp(4))
      shell.setPadding(0, 0, 0, imeBottom)
      WindowInsetsCompat.Builder(insets)
        .setInsets(
          WindowInsetsCompat.Type.statusBars() or WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime(),
          androidx.core.graphics.Insets.NONE
        )
        .build()
    }
    ViewCompat.requestApplyInsets(shell)
  }

  private fun showSettingsAuthDialog(wv: WebView?) {
    isExitDialogOpen = true
    val input = EditText(this).apply {
      hint = "PIN Pengaturan"
      inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD
    }
    val dialog = AlertDialog.Builder(this)
      .setTitle("Buka Pengaturan")
      .setMessage("Masukkan PIN Pengaturan:")
      .setView(input)
      .setPositiveButton("Buka", null)
      .setNegativeButton("Batal") { d, _ -> d.dismiss() }
      .create()
    dialog.setOnDismissListener { isExitDialogOpen = false }
    dialog.setOnShowListener {
      dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
        if (input.text.toString().trim() == getSettingsPin()) {
          dialog.dismiss()
          showSettingsFormDialog(wv)
        } else {
          Toast.makeText(this, "PIN pengaturan salah", Toast.LENGTH_SHORT).show()
          input.text.clear()
        }
      }
    }
    dialog.show()
  }

  private fun showSettingsFormDialog(wv: WebView?) {
    isExitDialogOpen = true
    val container = LinearLayout(this).apply {
      orientation = LinearLayout.VERTICAL
      setPadding(dp(16), dp(8), dp(16), dp(8))
    }

    fun addField(label: String, initial: String, hintText: String = ""): EditText {
      val tv = TextView(this).apply {
        text = label
        textSize = 12f
        setPadding(0, dp(8), 0, dp(2))
      }
      val et = EditText(this).apply {
        setText(initial)
        hint = hintText
        setSingleLine(true)
      }
      container.addView(tv)
      container.addView(et)
      return et
    }

    val etUrl = addField("URL Moodle", getMoodleUrl())
    val etToken = addField("Secret Token Moodle", getSecretToken())
    val etPin = addField("PIN Exit (untuk keluar aplikasi)", getExitPin())
    val etSettingsPin = addField("PIN Pengaturan (untuk buka setting)", getSettingsPin())
    val etPaste = addField("Atau Paste Link Config (smuthexam://...)", "", "smuthexam://config?d=...")

    val scroll = ScrollView(this).apply { addView(container) }

    val dialog = AlertDialog.Builder(this)
      .setTitle("Pengaturan SmuthExam")
      .setView(scroll)
      .setPositiveButton("Simpan") { d, _ ->
        val pasted = etPaste.text.toString().trim()
        if (pasted.isNotEmpty() && applyEncodedConfig(pasted)) {
          d.dismiss()
          return@setPositiveButton
        }
        val url = etUrl.text.toString().trim().ifEmpty { "https://elearning.smaplusmuthahhari.sch.id" }
        val token = etToken.text.toString().trim()
        val pin = etPin.text.toString().trim().ifEmpty { "123456" }
        val settingsPin = etSettingsPin.text.toString().trim().ifEmpty { "654321" }
        prefs().edit()
          .putString("moodle_url", url)
          .putString("secret_token", token)
          .putString("exit_pin", pin)
          .putString("settings_pin", settingsPin)
          .apply()
        if (wv != null) {
          wv.settings.userAgentString = buildUserAgent()
          wv.loadUrl(url)
        }
        Toast.makeText(this, "Pengaturan disimpan", Toast.LENGTH_SHORT).show()
        d.dismiss()
      }
      .setNegativeButton("Batal") { d, _ -> d.dismiss() }
      .create()
    dialog.setOnDismissListener { isExitDialogOpen = false }
    dialog.show()
  }

  private fun isAppPinned(): Boolean {
    val am = getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
    return am.lockTaskModeState != ActivityManager.LOCK_TASK_MODE_NONE
  }

  private fun schedulePinCheck(delayMs: Long) {
    if (isExiting) return
    handler.postDelayed({
      if (isExiting || isFinishing || isDestroyed || isExitDialogOpen) return@postDelayed
      val wv = findWebView(window.decorView)
      toolbarBar?.bringToFront()
      if (isAppPinned()) {
        wv?.visibility = View.VISIBLE
        pinGateDialog?.dismiss()
        pinGateDialog = null
        isPinGateDialogOpen = false
      } else {
        wv?.visibility = View.INVISIBLE
        showPinGateDialog(wv)
      }
    }, delayMs)
  }

  private fun showPinGateDialog(wv: WebView?) {
    if (isPinGateDialogOpen || isExitDialogOpen) return
    isPinGateDialogOpen = true
    val dialog = AlertDialog.Builder(this)
      .setTitle("Wajib Aktifkan App Pinning")
      .setMessage("Ujian hanya dapat dikerjakan saat mode Pin (App is pinned) aktif. Tekan 'Aktifkan Pin' lalu pilih Izinkan/Pin.")
      .setCancelable(false)
      .setPositiveButton("Aktifkan Pin") { d, _ ->
        d.dismiss()
        isPinGateDialogOpen = false
        tryStartLockTask()
        schedulePinCheck(1200L)
      }
      .setNegativeButton("Exit (PIN)") { d, _ ->
        d.dismiss()
        isPinGateDialogOpen = false
        showExitPinDialog(wv)
      }
      .create()
    dialog.setOnDismissListener { isPinGateDialogOpen = false }
    pinGateDialog = dialog
    dialog.show()
  }

  private fun showExitPinDialog(wv: WebView?) {
    isExitDialogOpen = true
    val input = EditText(this).apply {
      hint = "PIN Pengawas"
      inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD
    }

    val dialog = AlertDialog.Builder(this)
      .setTitle("Keluar dari SmuthExam")
      .setMessage("Masukkan PIN Pengawas untuk menutup aplikasi dan menghapus sesi.")
      .setView(input)
      .setPositiveButton("Keluar", null)
      .setNegativeButton("Batal") { d, _ ->
        d.dismiss()
        schedulePinCheck(400L)
      }
      .create()

    dialog.setOnDismissListener { isExitDialogOpen = false }
    dialog.setOnShowListener {
      dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
        val pin = input.text.toString().trim()
        if (pin == getExitPin()) {
          isExiting = true
          handler.removeCallbacksAndMessages(null)
          pinGateDialog?.dismiss()
          dialog.dismiss()
          clearSessionAndExit(wv)
        } else {
          Toast.makeText(this, "PIN salah", Toast.LENGTH_SHORT).show()
          input.text.clear()
        }
      }
    }
    dialog.show()
  }

  private fun clearSessionAndExit(wv: WebView?) {
    isExiting = true
    handler.removeCallbacksAndMessages(null)
    try {
      CookieManager.getInstance().removeAllCookies(null)
      CookieManager.getInstance().flush()
      WebStorage.getInstance().deleteAllData()
      wv?.clearCache(true)
      wv?.clearHistory()
    } catch (_: Exception) {
    }
    try {
      restoreDnd()
      stopLockTask()
    } catch (_: Exception) {
    }
    finishAndRemoveTask()
    handler.postDelayed({
      android.os.Process.killProcess(android.os.Process.myPid())
    }, 150L)
  }

  override fun onUserLeaveHint() {
    super.onUserLeaveHint()
    if (isExiting) return
    if (!isExitDialogOpen && !isPinGateDialogOpen && !isAppPinned()) {
      val wv = findWebView(window.decorView)
      clearSessionAndExit(wv)
    }
  }

  override fun onResume() {
    super.onResume()
    if (isExiting) return
    enableImmersiveMode()
    enableAutoDnd()
    val rootContent = findViewById<ViewGroup>(android.R.id.content)
    if (rootContent != null && rootContent.findViewWithTag<View>("SMUTH_SHELL") == null) {
      attachNativeToolbar()
    }
    if (wasPaused && focusLostAtMs > 0L) {
      val elapsedMs = System.currentTimeMillis() - focusLostAtMs
      val fromScreenOff = pausedByScreenOff
      focusLostAtMs = 0L
      wasPaused = false
      pausedByScreenOff = false
      val pinned = isAppPinned()
      val wv = findWebView(window.decorView)
      wv?.post {
        wv.evaluateJavascript("window.__smuthNativeFocusHandled = true;", null)
      }
      if (!pinned || (!fromScreenOff && elapsedMs >= 2000L)) {
        val secs = (elapsedMs / 1000L).coerceAtLeast(1L)
        val eventType = if (!pinned) "unpinned" else "focus_lost"
        dispatchViolationToWebView(eventType, secs)
      }
      tryStartLockTask()
    } else {
      focusLostAtMs = 0L
      wasPaused = false
      pausedByScreenOff = false
    }
    schedulePinCheck(1000L)
  }

  override fun onPause() {
    super.onPause()
    if (isExiting) return
    if (!isExitDialogOpen && !isPinGateDialogOpen) {
      wasPaused = true
      val pm = getSystemService(Context.POWER_SERVICE) as? PowerManager
      pausedByScreenOff = pm != null && !pm.isInteractive
      if (focusLostAtMs == 0L) {
        focusLostAtMs = System.currentTimeMillis()
      }
    }
  }

  override fun onWindowFocusChanged(hasFocus: Boolean) {
    super.onWindowFocusChanged(hasFocus)
    if (isExiting) return
    if (hasFocus) {
      enableImmersiveMode()
      schedulePinCheck(700L)
    }
  }

  private fun enableAutoDnd() {
    try {
      val nm = getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager ?: return
      if (nm.isNotificationPolicyAccessGranted) {
        if (prevInterruptionFilter == null) {
          prevInterruptionFilter = nm.currentInterruptionFilter
        }
        if (nm.currentInterruptionFilter != NotificationManager.INTERRUPTION_FILTER_NONE) {
          nm.setInterruptionFilter(NotificationManager.INTERRUPTION_FILTER_NONE)
        }
      } else if (!dndPromptShown && !isExiting && !isExitDialogOpen) {
        dndPromptShown = true
        AlertDialog.Builder(this)
          .setTitle("Aktifkan Mode Jangan Ganggu (DND)")
          .setMessage("Agar tidak ada panggilan telepon, WhatsApp, atau notifikasi mengambang saat ujian, izinkan SmuthExam mengaktifkan Mode Jangan Ganggu.")
          .setPositiveButton("Izinkan DND") { d, _ ->
            d.dismiss()
            try {
              startActivity(Intent(Settings.ACTION_NOTIFICATION_POLICY_ACCESS_SETTINGS))
            } catch (_: Exception) {
            }
          }
          .setNegativeButton("Nanti") { d, _ -> d.dismiss() }
          .show()
      }
    } catch (_: Exception) {
    }
  }

  private fun restoreDnd() {
    try {
      val prev = prevInterruptionFilter ?: return
      val nm = getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager ?: return
      if (nm.isNotificationPolicyAccessGranted) {
        nm.setInterruptionFilter(prev)
      }
    } catch (_: Exception) {
    }
  }

  private fun cleanupCachedUpdateApk() {
    try {
      if (prefs().getBoolean("delete_apk_after_install", false)) {
        val f = File(cacheDir, "smuthexam-update.apk")
        if (f.exists()) f.delete()
        prefs().edit().putBoolean("delete_apk_after_install", false).apply()
      }
    } catch (_: Exception) {
    }
  }

  private fun checkForUpdates() {
    cleanupCachedUpdateApk()
    Thread {
      try {
        val current = BuildConfig.VERSION_NAME
        val base = getMoodleUrl().trimEnd('/')
        var remoteVer = ""
        var dlUrl = ""
        var expectedSha = ""
        var releaseNotes = ""

        if (base.isNotEmpty()) {
          val raw = fetchHttpText("$base/mod/quiz/accessrule/smuthexam/update_check.php")
          if (raw != null) {
            val obj = JSONObject(raw)
            remoteVer = obj.optString("version", "").trim()
            dlUrl = obj.optString("android_url", "").trim()
            expectedSha = obj.optString("android_sha256", "").trim().lowercase()
            releaseNotes = obj.optString("notes", "").trim()
          }
        }

        if (remoteVer.isEmpty()) {
          val ghRaw = fetchHttpText("https://api.github.com/repos/dkabayan/SmuthExam/releases/latest")
          if (ghRaw != null) {
            val obj = JSONObject(ghRaw)
            remoteVer = obj.optString("tag_name", "").trim()
            releaseNotes = obj.optString("body", "").trim()
            var sumsUrl = ""
            val assets = obj.optJSONArray("assets")
            if (assets != null) {
              for (i in 0 until assets.length()) {
                val a = assets.getJSONObject(i)
                val name = a.optString("name", "")
                if (name.equals("smuthexam.apk", true) || name.endsWith(".apk", true)) {
                  dlUrl = a.optString("browser_download_url", "")
                } else if (name.equals("SHA256SUMS.txt", true)) {
                  sumsUrl = a.optString("browser_download_url", "")
                }
              }
            }
            if (dlUrl.isEmpty()) {
              dlUrl = "https://github.com/dkabayan/SmuthExam/releases/latest/download/smuthexam.apk"
            }
            if (sumsUrl.isNotEmpty()) {
              val sumsTxt = fetchHttpText(sumsUrl)
              if (sumsTxt != null) {
                expectedSha = parseSha256For(sumsTxt, "smuthexam.apk")
              }
            }
          }
        }

        if (remoteVer.isNotEmpty() && dlUrl.isNotEmpty() && isNewerVersion(remoteVer, current)) {
          val cleanVer = remoteVer.trimStart('v', 'V')
          val shaToCheck = expectedSha
          val notesText = if (releaseNotes.isNotEmpty()) releaseNotes else "Pembaruan SmuthExam siap dipasang. Pengaturan Anda akan tetap tersimpan."
          runOnUiThread {
            if (isFinishing || isDestroyed || isExiting) return@runOnUiThread
            showReadyToInstallDialog(cleanVer, notesText, dlUrl, shaToCheck)
          }
        }
      } catch (_: Exception) {
      }
    }.start()
  }

  private fun showReadyToInstallDialog(version: String, notes: String, dlUrl: String, expectedSha: String) {
    val wrap = LinearLayout(this).apply {
      orientation = LinearLayout.VERTICAL
      setPadding(dp(20), dp(12), dp(20), dp(4))
    }
    val sub = TextView(this).apply {
      text = "SmuthExam $version is available."
      textSize = 15f
      setTypeface(null, android.graphics.Typeface.BOLD)
      setPadding(0, 0, 0, dp(10))
    }
    val notesView = TextView(this).apply {
      text = notes
      textSize = 13f
    }
    val scroll = ScrollView(this).apply {
      addView(notesView)
      layoutParams = LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(160))
    }
    val cbDelete = CheckBox(this).apply {
      text = "Delete APK after installation"
      isChecked = true
      setPadding(0, dp(10), 0, 0)
    }
    wrap.addView(sub)
    wrap.addView(scroll)
    wrap.addView(cbDelete)

    AlertDialog.Builder(this)
      .setTitle("Ready to install")
      .setView(wrap)
      .setPositiveButton("Install") { d, _ ->
        prefs().edit().putBoolean("delete_apk_after_install", cbDelete.isChecked).apply()
        d.dismiss()
        downloadAndInstallApk(dlUrl, expectedSha)
      }
      .setNegativeButton("Update later") { d, _ -> d.dismiss() }
      .show()
  }

  private fun isNewerVersion(remote: String, current: String): Boolean {
    fun parse(v: String): List<Int> = v.trim().trimStart('v', 'V').split('.').map {
      it.substringBefore('-').toIntOrNull() ?: 0
    }
    val r = parse(remote)
    val c = parse(current)
    val len = maxOf(r.size, c.size)
    for (i in 0 until len) {
      val rv = r.getOrElse(i) { 0 }
      val cv = c.getOrElse(i) { 0 }
      if (rv > cv) return true
      if (rv < cv) return false
    }
    return false
  }

  private fun openConnectionFollowingRedirects(urlStr: String): HttpURLConnection? {
    var cur = urlStr
    for (hop in 0 until 5) {
      val conn = (URL(cur).openConnection() as? HttpURLConnection) ?: return null
      conn.connectTimeout = 5000
      conn.readTimeout = 60000
      conn.instanceFollowRedirects = false
      conn.setRequestProperty("User-Agent", "SmuthExam-Updater")
      val code = conn.responseCode
      if (code in 300..399) {
        val loc = conn.getHeaderField("Location")
        conn.disconnect()
        if (loc.isNullOrBlank()) return null
        cur = loc
        continue
      }
      return conn
    }
    return null
  }

  private fun fetchHttpText(urlStr: String): String? {
    return try {
      val conn = openConnectionFollowingRedirects(urlStr) ?: return null
      conn.readTimeout = 4000
      if (conn.responseCode !in 200..299) {
        conn.disconnect()
        return null
      }
      val text = conn.inputStream.bufferedReader().use { it.readText() }
      conn.disconnect()
      text
    } catch (_: Exception) {
      null
    }
  }

  private fun parseSha256For(sumsTxt: String, fileName: String): String {
    for (line in sumsTxt.lineSequence()) {
      val parts = line.trim().split(Regex("\\s+"))
      if (parts.size >= 2) {
        val hash = parts[0].lowercase()
        val name = parts[1].trimStart('*')
        if (name.equals(fileName, ignoreCase = true) && hash.length == 64 && hash.all { it in '0'..'9' || it in 'a'..'f' }) {
          return hash
        }
      }
    }
    return ""
  }

  private fun sha256FileHex(file: File): String {
    val md = MessageDigest.getInstance("SHA-256")
    file.inputStream().use { inp ->
      val buf = ByteArray(8192)
      while (true) {
        val n = inp.read(buf)
        if (n <= 0) break
        md.update(buf, 0, n)
      }
    }
    return md.digest().joinToString("") { "%02x".format(it) }
  }

  private fun downloadAndInstallApk(dlUrl: String, expectedSha: String) {
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && !packageManager.canRequestPackageInstalls()) {
      Toast.makeText(this, "Izinkan pemasangan dari sumber ini, lalu buka ulang aplikasi", Toast.LENGTH_LONG).show()
      try {
        startActivity(Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:$packageName")))
      } catch (_: Exception) {
      }
      return
    }
    Toast.makeText(this, "Mengunduh pembaruan SmuthExam...", Toast.LENGTH_SHORT).show()
    Thread {
      try {
        val conn = openConnectionFollowingRedirects(dlUrl) ?: throw IllegalStateException("No connection")
        if (conn.responseCode !in 200..299) {
          conn.disconnect()
          throw IllegalStateException("HTTP ${conn.responseCode}")
        }
        val outFile = File(cacheDir, "smuthexam-update.apk")
        conn.inputStream.use { inp ->
          FileOutputStream(outFile).use { out ->
            inp.copyTo(out)
          }
        }
        conn.disconnect()
        if (outFile.length() < 100_000L) throw IllegalStateException("Invalid APK")

        if (expectedSha.length == 64) {
          val actualSha = sha256FileHex(outFile)
          if (!actualSha.equals(expectedSha, ignoreCase = true)) {
            outFile.delete()
            runOnUiThread {
              Toast.makeText(this, "Verifikasi SHA-256 gagal! Pembaruan dibatalkan.", Toast.LENGTH_LONG).show()
            }
            return@Thread
          }
        }

        val uri = FileProvider.getUriForFile(this, "$packageName.fileprovider", outFile)
        runOnUiThread {
          try {
            stopLockTask()
          } catch (_: Exception) {
          }
          val installIntent = Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(uri, "application/vnd.android.package-archive")
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
          }
          startActivity(installIntent)
        }
      } catch (_: Exception) {
        runOnUiThread {
          Toast.makeText(this, "Gagal mengunduh pembaruan", Toast.LENGTH_LONG).show()
        }
      }
    }.start()
  }

  private fun tryStartLockTask() {
    try {
      if (!isAppPinned()) {
        startLockTask()
      }
    } catch (_: Exception) {
    }
  }

  private fun dispatchViolationToWebView(eventType: String, durationSecs: Long) {
    val wv = findWebView(window.decorView) ?: return
    wv.post {
      wv.evaluateJavascript(
        "window.__smuthNativeFocusHandled = true; window.__smuthReportViolation && window.__smuthReportViolation('$eventType', $durationSecs);",
        null
      )
    }
  }

  private fun findWebView(view: View): WebView? {
    if (view is WebView) return view
    if (view is ViewGroup) {
      for (i in 0 until view.childCount) {
        findWebView(view.getChildAt(i))?.let { return it }
      }
    }
    return null
  }

  fun getDeviceIdHash(): String {
    val androidId = Settings.Secure.getString(contentResolver, Settings.Secure.ANDROID_ID) ?: "unknown"
    val digest = MessageDigest.getInstance("SHA-256")
      .digest("smuthexam-device:$androidId".toByteArray())
    return digest.take(16).joinToString("") { "%02x".format(it) }
  }
}
