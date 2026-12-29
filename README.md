# Smart Attendance Monitoring System

Records class attendance by scanning a QR code that changes every 15 seconds, replacing paper registers.
It has two parts: a web app for the lecturer's PC and an Android app for students. Students without the
Android app can scan with their normal camera and check in on a web page.

## Start (Windows)

1. Run `SmartAttendance.exe`. It contains everything; XAMPP is not needed.
   Windows may warn that the publisher is unknown, because the file is not code-signed.
2. When Windows Firewall asks, allow access on the network you use in class. Phones cannot connect otherwise.
3. Create your lecturer account in the browser window that opens. There is no default password.
4. Add your students on the **Students** page, by hand or from a CSV file. Its first row names the
   columns, for example `Computer Number, Surname, First Name`. Other columns are ignored.
5. Show the dashboard on the projector. Phones must be on the same Wi-Fi, or on the PC's Mobile Hotspot.

**Reports > Semester, by student** shows how often each student attended over 5 months. Set the first day under **Starts on**.

If phones cannot open the code, choose another address under **Phones connect to**.
Your data is in `%LOCALAPPDATA%\SmartAttendance\data`. Back up that folder.

## Start (XAMPP)

Copy this folder to `C:\xampp\htdocs\QR`, start Apache and open <http://localhost/QR/>. PHP 8.1 or newer is needed.
Data goes into a SQLite file in `storage/`. To use MySQL or other settings, copy `config.example.php` to
`config.local.php` and follow the comments. Keep `AllowOverride All` (the XAMPP default), because `.htaccess`
is what keeps `storage/` private.

Forgot the password: `php bin/reset-password.php USERNAME`

## Build and test

| What | Command | Result |
|------|---------|--------|
| Windows program | `powershell -ExecutionPolicy Bypass -File launcher\build.ps1` | `dist\SmartAttendance.exe` |
| Android app | `cd android` then `gradlew assembleDebug` | `android\app\build\outputs\apk\debug\app-debug.apk` |
| Web app tests | `php tests/run.php` | |
| Android tests | `cd android` then `gradlew testDebugUnitTest` | |

## Security

- The dashboard needs a sign-in and by default only opens on the PC that runs the server. The network can only reach the check-in page.
- QR codes are signed by the server and valid for at most 30 seconds. Scanning one gives that phone 3 minutes to type the number.
- Passwords are stored as salted hashes. Sign-in and check-in attempts are rate limited.
- Changes need a CSRF token, all SQL uses bound values, and pages forbid inline scripts and other websites' content.
- Secrets are created on first run and stored in the database, never in the code.

Known limits:

- Traffic on the classroom network is plain HTTP, because a PC with a changing IP address cannot get a certificate.
  Only computer numbers and names travel over it; the lecturer's password stays on the PC.
- The app knows computer numbers, not people. A student in class can check in an absent friend whose number they know.
