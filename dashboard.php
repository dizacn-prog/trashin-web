<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$user = require_login();
$uid = (int) $user['user_id'];
$pdo = db();

const RATE_UNITS = ['plastic_bottle' => 'kg', 'tin_can' => 'kg', 'glass_bottle' => 'piece'];

// Totals
$st = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(estimated_value),0) AS v FROM waste_transactions WHERE user_id = ?');
$st->execute([$uid]);
$totals = $st->fetch();

// Per-category weight and count
$st = $pdo->prepare(
    'SELECT c.category_key, COUNT(*) AS n, COALESCE(SUM(t.measured_weight),0) AS w
       FROM waste_transactions t
       JOIN waste_categories c ON c.category_id = t.category_id
      WHERE t.user_id = ?
      GROUP BY c.category_key'
);
$st->execute([$uid]);
$byCat = [];
foreach ($st->fetchAll() as $r) {
    $byCat[$r['category_key']] = $r;
}
$weight = fn(string $k) => (float) ($byCat[$k]['w'] ?? 0);
$count  = fn(string $k) => (int) ($byCat[$k]['n'] ?? 0);

// Current rates (latest active per category)
$st = $pdo->prepare(
    'SELECT r.rate_amount, r.unit, c.category_key
       FROM junkshop_rates r
       JOIN waste_categories c ON c.category_id = r.category_id
      WHERE r.user_id = ? AND r.is_active = 1
      ORDER BY r.effective_from DESC, r.rate_id DESC'
);
$st->execute([$uid]);
$currentRates = [];
foreach ($st->fetchAll() as $r) {
    $currentRates[$r['category_key']] ??= $r;
}

// Recent transactions
$st = $pdo->prepare(
    'SELECT t.transaction_id, t.quantity, t.estimated_value, t.completed_at,
            c.category_name, c.valuation_method
       FROM waste_transactions t
       JOIN waste_categories c ON c.category_id = t.category_id
      WHERE t.user_id = ?
      ORDER BY t.completed_at DESC, t.transaction_id DESC
      LIMIT 8'
);
$st->execute([$uid]);
$recent = $st->fetchAll();

$openRates = ($_GET['open_rates'] ?? '') === '1';

render_header($user, 'Dashboard', 'Dashboard', 'dashboard');
?>
<section class="page-intro">
    <div>
        <span class="eyebrow">KIOSK OVERVIEW</span>
        <h1>Dashboard</h1>
        <p>A clear summary of recorded waste deposits and the estimated monetary value of recyclables.</p>
    </div>
    <button type="button" class="button button-primary" onclick="openModal('rateModal')">
        <span class="button-symbol">₱</span> Manage junkshop rates
    </button>
</section>

<section class="metric-grid">
    <article class="metric-card">
        <div class="metric-top"><span>Total transactions</span><span class="metric-icon green">▤</span></div>
        <strong class="metric-value"><?= (int) $totals['n'] ?></strong>
        <small>Recorded waste deposits</small>
    </article>

    <article class="metric-card metric-highlight">
        <div class="metric-top"><span>Estimated monetary value</span><span class="metric-icon mint">₱</span></div>
        <strong class="metric-value">₱<?= number_format((float) $totals['v'], 2) ?></strong>
        <small>Based on applied junkshop rates</small>
    </article>

    <article class="metric-card">
        <div class="metric-top"><span>Approx. plastic bottle weight</span><span class="metric-icon blue">♧</span></div>
        <strong class="metric-value"><?= number_format($weight('plastic_bottle'), 3) ?> <em>kg</em></strong>
        <small>Approximate measured weight</small>
    </article>

    <article class="metric-card">
        <div class="metric-top"><span>Approx. tin can weight</span><span class="metric-icon amber">▱</span></div>
        <strong class="metric-value"><?= number_format($weight('tin_can'), 3) ?> <em>kg</em></strong>
        <small>Approximate measured weight</small>
    </article>

    <article class="metric-card">
        <div class="metric-top"><span>Glass bottle count</span><span class="metric-icon violet">♧</span></div>
        <strong class="metric-value"><?= $count('glass_bottle') ?></strong>
        <small>Processed pieces</small>
    </article>

    <article class="metric-card">
        <div class="metric-top"><span>Biodegradable waste</span><span class="metric-icon green">♻</span></div>
        <strong class="metric-value"><?= $count('biodegradable') ?></strong>
        <small>Recorded items</small>
    </article>

    <article class="metric-card">
        <div class="metric-top"><span>Residual waste</span><span class="metric-icon gray">▦</span></div>
        <strong class="metric-value"><?= $count('residual') ?></strong>
        <small>Recorded items</small>
    </article>
</section>

<div class="info-note" style="margin: 0 0 24px;">
    <strong>Measurement and valuation note:</strong>
    Weight measurements are subject to calibration accuracy, mechanical conditions, and measurement variability.
    Monetary values are estimates based on the configured junkshop rates.
</div>

<section class="content-card">
    <div class="section-header">
        <div>
            <span class="eyebrow">LATEST RECORDS</span>
            <h2>Recent transactions</h2>
            <p>Your latest recorded waste deposits.</p>
        </div>
        <a class="text-link" href="<?= e(u('transactions.php')) ?>">View all transactions <span>→</span></a>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Transaction</th><th>Waste category</th><th>Quantity</th>
                    <th>Estimated monetary value</th><th>Date completed</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recent as $t): $val = format_value($t); ?>
                <tr>
                    <td><span class="transaction-number">#<?= (int) $t['transaction_id'] ?></span></td>
                    <td><span class="category-cell"><?= e($t['category_name']) ?></span></td>
                    <td><?= e(format_quantity($t)) ?></td>
                    <td>
                        <?php if ($val === 'Not applicable'): ?>
                            <span class="muted-text">Not applicable</span>
                        <?php else: ?>
                            <strong class="value-text"><?= e($val) ?></strong>
                        <?php endif; ?>
                    </td>
                    <td class="date-cell"><?= e(format_datetime($t['completed_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$recent): ?>
                <tr><td colspan="5">
                    <div class="empty-state">
                        <span class="empty-icon">▤</span>
                        <strong>No transactions yet</strong>
                        <p>Completed kiosk deposits will appear here.</p>
                        <a href="<?= e(u('kiosks.php')) ?>">Register a kiosk</a>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- JUNKSHOP RATE MANAGEMENT -->
<div class="modal-backdrop <?= $openRates ? 'is-open' : '' ?>" id="rateModal" aria-hidden="true">
    <section class="dialog-card rate-dialog" role="dialog" aria-modal="true" aria-labelledby="rateTitle">
        <button type="button" class="dialog-close" onclick="closeModal('rateModal')" aria-label="Close">×</button>
        <span class="eyebrow">VALUATION SETTINGS</span>
        <h2 id="rateTitle">Junkshop rate management</h2>
        <p class="dialog-description">
            Update the reference prices used to estimate the value of recyclable deposits.
            Previous rates remain in the database for historical transactions.
        </p>

        <?php if (!empty($GLOBALS['rate_flashes'])): ?>
            <div class="flash-stack rate-feedback-stack" role="status">
                <?php foreach ($GLOBALS['rate_flashes'] as [$category, $message]): ?>
                    <div class="flash-message <?= e($category) ?>"><?= e($message) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php
        $rows = [
            ['plastic_bottle', 'Plastic bottle', 'kg',    'New rate per kilogram'],
            ['tin_can',        'Tin can',        'kg',    'New rate per kilogram'],
            ['glass_bottle',   'Glass bottle',   'piece', 'New rate per bottle'],
        ];
        foreach ($rows as [$key, $title, $unit, $label]):
            $cur = $currentRates[$key] ?? null;
        ?>
            <div class="rate-edit-card">
                <div class="rate-edit-heading">
                    <strong><?= e($title) ?></strong>
                    <span>Current: <?= $cur ? '₱' . number_format((float) $cur['rate_amount'], 2) . ' / ' . e($unit) : 'Not set' ?></span>
                </div>
                <form method="POST" action="<?= e(u('rates.php')) ?>" class="rate-inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="category_key" value="<?= e($key) ?>">
                    <label class="sr-only" for="rate-<?= e($key) ?>"><?= e($label) ?></label>
                    <div class="rate-input-wrap">
                        <span>₱</span>
                        <input id="rate-<?= e($key) ?>" type="number" name="rate_amount"
                               min="0.01" step="0.01" placeholder="Enter new rate" required>
                        <small>/ <?= e($unit) ?></small>
                    </div>
                    <button class="button button-primary" type="submit">Update rate</button>
                </form>
            </div>
        <?php endforeach; ?>

        <div class="info-note">
            Plastic bottles and tin cans are valued per kilogram. Glass bottles are valued per piece.
            Biodegradable and residual waste have no estimated monetary value.
            New rates apply to transactions received after the update.
        </div>
    </section>
</div>
<?php render_footer(); ?>
