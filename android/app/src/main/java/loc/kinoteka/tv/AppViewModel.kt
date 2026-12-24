package loc.kinoteka.tv

import android.app.Application
import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.core.content.FileProvider
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import kotlinx.coroutines.flow.filterNotNull
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import loc.kinoteka.tv.data.*
import java.io.File

sealed interface Screen {
    data object Home : Screen
    data object Search : Screen
    data object Settings : Screen
    data object Downloads : Screen
    data class Detail(val id: String) : Screen
    data class Collection(val name: String) : Screen
}

enum class Tab(private val ru: String) { All("Всё"), Fav("Избранное"), Movies("Фильмы"), Series("Сериалы"), Mini("Мини-сериалы"), Collections("Коллекции"); val title get() = t(ru) }
enum class Sort(private val ru: String) { Title("по названию"), Year("по году"), Added("новые на NAS"), Kp("по рейтингу Кинопоиска"), Imdb("по рейтингу IMDb"); val title get() = t(ru) }

/** Следующая серия, которая запустится сама */
data class NextUp(val item: Item, val season: Int, val episode: Episode)

class AppViewModel(app: Application, autoLoad: Boolean = true) : AndroidViewModel(app) {
    constructor(app: Application) : this(app, true)
    private val repo = Repository(app)
    val library = Library(File(app.filesDir, "library.json"))

    var settings by mutableStateOf(Settings.load(app)); private set
    var catalog by mutableStateOf<Catalog?>(null); private set
    var loading by mutableStateOf(true); private set
    var error by mutableStateOf<String?>(null); private set
    var fromCache by mutableStateOf(false); private set

    val stack = mutableStateListOf<Screen>(Screen.Home)
    val screen: Screen get() = stack.last()

    // состояние главного экрана сохраняется между переходами
    var tab by mutableStateOf(Tab.All)
    var genre by mutableStateOf<String?>(null)
    var sort by mutableStateOf(Sort.Title)
    var query by mutableStateOf("")
    /** id карточки, на которую вернуть фокус после «Назад» */
    var restoreFocus by mutableStateOf<String?>(null)
    var initialFocusDone = false
    val homeGrid = androidx.compose.foundation.lazy.grid.LazyGridState()

    var message by mutableStateOf<Pair<String, String>?>(null)
    /** какой плеер предложить установить: (название, пакет) */
    var askInstall by mutableStateOf<Pair<String, String>?>(null)
    /** телевизор (пульт) или сенсорное устройство */
    val isTv: Boolean = runCatching {
        (app.getSystemService(Context.UI_MODE_SERVICE) as? android.app.UiModeManager)?.currentModeType == android.content.res.Configuration.UI_MODE_TYPE_TELEVISION ||
            app.packageManager.hasSystemFeature("android.software.leanback")
    }.getOrDefault(false)

    init {
        Lang.init(app)
        if (autoLoad) {
            Downloads.init(app)
            moveOldMarks()
            reload(useCache = true)
            Downloads.start(app)
        }
    }

    /** для тестов/предпросмотра */
    fun setTestCatalog(c: Catalog?) { catalog = c; loading = false }
    fun setTestUpdate(a: AppInfo?, ask: Boolean) { update = a; askUpdate = ask }

    fun reload(useCache: Boolean = false) = viewModelScope.launch {
        loading = true; error = null
        if (useCache && catalog == null) {
            repo.loadCached()?.let { catalog = it; fromCache = true }
        }
        try {
            catalog = repo.loadRemote(settings); fromCache = false
        } catch (e: Exception) {
            error = e.message ?: e.toString()
        }
        loading = false
    }

    fun saveSettings(s: Settings) {
        Settings.save(getApplication(), s); settings = s; reload(); sync()
    }

    /** Язык меняется сразу, без кнопки «Сохранить» */
    fun setLang(code: String) {
        settings = settings.copy(lang = code)
        Settings.save(getApplication(), settings); Lang.init(getApplication())
    }

    fun item(id: String) = catalog?.items?.firstOrNull { it.id == id }

    fun open(s: Screen) { stack.add(s) }
    fun back(): Boolean { if (stack.size > 1) { stack.removeAt(stack.lastIndex); return true }; return false }

    fun random(): Item? {
        val list = catalog?.items.orEmpty().filter { genre == null || genre in it.mainGenres }
            .filter { when (tab) { Tab.Fav -> it.id in library.favs; Tab.Movies -> it.type == "movie"; Tab.Series -> it.type == "series"; Tab.Mini -> it.type == "mini"; else -> true } }
        return list.randomOrNull() ?: catalog?.items?.randomOrNull()
    }

    // ---- общая история и избранное ----
    private val syncLock = Mutex()

    /** Обмен с сервером. Без связи всё остаётся на устройстве до следующего раза */
    fun sync(onDone: (error: String?) -> Unit = {}) = viewModelScope.launch {
        val err = syncLock.withLock {
            runCatching {
                update = repo.sync(settings, library)?.takeIf { isNewer(it.version, BuildConfig.VERSION_NAME) }
                val p = getApplication<Application>().getSharedPreferences("app", Context.MODE_PRIVATE)
                update?.let { if (p.getString("asked", "") != it.version) { p.edit().putString("asked", it.version).apply(); askUpdate = true } }
            }.exceptionOrNull()
        }
        onDone(err?.let { it.message ?: it.toString() })
    }

    fun toggleFav(id: String) { library.setFav(id, id !in library.favs); sync() }

    fun markDone(item: Item, ep: Episode?) {
        library.put(listOf(Watch(item.id, ep?.path ?: "", 0, 0, true, System.currentTimeMillis()))); sync()
    }

    fun resetWatch(id: String) { library.reset(id); sync() }

    /** До 1.5.0 на устройстве хранилась только последняя серия */
    private fun moveOldMarks() {
        val p = getApplication<Application>().getSharedPreferences("watched", Context.MODE_PRIVATE)
        if (p.all.isEmpty()) return
        val at = System.currentTimeMillis() - 86_400_000L
        library.put(p.all.mapNotNull { (id, path) -> (path as? String)?.let { Watch(id, it, 0, 0, true, at) } })
        p.edit().clear().apply()
    }

    // ---- воспроизведение ----
    /** Запуск плеера с ожиданием результата, задаёт MainActivity */
    var launcher: ((Intent) -> Unit)? = null
    var nextUp by mutableStateOf<NextUp?>(null)
    // система может закрыть приложение, пока открыт плеер, поэтому запоминаем, что играет
    private val playing get() = getApplication<Application>().getSharedPreferences("playing", Context.MODE_PRIVATE)

    fun resume(r: Resume) = play(r.item, r.episode, r.season)

    fun play(item: Item, ep: Episode?, season: Int = 0, fromStart: Boolean = false) {
        nextUp = null
        val app = getApplication<Application>()
        val file = ep?.path ?: item.movieFile
        val key = ep?.path ?: ""
        if (file.isBlank()) { message = t("Не удалось запустить") to t("Для этой записи не указан файл"); return }
        val title = if (ep == null) item.title else "${item.title} — ${item.seasons[season].name}, ${ep.title}"
        val pos = library.watch(item.id, key)?.takeIf { !it.done && !fromStart }?.pos ?: 0
        val uri = Downloads.localUri(app, file) ?: Uri.parse(Player.smbUri(file, settings))
        when (val r = Player.prepare(app, uri, title, pos, settings)) {
            is Player.Result.NotInstalled -> askInstall = r.title to r.pkg
            is Player.Result.Ready -> {
                playing.edit().putString("id", item.id).putString("path", key).putLong("at", System.currentTimeMillis()).apply()
                val run = launcher ?: return
                try {
                    try { run(r.intent) } catch (e: RuntimeException) { run(r.fallback) }
                } catch (e: Exception) {
                    playing.edit().clear().apply()
                    message = t("Не удалось запустить") to (e.message ?: e.toString())
                }
            }
        }
    }

    fun onPlayerResult(ok: Boolean, data: Intent?) = viewModelScope.launch {
        val id = playing.getString("id", null) ?: return@launch
        val path = playing.getString("path", "") ?: ""
        val now = System.currentTimeMillis()
        val opened = (now - playing.getLong("at", now)) / 1000
        playing.edit().clear().apply()
        @Suppress("DEPRECATION")
        val extra = runCatching { data?.extras?.let { b -> b.keySet().associateWith { b.get(it) } } }.getOrNull().orEmpty()
        val old = library.watch(id, path)
        val left = old?.takeIf { !it.done && it.dur > 0 }?.let { it.dur - it.pos } ?: 0
        val o = Player.outcome(ok, extra, opened, left)
        when {
            o.done -> library.put(listOf(Watch(id, path, o.dur, o.dur, true, now)))
            o.pos != null -> if (o.pos >= 10) library.put(listOf(Watch(id, path, o.pos, o.dur, false, now)))
            // плеер ничего не сообщил: помним, что начали, место прежнее
            opened >= 20 -> library.put(listOf(old?.takeIf { !it.done }?.copy(at = now) ?: Watch(id, path, 1, 0, false, now)))
        }
        sync()
        if (o.done && path.isNotEmpty() && settings.series == "season") {
            val item = snapshotFlow { catalog }.filterNotNull().first().items.firstOrNull { it.id == id } ?: return@launch
            nextUp = nextInSeason(item, path)
        }
    }

    // ---- скачивание ----
    /** Запрос разрешения на уведомления, задаёт MainActivity */
    var askNotifications: () -> Unit = {}

    fun download(item: Item, eps: List<Episode> = emptyList(), season: Int = 0) {
        val list = if (item.type == "movie") listOf(Download(item.id, item.movieFile, item.title, "", item.size))
            else eps.map { Download(item.id, it.path, item.title, "${item.seasons[season].name}, ${it.title}", it.size) }
        if (list.any { it.path.isBlank() }) { message = t("Не удалось скачать") to t("Для этой записи не указан файл"); return }
        askNotifications()
        Downloads.add(getApplication(), list)
    }

    // ---- обновление приложения ----
    var update by mutableStateOf<AppInfo?>(null); private set
    var askUpdate by mutableStateOf(false)
    /** процент загрузки обновления; null — не загружается */
    var updating by mutableStateOf<Int?>(null); private set

    fun installUpdate(ctx: Context) = viewModelScope.launch {
        val u = update ?: return@launch
        askUpdate = false
        if (updating != null) return@launch
        updating = 0
        try {
            val f = File(ctx.cacheDir, "update/kinoteka.apk")
            repo.download("${settings.serverBase}/${u.file}", f, u.size) { updating = it }
            val info = ctx.packageManager.getPackageArchiveInfo(f.path, 0)
            if (info?.packageName != ctx.packageName) error(t("Файл обновления повреждён"))
            ctx.startActivity(
                Intent(Intent.ACTION_VIEW)
                    .setDataAndType(FileProvider.getUriForFile(ctx, ctx.packageName + ".files", f), "application/vnd.android.package-archive")
                    .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
            )
        } catch (e: Exception) {
            message = t("Не удалось обновить") to (e.message ?: e.toString())
        }
        updating = null
    }
}

/** Следующая серия того же сезона; null — серия последняя */
fun nextInSeason(item: Item, path: String): NextUp? {
    item.seasons.forEachIndexed { si, s ->
        val i = s.episodes.indexOfFirst { it.path == path }
        if (i >= 0) return s.episodes.getOrNull(i + 1)?.let { NextUp(item, si, it) }
    }
    return null
}
