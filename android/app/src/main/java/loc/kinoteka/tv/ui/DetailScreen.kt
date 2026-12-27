package loc.kinoteka.tv.ui

import android.os.Build
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.blur
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.tv.material3.*
import coil.compose.AsyncImage
import loc.kinoteka.tv.*
import loc.kinoteka.tv.data.*

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun DetailScreen(vm: AppViewModel, cat: Catalog, item: Item) {
    val base = vm.settings.serverBase
    val playFr = remember(item.id) { FocusRequester() }
    var seasonIdx by remember(item.id) { mutableIntStateOf(0) }
    var showDesc by remember(item.id) { mutableStateOf(false) }
    val watches = vm.library.watches
    // что смотреть дальше: недосмотренное или следующая серия
    val resume = remember(item, watches) { vm.library.resumeOf(item) }
    val touched = remember(item, watches) { watches.values.any { it.id == item.id && it.active } }
    val next: Pair<Int, Episode>? = resume?.episode?.let { resume.season to it } ?: item.allEpisodes.firstOrNull()
    // открыть сезон, где остановились; после серии подряд — вслед за ней
    LaunchedEffect(item.id, resume?.season) { resume?.let { seasonIdx = it.season } }

    Box(Modifier.fillMaxSize()) {
        // размытый постер на фоне
        if (item.poster.isNotBlank()) {
            AsyncImage(
                model = "$base/${item.poster}", contentDescription = null, contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize().alpha(if (Build.VERSION.SDK_INT >= 31) .35f else .12f).blur(48.dp),
            )
        }
        Box(Modifier.fillMaxSize().background(Brush.horizontalGradient(listOf(K.bg, K.bg.copy(alpha = .86f), K.bg.copy(alpha = .55f)))))
        Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color.Transparent, K.bg), startY = 500f)))

        val padTop = if (LocalLayout.current.compact) 16.dp else 28.dp
        val side = rowSide
        WithHead(padTop) { h -> LazyColumn(
            contentPadding = PaddingValues(start = padH, end = padH, top = padTop, bottom = 48.dp),
            verticalArrangement = Arrangement.spacedBy(18.dp),
            modifier = Modifier.fillMaxSize(),
        ) {
            item { h.Head {
                val compact = LocalLayout.current.compact
                val tags: @Composable () -> Unit = {
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Tag(item.typeName.uppercase(), K.r3, K.ink)
                        item.year?.let { Tag(it.toString()) }
                        fmtRuntime(item.runtime).takeIf { it.isNotEmpty() }?.let { Tag(it) }
                        if (item.type != "movie" && item.eps > 0) Tag("${item.seasons.size} ${tn(item.seasons.size, "сез.|сез.|сез.")} · ${item.eps} ${tn(item.eps, "сер.|сер.|сер.")}")
                        item.kp?.let { Tag("${t("Кинопоиск")} ${fmtRating(it)}") }
                        item.imdb?.let { Tag("IMDb ${fmtRating(it)}") }
                        fmtSize(item.size).takeIf { it.isNotEmpty() }?.let { Tag(it) }
                    }
                }
                val titleBlock: @Composable () -> Unit = {
                    Text(item.title, style = if (compact) T.display.copy(fontSize = 22.sp, lineHeight = 28.sp) else T.display, maxLines = 3, overflow = TextOverflow.Ellipsis)
                    if (item.orig.isNotBlank() && item.orig != item.title) {
                        Text(item.orig, style = T.body.copy(color = K.muted, fontSize = 15.sp))
                    }
                    Spacer(Modifier.height(10.dp))
                    Box(Modifier.width(132.dp).height(6.dp).clip(RoundedCornerShape(3.dp)).background(
                        Brush.horizontalGradient(0f to K.r1, .33f to K.r1, .33f to K.r2, .66f to K.r2, .66f to K.r3, 1f to K.r3)))
                }
                val rest: @Composable () -> Unit = {
                    Spacer(Modifier.height(12.dp))
                    // подробные жанры источника не переводятся, на других языках показываем основные
                    val genres = if (Lang.code == "ru") item.genres else item.mainGenres.map { t(it) }.ifEmpty { item.genres }
                    if (genres.isNotEmpty()) {
                        Text(genres.take(6).joinToString("  ·  "), style = T.small.copy(color = K.r3, fontSize = 13.sp), maxLines = 2, overflow = TextOverflow.Ellipsis)
                        Spacer(Modifier.height(8.dp))
                    }
                    Text(
                        item.desc.ifBlank { t("Описание пока не добавлено.") },
                        style = T.body.copy(color = K.text.copy(alpha = .9f)),
                        maxLines = if (compact) 8 else 5, overflow = TextOverflow.Ellipsis,
                    )
                    Spacer(Modifier.height(16.dp))
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        val from = if (resume != null && resume.pos > 1) t("с %s", fmtTime(resume.pos)) else ""
                        if (item.type == "movie") {
                            Pill("▶  " + if (from.isEmpty()) Player.watchLabel(vm.settings.player) else t("Продолжить") + " " + from, primary = true, modifier = Modifier.focusRequester(playFr)) { vm.play(item, null) }
                            if (from.isNotEmpty()) Pill(t("Сначала")) { vm.play(item, null, fromStart = true) }
                        } else if (next != null) {
                            val (si, e) = next
                            val label = "▶  " + if (resume == null) t("Смотреть с 1-й серии") else "${item.seasons[si].name}, ${e.title} $from".trim()
                            Pill(label, primary = true, modifier = Modifier.focusRequester(playFr)) { vm.play(item, e, si) }
                            if (from.isNotEmpty()) Pill(t("Сначала")) { vm.play(item, e, si, fromStart = true) }
                        }
                        val fav = item.id in vm.library.favs
                        Pill(if (fav) t("В избранном") else t("В избранное"), selected = fav) { vm.toggleFav(item.id) }
                        if (item.type == "movie") {
                            val d = Downloads.of(item.movieFile)
                            when (d?.state) {
                                null -> Pill(t("Скачать")) { vm.download(item) }
                                DState.Done -> Pill(t("Скачано"), selected = true) { vm.open(Screen.Downloads) }
                                DState.Run -> Pill(t("Скачивание: %s%", d.percent), selected = true) { vm.open(Screen.Downloads) }
                                DState.Wait -> Pill(t("В очереди"), selected = true) { vm.open(Screen.Downloads) }
                                else -> Pill(t("Скачивание прервано"), selected = true) { vm.open(Screen.Downloads) }
                            }
                        }
                        if (item.type == "movie" && vm.library.watch(item.id, "")?.done != true) Pill(t("Отметить просмотренным")) { vm.markDone(item, null) }
                        if (resume?.episode != null) Pill(t("Серия просмотрена")) { vm.markDone(item, resume.episode) }
                        if (touched) Pill(t("Сбросить просмотр")) { vm.resetWatch(item.id) }
                        if (item.desc.length > 300) Pill(t("Описание полностью")) { showDesc = true }
                        item.groups.forEach { c ->
                            Pill(t("Коллекция «%s»", c)) { vm.open(Screen.Collection(c)) }
                        }
                    }
                }
                if (compact) {
                    Column {
                        Row(verticalAlignment = Alignment.Bottom) {
                            PosterImage(item, base, Modifier.width(120.dp).aspectRatio(2f / 3f).clip(RoundedCornerShape(10.dp)))
                            Spacer(Modifier.width(16.dp))
                            Column(Modifier.weight(1f)) { tags(); Spacer(Modifier.height(10.dp)); titleBlock() }
                        }
                        rest()
                    }
                } else {
                    Row {
                        PosterImage(item, base, Modifier.width(196.dp).aspectRatio(2f / 3f).clip(RoundedCornerShape(12.dp)))
                        Spacer(Modifier.width(32.dp))
                        Column(Modifier.weight(1f)) { tags(); Spacer(Modifier.height(12.dp)); titleBlock(); rest() }
                    }
                }
            } }

            // факты
            if (item.movieFile.isNotEmpty() || item.directors.isNotEmpty() || item.cast.isNotEmpty() || item.countries.isNotEmpty() || item.studio.isNotEmpty() || item.added.isNotEmpty()) item {
                Column(
                    Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(K.surface.copy(alpha = .75f)).padding(18.dp),
                    verticalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    Fact(t("Режиссёр"), item.directors.joinToString(", "))
                    Fact(t("В ролях"), item.cast.take(10).joinToString(", "))
                    Fact(t("Страна"), item.countries.joinToString(", "))
                    Fact(t("Студия"), item.studio)
                    Fact(t("Добавлено"), item.added)
                    Fact(t("Файл"), Player.displayUri(item.movieFile, vm.settings).takeIf { item.type == "movie" } ?: "")
                }
            }

            // сезоны и серии
            if (item.seasons.isNotEmpty()) {
                item {
                    LazyRow(Modifier.widerBy(side), horizontalArrangement = Arrangement.spacedBy(6.dp), contentPadding = PaddingValues(side, 4.dp)) {
                        itemsIndexed(item.seasons) { i, s -> Pill("${s.name} · ${s.episodes.size}", selected = seasonIdx == i) { seasonIdx = i } }
                    }
                }
                val season = item.seasons.getOrNull(seasonIdx)
                if (season != null) {
                    val rest = season.episodes.filter { Downloads.of(it.path) == null }
                    if (rest.isNotEmpty()) item {
                        Pill(t("Скачать сезон") + fmtSize(rest.sumOf { it.size }).let { if (it.isEmpty()) "" else " · $it" }) { vm.download(item, rest, seasonIdx) }
                    }
                    itemsIndexed(season.episodes, key = { _, e -> e.path }) { i, e ->
                        EpisodeRow(i + 1, e, watches["${item.id}\n${e.path}"]?.takeIf { it.active }, e.path == resume?.episode?.path, Downloads.of(e.path),
                            onDownload = { if (Downloads.of(e.path) == null) vm.download(item, listOf(e), seasonIdx) else vm.open(Screen.Downloads) },
                        ) { vm.play(item, e, seasonIdx) }
                    }
                }
            }

            // ещё из коллекции
            val relName = item.groups.firstOrNull() ?: ""
            val more = if (relName.isBlank()) emptyList() else collectionItems(cat, relName).filter { it.id != item.id }
            if (more.isNotEmpty()) {
                item { Text(t("Ещё из коллекции «%s»", relName), style = T.h3) }
                item {
                    LazyRow(Modifier.widerBy(side), horizontalArrangement = Arrangement.spacedBy(18.dp), contentPadding = PaddingValues(side, 8.dp)) {
                        items(more, key = { it.id }) { m ->
                            PosterCard(m, base, 104.dp) { vm.open(Screen.Detail(m.id)) }
                        }
                    }
                }
            }
        } }
    }

    LaunchedEffect(item.id) { if (vm.isTv) runCatching { playFr.requestFocus() } }

    if (showDesc) {
        loc.kinoteka.tv.KDialog(item.title, item.desc, onDismiss = { showDesc = false }) {
            Pill(t("Закрыть"), primary = true) { showDesc = false }
        }
    }
}

@Composable
private fun Fact(name: String, value: String) {
    if (value.isBlank()) return
    Row {
        Text(name, style = T.small.copy(fontSize = 13.sp, color = K.faint), modifier = Modifier.width(if (LocalLayout.current.compact) 92.dp else 110.dp))
        Text(value, style = T.body.copy(fontSize = 13.sp, lineHeight = 18.sp), maxLines = 3, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun EpisodeRow(n: Int, e: Episode, w: Watch?, next: Boolean, d: Download?, onDownload: () -> Unit, onClick: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        KSurface(
            onClick = onClick,
            modifier = Modifier.weight(1f),
            shape = RoundedCornerShape(10.dp),
            color = if (next) K.surface2 else K.surface.copy(alpha = .7f),
            border = if (next) BorderStroke(1.dp, K.accent) else null,
            focusedScale = 1.01f,
        ) {
            val faint = LocalContentColor.current.copy(alpha = .6f)
            Row(Modifier.padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                Text((e.episode ?: n).toString().padStart(2, '0'), style = T.h3.copy(color = faint), modifier = Modifier.width(44.dp))
                Column(Modifier.weight(1f)) {
                    Text(e.title, style = T.body.copy(fontSize = 15.sp, color = LocalContentColor.current.copy(alpha = if (w?.done == true) .6f else 1f), fontWeight = FontWeight(500)), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    if (w != null && !w.done && w.dur > 0) { Spacer(Modifier.height(4.dp)); Bar(w.pos.toFloat() / w.dur) }
                }
                Spacer(Modifier.width(12.dp))
                val state = when { w?.done == true -> t("просмотрено"); w != null && w.pos > 1 -> fmtTime(w.pos); else -> "" }
                Column(horizontalAlignment = Alignment.End) {
                    if (state.isNotEmpty()) Text(state, style = T.small.copy(color = faint))
                    Text(fmtSize(e.size), style = T.small.copy(color = faint))
                }
            }
        }
        if (d?.state == DState.Run) Pill("${d.percent}%", selected = true, onClick = onDownload)
        else IconPill(when (d?.state) { null -> Ico.Download; DState.Done -> Ico.Done; DState.Wait -> Ico.Pause; else -> Ico.Close }, onDownload)
    }
}
