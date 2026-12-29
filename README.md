# Smart Attendance

Paper registers are slow, and anyone can sign for a friend. This project replaces them with a QR code on the
projector that changes every 15 seconds. Students scan it with their phones and the lecturer's PC keeps the list.

There are two apps. `SmartAttendance.exe` runs on the lecturer's Windows PC and does nearly all the work.
`SmartAttendance.apk` is a small Android app for students. Anyone without it, iPhone users included, can scan
with the normal camera and check in on a web page instead.

Download both from the [latest release](https://github.com/CyberNyx-1/Smart-attendance-monitoring-system/releases/latest).

## What happens in class

1. The lecturer opens the dashboard and puts it on the projector.
2. A student types their 10-digit computer number into the Android app and scans the code.
3. The phone sends the number and the scanned code to the PC over the classroom Wi-Fi.
4. The PC checks that the code is recent and the number is on the class list, then marks the student present.
5. The name shows up on the dashboard a few seconds later.

Nothing goes through the internet. The phones and the PC only need to be on the same network, and the PC's own
Mobile Hotspot is enough if the room has no Wi-Fi.

A code stops working after 30 seconds at most, so a photo of it sent to someone at home is usually useless by
the time they open it. Each student counts once per day, however often they scan.

## The Windows app

Double-click `SmartAttendance.exe`. It unpacks a small PHP web server, starts it, and opens the dashboard in your
browser. You don't need XAMPP or anything else. Keep its window open during class, because closing it stops the server.

The first time:

1. Windows may warn about an unknown publisher, since the file isn't code-signed. Choose **More info**, then **Run anyway**.
2. Windows Firewall asks about network access. Allow it, or phones can't connect.
3. Create your lecturer account in the browser. There is no default password.
4. Add your students on the **Students** page. You can type them in or import a CSV file whose first row names
   the columns, such as `Computer Number, Surname, First Name`.

The dashboard shows the QR code and who has arrived. If someone's phone is dead, use **Manual Check-in**.
**Reports** has two views: one day at a time, or a 5-month semester with each student's classes attended, missed
and attendance rate. Both export to a CSV file that Excel opens.

The semester report counts a class day when at least one student checked in. A class where nobody scanned won't
appear, and two classes on the same day count as one.

Forgot your password? There's a button for that in the SmartAttendance window.

Everything is stored in `%LOCALAPPDATA%\SmartAttendance\data` on the PC. Back that folder up now and then. There is
no copy anywhere else.

## The Android app

It needs Android 8 or newer. Copy the apk to the phone, open it, and allow the install when Android asks.

Type your computer number, tap continue, and scan the code on the projector. The app finds the PC's address inside
the QR code, so there is nothing to set up, and it keeps working when the PC gets a new address the next day. It
then says either that you're marked present or what went wrong.

The app ignores QR codes that aren't from Smart Attendance. It won't send your number over plain HTTP to any
address outside the local network.

Use version 2.1 or later. Version 2.0 can't reach the PC from Android 17 phones.

### Without the app

Scan the code with the phone's camera and open the link. You get 3 minutes to type your computer number on the page.

## When phones can't connect

Check these in order:

- The phone is on the same Wi-Fi as the PC, and mobile data isn't taking over.
- Windows Firewall allows SmartAttendance on this network.
- **Phones connect to**, under the QR code, shows the address for the network you're using. A PC often has several.
- The Wi-Fi lets devices talk to each other. Many campus and guest networks block this. Use the PC's Mobile Hotspot there.

## What it can't do

It knows computer numbers, not faces. A student in the room can still check in an absent friend if they know the
friend's number, so glance at the headcount now and then.

Traffic on the classroom network isn't encrypted, because a PC with a changing address can't get a certificate.
Computer numbers and names travel over it. The lecturer's password doesn't, as the dashboard only opens on the PC itself.

## For developers

The dashboard and API are plain PHP (8.1 or newer) and JavaScript, with SQLite by default. The Android app is
Kotlin. `launcher/` holds the C# program that wraps PHP into the exe.

| What | Command | Result |
|------|---------|--------|
| Windows app | `powershell -ExecutionPolicy Bypass -File launcher\build.ps1` | `dist\SmartAttendance.exe` |
| Android app | `cd android` then `gradlew assembleDebug` | `android\app\build\outputs\apk\debug\app-debug.apk` |
| Web tests | `php tests/run.php` | |
| Android tests | `cd android` then `gradlew testDebugUnitTest` | |

To run it under XAMPP, copy this folder to `C:\xampp\htdocs\QR`, start Apache and open <http://localhost/QR/>.
Data then goes into `storage/`. Keep `AllowOverride All` (the XAMPP default), because `.htaccess` is what stops
people downloading that folder. For MySQL and other settings, copy `config.example.php` to `config.local.php`.
To reset a password there, run `php bin/reset-password.php USERNAME`.

The server signs the QR codes with a key it creates on first run. Passwords are hashed, sign-in and check-in
attempts are rate limited, and changes on the dashboard need a CSRF token.
