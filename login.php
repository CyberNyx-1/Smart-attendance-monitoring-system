<?php
require __DIR__ . '/src/bootstrap.php';
require_admin_location();

if (!has_users()) {
    header('Location: setup.php');
    exit;
}
if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = text_field($_POST, 'username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    rate_limit('login', client_ip(), 10, 900);
    $user = find_user($username, $password);
    if ($user) {
        sign_in($user);
        header('Location: index.php');
        exit;
    }
    error_log('Failed sign-in from ' . client_ip());
    $error = 'Wrong username or password.';
}

page_top('Sign in');
?>
<h1>Lecturer sign in</h1>
<?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="auth-form">
    <?= csrf_input() ?>
    <div class="input-group">
        <label for="username">Username</label>
        <input id="username" name="username" value="<?= e($username) ?>" maxlength="40" autocomplete="username" required autofocus>
    </div>
    <div class="input-group">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" maxlength="72" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary btn-block">Sign in</button>
</form>
<?php page_bottom();
