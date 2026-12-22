package loc.kinoteka.tv.ui

import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.ExperimentalTextApi
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import androidx.tv.material3.MaterialTheme
import androidx.tv.material3.darkColorScheme
import loc.kinoteka.tv.R

object K {
    val bg = Color(0xFF141110)
    val bg2 = Color(0xFF1C1816)
    val surface = Color(0xFF221D1A)
    val surface2 = Color(0xFF2B2521)
    val line = Color(0xFF3A322C)
    val text = Color(0xFFF3E9DC)
    val muted = Color(0xFFB4A594)
    val faint = Color(0xFF7F7266)
    val accent = Color(0xFFEF8F2F)
    val ink = Color(0xFF1A120B)
    val focus = Color(0xFFF2C14E)
    val r1 = Color(0xFFE8572A)
    val r2 = Color(0xFFEF8F2F)
    val r3 = Color(0xFFF2C14E)
}

@OptIn(ExperimentalTextApi::class)
private fun vf(res: Int, w: Int) = Font(res, FontWeight(w), variationSettings = FontVariation.Settings(FontVariation.weight(w)))

val Unbounded = FontFamily(vf(R.font.unbounded, 500), vf(R.font.unbounded, 600), vf(R.font.unbounded, 700))
val Onest = FontFamily(vf(R.font.onest, 400), vf(R.font.onest, 500), vf(R.font.onest, 600), vf(R.font.onest, 700))

object T {
    val display = TextStyle(fontFamily = Unbounded, fontWeight = FontWeight(700), fontSize = 30.sp, lineHeight = 36.sp, color = K.text)
    val h2 = TextStyle(fontFamily = Unbounded, fontWeight = FontWeight(600), fontSize = 20.sp, lineHeight = 26.sp, color = K.text)
    val h3 = TextStyle(fontFamily = Unbounded, fontWeight = FontWeight(600), fontSize = 15.sp, lineHeight = 20.sp, color = K.text)
    val body = TextStyle(fontFamily = Onest, fontWeight = FontWeight(400), fontSize = 14.sp, lineHeight = 21.sp, color = K.text)
    val small = TextStyle(fontFamily = Onest, fontWeight = FontWeight(500), fontSize = 12.sp, lineHeight = 16.sp, color = K.muted)
    val label = TextStyle(fontFamily = Onest, fontWeight = FontWeight(600), fontSize = 13.sp, lineHeight = 16.sp)
}

@Composable
fun KinotekaTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = darkColorScheme(
            primary = K.accent, onPrimary = K.ink, background = K.bg, onBackground = K.text,
            surface = K.surface, onSurface = K.text, surfaceVariant = K.surface2, onSurfaceVariant = K.muted,
            border = K.line,
        ),
        content = content,
    )
}
