<?php

require_once "../backend/admin_check.php";
require_once "../db.php";
require_once "../backend/github_sync.php";
require_once "../backend/milestones.php";
/** @var mysqli $conn */

$one = function ($sql) use ($conn) {
    $r = mysqli_query($conn, $sql);
    return $r ? (int)mysqli_fetch_row($r)[0] : 0;
};

/* Core counts */
$students    = $one("SELECT COUNT(*) FROM users WHERE role = 'student'");
$supervisors = $one("SELECT COUNT(*) FROM users WHERE role = 'supervisor'");
$projects    = $one("SELECT COUNT(*) FROM projects");

/* Projects by status */
$status_colors = [
    'Submitted'         => 'var(--st-pending)',
    'Under Review'      => 'var(--st-progress)',
    'Revision Required' => 'var(--st-revision)',
    'Approved'          => 'var(--st-ok)',
    'Rejected'          => 'var(--st-danger)',
];
$by_status = array_fill_keys(array_keys($status_colors), 0);
$res = mysqli_query($conn, "SELECT status, COUNT(*) c FROM projects GROUP BY status");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        if (isset($by_status[$row['status']])) {
            $by_status[$row['status']] = (int)$row['c'];
        }
    }
}
$pending = $by_status['Submitted'];

/* Projects by category (top 6) */
$by_category = [];
$res = mysqli_query($conn,
    "SELECT COALESCE(NULLIF(category, ''), 'Uncategorized') AS cat, COUNT(*) c
     FROM projects GROUP BY cat ORDER BY c DESC LIMIT 6");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $by_category[$row['cat']] = (int)$row['c'];
    }
}
$cat_max = $by_category ? max($by_category) : 1;

/* Submissions in the last 14 days (project_versions per day) */
$daily = [];
$cursor = new DateTimeImmutable('-13 days');
for ($i = 0; $i < 14; $i++) {
    $daily[$cursor->format('Y-m-d')] = 0;
    $cursor = $cursor->modify('+1 day');
}
$res = mysqli_query($conn,
    "SELECT DATE(submitted_at) d, COUNT(*) c FROM project_versions
     WHERE DATE(submitted_at) >= '" . array_key_first($daily) . "'
     GROUP BY DATE(submitted_at)");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        if (isset($daily[$row['d']])) {
            $daily[$row['d']] = (int)$row['c'];
        }
    }
}
$daily_max = max(1, max($daily));

/* Needs attention: stale projects (no GitHub commit / submission for 7+ days) */
$gh_ready = github_tables_ready($conn);
$gh_last = $gh_ready
    ? "(SELECT MAX(activity_date) FROM github_activity ga WHERE ga.project_id = p.id)"
    : "NULL";
$stale = [];
$res = mysqli_query($conn,
    "SELECT p.id, p.title, p.status, u.id AS student_id, u.full_name AS student_name,
            DATEDIFF(CURDATE(), GREATEST(COALESCE($gh_last, p.created_at),
                                          COALESCE((SELECT MAX(submitted_at) FROM project_versions pv WHERE pv.project_id = p.id), p.created_at))) AS days
     FROM projects p JOIN users u ON u.id = p.student_id
     WHERE p.status NOT IN ('Approved', 'Rejected')
     ORDER BY days DESC LIMIT 6");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        if ((int)$row['days'] >= 7) {
            $stale[] = $row;
        }
    }
}

/* Needs attention: overdue deadlines */
$overdue = [];
if (milestones_tables_ready($conn)) {
    $res = mysqli_query($conn,
        "SELECT p.id, p.title, p.deadline, u.id AS student_id, u.full_name AS student_name
         FROM projects p JOIN users u ON u.id = p.student_id
         WHERE p.deadline IS NOT NULL AND p.deadline < CURDATE() AND p.status <> 'Approved'
         ORDER BY p.deadline ASC LIMIT 6");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $overdue[] = $row;
        }
    }
}

/* Needs attention: pending longest (Submitted / Under Review, oldest update first) */
$waiting = [];
$res = mysqli_query($conn,
    "SELECT p.id, p.title, p.status, u.id AS student_id, u.full_name AS student_name,
            DATEDIFF(CURDATE(), p.updated_at) AS days
     FROM projects p JOIN users u ON u.id = p.student_id
     WHERE p.status IN ('Submitted', 'Under Review')
     ORDER BY p.updated_at ASC LIMIT 6");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $waiting[] = $row;
    }
}

/* Recent activity feed (merged from 4 sources) */
$events = [];
$collect = function ($sql, $icon, $make_text) use ($conn, &$events) {
    $r = mysqli_query($conn, $sql);
    if (!$r) return;
    while ($row = mysqli_fetch_assoc($r)) {
        $events[] = [
            'at'         => strtotime($row['event_at']),
            'icon'       => $icon,
            'text'       => $make_text($row),
            'student_id' => (int)$row['student_id'],
        ];
    }
};
$collect("SELECT p.created_at AS event_at, p.title, u.full_name, u.id AS student_id
          FROM projects p JOIN users u ON u.id = p.student_id ORDER BY p.created_at DESC LIMIT 8",
    '<i class="ti ti-folder"></i>', fn($r) => "New project “{$r['title']}” by {$r['full_name']}");
$collect("SELECT pv.submitted_at AS event_at, p.title, u.full_name, u.id AS student_id, pv.version_number
          FROM project_versions pv JOIN projects p ON p.id = pv.project_id JOIN users u ON u.id = p.student_id
          ORDER BY pv.submitted_at DESC LIMIT 8",
    '<i class="ti ti-file-plus"></i>', fn($r) => "{$r['full_name']} submitted v{$r['version_number']} of “{$r['title']}”");
$collect("SELECT f.created_at AS event_at, p.title, f.status, u.full_name, p.student_id AS student_id
          FROM feedback f JOIN projects p ON p.id = f.project_id JOIN users u ON u.id = f.supervisor_id
          ORDER BY f.created_at DESC LIMIT 8",
    '<i class="ti ti-message"></i>', fn($r) => "Feedback on “{$r['title']}” ({$r['status']}) by {$r['full_name']}");
if (milestones_tables_ready($conn)) {
    $collect("SELECT m.completed_at AS event_at, m.title AS milestone_title, p.title, u.full_name, u.id AS student_id
              FROM milestones m JOIN projects p ON p.id = m.project_id JOIN users u ON u.id = p.student_id
              WHERE m.is_done = 1 AND m.completed_at IS NOT NULL
              ORDER BY m.completed_at DESC LIMIT 8",
        '<i class="ti ti-target"></i>', fn($r) => "Milestone “{$r['milestone_title']}” done on “{$r['title']}”");
}
usort($events, fn($a, $b) => $b['at'] <=> $a['at']);
$events = array_slice($events, 0, 8);

/* Donut geometry */
$donut_total = max(1, array_sum($by_status));
$circ = 2 * M_PI * 54;
$donut_offset = 0;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/../includes/theme-head.php'; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Mentra</title>
    <link rel="stylesheet" href="admin.css">
</head>

<body>

<?php include 'sidebar.php'; ?>
<div class="page-wrapper">
<main class="container">

    <div class="dashboard-hero">
        <h1>Admin Dashboard</h1>
        <p class="subtitle">Manage students, supervisors and projects.</p>
    </div>

    <div class="admin-links">
        <a href="students.php">Manage Students</a>
        <a href="supervisors.php">Manage Supervisors</a>
        <a href="projects.php">Manage Projects</a>
    </div>

    <!-- Stats row 1 -->
    <div class="stats">
        <div class="stat-card">
            <h3>Students</h3>
            <strong><?php echo $students; ?></strong>
        </div>
        <div class="stat-card">
            <h3>Supervisors</h3>
            <strong><?php echo $supervisors; ?></strong>
        </div>
        <div class="stat-card">
            <h3>Projects</h3>
            <strong><?php echo $projects; ?></strong>
        </div>
        <div class="stat-card">
            <h3>Pending</h3>
            <strong><?php echo $pending; ?></strong>
        </div>
    </div>

    <!-- Stats row 2: outcomes -->
    <div class="stats">
        <div class="stat-card">
            <h3 style="color:var(--st-progress);">Under Review</h3>
            <strong style="color:var(--st-progress);"><?php echo $by_status['Under Review']; ?></strong>
        </div>
        <div class="stat-card">
            <h3 style="color:var(--st-revision);">Needs Revision</h3>
            <strong style="color:var(--st-revision);"><?php echo $by_status['Revision Required']; ?></strong>
        </div>
        <div class="stat-card">
            <h3 style="color:var(--st-ok);">Approved</h3>
            <strong style="color:var(--st-ok);"><?php echo $by_status['Approved']; ?></strong>
        </div>
        <div class="stat-card">
            <h3 style="color:var(--st-danger);">Rejected</h3>
            <strong style="color:var(--st-danger);"><?php echo $by_status['Rejected']; ?></strong>
        </div>
    </div>

    <!-- Charts -->
    <div class="adm-grid">
        <div class="adm-card">
            <h3>Projects by Status</h3>
            <div class="adm-donut-wrap">
                <svg viewBox="0 0 140 140" width="170" height="170" role="img" aria-label="Projects by status chart">
                    <circle cx="70" cy="70" r="54" fill="none" style="stroke:var(--acc-a12)" stroke-width="22"/>
                    <g transform="rotate(-90 70 70)">
                    <?php foreach ($by_status as $label => $count): if ($count <= 0) continue; ?>
                        <?php $len = ($count / $donut_total) * $circ; ?>
                        <circle cx="70" cy="70" r="54" fill="none" style="stroke:<?php echo $status_colors[$label]; ?>"
                                stroke-width="22" stroke-dasharray="<?php echo round($len, 1) . ' ' . round($circ - $len, 1); ?>"
                                stroke-dashoffset="<?php echo round(-$donut_offset, 1); ?>">
                            <title><?php echo htmlspecialchars($label . ': ' . $count); ?></title>
                        </circle>
                        <?php $donut_offset += $len; ?>
                    <?php endforeach; ?>
                    </g>
                    <text x="70" y="68" style="fill:var(--text)" font-size="24" font-weight="700" text-anchor="middle"><?php echo $projects; ?></text>
                    <text x="70" y="86" style="fill:var(--text-muted)" font-size="11" text-anchor="middle">projects</text>
                </svg>
                <div class="adm-legend">
                    <?php foreach ($by_status as $label => $count): ?>
                    <div class="adm-legend-row">
                        <span class="adm-dot" style="background:<?php echo $status_colors[$label]; ?>;"></span>
                        <span class="adm-legend-label"><?php echo htmlspecialchars($label); ?></span>
                        <strong><?php echo $count; ?></strong>
                        <span class="adm-legend-pct"><?php echo $projects ? round($count / $projects * 100) : 0; ?>%</span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="adm-card">
            <h3>Projects by Category</h3>
            <?php if (empty($by_category)): ?>
                <p class="adm-empty">No projects yet.</p>
            <?php else: ?>
                <?php foreach ($by_category as $cat => $count): ?>
                <div class="adm-bar-row">
                    <span class="adm-bar-label"><?php echo htmlspecialchars($cat); ?></span>
                    <span class="adm-track"><span class="adm-fill" style="width:<?php echo round($count / $cat_max * 100); ?>%;"></span></span>
                    <strong><?php echo $count; ?></strong>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <h3 style="margin-top:26px;">Submissions — Last 14 Days</h3>
            <?php
            $bw = 720 / 14; $bmax_h = 110;
            $svg_bars = '';
            $i = 0;
            foreach ($daily as $day => $count) {
                $h = $count > 0 ? max(4, ($count / $daily_max) * $bmax_h) : 2;
                $x = round($i * $bw + $bw * 0.18, 1);
                $w = round($bw * 0.64, 1);
                $y = round(125 - $h, 1);
                $svg_bars .= '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . round($h, 1)
                    . '" rx="3" style="fill:' . ($count > 0 ? 'var(--accent)' : 'var(--acc-a18)') . '"><title>'
                    . date('d M Y', strtotime($day)) . ': ' . $count . ' submission(s)</title></rect>';
                $i++;
            }
            $dkeys = array_keys($daily);
            ?>
            <svg class="adm-chart" viewBox="0 0 720 150" width="100%" preserveAspectRatio="none" role="img" aria-label="Submissions in the last 14 days">
                <line x1="0" y1="125" x2="720" y2="125" style="stroke:var(--acc-a25)" stroke-width="1"/>
                <?php echo $svg_bars; ?>
                <text x="2" y="144" style="fill:var(--text-faint)" font-size="20"><?php echo date('d M', strtotime($dkeys[0])); ?></text>
                <text x="360" y="144" style="fill:var(--text-faint)" font-size="20" text-anchor="middle"><?php echo date('d M', strtotime($dkeys[7])); ?></text>
                <text x="718" y="144" style="fill:var(--text-faint)" font-size="20" text-anchor="end"><?php echo date('d M', strtotime(end($dkeys))); ?></text>
            </svg>
            <p class="adm-empty">Project submissions &amp; revisions per day (version uploads).</p>
        </div>
    </div>

    <!-- Needs attention -->
    <div class="adm-card" style="margin-bottom:22px;">
        <h3><i class="ti ti-alert-triangle"></i> Needs Attention</h3>
        <div class="adm-grid" style="margin-bottom:0;">
            <div>
                <h4 class="adm-sub"><i class="ti ti-activity"></i> No activity for 7+ days</h4>
                <?php if (empty($stale)): ?>
                    <p class="adm-empty">No stale projects — everybody is active. 🎉</p>
                <?php else: ?>
                <ul class="adm-list">
                    <?php foreach ($stale as $s): ?>
                    <li>
                        <span><a href="student_detail.php?id=<?php echo (int)$s['student_id']; ?>"><?php echo htmlspecialchars($s['title']); ?></a>
                        <small><?php echo htmlspecialchars($s['student_name']); ?> · <?php echo htmlspecialchars($s['status']); ?></small></span>
                        <strong class="adm-warn"><?php echo (int)$s['days']; ?>d no activity</strong>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
            <div>
                <h4 class="adm-sub"><i class="ti ti-clock"></i> Overdue deadlines</h4>
                <?php if (empty($overdue)): ?>
                    <p class="adm-empty">No overdue deadlines.</p>
                <?php else: ?>
                <ul class="adm-list">
                    <?php foreach ($overdue as $o): ?>
                    <li>
                        <span><a href="student_detail.php?id=<?php echo (int)$o['student_id']; ?>"><?php echo htmlspecialchars($o['title']); ?></a>
                        <small><?php echo htmlspecialchars($o['student_name']); ?></small></span>
                        <strong class="adm-warn">due <?php echo date('d M Y', strtotime($o['deadline'])); ?></strong>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <h4 class="adm-sub" style="margin-top:20px;"><i class="ti ti-hourglass"></i> Waiting longest for review</h4>
                <?php if (empty($waiting)): ?>
                    <p class="adm-empty">Nothing waiting for review.</p>
                <?php else: ?>
                <ul class="adm-list">
                    <?php foreach ($waiting as $w): ?>
                    <li>
                        <span><a href="student_detail.php?id=<?php echo (int)$w['student_id']; ?>"><?php echo htmlspecialchars($w['title']); ?></a>
                        <small><?php echo htmlspecialchars($w['student_name']); ?> · <?php echo htmlspecialchars($w['status']); ?></small></span>
                        <strong class="adm-warn"><?php echo (int)$w['days']; ?>d waiting</strong>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent activity -->
    <div class="adm-card">
        <h3><i class="ti ti-clock"></i> Recent Activity</h3>
        <?php if (empty($events)): ?>
            <p class="adm-empty">No activity recorded yet.</p>
        <?php else: ?>
        <ul class="adm-list adm-feed">
            <?php foreach ($events as $e): ?>
            <li>
                <span class="adm-feed-icon"><?php echo $e['icon']; ?></span>
                <span class="adm-feed-text"><a href="student_detail.php?id=<?php echo (int)$e['student_id']; ?>"><?php echo htmlspecialchars($e['text']); ?></a></span>
                <small class="adm-feed-date"><?php echo date('d M, g:i A', $e['at']); ?></small>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

</main>
</div>

</body>
</html>
