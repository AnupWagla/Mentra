<?php
// ============================================================
// Milestones UI: progress bar, progress-over-time line chart,
// deadline badge, and the full milestones card for detail pages.
// Requires milestones.php. Classes (.ms-*) are styled in
// student.css / supervisor.css / admin.css + projects/view inline.
// ============================================================
require_once __DIR__ . '/milestones.php';

/** Flash message from milestone_action.php redirect (?ms_status=&ms_msg=). */
function mentra_milestone_flash()
{
    if (empty($_GET['ms_msg'])) {
        return '';
    }
    $ok = ($_GET['ms_status'] ?? '') === 'ok';
    $cls = $ok ? 'gh-alert gh-alert-ok' : 'gh-alert gh-alert-err';
    return '<div class="' . $cls . '">' . htmlspecialchars($_GET['ms_msg']) . '</div>';
}

function mentra_progress_bar($percent, $class = '')
{
    $percent = max(0, min(100, (int)$percent));
    $color = $percent >= 100 ? 'var(--st-ok)' : ($percent >= 50 ? 'var(--accent)' : 'var(--st-pending)');
    return '<div class="ms-bar ' . htmlspecialchars($class) . '" role="progressbar" aria-valuenow="' . $percent . '" aria-valuemin="0" aria-valuemax="100">'
         . '<div class="ms-bar-fill" style="width:' . $percent . '%;background:' . $color . ';"></div></div>';
}

function mentra_deadline_badge(array $project, $percent)
{
    $st = milestone_deadline_status($project, $percent);
    $tones = [
        'done'     => ['var(--st-ok)', 'var(--ok-a35)', 'var(--st-ok-bg)'],
        'overdue'  => ['var(--st-danger)', 'var(--danger-a35)', 'var(--st-danger-bg)'],
        'due_soon' => ['var(--st-pending)', 'var(--pending-a35)', 'var(--st-pending-bg)'],
        'upcoming' => ['var(--st-progress)', 'var(--st-progress-a35)', 'var(--st-progress-bg)'],
        'none'     => ['var(--st-neutral)', 'var(--border)', 'var(--st-neutral-bg)'],
    ];
    $tone = $tones[$st['state']] ?? $tones['none'];
    $icon = ['done' => '✓', 'overdue' => '<i class="ti ti-alert-triangle"></i>', 'due_soon' => '<i class="ti ti-clock"></i>', 'upcoming' => '<i class="ti ti-calendar"></i>', 'none' => '<i class="ti ti-calendar"></i>'][$st['state']] ?? '';
    return '<span class="ms-badge" style="color:' . $tone[0] . ';border-color:' . $tone[1] . ';background:' . $tone[2] . ';">'
         . $icon . ' ' . htmlspecialchars($st['label']) . '</span>';
}

/**
 * Progress-over-time line (inline SVG): cumulative % of milestones done.
 * $series: ['Y-m-d' => float pct] zero/base-filled ascending.
 * $completions: ['Y-m-d' => count] days milestones were completed.
 */
function mentra_render_progress_chart(array $series, array $completions = [], $mini = false)
{
    if (empty($series)) {
        return '';
    }
    $dates = array_keys($series);
    $n = count($dates);

    $W = 720; $H = $mini ? 90 : 190;
    $padL = 40; $padR = 10; $padT = 12; $padB = $mini ? 10 : 26;
    $plotW = $W - $padL - $padR;
    $plotH = $H - $padT - $padB;

    $x = fn($i) => $padL + ($n > 1 ? ($i / ($n - 1)) * $plotW : $plotW / 2);
    $y = fn($v) => $padT + $plotH - (max(0, min(100, $v)) / 100) * $plotH;

    $points = '';
    foreach ($dates as $i => $d) {
        $points .= round($x($i), 1) . ',' . round($y($series[$d]), 1) . ' ';
    }
    $points = trim($points);
    $lastPct = (float)end($series);
    $color = $lastPct >= 100 ? 'var(--st-ok)' : 'var(--accent)';

    $svg = '<svg class="ms-chart-svg" viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" preserveAspectRatio="none"'
         . ' role="img" aria-label="Milestone progress over the last ' . $n . ' days">';
    foreach ([0, 50, 100] as $gv) {
        $gy = $y($gv);
        $svg .= '<line x1="' . $padL . '" y1="' . round($gy, 1) . '" x2="' . ($W - $padR) . '" y2="' . round($gy, 1) . '" style="stroke:var(--acc-a12)" stroke-width="1"/>';
        if (!$mini) {
            $svg .= '<text x="' . ($padL - 6) . '" y="' . round($gy + 4, 1) . '" style="fill:var(--text-faint)" font-size="11" text-anchor="end">' . $gv . '%</text>';
        }
    }
    $svg .= '<polygon points="' . $padL . ',' . round($y(0), 1) . ' ' . $points . ' ' . round($x($n - 1), 1) . ',' . round($y(0), 1) . '" style="fill:' . $color . '" opacity="0.10"/>';
    $svg .= '<polyline points="' . $points . '" fill="none" style="stroke:' . $color . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
    foreach ($dates as $i => $d) {
        if (!empty($completions[$d])) {
            $label = date('d M Y', strtotime($d)) . ' · ' . (int)$completions[$d]
                   . ' milestone(s) done · ' . rtrim(rtrim(number_format($series[$d], 1), '0'), '.') . '% complete';
            $svg .= '<circle cx="' . round($x($i), 1) . '" cy="' . round($y($series[$d]), 1) . '" r="3.4" style="fill:var(--st-pending);stroke:var(--surface)" stroke-width="1.2">'
                  . ($mini ? '' : '<title>' . htmlspecialchars($label) . '</title>') . '</circle>';
        }
    }
    if (!$mini) {
        $labelAt = fn($i, $anchor) => '<text x="' . round($x($i), 1) . '" y="' . ($H - 6) . '" style="fill:var(--text-faint)" font-size="11" text-anchor="' . $anchor . '">'
            . date('d M', strtotime($dates[$i])) . '</text>';
        $svg .= $labelAt(0, 'start');
        if ($n > 2) {
            $svg .= $labelAt((int)floor($n / 2), 'middle') . $labelAt($n - 1, 'end');
        }
    }
    $svg .= '</svg>';

    $legend = $mini ? '' :
        '<div class="gh-chart-legend"><span style="color:' . $color . '">— % milestones done</span>'
        . '<span style="color:var(--st-pending)">● milestone completed</span></div>';

    return '<div class="ms-chart' . ($mini ? ' ms-chart-mini' : '') . '">' . $svg . $legend . '</div>';
}

/** Compact block for dashboard cards: bar + % + done/total + deadline badge. */
function mentra_render_milestone_mini($conn, array $project)
{
    $prog = milestones_progress($conn, (int)$project['id']);
    $h = '<div class="ms-mini">'
       . '<div class="ms-mini-top"><span class="ms-mini-title"><i class="ti ti-target"></i> Milestones</span>'
       . '<span class="ms-mini-label">' . (int)$prog['done'] . '/' . (int)$prog['total'] . ' done · <strong>' . (int)$prog['percent'] . '%</strong></span></div>'
       . mentra_progress_bar($prog['percent'])
       . '<div class="ms-mini-meta">' . mentra_deadline_badge($project, $prog['percent']) . '</div>'
       . '</div>';
    return $h;
}

function mentra_milestone_action_fields($return_to, $student_id = 0, $range = 30)
{
    return '<input type="hidden" name="return_to" value="' . htmlspecialchars($return_to) . '">'
         . '<input type="hidden" name="range" value="' . (int)$range . '">'
         . ($student_id ? '<input type="hidden" name="student_id" value="' . (int)$student_id . '">' : '');
}

/**
 * Full milestones card for project detail pages (progress line, bar,
 * checklist with toggle/delete, add form, deadline editor).
 * $opts: range, range_url, return_to, student_id, can_manage, can_delete
 */
function mentra_render_milestones_card($conn, array $project, array $opts = [])
{
    $range    = in_array((int)($opts['range'] ?? 30), [30, 90], true) ? (int)$opts['range'] : 30;
    $returnTo = $opts['return_to'] ?? 'project_view';
    $canManage = $opts['can_manage'] ?? false;
    $canDelete = $opts['can_delete'] ?? false;
    $canDeadline = $opts['can_deadline'] ?? false; // supervisor/admin only
    $studentId = (int)($opts['student_id'] ?? 0);

    $prog = milestones_progress($conn, (int)$project['id']);
    $seriesData = milestones_progress_series($conn, (int)$project['id'], $range);
    $list = milestones_list($conn, (int)$project['id']);
    $ready = milestones_tables_ready($conn);

    $h = '<div class="ms-card">'
       . '<div class="gh-head"><h3 class="gh-title"><i class="ti ti-target"></i> Milestones &amp; Progress — last ' . $range . ' days</h3>'
       . mentra_deadline_badge($project, $prog['percent']) . '</div>';

    if (!$ready) {
        $h .= '<p class="gh-empty"><i class="ti ti-alert-triangle"></i> Milestones are not set up yet. Run <code>database/migration_milestones.sql</code> in phpMyAdmin.</p></div>';
        return $h;
    }

    $h .= '<div class="ms-progress-line"><span><strong>' . (int)$prog['percent'] . '%</strong> complete</span>'
       . '<span class="ms-progress-sub">' . (int)$prog['done'] . ' of ' . (int)$prog['total'] . ' milestones done</span></div>'
       . mentra_progress_bar($prog['percent'], 'ms-bar-lg')
       . mentra_render_progress_chart($seriesData['series'], $seriesData['completions']);

    // Deadline editor (supervisor/admin only; students see it read-only)
    if ($canDeadline) {
        $h .= '<form method="POST" action="../backend/milestone_action.php" class="ms-deadline-form">'
           . '<input type="hidden" name="action" value="deadline">'
           . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
           . mentra_milestone_action_fields($returnTo, $studentId, $range)
           . '<label for="ms-deadline-' . (int)$project['id'] . '">Project deadline:</label>'
           . '<input type="date" id="ms-deadline-' . (int)$project['id'] . '" name="deadline" value="' . htmlspecialchars($project['deadline'] ?? '') . '">'
           . '<button type="submit" class="ms-btn">Save deadline</button>'
           . '<span class="ms-hint">Leave empty to clear.</span></form>';
    } else {
        $h .= '<p class="ms-deadline-line"><i class="ti ti-calendar"></i> Deadline: <strong>' . (!empty($project['deadline']) ? date('d M Y', strtotime($project['deadline'])) : 'not set by your supervisor yet') . '</strong> <span class="ms-hint">(set by your supervisor/admin)</span></p>';
    }

    // Checklist
    if (empty($list)) {
        $h .= '<p class="gh-empty">' . ($canManage
            ? 'No milestones yet — add your first one below (e.g. “Proposal”, “Database design”, “Frontend”, “Testing”, “Report”).'
            : 'No milestones have been added for this project yet.') . '</p>';
    } else {
        $h .= '<ul class="ms-list">';
        foreach ($list as $m) {
            $done = (int)$m['is_done'] === 1;
            $dueState = milestone_due_state($m);
            $dueColors = ['done' => 'var(--st-ok)', 'overdue' => 'var(--st-danger)', 'due_soon' => 'var(--st-pending)', 'upcoming' => 'var(--st-progress)', 'none' => 'var(--text-faint)'];
            $h .= '<li class="ms-item' . ($done ? ' ms-item-done' : '') . '">'
               . '<div class="ms-item-main"><span class="ms-item-title">' . ($done ? '✓ ' : '') . htmlspecialchars($m['title']) . '</span>';
            if ($dueState === 'done' && !empty($m['completed_at'])) {
                $h .= '<span class="ms-due" style="color:var(--st-ok);">done ' . date('d M Y', strtotime($m['completed_at'])) . '</span>';
            } elseif (!empty($m['due_date'])) {
                $h .= '<span class="ms-due" style="color:' . $dueColors[$dueState] . ';">due ' . date('d M Y', strtotime($m['due_date'])) . '</span>';
            }
            if (!empty($m['description'])) {
                $h .= '<span class="ms-desc">' . htmlspecialchars($m['description']) . '</span>';
            }
            $h .= '</div><div class="ms-item-actions">';
            if ($canManage) {
                $h .= '<form method="POST" action="../backend/milestone_action.php" class="ms-inline-form">'
                   . '<input type="hidden" name="action" value="toggle">'
                   . '<input type="hidden" name="milestone_id" value="' . (int)$m['id'] . '">'
                   . '<input type="hidden" name="is_done" value="' . ($done ? 0 : 1) . '">'
                   . mentra_milestone_action_fields($returnTo, $studentId, $range)
                   . '<button type="submit" class="ms-toggle-btn' . ($done ? ' is-done' : '') . '">' . ($done ? '↩ Reopen' : '✓ Mark done') . '</button></form>';
            }
            if ($canDelete) {
                $h .= '<form method="POST" action="../backend/milestone_action.php" class="ms-inline-form" onsubmit="return confirm(\'Delete this milestone?\');">'
                   . '<input type="hidden" name="action" value="delete">'
                   . '<input type="hidden" name="milestone_id" value="' . (int)$m['id'] . '">'
                   . mentra_milestone_action_fields($returnTo, $studentId, $range)
                   . '<button type="submit" class="ms-delete-btn" title="Delete milestone">🗑</button></form>';
            }
            $h .= '</div></li>';
        }
        $h .= '</ul>';
    }

    // Add form
    if ($canManage) {
        $h .= '<form method="POST" action="../backend/milestone_action.php" class="ms-add-form">'
           . '<input type="hidden" name="action" value="add">'
           . '<input type="hidden" name="project_id" value="' . (int)$project['id'] . '">'
           . mentra_milestone_action_fields($returnTo, $studentId, $range)
           . '<h4 class="ms-add-title">Add milestone</h4>'
           . '<div class="ms-add-row">'
           . '<input type="text" name="title" placeholder="Milestone title *" required maxlength="255">'
           . '<input type="date" name="due_date" title="Due date (optional)">'
           . '<button type="submit" class="ms-btn">+ Add</button></div>'
           . '<input type="text" name="description" placeholder="Short description (optional)" maxlength="1000">'
           . '</form>';
    }

    $rangeBase = $opts['range_url'] ?? ('?id=' . (int)$project['id'] . '&range=');
    $h .= '<div class="gh-actions"><span class="gh-range"><a href="' . htmlspecialchars($rangeBase) . '30" class="' . ($range === 30 ? 'gh-range-active' : '') . '">30d</a>'
       . '<a href="' . htmlspecialchars($rangeBase) . '90" class="' . ($range === 90 ? 'gh-range-active' : '') . '">90d</a></span></div>';

    return $h . '</div>';
}
