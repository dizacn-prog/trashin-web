<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if (current_user()) {
    redirect('dashboard.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_post('login.php');

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $st = db()->prepare('SELECT user_id, password_hash, is_active FROM users WHERE username = ?');
    $st->execute([$username]);
    $row = $st->fetch();

    // Always run password_verify so response time doesn't reveal valid usernames.
    $hash = $row['password_hash'] ?? '$2y$10$tg1Q9IMlohxxIOz515FSnuw8gw3xnXyzpDCGInyl/CmjAl1cQ7p3W';
    $ok = password_verify($password, $hash) && $row && (int) $row['is_active'] === 1;

    if ($ok) {
        login_user((int) $row['user_id']);
        redirect('dashboard.php');
    }

    usleep(400000); // slow down guessing
    flash('danger', 'Invalid username or password.');
    redirect('login.php');
}

render_auth_page('Sign in', 'JUNKSHOP ACCOUNT', 'Welcome back', 'Sign in to access your kiosk dashboard.', function () {
    ?>
    <form method="POST" action="<?= e(u('login.php')) ?>" class="login-form">
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input id="username" type="text" name="username" placeholder="Enter your username"
               autocomplete="username" required autofocus>

        <label for="password">Password</label>
        <div class="password-field login-password-field">
            <input id="password" type="password" name="password" placeholder="Enter your password"
                   autocomplete="current-password" required>
            <button type="button" class="password-toggle" onclick="togglePassword(this)" aria-label="Show password"><?= EYE_SVG ?></button>
        </div>

        <button class="button button-primary login-submit" type="submit">Sign in <span>→</span></button>
    </form>
    <?php if (cfg('allow_registration', true)): ?>
        <p class="form-hint" style="margin-top:16px;">
            New junkshop? <a class="text-link" href="<?= e(u('register.php')) ?>">Create an account</a>
        </p>
    <?php endif; ?>
    <?php
});
