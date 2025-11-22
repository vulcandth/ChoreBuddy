<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/session.php';
require_once __DIR__ . '/../config/db.php';

// guard: family member only
requireFamilyMember();

$user = currentUser();
$pdo = chorebuddyDb();
$familyId = (int) ($user['family_id'] ?? 0);
$isManagerUser = isFamilyManager();
$isOwnerUser = isFamilyOwner();
$isMemberUser = isMember();
$currentUserId = (int) ($user['user_id'] ?? 0);

// fetch family details
$familyStmt = $pdo->prepare('SELECT family_name, join_code FROM families WHERE family_id = :family_id');
$familyStmt->execute([':family_id' => $familyId]);
$family = $familyStmt->fetch();
$familyName = $family['family_name'] ?? 'Your Family';
$familyJoinCode = $family['join_code'] ?? null;

// fetch family members
$membersStmt = $pdo->prepare('SELECT user_id, username, role FROM users WHERE family_id = :family_id ORDER BY FIELD(role, "family_owner", "family_manager", "member"), username');
$membersStmt->execute([':family_id' => $familyId]);
$familyMembers = $membersStmt->fetchAll();
$familyMemberMap = [];
foreach ($familyMembers as $memberRow) {
    $familyMemberMap[(int) $memberRow['user_id']] = $memberRow;
}

// fetch family chores
$choresStmt = $pdo->prepare(
    'SELECT fc.family_chore_id, fc.title, fc.description, fc.frequency, fc.points, fc.assigned_to_user_id, fc.created_at,
            fc.global_chore_id, fc.created_by_user_id,
            assignee.username AS assignee_name, assignee.role AS assignee_role,
            creator.username AS creator_name
     FROM family_chores fc
     LEFT JOIN users assignee ON assignee.user_id = fc.assigned_to_user_id
     LEFT JOIN users creator ON creator.user_id = fc.created_by_user_id
     WHERE fc.family_id = :family_id AND fc.is_active = 1
     ORDER BY fc.created_at DESC'
);
$choresStmt->execute([':family_id' => $familyId]);
$familyChores = $choresStmt->fetchAll();

// fetch linked global chore details
$linkedGlobalChoreIds = [];
foreach ($familyChores as $chore) {
    if ($chore['global_chore_id'] !== null) {
        $linkedGlobalChoreIds[] = (int) $chore['global_chore_id'];
    }
}
$linkedGlobalChoreIds = array_values(array_unique($linkedGlobalChoreIds));

// map of global chore ID to details
$globalChoreDetails = [];
if ($linkedGlobalChoreIds) {
    $placeholders = implode(',', array_fill(0, count($linkedGlobalChoreIds), '?'));
    $globalSql = 'SELECT global_chore_id, status, published_by_user_id FROM global_chores WHERE global_chore_id IN (' . $placeholders . ')';
    $globalStmt = $pdo->prepare($globalSql);
    $globalStmt->execute($linkedGlobalChoreIds);
    while ($row = $globalStmt->fetch()) {
        $globalChoreDetails[(int) $row['global_chore_id']] = $row;
    }
}

$myChores = [];
$unassignedChores = [];
$choreIds = [];
foreach ($familyChores as $chore) {
    $choreIds[] = (int) $chore['family_chore_id']; // collect chore IDs for completion lookup
    if ((int) ($chore['assigned_to_user_id'] ?? 0) === $currentUserId) {
        $myChores[] = $chore; // assigned to current user
    }
    if ($chore['assigned_to_user_id'] === null) {
        $unassignedChores[] = $chore; // unassigned
    }
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$completionMap = [];
$familyCompletedToday = 0;
$myCompletedToday = 0;

if ($choreIds) {
    $placeholders = implode(',', array_fill(0, count($choreIds), '?'));
    $completionSql = 'SELECT family_chore_id, user_id FROM chore_completions WHERE completed_date = ? AND family_chore_id IN (' . $placeholders . ')';
    $completionStmt = $pdo->prepare($completionSql);
    $completionStmt->execute(array_merge([$today], $choreIds));
    while ($row = $completionStmt->fetch()) {
        $choreId = (int) $row['family_chore_id'];
        $completionMap[$choreId][] = (int) $row['user_id'];
        $familyCompletedToday++;
        if ((int) $row['user_id'] === (int) ($user['user_id'] ?? 0)) {
            $myCompletedToday++;
        }
    }
}

$recentActivityStmt = $pdo->prepare(
    'SELECT cc.completed_at, fc.title, u.username
     FROM chore_completions cc
     JOIN family_chores fc ON fc.family_chore_id = cc.family_chore_id
     JOIN users u ON u.user_id = cc.user_id
     WHERE fc.family_id = :family_id
     ORDER BY cc.completed_at DESC
     LIMIT 5'
);
$recentActivityStmt->execute([':family_id' => $familyId]);
$recentActivity = $recentActivityStmt->fetchAll();

$summary = [
    'activeChores' => count($familyChores),
    'myChores' => count($myChores),
    'unassigned' => count($unassignedChores),
    'familyCompletedToday' => $familyCompletedToday,
    'myCompletedToday' => $myCompletedToday,
];
$canSelfAssign = $summary['unassigned'] > 0;
$showChoreActions = $isManagerUser || $canSelfAssign;

$alerts = [];
if (isset($_GET['created'])) {
    $alerts[] = [
        'type' => 'success',
        'message' => $_GET['created'] === 'global'
            ? 'Global chore imported. Check it out below.'
            : 'Custom chore added to your list.',
    ];
}
if (isset($_GET['updated'])) {
    $alerts[] = ['type' => 'success', 'message' => 'Chore updated.'];
}
if (isset($_GET['deleted'])) {
    $alerts[] = ['type' => 'success', 'message' => 'Chore archived and hidden.'];
}
if (isset($_GET['error'])) {
    $alerts[] = ['type' => 'danger', 'message' => 'We couldn\'t find that chore or you don\'t have access.'];
}
if (isset($_GET['assign'])) {
    if ($_GET['assign'] === 'success') {
        $alerts[] = ['type' => 'success', 'message' => 'Chore assigned to you.'];
    } else {
        $alerts[] = ['type' => 'warning', 'message' => 'Couldn\'t assign it—probably already taken.'];
    }
}
if (isset($_GET['publish'])) {
    $publishStatus = $_GET['publish'];
    $alerts[] = match ($publishStatus) {
        'pending' => ['type' => 'success', 'message' => 'Sent to admins for global approval.'],
        'resubmitted' => ['type' => 'success', 'message' => 'Updates sent for review. We\'ll ping you after it\'s approved.'],
        'denied' => ['type' => 'warning', 'message' => 'Can\'t publish because it already points to another global template.'],
        default => ['type' => 'danger', 'message' => 'Couldn\'t publish that chore. Try again.'],
    };
}
if (isset($_GET['undo'])) {
    $alerts[] = match ($_GET['undo']) {
        'success' => ['type' => 'success', 'message' => 'Reopened that chore for today.'],
        'missing' => ['type' => 'warning', 'message' => 'No completion to undo for today.'],
        'denied' => ['type' => 'warning', 'message' => 'You can\'t undo that completion.'],
        default => ['type' => 'danger', 'message' => 'Couldn\'t undo that completion. Try again.'],
    };
}
if (isset($_GET['role_update'])) {
    $alerts[] = match ($_GET['role_update']) {
        'promoted' => ['type' => 'success', 'message' => 'Member bumped up to Family Manager.'],
        'demoted' => ['type' => 'success', 'message' => 'Manager dropped back to Member.'],
        'missing' => ['type' => 'warning', 'message' => 'Couldn\'t find that family member.'],
        'denied' => ['type' => 'warning', 'message' => 'You can\'t change that person\'s role.'],
        'nochange' => ['type' => 'info', 'message' => 'Member already has that role.'],
        default => ['type' => 'danger', 'message' => 'Couldn\'t update that role. Try again.'],
    };
}

function formatFrequency(string $frequency): string
{
    return match ($frequency) {
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        default => 'One-time',
    };
}

function formatGlobalStatus(?array $globalRow, bool $isPublisher): ?array
{
    if (!$globalRow) {
        return null;
    }

    $status = $globalRow['status'] ?? 'pending';
    return match ($status) {
        'approved' => ['label' => 'Published globally', 'class' => 'bg-info text-dark'],
        'pending' => ['label' => $isPublisher ? 'Awaiting admin approval' : 'Global template pending', 'class' => 'bg-warning text-dark'],
        'rejected' => ['label' => $isPublisher ? 'Rejected · update and resubmit' : 'Global template unavailable', 'class' => 'bg-danger'],
        default => null,
    };
}

$completeRedirectMy = 'family_dashboard.php#my-chores';
$completeRedirectFamily = 'family_dashboard.php#family-chores';
$completeAction = appUrl('family_chore_complete.php');
$undoAction = appUrl('family_chore_uncomplete.php');
$pageTitle = 'Family Dashboard';
$bodyClass = 'bg-body-tertiary';
$canViewJoinCode = ($isManagerUser || $isOwnerUser) && $familyJoinCode;
require __DIR__ . '/../templates/partials/page_start.php';
?>
<style>
.family-action-stack {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.family-action-stack > * {
    width: 100%;
}

.family-action-stack form,
.family-action-stack .btn,
.family-action-stack .form-control {
    width: 100%;
}

.family-chore-description {
    word-break: break-word;
}
</style>
<div class="container py-5">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-lg-between mb-4">
        <div>
            <p class="text-muted small mb-1">Family Dashboard</p>
            <h1 class="h3 mb-1"><?= e($familyName) ?></h1>
            <p class="text-muted mb-0">Logged in as <?= e($user['username'] ?? '') ?> · <?= e(roleLabel($user['role'] ?? null)) ?></p>
        </div>
        <?php if ($isManagerUser): ?>
            <div class="mt-3 mt-lg-0 d-flex gap-2 dashboard-actions">
                <a class="btn btn-primary" href="<?= e(appUrl('family_chore_create.php')) ?>">Add Custom Chore</a>
                <a class="btn btn-outline-secondary" href="<?= e(appUrl('family_chore_create.php')) ?>#import">Browse Global Chores</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if (isset($_GET['complete'])): ?>
        <?php
        $status = $_GET['complete'];
        $alerts[] = match ($status) {
            'success' => ['type' => 'success', 'message' => 'Nice! Marked complete for today.'],
            'duplicate' => ['type' => 'info', 'message' => 'Already marked as done today.'],
            'denied' => ['type' => 'warning', 'message' => 'You are not allowed to complete that chore.'],
            default => ['type' => 'danger', 'message' => 'Couldn\'t record that completion. Try again.'],
        };
        ?>
    <?php endif; ?>

    <?php if ($canViewJoinCode): ?>
        <div class="alert alert-info d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3" role="alert">
            <div>
                <p class="fw-semibold mb-1">Family Join Code</p>
                <p class="mb-0 small text-muted">Drop this to anyone who needs into the family.</p>
            </div>
            <code class="fs-4"><?= e($familyJoinCode) ?></code>
        </div>
    <?php endif; ?>

    <?php foreach ($alerts as $alert): ?>
        <div class="alert alert-<?= e($alert['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($alert['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>

    <div class="summary-grid mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted mb-1 small">Active family chores</p>
                <h2 class="h4 mb-0"><?= $summary['activeChores'] ?></h2>
            </div>
        </div>
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted mb-1 small">My assigned chores</p>
                <h2 class="h4 mb-0"><?= $summary['myChores'] ?></h2>
            </div>
        </div>
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted mb-1 small">Completed today · family</p>
                <h2 class="h4 mb-0"><?= $summary['familyCompletedToday'] ?></h2>
            </div>
        </div>
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-muted mb-1 small">Unassigned chores</p>
                <h2 class="h4 mb-0"><?= $summary['unassigned'] ?></h2>
            </div>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        <div class="col-lg-7">
            <div class="card shadow-sm" id="my-chores">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">My Chores</h2>
                        <span class="badge bg-secondary"><?= $summary['myChores'] ?> assigned</span>
                    </div>
                    <?php if (!$myChores): ?>
                        <p class="text-muted mb-0">Nothing on your list yet.</p>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($myChores as $chore): ?>
                                <?php
                                $completedByMeToday = in_array((int) ($user['user_id'] ?? 0), $completionMap[$chore['family_chore_id']] ?? [], true);
                                ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="me-3">
                                            <h3 class="h6 mb-1"><?= e($chore['title']) ?></h3>
                                            <p class="text-muted small mb-1"><?= e($chore['description'] ?? 'No notes yet.') ?></p>
                                            <div class="d-flex flex-wrap gap-2 small">
                                                <span class="badge bg-light text-dark"><?= e(formatFrequency($chore['frequency'])) ?></span>
                                                <span class="badge bg-light text-dark"><?= e($chore['points']) ?> pts</span>
                                                <?php if ($completedByMeToday): ?>
                                                    <span class="badge bg-success">Done today</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark">Still needs doing</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php if ($completedByMeToday): ?>
                                            <form method="post" action="<?= e($undoAction) ?>" class="w-100" style="max-width: 260px;">
                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                <input type="hidden" name="redirect_to" value="<?= e($completeRedirectMy) ?>">
                                                <input type="hidden" name="completed_by" value="<?= (int) $currentUserId ?>">
                                                <div class="d-flex flex-column gap-2">
                                                    <span class="text-success small">Already checked off today.</span>
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Undo completion</button>
                                                </div>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" action="<?= e($completeAction) ?>" class="w-100" style="max-width: 260px;">
                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                <input type="hidden" name="redirect_to" value="<?= e($completeRedirectMy) ?>">
                                                <div class="d-flex flex-column gap-2">
                                                    <input type="text" class="form-control form-control-sm" name="notes" maxlength="255" placeholder="Drop a quick note (optional)">
                                                    <button type="submit" class="btn btn-success btn-sm">Mark Complete</button>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5">Recent Activity</h2>
                    <?php if (!$recentActivity): ?>
                        <p class="text-muted mb-0">Nobody's logged anything yet.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($recentActivity as $activity): ?>
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong><?= e($activity['username']) ?></strong>
                                            <p class="mb-0 small text-muted">completed "<?= e($activity['title']) ?>"</p>
                                        </div>
                                        <span class="small text-muted">
                                            <?= e(date('n/j g:ia', strtotime($activity['completed_at']))) ?>
                                        </span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="h5">Family Members</h2>
                    <?php if (!$familyMembers): ?>
                        <p class="text-muted mb-0">You're the only one here so far.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($familyMembers as $member): ?>
                                <?php
                                    $memberId = (int) ($member['user_id'] ?? 0);
                                $memberRole = $member['role'] ?? 'member';
                                $roleDisplay = roleLabel($memberRole);
                                $isCurrentMember = $memberId === $currentUserId;
                                $roleBadgeClass = match ($memberRole) {
                                    'family_owner' => 'bg-primary',
                                    'family_manager' => 'bg-info text-dark',
                                    default => 'bg-light text-dark',
                                };
                                $canPromoteMember = $isOwnerUser && !$isCurrentMember && $memberRole === 'member';
                                $canDemoteMember = $isOwnerUser && !$isCurrentMember && $memberRole === 'family_manager';
                                ?>
                                <li class="list-group-item">
                                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                        <div>
                                            <div class="fw-semibold mb-1"><?= e($member['username']) ?><?= $isCurrentMember ? ' (You)' : '' ?></div>
                                            <div class="text-muted small">Role: <?= e($roleDisplay) ?></div>
                                        </div>
                                        <div class="d-flex flex-column align-items-md-end gap-2">
                                            <span class="badge <?= e($roleBadgeClass) ?> align-self-start align-self-md-end"><?= e($roleDisplay) ?></span>
                                            <?php if ($canPromoteMember): ?>
                                                <form method="post" action="<?= e(appUrl('family_member_role.php')) ?>" class="d-grid">
                                                    <input type="hidden" name="member_id" value="<?= $memberId ?>">
                                                    <input type="hidden" name="action" value="promote_manager">
                                                    <button type="submit" class="btn btn-outline-primary btn-sm">Promote to Manager</button>
                                                </form>
                                            <?php elseif ($canDemoteMember): ?>
                                                <form method="post" action="<?= e(appUrl('family_member_role.php')) ?>" class="d-grid">
                                                    <input type="hidden" name="member_id" value="<?= $memberId ?>">
                                                    <input type="hidden" name="action" value="demote_member">
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Demote to Member</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-12">
            <div class="card shadow-sm" id="family-chores">
                <div class="card-body">
                    <div class="d-flex flex-column flex-lg-row justify-content-lg-between align-items-lg-center mb-3 gap-2">
                        <div>
                            <h2 class="h5 mb-0">Family Chores</h2>
                            <p class="text-muted small mb-0">Shared list for the whole fam</p>
                        </div>
                        <span class="badge bg-secondary align-self-lg-start"><?= $summary['activeChores'] ?> active</span>
                    </div>
                    <?php if (!$familyChores): ?>
                        <p class="text-muted mb-0">No chores yet. Family Managers can import from the global list or make a custom one.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col">Chore</th>
                                        <th scope="col">Assignee</th>
                                        <th scope="col">Frequency</th>
                                        <th scope="col">Points</th>
                                        <th scope="col">Status</th>
                                        <?php if ($showChoreActions): ?>
                                            <th scope="col" class="text-end">Actions</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($familyChores as $chore): ?>
                                    <?php
                                    $completedTodayUsers = $completionMap[$chore['family_chore_id']] ?? [];
                                    $completedToday = !empty($completedTodayUsers);
                                    $isUnassigned = $chore['assigned_to_user_id'] === null;
                                    $assignedToMe = (int) ($chore['assigned_to_user_id'] ?? 0) === $currentUserId;
                                    $completedByMe = in_array($currentUserId, $completedTodayUsers, true);
                                    $completedByNames = array_map(
                                        static fn (int $id) => $familyMemberMap[$id]['username'] ?? ('Member #' . $id),
                                        $completedTodayUsers
                                    );
                                    $canCompleteChore = $isManagerUser || $assignedToMe;
                                    $managerUndoAvailable = $isManagerUser && $completedToday && (!$completedByMe || count($completedTodayUsers) > 1);
                                    $singleCompletionUserId = null;
                                    if (count($completedTodayUsers) === 1) {
                                        $firstKey = array_key_first($completedTodayUsers);
                                        $singleCompletionUserId = (int) $completedTodayUsers[$firstKey];
                                    }
                                    $globalRow = $chore['global_chore_id'] !== null ? ($globalChoreDetails[(int) $chore['global_chore_id']] ?? null) : null;
                                    $isGlobalPublisher = $globalRow && (int) ($globalRow['published_by_user_id'] ?? 0) === $currentUserId;
                                    $globalStatus = formatGlobalStatus($globalRow, $isGlobalPublisher);
                                    $canPublish = $isManagerUser && (
                                        $chore['global_chore_id'] === null ||
                                        ($globalRow && $isGlobalPublisher && ($globalRow['status'] ?? '') === 'rejected')
                                    );
                                    $publishButtonLabel = $chore['global_chore_id'] === null ? 'Publish Globally' : 'Resubmit for Approval';
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($chore['title']) ?></strong>
                                            <p class="text-muted small mb-1">Created by <?= e($chore['creator_name'] ?? 'Unknown') ?></p>
                                            <?php if ($chore['description']): ?>
                                                <p class="text-muted small mb-0 family-chore-description"><?= e($chore['description']) ?></p>
                                            <?php endif; ?>
                                            <?php if ($globalStatus): ?>
                                                <span class="badge <?= e($globalStatus['class']) ?> mt-2"><?= e($globalStatus['label']) ?></span>
                                            <?php elseif ($chore['global_chore_id'] !== null): ?>
                                                <span class="badge bg-light text-dark mt-2">Imported from global library</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($chore['assignee_name'] ?? 'Unassigned') ?></td>
                                        <td><?= e(formatFrequency($chore['frequency'])) ?></td>
                                        <td><?= e($chore['points']) ?></td>
                                        <td>
                                            <?php if ($completedToday): ?>
                                                <span class="badge bg-success">Done today</span>
                                                <?php if ($completedByNames): ?>
                                                    <p class="small text-muted mb-0">By <?= e(implode(', ', $completedByNames)) ?></p>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Needs doing</span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($showChoreActions): ?>
                                            <td class="align-top">
                                                <div class="family-action-stack">
                                                    <?php if ($isUnassigned): ?>
                                                        <form method="post" action="<?= e(appUrl('family_chore_self_assign.php')) ?>">
                                                            <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                            <button type="submit" class="btn btn-success btn-sm">Self-Assign</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if ($canCompleteChore): ?>
                                                        <?php if ($completedByMe): ?>
                                                            <form method="post" action="<?= e($undoAction) ?>" class="d-flex flex-column gap-2 align-items-stretch">
                                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                                <input type="hidden" name="redirect_to" value="<?= e($completeRedirectFamily) ?>">
                                                                <input type="hidden" name="completed_by" value="<?= (int) $currentUserId ?>">
                                                                <span class="small text-success">Completed by you</span>
                                                                <button type="submit" class="btn btn-outline-secondary btn-sm">Undo</button>
                                                            </form>
                                                        <?php else: ?>
                                                            <form method="post" action="<?= e($completeAction) ?>" class="d-flex flex-column gap-2 align-items-stretch">
                                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                                <input type="hidden" name="redirect_to" value="<?= e($completeRedirectFamily) ?>">
                                                                <input type="text" class="form-control form-control-sm" name="notes" maxlength="255" placeholder="Drop a quick note (optional)">
                                                                <button type="submit" class="btn btn-success btn-sm">Mark Complete</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <?php if ($isManagerUser): ?>
                                                        <?php if ($managerUndoAvailable): ?>
                                                            <form method="post" action="<?= e($undoAction) ?>" class="d-flex flex-column gap-2 align-items-stretch">
                                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                                <input type="hidden" name="redirect_to" value="<?= e($completeRedirectFamily) ?>">
                                                                <?php if ($singleCompletionUserId !== null): ?>
                                                                    <input type="hidden" name="completed_by" value="<?= (int) $singleCompletionUserId ?>">
                                                                <?php endif; ?>
                                                                <button type="submit" class="btn btn-outline-secondary btn-sm">Mark Not Complete</button>
                                                            </form>
                                                        <?php endif; ?>
                                                        <a class="btn btn-outline-primary btn-sm" href="<?= e(appUrl('family_chore_edit.php?id=' . $chore['family_chore_id'])) ?>">Edit</a>
                                                        <form method="post" action="<?= e(appUrl('family_chore_delete.php')) ?>" onsubmit="return confirm('Archive this chore? It will disappear from the dashboard.');" class="d-flex">
                                                            <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                            <button type="submit" class="btn btn-outline-danger btn-sm">Archive</button>
                                                        </form>
                                                        <?php if ($canPublish): ?>
                                                            <form method="post" action="<?= e(appUrl('family_chore_publish.php')) ?>" onsubmit="return confirm('Submit this chore to the global library?');" class="d-flex">
                                                                <input type="hidden" name="family_chore_id" value="<?= (int) $chore['family_chore_id'] ?>">
                                                                <button type="submit" class="btn btn-outline-secondary btn-sm"><?= e($publishButtonLabel) ?></button>
                                                            </form>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        <?php endif; ?>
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
</div>
<?php require __DIR__ . '/../templates/partials/page_end.php'; ?>
