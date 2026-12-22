package loc.kinoteka.tv.data

import com.hierynomus.msdtyp.AccessMask
import com.hierynomus.mssmb2.SMB2CreateDisposition
import com.hierynomus.mssmb2.SMB2ShareAccess
import com.hierynomus.mssmb2.SMBApiException
import com.hierynomus.smbj.SMBClient
import com.hierynomus.smbj.SmbConfig
import com.hierynomus.smbj.auth.AuthenticationContext
import com.hierynomus.smbj.share.DiskShare
import java.io.File
import java.io.RandomAccessFile
import java.util.EnumSet
import java.util.concurrent.TimeUnit

/** Копирование файла с NAS */
object Smb {
    class NoSpace(message: String) : Exception(message)

    /**
     * Скачать \\NAS\Папка\файл в out; если out уже есть — докачать.
     * progress(скачано, всего) возвращает false, чтобы остановить. Результат: true — файл скачан целиком.
     */
    fun copy(unc: String, s: Settings, out: File, progress: (Long, Long) -> Boolean): Boolean {
        val parts = unc.split('\\', '/').filter { it.isNotEmpty() }
        require(parts.size >= 3) { t("Неверный путь к файлу: %s", unc) }
        val address = s.nasHost.trim().ifEmpty { parts[0] }
        val host = address.substringBefore(':'); val port = address.substringAfter(':', "").toIntOrNull() ?: 445
        val auth = if (s.smbUser.isBlank()) AuthenticationContext.guest()
            else AuthenticationContext(s.smbUser.trim(), s.smbPass.toCharArray(), s.smbDomain.trim().ifEmpty { null })
        val cfg = SmbConfig.builder().withTimeout(30, TimeUnit.SECONDS).withSoTimeout(60, TimeUnit.SECONDS).build()
        SMBClient(cfg).use { client ->
            val c = client.connect(host, port)
            var broken = true
            try {
                val share = c.authenticate(auth).connectShare(parts[1]) as DiskShare
                val f = share.openFile(parts.drop(2).joinToString("\\"), EnumSet.of(AccessMask.GENERIC_READ), null, SMB2ShareAccess.ALL, SMB2CreateDisposition.FILE_OPEN, null)
                val total = f.fileInformation.standardInformation.endOfFile
                if (out.length() > total) out.delete()
                var pos = out.length()
                val free = out.parentFile!!.usableSpace
                if (free < total - pos + RESERVE) throw NoSpace(t("Мало места: нужно %s, свободно %s", fmtSize(total - pos), fmtSize(free).ifEmpty { t("%s МБ", 0) }))
                val buf = ByteArray(1 shl 20)
                RandomAccessFile(out, "rw").use { o ->
                    o.seek(pos)
                    while (pos < total) {
                        if (!progress(pos, total)) { broken = false; return false }
                        val n = f.read(buf, pos, 0, minOf(buf.size.toLong(), total - pos).toInt())
                        if (n <= 0) throw java.io.IOException(t("NAS оборвал передачу файла"))
                        o.write(buf, 0, n); pos += n
                    }
                }
                broken = false
                return progress(total, total)
            } finally {
                // после обрыва закрываем сразу: обычное закрытие долго ждёт ответа NAS
                runCatching { c.close(broken) }
            }
        }
    }

    private fun status(e: Throwable) = generateSequence(e) { it.cause }.filterIsInstance<SMBApiException>().firstOrNull()?.status?.name ?: ""

    /** Повторять бесполезно: нет места, доступа или файла */
    fun isFinal(e: Throwable) = e is NoSpace || e is IllegalArgumentException ||
        status(e).let { st -> listOf("LOGON", "PASSWORD", "ACCOUNT", "ACCESS_DENIED", "NOT_FOUND", "BAD_NETWORK_NAME").any { it in st } }

    fun explain(e: Throwable): String {
        val st = status(e)
        return when {
            e is NoSpace -> e.message!!
            "LOGON" in st || "PASSWORD" in st || "ACCOUNT" in st -> t("NAS не принял логин или пароль")
            "ACCESS_DENIED" in st -> t("Нет доступа к файлу на NAS")
            "NOT_FOUND" in st || "BAD_NETWORK_NAME" in st -> t("Файл не найден на NAS")
            e is java.net.SocketException || e is java.net.SocketTimeoutException || e is java.net.UnknownHostException -> t("Нет связи с NAS")
            else -> t("Нет связи с NAS: %s", e.message ?: e.javaClass.simpleName)
        }
    }

    private const val RESERVE = 200_000_000L
}
