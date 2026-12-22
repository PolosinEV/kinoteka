package loc.kinoteka.tv.data

import org.json.JSONArray
import org.json.JSONObject
import java.util.Locale

data class Episode(private val rawTitle: String, val path: String, val size: Long, val season: Int?, val episode: Int?) {
    val title get() = autoName(rawTitle)
}

data class Season(private val rawName: String, val episodes: List<Episode>) {
    val name get() = autoName(rawName)
}

data class Item(
    val id: String,
    val type: String,          // movie | series | mini
    val title: String,
    val orig: String,
    val year: Int?,
    val collections: List<String>,
    val studio: String,
    val genres: List<String>,
    val mainGenres: List<String>,
    val directors: List<String>,
    val cast: List<String>,
    val countries: List<String>,
    val runtime: Int?,
    val desc: String,
    val poster: String,
    val wide: Boolean,
    val size: Long,
    val files: Int,
    val added: String,
    val path: String,
    val file: String,
    val seasons: List<Season>,
    val eps: Int,
) {
    val typeName: String
        get() = when (type) { "series" -> t("Сериал"); "mini" -> t("Мини-сериал"); else -> t("Фильм") }

    /** Коллекции и студия: так же сгруппировано на сайте */
    val groups: List<String> get() = (collections + studio).filter { it.isNotBlank() }.distinct()

    /** Все серии по порядку: номер сезона в списке и серия */
    val allEpisodes: List<Pair<Int, Episode>> by lazy { seasons.flatMapIndexed { i, s -> s.episodes.map { i to it } } }

    /** Файл фильма */
    val movieFile: String get() = file.ifBlank { path }

    /** Строка для поиска: всё в нижнем регистре, ё → е */
    val searchText: String by lazy {
        norm(listOf(title, orig, collections.joinToString(" "), studio, year?.toString() ?: "",
            genres.joinToString(" "), directors.joinToString(" "), cast.joinToString(" "),
            countries.joinToString(" ")).joinToString(" "))
    }
}

data class Catalog(val version: String, val built: String, val items: List<Item>)

fun norm(s: String) = s.lowercase().replace('ё', 'е')

private fun JSONObject.str(k: String) = if (isNull(k)) "" else optString(k, "")
private fun JSONObject.intOrNull(k: String): Int? = if (has(k) && !isNull(k)) optInt(k).takeIf { it > 0 } else null
private fun JSONObject.strList(k: String): List<String> {
    val a = optJSONArray(k) ?: return emptyList()
    return (0 until a.length()).map { a.optString(it) }.filter { it.isNotBlank() }
}

fun parseCatalog(json: String): Catalog {
    val root = JSONObject(json)
    val arr: JSONArray = root.getJSONArray("items")
    val items = ArrayList<Item>(arr.length())
    for (i in 0 until arr.length()) {
        val o = arr.getJSONObject(i)
        val seasons = ArrayList<Season>()
        o.optJSONArray("seasons")?.let { sa ->
            for (j in 0 until sa.length()) {
                val so = sa.getJSONObject(j)
                val eps = ArrayList<Episode>()
                so.optJSONArray("eps")?.let { ea ->
                    for (k in 0 until ea.length()) {
                        val e = ea.getJSONObject(k)
                        eps.add(Episode(e.str("t"), e.str("p"), e.optLong("s"), e.intOrNull("se"), e.intOrNull("e")))
                    }
                }
                seasons.add(Season(so.str("name"), eps))
            }
        }
        items.add(
            Item(
                id = o.str("id"), type = o.str("type").ifBlank { "movie" }, title = o.str("title"),
                orig = o.str("orig"), year = o.intOrNull("year"), collections = o.strList("collections").ifEmpty { listOf(o.str("collection")).filter { it.isNotBlank() } },
                studio = o.str("studio"), genres = o.strList("genres"), mainGenres = o.strList("g"), directors = o.strList("directors"),
                cast = o.strList("cast"), countries = o.strList("countries"), runtime = o.intOrNull("runtime"),
                desc = o.str("desc"), poster = o.str("poster"), wide = o.optBoolean("wide"),
                size = o.optLong("size"), files = o.optInt("files"), added = o.str("added"),
                path = o.str("path"), file = o.str("file"), seasons = seasons, eps = o.optInt("eps"),
            )
        )
    }
    return Catalog(root.optString("version"), root.optString("built"), items)
}

fun fmtSize(b: Long): String {
    if (b <= 0) return ""
    val gb = b / 1e9
    return if (gb >= 1) t("%s ГБ", String.format(Locale.US, "%.1f", gb).replace(".", t("_dec"))) else t("%s МБ", Math.round(b / 1e6))
}

fun fmtRuntime(m: Int?): String {
    if (m == null || m <= 0) return ""
    return if (m >= 60) t("%s ч %s мин", m / 60, m % 60) else t("%s мин", m)
}
