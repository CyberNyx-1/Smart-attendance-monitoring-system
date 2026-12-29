package com.smartattendance.app

import android.os.Bundle
import android.view.View
import android.widget.Button
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import okhttp3.Call
import okhttp3.Callback
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.Response
import org.json.JSONException
import org.json.JSONObject
import java.io.IOException

/** Scans the QR code on the projector and checks the student in. */
class ScanActivity : AppCompatActivity() {

    private lateinit var computerNumber: String
    private lateinit var statusMessage: TextView
    private lateinit var serverInfo: TextView

    // A redirect could carry the computer number to another server.
    private val httpClient = OkHttpClient.Builder().followRedirects(false).build()

    private val scanLauncher = registerForActivityResult(ScanContract()) { result ->
        val content = result.contents
        if (content != null) {
            handleQrCode(content)
        } else {
            showState(R.id.readyState)
            statusMessage.setText(R.string.scan_cancelled)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_scan)
        findViewById<View>(R.id.root).avoidSystemBars()

        computerNumber = intent.getStringExtra(EXTRA_COMPUTER_NUMBER).orEmpty()
        statusMessage = findViewById(R.id.tvStatusMessage)
        serverInfo = findViewById(R.id.tvServerInfo)
        findViewById<TextView>(R.id.tvComputerNumber).text = getString(R.string.computer_number_label, computerNumber)

        findViewById<Button>(R.id.btnScan).setOnClickListener { openScanner() }
        findViewById<Button>(R.id.btnTryAgain).setOnClickListener { openScanner() }
        findViewById<Button>(R.id.btnBack).setOnClickListener { finish() }
        findViewById<Button>(R.id.btnBackAfterSuccess).setOnClickListener { finish() }

        showState(R.id.readyState)
    }

    override fun onDestroy() {
        httpClient.dispatcher.cancelAll()
        super.onDestroy()
    }

    private fun openScanner() {
        scanLauncher.launch(
            ScanOptions()
                .setDesiredBarcodeFormats(ScanOptions.QR_CODE)
                .setPrompt(getString(R.string.scan_prompt))
                .setBeepEnabled(true)
                .setOrientationLocked(true)
        )
    }

    private fun handleQrCode(content: String) {
        val server = ServerAddress.fromQrCode(content)
        if (server == null) {
            showError(R.string.invalid_code_title, getString(R.string.invalid_code_message))
            return
        }
        serverInfo.text = getString(R.string.server_label, server.host)
        serverInfo.visibility = View.VISIBLE
        showState(R.id.loadingState)
        checkIn(server)
    }

    private fun checkIn(server: ServerAddress) {
        val body = JSONObject()
            .put("computer_number", computerNumber)
            .put("token", server.token)
            .toString()
            .toRequestBody("application/json".toMediaType())

        httpClient.newCall(Request.Builder().url(server.apiUrl).post(body).build()).enqueue(object : Callback {
            override fun onFailure(call: Call, e: IOException) {
                runOnUiThread { showError(R.string.network_error_title, getString(R.string.network_error_message)) }
            }

            override fun onResponse(call: Call, response: Response) {
                val answer = try {
                    response.use { JSONObject(it.body.string()) }
                } catch (_: JSONException) {
                    null
                } catch (_: IOException) {
                    null
                }
                runOnUiThread { showAnswer(answer) }
            }
        })
    }

    private fun showAnswer(answer: JSONObject?) {
        val message = answer?.optString("message").orEmpty()
        when {
            answer == null -> showError(R.string.server_error_title, getString(R.string.server_error_message))
            answer.optBoolean("success") -> {
                findViewById<TextView>(R.id.tvSuccessMessage).text = message
                showState(R.id.successState)
            }
            else -> showError(R.string.checkin_failed_title, message)
        }
    }

    private fun showError(title: Int, message: String) {
        findViewById<TextView>(R.id.tvErrorTitle).setText(title)
        findViewById<TextView>(R.id.tvErrorMessage).text = message
        showState(R.id.errorState)
    }

    private fun showState(shown: Int) {
        for (state in listOf(R.id.readyState, R.id.loadingState, R.id.successState, R.id.errorState)) {
            findViewById<View>(state).visibility = if (state == shown) View.VISIBLE else View.GONE
        }
    }

    companion object {
        const val EXTRA_COMPUTER_NUMBER = "COMPUTER_NUMBER"
    }
}
