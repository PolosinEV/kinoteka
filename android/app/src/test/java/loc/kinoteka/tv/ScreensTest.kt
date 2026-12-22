package loc.kinoteka.tv

import android.app.Application
import android.content.Context
import android.content.ContextWrapper
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.Modifier
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import coil.Coil
import coil.ImageLoader
import loc.kinoteka.tv.data.*
import loc.kinoteka.tv.ui.*
import org.junit.Rule
import org.junit.Test
import java.io.File

/** Словари берутся прямо из исходников: в тестах нет assets приложения */
fun testLang(code: String) {
    Lang.load(File("src/main/assets/lang").listFiles()!!.associate { it.nameWithoutExtension to it.readText() }); Lang.set(code)
}

abstract class BaseShots(val tv: Boolean, cfg: DeviceConfig, val lang: String = "ru") {
    @get:Rule
    val paparazzi = Paparazzi(
        deviceConfig = cfg,
        renderingMode = com.android.ide.common.rendering.api.SessionParams.RenderingMode.NORMAL,
        maxPercentDifference = 1.0,
    )

    protected fun vm(): AppViewModel {
        testLang(lang)
        val app = object : Application() {}
        val m = ContextWrapper::class.java.getDeclaredMethod("attachBaseContext", Context::class.java)
        m.isAccessible = true; m.invoke(app, paparazzi.context)
        val posters = File(javaClass.classLoader!!.getResource("posters")!!.toURI()).listFiles()!!.sorted()
        val json = javaClass.classLoader!!.getResource("catalog.json").readText()
        val cat = parseCatalog(json)
        val engine = coil.intercept.Interceptor { chain ->
            val url = chain.request.data.toString()
            val idx = (url.hashCode() and 0x7fffffff) % posters.size
            coil.request.SuccessResult(android.graphics.drawable.BitmapDrawable(paparazzi.context.resources, android.graphics.BitmapFactory.decodeFile(posters[idx].path)), chain.request, coil.decode.DataSource.MEMORY)
        }
        Coil.setImageLoader(ImageLoader.Builder(paparazzi.context).dispatcher(kotlinx.coroutines.Dispatchers.Unconfined).components { add(engine) }.build())
        File(app.filesDir, "library.json").delete()
        return AppViewModel(app, false).also { it.setTestCatalog(cat); testLang(lang) } // модель берёт язык системы
    }

    protected fun shot(content: @Composable () -> Unit) = paparazzi.snapshot {
        KinotekaTheme {
            androidx.compose.foundation.layout.BoxWithConstraints(Modifier.fillMaxSize().kinoBackground()) {
                CompositionLocalProvider(LocalLayout provides LayoutInfo(isTv = tv, compact = maxWidth < androidx.compose.ui.unit.Dp(840f))) { content() }
            }
        }
    }

    @Test fun home() { val v = vm(); shot { App(v) } }
    @Test fun series() { val v = vm(); v.tab = Tab.Series; shot { App(v) } }
    @Test fun collections() { val v = vm(); v.tab = Tab.Collections; shot { App(v) } }
    @Test fun detailMovie() { val v = vm(); v.open(Screen.Detail(v.catalog!!.items.first { it.type == "movie" && it.collections.isNotEmpty() && it.desc.length > 300 }.id)); shot { App(v) } }
    @Test fun detailSeries() { val v = vm(); v.open(Screen.Detail(v.catalog!!.items.first { it.type == "series" && it.seasons.size > 1 }.id)); shot { App(v) } }
    private fun AppViewModel.history() {
        val eps = catalog!!.items.first { it.type == "series" && it.seasons.size > 1 }
        val films = catalog!!.items.filter { it.type == "movie" }
        val e = eps.seasons[0].episodes
        library.put(listOf(Watch(films[0].id, "", 1390, 5700, false, 5), Watch(films[1].id, "", 4100, 5025, false, 3),
            Watch(eps.id, e[0].path, 1, 1, true, 6), Watch(eps.id, e[1].path, 700, 2700, false, 7)))
        library.setFav(films[0].id, true); library.setFav(eps.id, true)
    }
    @Test fun homeContinue() { val v = vm(); v.history(); shot { App(v) } }
    @Test fun favorites() { val v = vm(); v.history(); v.tab = Tab.Fav; shot { App(v) } }
    @Test fun detailMovieResume() { val v = vm(); v.history(); v.open(Screen.Detail(v.catalog!!.items.first { it.type == "movie" }.id)); shot { App(v) } }
    @Test fun detailSeriesResume() { val v = vm(); v.history(); v.open(Screen.Detail(v.catalog!!.items.first { it.type == "series" && it.seasons.size > 1 }.id)); shot { App(v) } }
    @Test fun nextUp() { val v = vm(); val i = v.catalog!!.items.first { it.type == "series" }; v.nextUp = nextInSeason(i, i.seasons[0].episodes[0].path); shot { App(v) } }
    @Test fun update() { val v = vm(); v.setTestUpdate(AppInfo("1.6.0", "", 14_000_000), true); shot { App(v) } }
    @Test fun downloads() {
        val v = vm(); val i = v.catalog!!.items.first { it.type == "series" }
        val e = i.seasons[0].episodes
        fun d(n: Int, st: DState, got: Long, err: String = "") = Download(i.id, e[n].path, i.title, "${i.seasons[0].name}, ${e[n].title}", 2_000_000_000, got, st, err)
        Downloads.list = listOf(d(0, DState.Done, 2_000_000_000), d(1, DState.Run, 900_000_000), d(2, DState.Wait, 0), d(3, DState.Error, 100_000_000, "NAS не принял логин или пароль"))
        v.open(Screen.Downloads); try { shot { App(v) } } finally { Downloads.list = emptyList() }
    }
    @Test fun search() { val v = vm(); v.query = "звезда"; v.open(Screen.Search); shot { App(v) } }
    @Test fun firstRun() { val v = vm(); v.setTestCatalog(null); shot { App(v) } }
    @Test fun settings() { val v = vm(); v.open(Screen.Settings); shot { App(v) } }
}

val TV = DeviceConfig(screenWidth = 1920, screenHeight = 1080, xdpi = 320, ydpi = 320, density = com.android.resources.Density.XHIGH, orientation = com.android.resources.ScreenOrientation.LANDSCAPE, uiMode = com.android.resources.UiMode.TELEVISION)

class ScreensTest : BaseShots(true, TV)

class PhoneTest : BaseShots(false, DeviceConfig.PIXEL_5)

class TabletTest : BaseShots(false, DeviceConfig.PIXEL_C)

class EnglishTvTest : BaseShots(true, TV, "en")

class EnglishPhoneTest : BaseShots(false, DeviceConfig.PIXEL_5, "en")
