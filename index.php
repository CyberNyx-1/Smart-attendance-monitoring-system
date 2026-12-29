<?php
require __DIR__ . '/src/bootstrap.php';
$user = require_admin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartAttendanceApp</title>
    <meta name="description" content="Dynamic QR Code Student Tracking System">
    
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="icon" href="assets/favicon.ico">
    <link rel="stylesheet" href="assets/boxicons.css">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar">
            <div class="logo">
                <i class='bx bx-qr-scan'></i>
                <span>SmartAttendance</span>
            </div>
            
            <ul class="nav-links">
                <li class="active" data-view="dashboard" tabindex="0" role="button">
                    <i class='bx bx-grid-alt'></i>
                    <span>Dashboard</span>
                </li>
                <li data-view="students" tabindex="0" role="button">
                    <i class='bx bx-user'></i>
                    <span>Students</span>
                </li>
                <li data-view="simulator" tabindex="0" role="button">
                    <i class='bx bx-mobile-alt'></i>
                    <span>Scan Simulator</span>
                </li>
                <li data-view="manual" tabindex="0" role="button">
                    <i class='bx bxs-keyboard'></i>
                    <span>Manual Check-in</span>
                </li>
                <li data-view="reports" tabindex="0" role="button">
                    <i class='bx bx-bar-chart-alt-2'></i>
                    <span>Reports</span>
                </li>
            </ul>
            
            <div class="sidebar-footer">
                <div class="user-info">
                    <div class="user-avatar">
                        <i class='bx bx-user-circle'></i>
                    </div>
                    <div class="user-details">
                        <h4><?= e($user['username']) ?></h4>
                        <p>Lecturer</p>
                    </div>
                </div>
                <div class="user-links">
                    <a href="account.php">Password</a>
                    <form method="post" action="logout.php"><?= csrf_input() ?><button>Sign out</button></form>
                </div>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="main-content">
            <header class="top-header">
                <div>
                    <h1>Classroom Attendance Monitoring System</h1>
                    <p class="subtitle">Real-time student tracking via dynamic QR codes</p>
                </div>
                <div class="header-actions">
                    <button id="resetBtn" class="btn btn-outline">
                        <i class='bx bx-reset'></i> Reset Attendance
                    </button>
                    <div class="date-display" id="currentDate"></div>
                </div>
            </header>

            <div id="notice" class="notice hidden" role="status"></div>

            <!-- Dashboard View -->
            <div class="view active-view" id="dashboard-view">
                <div class="dashboard-grid">
                    
                    <!-- QR Code Section -->
                    <div class="glass-card qr-section">
                        <div class="card-header">
                            <h2>Dynamic QR Code</h2>
                            <span class="live-badge"><span class="dot"></span> Live</span>
                        </div>
                        <div class="qr-container">
                            <div class="qr-wrapper">
                                <div id="qrcodeCanvas"></div>
                            </div>
                            
                            <div class="timer-container">
                                <p>Refreshing in: <strong id="refreshTimer">-</strong>s</p>
                                <div class="progress-bar">
                                    <div class="progress-fill" id="progressFill"></div>
                                </div>
                            </div>
                            <div class="input-group address-picker">
                                <label for="addressSelect">Phones connect to</label>
                                <select id="addressSelect"></select>
                                <small>If phones cannot open the code, pick the address of the Wi-Fi or hotspot they use.</small>
                            </div>
                        </div>
                    </div>

                    <!-- Stats Section -->
                    <div class="stats-section">
                        <div class="stats-grid">
                            <div class="glass-card stat-card">
                                <div class="stat-icon"><i class='bx bx-group'></i></div>
                                <div class="stat-info">
                                    <h3>Total Students</h3>
                                    <p id="totalStudents">0</p>
                                </div>
                            </div>
                            <div class="glass-card stat-card success">
                                <div class="stat-icon"><i class='bx bx-check-circle'></i></div>
                                <div class="stat-info">
                                    <h3>Present</h3>
                                    <p id="presentCount">0</p>
                                </div>
                            </div>
                            <div class="glass-card stat-card danger">
                                <div class="stat-icon"><i class='bx bx-x-circle'></i></div>
                                <div class="stat-info">
                                    <h3>Absent</h3>
                                    <p id="absentCount">0</p>
                                </div>
                            </div>
                            <div class="glass-card stat-card info">
                                <div class="stat-icon"><i class='bx bx-pie-chart-alt-2'></i></div>
                                <div class="stat-info">
                                    <h3>Attendance Rate</h3>
                                    <p id="attendanceRate">0%</p>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Scans -->
                        <div class="glass-card recent-scans">
                            <div class="card-header">
                                <h2>Recent Check-ins</h2>
                                <button class="btn-text" id="viewAllBtn">View All</button>
                            </div>
                            <div class="scans-list" id="recentScansList">
                                <div class="empty-state">No check-ins yet.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Students View -->
            <div class="view" id="students-view">
                <div class="glass-card full-height">
                    <div class="card-header">
                        <h2 id="studentDirectoryTitle">Student Directory</h2>
                        <button id="importBtn" class="btn btn-outline"><i class='bx bx-upload'></i> Import CSV</button>
                        <input type="file" id="importFile" accept=".csv,text/csv" class="hidden">
                        <div class="search-box">
                            <i class='bx bx-search'></i>
                            <input type="text" id="studentSearch" placeholder="Search students...">
                        </div>
                    </div>
                    <form id="addStudentForm" class="add-student">
                        <input id="newComputerNumber" placeholder="Computer No. (10 digits)" aria-label="Computer number" maxlength="10" inputmode="numeric" pattern="\d{10}" required>
                        <input id="newName" placeholder="Full name" aria-label="Full name" maxlength="100" required>
                        <button class="btn btn-primary"><i class='bx bx-plus'></i> Add</button>
                    </form>
                    <p class="text-muted import-hint">CSV columns: computer number and name (or surname and first name).</p>
                    <div class="table-container">
                        <table class="students-table">
                            <thead>
                                <tr>
                                    <th>Computer No.</th>
                                    <th>Name</th>
                                    <th>Status</th>
                                    <th>Time</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="studentsTableBody">
                                <!-- Populated dynamically -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Simulator View -->
            <div class="view" id="simulator-view">
                <div class="simulator-container">
                    <div class="glass-card phone-simulator">
                        <div class="phone-header">
                            <div class="notch"></div>
                        </div>
                        <div class="phone-screen">
                            <h3>QR Scanner</h3>
                            <p>Try the student check-in with the current QR code.</p>
                            
                            <div class="simulator-form">
                                <div class="input-group">
                                    <label for="simStudentSelect">Select Student</label>
                                    <select id="simStudentSelect">
                                        <!-- Populated dynamically -->
                                    </select>
                                </div>
                                <div class="input-group">
                                    <label for="simTokenInput">QR Token</label>
                                    <input type="text" id="simTokenInput" readonly>
                                    <small>Filled in with the live token</small>
                                </div>
                                <button id="simulateScanBtn" class="btn btn-primary btn-block">
                                    <i class='bx bx-scan'></i> Scan QR Code
                                </button>
                            </div>
                            
                            <div id="scanResult" class="scan-result hidden" role="status"></div>
                        </div>
                        <div class="phone-footer"></div>
                    </div>
                </div>
            </div>

            <!-- Manual Check-in View -->
            <div class="view" id="manual-view">
                <div class="glass-card centered-card">
                    <h2><i class='bx bxs-keyboard'></i> Manual Check-in</h2>
                    <p class="text-muted">Enter the 10-digit computer number if the QR scan has failed.</p>
                    <form id="manualForm">
                        <div class="input-group">
                            <label for="computerNumberInput">Computer Number (10 digits)</label>
                            <input type="text" id="computerNumberInput" class="number-input" placeholder="e.g. 2023555227" maxlength="10" inputmode="numeric" autocomplete="off">
                        </div>
                        <button id="manualCheckinBtn" class="btn btn-primary btn-block">
                            <i class='bx bx-check'></i> Mark Present
                        </button>
                    </form>
                    <div id="manualResult" class="scan-result hidden" role="status"></div>
                </div>
            </div>

            <!-- Reports View -->
            <div class="view" id="reports-view">
                <div class="report-tabs">
                    <button id="dailyTab" class="btn btn-primary" aria-pressed="true">Daily</button>
                    <button id="semesterTab" class="btn btn-outline" aria-pressed="false">Semester, by student</button>
                </div>
                <div class="glass-card full-height" id="dailyReport">
                    <div class="card-header">
                        <h2>Attendance Report</h2>
                        <div class="report-actions">
                            <input type="date" id="reportDate" aria-label="Report date">
                            <a id="exportLink" class="btn btn-outline" href="api/export.php"><i class='bx bx-download'></i> Export CSV</a>
                        </div>
                    </div>
                    <div class="stats-grid report-stats">
                        <div class="glass-card stat-card success">
                            <div class="stat-icon"><i class='bx bx-user-check'></i></div>
                            <div class="stat-info"><h3>Present</h3><p id="reportPresent">0</p></div>
                        </div>
                        <div class="glass-card stat-card danger">
                            <div class="stat-icon"><i class='bx bx-user-x'></i></div>
                            <div class="stat-info"><h3>Absent</h3><p id="reportAbsent">0</p></div>
                        </div>
                    </div>

                    <h3>Attendance rate: <span id="reportRate">0%</span></h3>
                    <div class="progress-bar report-bar"><div id="reportProgressBar" class="progress-fill"></div></div>

                    <h3>Absent students</h3>
                    <div class="table-container">
                        <table class="students-table">
                            <thead>
                                <tr>
                                    <th>Computer No.</th>
                                    <th>Name</th>
                                </tr>
                            </thead>
                            <tbody id="missingStudentsTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="glass-card full-height hidden" id="semesterReport">
                    <div class="card-header">
                        <h2>Semester Report</h2>
                        <div class="report-actions">
                            <label for="semesterStart">Starts on</label>
                            <input type="date" id="semesterStart">
                            <a class="btn btn-outline" href="api/export.php?semester=1"><i class='bx bx-download'></i> Export CSV</a>
                        </div>
                    </div>
                    <p id="semesterPeriod"></p>
                    <p class="text-muted import-hint">A class day is any day on which at least one student checked in.</p>

                    <div id="semesterList">
                        <div class="search-box semester-search">
                            <i class='bx bx-search'></i>
                            <input type="text" id="semesterSearch" placeholder="Search students..." aria-label="Search students">
                        </div>
                        <div class="table-container">
                            <table class="students-table">
                                <thead>
                                    <tr>
                                        <th>Computer No.</th>
                                        <th>Name</th>
                                        <th>Attended</th>
                                        <th>Missed</th>
                                        <th>Rate</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="semesterTableBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div id="studentReport" class="hidden">
                        <button id="studentReportBack" class="btn btn-outline">Back to all students</button>
                        <h3 id="studentReportName"></h3>
                        <p id="studentReportSummary"></p>
                        <div class="table-container">
                            <table class="students-table">
                                <thead><tr><th>Class day</th><th>Status</th></tr></thead>
                                <tbody id="studentReportBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </main>
    </div>

    <script src="assets/qrcode.js"></script>
    <script src="assets/app.js"></script>
</body>
</html>
