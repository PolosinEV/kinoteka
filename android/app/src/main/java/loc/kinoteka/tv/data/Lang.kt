package loc.kinoteka.tv.data

import android.content.Context
import android.icu.text.PluralRules
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import org.json.JSONObject
import java.util.Locale

/**
 * Язык приложения. Словари лежат в assets/lang/<код>.json, ключ — русский текст из кода.
 * Чтобы добавить язык, достаточно положить туда новый файл. Чего нет в словаре, показывается по-русски.
 */
object Lang {
    /** Доступные языки: код → название */
    var all by mutableStateOf<Map<String, String>>(emptyMap()); private set
    var code by mutableStateOf("ru"); private set
    var dict by mutableStateOf<Map<String, String>>(emptyMap()); private set
    private var files: Map<String, Map<String, String>> = emptyMap()

    @Synchronized fun init(ctx: Context) {
        if (files.isEmpty()) load(ctx.assets.list("lang").orEmpty().associate { it.removeSuffix(".json") to ctx.assets.open("lang/$it").bufferedReader().readText() })
        set(Settings.load(ctx).lang)
    }

    fun load(json: Map<String, String>) {
        files = json.mapValues { (_, text) -> JSONObject(text).let { o -> o.keys().asSequence().associateWith { o.getString(it) } } }
        all = files.toSortedMap(compareBy({ it != "ru" }, { it })).mapValues { it.value["_name"] ?: it.key }
    }

    /** Пустой код — как в системе; если такого перевода нет, английский */
    fun set(want: String) {
        code = listOf(want, Locale.getDefault().language, "en").firstOrNull { it in files } ?: "ru"
        dict = files[code].orEmpty()
    }

    private val order = listOf("zero", "one", "two", "few", "many", "other")
    fun plural(n: Int): Int {
        val r = PluralRules.forLocale(Locale(code))
        return order.filter { it in r.keywords }.indexOf(r.select(n.toDouble()))
    }
}

/** Перевод текста, %s заменяются по порядку */
fun t(s: String, vararg args: Any): String {
    val parts = (Lang.dict[s] ?: s).split("%s")
    return parts.reduceIndexed { i, a, p -> a + (args.getOrNull(i - 1) ?: "%s") + p }
}

/** Слово для числа: tn(5, "фильм|фильма|фильмов") */
fun tn(n: Int, forms: String): String = t(forms).split('|').let { it[Lang.plural(n).coerceIn(0, it.lastIndex)] }

private val AUTO = Regex("(Сезон|Серия) (\\d+)")

/** «Сезон 1», «Серия 5», «Серии» приходят с сервера по-русски */
fun autoName(s: String): String {
    val m = AUTO.matchEntire(s) ?: return if (s == "Серии" || s == "Серия") t(s) else s
    return t(m.groupValues[1] + " %s", m.groupValues[2])
}
