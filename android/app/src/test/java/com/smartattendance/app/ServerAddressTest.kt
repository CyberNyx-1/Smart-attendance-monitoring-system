package com.smartattendance.app

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class ServerAddressTest {

    @Test
    fun readsServerAndToken() {
        val server = ServerAddress.fromQrCode("http://192.168.137.1:8080/QR/checkin.php?token=a_b-C1")!!
        assertEquals("http://192.168.137.1:8080/QR/api/qr_checkin.php", server.apiUrl)
        assertEquals("a_b-C1", server.token)
    }

    @Test
    fun worksInAnyFolder() {
        assertEquals("http://10.9.199.87/api/qr_checkin.php", ServerAddress.fromQrCode("http://10.9.199.87/checkin.php?token=x")?.apiUrl)
        assertEquals("https://school.example/a/b/api/qr_checkin.php", ServerAddress.fromQrCode("https://school.example/a/b/checkin.php?token=x")?.apiUrl)
    }

    @Test
    fun rejectsOtherCodes() {
        for (code in listOf(
            "hello", "", "http://192.168.1.5/QR/checkin.php", "http://192.168.1.5/QR/checkin.php?token=",
            "http://192.168.1.5/other.php?token=x", "http://8.8.8.8/QR/checkin.php?token=x",
            "http://evil.example/QR/checkin.php?token=x", "http://192.168.1.5.evil.example/QR/checkin.php?token=x",
            "ftp://192.168.1.5/QR/checkin.php?token=x", "http://192.168.1.5@evil.example/checkin.php?token=x",
        )) {
            assertNull(code, ServerAddress.fromQrCode(code))
        }
    }
}
