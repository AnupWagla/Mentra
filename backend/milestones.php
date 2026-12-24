<?php
// ============================================================
// Milestones + deadline + progress (Phase 1).
// Progress % is always computed from the milestones table
// (done / total) — single source of truth, nothing to drift.
// See database/migration_milestones.sql (run once).
// Functions-only file: safe to include from any page / CLI.
// ============================================================

/** Has the milestones migration been run? (cached per-request) */
function milestones_tables_ready($conn)
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $ready = false;

    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'milestones'");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$row || (int)$row[0] === 0) {
            return $ready;
        }
    }

    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'projects'
           AND COLUMN_NAME = 'deadline'");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $ready = $row && (int)$row[0] > 0;
    }
    return $ready;
}

/** Permission matrix (same pattern as GitHub sync). */
function milestone_can_manage($conn, array $project, $role, $user_id)
{
    if ($role === 'admin') {
        return true;
    }
    if ($role === 'student') {
        return (int)($project['student_id'] ?? 0) === (int)$user_id;
    }
    if ($role === 'supervisor') {
        $stmt = mysqli_prepare($conn,
            "SELECT id FROM supervisor_assignments WHERE project_id = ? AND supervisor_id = ?");
        if (!$stmt) {
            return false;
        }
        $pid = (int)$project['id'];
        mysqli_stmt_bind_param($stmt, 'ii', $pid, $user_id);
        mysqli_stmt_execute($stmt);
        $allowed = mysqli_fetch_row(mysqli_stmt_get_result($stmt)) !== null;
        mysqli_stmt_close($stmt);
        return $allowed;
    }
    return false;
}

/** Only supervisor (assigned) or admin may set/change a project's deadline. */
function milestone_can_set_deadline($conn, array $project, $role, $user_id)
{
    if ($role === 'student') {
        return false;
    }
    return milestone_can_manage($conn, $project, $role, $user_id);
}

function milestone_can_delete(array $project, $role, $user_id)
{
    if ($role === 'admin') {
        return true;
    }
    return $role === 'student' && (int)($project['student_id'] ?? 0) === (int)$user_id;
}

/** All milestones of a project, pending first then oldest first. */
function milestones_list($conn, $project_id)
{
    if (!milestones_tables_ready($conn)) {
        return [];
    }
    $stmt = mysqli_prepare($conn,
        "SELECT * FROM milestones WHERE project_id = ?
         ORDER BY is_done ASC, due_date IS NULL ASC, due_date ASC, created_at ASC");
    if (!$stmt) {
        return [];
    }
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Progress summary: done/total/percent + next upcoming due date.
 * Percent is 0 when there are no milestones.
 */
function milestones_progress($conn, $project_id)
{
    $empty = ['done' => 0, 'total' => 0, 'percent' => 0, 'next_due_date' => null];
    if (!milestones_tables_ready($conn)) {
        return $empty;
    }

    $stmt = mysqli_prepare($conn,
        "SELECT
            COUNT(*) AS total,
            COALESCE(SUM(is_done = 1), 0) AS done,
            MIN(CASE WHEN is_done = 0 AND due_date IS NOT NULL THEN due_date END) AS next_due
         FROM milestones WHERE project_id = ?");
    if (!$stmt) {
        return $empty;
    }
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $total   = (int)($row['total'] ?? 0);
    $done    = (int)($row['done'] ?? 0);
    $percent = $total > 0 ? (int)round($done / $total * 100) : 0;

    return [
        'done'          => $done,
        'total'         => $total,
        'percent'       => $percent,
        'next_due_date' => $row['next_due'] ?? null,
    ];
}

/**
 * Deadline health for a project row. $percent = milestones progress (0-100).
 * Returns ['state' => done|overdue|due_soon|upcoming|none, 'label' => ..., 'days' => ?int]
 */
function milestone_deadline_status(array $project, $percent, $today = null)
{
    $today = $today ?: gmdate('Y-m-d');
    $deadline = $project['deadline'] ?? null;

    if (empty($deadline)) {
        return ['state' => 'none', 'label' => 'No deadline', 'days' => null];
    }
    if ((int)$percent >= 100) {
        return ['state' => 'done', 'label' => 'Completed by ' . date('d M Y', strtotime($deadline)), 'days' => null];
    }

    $days = (int)((new DateTimeImmutable($today))->diff(new DateTimeImmutable($deadline))->format('%r%a'));
    $pretty = date('d M Y', strtotime($deadline));

    if ($days < 0) {
        return ['state' => 'overdue', 'label' => 'Deadline passed · ' . $pretty, 'days' => $days];
    }
    if ($days === 0) {
        return ['state' => 'due_soon', 'label' => 'Due today · ' . $pretty, 'days' => 0];
    }
    if ($days <= 3) {
        return ['state' => 'due_soon', 'label' => "Due in {$days} day" . ($days === 1 ? '' : 's') . ' · ' . $pretty, 'days' => $days];
    }
    return ['state' => 'upcoming', 'label' => 'Deadline: ' . $pretty, 'days' => $days];
}

/** Per-milestone due chip state: overdue|due_soon|upcoming|done|none */
function milestone_due_state(array $milestone, $today = null)
{
    if ((int)($milestone['is_done'] ?? 0) === 1) {
        return 'done';
    }
    if (empty($milestone['due_date'])) {
        return 'none';
    }
    $today = $today ?: gmdate('Y-m-d');
    $days = (int)((new DateTimeImmutable($today))->diff(new DateTimeImmutable($milestone['due_date']))->format('%r%a'));
    if ($days < 0) return 'overdue';
    if ($days <= 3) return 'due_soon';
    return 'upcoming';
}

/**
 * Cumulative progress % per day for the last $days days (the "line going up").
 * Completions before the window count as the starting level.
 * Returns ['series' => ['Y-m-d' => float pct], 'completions' => ['Y-m-d' => count]]
 */
function milestones_progress_series($conn, $project_id, $days = 30)
{
    $days = max(1, (int)$days);
    $series = [];
    $cursor = new DateTimeImmutable("-" . ($days - 1) . " days");
    for ($i = 0; $i < $days; $i++) {
        $series[$cursor->format('Y-m-d')] = 0.0;
        $cursor = $cursor->modify('+1 day');
    }
    $result = ['series' => $series, 'completions' => []];

    if (!milestones_tables_ready($conn)) {
        return $result;
    }

    $prog = milestones_progress($conn, $project_id);
    $total = $prog['total'];
    if ($total === 0) {
        return $result;
    }

    $stmt = mysqli_prepare($conn,
        "SELECT DATE(completed_at) AS d, COUNT(*) AS c FROM milestones
         WHERE project_id = ? AND is_done = 1 AND completed_at IS NOT NULL
         GROUP BY DATE(completed_at)");
    if (!$stmt) {
        return $result;
    }
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $byDay = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $byDay[$row['d']] = (int)$row['c'];
    }
    mysqli_stmt_close($stmt);

    $startDate = array_key_first($series);
    $doneSoFar = 0;
    foreach ($byDay as $d => $c) {
        if ($d < $startDate) {
            $doneSoFar += $c;
        }
    }

    foreach (array_keys($series) as $d) {
        if (isset($byDay[$d])) {
            $doneSoFar += $byDay[$d];
            $result['completions'][$d] = $byDay[$d];
        }
        $series[$d] = round($doneSoFar / $total * 100, 1);
    }
    $result['series'] = $series;
    return $result;
}

/** Validate a YYYY-MM-DD date string. Returns the string or null when empty/invalid. */
function milestone_valid_date($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    if ($dt === false || $dt->format('Y-m-d') !== $value) {
        return false;
    }
    return $value;
}
