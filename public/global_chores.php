<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family member only
requireFamilyMember();

// todo: make GLOBAL_CHORE_RESULT_LIMIT configurable
const GLOBAL_CHORE_RESULT_LIMIT = 100;

$pdo = chorebuddyDb();
$user = currentUser();
$familyId = (int) ($user['family_id'] ?? 0);
$isManagerUser = isFamilyManager();

$searchTerm = trim((string) ($_GET['q'] ?? ''));
$sortInput = $_GET['sort'] ?? 'recent';
$pointsMinInput = $_GET['points_min'] ?? '';
$pointsMaxInput = $_GET['points_max'] ?? '';

$pointsMin = null;
if ($pointsMinInput !== '') { // points is specified
    $validated = filter_var($pointsMinInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
    if ($validated !== false) { // valid integer within range
        $pointsMin = $validated;
    }
}

$pointsMax = null;
if ($pointsMaxInput !== '') { // points is specified
    $validated = filter_var($pointsMaxInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
    if ($validated !== false) { // valid integer within range
        $pointsMax = $validated;
    }
}

if ($pointsMin !== null && $pointsMax !== null && $pointsMin > $pointsMax) { // swap if min is greater than max
    $tmp = $pointsMin;
    $pointsMin = $pointsMax;
    $pointsMax = $tmp;
}

$validSorts = ['recent', 'title', 'points_desc', 'points_asc'];
if (!in_array($sortInput, $validSorts, true)) { // validate sort input
    $sortInput = 'recent';
}

$filters = [];
$params = [];

if ($searchTerm !== '') { // search term specified
    $filters[] = '(gc.title LIKE :search OR gc.description LIKE :search)';
    $params[':search'] = '%' . $searchTerm . '%';
}

if ($pointsMin !== null) { // min points specified
    $filters[] = 'gc.default_points >= :min_points';
    $params[':min_points'] = $pointsMin;
}

if ($pointsMax !== null) { // max points specified
    $filters[] = 'gc.default_points <= :max_points';
    $params[':max_points'] = $pointsMax;
}

$sql = 'SELECT gc.global_chore_id, gc.title, gc.description, gc.default_points, gc.updated_at, gc.created_at, u.username AS publisher_name
        FROM global_chores gc
        LEFT JOIN users u ON u.user_id = gc.published_by_user_id
        WHERE gc.status = "approved"';

if ($filters) { // apply filters
    $sql .= ' AND ' . implode(' AND ', $filters);
}

switch ($sortInput) { // apply sorting
    case 'title':
        $sql .= ' ORDER BY gc.title ASC';
        break;
    case 'points_desc':
        $sql .= ' ORDER BY gc.default_points DESC, gc.title ASC';
        break;
    case 'points_asc':
        $sql .= ' ORDER BY gc.default_points ASC, gc.title ASC';
        break;
    default:
        $sql .= ' ORDER BY gc.updated_at DESC, gc.title ASC';
        break;
}

$sql .= ' LIMIT ' . GLOBAL_CHORE_RESULT_LIMIT;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$globalChores = $stmt->fetchAll();

// fetch usage counts for displayed chores
$usageStmt = $pdo->prepare(
    'SELECT global_chore_id, COUNT(*) AS usage_total
     FROM family_chores
     WHERE family_id = :family_id AND global_chore_id IS NOT NULL
     GROUP BY global_chore_id'
);
$usageStmt->execute([':family_id' => $familyId]);
$usageMap = [];
foreach ($usageStmt->fetchAll() as $usageRow) {
    $usageMap[(int) $usageRow['global_chore_id']] = (int) $usageRow['usage_total'];
}

// determine if any filters are applied
$filtersApplied = $searchTerm !== '' || $pointsMin !== null || $pointsMax !== null || $sortInput !== 'recent';

$reportAlert = null;
if (isset($_GET['report'])) { // report status present
    $reportAlert = match ($_GET['report']) {
        'success' => ['type' => 'success', 'message' => 'Thanks! Sent that report to the admin team.'],
        'missing' => ['type' => 'warning', 'message' => 'Couldn\'t find that chore. Maybe it was removed.'],
        default => ['type' => 'danger', 'message' => 'Report didn\'t go through. Try again.'],
    };
}

$importAlert = null;
if (isset($_GET['import'])) { // import status present
    $importAlert = match ($_GET['import']) {
        'success' => ['type' => 'success', 'message' => 'Dropped that chore into your family list.'],
        'missing' => ['type' => 'warning', 'message' => 'Couldn\'t find that global chore. Maybe it was removed.'],
        default => ['type' => 'danger', 'message' => 'Couldn\'t add that chore. Try again.'],
    };
}

$pageTitle = 'Global Chores';
require __DIR__ . '/../templates/partials/page_start.php';
?>
<div class="container py-5">
    <div class="row mb-4">
        <div class="col-lg-10">
            <div class="d-flex justify-content-between flex-wrap gap-3 align-items-center">
                <div>
                    <h1 class="h3 mb-1">Global chore library</h1>
                    <p class="text-muted mb-0">Grab approved chores from other families and toss them into your list.</p>
                </div>
                <div class="text-end">
                    <span class="badge bg-primary-subtle text-primary border">Showing <?= count($globalChores) ?> / <?= GLOBAL_CHORE_RESULT_LIMIT ?> max</span>
                </div>
            </div>
        </div>
    </div>

    <?php if ($reportAlert): ?>
        <div class="alert alert-<?= e($reportAlert['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($reportAlert['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($importAlert): ?>
        <div class="alert alert-<?= e($importAlert['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($importAlert['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="get" class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <label for="search" class="form-label">Search title or description</label>
                    <input type="text" name="q" id="search" class="form-control" placeholder="e.g. laundry, kitchen" value="<?= e($searchTerm) ?>">
                </div>
                <div class="col-6 col-lg-2">
                    <label for="points_min" class="form-label">Min points</label>
                    <input type="number" name="points_min" id="points_min" class="form-control" min="0" value="<?= $pointsMin !== null ? e((string) $pointsMin) : '' ?>">
                </div>
                <div class="col-6 col-lg-2">
                    <label for="points_max" class="form-label">Max points</label>
                    <input type="number" name="points_max" id="points_max" class="form-control" min="0" value="<?= $pointsMax !== null ? e((string) $pointsMax) : '' ?>">
                </div>
                <div class="col-lg-2">
                    <label for="sort" class="form-label">Sort by</label>
                    <select class="form-select" name="sort" id="sort">
                        <option value="recent"<?= $sortInput === 'recent' ? ' selected' : '' ?>>Recently updated</option>
                        <option value="title"<?= $sortInput === 'title' ? ' selected' : '' ?>>Title A-Z</option>
                        <option value="points_desc"<?= $sortInput === 'points_desc' ? ' selected' : '' ?>>Highest points</option>
                        <option value="points_asc"<?= $sortInput === 'points_asc' ? ' selected' : '' ?>>Lowest points</option>
                    </select>
                </div>
                <div class="col-12 col-lg-1 d-flex gap-2 justify-content-end">
                    <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
                    <?php if ($filtersApplied): ?>
                        <a href="<?= e(appUrl('global_chores.php')) ?>" class="btn btn-outline-secondary" title="Reset filters">Clear</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$globalChores): ?>
        <div class="alert alert-info shadow-sm">
            <strong>No chores match those filters.</strong> Tweak your keywords or points range.
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-lg-2 g-4">
            <?php foreach ($globalChores as $chore): ?>
                <?php
                $choreId = (int) $chore['global_chore_id'];
                $usageCount = $usageMap[$choreId] ?? 0;
                $lastUpdatedRaw = $chore['updated_at'] ?? $chore['created_at'];
                $lastUpdated = $lastUpdatedRaw ? date('M j, Y', strtotime((string) $lastUpdatedRaw)) : 'Recently approved';
                ?>
                <div class="col">
                    <div class="card shadow-sm h-100">
                        <div class="card-body d-flex flex-column flex-lg-row gap-3">
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                                    <div>
                                        <h2 class="h5 mb-0"><?= e($chore['title']) ?></h2>
                                        <p class="small text-muted mb-0">Published by <?= $chore['publisher_name'] ? e($chore['publisher_name']) : 'a community member' ?></p>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge text-bg-primary"><?= (int) $chore['default_points'] ?> pts</span>
                                        <?php if ($usageCount > 0): ?>
                                            <span class="badge bg-success ms-2">In your family (<?= $usageCount ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($chore['description']): ?>
                                    <p class="mb-2"><?= nl2br(e($chore['description'])) ?></p>
                                <?php else: ?>
                                    <p class="mb-2 text-muted">No description yet.</p>
                                <?php endif; ?>
                                <p class="text-muted small mb-0">Last updated <?= e($lastUpdated) ?></p>
                            </div>
                            <div class="d-flex flex-column gap-2 align-items-lg-end text-lg-end">
                                <?php if ($isManagerUser): ?>
                                    <form method="post" action="<?= e(appUrl('family_chore_import.php')) ?>" class="d-inline">
                                        <input type="hidden" name="global_chore_id" value="<?= $choreId ?>">
                                        <button type="submit" class="btn btn-primary">Add to Family</button>
                                    </form>
                                <?php else: ?>
                                    <button class="btn btn-outline-secondary" type="button" disabled>Ping a Family Manager to import</button>
                                <?php endif; ?>
                                <a class="btn btn-outline-danger" href="<?= e(appUrl('global_chore_report.php') . '?id=' . $choreId) ?>">Report</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
