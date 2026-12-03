<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$user = require_login();
$uid = (int) $user['user_id'];
$pdo = db();

function new_kiosk_key(): string
{
    return 'tk_' . bin2hex(random_bytes(24));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_post('kiosks.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'register') {
        $code = strtoupper(trim((string) ($_POST['kiosk_code'] ?? '')));
        $name = trim((string) ($_POST['kiosk_name'] ?? ''));
        $loc  = trim((string) ($_POST['location_description'] ?? ''));

        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,39}$/', $code)) {
            flash('danger', 'Kiosk ID must be 3–40 characters: letters, numbers, dash or underscore.');
        } elseif ($name === '' || mb_strlen($name) > 100) {
            flash('danger', 'Enter a kiosk name (up to 100 characters).');
        } elseif (mb_strlen($loc) > 255) {
            flash('danger', 'Location is too long.');
        } else {
            $st = $pdo->prepare('SELECT 1 FROM kiosks WHERE kiosk_code = ?');
            $st->execute([$code]);
            if ($st->fetchColumn()) {
                flash('danger', 'That Kiosk ID is already registered.');
            } else {
                $key = new_kiosk_key();
                $pdo->prepare(
                    'INSERT INTO kiosks (user_id, kiosk_code, kiosk_name, location_description, api_key_hash, api_key_hint)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$uid, $code, $name, $loc !== '' ? $loc : null, hash('sha256', $key), substr($key, -4)]);

                $_SESSION['new_key'] = ['code' => $code, 'key' => $key, 'regenerated' => false];
                flash('success', 'Kiosk registered.');
            }
        }
    } elseif ($action === 'regenerate' || $action === 'toggle') {
        $id = (int) ($_POST['kiosk_id'] ?? 0);
        $st = $pdo->prepare('SELECT kiosk_id, kiosk_code, kiosk_name, is_active FROM kiosks WHERE kiosk_id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        $k = $st->fetch();

        if (!$k) {
            flash('danger', 'Kiosk not found.');
        } elseif ($action === 'regenerate') {
            $key = new_kiosk_key();
            $pdo->prepare('UPDATE kiosks SET api_key_hash = ?, api_key_hint = ? WHERE kiosk_id = ?')
                ->execute([hash('sha256', $key), substr($key, -4), $id]);
            $_SESSION['new_key'] = ['code' => $k['kiosk_code'], 'key' => $key, 'regenerated' => true];
            flash('warning', 'New key created. The old key no longer works.');
        } else {
            $new = (int) $k['is_active'] ? 0 : 1;
            $pdo->prepare('UPDATE kiosks SET is_active = ? WHERE kiosk_id = ?')->execute([$new, $id]);
            flash('success', $k['kiosk_name'] . ($new ? ' enabled.' : ' disabled. It can no longer send data.'));
        }
    }
    redirect('kiosks.php');
}

$newKey = $_SESSION['new_key'] ?? null;
unset($_SESSION['new_key']);

$st = $pdo->prepare(
    'SELECT k.*, (SELECT COUNT(*) FROM waste_transactions t WHERE t.kiosk_id = k.kiosk_id) AS tx_count
       FROM kiosks k WHERE k.user_id = ? ORDER BY k.created_at DESC'
);
$st->execute([$uid]);
$kiosks = $st->fetchAll();

render_header($user, 'My Kiosks', 'My kiosks', 'kiosks');
?>
<section class="page-intro">
    <div>
        <span class="eyebrow">DEVICES</span>
        <h1>My kiosks</h1>
        <p>Register your TRASH-In kiosk. Only registered kiosks with a valid key can send data to your account.</p>
    </div>
    <div class="record-total"><span>Registered:</span> <strong><?= count($kiosks) ?></strong></div>
</section>

<?php if ($newKey): ?>
<section class="content-card key-reveal">
    <span class="eyebrow">COPY THIS NOW</span>
    <h2><?= $newKey['regenerated'] ? 'New kiosk key' : 'Kiosk registered' ?></h2>
    <p class="form-hint">This key is shown <strong>only once</strong>. Paste it into the kiosk. If you lose it, generate a new one.</p>
    <div class="key-row"><span>Kiosk ID</span><code id="kCode"><?= e($newKey['code']) ?></code></div>
    <div class="key-row"><span>Kiosk key</span><code id="kKey"><?= e($newKey['key']) ?></code>
        <button type="button" class="button button-secondary button-small" onclick="copyText('kKey', this)">Copy</button>
    </div>
</section>
<?php endif; ?>

<section class="content-card">
    <div class="section-header">
        <div><span class="eyebrow">NEW KIOSK</span><h2>Register a kiosk</h2>
        <p>Use the same Kiosk ID that is set on the device (for example TRASH-IN-001).</p></div>
    </div>
    <form method="POST" action="<?= e(u('kiosks.php')) ?>" class="stack-form kiosk-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="register">
        <label>Kiosk ID <input type="text" name="kiosk_code" maxlength="40" placeholder="TRASH-IN-001" required></label>
        <label>Kiosk name <input type="text" name="kiosk_name" maxlength="100" placeholder="Main kiosk" required></label>
        <label>Location (optional) <input type="text" name="location_description" maxlength="255" placeholder="Front of the shop"></label>
        <div><button class="button button-primary" type="submit">Register kiosk</button></div>
    </form>
</section>

<section class="content-card">
    <div class="section-header"><div><h2>Registered kiosks</h2><p>Status updates when a kiosk sends data.</p></div></div>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Kiosk ID</th><th>Name</th><th>Status</th><th>Last seen</th><th>Records</th><th>Key</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($kiosks as $k):
                $online = $k['last_seen_at'] && (time() - strtotime($k['last_seen_at'] . ' UTC')) < 600;
                if (!(int) $k['is_active']) { $label = 'Disabled'; $cls = 'status-pending'; }
                elseif ($online)            { $label = 'Online';   $cls = 'status-success'; }
                else                        { $label = 'Offline';  $cls = 'status-pending'; }
            ?>
                <tr>
                    <td><span class="transaction-number"><?= e($k['kiosk_code']) ?></span></td>
                    <td><span class="category-cell"><?= e($k['kiosk_name']) ?></span>
                        <?php if ($k['location_description']): ?><br><small class="muted-text"><?= e($k['location_description']) ?></small><?php endif; ?></td>
                    <td><span class="status-pill <?= $cls ?>"><?= $label ?></span></td>
                    <td class="date-cell"><?= $k['last_seen_at'] ? e(format_datetime($k['last_seen_at'])) : 'Never' ?></td>
                    <td><?= (int) $k['tx_count'] ?></td>
                    <td class="date-cell">tk_••••<?= e($k['api_key_hint']) ?></td>
                    <td>
                        <div class="row-actions">
                            <form method="POST" action="<?= e(u('kiosks.php')) ?>" onsubmit="return confirm('Generate a new key? The kiosk will stop syncing until you paste the new key.');">
                                <?= csrf_field() ?><input type="hidden" name="action" value="regenerate"><input type="hidden" name="kiosk_id" value="<?= (int) $k['kiosk_id'] ?>">
                                <button class="button button-secondary button-small" type="submit">New key</button>
                            </form>
                            <form method="POST" action="<?= e(u('kiosks.php')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="kiosk_id" value="<?= (int) $k['kiosk_id'] ?>">
                                <button class="button button-secondary button-small" type="submit"><?= (int) $k['is_active'] ? 'Disable' : 'Enable' ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$kiosks): ?>
                <tr><td colspan="7"><div class="empty-state"><span class="empty-icon">▣</span><strong>No kiosks yet</strong><p>Register your first kiosk above.</p></div></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php $GLOBALS['extra_scripts'][] = <<<'JS'
<script>
function copyText(id, btn) {
    const text = document.getElementById(id).textContent;
    const done = () => { const old = btn.textContent; btn.textContent = 'Copied'; setTimeout(() => btn.textContent = old, 1500); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
    const r = document.createRange(); r.selectNodeContents(document.getElementById(id));
    const s = getSelection(); s.removeAllRanges(); s.addRange(r); try { document.execCommand('copy'); done(); } catch (e) {}
}
</script>
JS;
render_footer(); ?>
