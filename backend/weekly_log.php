<?php
// ============================================================
// Weekly Log (Phase 4): student writes a short diary entry per
// week (work done / problems / next week) on their project.
// Supervisor + admin can read. See migration_weekly_log.sql.
// Functions + card renderer in one file.
// ============================================================
require_once __DIR__ . '/milestones.php'; // for milestone_valid_date()

function weekly_log_tables_ready($conn)
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'weekly_logs'");
    if (!$stmt) return $ready = false;
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $ready = $row && (int)$row[0] > 0;
}

function weekly_logs_list($conn, $project_id)
{
    if (!weekly_log_tables_ready($conn)) return [];
    $stmt = mysqli_prepare($conn,
        "SELECT * FROM weekly_logs WHERE project_id = ? ORDER BY week_start DESC");
    if (!$stmt) return [];
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

function weekly_log_latest($conn, $project_id)
{
    $list = weekly_logs_list($conn, $project_id);
    return $list[0] ?? null;
}

/** Insert or update the entry for (project, week_start). Returns success. */
function weekly_log_save($conn, $project_id, $student_id, $week_start, $work_done, $problems, $next_week)
{
    if (!weekly_log_tables_ready($conn)) return false;
    $stmt = mysqli_prepare($conn,
        "INSERT INTO weekly_logs (project_id, student_id, week_start, work_done, problems, next_week)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), work_done = VALUES(work_done),
                                 problems = VALUES(problems), next_week = VALUES(next_week)");
    if (!$stmt) return false;
    $problems = $problems !== '' ? $problems : null;
    $next_week = $next_week !== '' ? $next_week : null;
    mysqli_stmt_bind_param($stmt, 'iissss', $project_id, $student_id, $week_start, $work_done, $problems, $next_week);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function weekly_log_delete($conn, $log_id, $student_id)
{
    if (!weekly_log_tables_ready($conn)) return false;
    $stmt = mysqli_prepare($conn, "DELETE FROM weekly_logs WHERE id = ? AND student_id = ?");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, 'ii', $log_id, $student_id);
    $executed = mysqli_stmt_execute($stmt);
    $ok = $executed && mysqli_stmt_affected_rows($stmt) > 0; // false when not the owner
    mysqli_stmt_close($stmt);
    return $ok;
}

function mentra_weekly_log_flash()
{
    if (empty($_GET['wl_msg'])) return '';
    $ok = ($_GET['wl_status'] ?? '') === 'ok';
    $cls = $ok ? 'gh-alert gh-alert-ok' : 'gh-alert gh-alert-err';
    return '<div class="' . $cls . '">' . htmlspecialchars($_GET['wl_msg']) . '</div>';
}

/**
 * Weekly log card for project detail pages.
 * $opts: return_to, student_id (admin redirect), can_write (student owner), range
 */
function mentra_render_weekly_log_card($conn, array $project, array $opts = [])
{
    $returnTo = $opts['return_to'] ?? 'project_view';
    $canWrite = $opts['can_write'] ?? false;
    $range = (int)($opts['range'] ?? 30);
    $ready = weekly_log_tables_ready($conn);

    $h = '<div class="ms-card"><h3 class="gh-title"><i class="ti ti-calendar"></i> Weekly Log</h3>';

    if (!$ready) {
        $h .= '<p class="gh-empty">⚠ Weekly log is not set up yet. Run <code>database/migration_weekly_log.sql</code> in phpMyAdmin.</p></div>';
        return $h;
    }

    $list = weekly_logs_list($conn, (int)$project['id']);
    $edit_id = (int)($_GET['edit_log'] ?? 0);
    $editing = null;
    if ($canWrite && $edit_id > 0) {
        foreach ($list as $row) {
            if ((int)$row['id'] === $edit_id) { $editing = $row; break; }
        }
    }

    if (empty($list)) {
        $h .= '<p class="gh-empty">' . ($canWrite
            ? 'No weekly log yet — write your first entry below.'
            : 'No weekly log entries yet.') . '</p>';
    } else {
        $h .= '<ul class="ms-list">';
        foreach ($list as $row) {
            $h .= '<li class="ms-item"><div class="ms-item-main">'
               . '<span class="ms-item-title">Week of ' . date('d M Y', strtotime($row['week_start'])) . '</span>'
               . '<span class="ms-desc"><strong style="color:#c2d5e3;">Work done:</strong> ' . nl2br(htmlspecialchars($row['work_done'])) . '</span>';
            if (!empty($row['problems'])) {
                $h .= '<span class="ms-desc"><strong style="color:#fca5a5;">Problems:</strong> ' . nl2br(htmlspecialchars($row['problems'])) . '</span>';
            }
            if (!empty($row['next_week'])) {
                $h .= '<span class="ms-desc"><strong style="color:#5bc8f5;">Next week:</strong> ' . nl2br(htmlspecialchars($row['next_week'])) . '</span>';
            }
            $h .= '</div>';
            if ($canWrite) {
                $h .= '<div class="ms-item-actions">'
                   . '<a href="?id=' . (int)$project['id'] . '&range=' . $range . '&edit_log=' . (int)$row['id'] . ($opts['range_url'] ?? '') . '" class="ms-toggle-btn is-done" style="text-decoration:none;"><i class="ti ti-pencil"></i> Edit</a>'
                   . '<form method="POST" action="../backend/weekly_log_action.php" class="ms-inline-form" onsubmit="return confirm(\'Delete this weekly log entry?\');">'
                   . '<input type="hidden" name="action" value="delete">'
                   . '<input type="hidden" name="log_id" value="' . (int)$row['id'] . '">'
                   . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
                   . '<input type="hidden" name="return_to" value="' . htmlspecialchars($returnTo) . '">'
                   . '<input type="hidden" name="student_id" value="' . (int)($opts['student_id'] ?? 0) . '">'
                   . '<input type="hidden" name="range" value="' . $range . '">'
                   . '<button type="submit" class="ms-delete-btn" title="Delete entry"><i class="ti ti-trash"></i></button></form>'
                   . '</div>';
            }
            $h .= '</li>';
        }
        $h .= '</ul>';
    }

    if ($canWrite) {
        $val = fn($k) => $editing ? htmlspecialchars($editing[$k] ?? '') : '';
        $h .= '<form method="POST" action="../backend/weekly_log_action.php" class="ms-add-form">'
           . '<input type="hidden" name="action" value="save">'
           . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
           . '<input type="hidden" name="return_to" value="' . htmlspecialchars($returnTo) . '">'
           . '<input type="hidden" name="student_id" value="' . (int)($opts['student_id'] ?? 0) . '">'
           . '<input type="hidden" name="range" value="' . $range . '">'
           . '<h4 class="ms-add-title">' . ($editing ? 'Edit weekly log' : 'Add weekly log') . '</h4>'
           . '<label class="wl-label">Week starting (Monday)
             <input type="date" name="week_start" required value="' . ($editing ? $val('week_start') : gmdate('Y-m-d')) . '"></label>'
           . '<label class="wl-label">Work done *
             <textarea name="work_done" rows="3" required placeholder="What did you complete this week?">' . $val('work_done') . '</textarea></label>'
           . '<label class="wl-label">Problems faced
             <textarea name="problems" rows="2" placeholder="Any blockers? (optional)">' . $val('problems') . '</textarea></label>'
           . '<label class="wl-label">Plan for next week
             <textarea name="next_week" rows="2" placeholder="Next tasks (optional)">' . $val('next_week') . '</textarea></label>'
           . '<button type="submit" class="ms-btn">' . ($editing ? 'Save changes' : 'Save weekly log') . '</button>'
           . ($editing ? ' <a href="?id=' . (int)$project['id'] . '&range=' . $range . '" class="ms-hint">Cancel edit</a>' : '')
           . '</form>';
    }

    return $h . '</div>';
}
