package loc.kinoteka.tv.data

import android.content.Context
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.OkHttpClient
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File
import java.util.concurrent.TimeUnit

/** Загрузка каталога с сервера Кинотеки + кеш на диске для быстрого старта и работы без сервера */
class Repository(private val ctx: Context) {
    val http: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(8, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .build()

    private val cacheFile get() = File(ctx.filesDir, "catalog.json")

    suspend fun loadCached(): Catalog? = withContext(Dispatchers.IO) {
        runCatching { if (cacheFile.exists()) parseCatalog(cacheFile.readText()) else null }.getOrNull()
    }

    suspend fun loadRemote(settings: Settings): Catalog = withContext(Dispatchers.IO) {
        if (settings.serverBase.isEmpty()) error(t("Не указан адрес сервера"))
        val req = Request.Builder().url(settings.serverBase + "/catalog_json.php").build()
        http.newCall(req).execute().use { r ->
            if (!r.isSuccessful) error(t("Сервер ответил %s", r.code))
            val body = r.body?.string() ?: error(t("Пустой ответ сервера"))
            val cat = parseCatalog(body)
            runCatching { writeSafe(cacheFile, body) }
            cat
        }
    }

    /** Обмен историей и избранным. Возвращает версию приложения на сервере */
    suspend fun sync(settings: Settings, lib: Library): AppInfo? = withContext(Dispatchers.IO) {
        if (settings.serverBase.isEmpty()) error(t("Не указан адрес сервера"))
        val batch = lib.batch()
        val req = Request.Builder().url(settings.serverBase + "/sync.php").header("X-Kinoteka", "1")
            .post(batch.json.toRequestBody("application/json".toMediaType())).build()
        http.newCall(req).execute().use { r ->
            if (r.code == 404) error(t("Сначала обновите сайт Кинотеки до версии 1.5.0"))
            if (!r.isSuccessful) error(t("Сервер ответил %s. Проверьте, обновлена ли база в админке", r.code))
            lib.merge(batch, r.body?.string() ?: error(t("Пустой ответ сервера")))
        }
    }

    suspend fun download(url: String, out: File, size: Long, progress: (Int) -> Unit) = withContext(Dispatchers.IO) {
        out.parentFile?.mkdirs()
        http.newCall(Request.Builder().url(url).build()).execute().use { r ->
            if (!r.isSuccessful) error(t("Сервер ответил %s", r.code))
            val input = r.body?.byteStream() ?: error(t("Пустой ответ сервера"))
            out.outputStream().use { o ->
                val buf = ByteArray(1 shl 16); var got = 0L
                while (true) { val n = input.read(buf); if (n < 0) break; o.write(buf, 0, n); got += n; progress((got * 100 / size.coerceAtLeast(1)).toInt().coerceAtMost(100)) }
                if (got != size) error(t("Файл загружен не полностью"))
            }
        }
    }
}
