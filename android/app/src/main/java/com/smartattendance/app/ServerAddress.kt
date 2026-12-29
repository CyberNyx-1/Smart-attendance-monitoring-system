package com.smartattendance.app

import java.net.URI
import java.net.URLDecoder

/** Where to send a check-in, read from the QR code on the projector. */
class ServerAddress(val host: String, val apiUrl: String, val token: String) {

    companion object {
        private const val PAGE = "/checkin.php"
        private val PRIVATE_IP = Regex("""(10|192\.168|172\.(1[6-9]|2\d|3[01]))(\.\d{1,3})+""")

        /**
         * Turns http://10.9.199.87/QR/checkin.php?token=abc into http://10.9.199.87/QR/api/qr_checkin.php.
         * Returns null for anything that is not a SmartAttendance code, so a stranger's QR code
         * cannot collect computer numbers over the internet.
         */
        fun fromQrCode(content: String): ServerAddress? {
            val uri = runCatching { URI(content.trim()) }.getOrNull() ?: return null
            val host = uri.host ?: return null
            val path = uri.path ?: return null
            val isLocal = host.matches(PRIVATE_IP) && host.count { it == '.' } == 3
            if (uri.scheme != "https" && !(uri.scheme == "http" && isLocal)) return null
            if (!path.endsWith(PAGE)) return null

            val token = uri.rawQuery.orEmpty().split("&")
                .firstOrNull { it.startsWith("token=") }
                ?.removePrefix("token=")
                ?.let { runCatching { URLDecoder.decode(it, "UTF-8") }.getOrNull() }
            if (token.isNullOrEmpty()) return null

            val port = if (uri.port > 0) ":${uri.port}" else ""
            val folder = path.removeSuffix(PAGE)
            return ServerAddress(host, "${uri.scheme}://$host$port$folder/api/qr_checkin.php", token)
        }
    }
}
