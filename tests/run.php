<?php
// End-to-end tests:  php tests/run.php
// Copies the app to a temporary folder, runs it with the launcher's router and talks to it over HTTP.
// To test on MySQL, set ATTENDANCE_DB_DSN, _DB_USER and _DB_PASS to an EMPTY test database.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$temp = sys_get_temp_dir() . '/attendance-test-' . bin2hex(random_bytes(4));
$failures = $checks = 0;

function copy_tree(string $from, string $to): void
{
    if (is_file($from)) {
        copy($from, $to);
        return;
    }
    mkdir($to, 0700, true);
    foreach (array_diff(scandir($from), ['.', '..']) as $name) {
        copy_tree("$from/$name", "$to/$name");
    }
}

function delete_tree(string $path): void
{
    foreach (array_diff(scandir($path), ['.', '..']) as $name) {
        is_dir("$path/$name") ? delete_tree("$path/$name") : unlink("$path/$name");
    }
    rmdir($path);
}

function check(string $what, bool $ok, mixed $detail = ''): void
{
    global $failures, $checks;
    $checks++;
    if (!$ok) {
        $failures++;
        echo "FAIL  $what  " . substr(is_string($detail) ? $detail : json_encode($detail), 0, 400) . "\n";
    }
}

/** A tiny browser with one cookie. */
final class Client
{
    public string $cookie = '';
    public string $csrf = '';
    public array $headers = [];
    public int $status = 0;

    public function __construct(private string $base)
    {
    }

    public function send(string $method, string $path, string $body = '', array $headers = []): string
    {
        if ($this->cookie !== '') {
            $headers[] = 'Cookie: ' . $this->cookie;
        }
        $curl = curl_init($this->base . $path);
        $this->headers = [];
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HEADERFUNCTION => function ($curl, string $line): int {
                $this->headers[] = trim($line);
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $response = (string) curl_exec($curl);
        $this->status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        foreach ($this->headers as $header) {
            if (preg_match('/^Set-Cookie: (attendance_session=[^;]*)/i', $header, $match)) {
                $this->cookie = $match[1];
            }
        }
        if (preg_match('/name="csrf(?:-token)?" (?:value|content)="([^"]+)"/', $response, $match)) {
            $this->csrf = $match[1];
        }
        return $response;
    }

    public function get(string $path): string
    {
        return $this->send('GET', $path);
    }

    public function form(string $path, array $fields): string
    {
        return $this->send('POST', $path, http_build_query($fields + ['csrf' => $this->csrf]));
    }

    public function json(string $path, array $data): array
    {
        $body = $this->send('POST', $path, json_encode((object) $data), ['Content-Type: application/json', 'X-CSRF-Token: ' . $this->csrf]);
        return json_decode($body, true) ?? ['raw' => $body];
    }

    public function header(string $name): string
    {
        foreach ($this->headers as $header) {
            if (stripos($header, "$name:") === 0) {
                return trim(substr($header, strlen($name) + 1));
            }
        }
        return '';
    }
}

mkdir("$temp/www/QR", 0700, true);
mkdir("$temp/data");
foreach (['api', 'assets', 'bin', 'src'] as $folder) {
    copy_tree("$root/$folder", "$temp/www/QR/$folder");
}
foreach (glob("$root/*.php") as $page) {
    if (basename($page) !== 'config.local.php') {
        copy($page, "$temp/www/QR/" . basename($page));
    }
}
copy("$root/launcher/router.php", "$temp/www/router.php");

$probe = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
putenv("ATTENDANCE_DATA_DIR=$temp/data");
$php = [PHP_BINARY];
if (php_ini_loaded_file()) {
    array_push($php, '-c', php_ini_loaded_file());
}
$log = ['file', "$temp/server.log", 'a'];
$server = proc_open([...$php, '-S', "0.0.0.0:$port", '-t', "$temp/www", "$temp/www/router.php"], [['pipe', 'r'], $log, $log], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100_000);
}

try {
    $local = "http://127.0.0.1:$port";
    $admin = new Client($local);
    $phone = new Client($local);

    foreach (['/', '/QR', '/QR/'] as $address) {
        $phone->get($address);
        check("$address opens the app", $phone->header('Location') === '/QR/index.php', $phone->headers);
    }

    // --- Setup and sign-in
    $admin->get('/QR/index.php');
    check('no account yet: index sends to setup', $admin->header('Location') === 'setup.php', $admin->headers);
    $admin->get('/QR/setup.php');
    check('setup opens', $admin->status === 200, $admin->headers);
    $page = $admin->form('/QR/setup.php', ['username' => 'teacher', 'password' => 'short', 'confirm' => 'short']);
    check('short password refused', str_contains($page, 'at least 10 characters.'), $page);
    $old = $admin->cookie;
    $admin->form('/QR/setup.php', ['username' => 'teacher', 'password' => 'correct horse 1', 'confirm' => 'correct horse 1', 'demo' => '1']);
    check('account created', $admin->header('Location') === 'index.php', $admin->headers);
    check('session id changes at sign-in', $admin->cookie !== $old);
    $cookie = $admin->header('Set-Cookie');
    check('cookie is HttpOnly and SameSite=Strict', stripos($cookie, 'HttpOnly') && stripos($cookie, 'SameSite=Strict'), $cookie);
    $page = $admin->get('/QR/index.php');
    check('dashboard opens', $admin->status === 200 && str_contains($page, 'teacher'), $page);
    check('strict content policy, no inline code', str_contains($admin->header('Content-Security-Policy'), "script-src 'self'") && !preg_match('/style="|onclick=|<script>/', $page));
    check('security headers', $admin->header('X-Frame-Options') === 'DENY' && $admin->header('X-Content-Type-Options') === 'nosniff' && $admin->header('X-Powered-By') === '');
    check('no CORS header', $admin->header('Access-Control-Allow-Origin') === '');
    $phone->get('/QR/setup.php');
    check('setup cannot run twice', $phone->header('Location') === 'login.php', $phone->headers);

    // --- Everything else needs signing in
    foreach (['get_state', 'get_token', 'get_ip', 'export'] as $name) {
        $phone->get("/QR/api/$name.php");
        check("$name needs sign-in", $phone->status === 401, $phone->headers);
    }
    foreach (['mark_attendance', 'reset_attendance', 'students'] as $name) {
        $phone->json("/QR/api/$name.php", []);
        check("$name needs sign-in", $phone->status === 401, $phone->headers);
    }
    $phone->get('/QR/account.php');
    check('account needs sign-in', $phone->header('Location') === 'login.php', $phone->headers);
    $good = $admin->csrf;
    $admin->csrf = 'wrong';
    $admin->json('/QR/api/reset_attendance.php', []);
    check('wrong CSRF token refused', $admin->status === 403, $admin->headers);
    $admin->csrf = $good;
    $admin->get('/QR/api/reset_attendance.php');
    check('reset by link (GET) refused', $admin->status === 405, $admin->headers);
    $admin->send('POST', '/QR/api/students.php', '{}', ['Content-Type: text/plain', 'X-CSRF-Token: ' . $good]);
    check('other content types refused', $admin->status === 415, $admin->headers);

    // --- Admin only on this computer
    $lan = array_values(array_filter(gethostbynamel(gethostname()) ?: [], fn ($ip) => !str_starts_with($ip, '127.')))[0] ?? null;
    if ($lan) {
        $far = new Client("http://$lan:$port");
        foreach (['index', 'login', 'account', 'api/get_state', 'api/get_token'] as $name) {
            $far->get("/QR/$name.php");
            check("$name refused from the network", $far->status === 403, $far->headers);
        }
        $page = $far->get('/QR/checkin.php');
        check('check-in page opens from the network', $far->status === 200 && str_contains($page, 'Expired'), $page);
    } else {
        echo "SKIP  network checks: this PC has no network address\n";
    }
    $admin->send('GET', '/QR/index.php', '', ['Host: evil.example']);
    check('other host names refused', $admin->status === 403, $admin->headers);

    // --- Files that must not be served
    foreach (['/QR/src/db.php', '/QR/src/security.php', '/QR/bin/reset-password.php', '/router.php', '/QR/config.example.php',
        '/QR/.htaccess', '/QR/..%2f..%2fdata/attendance.sqlite', '/QR/api/', '/QR/assets/', '/QR/SRC/db.php',
        '/QR/index.php/x', '/QR/assets/..%5csrc%5cdb.php', '/QR/assets/../src/db.php'] as $path) {
        $page = $phone->get($path);
        check("$path is not served", $phone->status === 404 && $page === 'Not found', $phone->headers);
    }
    foreach (['app.js', 'checkin.js', 'qrcode.js', 'style.css', 'checkin.css', 'fonts.css', 'boxicons.css', 'fonts/boxicons.woff2'] as $asset) {
        $phone->get("/QR/assets/$asset");
        check("$asset is served", $phone->status === 200);
    }

    // --- Student check-in
    $state = json_decode($admin->get('/QR/api/get_state.php'), true);
    check('137 demo students', count($state['students'] ?? []) === 137, $state);
    $token = fn (): string => json_decode($admin->get('/QR/api/get_token.php'), true)['token'];
    $checkIn = fn (array $data): array => $phone->json('/QR/api/qr_checkin.php', $data);
    $r = $checkIn(['computer_number' => '2023000001', 'token' => 'guess']);
    check('made-up token refused', $phone->status === 403, $r);
    $r = $checkIn(['computer_number' => '2023000001', 'token' => ['x']]);
    check('token of the wrong type refused', $phone->status === 403, $r);
    $r = $checkIn(['computer_number' => '2023000001', 'token' => $token()]);
    check('check-in with token (Android app)', $r['success'] ?? false, $r);
    $r = $checkIn(['computer_number' => '2023000001', 'token' => $token()]);
    check('second check-in refused', $phone->status === 409, $r);
    $r = $checkIn(['computer_number' => "' OR 1=1 --", 'token' => $token()]);
    check('SQL injection refused', $phone->status === 400, $r);
    $r = $checkIn(['computer_number' => '9999999999', 'token' => $token()]);
    check('unknown number refused', $phone->status === 404, $r);

    $page = $phone->get('/QR/checkin.php?token=' . $token());
    preg_match('/data-ticket="([^"]+)"/', $page, $match);
    $ticket = $match[1] ?? '';
    check('valid QR code opens the form', $ticket !== '', $page);
    $page = $phone->get('/QR/checkin.php?token=%3Cscript%3E');
    check('bad QR code does not', str_contains($page, 'Expired') && !str_contains($page, 'data-ticket') && !str_contains($page, '<script>'), $page);
    $r = $checkIn(['computer_number' => '2023000002', 'ticket' => $ticket]);
    check('check-in with ticket (web page)', $r['success'] ?? false, $r);
    foreach ([(time() + 9999) . strstr($ticket, '.'), 'x', '.', $ticket . 'x', (time() - 5) . strstr($ticket, '.')] as $bad) {
        $r = $checkIn(['computer_number' => '2023000003', 'ticket' => $bad]);
        check("forged ticket $bad refused", $phone->status === 403, $r);
    }
    if ($lan) {
        $r = $far->json('/QR/api/qr_checkin.php', ['computer_number' => '2023000003', 'ticket' => $ticket]);
        check('ticket of another phone refused', $far->status === 403, $r);
    }

    // --- Students and reports
    $students = fn (array $data): array => $admin->json('/QR/api/students.php', $data);
    $r = $admin->json('/QR/api/mark_attendance.php', ['computer_number' => '2023000004']);
    check('manual check-in', $r['success'] ?? false, $r);
    $r = $students(['action' => 'add', 'computer_number' => '2024000001', 'name' => "  Chanda   O'Brien-Múlenga "]);
    check('add student', $r['success'] ?? false, $r);
    $r = $students(['action' => 'add', 'computer_number' => '2024000001', 'name' => 'Someone Else']);
    check('duplicate computer number refused', $admin->status === 409, $r);
    $r = $students(['action' => 'add', 'computer_number' => '2024000002', 'name' => '<img src=x onerror=alert(1)>']);
    check('HTML in a name refused', $admin->status === 400, $r);
    $r = $students(['action' => 'import', 'csv' => "\u{FEFF}Student ID,Computer No,Name\r\nI-1,2025000001,\"Banda, Mary\"\r\nI-2,12,Bad Number\r\nI-1,2025000001,Again\r\n\r\nI-3,2025000003,=HYPERLINK\r\n"]);
    check('import', str_starts_with($r['message'] ?? '', '1 added, 1 already') && count($r['problems']) === 2, $r);
    $r = $students(['action' => 'import', 'csv' => "J-1;2026000001;Phiri John\nJ-2;2026000002;Zulu Ann"]);
    check('import with semicolons, no header', str_starts_with($r['message'] ?? '', '2 added'), $r);
    $r = $students(['action' => 'import', 'csv' => "Computer Number,Surname,First Name\r\n2027000001,Banda,Grace\r\n2027000002,Zulu,Ann\r\n"]);
    check('import without student IDs', str_starts_with($r['message'] ?? '', '2 added') && !$r['problems'], $r);
    $r = $students(['action' => 'import', 'csv' => "2027000003,Phiri,John\n2027000004,Tembo Ruth"]);
    check('import number first, no header', str_starts_with($r['message'] ?? '', '2 added') && !$r['problems'], $r);

    $state = json_decode($admin->get('/QR/api/get_state.php'), true);
    $names = array_column($state['students'], 'name', 'computer_number');
    check('name cleaned and kept', ($names['2024000001'] ?? '') === "Chanda O'Brien-Múlenga", $names['2024000001'] ?? 'missing');
    check('surname and first name joined', ($names['2027000001'] ?? '') === 'Banda Grace' && ($names['2027000003'] ?? '') === 'Phiri John', $names);
    $present = array_values(array_filter($state['students'], fn ($s) => $s['present']));
    check('other CSV columns ignored', ($names['2025000001'] ?? '') === 'Banda, Mary' && ($names['2026000001'] ?? '') === 'Phiri John', $names);
    check('three present', count($present) === 3, $present);
    check('time is right', abs(($present[0]['timestamp'] ?? 0) / 1000 - time()) < 120, $present);
    $csv = $admin->get('/QR/api/export.php?date=' . $state['date']);
    check('export', substr_count($csv, ',Present,') === 3 && str_contains($admin->header('Content-Disposition'), $state['date']), $csv);
    $r = json_decode($admin->get('/QR/api/semester.php'), true);
    $attended = array_filter($r['students'] ?? [], fn ($s) => $s['attended'] === [$state['date']]);
    check('semester report', ($r['days'] ?? null) === [$state['date']] && count($attended) === 3 && count($r['students']) === count($state['students']), $r);
    $csv = $admin->get('/QR/api/export.php?semester=1');
    check('semester export', substr_count($csv, ',1,0,1,100.0%,Present') === 3 && str_contains($admin->header('Content-Disposition'), 'semester'), $csv);
    $r = $admin->json('/QR/api/semester.php', ['start' => '2020-01-15']);
    check('semester start changed', ($r['start'] ?? '') === '2020-01-15' && $r['end'] === '2020-06-14' && $r['days'] === [], $r);
    $admin->json('/QR/api/semester.php', ['start' => '2020-02-31']);
    check('impossible semester start refused', $admin->status === 400, $admin->headers);
    $admin->get('/QR/api/export.php?date=2026-02-31');
    check('impossible date refused', $admin->status === 400, $admin->headers);
    $past = json_decode($admin->get('/QR/api/get_state.php?date=2020-01-01'), true);
    check('other day is empty', !array_filter($past['students'], fn ($s) => $s['present']));

    $r = $students(['action' => 'delete', 'id' => array_column($state['students'], 'id', 'computer_number')['2023000001']]);
    check('delete student', $r['success'] ?? false, $r);
    $r = $admin->json('/QR/api/reset_attendance.php', []);
    check('reset removes the 2 left (delete removed 1)', str_contains($r['message'] ?? '', '(2 removed)'), $r);
    $r = json_decode($admin->get('/QR/api/get_ip.php'), true);
    check('addresses for phones', !$lan || str_ends_with($r['addresses'][0]['url'] ?? '', ":$port/QR/checkin.php"), $r);

    // --- Password, sign-out, rate limits
    $other = new Client($local);
    $other->get('/QR/login.php');
    $page = $other->form('/QR/login.php', ['username' => 'teacher', 'password' => 'wrong password']);
    check('wrong password refused', str_contains($page, 'Wrong username or password'), $page);
    $other->form('/QR/login.php', ['username' => 'teacher', 'password' => 'correct horse 1']);
    check('sign in', $other->header('Location') === 'index.php', $other->headers);
    $admin->get('/QR/account.php');
    $page = $admin->form('/QR/account.php', ['current' => 'correct horse 1', 'password' => 'new password 22', 'confirm' => 'new password 22']);
    check('change password', str_contains($page, 'Password changed'), $page);
    $admin->get('/QR/index.php');
    check('still signed in here', $admin->status === 200, $admin->headers);
    $other->get('/QR/api/get_state.php');
    check('other session signed out', $other->status === 401, $other->headers);

    $process = proc_open([...$php, "$temp/www/QR/bin/reset-password.php", 'teacher'], [['pipe', 'r'], $log, ['pipe', 'w']], $io);
    fwrite($io[0], "third password 3\n");
    fclose($io[0]);
    $output = stream_get_contents($io[2]);
    check('reset forgotten password', proc_close($process) === 0, $output);
    $admin->get('/QR/index.php');
    check('password reset signs everyone out', $admin->header('Location') === 'login.php', $admin->headers);

    $admin->get('/QR/login.php');
    $admin->form('/QR/login.php', ['username' => 'teacher', 'password' => 'third password 3']);
    check('sign in with the reset password', $admin->header('Location') === 'index.php', $admin->headers);
    $admin->get('/QR/index.php');
    $admin->form('/QR/logout.php', []);
    $admin->get('/QR/index.php');
    check('signed out', $admin->header('Location') === 'login.php', $admin->headers);

    $other->get('/QR/login.php');
    for ($i = 0; $i < 12; $i++) {
        $other->form('/QR/login.php', ['username' => 'teacher', 'password' => "guess number $i"]);
    }
    check('password guessing is stopped', $other->status === 429 && (int) $other->header('Retry-After') > 0, $other->headers);
    for ($i = 0; $i < 130 && $phone->status !== 429; $i++) { // 130: the count restarts every minute
        $checkIn(['computer_number' => '2023000009', 'token' => 'guess']);
    }
    check('check-in flooding is stopped', $phone->status === 429, $phone->headers);

    // --- Semester report
    $admin->get('/QR/api/semester.php');
    check('semester report needs sign-in', $admin->status === 401, $admin->headers);
    mkdir("$temp/term");
    file_put_contents("$temp/term.php", '<?php require $argv[1];
        add_student(["2023000001", "Banda Grace"]); add_student(["2023000002", "Zulu Ann"]);
        foreach ([[1, "2025-08-31"], [1, "2025-09-30"], [2, "2025-09-30"], [1, "2025-11-03"], [1, "2026-02-27"], [2, "2026-02-28"]] as $v) {
            query("INSERT INTO attendance (student_id, scan_timestamp, date_marked) VALUES (?, 1, ?)", $v);
        }
        $first = semester(); set_setting("semester_start", "2025-09-30"); $r = semester_report(); set_setting("semester_start", "2025-09-01");
        echo json_encode([$first, $r["start"], $r["end"], $r["days"], array_column($r["students"], "attended", "name"), semester()]);');
    $env = ['ATTENDANCE_DATA_DIR' => "$temp/term", 'ATTENDANCE_DB_DSN' => ''] + getenv();
    $process = proc_open([...$php, "$temp/term.php", "$temp/www/QR/src/bootstrap.php"], [['pipe', 'r'], ['pipe', 'w'], $log], $io, null, $env);
    $output = stream_get_contents($io[1]);
    proc_close($process);
    check('semester counts only its 5 months', json_decode($output, true) === [
        ['start' => '2025-08-31', 'end' => '2026-01-30'], '2025-09-30', '2026-02-27', ['2025-09-30', '2025-11-03', '2026-02-27'],
        ['Banda Grace' => ['2025-09-30', '2025-11-03', '2026-02-27'], 'Zulu Ann' => ['2025-09-30']],
        ['start' => '2025-09-01', 'end' => '2026-01-31']], $output);

    // --- A database from version 1, which had a student ID column
    mkdir("$temp/old");
    $old = new PDO("sqlite:$temp/old/attendance.sqlite");
    $old->exec("CREATE TABLE settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(200) NOT NULL);
        INSERT INTO settings VALUES ('app_key', 'keep-me'), ('schema_version', '1');
        CREATE TABLE students (id INTEGER PRIMARY KEY AUTOINCREMENT, student_id VARCHAR(20) NOT NULL UNIQUE,
            computer_number VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL);
        INSERT INTO students VALUES (3, 'A', '2023000001', 'Banda Grace'), (7, 'B', '2023000002', 'Zulu Ann');
        CREATE TABLE attendance (id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL, scan_timestamp BIGINT NOT NULL,
            date_marked DATE NOT NULL, FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE);
        INSERT INTO attendance VALUES (1, 7, 1000, '2026-01-02')");
    $old = null;
    file_put_contents("$temp/upgrade.php", '<?php require $argv[1]; echo json_encode([
        query("SELECT * FROM students ORDER BY id")->fetchAll(), add_student(["2023000003", "New One"]), add_student(["2023000003", "Again"]),
        array_column(students_on("2026-01-02"), "present", "name"), query("SELECT value FROM settings ORDER BY name")->fetchAll(PDO::FETCH_COLUMN),
        query("DELETE FROM students WHERE id = 7")->rowCount(), (int) query("SELECT COUNT(*) FROM attendance")->fetchColumn()]);');
    $env = ['ATTENDANCE_DATA_DIR' => "$temp/old", 'ATTENDANCE_DB_DSN' => ''] + getenv();
    $process = proc_open([...$php, "$temp/upgrade.php", "$temp/www/QR/src/bootstrap.php"], [['pipe', 'r'], ['pipe', 'w'], $log], $io, null, $env);
    $output = stream_get_contents($io[1]);
    proc_close($process);
    check('old database upgraded, nothing lost', json_decode($output, true) === [
        [['id' => 3, 'computer_number' => '2023000001', 'name' => 'Banda Grace'], ['id' => 7, 'computer_number' => '2023000002', 'name' => 'Zulu Ann']],
        true, false, ['Banda Grace' => false, 'New One' => false, 'Zulu Ann' => true], ['keep-me', '2'], 1, 0], $output);

    $errors = is_file("$temp/data/php-error.log") ? file("$temp/data/php-error.log") : [];
    check('no PHP errors or warnings', !preg_grep('/Failed sign-in|^\s*$/', $errors, PREG_GREP_INVERT), $errors);
} finally {
    proc_terminate($server);
    proc_close($server);
    delete_tree($temp);
}

echo $failures ? "$failures of $checks checks failed\n" : "All $checks checks passed\n";
exit($failures ? 1 : 0);
