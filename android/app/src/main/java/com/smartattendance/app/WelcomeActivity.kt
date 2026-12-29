package com.smartattendance.app

import android.content.Intent
import android.os.Bundle
import android.text.Editable
import android.text.TextWatcher
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity

class WelcomeActivity : AppCompatActivity() {

    private lateinit var etComputerNumber: EditText
    private lateinit var btnContinue: Button

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_welcome)
        findViewById<View>(R.id.root).avoidSystemBars()

        etComputerNumber = findViewById(R.id.etComputerNumber)
        btnContinue = findViewById(R.id.btnContinue)

        // Animate logo on entry
        val logoIcon = findViewById<ImageView>(R.id.ivLogo)
        val logoTitle = findViewById<TextView>(R.id.tvAppTitle)
        val logoSubtitle = findViewById<TextView>(R.id.tvAppSubtitle)

        logoIcon.alpha = 0f
        logoTitle.alpha = 0f
        logoSubtitle.alpha = 0f

        logoIcon.animate().alpha(1f).translationY(0f).setDuration(600).setStartDelay(200).start()
        logoTitle.animate().alpha(1f).setDuration(600).setStartDelay(400).start()
        logoSubtitle.animate().alpha(1f).setDuration(600).setStartDelay(600).start()

        // Only allow digits, max 10
        etComputerNumber.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, start: Int, count: Int, after: Int) {}
            override fun onTextChanged(s: CharSequence?, start: Int, before: Int, count: Int) {}
            override fun afterTextChanged(s: Editable?) {
                val text = s.toString()
                // Remove any non-digit characters
                val digitsOnly = text.replace(Regex("[^0-9]"), "")
                if (digitsOnly != text) {
                    etComputerNumber.setText(digitsOnly)
                    etComputerNumber.setSelection(digitsOnly.length)
                }
                // Enable continue button only when exactly 10 digits
                btnContinue.isEnabled = digitsOnly.length == 10
                btnContinue.alpha = if (digitsOnly.length == 10) 1.0f else 0.5f
            }
        })

        btnContinue.setOnClickListener {
            val computerNumber = etComputerNumber.text.toString().trim()

            if (computerNumber.length != 10) {
                etComputerNumber.error = "Must be exactly 10 digits"
                return@setOnClickListener
            }

            // Navigate to ScanActivity, passing the computer number
            val intent = Intent(this, ScanActivity::class.java)
            intent.putExtra(ScanActivity.EXTRA_COMPUTER_NUMBER, computerNumber)
            startActivity(intent)
        }

        // Start with button disabled
        btnContinue.isEnabled = false
        btnContinue.alpha = 0.5f
    }
}
