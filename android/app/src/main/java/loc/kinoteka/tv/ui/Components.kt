package loc.kinoteka.tv.ui

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.BringIntoViewSpec
import androidx.compose.foundation.gestures.LocalBringIntoViewSpec
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.layout.layout
import androidx.compose.ui.layout.onPlaced
import androidx.compose.ui.layout.positionInParent
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.tv.material3.*
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.animateColorAsState
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.graphicsLayer
import coil.compose.AsyncImage
import loc.kinoteka.tv.Sort
import loc.kinoteka.tv.data.fmtRating
import loc.kinoteka.tv.data.t
import loc.kinoteka.tv.data.Item

/** Три полоски — фирменный знак как на сайте */
@Composable
fun Stripes(width: Dp = 26.dp, h: Dp = 4.dp, gap: Dp = 3.dp, shift: Dp = 4.dp) {
    Column(Modifier.width(width + shift * 2), verticalArrangement = Arrangement.spacedBy(gap)) {
        listOf(K.r1, K.r2, K.r3).forEachIndexed { i, c ->
            Box(Modifier.padding(start = shift * i).width(width).height(h).clip(RoundedCornerShape(h / 2)).background(c))
        }
    }
}

@Composable
fun Brand() {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Stripes()
        Spacer(Modifier.width(10.dp))
        Text(t("Кинотека"), style = T.h2.copy(fontSize = 19.sp))
    }
}

/** Тип устройства и ширина экрана */
data class LayoutInfo(val isTv: Boolean = true, val compact: Boolean = false)
val LocalLayout = staticCompositionLocalOf { LayoutInfo() }

/** Отступ от края экрана: на ТВ — с запасом на overscan, на телефоне — узкий */
val padH: Dp @Composable get() = if (LocalLayout.current.compact) 16.dp else 48.dp

/**
 * На ТВ список ставит элемент в фокусе на 30 % высоты экрана, и верх первого блока уходит за край.
 * Пока фокус внутри первого блока, список стоит в самом начале; ниже прокрутка обычная.
 */
@OptIn(ExperimentalFoundationApi::class)
class HeadScroll(private val usual: BringIntoViewSpec, private val padTop: Float) : BringIntoViewSpec {
    private var focused = false
    private var y = 0f

    override fun calculateScrollDistance(offset: Float, size: Float, containerSize: Float): Float {
        if (!focused) return usual.calculateScrollDistance(offset, size, containerSize)
        val top = y - padTop
        // блок выше экрана: прокручиваем ровно настолько, чтобы кнопка в фокусе была видна
        return top + (offset - top + size + padTop - containerSize).coerceAtLeast(0f)
    }

    /** Первый блок списка */
    @Composable
    fun Head(content: @Composable () -> Unit) = CompositionLocalProvider(LocalBringIntoViewSpec provides usual) {
        Box(Modifier.onFocusChanged { focused = it.hasFocus }.onPlaced { y = it.positionInParent().y }) { content() }
    }
}

/** Список, у которого первый блок целиком виден при фокусе. [padTop] — верхний отступ списка */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun WithHead(padTop: Dp, list: @Composable (HeadScroll) -> Unit) {
    val usual = LocalBringIntoViewSpec.current
    val pad = with(LocalDensity.current) { padTop.toPx() }
    val spec = remember(usual, pad) { HeadScroll(usual, pad) }
    CompositionLocalProvider(LocalBringIntoViewSpec provides if (LocalLayout.current.isTv) spec else usual) { list(spec) }
}

/** Запас по бокам ряда на ТВ: ряд обрезает всё за своими краями, в том числе рамку увеличенной карточки */
val rowSide: Dp @Composable get() = if (LocalLayout.current.isTv) 16.dp else 0.dp

/** Ряд шире родителя на [side] с каждой стороны. Тот же отступ внутри ряда оставляет карточки на месте */
fun Modifier.widerBy(side: Dp) = if (side == 0.dp) this else layout { m, c ->
    val s = side.roundToPx()
    val w = c.maxWidth + 2 * s
    val p = m.measure(c.copy(minWidth = w, maxWidth = w))
    layout(c.maxWidth, p.height) { p.place(-s, 0) }
}

/**
 * Кликабельная поверхность для пульта и для касаний:
 * при фокусе (D-pad) — увеличение, рамка и свечение; касание — обычный клик.
 */
@Composable
fun KSurface(
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    shape: Shape = RoundedCornerShape(10.dp),
    color: Color = Color.Transparent,
    focusedColor: Color = K.text,
    contentColor: Color = K.text,
    focusedContentColor: Color = K.ink,
    border: BorderStroke? = null,
    focusedBorder: BorderStroke? = BorderStroke(2.dp, K.focus),
    focusedScale: Float = 1.06f,
    glow: Color? = null,
    onFocus: (Boolean) -> Unit = {},
    content: @Composable BoxScope.(focused: Boolean) -> Unit,
) {
    val src = remember { MutableInteractionSource() }
    val focused by src.collectIsFocusedAsState()
    val pressed by src.collectIsPressedAsState()
    val active = focused || pressed
    val scale by animateFloatAsState(if (focused) focusedScale else if (pressed) .97f else 1f, label = "scale")
    val bg by animateColorAsState(if (active) focusedColor else color, label = "bg")
    LaunchedEffect(focused) { onFocus(focused) }
    Box(
        modifier
            .graphicsLayer { scaleX = scale; scaleY = scale }
            .then(if (glow != null && focused) Modifier.shadow(18.dp, shape, ambientColor = glow, spotColor = glow) else Modifier)
            .clip(shape)
            .background(bg)
            .then(
                when {
                    active && focusedBorder != null -> Modifier.border(focusedBorder, shape)
                    border != null -> Modifier.border(border, shape)
                    else -> Modifier
                }
            )
            .clickable(interactionSource = src, indication = null, onClick = onClick),
    ) {
        CompositionLocalProvider(LocalContentColor provides if (active) focusedContentColor else contentColor) {
            content(focused)
        }
    }
}

/** Таблетка-кнопка: вкладки, жанры, действия */
@Composable
fun Pill(
    text: String,
    selected: Boolean = false,
    modifier: Modifier = Modifier,
    primary: Boolean = false,
    onClick: () -> Unit,
) {
    KSurface(
        onClick = onClick,
        modifier = modifier,
        shape = RoundedCornerShape(50),
        color = when { primary -> K.accent; selected -> K.surface2; else -> Color.Transparent },
        focusedColor = if (primary) K.r3 else K.text,
        contentColor = when { primary -> K.ink; selected -> K.text; else -> K.muted },
        border = if (primary) null else BorderStroke(1.dp, if (selected) K.accent.copy(alpha = .7f) else K.line),
    ) {
        Text(
            text, style = T.label, maxLines = 1,
            modifier = Modifier.padding(horizontal = if (primary) 20.dp else 14.dp, vertical = if (primary) 10.dp else 7.dp),
        )
    }
}

/** Заглушка без постера — полосы как на сайте */
@Composable
fun NoPoster(title: String, modifier: Modifier = Modifier) {
    Box(modifier.background(K.surface2)) {
        Column(Modifier.fillMaxWidth().padding(top = 36.dp)) {
            listOf(K.r1, K.r2, K.r3).forEach { Box(Modifier.fillMaxWidth().height(9.dp).background(it)) }
        }
        Text(
            title, style = T.h3.copy(fontSize = 13.sp, lineHeight = 17.sp), maxLines = 4, overflow = TextOverflow.Ellipsis,
            modifier = Modifier.align(Alignment.BottomStart).padding(10.dp),
        )
    }
}

@Composable
fun PosterImage(item: Item, base: String, modifier: Modifier = Modifier) {
    if (item.poster.isBlank()) {
        NoPoster(item.title, modifier)
    } else {
        Box(modifier.background(K.surface2)) {
            AsyncImage(
                model = "$base/${item.poster}",
                contentDescription = item.title,
                contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize(),
            )
        }
    }
}

/** Карточка-постер с увеличением и рамкой при фокусе */
@Composable
fun PosterCard(
    item: Item,
    base: String,
    width: Dp?,
    modifier: Modifier = Modifier,
    showTitle: Boolean = true,
    focusRequester: FocusRequester? = null,
    sort: Sort? = null,
    onFocus: (Item) -> Unit = {},
    onClick: () -> Unit,
) {
    var focused by remember { mutableStateOf(false) }
    Column(if (width != null) modifier.width(width) else modifier.fillMaxWidth()) {
        KSurface(
            onClick = onClick,
            modifier = Modifier
                .fillMaxWidth().aspectRatio(2f / 3f)
                .then(if (focusRequester != null) Modifier.focusRequester(focusRequester) else Modifier),
            shape = RoundedCornerShape(10.dp),
            color = K.surface2, focusedColor = K.surface2,
            focusedBorder = BorderStroke(3.dp, K.focus),
            focusedScale = 1.08f,
            glow = K.r2,
            onFocus = { focused = it; if (it) onFocus(item) },
        ) {
            PosterImage(item, base, Modifier.fillMaxSize())
            if (item.type != "movie") {
                Text(
                    if (item.type == "mini") t("Мини").uppercase() else t("Сериал").uppercase(),
                    style = T.label.copy(fontSize = 9.sp, color = K.ink),
                    modifier = Modifier.align(Alignment.TopStart).padding(6.dp)
                        .clip(RoundedCornerShape(4.dp)).background(K.r3).padding(horizontal = 5.dp, vertical = 2.dp),
                )
            }
            item.rating(sort)?.let { (name, r) ->
                Text(
                    "$name ${fmtRating(r)}", style = T.label.copy(fontSize = 10.sp, color = K.r3),
                    modifier = Modifier.align(Alignment.BottomStart).padding(6.dp)
                        .clip(RoundedCornerShape(4.dp)).background(K.ink.copy(alpha = .8f)).padding(horizontal = 5.dp, vertical = 2.dp),
                )
            }
        }
        if (showTitle) {
            Spacer(Modifier.height(if (focused) 12.dp else 7.dp))
            Text(
                item.title, style = T.label.copy(color = if (focused || !LocalLayout.current.isTv) K.text else K.muted, fontSize = 12.sp),
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Text(item.year?.toString() ?: "", style = T.small.copy(color = K.faint, fontSize = 11.sp), maxLines = 1)
        }
    }
}

/** Поле ввода для пульта */
@Composable
fun TvField(
    value: String,
    onChange: (String) -> Unit,
    label: String,
    modifier: Modifier = Modifier,
    placeholder: String = "",
    password: Boolean = false,
    focusRequester: FocusRequester? = null,
    keyboardType: KeyboardType = KeyboardType.Text,
    imeAction: ImeAction = ImeAction.Next,
    onIme: () -> Unit = {},
) {
    var focused by remember { mutableStateOf(false) }
    Column(modifier) {
        if (label.isNotEmpty()) {
            Text(label, style = T.small)
            Spacer(Modifier.height(5.dp))
        }
        BasicTextField(
            value = value,
            onValueChange = onChange,
            singleLine = true,
            textStyle = T.body.copy(fontSize = 16.sp),
            cursorBrush = SolidColor(K.focus),
            visualTransformation = if (password) PasswordVisualTransformation() else VisualTransformation.None,
            keyboardOptions = KeyboardOptions(keyboardType = if (password) KeyboardType.Password else keyboardType, imeAction = imeAction),
            keyboardActions = KeyboardActions(onAny = { onIme() }),
            modifier = Modifier
                .fillMaxWidth()
                .then(if (focusRequester != null) Modifier.focusRequester(focusRequester) else Modifier)
                .onFocusChanged { focused = it.isFocused },
            decorationBox = { inner ->
                Box(
                    Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(10.dp))
                        .background(if (focused) K.surface2 else K.surface)
                        .border(BorderStroke(if (focused) 2.dp else 1.dp, if (focused) K.focus else K.line), RoundedCornerShape(10.dp))
                        .padding(horizontal = 14.dp, vertical = 11.dp),
                ) {
                    if (value.isEmpty()) Text(placeholder, style = T.body.copy(fontSize = 16.sp, color = K.faint))
                    inner()
                }
            },
        )
    }
}

/** Мягкий фон с оранжевым свечением, как radial-gradient на сайте */
fun Modifier.kinoBackground() = this
    .background(K.bg)
    .background(Brush.radialGradient(listOf(K.r2.copy(alpha = .10f), Color.Transparent), center = androidx.compose.ui.geometry.Offset(1500f, -100f), radius = 1300f))

@Composable
fun CenterMessage(title: String, text: String, actions: @Composable RowScope.() -> Unit = {}) {
    Column(
        Modifier.fillMaxSize().padding(48.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center,
    ) {
        Stripes(width = 60.dp, h = 8.dp, gap = 5.dp, shift = 8.dp)
        Spacer(Modifier.height(20.dp))
        Text(title, style = T.h2, textAlign = TextAlign.Center)
        Spacer(Modifier.height(10.dp))
        Text(text, style = T.body.copy(color = K.muted), textAlign = TextAlign.Center, modifier = Modifier.widthIn(max = 560.dp))
        Spacer(Modifier.height(24.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp), content = actions)
    }
}

@Composable
fun Tag(text: String, color: Color = K.surface2, textColor: Color = K.muted) {
    Text(
        text, style = T.label.copy(fontSize = 12.sp, color = textColor, fontWeight = FontWeight(600)),
        modifier = Modifier.clip(RoundedCornerShape(6.dp)).background(color).padding(horizontal = 8.dp, vertical = 4.dp),
    )
}

enum class Ico { Search, Dice, Settings, Download, Done, Pause, Close }

/** Круглая кнопка-иконка (иконки рисуются линиями, как на сайте) */
@Composable
fun IconPill(icon: Ico, onClick: () -> Unit) {
    KSurface(
        onClick = onClick,
        modifier = Modifier.size(if (LocalLayout.current.compact) 40.dp else 36.dp),
        shape = RoundedCornerShape(50),
        contentColor = K.muted,
        border = BorderStroke(1.dp, K.line),
        focusedScale = 1.1f,
    ) {
        val c = LocalContentColor.current
        androidx.compose.foundation.Canvas(Modifier.align(Alignment.Center).size(18.dp)) {
            val w = size.width; val st = androidx.compose.ui.graphics.drawscope.Stroke(width = w * .1f, cap = androidx.compose.ui.graphics.StrokeCap.Round)
            fun line(x1: Float, y1: Float, x2: Float, y2: Float) =
                drawLine(c, androidx.compose.ui.geometry.Offset(w * x1, w * y1), androidx.compose.ui.geometry.Offset(w * x2, w * y2), strokeWidth = w * .1f, cap = androidx.compose.ui.graphics.StrokeCap.Round)
            when (icon) {
                Ico.Download -> { line(.5f, .08f, .5f, .64f); line(.26f, .42f, .5f, .66f); line(.74f, .42f, .5f, .66f); line(.12f, .9f, .88f, .9f) }
                Ico.Done -> { line(.12f, .52f, .4f, .8f); line(.4f, .8f, .9f, .22f) }
                Ico.Pause -> { line(.32f, .2f, .32f, .8f); line(.68f, .2f, .68f, .8f) }
                Ico.Close -> { line(.2f, .2f, .8f, .8f); line(.8f, .2f, .2f, .8f) }
                Ico.Search -> {
                    drawCircle(c, radius = w * .32f, center = androidx.compose.ui.geometry.Offset(w * .42f, w * .42f), style = st)
                    drawLine(c, androidx.compose.ui.geometry.Offset(w * .66f, w * .66f), androidx.compose.ui.geometry.Offset(w * .92f, w * .92f), strokeWidth = w * .1f, cap = androidx.compose.ui.graphics.StrokeCap.Round)
                }
                Ico.Dice -> {
                    drawRoundRect(c, topLeft = androidx.compose.ui.geometry.Offset(w * .08f, w * .08f), size = androidx.compose.ui.geometry.Size(w * .84f, w * .84f), cornerRadius = androidx.compose.ui.geometry.CornerRadius(w * .18f), style = st)
                    listOf(.32f to .32f, .68f to .68f, .5f to .5f, .32f to .68f, .68f to .32f).forEach { (x, y) ->
                        drawCircle(c, radius = w * .07f, center = androidx.compose.ui.geometry.Offset(w * x, w * y))
                    }
                }
                Ico.Settings -> {
                    listOf(.22f to .65f, .5f to .3f, .78f to .55f).forEach { (y, x) ->
                        drawLine(c, androidx.compose.ui.geometry.Offset(w * .06f, w * y), androidx.compose.ui.geometry.Offset(w * .94f, w * y), strokeWidth = w * .09f, cap = androidx.compose.ui.graphics.StrokeCap.Round)
                        drawCircle(c, radius = w * .11f, center = androidx.compose.ui.geometry.Offset(w * x, w * y))
                    }
                }
            }
        }
    }
}
