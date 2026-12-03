<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$user = require_login();
$uid = (int) $user['user_id'];
$pdo = db();

$search   = trim((string) ($_GET['search'] ?? ''));
$selCat   = trim((string) ($_GET['category'] ?? ''));
$selKiosk = (int) ($_GET['kiosk'] ?? 0);
$page     = max((int) ($_GET['page'] ?? 1), 1);
$perPage  = 15;

$categories = $pdo->query('SELECT category_key, category_name FROM waste_categories WHERE is_active = 1 ORDER BY category_name')->fetchAll();
$validKeys = array_column($categories, 'category_key');
if (!in_array($selCat, $validKeys, true)) {
    $selCat = '';
}

$st = $pdo->prepare('SELECT kiosk_id, kiosk_name, kiosk_code FROM kiosks WHERE user_id = ? ORDER BY kiosk_name');
$st->execute([$uid]);
$kiosks = $st->fetchAll();
if (!in_array($selKiosk, array_map('intval', array_column($kiosks, 'kiosk_id')), true)) {
    $selKiosk = 0;
}

$where = ['t.user_id = ?'];
$args  = [$uid];
if ($search !== '') {
    $where[] = '(CAST(t.transaction_id AS CHAR) LIKE ? OR c.category_name LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    array_push($args, $like, $like);
}
if ($selCat !== '') {
    $where[] = 'c.category_key = ?';
    $args[] = $selCat;
}
if ($selKiosk > 0) {
    $where[] = 't.kiosk_id = ?';
    $args[] = $selKiosk;
}
$whereSql = implode(' AND ', $where);
$from = 'FROM waste_transactions t
         JOIN waste_categories c ON c.category_id = t.category_id
         JOIN kiosks k ON k.kiosk_id = t.kiosk_id';

$st = $pdo->prepare("SELECT COUNT(*) $from WHERE $whereSql");
$st->execute($args);
$total = (int) $st->fetchColumn();
$pages = max((int) ceil($total / $perPage), 1);
$page  = min($page, $pages);
$offset = ($page - 1) * $perPage;

$st = $pdo->prepare(
    "SELECT t.transaction_id, t.quantity, t.estimated_value, t.completed_at,
            c.category_name, c.valuation_method, k.kiosk_name
       $from
      WHERE $whereSql
      ORDER BY t.completed_at DESC, t.transaction_id DESC
      LIMIT $perPage OFFSET $offset"
);
$st->execute($args);
$rows = $st->fetchAll();

$q = fn(int $p) => e(u('transactions.php?' . http_build_query(array_filter([
    'page' => $p, 'search' => $search, 'category' => $selCat, 'kiosk' => $selKiosk ?: null,
], fn($v) => $v !== '' && $v !== null))));

render_header($user, 'Transaction History', 'Transaction history', 'transactions');
?>
<section class="page-intro">
    <div>
        <span class="eyebrow">RECORDS</span>
        <h1>Transaction history</h1>
        <p>Search, filter, and review recorded waste deposits.</p>
    </div>
    <div class="record-total"><span>Total Records:</span> <strong><?= $total ?></strong></div>
</section>

<section class="content-card">
    <div class="section-header">
        <div><h2>All transactions</h2><p>Records are shown from newest to oldest.</p></div>
    </div>

    <form method="GET" action="<?= e(u('transactions.php')) ?>" class="filter-toolbar">
        <div class="search-box">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
            <input type="search" name="search" placeholder="Search transaction ID or category" value="<?= e($search) ?>">
        </div>
        <select name="category" aria-label="Filter by category">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= e($c['category_key']) ?>" <?= $selCat === $c['category_key'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (count($kiosks) > 1): ?>
            <select name="kiosk" aria-label="Filter by kiosk">
                <option value="">All kiosks</option>
                <?php foreach ($kiosks as $k): ?>
                    <option value="<?= (int) $k['kiosk_id'] ?>" <?= $selKiosk === (int) $k['kiosk_id'] ? 'selected' : '' ?>><?= e($k['kiosk_name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <button class="button button-primary" type="submit">Apply filters</button>
        <a class="button button-secondary" href="<?= e(u('transactions.php')) ?>">Clear</a>
    </form>

    <div class="table-wrap">
        <table class="data-table history-table">
            <thead>
                <tr><th>Transaction ID</th><th>Waste category</th><th>Quantity</th><th>Estimated monetary value</th><th>Date completed</th><th>Kiosk</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $t): $val = format_value($t); ?>
                <tr>
                    <td><span class="transaction-number">#<?= (int) $t['transaction_id'] ?></span></td>
                    <td><span class="category-cell"><?= e($t['category_name']) ?></span></td>
                    <td><?= e(format_quantity($t)) ?></td>
                    <td><?php if ($val === 'Not applicable'): ?><span class="muted-text">Not applicable</span><?php else: ?><strong class="value-text"><?= e($val) ?></strong><?php endif; ?></td>
                    <td class="date-cell"><?= e(format_datetime($t['completed_at'])) ?></td>
                    <td><span class="status-pill status-success"><?= e($t['kiosk_name']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="6">
                    <div class="empty-state">
                        <span class="empty-icon">⌕</span>
                        <strong>No matching transactions</strong>
                        <p>There are no records matching your search or selected filters.</p>
                        <a href="<?= e(u('transactions.php')) ?>">Clear filters</a>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="pagination-bar">
        <span>Showing <?= count($rows) ?> of <?= $total ?> record(s) · Page <?= $page ?> of <?= $pages ?></span>
        <div class="pagination-actions">
            <?php if ($page > 1): ?><a class="button button-secondary button-small" href="<?= $q($page - 1) ?>">← Previous</a>
            <?php else: ?><span class="button button-secondary button-small is-disabled">← Previous</span><?php endif; ?>
            <?php if ($page < $pages): ?><a class="button button-secondary button-small" href="<?= $q($page + 1) ?>">Next →</a>
            <?php else: ?><span class="button button-secondary button-small is-disabled">Next →</span><?php endif; ?>
        </div>
    </div>
</section>
<?php render_footer(); ?>
