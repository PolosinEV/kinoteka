package loc.kinoteka.tv

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.net.Uri
import android.net.wifi.WifiManager
import android.os.Build
import android.os.PowerManager
import android.os.SystemClock
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.core.content.FileProvider
import kotlinx.coroutines.*
import loc.kinoteka.tv.data.*
import org.json.JSONArray
import org.json.JSONObject
import java.io.File
import java.security.MessageDigest

enum class DState { Wait, Run, Stop, Error, Done }

/** Файл для просмотра без сети. itemId — карточка, path — исходный путь на NAS */
data class Download(val itemId: String, val path: String, val title: String, val sub: String, val size: Long, val got: Long = 0, val state: DState = DState.Wait, val error: String = "") {
    val percent get() = if (size > 0) (got * 100 / size).toInt().coerceIn(0, 100) else 0
}

/** Очередь и список скачанного. Файлы лежат в папке приложения и удаляются вместе с ним */
object Downloads {
    var list by mutableStateOf<List<Download>>(emptyList())
    private var store: File? = null
    private var dir: File? = null

    @Synchronized fun init(ctx: Context) {
        if (store != null) return
        dir = File(ctx.getExternalFilesDir(null) ?: ctx.filesDir, "video").apply { mkdirs() }
        val f = File(ctx.filesDir, "downloads.json"); store = f
        list = runCatching {
            JSONArray(f.readText()).objects().map {
                val d = Download(it.getString("itemId"), it.getString("path"), it.getString("title"), it.getString("sub"), it.getLong("size"), it.getLong("got"), DState.valueOf(it.getString("state")), it.optString("error"))
                when {
                    d.state == DState.Run -> d.copy(state = DState.Wait)
                    d.state == DState.Done && !file(d).exists() -> d.copy(state = DState.Error, got = 0, error = t("Файл удалён с устройства"))
                    else -> d
                }
            }
        }.getOrDefault(emptyList())
    }

    fun of(path: String) = list.firstOrNull { it.path == path }
    val free: Long get() = dir?.usableSpace ?: 0

    private fun name(d: Download) = MessageDigest.getInstance("MD5").digest(d.path.toByteArray()).joinToString("") { "%02x".format(it) } +
        "." + d.path.substringAfterLast('.', "mkv").filter { it.isLetterOrDigit() }.take(5)
    fun file(d: Download) = File(dir, name(d))
    fun part(d: Download) = File(dir, name(d) + ".part")

    /** Ссылка на скачанный файл для плеера */
    fun localUri(ctx: Context, path: String): Uri? =
        of(path)?.takeIf { it.state == DState.Done && file(it).exists() }?.let { FileProvider.getUriForFile(ctx, ctx.packageName + ".files", file(it)) }

    @Synchronized fun update(path: String, save: Boolean = true, f: (Download) -> Download) {
        list = list.map { if (it.path == path) f(it) else it }
        if (save) save()
    }

    @Synchronized fun add(ctx: Context, new: List<Download>) {
        list = list + new.filter { n -> list.none { it.path == n.path } }; save()
        start(ctx)
    }

    fun resume(ctx: Context, path: String) { update(path) { it.copy(state = DState.Wait, error = "") }; start(ctx) }
    fun stop(path: String) = update(path) { if (it.state == DState.Done) it else it.copy(state = DState.Stop) }

    @Synchronized fun remove(path: String) {
        val d = of(path) ?: return
        list = list - d; save()
        file(d).delete(); part(d).delete()
    }

    fun start(ctx: Context) {
        if (list.any { it.state == DState.Wait }) runCatching { ctx.startForegroundService(Intent(ctx, DownloadService::class.java)) }
    }

    private fun save() {
        val a = JSONArray()
        list.forEach { a.put(JSONObject().put("itemId", it.itemId).put("path", it.path).put("title", it.title).put("sub", it.sub).put("size", it.size).put("got", it.got).put("state", it.state.name).put("error", it.error)) }
        store?.let { f -> runCatching { writeSafe(f, a.toString()) } }
    }

    /** Скачать один файл. При обрыве связи ждём её до пяти минут и продолжаем с того же места */
    suspend fun run(path: String, settings: Settings, onProgress: (Download) -> Unit = {}) {
        val d = of(path) ?: return
        update(path) { it.copy(state = DState.Run, error = "") }
        var tries = 0
        while (true) {
            try {
                var last = 0L
                val start = part(d).length()
                val ok = Smb.copy(path, settings, part(d)) { got, total ->
                    val now = SystemClock.elapsedRealtime()
                    if (now - last > 700 || got == total) {
                        last = now
                        update(path, save = false) { it.copy(got = got, size = total) }
                        of(path)?.let(onProgress)
                    }
                    if (got > start) tries = 0
                    of(path)?.state == DState.Run
                }
                if (ok) {
                    if (!part(d).renameTo(file(d))) error(t("Не удалось сохранить файл"))
                    update(path) { it.copy(state = DState.Done, got = it.size) }
                }
                if (of(path) == null) { part(d).delete(); file(d).delete() } // удалили во время скачивания
                return
            } catch (e: CancellationException) {
                throw e
            } catch (e: Throwable) {
                if (of(path)?.state != DState.Run) { if (of(path) == null) part(d).delete(); return }
                if (Smb.isFinal(e) || ++tries > 30) { update(path) { it.copy(state = DState.Error, error = Smb.explain(e)) }; return }
                delay(10_000)
            }
        }
    }
}

/** Скачивает очередь, даже если приложение свёрнуто */
class DownloadService : Service() {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private var job: Job? = null
    @Volatile private var lastId = 0
    private val nm by lazy { getSystemService(NotificationManager::class.java) }

    override fun onBind(i: Intent?) = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        lastId = startId
        Lang.init(this)
        Downloads.init(this)
        nm.createNotificationChannel(NotificationChannel(CH, t("Скачивание"), NotificationManager.IMPORTANCE_LOW))
        val n = note(t("Подготовка"), 0)
        if (Build.VERSION.SDK_INT >= 29) startForeground(1, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC) else startForeground(1, n)
        if (job?.isActive != true) job = scope.launch { work() }
        return START_NOT_STICKY
    }

    private suspend fun work() {
        val wake = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "kinoteka:download")
        @Suppress("DEPRECATION")
        val wifi = applicationContext.getSystemService(WifiManager::class.java)?.createWifiLock(WifiManager.WIFI_MODE_FULL_HIGH_PERF, "kinoteka:download")
        try {
            wake.acquire(6 * 3600_000L); runCatching { wifi?.acquire() }
            while (true) {
                val d = Downloads.list.firstOrNull { it.state == DState.Wait } ?: if (stopSelfResult(lastId)) break else { delay(200); continue }
                Downloads.run(d.path, Settings.load(this)) { nm.notify(1, note("${it.title} ${it.sub}".trim(), it.percent)) }
            }
        } finally {
            if (wake.isHeld) wake.release()
            runCatching { wifi?.release() }
        }
    }

    private fun note(text: String, percent: Int): Notification = Notification.Builder(this, CH)
        .setSmallIcon(android.R.drawable.stat_sys_download).setContentTitle(t("Скачивание с NAS")).setContentText(text)
        .setProgress(100, percent, percent == 0).setOngoing(true).setOnlyAlertOnce(true)
        .setContentIntent(PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE))
        .build()

    /** Android 15 ограничивает фоновое скачивание шестью часами в сутки */
    override fun onTimeout(startId: Int, fgsType: Int) {
        Downloads.list.filter { it.state == DState.Run || it.state == DState.Wait }.forEach { Downloads.stop(it.path) }
        stopSelf()
    }

    override fun onDestroy() { scope.cancel(); super.onDestroy() }

    private companion object { const val CH = "download" }
}
