<?php
// Change the password of the signed-in lecturer.
require __DIR__ . '/src/bootstrap.php';
$user = require_admin();

$error = '';
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field = fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    rate_limit('password', (string) $user['id'], 10, 900);
    if (!password_verify($field('current'), $user['password_hash'])) {
        $error = 'The current password is wrong.';
    } elseif ($problem = password_problem($field('password'))) {
        $error = $problem;
    } elseif ($field('password') !== $field('confirm')) {
        $error = 'The two new passwords are not the same.';
    } else {
        $user['password_hash'] = set_password((int) $user['id'], $field('password'));
        sign_in($user);
        $done = true;
    }
}

page_top('Change password');
?>
<h1>Change password</h1>
<?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($done): ?><p class="form-success" role="status">Password changed.</p><?php endif ?>
<form method="post" class="auth-form">
    <?= csrf_input() ?>
    <div class="input-group">
        <label for="current">Current password</label>
        <input id="current" name="current" type="password" maxlength="72" autocomplete="current-password" required>
    </div>
    <div class="input-group">
        <label for="password">New password</label>
        <input id="password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <small>At least 10 characters</small>
    </div>
    <div class="input-group">
        <label for="confirm">Repeat new password</label>
        <input id="confirm" name="confirm" type="password" maxlength="72" autocomplete="new-password" required>
    </div>
    <button class="btn btn-primary btn-block">Change password</button>
    <a class="auth-link" href="index.php">Back to the dashboard</a>
</form>
<?php page_bottom();
