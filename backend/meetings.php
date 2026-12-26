<?php
// ============================================================
// Meeting Requests (Phase 4): student requests a meeting with
// proposed date/time + purpose; assigned supervisor (or admin)
// approves / rejects / marks completed with an optional note.
// See migration_meetings.sql. Functions + card renderer.
// ============================================================
require_once __DIR__ . '/milestones.php'; // milestone_can_manage()

/** Only the assigned supervisor or an admin may approve/reject a meeting. */
function meeting_can_respond($conn, array $project, $role, $user_id)
{
    if ($role === 'student') {
        return false;
    }
    return milestone_can_manage($conn, $project, $role, $user_id);
}

function meetings_tables_ready($conn)
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'meetings'");
    if (!$stmt) return $ready = false;
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $ready = $row && (int)$row[0] > 0;
}

function meetings_list($conn, $project_id)
{
    if (!meetings_tables_ready($conn)) return [];
    $stmt = mysqli_prepare($conn,
        "SELECT m.*, u.full_name AS requester_name
         FROM meetings m JOIN users u ON u.id = m.requested_by
         WHERE m.project_id = ?
         ORDER BY (m.status = 'Pending') DESC, m.proposed_at ASC");
    if (!$stmt) return [];
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

function meetings_pending_count($conn, $project_id)
{
    if (!meetings_tables_ready($conn)) return 0;
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM meetings WHERE project_id = ? AND status = 'Pending'");
    if (!$stmt) return 0;
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? (int)$row[0] : 0;
}

/** Assigned supervisor id for a project (or null). */
function meetings_assigned_supervisor($conn, $project_id)
{
    $stmt = mysqli_prepare($conn,
        "SELECT supervisor_id FROM supervisor_assignments WHERE project_id = ? LIMIT 1");
    if (!$stmt) return null;
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? (int)$row[0] : null;
}

function meeting_request($conn, $project_id, $requested_by, $title, $purpose, $proposed_at)
{
    if (!meetings_tables_ready($conn)) return false;
    $sup_id = meetings_assigned_supervisor($conn, $project_id);
    $stmt = mysqli_prepare($conn,
        "INSERT INTO meetings (project_id, requested_by, supervisor_id, title, purpose, proposed_at)
         VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) return false;
    $purpose = $purpose !== '' ? $purpose : null;
    mysqli_stmt_bind_param($stmt, 'iiisss', $project_id, $requested_by, $sup_id, $title, $purpose, $proposed_at);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function meeting_respond($conn, $meeting_id, $status, $note)
{
    if (!meetings_tables_ready($conn)) return false;
    if (!in_array($status, ['Approved', 'Rejected', 'Completed'], true)) return false;
    $stmt = mysqli_prepare($conn,
        "UPDATE meetings SET status = ?, response_note = ? WHERE id = ?");
    if (!$stmt) return false;
    $note = $note !== '' ? mb_substr($note, 0, 500) : null;
    mysqli_stmt_bind_param($stmt, 'ssi', $status, $note, $meeting_id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function meeting_cancel($conn, $meeting_id, $requested_by)
{
    if (!meetings_tables_ready($conn)) return false;
    $stmt = mysqli_prepare($conn,
        "DELETE FROM meetings WHERE id = ? AND requested_by = ? AND status = 'Pending'");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, 'ii', $meeting_id, $requested_by);
    $executed = mysqli_stmt_execute($stmt);
    $ok = $executed && mysqli_stmt_affected_rows($stmt) > 0; // false when not pending/not requester
    mysqli_stmt_close($stmt);
    return $ok;
}

function mentra_meeting_flash()
{
    if (empty($_GET['mt_msg'])) return '';
    $ok = ($_GET['mt_status'] ?? '') === 'ok';
    $cls = $ok ? 'gh-alert gh-alert-ok' : 'gh-alert gh-alert-err';
    return '<div class="' . $cls . '">' . htmlspecialchars($_GET['mt_msg']) . '</div>';
}

function mentra_meeting_status_pill($status)
{
    $tones = [
        'Pending'   => ['var(--st-pending)', 'var(--pending-a35)', 'var(--pending-a12)'],
        'Approved'  => ['var(--st-ok)', 'var(--ok-a35)', 'var(--ok-a12)'],
        'Rejected'  => ['var(--st-danger)', 'var(--danger-a35)', 'var(--danger-a12)'],
        'Completed' => ['var(--st-progress)', 'var(--st-progress-a35)', 'var(--st-progress-bg)'],
    ];
    $tone = $tones[$status] ?? ['var(--st-neutral)', 'var(--border)', 'var(--st-neutral-bg)'];
    return '<span class="ms-badge" style="color:' . $tone[0] . ';border-color:' . $tone[1] . ';background:' . $tone[2] . ';">'
         . htmlspecialchars($status) . '</span>';
}

/**
 * Meetings card for project detail pages.
 * $opts: return_to, student_id, range, can_request (student owner),
 *        can_respond (assigned supervisor/admin), user_id (cancel check)
 */
function mentra_render_meetings_card($conn, array $project, array $opts = [])
{
    $returnTo = $opts['return_to'] ?? 'project_view';
    $canRequest = $opts['can_request'] ?? false;
    $canRespond = $opts['can_respond'] ?? false;
    $userId = (int)($opts['user_id'] ?? 0);
    $range = (int)($opts['range'] ?? 30);
    $ready = meetings_tables_ready($conn);

    $h = '<div class="ms-card"><div class="gh-head"><h3 class="gh-title"><i class="ti ti-users"></i> Meeting Requests</h3>';
    if ($ready) {
        $pending = meetings_pending_count($conn, (int)$project['id']);
        if ($pending > 0) {
            $h .= '<span class="ms-badge" style="color:var(--st-pending);border-color:var(--pending-a35);background:var(--pending-a12);">' . $pending . ' pending</span>';
        }
    }
    $h .= '</div>';

    if (!$ready) {
        $h .= '<p class="gh-empty">⚠ Meetings are not set up yet. Run <code>database/migration_meetings.sql</code> in phpMyAdmin.</p></div>';
        return $h;
    }

    $fields = function ($with_range = true) use ($returnTo, $opts, $range) {
        return '<input type="hidden" name="return_to" value="' . htmlspecialchars($returnTo) . '">'
             . '<input type="hidden" name="student_id" value="' . (int)($opts['student_id'] ?? 0) . '">'
             . ($with_range ? '<input type="hidden" name="range" value="' . $range . '">' : '');
    };

    $list = meetings_list($conn, (int)$project['id']);
    if (empty($list)) {
        $h .= '<p class="gh-empty">' . ($canRequest
            ? 'No meetings yet — request one below when you need supervisor guidance.'
            : 'No meeting requests for this project yet.') . '</p>';
    } else {
        $h .= '<ul class="ms-list">';
        foreach ($list as $m) {
            $mine = (int)$m['requested_by'] === $userId;
            $h .= '<li class="ms-item"><div class="ms-item-main">'
               . '<span class="ms-item-title">' . htmlspecialchars($m['title']) . ' ' . mentra_meeting_status_pill($m['status']) . '</span>'
               . '<span class="ms-desc"><i class="ti ti-clock"></i> ' . date('d M Y, g:i A', strtotime($m['proposed_at']))
               . ' · requested by ' . htmlspecialchars($m['requester_name']) . '</span>';
            if (!empty($m['purpose'])) {
                $h .= '<span class="ms-desc">' . nl2br(htmlspecialchars($m['purpose'])) . '</span>';
            }
            if (!empty($m['response_note'])) {
                $h .= '<span class="ms-desc"><strong style="color:var(--text);">Response:</strong> ' . htmlspecialchars($m['response_note']) . '</span>';
            }
            $h .= '</div><div class="ms-item-actions">';

            if ($canRespond) {
                $h .= '<form method="POST" action="../backend/meeting_action.php" class="mt-respond-form">'
                   . '<input type="hidden" name="action" value="respond">'
                   . '<input type="hidden" name="meeting_id" value="' . (int)$m['id'] . '">'
                   . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
                   . $fields()
                   . '<select name="status">'
                   . '<option value="Approved"' . ($m['status'] === 'Approved' ? ' selected' : '') . '>Approved</option>'
                   . '<option value="Rejected"' . ($m['status'] === 'Rejected' ? ' selected' : '') . '>Rejected</option>'
                   . '<option value="Completed"' . ($m['status'] === 'Completed' ? ' selected' : '') . '>Completed</option>'
                   . '</select>'
                   . '<input type="text" name="response_note" placeholder="Note (optional)" maxlength="500" value="' . htmlspecialchars($m['response_note'] ?? '') . '">'
                   . '<button type="submit" class="ms-toggle-btn is-done">Respond</button>'
                   . '</form>';
            }
            if ($mine && $m['status'] === 'Pending') {
                $h .= '<form method="POST" action="../backend/meeting_action.php" class="ms-inline-form" onsubmit="return confirm(\'Cancel this meeting request?\');">'
                   . '<input type="hidden" name="action" value="cancel">'
                   . '<input type="hidden" name="meeting_id" value="' . (int)$m['id'] . '">'
                   . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
                   . $fields()
                   . '<button type="submit" class="ms-delete-btn">Cancel request</button></form>';
            }
            $h .= '</div></li>';
        }
        $h .= '</ul>';
    }

    if ($canRequest) {
        $h .= '<form method="POST" action="../backend/meeting_action.php" class="ms-add-form">'
           . '<input type="hidden" name="action" value="request">'
           . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
           . $fields()
           . '<h4 class="ms-add-title">Request a meeting</h4>'
           . '<div class="ms-add-row">'
           . '<input type="text" name="title" placeholder="Meeting title *" required maxlength="255">'
           . '<input type="datetime-local" name="proposed_at" required title="Proposed date & time"></div>'
           . '<label class="wl-label">Purpose<textarea name="purpose" rows="2" placeholder="What do you want to discuss? (optional)"></textarea></label>'
           . '<button type="submit" class="ms-btn">Send request</button>'
           . '</form>';
    }

    return $h . '</div>';
}
