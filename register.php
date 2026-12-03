<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if (current_user()) {
    redirect('dashboard.php');
}
if (!cfg('allow_registration', true)) {
    http_response_code(403);
    exit('Registration is closed.');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_post('register.php');

    $shop     = trim((string) ($_POST['display_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    $error = null;
    if ($shop === '' || mb_strlen($shop) > 100) {
        $error = 'Enter your junkshop name (up to 100 characters).';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
        $error = 'Username must be 3–40 characters: letters, numbers, dot, dash or underscore.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    }

    if ($error === null) {
        $st = db()->prepare('SELECT 1 FROM users WHERE username = ?');
        $st->execute([$username]);
        if ($st->fetchColumn()) {
            $error = 'That username is already taken.';
        }
    }

    if ($error !== null) {
        flash('danger', $error);
        redirect('register.php');
    }

    $st = db()->prepare('INSERT INTO users (username, display_name, password_hash) VALUES (?, ?, ?)');
    $st->execute([$username, $shop, password_hash($password, PASSWORD_DEFAULT)]);

    login_user((int) db()->lastInsertId());
    flash('success', 'Account created. Register your kiosk to start syncing.');
    redirect('kiosks.php');
}

render_auth_page('Create account', 'NEW JUNKSHOP ACCOUNT', 'Create your account', 'Register your junkshop to manage kiosks and view their records.', function () {
    ?>
    <form method="POST" action="<?= e(u('register.php')) ?>" class="login-form">
        <?= csrf_field() ?>
        <label for="display_name">Junkshop name</label>
        <input id="display_name" type="text" name="display_name" maxlength="100" required autofocus>

        <label for="username">Username</label>
        <input id="username" type="text" name="username" maxlength="40" autocomplete="username" required>

        <label for="password">Password</label>
        <div class="password-field login-password-field">
            <input id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
            <button type="button" class="password-toggle" onclick="togglePassword(this)" aria-label="Show password"><?= EYE_SVG ?></button>
        </div>

        <label for="confirm_password">Confirm password</label>
        <div class="password-field login-password-field">
            <input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
            <button type="button" class="password-toggle" onclick="togglePassword(this)" aria-label="Show password"><?= EYE_SVG ?></button>
        </div>

        <button class="button button-primary login-submit" type="submit">Create account <span>→</span></button>
    </form>
    <p class="form-hint" style="margin-top:16px;">
        Already registered? <a class="text-link" href="<?= e(u('login.php')) ?>">Sign in</a>
    </p>
    <?php
});
