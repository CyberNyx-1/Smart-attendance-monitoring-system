<?php
// First run only: creates the lecturer account. There is no default password.
require __DIR__ . '/src/bootstrap.php';

if (has_users()) {
    header('Location: login.php');
    exit;
}
// Always limited to this computer, or a student on the Wi-Fi could claim the account first.
if (!is_local_request()) {
    fail(403, 'Finish the setup on the computer that runs the server, at http://localhost.');
}

start_session(); // before any output, because it sends a cookie
$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = text_field($_POST, 'username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!preg_match('/^[A-Za-z0-9._-]{3,40}\z/', $username)) {
        $error = 'Username must be 3-40 letters, digits, ".", "_" or "-".';
    } elseif ($problem = password_problem($password)) {
        $error = $problem;
    } elseif ($password !== ($_POST['confirm'] ?? null)) {
        $error = 'The two passwords are not the same.';
    } else {
        query('INSERT INTO users (username, password_hash) VALUES (?, ?)', [$username, password_hash($password, PASSWORD_DEFAULT)]);
        if (isset($_POST['demo'])) {
            add_demo_students();
        }
        sign_in(find_user($username, $password));
        header('Location: index.php');
        exit;
    }
}

page_top('Setup');
?>
<h1>Welcome</h1>
<p class="subtitle">Create the lecturer account for this computer.</p>
<?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="auth-form">
    <?= csrf_input() ?>
    <div class="input-group">
        <label for="username">Username</label>
        <input id="username" name="username" value="<?= e($username) ?>" maxlength="40" autocomplete="username" required autofocus>
    </div>
    <div class="input-group">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <small>At least 10 characters</small>
    </div>
    <div class="input-group">
        <label for="confirm">Repeat password</label>
        <input id="confirm" name="confirm" type="password" maxlength="72" autocomplete="new-password" required>
    </div>
    <label class="check-row"><input type="checkbox" name="demo"> Add 137 made-up students to try it out</label>
    <button class="btn btn-primary btn-block">Create account</button>
</form>
<?php page_bottom();
