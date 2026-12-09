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
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.enableEdgeToEdge
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import org.json.JSONObject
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
