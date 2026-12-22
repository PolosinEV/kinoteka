package loc.kinoteka.tv.data

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import org.json.JSONArray
import org.json.JSONObject
import java.io.File

/** Просмотр фильма (path пустой) или серии. pos и dur в секундах; pos = 0 без done — отметка сброшена */
data class Watch(val id: String, val path: String, val pos: Int, val dur: Int, val done: Boolean, val at: Long, val dirty: Boolean = false) {
    val key get() = "$id\n$path"
    val active get() = pos > 0 || done
}

/** Приложение на домашнем сервере */
data class AppInfo(val version: String, val file: String, val size: Long)

/** Что предложить смотреть дальше. season и episode пустые у фильма */
data class Resume(val item: Item, val season: Int, val episode: Episode?, val pos: Int, val dur: Int, val at: Long)

/** Общие с сервером история и избранное. Изменения без связи хранятся на устройстве и уходят при следующем обмене */
class Library(private val file: File) {
    var watches by mutableStateOf<Map<String, Watch>>(emptyMap()); private set
    var favs by mutableStateOf<Set<String>>(emptySet()); private set
    private var favDirty: Map<String, Boolean> = emptyMap()

    init {
        runCatching {
            if (file.exists()) {
                val o = JSONObject(file.readText())
                val now = System.currentTimeMillis()
                watches = o.getJSONArray("history").objects().map { parse(it, now).copy(at = it.getLong("at"), dirty = it.optBoolean("dirty")) }.associateBy { it.key }
                favs = o.getJSONArray("fav").let { a -> (0 until a.length()).map { a.getString(it) }.toSet() }
                favDirty = o.getJSONObject("favDirty").let { d -> d.keys().asSequence().associateWith { k -> d.getBoolean(k) } }
            }
        }
    }

    fun watch(id: String, path: String): Watch? = watches["$id\n$path"]?.takeIf { it.active }

    @Synchronized fun put(list: List<Watch>) {
        watches = watches + list.map { it.copy(dirty = true) }.associateBy { it.key }; save()
    }

    /** Убрать все отметки карточки */
    fun reset(id: String) {
        val now = System.currentTimeMillis()
        put(watches.values.filter { it.id == id && it.active }.map { it.copy(pos = 0, done = false, at = now) })
    }

    @Synchronized fun setFav(id: String, on: Boolean) {
        favs = if (on) favs + id else favs - id
        favDirty = favDirty + (id to on); save()
    }

    class Batch(val watches: List<Watch>, val favs: Map<String, Boolean>, val json: String)

    @Synchronized fun batch(now: Long = System.currentTimeMillis()): Batch {
        val w = watches.values.filter { it.dirty }
        val h = JSONArray()
        w.forEach { h.put(JSONObject().put("id", it.id).put("path", it.path).put("pos", it.pos).put("dur", it.dur).put("done", it.done).put("ago", ((now - it.at) / 1000).coerceAtLeast(0))) }
        return Batch(w, favDirty, JSONObject().put("history", h).put("fav", JSONObject(favDirty as Map<*, *>)).toString())
    }

    /** Принять ответ сервера. То, что изменилось, пока шёл запрос, остаётся в очереди */
    @Synchronized fun merge(sent: Batch, response: String, now: Long = System.currentTimeMillis()): AppInfo? {
        val o = JSONObject(response)
        val sentKeys = sent.watches.associateBy { it.key }
        val local = watches.filterValues { it.dirty && sentKeys[it.key] != it }
        val remote = o.getJSONArray("history").objects().map { parse(it, now) }.associateBy { it.key }
        val fav = o.getJSONArray("fav").let { a -> (0 until a.length()).map { a.getString(it) }.toMutableSet() }
        favDirty = favDirty.filter { (k, v) -> sent.favs[k] != v }
        favDirty.forEach { (k, on) -> if (on) fav.add(k) else fav.remove(k) }
        watches = remote + local
        favs = fav
        save()
        return o.optJSONObject("app")?.let { AppInfo(it.getString("version"), it.getString("file"), it.getLong("size")) }
    }

    private fun save() {
        val h = JSONArray()
        watches.values.forEach { h.put(JSONObject().put("id", it.id).put("path", it.path).put("pos", it.pos).put("dur", it.dur).put("done", it.done).put("at", it.at).put("dirty", it.dirty)) }
        writeSafe(file, JSONObject().put("history", h).put("fav", JSONArray(favs.toList())).put("favDirty", JSONObject(favDirty as Map<*, *>)).toString())
    }

    private fun parse(o: JSONObject, now: Long) =
        Watch(o.getString("id"), o.getString("path"), o.optInt("pos"), o.optInt("dur"), o.optBoolean("done"), now - o.optLong("ago") * 1000)

    /** С чего продолжить карточку; null — не начата или досмотрена */
    fun resumeOf(item: Item): Resume? = resumeOf(item, watches.values.filter { it.id == item.id })

    /** «Продолжить просмотр»: недавнее сверху */
    fun continueList(items: List<Item>, limit: Int = 20): List<Resume> {
        val by = watches.values.groupBy { it.id }
        return items.mapNotNull { i -> by[i.id]?.let { resumeOf(i, it) } }.sortedByDescending { it.at }.take(limit)
    }

    private fun resumeOf(item: Item, own: List<Watch>): Resume? {
        val last = own.filter { it.active }.maxByOrNull { it.at } ?: return null
        if (item.type == "movie") return if (last.done) null else Resume(item, 0, null, last.pos, last.dur, last.at)
        val eps = item.allEpisodes
        val i = eps.indexOfFirst { it.second.path == last.path }
        if (i < 0) return null
        val (season, ep) = (if (last.done) eps.getOrNull(i + 1) else eps[i]) ?: return null
        val w = own.firstOrNull { it.path == ep.path && it.active && !it.done }
        return Resume(item, season, ep, w?.pos ?: 0, w?.dur ?: 0, last.at)
    }
}

fun JSONArray.objects(): List<JSONObject> = (0 until length()).map { getJSONObject(it) }

/** Запись через временный файл: обрыв питания не испортит данные */
fun writeSafe(file: File, text: String) {
    val tmp = File(file.path + ".tmp")
    tmp.writeText(text)
    if (!tmp.renameTo(file)) { file.delete(); tmp.renameTo(file) }
}

/** 85 → 1:25, 5025 → 1:23:45 */
fun fmtTime(s: Int): String =
    if (s >= 3600) "%d:%02d:%02d".format(s / 3600, s / 60 % 60, s % 60) else "%d:%02d".format(s / 60, s % 60)

/** Версия a новее b: 1.10.0 новее 1.9.0 */
fun isNewer(a: String, b: String): Boolean {
    val x = a.split('.').map { it.toIntOrNull() ?: 0 }; val y = b.split('.').map { it.toIntOrNull() ?: 0 }
    for (i in 0 until maxOf(x.size, y.size)) { val d = x.getOrElse(i) { 0 } - y.getOrElse(i) { 0 }; if (d != 0) return d > 0 }
    return false
}
