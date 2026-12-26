<?php
// ============================================================
// GitHub Level-1 UI: heartbeat (ECG) chart + stats cards.
// Requires github_sync.php. All output is escaped HTML/SVG.
// Classes (.gh-*) are styled in student.css / supervisor.css /
// admin.css and inline in projects/view_project.php.
// ============================================================
require_once __DIR__ . '/github_sync.php';

function mentra_health_meta($health)
{
    return [
        'active'   => ['label' => 'Active',              'color' => 'var(--st-ok)',      'border' => 'var(--ok-a35)',      'bg' => 'var(--ok-a12)'],
        'slow'     => ['label' => 'Slow',                'color' => 'var(--st-pending)', 'border' => 'var(--pending-a35)', 'bg' => 'var(--pending-a12)'],
        'flatline' => ['label' => 'No work — flatline',  'color' => 'var(--st-danger)',  'border' => 'var(--danger-a35)',  'bg' => 'var(--danger-a12)'],
        'none'     => ['label' => 'No activity yet',     'color' => 'var(--st-neutral)', 'border' => 'var(--border)',      'bg' => 'var(--st-neutral-bg)'],
    ][$health] ?? ['label' => ucfirst((string)$health), 'color' => 'var(--st-neutral)', 'border' => 'var(--border)', 'bg' => 'var(--st-neutral-bg)'];
}

function mentra_health_badge(array $stats)
{
    $meta = mentra_health_meta($stats['health'] ?? 'none');
    $days = $stats['days_since_active'] ?? null;
    if ($days === null) {
        $text = '● ' . $meta['label'];
    } elseif ($days === 0) {
        $text = '● Active today';
    } elseif ($days === 1) {
        $text = '● Active yesterday';
    } else {
        $text = '● ' . $meta['label'] . " · {$days}d ago";
    }
    return '<span class="gh-health" style="color:' . $meta['color'] . ';border-color:' . $meta['border'] . ';background:' . $meta['bg'] . ';">'
         . htmlspecialchars($text) . '</span>';
}

/**
 * Heartbeat/ECG line chart (inline SVG, no JS dependency).
 * $commitsByDate / $subsByDate: zero-filled ['Y-m-d' => int] series.
 * Options: 'mini' => bool, 'health' => string
 */
function mentra_render_activity_chart(array $commitsByDate, array $subsByDate = [], $health = 'active', $mini = false)
{
    if (empty($commitsByDate)) {
        return '';
    }

    $meta  = mentra_health_meta($health);
    $color = $meta['color'];
    $dates = array_keys($commitsByDate);
    $n     = count($dates);

    $W = 720; $H = $mini ? 90 : 210;
    $padL = 32; $padR = 10; $padT = 12; $padB = $mini ? 10 : 26;
    $plotW = $W - $padL - $padR;
    $plotH = $H - $padT - $padB;

    $ymax = max(1, max($commitsByDate));
    $x = fn($i) => $padL + ($n > 1 ? ($i / ($n - 1)) * $plotW : $plotW / 2);
    $y = fn($v) => $padT + $plotH - ($v / $ymax) * $plotH;

    $points = '';
    foreach ($dates as $i => $d) {
        $points .= round($x($i), 1) . ',' . round($y($commitsByDate[$d]), 1) . ' ';
    }
    $points = trim($points);

    $svg = '<svg class="gh-chart-svg" viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" preserveAspectRatio="none"'
         . ' role="img" aria-label="Daily GitHub activity for the last ' . $n . ' days">';
    // Gridlines (0 / half / max) + y labels
    foreach ([0, 0.5, 1] as $frac) {
        $gy = $y($ymax * $frac);
        $svg .= '<line x1="' . $padL . '" y1="' . round($gy, 1) . '" x2="' . ($W - $padR) . '" y2="' . round($gy, 1) . '" style="stroke:var(--acc-a12)" stroke-width="1"/>';
        if (!$mini) {
            $gval = $ymax * $frac;
            $glabel = ($gval == floor($gval)) ? (string)(int)$gval : number_format($gval, 1);
            $svg .= '<text x="' . ($padL - 6) . '" y="' . round($gy + 4, 1) . '" style="fill:var(--text-faint)" font-size="11" text-anchor="end">'
                  . $glabel . '</text>';
        }
    }
    // Area fill + heartbeat line
    $svg .= '<polygon points="' . $padL . ',' . round($y(0), 1) . ' ' . $points . ' ' . round($x($n - 1), 1) . ',' . round($y(0), 1) . '" style="fill:' . $color . '" opacity="0.10"/>';
    $svg .= '<polyline points="' . $points . '" fill="none" style="stroke:' . $color . '" stroke-width="' . ($mini ? 2 : 2.5) . '" stroke-linejoin="round" stroke-linecap="round"/>';
    // Points (with hover title in full chart) + orange Mentra-submission markers
    foreach ($dates as $i => $d) {
        $label = date('d M Y', strtotime($d)) . ' · ' . (int)$commitsByDate[$d] . ' commit(s)'
               . (($subsByDate[$d] ?? 0) > 0 ? ' · ' . (int)$subsByDate[$d] . ' submission(s)' : '');
        $svg .= '<circle cx="' . round($x($i), 1) . '" cy="' . round($y($commitsByDate[$d]), 1) . '" r="' . ($mini ? 1.6 : 2.6) . '" style="fill:var(--surface);stroke:' . $color . '" stroke-width="1.5">'
              . ($mini ? '' : '<title>' . htmlspecialchars($label) . '</title>') . '</circle>';
        if (($subsByDate[$d] ?? 0) > 0) {
            $svg .= '<circle cx="' . round($x($i), 1) . '" cy="' . round($y(min(1, $ymax)), 1) . '" r="3.2" style="fill:var(--st-pending)">'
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
        '<div class="gh-chart-legend"><span style="color:' . $color . '">— GitHub commits / day</span>'
        . '<span style="color:var(--st-pending)">● Mentra submission</span>'
        . '<span>Hover a point for the date</span></div>';

    return '<div class="gh-chart' . ($mini ? ' gh-chart-mini' : '') . '">' . $svg . $legend . '</div>';
}

/** "Sync GitHub" POST form (shared by all roles; endpoint checks permission). */
function mentra_github_sync_form($project_id, $return_to, $student_id_for_redirect = 0, $range = 30)
{
    return '<form method="POST" action="../backend/sync_github.php" class="gh-sync-form">'
         . '<input type="hidden" name="project_id" value="' . (int)$project_id . '">'
         . '<input type="hidden" name="range" value="' . (int)$range . '">'
         . '<input type="hidden" name="return_to" value="' . htmlspecialchars($return_to) . '">'
         . ($student_id_for_redirect ? '<input type="hidden" name="student_id" value="' . (int)$student_id_for_redirect . '">' : '')
         . '<button type="submit" class="gh-sync-btn">⟳ Sync GitHub</button></form>';
}

/** Flash message from sync_github.php redirect (?gh_status=&gh_msg=). */
function mentra_github_flash()
{
    if (empty($_GET['gh_msg'])) {
        return '';
    }
    $ok = ($_GET['gh_status'] ?? '') === 'ok';
    $cls = $ok ? 'gh-alert gh-alert-ok' : 'gh-alert gh-alert-err';
    return '<div class="' . $cls . '">' . htmlspecialchars($_GET['gh_msg']) . '</div>';
}

/**
 * Full GitHub section for a project detail page.
 * $opts: 'range' => 30|90, 'return_to' => string, 'can_sync' => bool,
 *        'student_id' => int (admin redirect), 'auto_sync' => bool
 * The caller must select p.* (including github_* columns when migrated).
 */
function mentra_render_github_card($conn, array $project, array $opts = [])
{
    $range    = in_array((int)($opts['range'] ?? 30), [30, 90], true) ? (int)$opts['range'] : 30;
    $returnTo = $opts['return_to'] ?? 'project_view';
    $canSync  = $opts['can_sync'] ?? true;

    if (empty($project['git_link'])) {
        return '<div class="gh-card"><h3 class="gh-title">GitHub Activity</h3>'
             . '<p class="gh-empty">No GitHub repository linked to this project yet.</p></div>';
    }

    $repo = github_parse_repo($project['git_link']);
    if ($repo === null) {
        return '<div class="gh-card"><h3 class="gh-title">GitHub Activity</h3>'
             . '<p class="gh-empty">⚠ Linked URL is not a GitHub repo: '
             . '<a href="' . htmlspecialchars($project['git_link']) . '" target="_blank" rel="noopener">'
             . htmlspecialchars($project['git_link']) . '</a></p></div>';
    }

    if (!empty($opts['auto_sync']) && github_tables_ready($conn) && github_needs_sync($project)) {
        github_sync_project($conn, $project);
        // Refresh cached stats after auto-sync
        $stmt = mysqli_prepare($conn, "SELECT * FROM projects WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $project['id']);
        mysqli_stmt_execute($stmt);
        $fresh = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($fresh) {
            $project = $fresh;
        }
    }

    $activity = github_get_activity($conn, $project['id'], GITHUB_SYNC_DAYS);
    $stats    = github_compute_stats($activity['commits'], $activity['submissions']);
    $chartCommits = array_slice($activity['commits'], -$range);
    $chartSubs    = array_slice($activity['submissions'], -$range);
    $synced = !empty($project['github_last_sync']);

    $h = '<div class="gh-card">'
       . '<div class="gh-head"><h3 class="gh-title"><i class="ti ti-brand-github"></i> GitHub Activity — last ' . $range . ' days</h3>'
       . mentra_health_badge($stats) . '</div>'
       . '<p class="gh-repo"><a href="' . htmlspecialchars($project['git_link']) . '" target="_blank" rel="noopener">'
       . '<i class="ti ti-link"></i> github.com/' . htmlspecialchars($repo['owner'] . '/' . $repo['repo']) . '</a></p>';

    if (!github_tables_ready($conn)) {
        $h .= '<p class="gh-empty">⚠ GitHub tracking is not set up yet. Run <code>database/migration_github_level1.sql</code> in phpMyAdmin, then sync.</p>';
    } elseif (!$synced) {
        $h .= '<p class="gh-empty">Not synced yet — ' . ($canSync ? 'click <strong>Sync GitHub</strong> to load commit activity.' : 'the student has not synced GitHub yet.') . '</p>';
    }

    $h .= mentra_render_activity_chart($chartCommits, $chartSubs, $stats['health']);

    if ($stats['health'] === 'flatline') {
        $h .= '<p class="gh-flatline">⚠ Flatline: no commits or submissions for '
            . (int)$stats['days_since_active'] . ' days. ' . ($canSync ? 'Sync GitHub to double-check.' : '') . '</p>';
    }

    $h .= '<div class="gh-stats">'
       . '<div class="gh-stat"><span class="gh-num">' . (int)$stats['commits_7d'] . '</span><span class="gh-label">Commits · 7d</span></div>'
       . '<div class="gh-stat"><span class="gh-num">' . (int)$stats['commits_30d'] . '</span><span class="gh-label">Commits · 30d</span></div>'
       . '<div class="gh-stat"><span class="gh-num">' . (int)$stats['active_days_30d'] . '</span><span class="gh-label">Active days · 30d</span></div>'
       . '<div class="gh-stat"><span class="gh-num">' . (int)$stats['streak_days'] . '</span><span class="gh-label">Day streak</span></div>'
       . '<div class="gh-stat"><span class="gh-num">' . (isset($project['github_contributors']) && $project['github_contributors'] !== null ? (int)$project['github_contributors'] : '—') . '</span><span class="gh-label">Contributors</span></div>'
       . '</div>';

    $h .= '<div class="gh-meta">'
       . '<span><strong>Last commit:</strong> ' . (!empty($project['github_last_commit_at'])
            ? htmlspecialchars($project['github_last_commit_message'] ?: '—') . ' · ' . date('d M Y, g:i A', strtotime($project['github_last_commit_at']))
            : '—') . '</span>'
       . '<span><strong>Last synced:</strong> ' . (!empty($project['github_last_sync'])
            ? date('d M Y, g:i A', strtotime($project['github_last_sync'])) : 'never') . '</span>'
       . '</div>';

    $rangeBase = $opts['range_url'] ?? ('?id=' . (int)$project['id'] . '&range=');
    $h .= '<div class="gh-actions">';
    if ($canSync) {
        $h .= mentra_github_sync_form($project['id'], $returnTo, (int)($opts['student_id'] ?? 0), $range);
    }
    $h .= '<span class="gh-range"><a href="' . htmlspecialchars($rangeBase) . '30" class="' . ($range === 30 ? 'gh-range-active' : '') . '">30d</a>'
       . '<a href="' . htmlspecialchars($rangeBase) . '90" class="' . ($range === 90 ? 'gh-range-active' : '') . '">90d</a></span>'
       . '</div>';

    return $h . '</div>';
}

/**
 * Compact GitHub block for dashboard cards: mini heartbeat + health + sync.
 * $opts: 'return_to' => string, 'can_sync' => bool, 'auto_sync' => bool
 */
function mentra_render_github_mini($conn, array $project, array $opts = [])
{
    if (empty($project['git_link'])) {
        return '';
    }
    $canSync = $opts['can_sync'] ?? true;

    if (!empty($opts['auto_sync']) && github_tables_ready($conn) && github_needs_sync($project)) {
        github_sync_project($conn, $project);
        $stmt = mysqli_prepare($conn, "SELECT github_last_sync, github_last_commit_at, github_last_commit_message, github_commits_30d, github_contributors FROM projects WHERE id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $project['id']);
            mysqli_stmt_execute($stmt);
            $fresh = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if ($fresh) {
                $project = array_merge($project, $fresh);
            }
        }
    }

    $activity = github_get_activity($conn, $project['id'], GITHUB_SYNC_DAYS);
    $stats    = github_compute_stats($activity['commits'], $activity['submissions']);

    $h = '<div class="gh-mini">'
       . '<div class="gh-mini-top"><span class="gh-mini-title"><i class="ti ti-brand-github"></i> GitHub heartbeat</span>' . mentra_health_badge($stats) . '</div>'
       . (github_tables_ready($conn) ? '' : '<p class="gh-empty" style="margin-bottom:6px;">⚠ Run <code>database/migration_github_level1.sql</code> to enable GitHub tracking.</p>')
       . mentra_render_activity_chart(array_slice($activity['commits'], -30), array_slice($activity['submissions'], -30), $stats['health'], true)
       . '<div class="gh-mini-meta">'
       . '<span>' . (int)$stats['commits_7d'] . ' commits · 7d</span>'
       . '<span>🔥 ' . (int)$stats['streak_days'] . 'd streak</span>'
       . '<span>Last: ' . (!empty($project['github_last_commit_at']) ? date('d M', strtotime($project['github_last_commit_at'])) : '—') . '</span>';

    if ($canSync) {
        $h .= mentra_github_sync_form($project['id'], $opts['return_to'] ?? 'student_dashboard');
    }
    $h .= '</div></div>';
    return $h;
}
