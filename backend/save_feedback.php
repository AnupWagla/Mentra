<?php

require_once __DIR__ . '/../supervisor/supervisor_check.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notifications.php';
/** @var mysqli $conn */


if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: ../supervisor/dashboard.php");
    exit();

}


$project_id = intval($_POST['project_id']);
$feedback = trim($_POST['feedback']);
$status = $_POST['status'];

$supervisor_id = $_SESSION['user_id'];


$allowed_status = [
    "Under Review",
    "Revision Required",
    "Approved",
    "Rejected"
];


if (!in_array($status, $allowed_status)) {

    die("Invalid status.");

}


if (empty($feedback)) {

    die("Feedback cannot be empty.");

}


/*
    Insert feedback
*/

$sql = "INSERT INTO feedback
        (project_id, supervisor_id, feedback, status)
        VALUES (?, ?, ?, ?)";


$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "iiss",
    $project_id,
    $supervisor_id,
    $feedback,
    $status
);


if (!mysqli_stmt_execute($stmt)) {

    die(
        "Could not save feedback: " .
        mysqli_stmt_error($stmt)
    );

}

mysqli_stmt_close($stmt);


/*
    Update project status
*/

$update_sql = "UPDATE projects
               SET status = ?
               WHERE id = ?";


$update_stmt = mysqli_prepare(
    $conn,
    $update_sql
);

mysqli_stmt_bind_param(
    $update_stmt,
    "si",
    $status,
    $project_id
);

mysqli_stmt_execute($update_stmt);

mysqli_stmt_close($update_stmt);

// Notify the student about the new feedback (Phase 3)
$ns = mysqli_prepare($conn, "SELECT title, student_id FROM projects WHERE id = ?");
if ($ns) {
    mysqli_stmt_bind_param($ns, "i", $project_id);
    mysqli_stmt_execute($ns);
    $proj = mysqli_fetch_assoc(mysqli_stmt_get_result($ns));
    mysqli_stmt_close($ns);
    if ($proj) {
        notify_user($conn, (int)$proj['student_id'], $project_id,
            "💬 New feedback on “{$proj['title']}”: {$status}", 'feedback');
    }
}


header(
    "Location: ../supervisor/view_project.php?id=" .
    $project_id
);

exit();

?>