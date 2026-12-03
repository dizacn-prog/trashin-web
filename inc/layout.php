<?php
declare(strict_types=1);

const EYE_SVG = '<svg class="eye-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';

function password_input(string $name, string $autocomplete, string $extra = ''): string
{
    return '<div class="password-field"><input type="password" name="' . e($name) . '" ' . $extra
        . ' required autocomplete="' . e($autocomplete) . '">'
        . '<button type="button" class="password-toggle" onclick="togglePassword(this)" aria-label="Show password">'
        . EYE_SVG . '</button></div>';
}

function render_header(array $user, string $title, string $heading, string $active): void
{
    // Split flashes: "rate-*" messages belong inside the rates dialog.
    $all = take_flashes();
    $GLOBALS['rate_flashes'] = array_values(array_filter($all, fn($m) => str_starts_with($m[0], 'rate-')));
    $pageFlashes = array_values(array_filter($all, fn($m) => !str_starts_with($m[0], 'rate-')));

    $initial = strtoupper(mb_substr($user['display_name'] ?: $user['username'], 0, 1));
    $nav = function (string $key, string $href, string $label, string $icon) use ($active): string {
        $cls = $active === $key ? ' active' : '';
        return '<a class="nav-link' . $cls . '" href="' . e(u($href)) . '" title="' . e($label) . '">'
            . $icon . '<span>' . e($label) . '</span></a>';
    };
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | TRASH-In</title>
    <link rel="stylesheet" href="<?= e(u('assets/css/app.css')) ?>">
    <link rel="icon" type="image/png" href="<?= e(u('assets/images/logo.png')) ?>">
</head>
<body class="app-body">
<div class="app-shell" id="appShell">

    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= e(u('dashboard.php')) ?>">
            <img class="brand-mark official-logo" src="<?= e(u('assets/images/logo.png')) ?>" alt="TRASH-In logo">
            <span class="brand-copy">
                <strong>TRASH-In</strong>
                <small>Robotic Waste-to-Value Kiosk</small>
            </span>
        </a>

        <div class="sidebar-label">Workspace</div>

        <nav class="main-nav" aria-label="Main navigation">
            <?= $nav('dashboard', 'dashboard.php', 'Dashboard',
                '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>') ?>
            <?= $nav('transactions', 'transactions.php', 'Transaction History',
                '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4h11a2 2 0 0 1 2 2v14H8a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3Z"/><path d="M5 7a2 2 0 0 1 2-2h1v15H7a2 2 0 0 1-2-2V7Z"/><path d="M11 9h7M11 13h7M11 17h4"/></svg>') ?>
            <?= $nav('kiosks', 'kiosks.php', 'My Kiosks',
                '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h6M9 11h6"/><circle cx="12" cy="16.5" r="1.2"/></svg>') ?>
        </nav>

        <div class="sidebar-bottom">
            <div class="operator-card">
                <div class="avatar"><?= e($initial) ?></div>
                <div class="operator-copy">
                    <strong><?= e($user['display_name']) ?></strong>
                    <small>@<?= e($user['username']) ?></small>
                </div>
                <button class="icon-button account-trigger" type="button"
                        onclick="openModal('accountModal')" title="Change password" aria-label="Change password">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3.1-5.5 7-5.5s6.5 2 7 5.5"/><path d="M19 4v4M17 6h4"/></svg>
                </button>
            </div>

            <form method="POST" action="<?= e(u('logout.php')) ?>" id="logoutForm">
                <?= csrf_field() ?>
                <button class="logout-button" type="button" onclick="openModal('logoutModal')">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
                    <span>Sign out</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="main-panel">
        <header class="topbar">
            <button class="icon-button menu-toggle" type="button" id="menuToggle"
                    aria-label="Toggle navigation" aria-expanded="true">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="topbar-context">
                <span class="topbar-eyebrow">TRASH-In Management</span>
                <strong><?= e($heading) ?></strong>
            </div>
            <div class="topbar-right">
                <span class="system-indicator"><i></i> Online</span>
                <span class="topbar-avatar"><?= e($initial) ?></span>
            </div>
        </header>

        <main class="page-content">
            <?php if ($pageFlashes): ?>
                <div class="flash-stack">
                    <?php foreach ($pageFlashes as [$category, $message]): ?>
                        <div class="flash-message <?= e($category) ?>"><?= e($message) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
<?php
}

function render_footer(): void
{
    ?>
        </main>

        <footer class="app-footer">
            TRASH-In <span>•</span> Waste Sorting &amp; Estimated Monetary Value
        </footer>
    </div>
</div>

<!-- LOGOUT CONFIRMATION -->
<div class="modal-backdrop" id="logoutModal" aria-hidden="true">
    <section class="dialog-card logout-dialog" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
        <button type="button" class="dialog-close" onclick="closeModal('logoutModal')" aria-label="Close dialog">×</button>
        <div class="logout-dialog-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
        </div>
        <span class="eyebrow logout-eyebrow">END SESSION</span>
        <h2 id="logoutTitle">Sign out of TRASH-In?</h2>
        <p>You’ll need to sign in again to see your kiosks and transaction records.</p>
        <div class="dialog-actions">
            <button type="button" class="button button-secondary" onclick="closeModal('logoutModal')">Stay signed in</button>
            <button type="button" class="button button-danger" onclick="document.getElementById('logoutForm').submit()">Sign out</button>
        </div>
    </section>
</div>

<!-- CHANGE PASSWORD -->
<div class="modal-backdrop" id="accountModal" aria-hidden="true">
    <section class="dialog-card account-dialog" role="dialog" aria-modal="true" aria-labelledby="accountTitle">
        <button type="button" class="dialog-close" onclick="closeModal('accountModal')" aria-label="Close">×</button>
        <div class="dialog-icon">⌑</div>
        <h2 id="accountTitle">Change password</h2>
        <p class="dialog-description">Update the password for your account.</p>

        <form method="POST" action="<?= e(u('account.php')) ?>" class="stack-form">
            <?= csrf_field() ?>
            <label>Current password <?= password_input('current_password', 'current-password') ?></label>
            <label>New password <?= password_input('new_password', 'new-password', 'minlength="8"') ?></label>
            <label>Confirm new password <?= password_input('confirm_password', 'new-password', 'minlength="8"') ?></label>
            <p class="form-hint">Use at least 8 characters. Your new password must match the confirmation.</p>
            <div class="dialog-actions">
                <button type="button" class="button button-secondary" onclick="closeModal('accountModal')">Cancel</button>
                <button type="submit" class="button button-primary">Save new password</button>
            </div>
        </form>
    </section>
</div>

<script src="<?= e(u('assets/js/app.js')) ?>"></script>
<?php
    foreach ($GLOBALS['extra_scripts'] ?? [] as $script) {
        echo $script, "\n";
    }
    ?>
</body>
</html>
<?php
}

/** Login / register pages share the split layout from login.html. */
function render_auth_page(string $title, string $eyebrow, string $heading, string $subtitle, callable $form): void
{
    $flashes = take_flashes();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | TRASH-In</title>
    <link rel="stylesheet" href="<?= e(u('assets/css/app.css')) ?>">
    <link rel="icon" type="image/png" href="<?= e(u('assets/images/logo.png')) ?>">
</head>
<body class="login-body">
<main class="login-layout">

    <section class="login-brand-panel">
        <div class="login-brand">
            <img class="login-brand-mark official-logo" src="<?= e(u('assets/images/logo.png')) ?>" alt="TRASH-In logo">
            <div>
                <strong>TRASH-In</strong>
                <small>Robotic Waste-to-Value Kiosk</small>
            </div>
        </div>

        <div class="login-message">
            <span class="eyebrow light-eyebrow">SMARTER WASTE MANAGEMENT</span>
            <h1>Turn waste into<br><em>measurable value.</em></h1>
            <p>Monitor recyclable collections, review transaction records, and manage your junkshop reference rates in one place.</p>
        </div>

        <div class="login-panel-footer">
            A smarter way to sort waste and estimate the monetary value of recyclable deposits.
        </div>

        <div class="decor-circle decor-one"></div>
        <div class="decor-circle decor-two"></div>
    </section>

    <section class="login-form-panel">
        <div class="login-form-wrap">
            <span class="eyebrow"><?= e($eyebrow) ?></span>
            <h2><?= e($heading) ?></h2>
            <p class="login-subtitle"><?= e($subtitle) ?></p>

            <?php if ($flashes): ?>
                <div class="flash-stack">
                    <?php foreach ($flashes as [$category, $message]): ?>
                        <div class="flash-message <?= e($category) ?>"><?= e($message) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php $form(); ?>

            <div class="login-security">
                <span>▣</span> Authorized access only. Please keep your credentials secure.
            </div>
        </div>
        <footer class="login-copyright">TRASH-In · Waste-to-Value Management</footer>
    </section>
</main>
<script src="<?= e(u('assets/js/app.js')) ?>"></script>
</body>
</html>
<?php
}
