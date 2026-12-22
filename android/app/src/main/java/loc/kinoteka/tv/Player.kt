package loc.kinoteka.tv

import android.content.Context
import android.content.Intent
import android.net.Uri
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.data.Settings

object Player {
    const val VLC = "org.videolan.vlc"
    const val MX_FREE = "com.mxtech.videoplayer.ad"
    const val MX_PRO = "com.mxtech.videoplayer.pro"

    /** Варианты из настроек */
    const val P_VLC = "vlc"
    const val P_MX = "mx"
    const val P_ASK = "ask"

    /** Надпись на кнопке запуска */
    fun watchLabel(p: String) = when (p) { P_MX -> t("Смотреть в MX Player"); P_ASK -> t("Смотреть"); else -> t("Смотреть в VLC") }

    /**
     * \\NAS\Movies\Movies\Фильм.mkv  →  smb://user:pass@192.168.1.20/Movies/Movies/%D0%A4....mkv
     * Имя NAS из пути заменяется на адрес из настроек (на ТВ и телефонах имена NetBIOS часто не резолвятся).
     */
    fun smbUri(unc: String, s: Settings): String {
        val parts = unc.split('\\', '/').filter { it.isNotEmpty() }
        val rest = if (parts.size > 1) parts.drop(1) else parts
        val host = s.nasHost.trim().ifEmpty { parts.firstOrNull() ?: "" }
        val auth = buildString {
            if (s.smbUser.isNotBlank()) {
                if (s.smbDomain.isNotBlank()) append(Uri.encode(s.smbDomain.trim())).append(';')
                append(Uri.encode(s.smbUser.trim()))
                if (s.smbPass.isNotEmpty()) append(':').append(Uri.encode(s.smbPass))
                append('@')
            }
        }
        return "smb://" + auth + host + "/" + rest.joinToString("/") { Uri.encode(it) }
    }

    /** Ссылка без пароля — для показа на экране */
    fun displayUri(unc: String, s: Settings) = Uri.decode(smbUri(unc, s.copy(smbPass = "")))

    fun isInstalled(ctx: Context, pkg: String): Boolean =
        runCatching { ctx.packageManager.getPackageInfo(pkg, 0); true }.getOrDefault(false)

    fun isVlcInstalled(ctx: Context) = isInstalled(ctx, VLC)
    fun mxPackage(ctx: Context): String? = listOf(MX_PRO, MX_FREE).firstOrNull { isInstalled(ctx, it) }

    sealed interface Result {
        /** intent — сначала явный экран плеера (он возвращает место остановки), fallback — если его нет */
        data class Ready(val intent: Intent, val fallback: Intent) : Result
        /** плеер не установлен: pkg — что предложить в Google Play */
        data class NotInstalled(val title: String, val pkg: String) : Result
    }

    /** Подготовить запуск. pos — место в секундах, 0 — с начала */
    fun prepare(ctx: Context, uri: Uri, title: String, pos: Int, s: Settings): Result {
        val base = Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(uri, "video/*")
            putExtra("title", title)
            putExtra("return_result", true)
            putExtra("position", pos * 1000) // MX Player понимает только Int, VLC — и Int, и Long
            putExtra("from_start", pos == 0)
            if (uri.scheme == "content") addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        }
        return when (s.player) {
            P_ASK -> Intent.createChooser(base, t("Открыть в плеере")).let { Result.Ready(it, it) }
            P_MX -> {
                val pkg = mxPackage(ctx) ?: return Result.NotInstalled("MX Player", MX_FREE)
                // список из одного файла: дальше по сезону ведёт сама Кинотека
                base.putExtra("video_list", arrayOf<android.os.Parcelable>(uri)).putExtra("video_list.name", arrayOf(title)).putExtra("video_list_is_explicit", true)
                base.setPackage(pkg)
                Result.Ready(Intent(base).setClassName(pkg, if (pkg == MX_PRO) "com.mxtech.videoplayer.ActivityScreen" else "com.mxtech.videoplayer.ad.ActivityScreen"), base)
            }
            else -> {
                if (!isVlcInstalled(ctx)) return Result.NotInstalled("VLC", VLC)
                base.setPackage(VLC)
                Result.Ready(Intent(base).setClassName(VLC, "org.videolan.vlc.gui.video.VideoPlayerActivity"), base)
            }
        }
    }

    /** Чем закончился просмотр. pos = null — плеер не сообщил место. Время в секундах */
    data class Outcome(val pos: Int?, val dur: Int, val done: Boolean)

    /**
     * MX Player: position, duration, end_by. VLC: extra_position, extra_duration;
     * после конца файла VLC возвращает нули, поэтому смотрим, сколько он был открыт:
     * минуту или, если до конца оставалось мало (leftSec), хотя бы половину остатка.
     */
    fun outcome(ok: Boolean, extra: Map<String, Any?>, openedSec: Long, leftSec: Int = 0): Outcome {
        fun sec(vararg k: String) = k.firstNotNullOfOrNull { extra[it] as? Number }?.let { (it.toLong() / 1000).toInt() }
        val pos = sec("extra_position", "position"); val dur = sec("extra_duration", "duration") ?: 0
        val enough = if (leftSec > 0) minOf(60, leftSec / 2) else 60
        return when {
            extra["end_by"] == "playback_completion" -> Outcome(dur, dur, true)
            pos != null && pos > 0 -> Outcome(pos, dur, dur > 0 && pos >= dur * 0.93)
            ok && pos != null && dur <= 0 && "extra_position" in extra && openedSec >= enough -> Outcome(0, 0, true)
            else -> Outcome(null, dur, false)
        }
    }

    fun openInStore(ctx: Context, pkg: String) {
        val market = Intent(Intent.ACTION_VIEW, Uri.parse("market://details?id=$pkg")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        try { ctx.startActivity(market) } catch (_: Exception) {
            runCatching {
                ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://play.google.com/store/apps/details?id=$pkg")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            }
        }
    }
}
