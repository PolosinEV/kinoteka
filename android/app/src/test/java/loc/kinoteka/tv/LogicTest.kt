package loc.kinoteka.tv

import loc.kinoteka.tv.data.*
import org.junit.Assert.*
import org.junit.Assume.assumeTrue
import org.junit.Test
import java.io.File

class LogicTest {
    private fun ep(p: String) = Episode("серия $p", p, 1, null, null)
    private fun item(id: String, type: String, seasons: List<Season> = emptyList()) = Item(id, type, id, "", null, emptyList(), "", emptyList(), emptyList(),
        emptyList(), emptyList(), emptyList(), null, "", "", false, 0, 1, "", "", "f", seasons, 0)
    private val show = item("s", "series", listOf(Season("1", listOf(ep("a"), ep("b"))), Season("2", listOf(ep("c")))))
    private val film = item("m", "movie")
    private fun tmp() = File.createTempFile("lib", ".json").apply { delete() }

    @Test fun resume() {
        val l = Library(tmp())
        assertNull(l.resumeOf(show))
        l.put(listOf(Watch("s", "a", 100, 1000, false, 1)))
        assertEquals("a" to 100, l.resumeOf(show)!!.let { it.episode!!.path to it.pos })
        l.put(listOf(Watch("s", "a", 990, 1000, true, 2)))
        assertEquals("b", l.resumeOf(show)!!.episode!!.path)
        l.put(listOf(Watch("s", "b", 1, 1, true, 3), Watch("m", "", 50, 100, false, 9)))
        assertEquals(1, l.resumeOf(show)!!.season) // следующий сезон предлагается, но сам не запускается
        assertNull(nextInSeason(show, "b")); assertEquals("b", nextInSeason(show, "a")!!.episode.path)
        assertEquals(listOf("m", "s"), l.continueList(listOf(show, film)).map { it.item.id })
        l.put(listOf(Watch("s", "c", 1, 1, true, 10))); assertNull(l.resumeOf(show))
        l.reset("m"); assertNull(l.resumeOf(film))
    }

    @Test fun ratings() {
        testLang("ru")
        val list = listOf(film, film.copy(id = "a", kp = 7.1, imdb = 8.0), film.copy(id = "b", kp = 8.5))
        assertEquals(listOf("b", "a", "m"), loc.kinoteka.tv.ui.filterItems(list, Tab.All, null, Sort.Kp).map { it.id })
        assertEquals("a", loc.kinoteka.tv.ui.filterItems(list, Tab.All, null, Sort.Imdb).first().id)
        assertEquals("КП" to 7.1, list[1].rating()); assertNull(film.rating()); assertNull(list[2].rating(Sort.Imdb))
        assertEquals("8,5", fmtRating(8.5))
        val c = parseCatalog("""{"items":[{"id":"1","rating_kp":7.9,"rating_imdb":null},{"id":"2"}]}""").items
        assertEquals("", parseCatalog("""{"items":[]}""").credits); assertEquals("TMDB", parseCatalog("""{"credits":"TMDB","items":[]}""").credits)
        assertEquals(7.9, c[0].kp!!, 0.0); assertNull(c[0].imdb); assertNull(c[1].kp)
        testLang("en"); assertEquals("IMDb" to 8.0, list[1].rating()); testLang("ru")
    }

    @Test fun languages() {
        testLang("en")
        assertEquals(listOf("ru", "en"), Lang.all.keys.toList())
        assertEquals("Season 2", autoName("Сезон 2")); assertEquals("Пилот", autoName("Пилот"))
        assertEquals("1 episode, 2 episodes", listOf(1, 2).joinToString { "$it ${tn(it, "сер.|сер.|сер.")}" })
        assertEquals("1.5 GB", fmtSize(1_500_000_000)); assertEquals("45% of 2.0 GB", t("%s% из %s", 45, fmtSize(2_000_000_000)))
        testLang("ru")
        assertEquals("Сезон 2", autoName("Сезон 2")); assertEquals("1,5 ГБ", fmtSize(1_500_000_000))
        assertEquals("коллекция коллекции коллекций", listOf(21, 3, 11).joinToString(" ") { tn(it, "коллекция|коллекции|коллекций") })
        testLang("xx"); assertTrue(Lang.code in Lang.all) // нет такого языка: системный или английский
        testLang("ru")
    }

    @Test fun outcomes() {
        fun s(ok: Boolean, e: Map<String, Any?>, sec: Long, left: Int = 0) = Player.outcome(ok, e, sec, left)
        assertEquals(Player.Outcome(100, 1000, false), s(true, mapOf("position" to 100_000, "duration" to 1000_000, "end_by" to "user"), 100))
        assertTrue(s(true, mapOf("duration" to 1000_000, "end_by" to "playback_completion"), 100).done)
        assertEquals(Player.Outcome(100, 1000, false), s(true, mapOf("extra_position" to 100_000L, "extra_duration" to 1000_000L), 100))
        assertTrue(s(true, mapOf("extra_position" to 950_000L, "extra_duration" to 1000_000L), 100).done)
        assertTrue(s(true, mapOf("extra_position" to 0L, "extra_duration" to 0L), 1300).done)
        assertFalse(s(true, mapOf("extra_position" to 0L, "extra_duration" to 0L), 5).done)
        assertTrue(s(true, mapOf("extra_position" to 0L, "extra_duration" to 0L), 33, 33).done)
        assertFalse(s(true, mapOf("extra_position" to 0L, "extra_duration" to 0L), 5, 33).done)
        assertEquals(Player.Outcome(null, 0, false), s(false, emptyMap(), 1300))
    }

    @Test fun merging() {
        val f = tmp(); val l = Library(f)
        l.put(listOf(Watch("m", "", 50, 100, false, 1000))); l.setFav("m", true)
        val b = l.batch(11_000)
        assertTrue("\"ago\":10" in b.json)
        l.put(listOf(Watch("s", "a", 5, 100, false, 2000))) // пока шёл запрос
        val app = l.merge(b, """{"history":[{"id":"m","path":"","pos":70,"dur":100,"done":false,"ago":1}],"fav":["m","s"],"app":{"version":"1.10.0","file":"x","size":5}}""", 20_000)
        assertEquals("1.10.0", app!!.version)
        assertEquals(70, l.watch("m", "")!!.pos)
        assertEquals(1, l.batch().watches.size)
        val again = Library(f)
        assertEquals(l.watches, again.watches); assertEquals(setOf("m", "s"), again.favs)
        assertTrue(isNewer("1.10.0", "1.9.0")); assertFalse(isNewer("1.5.0", "1.5.0"))
    }

    /** Нужен SMB-сервер: SMB_TEST=адрес:порт, папка Movies с файлом «Фильм тест.mkv»; гость и пользователь kino/secret */
    @Test fun smb() {
        testLang("ru")
        val host = System.getenv("SMB_TEST"); assumeTrue(host != null)
        val src = File(System.getenv("SMB_SRC")); val out = File.createTempFile("smb", ".part")
        for (s in listOf(Settings(nasHost = host, smbUser = "kino", smbPass = "secret"), Settings(nasHost = host))) {
            out.delete()
            assertFalse(Smb.copy("\\\\NAS\\Movies\\Папка\\Фильм тест.mkv", s, out) { got, _ -> got < 5_000_000 })
            assertTrue(out.length() in 5_000_000 until src.length())
            assertTrue(Smb.copy("\\\\NAS\\Movies\\Папка\\Фильм тест.mkv", s, out) { _, _ -> true }) // докачка
            assertTrue(src.readBytes().contentEquals(out.readBytes()))
        }
        fun err(path: String, s: Settings) = runCatching { Smb.copy(path, s, out) { _, _ -> true } }.exceptionOrNull()!!.let { Smb.explain(it) }
        assertEquals("Файл не найден на NAS", err("\\\\NAS\\Movies\\нет.mkv", Settings(nasHost = host)))
        assertEquals("NAS не принял логин или пароль", err("\\\\NAS\\Movies\\нет.mkv", Settings(nasHost = host, smbUser = "kino", smbPass = "bad")))
    }
}
