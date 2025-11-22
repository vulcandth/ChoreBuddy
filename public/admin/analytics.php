<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/session.php';
require_once __DIR__ . '/../../config/db.php';

// guard: admin only
requireAdmin();

$pdo = chorebuddyDb();

/**
 * Ensure the given string is a valid date in 'Y-m-d' format; otherwise return the fallback.
 */
function ensureDate(string $value, string $fallback): string
{
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    if ($dt === false) {
        return $fallback;
    }

    return $dt->format('Y-m-d');
}

/**
 * Get the count of user sign-ups between the given dates, optionally filtered by role.
 */
function signupCount(\PDO $pdo, string $startDate, string $endDate, ?string $roleFilter): int
{
    $sql = 'SELECT COUNT(*) FROM users WHERE DATE(created_at) BETWEEN :start AND :end';
    $params = [
        ':start' => $startDate,
        ':end' => $endDate,
    ];

    if ($roleFilter !== null) {
        $sql .= ' AND role = :role';
        $params[':role'] = $roleFilter;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

$today = new DateTimeImmutable('today');
// default start is 29 days ago (30 days total including today)
$defaultStart = $today->sub(new DateInterval('P29D'));

$startInput = $_GET['start_date'] ?? $defaultStart->format('Y-m-d');
$endInput = $_GET['end_date'] ?? $today->format('Y-m-d');

$startDate = ensureDate($startInput, $defaultStart->format('Y-m-d'));
$endDate = ensureDate($endInput, $today->format('Y-m-d'));

if ($startDate > $endDate) { // if start is after end, swap them
    [$startDate, $endDate] = [$endDate, $startDate];
}

$roleFilter = $_GET['role'] ?? 'all';
$validRoles = ['member', 'family_manager', 'family_owner', 'admin'];
// if not all, validate selected role, else reset to 'all'
if ($roleFilter !== 'all' && !in_array($roleFilter, $validRoles, true)) {
    $roleFilter = 'all';
}

// fetch available global chores for filtering
$availableChoresStmt = $pdo->query("SELECT global_chore_id, title FROM global_chores WHERE status = 'approved' ORDER BY title LIMIT 200");
$availableChores = $availableChoresStmt->fetchAll();
$choreFilterInput = $_GET['chore_id'] ?? 'all';
$selectedChoreId = null;
$selectedChoreTitle = 'All chores';

// if user selected a specific chore, validate it and fetch its title
if ($choreFilterInput !== 'all') {
    $selectedChoreId = (int) $choreFilterInput;
    if ($selectedChoreId <= 0) { // invalid ID
        $selectedChoreId = null;
    } else {
        // fetch selected chore
        $choreLookupStmt = $pdo->prepare('SELECT global_chore_id, title FROM global_chores WHERE global_chore_id = :id');
        $choreLookupStmt->execute([':id' => $selectedChoreId]);
        $choreRow = $choreLookupStmt->fetch();
        if ($choreRow) { // if found, store its title
            $selectedChoreTitle = $choreRow['title'];
        } else {
            $selectedChoreId = null;
        }
    }
}

// Build a list of valid chore id's, form the chore list.
$availableChoreIds = array_map(static fn ($row) => (int) $row['global_chore_id'], $availableChores);
// if the selected chore is not in the available list, add it
if ($selectedChoreId !== null && !in_array($selectedChoreId, $availableChoreIds, true)) {
    $availableChores[] = [
        'global_chore_id' => $selectedChoreId,
        'title' => $selectedChoreTitle,
    ];
}

// build a compact squery string containg filters.
$filterParams = [];
if ($startDate !== $defaultStart->format('Y-m-d')) {
    $filterParams['start_date'] = $startDate;
}
if ($endDate !== $today->format('Y-m-d')) {
    $filterParams['end_date'] = $endDate;
}
if ($roleFilter !== 'all') {
    $filterParams['role'] = $roleFilter;
}
if ($selectedChoreId !== null) {
    $filterParams['chore_id'] = (string) $selectedChoreId;
}

// generate filter query string
$filterQueryString = $filterParams ? '?' . http_build_query($filterParams) : '';

// get counts
$totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$activeUsers = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
$inactiveUsers = $totalUsers - $activeUsers;

$globalChoresTotal = (int) $pdo->query('SELECT COUNT(*) FROM global_chores')->fetchColumn();
$globalChoresApproved = (int) $pdo->query("SELECT COUNT(*) FROM global_chores WHERE status = 'approved'")->fetchColumn();

$openReports = (int) $pdo->query("SELECT COUNT(*) FROM chore_reports WHERE status = 'open'")->fetchColumn();

// get total completions in range
$completionSql = 'SELECT COUNT(*) FROM chore_completions WHERE completed_date BETWEEN :start AND :end';
$completionParams = [
    ':start' => $startDate,
    ':end' => $endDate,
];
if ($selectedChoreId !== null) { // filter by selected chore
    $completionSql = 'SELECT COUNT(*) FROM chore_completions cc INNER JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id WHERE cc.completed_date BETWEEN :start AND :end AND fc.global_chore_id = :chore_filter';
    $completionParams[':chore_filter'] = $selectedChoreId;
}
$completionStmt = $pdo->prepare($completionSql);
$completionStmt->execute($completionParams);
$completionsInRange = (int) $completionStmt->fetchColumn();

// fetch sign ups series by day within the date range, optionslly filtered by role
$signupSql = 'SELECT DATE(created_at) AS signup_date, COUNT(*) AS total
    FROM users
    WHERE DATE(created_at) BETWEEN :start AND :end';
if ($roleFilter !== 'all') {
    $signupSql .= ' AND role = :role';
}
$signupSql .= ' GROUP BY signup_date ORDER BY signup_date ASC';
$signupStmt = $pdo->prepare($signupSql);
$signupParams = [
    ':start' => $startDate,
    ':end' => $endDate,
];
if ($roleFilter !== 'all') {
    $signupParams[':role'] = $roleFilter;
}
$signupStmt->execute($signupParams);
$signupSeries = $signupStmt->fetchAll();

// determine which chores are most adopted (as family_chores) in the given date range.
$usageSql = 'SELECT gc.title, COUNT(*) AS family_count
    FROM family_chores fc
    INNER JOIN global_chores gc ON gc.global_chore_id = fc.global_chore_id';
$usageSql .= ' WHERE fc.global_chore_id IS NOT NULL
        AND DATE(fc.created_at) BETWEEN :start AND :end';
if ($selectedChoreId !== null) {
    $usageSql .= ' AND gc.global_chore_id = :chore_filter';
}
$usageSql .= ' GROUP BY fc.global_chore_id
    ORDER BY family_count DESC
    LIMIT 5';
$usageStmt = $pdo->prepare($usageSql);
$usageParams = [
    ':start' => $startDate,
    ':end' => $endDate,
];
if ($selectedChoreId !== null) {
    $usageParams[':chore_filter'] = $selectedChoreId;
}
$usageStmt->execute($usageParams);
$topAdoptedChores = $usageStmt->fetchAll();

// Determine which chores were completed the most in the date range.
$topCompletionSql = 'SELECT gc.title, COUNT(*) AS completion_count
    FROM chore_completions cc
    INNER JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
    INNER JOIN global_chores gc ON gc.global_chore_id = fc.global_chore_id
    WHERE fc.global_chore_id IS NOT NULL
        AND cc.completed_date BETWEEN :start AND :end';
if ($selectedChoreId !== null) {
    $topCompletionSql .= ' AND gc.global_chore_id = :chore_filter';
}
$topCompletionSql .= ' GROUP BY gc.global_chore_id
    ORDER BY completion_count DESC
    LIMIT 5';
$topCompletionStmt = $pdo->prepare($topCompletionSql);
$topCompletionParams = [
    ':start' => $startDate,
    ':end' => $endDate,
];
if ($selectedChoreId !== null) {
    $topCompletionParams[':chore_filter'] = $selectedChoreId;
}
$topCompletionStmt->execute($topCompletionParams);
$topCompletedChores = $topCompletionStmt->fetchAll();

// Determine how many completions per day in the date range.
$activityTrendSql = 'SELECT cc.completed_date AS activity_date, COUNT(*) AS total
    FROM chore_completions cc';
if ($selectedChoreId !== null) {
    $activityTrendSql .= ' INNER JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id';
}
$activityTrendSql .= ' WHERE cc.completed_date BETWEEN :start AND :end';
if ($selectedChoreId !== null) {
    $activityTrendSql .= ' AND fc.global_chore_id = :chore_filter';
}
$activityTrendSql .= ' GROUP BY cc.completed_date
    ORDER BY cc.completed_date ASC';
$activityTrendStmt = $pdo->prepare($activityTrendSql);
$activityTrendParams = [
    ':start' => $startDate,
    ':end' => $endDate,
];
if ($selectedChoreId !== null) {
    $activityTrendParams[':chore_filter'] = $selectedChoreId;
}
$activityTrendStmt->execute($activityTrendParams);
$activityTrend = $activityTrendStmt->fetchAll();

// build a breakdown of role counts of users.
$roleBreakdownStmt = $pdo->query('SELECT role, COUNT(*) AS total FROM users GROUP BY role');
$roleBreakdown = ['family_owner' => 0, 'family_manager' => 0, 'member' => 0, 'admin' => 0];
foreach ($roleBreakdownStmt as $row) {
    $roleBreakdown[$row['role']] = (int) $row['total'];
}

$roleFilterForCounts = $roleFilter === 'all' ? null : $roleFilter;
// rolling sign-up stats
$dailySignupsCount = signupCount($pdo, $today->format('Y-m-d'), $today->format('Y-m-d'), $roleFilterForCounts);
$weeklySignupsCount = signupCount($pdo, $today->sub(new DateInterval('P6D'))->format('Y-m-d'), $today->format('Y-m-d'), $roleFilterForCounts);
$monthlySignupsCount = signupCount($pdo, $today->sub(new DateInterval('P29D'))->format('Y-m-d'), $today->format('Y-m-d'), $roleFilterForCounts);

// prepare data for charts
$signupChartLabels = array_map(static fn ($row) => $row['signup_date'], $signupSeries);
$signupChartValues = array_map(static fn ($row) => (int) $row['total'], $signupSeries);
$topAdoptedLabels = array_map(static fn ($row) => $row['title'], $topAdoptedChores);
$topAdoptedValues = array_map(static fn ($row) => (int) $row['family_count'], $topAdoptedChores);

// active vs inactive user counts
$activeInactiveData = [$activeUsers, $inactiveUsers];

// top chores
$mostAdoptedChore = $topAdoptedChores[0] ?? null;
$mostCompletedChore = $topCompletedChores[0] ?? null;

// set layout context.
$adminPageTitle = 'Analytics';
$adminActiveNav = 'analytics';
include __DIR__ . '/../../templates/admin/header.php';
?>

<style>
.chart-wrapper {
    position: relative;
    height: 220px;
}

.chart-wrapper.chart-wrapper-lg {
    height: 260px;
}
</style>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form class="row g-3 align-items-end" method="get" action="<?= e(appUrl('admin/analytics.php')) ?>">
            <div class="col-lg-2 col-md-6">
                <label for="start_date" class="form-label">Start date</label>
                <input type="date" class="form-control" id="start_date" name="start_date" value="<?= e($startDate) ?>" max="<?= e($today->format('Y-m-d')) ?>">
            </div>
            <div class="col-lg-2 col-md-6">
                <label for="end_date" class="form-label">End date</label>
                <input type="date" class="form-control" id="end_date" name="end_date" value="<?= e($endDate) ?>" max="<?= e($today->format('Y-m-d')) ?>">
            </div>
            <div class="col-lg-2 col-md-6">
                <label for="role" class="form-label">Role filter</label>
                <select id="role" name="role" class="form-select">
                    <option value="all"<?= $roleFilter === 'all' ? ' selected' : '' ?>>All roles</option>
                    <?php foreach ($validRoles as $role): ?>
                        <option value="<?= e($role) ?>"<?= $roleFilter === $role ? ' selected' : '' ?>><?= e(roleLabel($role)) ?> only</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-3 col-md-6">
                <label for="chore_id" class="form-label">Chore filter</label>
                <select id="chore_id" name="chore_id" class="form-select">
                    <option value="all"<?= $selectedChoreId === null ? ' selected' : '' ?>>All chores</option>
                    <?php foreach ($availableChores as $chore): ?>
                        <?php $choreId = (int) $chore['global_chore_id']; ?>
                        <option value="<?= $choreId ?>"<?= $selectedChoreId === $choreId ? ' selected' : '' ?>><?= e($chore['title']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Applies to adoption & completion stats.</div>
            </div>
            <div class="col-lg-3 col-md-6 d-grid">
                <label class="form-label d-none d-lg-block">&nbsp;</label>
                <button type="submit" class="btn btn-primary">Apply filters</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted text-uppercase small mb-1">Sign-up cadence<?= $roleFilter !== 'all' ? ' · ' . e(roleLabel($roleFilter)) : '' ?></p>
                <h2 class="h5 mb-3">Daily · Weekly · Monthly</h2>
                <dl class="row mb-0">
                    <dt class="col-7 col-sm-6 text-muted">Today</dt>
                    <dd class="col-5 col-sm-6 text-end fw-semibold"><?= number_format($dailySignupsCount) ?></dd>
                    <dt class="col-7 col-sm-6 text-muted">Past 7 days</dt>
                    <dd class="col-5 col-sm-6 text-end fw-semibold"><?= number_format($weeklySignupsCount) ?></dd>
                    <dt class="col-7 col-sm-6 text-muted">Past 30 days</dt>
                    <dd class="col-5 col-sm-6 text-end fw-semibold"><?= number_format($monthlySignupsCount) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted text-uppercase small mb-1">Activity overview<?= $selectedChoreId !== null ? ' · ' . e($selectedChoreTitle) : '' ?></p>
                <h2 class="h5 mb-3">Highlights</h2>
                <?php if (!$mostAdoptedChore && !$mostCompletedChore): ?>
                    <p class="text-muted small mb-0">No adoption or completion data in this window.</p>
                <?php else: ?>
                    <div class="row g-3 small">
                        <div class="col-sm-6">
                            <div class="border rounded p-3 h-100">
                                <p class="text-muted text-uppercase mb-1">Most adopted</p>
                                <?php if ($mostAdoptedChore): ?>
                                    <h3 class="h6 mb-0"><?= e($mostAdoptedChore['title']) ?></h3>
                                    <p class="mb-0 text-muted">Added by <?= number_format((int) $mostAdoptedChore['family_count']) ?> families</p>
                                <?php else: ?>
                                    <p class="mb-0 text-muted">No adoption data.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="border rounded p-3 h-100">
                                <p class="text-muted text-uppercase mb-1">Most completed</p>
                                <?php if ($mostCompletedChore): ?>
                                    <h3 class="h6 mb-0"><?= e($mostCompletedChore['title']) ?></h3>
                                    <p class="mb-0 text-muted"><?= number_format((int) $mostCompletedChore['completion_count']) ?> completions</p>
                                <?php else: ?>
                                    <p class="mb-0 text-muted">No completion data.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Total users</p>
                <h2 class="mb-0"><?= number_format($totalUsers) ?></h2>
                <p class="text-muted small mb-0">Active <?= number_format($activeUsers) ?> · Inactive <?= number_format($inactiveUsers) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Total chores published</p>
                <h2 class="mb-0"><?= number_format($globalChoresTotal) ?></h2>
                <p class="text-muted small mb-0">Approved <?= number_format($globalChoresApproved) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Completions (range)</p>
                <h2 class="mb-0"><?= number_format($completionsInRange) ?></h2>
                <p class="text-muted small mb-0">
                    Between <?= e($startDate) ?> and <?= e($endDate) ?><?= $selectedChoreId !== null ? ' · ' . e($selectedChoreTitle) : '' ?>
                </p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase text-muted small mb-1">Open reports</p>
                <h2 class="mb-0"><?= number_format($openReports) ?></h2>
                <p class="text-muted small mb-0">Need admin review</p>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Line chart · Sign-ups over time<?= $roleFilter !== 'all' ? ' (' . e(roleLabel($roleFilter)) . ')' : '' ?></h2>
                <?php if (!$signupChartLabels): ?>
                    <p class="text-muted small mb-0">No sign-ups within this range.</p>
                <?php else: ?>
                    <div class="chart-wrapper chart-wrapper-lg">
                        <canvas id="signupsChart" aria-label="Line chart of daily sign-ups"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Pie chart · Active vs inactive</h2>
                <?php if ($totalUsers === 0): ?>
                    <p class="text-muted small mb-0">No users yet.</p>
                <?php else: ?>
                    <div class="chart-wrapper">
                        <canvas id="activePieChart" aria-label="Pie chart of active versus inactive users"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 mb-0">Bar chart · Top 5 most-used global chores<?= $selectedChoreId !== null ? ' (filtered)' : '' ?></h2>
                    <?php if ($selectedChoreId !== null): ?>
                        <span class="badge bg-secondary">Filtered to <?= e($selectedChoreTitle) ?></span>
                    <?php endif; ?>
                </div>
                <?php if (!$topAdoptedChores): ?>
                    <p class="text-muted small mb-0">No families added global chores during this window.</p>
                <?php else: ?>
                    <div class="chart-wrapper chart-wrapper-lg">
                        <canvas id="topUsedChart" aria-label="Bar chart showing the most-used global chores"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Daily sign-ups<?= $roleFilter !== 'all' ? ' (' . e(roleLabel($roleFilter)) . ')' : '' ?></h2>
                <?php if (!$signupSeries): ?>
                    <p class="text-muted small mb-0">No sign-ups within this range.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th class="text-end">New users</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($signupSeries as $row): ?>
                                    <tr>
                                        <td><?= e($row['signup_date']) ?></td>
                                        <td class="text-end"><?= number_format((int) $row['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Completions trend<?= $selectedChoreId !== null ? ' · ' . e($selectedChoreTitle) : '' ?></h2>
                <?php if (!$activityTrend): ?>
                    <p class="text-muted small mb-0">No chore completions recorded in this window.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th class="text-end">Completions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activityTrend as $row): ?>
                                    <tr>
                                        <td><?= e($row['activity_date']) ?></td>
                                        <td class="text-end"><?= number_format((int) $row['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Top adopted global chores</h2>
                <?php if (!$topAdoptedChores): ?>
                    <p class="text-muted small mb-0">No families added global chores during this window.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Chore</th>
                                    <th class="text-end">Families</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topAdoptedChores as $row): ?>
                                    <tr>
                                        <td><?= e($row['title']) ?></td>
                                        <td class="text-end"><?= number_format((int) $row['family_count']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Most completed global chores</h2>
                <?php if (!$topCompletedChores): ?>
                    <p class="text-muted small mb-0">No completions linked to global templates in this range.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Chore</th>
                                    <th class="text-end">Completions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topCompletedChores as $row): ?>
                                    <tr>
                                        <td><?= e($row['title']) ?></td>
                                        <td class="text-end"><?= number_format((int) $row['completion_count']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5 mb-3">Role distribution</h2>
        <div class="row g-3">
            <?php foreach ($roleBreakdown as $role => $count): ?>
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <p class="text-muted text-uppercase small mb-1"><?= e(roleLabel($role)) ?></p>
                        <h3 class="mb-0"><?= number_format($count) ?></h3>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js" integrity="sha384-Sse/HDqcypGpyTDpvZOJNnG0TT3feGQUkF9H+mnRvic+LjR+K1NhTt8f51KIQ3v3" crossorigin="anonymous"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') {
        return;
    }

    const signupsLabels = <?= json_encode($signupChartLabels, JSON_UNESCAPED_SLASHES) ?>;
    const signupsValues = <?= json_encode($signupChartValues, JSON_UNESCAPED_SLASHES) ?>;
    const activeInactive = <?= json_encode($activeInactiveData, JSON_UNESCAPED_SLASHES) ?>;
    const topUsedLabels = <?= json_encode($topAdoptedLabels, JSON_UNESCAPED_SLASHES) ?>;
    const topUsedValues = <?= json_encode($topAdoptedValues, JSON_UNESCAPED_SLASHES) ?>;

    const signupsCtx = document.getElementById('signupsChart');
    if (signupsCtx && signupsLabels.length) {
        new Chart(signupsCtx, {
            type: 'line',
            data: {
                labels: signupsLabels,
                datasets: [{
                    label: 'New users',
                    data: signupsValues,
                    tension: 0.35,
                    borderColor: '#0d6efd',
                    backgroundColor: 'rgba(13,110,253,0.15)',
                    fill: true,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                },
                scales: {
                    y: { beginAtZero: true },
                },
            },
        });
    }

    const pieCtx = document.getElementById('activePieChart');
    if (pieCtx && (activeInactive[0] + activeInactive[1] > 0)) {
        new Chart(pieCtx, {
            type: 'doughnut',
            data: {
                labels: ['Active', 'Inactive'],
                datasets: [{
                    data: activeInactive,
                    backgroundColor: ['#198754', '#adb5bd'],
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                },
            },
        });
    }

    const barCtx = document.getElementById('topUsedChart');
    if (barCtx && topUsedLabels.length) {
        new Chart(barCtx, {
            type: 'bar',
            data: {
                labels: topUsedLabels,
                datasets: [{
                    label: 'Families',
                    data: topUsedValues,
                    backgroundColor: '#ffc107',
                    borderColor: '#e0a800',
                    borderWidth: 1,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                },
                scales: {
                    y: { beginAtZero: true, precision: 0 },
                },
            },
        });
    }
})();
</script>

<?php include __DIR__ . '/../../templates/admin/footer.php'; ?>
