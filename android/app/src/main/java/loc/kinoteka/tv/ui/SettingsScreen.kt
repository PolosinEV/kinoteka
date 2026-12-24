package loc.kinoteka.tv.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.tv.material3.Text
import loc.kinoteka.tv.data.Lang
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.AppViewModel
import loc.kinoteka.tv.BuildConfig
import loc.kinoteka.tv.Player
import loc.kinoteka.tv.data.Settings

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun SettingsScreen(vm: AppViewModel) {
    val ctx = LocalContext.current
    val compact = LocalLayout.current.compact
    val s0 = vm.settings
    var server by remember { mutableStateOf(s0.server) }
    var nas by remember { mutableStateOf(s0.nasHost) }
    var user by remember { mutableStateOf(s0.smbUser) }
    var pass by remember { mutableStateOf(s0.smbPass) }
    var domain by remember { mutableStateOf(s0.smbDomain) }
    var player by remember { mutableStateOf(s0.player) }
    var series by remember { mutableStateOf(s0.series) }
    var checked by remember { mutableStateOf("") }
    val fr = remember { FocusRequester() }
    val vlc = remember { Player.isVlcInstalled(ctx) }
    val mx = remember { Player.mxPackage(ctx) != null }
    val draft = Settings(server, nas, user, pass, domain, player, series, s0.lang)
    val sample = vm.catalog?.items?.firstOrNull { it.file.isNotBlank() }?.file ?: "\\\\NAS\\Movies\\Movies\\${t("Фильм")}.mkv"

    val serverBlock: @Composable ColumnScope.() -> Unit = {
        Text(t("Сервер каталога"), style = T.h3)
        TvField(server, { server = it }, t("Адрес сайта Кинотеки"), placeholder = "http://192.168.1.10", focusRequester = fr, keyboardType = KeyboardType.Uri)
        Text(if (draft.serverBase.isEmpty()) t("Адрес, по которому Кинотека открывается в браузере") else t("Каталог берётся из %s", draft.serverBase + "/catalog_json.php"), style = T.small)
        Spacer(Modifier.height(6.dp))
        Text(t("Плеер"), style = T.h3)
        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Pill("VLC", selected = player == Player.P_VLC) { player = Player.P_VLC }
            Pill("MX Player", selected = player == Player.P_MX) { player = Player.P_MX }
            Pill(t("Спрашивать"), selected = player == Player.P_ASK) { player = Player.P_ASK }
        }
        Text(
            when (player) {
                Player.P_MX -> if (mx) t("MX Player установлен") else t("MX Player не найден — установите его из Google Play")
                Player.P_ASK -> t("При запуске Android покажет список установленных плееров")
                else -> if (vlc) t("VLC установлен") else t("VLC не найден — установите его из Google Play")
            },
            style = T.body.copy(color = if ((player == Player.P_VLC && !vlc) || (player == Player.P_MX && !mx)) K.r1 else K.r3),
        )
        if (player == Player.P_VLC && !vlc) Pill(t("Установить VLC")) { Player.openInStore(ctx, Player.VLC) }
        if (player == Player.P_MX && !mx) Pill(t("Установить MX Player")) { Player.openInStore(ctx, Player.MX_FREE) }
        Spacer(Modifier.height(6.dp))
        Text(t("Серии"), style = T.h3)
        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Pill(t("Одна серия"), selected = series == "one") { series = "one" }
            Pill(t("Подряд до конца сезона"), selected = series == "season") { series = "season" }
        }
        Text(
            when {
                series == "one" -> t("После серии плеер закроется")
                player == Player.P_ASK -> t("Работает в плеерах, которые сообщают об окончании серии: VLC и MX Player")
                else -> t("Следующая серия начнётся через 5 секунд, запуск можно остановить")
            },
            style = T.small,
        )
    }
    val nasBlock: @Composable ColumnScope.() -> Unit = {
        Text(t("Доступ к NAS по SMB"), style = T.h3)
        TvField(nas, { nas = it }, t("Адрес NAS (лучше IP)"), placeholder = "192.168.1.20", keyboardType = KeyboardType.Uri)
        TvField(user, { user = it }, t("Пользователь"), placeholder = t("пусто — гостевой доступ"))
        TvField(pass, { pass = it }, t("Пароль"), password = true)
        TvField(domain, { domain = it }, t("Домен (обычно пусто)"))
    }

    Box(Modifier.fillMaxSize().kinoBackground()) {
        LazyColumn(contentPadding = PaddingValues(horizontal = padH, vertical = if (compact) 16.dp else 24.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            item { Brand() }
            item { Text(t("Настройки"), style = T.display.copy(fontSize = if (compact) 22.sp else 26.sp)) }
            item {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text(t("Язык"), style = T.h3)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Pill(t("Как в системе"), selected = s0.lang.isEmpty()) { vm.setLang("") }
                        Lang.all.forEach { (code, name) -> Pill(name, selected = s0.lang == code) { vm.setLang(code) } }
                    }
                }
            }
            item {
                if (compact) {
                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) { serverBlock(); Spacer(Modifier.height(6.dp)); nasBlock() }
                } else {
                    Row(horizontalArrangement = Arrangement.spacedBy(24.dp)) {
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp), content = serverBlock)
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp), content = nasBlock)
                    }
                }
            }
            item {
                Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(K.surface).padding(14.dp)) {
                    Text(t("Пример ссылки для плеера"), style = T.small)
                    Text(Player.displayUri(sample, draft), style = T.body.copy(fontSize = 13.sp), maxLines = 3)
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Pill(t("Сохранить"), primary = true) { vm.saveSettings(draft); vm.back() }
                    Pill(t("Отмена")) { vm.back() }
                }
            }
            item {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    val u = vm.update
                    if (u != null) Pill(vm.updating?.let { t("Загрузка обновления: %s%", it) } ?: t("Обновить до версии %s", u.version), primary = true) { vm.installUpdate(ctx) }
                    else Pill(t("Проверить обновление")) {
                        checked = t("Проверяю…")
                        vm.sync { err -> checked = err ?: if (vm.update == null) t("Установлена последняя версия") else "" }
                    }
                    if (checked.isNotEmpty()) Text(checked, style = T.small)
                }
            }
            item { Text(t("Кинотека для Android TV и телефонов · версия %s", BuildConfig.VERSION_NAME), style = T.small.copy(color = K.faint)) }
            vm.catalog?.credits?.takeIf { it.isNotBlank() }?.let { item { Text(it, style = T.small.copy(color = K.faint)) } }
        }
    }
    LaunchedEffect(Unit) { if (vm.isTv) runCatching { fr.requestFocus() } }
}
