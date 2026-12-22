package loc.kinoteka.tv.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.tv.material3.*
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.*
import loc.kinoteka.tv.data.fmtSize

/** Скачанное и очередь скачивания */
@Composable
fun DownloadsScreen(vm: AppViewModel) {
    val ctx = LocalContext.current
    val list = Downloads.list
    var ask by remember { mutableStateOf<Download?>(null) }
    LazyColumn(
        contentPadding = PaddingValues(start = padH, end = padH, top = if (LocalLayout.current.compact) 16.dp else 28.dp, bottom = 48.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxSize(),
    ) {
        item { Text(t("Скачанное"), style = T.display.copy(fontSize = if (LocalLayout.current.compact) 22.sp else 26.sp)) }
        item {
            Text(
                if (list.isEmpty()) t("Здесь появятся фильмы и серии для просмотра без сети. Кнопка скачивания есть в карточке.")
                else t("Занято %s, свободно %s", fmtSize(list.sumOf { it.got }).ifEmpty { t("%s МБ", 0) }, fmtSize(Downloads.free).ifEmpty { t("%s МБ", 0) }),
                style = T.body.copy(color = K.muted),
            )
        }
        if (list.isEmpty()) item { Pill(t("Назад"), primary = true) { vm.back() } }
        items(list, key = { it.path }) { d ->
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                KSurface(
                    onClick = {
                        val item = vm.item(d.itemId)
                        when {
                            d.state != DState.Done -> {}
                            item == null -> vm.message = t("Карточка не найдена") to t("Этого фильма больше нет в каталоге.")
                            else -> item.allEpisodes.firstOrNull { it.second.path == d.path }.let { vm.play(item, it?.second, it?.first ?: 0) }
                        }
                    },
                    modifier = Modifier.weight(1f), color = K.surface.copy(alpha = .7f), focusedScale = 1.01f,
                ) {
                    Column(Modifier.padding(horizontal = 16.dp, vertical = 10.dp)) {
                        Text(d.title, style = T.body.copy(fontSize = 15.sp, color = LocalContentColor.current), maxLines = 1, overflow = TextOverflow.Ellipsis)
                        val state = when (d.state) {
                            DState.Wait -> t("В очереди")
                            DState.Run -> t("%s% из %s", d.percent, fmtSize(d.size))
                            DState.Stop -> t("Остановлено, %s%", d.percent)
                            DState.Error -> d.error
                            DState.Done -> fmtSize(d.size)
                        }
                        // подпись из каталога: она всегда на текущем языке
                        val sub = vm.item(d.itemId)?.let { i -> i.allEpisodes.firstOrNull { it.second.path == d.path }?.let { (s, e) -> "${i.seasons[s].name}, ${e.title}" } } ?: d.sub
                        Text(listOf(sub, state).filter { it.isNotEmpty() }.joinToString("  ·  "), maxLines = 2, overflow = TextOverflow.Ellipsis,
                            style = T.small.copy(color = if (d.state == DState.Error) K.r1 else LocalContentColor.current.copy(alpha = .65f)))
                        if (d.state == DState.Run || d.state == DState.Stop) { Spacer(Modifier.height(7.dp)); Bar(d.percent / 100f) }
                    }
                }
                when (d.state) {
                    DState.Wait, DState.Run -> IconPill(Ico.Pause) { Downloads.stop(d.path) }
                    DState.Stop, DState.Error -> IconPill(Ico.Download) { Downloads.resume(ctx, d.path) }
                    DState.Done -> {}
                }
                IconPill(Ico.Close) { ask = d }
            }
        }
    }
    ask?.let { d ->
        KDialog(t("Удалить с устройства?"), "${d.title} ${d.sub}".trim() + "\n" + t("На NAS файл останется."), onDismiss = { ask = null }) {
            Pill(t("Удалить"), primary = true) { Downloads.remove(d.path); ask = null }
            Pill(t("Отмена")) { ask = null }
        }
    }
}

/** Полоска прогресса */
@Composable
fun Bar(part: Float, modifier: Modifier = Modifier) {
    Box(modifier.fillMaxWidth().height(4.dp).clip(RoundedCornerShape(2.dp)).background(K.line)) {
        Box(Modifier.fillMaxWidth(part.coerceIn(0f, 1f)).fillMaxHeight().background(K.accent))
    }
}
