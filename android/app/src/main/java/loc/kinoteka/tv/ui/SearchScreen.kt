package loc.kinoteka.tv.ui

import androidx.compose.foundation.layout.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusDirection
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.tv.material3.Text
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.AppViewModel
import loc.kinoteka.tv.data.Catalog
import loc.kinoteka.tv.data.norm

@Composable
fun SearchScreen(vm: AppViewModel, cat: Catalog) {
    val fr = remember { FocusRequester() }
    val fm = LocalFocusManager.current
    val words = norm(vm.query).split(' ').filter { it.isNotBlank() }
    val results = remember(cat, vm.query) {
        if (words.isEmpty()) emptyList()
        else cat.items.filter { item -> val genres = norm(item.mainGenres.joinToString(" ") { t(it) }); words.all { w -> w in item.searchText || w in genres } }
            .sortedWith(compareBy({ !norm(it.title).startsWith(words.first()) }, { it.title }))
    }
    Column(Modifier.fillMaxSize()) {
        TopBar(vm, showTabs = false)
        TvField(
            value = vm.query, onChange = { vm.query = it }, label = "",
            placeholder = t("Название, актёр, режиссёр, жанр или год"),
            focusRequester = fr, imeAction = ImeAction.Search,
            onIme = { fm.moveFocus(FocusDirection.Down) },
            modifier = Modifier.padding(horizontal = padH, vertical = 12.dp).widthIn(max = 640.dp),
        )
        Text(
            when {
                words.isEmpty() -> t("Начните вводить запрос — поиск идёт сразу по мере набора")
                results.isEmpty() -> t("Ничего не найдено")
                else -> t("Найдено: %s", results.size)
            },
            style = T.small, modifier = Modifier.padding(horizontal = padH),
        )
        PosterGrid(vm, results, vm.settings.serverBase)
    }
    LaunchedEffect(Unit) { if (vm.restoreFocus == null) runCatching { fr.requestFocus() } }
}
