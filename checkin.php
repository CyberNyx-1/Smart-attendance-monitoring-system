<?php
// Where the QR code leads. A valid code earns this phone a ticket, so the student can type in peace.
require __DIR__ . '/src/bootstrap.php';

$token = $_GET['token'] ?? '';
$valid = is_string($token) && is_valid_qr_token($token);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartAttendance - Check In</title>
    <meta name="description" content="Mark your attendance by entering your computer number">
    <link rel="icon" href="assets/favicon.ico">
    <link rel="stylesheet" href="assets/boxicons.css">
    <link rel="stylesheet" href="assets/checkin.css">
</head>
<body>
    <div class="checkin-container">
        <div class="checkin-header">
            <div class="checkin-logo">
                <i class='bx bx-qr-scan'></i>
                SmartAttendance
            </div>
            <h1>Mark Your Attendance</h1>
        </div>

        <div class="checkin-card">
<?php if ($valid): ?>
            <div class="icon-circle">
                <i class='bx bx-user-check'></i>
            </div>
            <h2>Student Check-In</h2>
            <p class="subtitle">Enter your 10-digit computer number to mark yourself as present</p>

            <form id="checkinForm" data-ticket="<?= e(make_ticket()) ?>">
                <div class="form-group">
                    <label for="compNumber">Computer Number</label>
                    <input type="text" id="compNumber" placeholder="e.g. 2023555227" maxlength="10"
                        inputmode="numeric" autocomplete="off" autofocus>
                    <p class="form-hint">Must be exactly 10 digits</p>
                </div>
                <button type="submit" class="btn-checkin" id="submitBtn">
                    <i class='bx bx-check-circle'></i> Mark Present
                </button>
            </form>

            <div class="result-message" id="resultMessage" role="status">
                <i id="resultIcon"></i>
                <h3 id="resultTitle"></h3>
                <p id="resultText"></p>
            </div>
<?php else: ?>
            <div class="expired-overlay">
                <i class='bx bx-error-circle'></i>
                <h2>QR Code Expired</h2>
                <p>Please scan the new QR code displayed on the projector screen.</p>
            </div>
<?php endif ?>
        </div>

        <div class="checkin-footer">
            Powered by <span>SmartAttendance</span> &bull; University of Zambia
        </div>
    </div>
<?php if ($valid): ?>
    <script src="assets/checkin.js"></script>
<?php endif ?>
</body>
</html>
