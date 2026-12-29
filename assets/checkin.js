'use strict';

const form = document.getElementById('checkinForm');
const input = document.getElementById('compNumber');
const button = document.getElementById('submitBtn');
const result = document.getElementById('resultMessage');

input.addEventListener('input', () => {
    input.value = input.value.replace(/\D/g, '');
});

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!/^\d{10}$/.test(input.value)) {
        showResult(false, 'Computer number must be exactly 10 digits.');
        return;
    }

    button.disabled = true;
    try {
        const response = await fetch('api/qr_checkin.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ computer_number: input.value, ticket: form.dataset.ticket }),
        });
        const data = await response.json();
        showResult(data.success, data.message);
        if (data.success) {
            form.hidden = true;
        }
    } catch {
        showResult(false, 'Could not connect to the server. Make sure you are on the classroom Wi-Fi.');
    }
    button.disabled = false;
});

function showResult(success, message) {
    document.getElementById('resultIcon').className = success ? 'bx bx-check-circle' : 'bx bx-error-circle';
    document.getElementById('resultTitle').textContent = success ? 'Success!' : 'Error';
    document.getElementById('resultText').textContent = message;
    result.className = 'result-message show ' + (success ? 'success' : 'error');
}
