<?php
// ============================================================
// Submit a revised version of a project (student only).
// Allowed when the project status is 'Revision Required' OR
// 'Rejected' — the student edits title/category/description,
// GitHub link and may upload a new file, then resubmits.
// Saves a new project_versions row and sets status back to
// 'Under Review' so the supervisor reviews it again.
// ============================================================

require_once __DIR__ . "/../account/auth_check.php";
require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../backend/notifications.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: view_project.php");
    exit();
}

if ($_SESSION["role"] !== "student") {
    die("Access denied.");
}

$student_id  = $_SESSION["user_id"];
$project_id  = intval($_POST["project_id"] ?? 0);
$title       = trim($_POST["title"] ?? "");
$category    = trim($_POST["category"] ?? "");
$description = trim($_POST["description"] ?? "");
$git_link    = trim($_POST["git_link"] ?? "");

$allowed_categories = [
    'Web Development', 'Mobile Application', 'Desktop Application',
    'AI / Machine Learning', 'Cybersecurity', 'Database System',
    'Networking', 'Other',
];

if ($project_id <= 0 || $title === "" || $description === "") {
    die("Please fill in the project title and description.");
}
if (!in_array($category, $allowed_categories, true)) {
    die("Please select a valid project category.");
}
if ($git_link !== "" && !filter_var($git_link, FILTER_VALIDATE_URL)) {
    die("Please enter a valid URL for the repository link, or leave it empty.");
}
$git_value = $git_link !== "" ? $git_link : null;

// Check that this project belongs to the logged-in student
$sql = "SELECT id, status, title
        FROM projects
        WHERE id = ? AND student_id = ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ii", $project_id, $student_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$project = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$project) {
    die("Project not found or access denied.");
}

if (!in_array($project["status"], ['Revision Required', 'Rejected'], true)) {
    die("This project does not currently require a revision. Only projects marked 'Revision Required' or 'Rejected' can be revised and resubmitted.");
}

// Optional replacement file (same rules as initial submission)
$file_name = null;
if (isset($_FILES['project_file']) && $_FILES['project_file']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['project_file']['error'] !== UPLOAD_ERR_OK) {
        die("File upload failed. Please try again without a file, or with a smaller file.");
    }
    $upload_dir  = __DIR__ . "/../uploads/projects/";
    $original    = basename($_FILES['project_file']['name']);
    $ext         = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed_ext = ['pdf', 'doc', 'docx', 'zip', 'rar', 'txt', 'ppt', 'pptx'];

    if (!in_array($ext, $allowed_ext)) {
        die("Invalid file type. Allowed: PDF, DOC, DOCX, ZIP, RAR, TXT, PPT, PPTX.");
    }
    if ($_FILES['project_file']['size'] > 10 * 1024 * 1024) {
        die("File is too large. Maximum size is 10 MB.");
    }
    $file_name = time() . "_" . $student_id . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '_', $original);
    if (!move_uploaded_file($_FILES['project_file']['tmp_name'], $upload_dir . $file_name)) {
        die("File upload failed. Please try again.");
    }
}

// Find the next version number
$sql = "SELECT COALESCE(MAX(version_number), 0) + 1 AS next_version
        FROM project_versions
        WHERE project_id = ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $project_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($result);
$version_number = (int) $row["next_version"];

mysqli_stmt_close($stmt);

// Save the revised proposal as a new version and resubmit for review
mysqli_begin_transaction($conn);

try {
    $sql = "INSERT INTO project_versions
            (project_id, version_number, description, file_name, git_link, status)
            VALUES (?, ?, ?, ?, ?, 'Under Review')";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "iisss",
        $project_id,
        $version_number,
        $description,
        $file_name,
        $git_value
    );
    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception("Version insert failed: " . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);

    $sql = "UPDATE projects
            SET title = ?, category = ?, description = ?, git_link = ?, status = 'Under Review'
            WHERE id = ? AND student_id = ?";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "ssssii",
        $title,
        $category,
        $description,
        $git_value,
        $project_id,
        $student_id
    );
    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception("Project update failed: " . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);

    mysqli_commit($conn);

    // Notify assigned supervisor(s) that a revision is ready (Phase 3)
    notify_supervisors_of_project($conn, $project_id,
        "📝 Revision submitted for “{$title}” — please review.", 'revision');

    header("Location: view_project.php?id=" . $project_id);
    exit();

} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log($e->getMessage());
    die("Unable to submit revision. Please try again.");
}
?>
