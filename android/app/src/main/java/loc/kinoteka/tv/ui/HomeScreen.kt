package loc.kinoteka.tv.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.GridItemSpan
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.lazy.grid.rememberLazyGridState
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.tv.material3.*
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.data.tn
import loc.kinoteka.tv.AppViewModel
import loc.kinoteka.tv.Screen
import loc.kinoteka.tv.Sort
import loc.kinoteka.tv.Tab
import loc.kinoteka.tv.data.Catalog
import loc.kinoteka.tv.data.Item
import loc.kinoteka.tv.data.Resume
import loc.kinoteka.tv.data.fmtRating
import loc.kinoteka.tv.data.fmtRuntime
import loc.kinoteka.tv.data.fmtTime


fun filterItems(items: List<Item>, tab: Tab, genre: String?, sort: Sort, favs: Set<String> = emptySet()): List<Item> {
    val list = items.filter {
        when (tab) {
            Tab.Fav -> it.id in favs
            Tab.Movies -> it.type == "movie"
            Tab.Series -> it.type == "series"
            Tab.Mini -> it.type == "mini"
            else -> true
        } && (genre == null || genre in it.mainGenres)
    }
    return when (sort) {
        Sort.Title -> list.sortedBy { it.title.lowercase().replace('ё', 'е') }
        Sort.Year -> list.sortedWith(compareByDescending<Item> { it.year ?: 0 }.thenBy { it.title })
        Sort.Kp -> list.sortedWith(compareByDescending<Item> { it.kp ?: 0.0 }.thenBy { it.title })
        Sort.Imdb -> list.sortedWith(compareByDescending<Item> { it.imdb ?: 0.0 }.thenBy { it.title })
        Sort.Added -> list.sortedWith(compareByDescending<Item> { it.added }.thenBy { it.title })
    }
}

@Composable
fun TopBar(vm: AppViewModel, showTabs: Boolean = true) {
    val compact = LocalLayout.current.compact
    val tabs: @Composable () -> Unit = {
        Tab.entries.forEach { t ->
            Pill(if (t == Tab.Mini && !compact) t("Мини") else t.title, selected = vm.tab == t && vm.screen == Screen.Home) {
                vm.tab = t; vm.genre = null; vm.restoreFocus = null
                while (vm.stack.size > 1) vm.back()
            }
        }
    }
    Column(Modifier.fillMaxWidth().padding(start = padH, end = padH, top = if (compact) 12.dp else 20.dp, bottom = 6.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Brand()
            if (showTabs && !compact) {
                Spacer(Modifier.width(14.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) { tabs() }
            }
            Spacer(Modifier.weight(1f))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                IconPill(Ico.Search) { vm.open(Screen.Search) }
                IconPill(Ico.Dice) { vm.random()?.let { vm.open(Screen.Detail(it.id)) } }
                IconPill(Ico.Download) { if (vm.screen != Screen.Downloads) vm.open(Screen.Downloads) }
                IconPill(Ico.Settings) { vm.open(Screen.Settings) }
            }
        }
        if (showTabs && compact) {
            Spacer(Modifier.height(10.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(4.dp)) { tabs() }
        }
    }
}

/** Панель с информацией о карточке под фокусом */
@Composable
fun InfoPanel(item: Item?, base: String, count: Int, subtitle: String) {
    if (!LocalLayout.current.isTv || LocalLayout.current.compact) {
        // на сенсорных экранах фокуса нет — только заголовок раздела
        Row(Modifier.fillMaxWidth().padding(horizontal = padH, vertical = 10.dp), verticalAlignment = Alignment.Bottom) {
            Text(subtitle, style = T.display.copy(fontSize = if (LocalLayout.current.compact) 22.sp else 26.sp), maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
            Spacer(Modifier.width(12.dp))
            Text("$count", style = T.body.copy(color = K.muted))
        }
        return
    }
    Box(Modifier.fillMaxWidth().height(118.dp).padding(horizontal = padH)) {
        if (item == null) {
            Column(Modifier.align(Alignment.CenterStart)) {
                Text(subtitle, style = T.display.copy(fontSize = 26.sp))
                Spacer(Modifier.height(8.dp))
                Text(t("%s в каталоге", count), style = T.body.copy(color = K.muted))
            }
        } else {
            Row(Modifier.fillMaxSize(), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(item.title, style = T.display.copy(fontSize = 24.sp, lineHeight = 30.sp), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Spacer(Modifier.height(4.dp))
                    val meta = listOfNotNull(
                        item.year?.toString(), item.typeName,
                        fmtRuntime(item.runtime).ifEmpty { null },
                        if (item.type != "movie" && item.eps > 0) "${item.eps} ${tn(item.eps, "сер.|сер.|сер.")}" else null,
                        item.kp?.let { "${t("Кинопоиск")} ${fmtRating(it)}" }, item.imdb?.let { "IMDb ${fmtRating(it)}" },
                        item.countries.take(2).joinToString(", ").ifEmpty { null },
                        item.mainGenres.take(3).joinToString(", ") { t(it) }.lowercase().ifEmpty { null },
                    ).joinToString("  ·  ")
                    Text(meta, style = T.small.copy(color = K.r3, fontSize = 13.sp), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Spacer(Modifier.height(6.dp))
                    Text(item.desc, style = T.body.copy(color = K.muted, fontSize = 13.sp, lineHeight = 19.sp), maxLines = 3, overflow = TextOverflow.Ellipsis)
                }
            }
        }
    }
}

@Composable
fun HomeScreen(vm: AppViewModel, cat: Catalog) {
    val base = vm.settings.serverBase
    if (vm.tab == Tab.Collections) { CollectionsGrid(vm, cat); return }

    val favs = vm.library.favs
    val watches = vm.library.watches
    val resume = remember(cat, watches) { vm.library.continueList(cat.items) }
    val items = remember(cat, vm.tab, vm.genre, vm.sort, favs) { filterItems(cat.items, vm.tab, vm.genre, vm.sort, favs) }
    val genres = remember(cat, vm.tab, favs) {
        filterItems(cat.items, vm.tab, null, Sort.Title, favs).flatMap { it.mainGenres }
            .groupingBy { it }.eachCount().entries.sortedByDescending { it.value }.map { it.key }
    }
    // сортировка по рейтингу нужна, когда рейтинги есть
    val sorts = remember(cat) { Sort.entries.filter { s -> when (s) { Sort.Kp -> cat.items.any { it.kp != null }; Sort.Imdb -> cat.items.any { it.imdb != null }; else -> true } } }
    var focused by remember { mutableStateOf<Item?>(null) }
    val gridState = vm.homeGrid
    LaunchedEffect(vm.tab, vm.genre, vm.sort) { if (vm.restoreFocus == null) gridState.scrollToItem(0) }

    Column(Modifier.fillMaxSize()) {
        TopBar(vm)
        InfoPanel(focused, base, items.size, if (vm.tab == Tab.All) t("Фильмы и сериалы") else vm.tab.title)
        LazyRow(
            contentPadding = PaddingValues(horizontal = padH, vertical = 6.dp),
            horizontalArrangement = Arrangement.spacedBy(6.dp),
        ) {
            item { Pill(t("Сортировка: %s", vm.sort.title), selected = true) { vm.sort = sorts[(sorts.indexOf(vm.sort) + 1) % sorts.size] } }
            item { Pill(t("Все жанры"), selected = vm.genre == null) { vm.genre = null } }
            items(genres) { g -> Pill(t(g), selected = vm.genre == g) { vm.genre = if (vm.genre == g) null else g } }
        }
        if (vm.fromCache && !vm.loading) {
            Text(t("Сервер недоступен — показан сохранённый каталог"), style = T.small.copy(color = K.r1), modifier = Modifier.padding(horizontal = padH))
        }
        if (vm.tab == Tab.Fav && favs.isEmpty()) {
            Text(t("Добавляйте сюда фильмы кнопкой «В избранное» в карточке. Список общий с сайтом и другими устройствами."), style = T.body.copy(color = K.muted), modifier = Modifier.padding(horizontal = padH, vertical = 14.dp))
        }
        val head: (@Composable () -> Unit)? = if (vm.tab == Tab.All && vm.genre == null && resume.isNotEmpty()) ({ ContinueRow(vm, resume) { focused = it } }) else null
        PosterGrid(vm, items, base, gridState, head) { focused = it }
    }
}

/** «Продолжить просмотр»: нажатие сразу запускает плеер с прежнего места */
@Composable
fun ContinueRow(vm: AppViewModel, list: List<Resume>, onFocus: (Item) -> Unit) {
    val first = remember { FocusRequester() }
    val side = rowSide
    Column {
        Text(t("Продолжить просмотр"), style = T.h3)
        LazyRow(Modifier.widerBy(side), horizontalArrangement = Arrangement.spacedBy(12.dp), contentPadding = PaddingValues(side, 10.dp)) {
            itemsIndexed(list, key = { _, r -> r.item.id }) { i, r ->
                KSurface(
                    onClick = { vm.resume(r) },
                    modifier = Modifier.width(256.dp).then(if (i == 0) Modifier.focusRequester(first) else Modifier),
                    color = K.surface, focusedColor = K.surface2, focusedContentColor = K.text,
                    border = BorderStroke(1.dp, K.line), focusedBorder = BorderStroke(3.dp, K.focus), focusedScale = 1.04f,
                    onFocus = { if (it) onFocus(r.item) },
                ) {
                    Row(Modifier.padding(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        PosterImage(r.item, vm.settings.serverBase, Modifier.width(48.dp).height(72.dp).clip(RoundedCornerShape(6.dp)))
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(r.item.title, style = T.label, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            Spacer(Modifier.height(3.dp))
                            Text(
                                listOfNotNull(
                                    r.episode?.let { "${r.item.seasons[r.season].name}, ${it.title}" },
                                    if (r.pos > 1) t("с %s", fmtTime(r.pos)) else if (r.episode == null) t("с начала") else null,
                                ).joinToString(" · "),
                                style = T.small, maxLines = 2, overflow = TextOverflow.Ellipsis,
                            )
                            if (r.pos > 1 && r.dur > 0) { Spacer(Modifier.height(7.dp)); Bar(r.pos.toFloat() / r.dur) }
                        }
                    }
                }
            }
        }
    }
    LaunchedEffect(Unit) { if (vm.isTv && !vm.initialFocusDone) { vm.initialFocusDone = true; runCatching { first.requestFocus() } } }
}

@Composable
fun PosterGrid(
    vm: AppViewModel,
    items: List<Item>,
    base: String,
    state: androidx.compose.foundation.lazy.grid.LazyGridState = rememberLazyGridState(),
    head: (@Composable () -> Unit)? = null,
    onFocus: (Item) -> Unit = {},
) {
    WithHead(14.dp) { h -> LazyVerticalGrid(
        columns = GridCells.Adaptive(if (LocalLayout.current.compact) 100.dp else 104.dp),
        state = state,
        contentPadding = PaddingValues(start = padH, end = padH, top = 14.dp, bottom = 40.dp),
        horizontalArrangement = Arrangement.spacedBy(if (LocalLayout.current.compact) 12.dp else 18.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
        modifier = Modifier.fillMaxSize(),
    ) {
        if (head != null) item(key = "head", span = { GridItemSpan(maxLineSpan) }) { h.Head(head) }
        items(items.size, key = { items[it].id }) { index ->
            val item = items[index]
            val fr = remember { FocusRequester() }
            PosterCard(item, base, null, focusRequester = fr, sort = vm.sort, onFocus = onFocus) {
                vm.restoreFocus = item.id
                vm.open(Screen.Detail(item.id))
            }
            LaunchedEffect(vm.restoreFocus) {
                if (vm.restoreFocus == item.id && vm.screen !is Screen.Detail && vm.isTv) {
                    runCatching { fr.requestFocus() }; vm.restoreFocus = null
                } else if (index == 0 && head == null && !vm.initialFocusDone && vm.isTv) {
                    vm.initialFocusDone = true; runCatching { fr.requestFocus() }
                }
            }
        }
    } }
}

data class CollectionInfo(val name: String, val items: List<Item>)

/** Коллекции как на сайте: по коллекциям карточки и по полю «Студия» */
fun collectionsOf(cat: Catalog): List<CollectionInfo> {
    val map = LinkedHashMap<String, MutableList<Item>>()
    for (it in cat.items) {
        for (c in it.groups) {
            map.getOrPut(c) { mutableListOf() }.add(it)
        }
    }
    return map.map { (k, v) -> CollectionInfo(k, v.sortedBy { it.year ?: 0 }) }
        .sortedWith(compareByDescending<CollectionInfo> { it.items.size }.thenBy { it.name.lowercase() })
}

fun collectionItems(cat: Catalog, name: String) =
    cat.items.filter { name in it.groups }.sortedBy { it.year ?: 0 }

@Composable
fun CollectionsGrid(vm: AppViewModel, cat: Catalog) {
    val base = vm.settings.serverBase
    val cols = remember(cat) { collectionsOf(cat) }
    Column(Modifier.fillMaxSize()) {
        TopBar(vm)
        Column(Modifier.padding(horizontal = padH, vertical = 14.dp)) {
            Text(t("Коллекции"), style = T.display.copy(fontSize = if (LocalLayout.current.compact) 22.sp else 26.sp))
            Spacer(Modifier.height(6.dp))
            Text("${cols.size} ${tn(cols.size, "коллекция|коллекции|коллекций")} — ${t("франшизы, циклы и студии")}", style = T.body.copy(color = K.muted))
        }
        LazyVerticalGrid(
            columns = GridCells.Adaptive(270.dp),
            contentPadding = PaddingValues(start = padH, end = padH, top = 8.dp, bottom = 40.dp),
            horizontalArrangement = Arrangement.spacedBy(20.dp),
            verticalArrangement = Arrangement.spacedBy(20.dp),
        ) {
            items(cols, key = { it.name }) { c ->
                KSurface(
                    onClick = { vm.open(Screen.Collection(c.name)) },
                    shape = RoundedCornerShape(14.dp),
                    color = K.surface, focusedColor = K.surface2,
                    contentColor = K.text, focusedContentColor = K.text,
                    border = BorderStroke(1.dp, K.line),
                    focusedBorder = BorderStroke(3.dp, K.focus),
                    focusedScale = 1.05f,
                ) {
                    Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.width(100.dp).height(96.dp)) {
                            c.items.take(3).reversed().forEachIndexed { i, it ->
                                val idx = minOf(c.items.size, 3) - 1 - i
                                PosterImage(it, base, Modifier.padding(start = (idx * 18).dp).width(64.dp).height(96.dp).clip(RoundedCornerShape(7.dp)))
                            }
                        }
                        Spacer(Modifier.width(12.dp))
                        Column {
                            Text(c.name, style = T.h3.copy(fontSize = 14.sp, lineHeight = 19.sp), maxLines = 2, overflow = TextOverflow.Ellipsis)
                            Spacer(Modifier.height(4.dp))
                            val years = c.items.mapNotNull { it.year }
                            Text(
                                "${c.items.size} ${tn(c.items.size, "шт.|шт.|шт.")}" + if (years.isNotEmpty()) "  ·  ${years.min()}–${years.max()}" else "",
                                style = T.small,
                            )
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun CollectionScreen(vm: AppViewModel, cat: Catalog, name: String) {
    val items = remember(cat, name) { collectionItems(cat, name) }
    var focused by remember { mutableStateOf<Item?>(null) }
    Column(Modifier.fillMaxSize()) {
        TopBar(vm)
        InfoPanel(focused, vm.settings.serverBase, items.size, name)
        PosterGrid(vm, items, vm.settings.serverBase) { focused = it }
    }
}
