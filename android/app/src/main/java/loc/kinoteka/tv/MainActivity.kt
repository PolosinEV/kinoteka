package loc.kinoteka.tv

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.foundation.layout.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.unit.dp
import androidx.compose.foundation.background
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import androidx.tv.material3.Text
import kotlinx.coroutines.delay
import loc.kinoteka.tv.data.Lang
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.data.fmtSize
import loc.kinoteka.tv.ui.*

class MainActivity : ComponentActivity() {
    private val vm: AppViewModel by viewModels()
    private val player = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { vm.onPlayerResult(it.resultCode == RESULT_OK, it.data) }
    private val notifications = registerForActivityResult(ActivityResultContracts.RequestPermission()) {}

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Lang.init(this) // язык системы мог смениться
        vm.launcher = { player.launch(it) }
        vm.askNotifications = {
            if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED)
                runCatching { notifications.launch(Manifest.permission.POST_NOTIFICATIONS) }
        }
        setContent {
            KinotekaTheme {
                BoxWithConstraints(Modifier.fillMaxSize().kinoBackground().safeDrawingPadding()) {
                    val info = LayoutInfo(isTv = vm.isTv, compact = maxWidth < 840.dp)
                    CompositionLocalProvider(LocalLayout provides info) { App(vm) }
                }
            }
        }
    }

    /** Историю с других устройств берём каждый раз, когда приложение открыли */
    override fun onStart() { super.onStart(); vm.sync() }

    override fun onDestroy() { vm.launcher = null; vm.askNotifications = {}; super.onDestroy() }
}

@Composable
fun App(vm: AppViewModel) {
    val ctx = LocalContext.current
    BackHandler(enabled = vm.stack.size > 1) { vm.back() }

    val cat = vm.catalog
    when {
        cat == null && vm.loading -> CenterMessage(t("Загружаю каталог…"), t("Подключаюсь к %s", vm.settings.serverBase))
        cat == null && vm.settings.serverBase.isEmpty() -> CenterMessage(
            t("Добро пожаловать в Кинотеку"),
            t("Укажите в настройках адрес сайта Кинотеки и адрес NAS."),
        ) {
            Pill(t("Настройки"), primary = true) { vm.open(Screen.Settings) }
        }
        cat == null -> CenterMessage(
            t("Нет связи с сервером"),
            listOf(t("Не удалось загрузить каталог с %s", vm.settings.serverBase), vm.error ?: "", t("Проверьте адрес сервера в настройках.")).joinToString("\n"),
        ) {
            Pill(t("Повторить"), primary = true) { vm.reload() }
            Pill(t("Настройки")) { vm.open(Screen.Settings) }
        }
        else -> when (val s = vm.screen) {
            Screen.Home -> HomeScreen(vm, cat)
            Screen.Search -> SearchScreen(vm, cat)
            Screen.Settings -> SettingsScreen(vm)
            Screen.Downloads -> DownloadsScreen(vm)
            is Screen.Detail -> vm.item(s.id)?.let { DetailScreen(vm, cat, it) } ?: run { LaunchedEffect(s) { vm.back() } }
            is Screen.Collection -> CollectionScreen(vm, cat, s.name)
        }
    }
    // экран настроек должен открываться и без каталога
    if (cat == null && vm.screen == Screen.Settings) SettingsScreen(vm)

    vm.nextUp?.let { n ->
        val owner = LocalLifecycleOwner.current
        var left by remember(n) { mutableIntStateOf(5) }
        LaunchedEffect(n) {
            owner.lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
                while (left > 0) { delay(1000); left-- }
                if (vm.nextUp == n) vm.play(n.item, n.episode, n.season)
            }
        }
        KDialog(t("Следующая серия через %s", left), "${n.item.title} — ${n.item.seasons[n.season].name}, ${n.episode.title}", onDismiss = { vm.nextUp = null }) {
            Pill(t("Смотреть"), primary = true) { vm.play(n.item, n.episode, n.season) }
            Pill(t("Остановить")) { vm.nextUp = null }
        }
    }
    vm.update?.takeIf { vm.askUpdate }?.let { u ->
        KDialog(t("Есть обновление"), t("Кинотека %s, %s. Загрузится с вашего сервера. Если Android спросит, разрешите установку из этого приложения.", u.version, fmtSize(u.size)), onDismiss = { vm.askUpdate = false }) {
            Pill(t("Обновить"), primary = true) { vm.installUpdate(ctx) }
            Pill(t("Позже")) { vm.askUpdate = false }
        }
    }
    vm.updating?.let { p -> KDialog(t("Загрузка обновления"), "$p%", onDismiss = {}) {} }
    vm.message?.let { (title, text) ->
        KDialog(title, text, onDismiss = { vm.message = null }) {
            Pill(t("Понятно"), primary = true) { vm.message = null }
        }
    }
    vm.askInstall?.let { (name, pkg) ->
        KDialog(
            t("Нужен %s", name),
            t("Для просмотра фильмов с NAS установите бесплатный плеер %s из Google Play или выберите другой плеер в настройках.", name),
            onDismiss = { vm.askInstall = null },
        ) {
            Pill(t("Открыть Google Play"), primary = true) { vm.askInstall = null; Player.openInStore(ctx, pkg) }
            Pill(t("Отмена")) { vm.askInstall = null }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun KDialog(title: String, text: String, onDismiss: () -> Unit, buttons: @Composable () -> Unit) {
    Dialog(onDismissRequest = onDismiss) {
        val fr = remember { FocusRequester() }
        Column(
            Modifier.widthIn(max = 520.dp).padding(horizontal = 8.dp).clip(RoundedCornerShape(16.dp)).background(K.surface).padding(28.dp),
        ) {
            Stripes()
            Spacer(Modifier.height(14.dp))
            Text(title, style = T.h2)
            Spacer(Modifier.height(10.dp))
            Text(text, style = T.body.copy(color = K.muted))
            Spacer(Modifier.height(22.dp))
            FlowRow(Modifier.focusRequester(fr), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) { buttons() }
        }
        val tv = LocalLayout.current.isTv
        LaunchedEffect(Unit) { if (tv) runCatching { fr.requestFocus() } }
    }
}
