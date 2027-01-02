<?php

const GITHUB_SYNC_DAYS         = 90;
const GITHUB_AUTO_SYNC_SECONDS = 3600;
const GITHUB_MAX_PAGES         = 3;

function github_parse_repo($url)
{
    $url = trim((string)$url);
    if ($url === '') {
        return null;
    }

    $path = $url;
    $host = '';
    if (preg_match('#^https?://#i', $url)) {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['path'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'];
    } elseif (preg_match('#^(www\.)?github\.com/#i', $url)) {
        $path = preg_replace('#^(www\.)?github\.com#i', '', $url);
    }

    if ($host !== '' && $host !== 'github.com' && $host !== 'www.github.com') {
        return null;
    }

    $segments = array_values(array_filter(explode('/', trim($path, '/')), fn($s) => $s !== ''));
    if (count($segments) < 2) {
        return null;
    }

    $owner = $segments[0];
    $repo  = preg_replace('/\.git$/i', '', $segments[1]);

    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/', $owner)) {
        return null;
    }
    if (!preg_match('/^[A-Za-z0-9_.-]+$/', $repo) || $repo === '.' || $repo === '..') {
        return null;
    }

    return ['owner' => $owner, 'repo' => $repo];
}

function github_token()
{
    $cfg = $GLOBALS['cfg'] ?? [];
    $token = trim((string)($cfg['github_token'] ?? ''));
    if ($token === '') {
        $token = trim((string)(getenv('MENTRA_GITHUB_TOKEN') ?: getenv('GITHUB_TOKEN') ?: ''));
    }
    return $token;
}

function github_fetch_json($url, &$error = null, &$status = null)
{
    $error  = null;
    $status = 0;
    $body   = false;

    $headers = [
        'User-Agent: Mentra-Student-Tracker/1.0',
        'Accept: application/vnd.github+json',
    ];
    $token = github_token();
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
        }
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => 'GET',
            'timeout'       => 12,
            'ignore_errors' => true,
            'header'        => implode("\r\n", $headers) . "\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        $headers = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers()
            : ($http_response_header ?? []);
        if (!empty($headers[0]) && preg_match('#\s(\d{3})\s#', $headers[0], $m)) {
            $status = (int)$m[1];
        }
    }

    if ($body === false || $body === '') {
        $error = $error ?: 'No response from GitHub.';
        return null;
    }

    $data = json_decode($body, true);
    if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
        $error = 'GitHub returned invalid data.';
        return null;
    }
    return $data;
}

function github_group_commits_by_date(array $commits)
{
    $grouped = [];
    foreach ($commits as $commit) {
        $date = $commit['commit']['author']['date']
             ?? $commit['commit']['committer']['date']
             ?? null;
        if (!$date) {
            continue;
        }
        $ts = strtotime($date);
        if ($ts === false) {
            continue;
        }
        $day = gmdate('Y-m-d', $ts);
        $grouped[$day] = ($grouped[$day] ?? 0) + 1;
    }
    ksort($grouped);
    return $grouped;
}

function github_tables_ready($conn)
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $ready = false;

    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'github_activity'");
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
           AND COLUMN_NAME = 'github_last_sync'");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $ready = $row && (int)$row[0] > 0;
    }
    return $ready;
}

function github_needs_sync(array $project)
{
    if (empty($project['git_link']) || github_parse_repo($project['git_link']) === null) {
        return false;
    }
    if (empty($project['github_last_sync'])) {
        return true;
    }
    return (time() - strtotime($project['github_last_sync'])) > GITHUB_AUTO_SYNC_SECONDS;
}

function github_sync_project($conn, array $project, $fetcher = null)
{
    $fetcher = $fetcher ?: 'github_fetch_json';
    $project_id = (int)($project['id'] ?? 0);

    $repo = github_parse_repo($project['git_link'] ?? '');
    if ($repo === null) {
        return ['ok' => false, 'message' => 'This is not a valid GitHub repository link (expected https://github.com/owner/repo).'];
    }
    if (!github_tables_ready($conn)) {
        return ['ok' => false, 'message' => 'GitHub tracking is not set up yet. Run database/migration_github_level1.sql in phpMyAdmin.'];
    }

    $base  = 'https://api.github.com/repos/' . urlencode($repo['owner']) . '/' . urlencode($repo['repo']);
    $since = gmdate('c', time() - GITHUB_SYNC_DAYS * 86400);

    $commits = [];
    for ($page = 1; $page <= GITHUB_MAX_PAGES; $page++) {
        $url = $base . '/commits?per_page=100&page=' . $page . '&since=' . urlencode($since);
        $err = null; $status = 0;
        $data = $fetcher($url, $err, $status);

        if (!is_array($data) || isset($data['message'])) {
            if ($status === 404) {
                return ['ok' => false, 'message' => 'GitHub repo not found — the link may be wrong or the repo is private (only public repos can be tracked).'];
            }
            if ($status === 403 || $status === 429) {
                $hint = github_token() === ''
                    ? ' Add a GitHub token as "github_token" in config.local.php to avoid the shared-IP limit.'
                    : '';
                return ['ok' => false, 'message' => 'GitHub rate limit reached. Please try again in a while.' . $hint];
            }
            return ['ok' => false, 'message' => 'Could not reach GitHub' . ($err ? " ($err)" : '') . '. Check your internet connection and try again.'];
        }

        $commits = array_merge($commits, $data);
        if (count($data) < 100) {
            break;
        }
    }

    $contributors = null;
    $err = null; $status = 0;
    $data = $fetcher($base . '/contributors?per_page=100', $err, $status);
    if (is_array($data) && !isset($data['message'])) {
        $contributors = count($data);
    }
    if ($contributors === null) {
        $contributors = $project['github_contributors'] ?? null;
    }

    $byDate    = github_group_commits_by_date($commits);
    $sinceDate = gmdate('Y-m-d', time() - GITHUB_SYNC_DAYS * 86400);
    $cutoff30  = gmdate('Y-m-d', time() - 29 * 86400);
    $commits30 = 0;
    foreach ($byDate as $day => $count) {
        if ($day >= $cutoff30) {
            $commits30 += $count;
        }
    }

    $lastAt = null; $lastMsg = null;
    if (!empty($commits)) {
        $first = $commits[0]['commit'] ?? [];
        $when  = $first['author']['date'] ?? $first['committer']['date'] ?? null;
        if ($when && ($ts = strtotime($when)) !== false) {
            $lastAt = gmdate('Y-m-d H:i:s', $ts);
        }
        $msg = trim(explode("\n", trim($first['message'] ?? ''))[0]);
        $lastMsg = $msg !== '' ? mb_substr($msg, 0, 250) : null;
    }

    mysqli_begin_transaction($conn);
    try {
        $stmt = mysqli_prepare($conn,
            "DELETE FROM github_activity WHERE project_id = ? AND activity_date >= ?");
        mysqli_stmt_bind_param($stmt, 'is', $project_id, $sinceDate);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!empty($byDate)) {
            $stmt = mysqli_prepare($conn,
                "INSERT INTO github_activity (project_id, activity_date, commit_count)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE commit_count = VALUES(commit_count)");
            mysqli_stmt_bind_param($stmt, 'isi', $project_id, $day, $count);
            foreach ($byDate as $day => $count) {
                mysqli_stmt_execute($stmt);
            }
            mysqli_stmt_close($stmt);
        }

        $stmt = mysqli_prepare($conn,
            "UPDATE projects
             SET github_last_sync = NOW(),
                 github_last_commit_at = ?,
                 github_last_commit_message = ?,
                 github_commits_30d = ?,
                 github_contributors = ?
             WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'ssiii', $lastAt, $lastMsg, $commits30, $contributors, $project_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        error_log('GitHub sync failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Sync failed while saving. Please try again.'];
    }

    $activeDays = count($byDate);
    return [
        'ok'      => true,
        'message' => sprintf(
            'GitHub synced: %d commit%s in the last %d days (%d active day%s).',
            count($commits), count($commits) === 1 ? '' : 's',
            GITHUB_SYNC_DAYS,
            $activeDays, $activeDays === 1 ? '' : 's'
        ),
    ];
}

function github_get_activity($conn, $project_id, $days = 30)
{
    $project_id = (int)$project_id;
    $days = max(1, (int)$days);

    $commits = []; $submissions = [];
    $start = new DateTimeImmutable("-" . ($days - 1) . " days");
    $cursor = $start;
    for ($i = 0; $i < $days; $i++) {
        $d = $cursor->format('Y-m-d');
        $commits[$d] = 0;
        $submissions[$d] = 0;
        $cursor = $cursor->modify('+1 day');
    }
    $startDate = array_key_first($commits);

    if (github_tables_ready($conn)) {
        $stmt = mysqli_prepare($conn,
            "SELECT activity_date, commit_count FROM github_activity
             WHERE project_id = ? AND activity_date >= ? ORDER BY activity_date");
        mysqli_stmt_bind_param($stmt, 'is', $project_id, $startDate);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            if (isset($commits[$row['activity_date']])) {
                $commits[$row['activity_date']] = (int)$row['commit_count'];
            }
        }
        mysqli_stmt_close($stmt);
    }

    $stmt = mysqli_prepare($conn,
        "SELECT DATE(submitted_at) AS d, COUNT(*) AS c FROM project_versions
         WHERE project_id = ? AND DATE(submitted_at) >= ?
         GROUP BY DATE(submitted_at)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'is', $project_id, $startDate);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            if (isset($submissions[$row['d']])) {
                $submissions[$row['d']] = (int)$row['c'];
            }
        }
        mysqli_stmt_close($stmt);
    }

    return ['commits' => $commits, 'submissions' => $submissions];
}

function github_compute_stats(array $commitsByDate, array $submissionsByDate = [])
{
    $today = gmdate('Y-m-d');
    $dates = array_keys($commitsByDate);

    $lastActivity = null;
    foreach ($dates as $d) {
        if (($commitsByDate[$d] ?? 0) > 0 || ($submissionsByDate[$d] ?? 0) > 0) {
            $lastActivity = $d;
        }
    }

    $daysSince = null;
    if ($lastActivity !== null) {
        $daysSince = (int)((new DateTimeImmutable($today))->diff(new DateTimeImmutable($lastActivity))->days);
    }

    if ($lastActivity === null) {
        $health = 'none';
    } elseif ($daysSince <= 2) {
        $health = 'active';
    } elseif ($daysSince <= 6) {
        $health = 'slow';
    } else {
        $health = 'flatline';
    }

    $slice = fn($arr, $n) => array_sum(array_slice($arr, -$n));
    $countActive = function ($arr, $n) {
        $c = 0;
        foreach (array_slice($arr, -$n) as $v) {
            if ($v > 0) $c++;
        }
        return $c;
    };

    $streak = 0;
    $keys = array_reverse($dates);
    foreach ($keys as $i => $d) {
        if (($commitsByDate[$d] ?? 0) > 0) {
            $streak++;
        } elseif ($i === 0 && $streak === 0) {
            continue;
        } else {
            break;
        }
    }

    return [
        'health'             => $health,
        'days_since_active'  => $daysSince,
        'last_activity_date' => $lastActivity,
        'commits_7d'         => (int)$slice($commitsByDate, 7),
        'commits_30d'        => (int)$slice($commitsByDate, 30),
        'commits_90d'        => (int)array_sum($commitsByDate),
        'active_days_30d'    => $countActive($commitsByDate, 30),
        'streak_days'        => $streak,
    ];
}
