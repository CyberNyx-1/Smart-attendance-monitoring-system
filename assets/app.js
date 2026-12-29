'use strict';

const STATE_REFRESH_MS = 4000;
const $ = (id) => document.getElementById(id);

const state = {
    today: '',
    students: [],   // with today's attendance
    token: '',
    tokenEndsAt: 0,
    tokenLifetime: 15,
};

// --- Server ---

/** Calls the API and returns its JSON. Throws an Error with a readable message when it fails. */
async function api(path, body) {
    const options = body === undefined ? {} : {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(body),
    };
    let response, data;
    try {
        response = await fetch('api/' + path, options);
        data = await response.json();
    } catch {
        throw new Error('Cannot reach the server. Is it still running?');
    }
    if (response.status === 401) {
        location.href = 'login.php';
    }
    if (!response.ok) {
        throw new Error(data.message);
    }
    return data;
}

// --- Small page helpers ---

let noticeTimer;
function showNotice(message, isError = false) {
    $('notice').textContent = message;
    $('notice').className = 'notice' + (isError ? ' danger' : '');
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => $('notice').classList.add('hidden'), 8000);
}

/** Creates an element. Text goes in as text, never as HTML, so names cannot inject code. */
function el(tag, className = '', ...children) {
    const node = document.createElement(tag);
    node.className = className;
    node.append(...children);
    return node;
}

function row(...cells) {
    return el('tr', '', ...cells.map((cell) => (cell instanceof HTMLTableCellElement ? cell : el('td', '', cell))));
}

function showResult(box, success, message) {
    box.className = 'scan-result ' + (success ? 'success' : 'danger');
    box.replaceChildren(
        el('i', success ? 'bx bx-check-circle' : 'bx bx-error-circle'),
        el('h4', '', success ? 'Success!' : 'Error'),
        el('p', '', message),
    );
}

/** Runs an action with its button switched off, so a double click cannot send it twice. */
async function withButton(button, action) {
    button.disabled = true;
    try {
        await action();
    } finally {
        button.disabled = false;
    }
}

const formatTime = (timestamp) => (timestamp ? new Date(timestamp).toLocaleTimeString() : '-');

function attendanceNumbers(students) {
    const present = students.filter((s) => s.present).length;
    const rate = students.length ? ((present / students.length) * 100).toFixed(1) : '0';
    return { present, absent: students.length - present, rate: rate + '%' };
}

// --- Attendance ---

async function refreshState() {
    const data = await api('get_state.php');
    const changed = JSON.stringify(data.students) !== JSON.stringify(state.students);
    const newDay = data.today !== state.today;
    state.students = data.students;
    state.today = data.today;
    if (newDay) {
        $('reportDate').max = data.today;
        $('reportDate').value = data.today;
        $('currentDate').textContent = new Date(data.today + 'T12:00').toLocaleDateString('en-US',
            { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
    }
    if (changed || newDay) {
        renderDashboard();
        renderStudents();
        renderSimulator();
        if ($('reportDate').value === state.today) {
            renderReport(state.students);
        }
    }
}

function renderDashboard() {
    const numbers = attendanceNumbers(state.students);
    $('totalStudents').textContent = state.students.length;
    $('presentCount').textContent = numbers.present;
    $('absentCount').textContent = numbers.absent;
    $('attendanceRate').textContent = numbers.rate;

    const recent = state.students.filter((s) => s.present).sort((a, b) => b.timestamp - a.timestamp).slice(0, 10);
    $('recentScansList').replaceChildren(...(recent.length ? recent.map((s) => {
        const initials = s.name.split(' ').map((word) => word[0]).join('').slice(0, 2);
        return el('div', 'scan-item',
            el('div', 'scan-user',
                el('div', 'scan-avatar', initials),
                el('div', 'scan-details', el('h4', '', s.name), el('p', '', s.student_id))),
            el('div', 'scan-time', formatTime(s.timestamp)));
    }) : [el('div', 'empty-state', 'No check-ins yet.')]));
}

function renderStudents() {
    const search = $('studentSearch').value.trim().toLowerCase();
    const shown = state.students.filter((s) =>
        [s.name, s.student_id, s.computer_number].some((text) => text.toLowerCase().includes(search)));

    $('studentsTableBody').replaceChildren(...shown.map((s) => {
        const badge = el('span', 'status-badge ' + (s.present ? 'present' : 'absent'),
            el('i', s.present ? 'bx bx-check' : 'bx bx-x'), s.present ? ' Present' : ' Absent');
        const remove = el('button', 'btn-delete', el('i', 'bx bx-trash'));
        remove.title = 'Delete ' + s.name;
        remove.setAttribute('aria-label', remove.title);
        remove.addEventListener('click', () => deleteStudent(s));
        return row(el('td', 'code-font', s.student_id), el('td', 'code-font', s.computer_number),
            el('strong', '', s.name), badge, formatTime(s.timestamp), remove);
    }));
    if (!shown.length) {
        showEmptyRow($('studentsTableBody'), 6,
            state.students.length ? 'Nobody matches this search.' : 'No students yet. Add them above or import a CSV file.');
    }
}

function showEmptyRow(tableBody, columns, message) {
    const cell = el('td', 'text-center text-muted', message);
    cell.colSpan = columns;
    tableBody.replaceChildren(row(cell));
}

function renderReport(students) {
    const numbers = attendanceNumbers(students);
    $('reportPresent').textContent = numbers.present;
    $('reportAbsent').textContent = numbers.absent;
    $('reportRate').textContent = numbers.rate;
    $('reportProgressBar').style.width = numbers.rate;
    $('exportLink').href = 'api/export.php?date=' + encodeURIComponent($('reportDate').value);

    const absent = students.filter((s) => !s.present);
    if (absent.length) {
        $('missingStudentsTableBody').replaceChildren(...absent.map((s) =>
            row(el('td', 'code-font', s.student_id), el('strong', '', s.name), el('td', 'code-font', s.computer_number))));
    } else {
        showEmptyRow($('missingStudentsTableBody'), 3, students.length ? 'All students are present!' : 'No students yet.');
    }
}

async function loadReport() {
    if (!$('reportDate').value) {
        $('reportDate').value = state.today;
    }
    const data = await api('get_state.php?date=' + encodeURIComponent($('reportDate').value));
    renderReport(data.students);
}

async function resetAttendance() {
    if (!confirm("Delete all of today's check-ins?")) {
        return;
    }
    showNotice((await api('reset_attendance.php', {})).message);
    await refreshState();
}

// --- Student list ---

async function addStudent(event) {
    event.preventDefault();
    await withButton(event.submitter, async () => {
        const data = await api('students.php', {
            action: 'add',
            student_id: $('newStudentId').value,
            computer_number: $('newComputerNumber').value,
            name: $('newName').value,
        });
        showNotice(data.message);
        $('addStudentForm').reset();
        $('newStudentId').focus();
        await refreshState();
    });
}

async function deleteStudent(student) {
    if (!confirm(`Delete ${student.name} and all of their attendance history?`)) {
        return;
    }
    showNotice((await api('students.php', { action: 'delete', id: student.id })).message);
    await refreshState();
}

async function importStudents() {
    const file = $('importFile').files[0];
    $('importFile').value = '';
    if (!file) {
        return;
    }
    const data = await api('students.php', { action: 'import', csv: await file.text() });
    showNotice([data.message, ...data.problems].join(' '), !data.success);
    await refreshState();
}

// --- QR code ---

async function loadAddresses() {
    const { addresses } = await api('get_ip.php');
    if (!addresses.length) {
        showNotice('This PC is not on a network, so phones cannot connect. Join the Wi-Fi or turn on Mobile Hotspot, then reload.', true);
        addresses.push({ label: 'This PC only', url: new URL('checkin.php', location.href).href });
    }
    $('addressSelect').replaceChildren(...addresses.map((a) => new Option(a.label, a.url)));
    const saved = localStorage.getItem('checkinAddress');
    if (addresses.some((a) => a.url === saved)) {
        $('addressSelect').value = saved;
    }
}

function drawQrCode() {
    const code = qrcode(0, 'M');
    code.addData($('addressSelect').value + '?token=' + encodeURIComponent(state.token));
    code.make();

    const size = code.getModuleCount();
    const scale = Math.floor(264 / size);
    const canvas = el('canvas');
    canvas.width = canvas.height = size * scale;
    const context = canvas.getContext('2d');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#006400';
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            if (code.isDark(y, x)) {
                context.fillRect(x * scale, y * scale, scale, scale);
            }
        }
    }
    $('qrcodeCanvas').replaceChildren(canvas);
}

async function refreshToken() {
    const data = await api('get_token.php');
    state.token = data.token;
    state.tokenLifetime = data.lifetime;
    state.tokenEndsAt = Date.now() + data.seconds_left * 1000;
    $('simTokenInput').value = data.token;
    drawQrCode();
}

let refreshingToken = false;
async function tick() {
    const left = Math.max(0, Math.ceil((state.tokenEndsAt - Date.now()) / 1000));
    $('refreshTimer').textContent = left;
    $('progressFill').style.width = (left / state.tokenLifetime) * 100 + '%';
    if (left === 0 && !refreshingToken) {
        refreshingToken = true;
        try {
            await refreshToken();
        } finally {
            refreshingToken = false;
        }
    }
}

// --- Simulator and manual check-in ---

function renderSimulator() {
    const selected = $('simStudentSelect').value;
    const options = state.students.map((s) =>
        new Option(`${s.name} (${s.student_id})${s.present ? ' - present' : ''}`, s.computer_number));
    $('simStudentSelect').replaceChildren(new Option('-- Select a student --', ''), ...options);
    $('simStudentSelect').value = state.students.some((s) => s.computer_number === selected) ? selected : '';
}

/** Sends a check-in and shows the outcome in the given box. */
async function checkIn(box, path, body) {
    try {
        showResult(box, true, (await api(path, body)).message);
        await refreshState();
        return true;
    } catch (error) {
        showResult(box, false, error.message);
        return false;
    }
}

async function simulateScan() {
    if (!$('simStudentSelect').value) {
        showResult($('scanResult'), false, 'Please select a student.');
        return;
    }
    await withButton($('simulateScanBtn'), () => checkIn($('scanResult'), 'qr_checkin.php',
        { computer_number: $('simStudentSelect').value, token: $('simTokenInput').value }));
}

async function manualCheckin(event) {
    event.preventDefault();
    await withButton($('manualCheckinBtn'), async () => {
        if (await checkIn($('manualResult'), 'mark_attendance.php', { computer_number: $('computerNumberInput').value.trim() })) {
            $('computerNumberInput').value = '';
        }
    });
    $('computerNumberInput').focus();
}

// --- Navigation ---

function showView(name) {
    document.querySelectorAll('.nav-links li').forEach((li) => li.classList.toggle('active', li.dataset.view === name));
    document.querySelectorAll('.view').forEach((view) => view.classList.toggle('active-view', view.id === name + '-view'));
    $('scanResult').classList.add('hidden');
    $('manualResult').classList.add('hidden');
}

// --- Start ---

/** Shows a failed action to the lecturer instead of losing it in the console. */
const guarded = (action) => async (event) => {
    try {
        await action(event);
    } catch (error) {
        showNotice(error.message, true);
    }
};

async function start() {
    document.querySelectorAll('.nav-links li').forEach((li) => {
        li.addEventListener('click', () => showView(li.dataset.view));
        li.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                showView(li.dataset.view);
            }
        });
    });
    $('viewAllBtn').addEventListener('click', () => showView('students'));
    $('resetBtn').addEventListener('click', guarded(resetAttendance));
    $('studentSearch').addEventListener('input', renderStudents);
    $('addStudentForm').addEventListener('submit', guarded(addStudent));
    $('importBtn').addEventListener('click', () => $('importFile').click());
    $('importFile').addEventListener('change', guarded(importStudents));
    $('reportDate').addEventListener('change', guarded(loadReport));
    $('simulateScanBtn').addEventListener('click', guarded(simulateScan));
    $('manualForm').addEventListener('submit', guarded(manualCheckin));
    $('addressSelect').addEventListener('change', () => {
        localStorage.setItem('checkinAddress', $('addressSelect').value);
        drawQrCode();
    });

    await guarded(refreshState)();
    await guarded(loadAddresses)();
    setInterval(guarded(tick), 1000);
    setInterval(guarded(refreshState), STATE_REFRESH_MS);
}

start();
