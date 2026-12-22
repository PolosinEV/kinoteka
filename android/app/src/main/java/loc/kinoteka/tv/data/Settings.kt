package loc.kinoteka.tv.data

import android.content.Context

/** Настройки приложения (хранятся в SharedPreferences) */
data class Settings(
    val server: String = "",
    val nasHost: String = "",
    val smbUser: String = "",
    val smbPass: String = "",
    val smbDomain: String = "",
    val player: String = "vlc",   // vlc | mx | ask
    val series: String = "one",   // one — одна серия, season — подряд до конца сезона
    val lang: String = "",        // код языка, пусто — как в системе
) {
    val serverBase: String get() = server.trim().trimEnd('/').let { if (it.isEmpty() || it.startsWith("http")) it else "http://$it" }

    companion object {
        private const val PREFS = "kinoteka"
        fun load(ctx: Context): Settings {
            val p = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            val d = Settings()
            return Settings(
                server = p.getString("server", d.server) ?: d.server,
                nasHost = p.getString("nasHost", d.nasHost) ?: d.nasHost,
                smbUser = p.getString("smbUser", "") ?: "",
                smbPass = p.getString("smbPass", "") ?: "",
                smbDomain = p.getString("smbDomain", "") ?: "",
                player = p.getString("player", "vlc") ?: "vlc",
                series = p.getString("series", "one") ?: "one",
                lang = p.getString("lang", "") ?: "",
            )
        }
        fun save(ctx: Context, s: Settings) {
            ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit()
                .putString("server", s.server.trim())
                .putString("nasHost", s.nasHost.trim())
                .putString("smbUser", s.smbUser.trim())
                .putString("smbPass", s.smbPass)
                .putString("smbDomain", s.smbDomain.trim())
                .putString("player", s.player)
                .putString("series", s.series)
                .putString("lang", s.lang)
                .apply()
        }
    }
}
