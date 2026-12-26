<?php
session_start();

require_once __DIR__ . "/../db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: register.php");
    exit();
}

$full_name = trim($_POST["full_name"] ?? "");
$email = trim($_POST["email"] ?? "");
$roll_num = trim($_POST["roll_number"] ?? "");
$phone = trim($_POST["phone"] ?? "");
$dept_id = $_POST["dept_id"] ?? "";
$batch = trim($_POST["batch"] ?? "");
$semester = trim($_POST["semester"] ?? "");
$password = $_POST["password"] ?? "";
$confirm_password = $_POST["confirm_password"] ?? "";

if (
    $full_name === "" ||
    $email === "" ||
    $roll_num === "" ||
    $dept_id === "" ||
    $batch === "" ||
    $semester === "" ||
    $password === "" ||
    $confirm_password === ""
) {
    exit("Please fill in all required fields.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Please enter a valid email address.");
}

if ($password !== $confirm_password) {
    exit("Passwords do not match.");
}

if (strlen($password) < 8) {
    exit("Password must contain at least 8 characters.");
}

$departments = [
    "1" => "BCA",
    "2" => "BIT",
    "3" => "BSc CSIT"
];

if (!isset($departments[$dept_id])) {
    exit("Invalid department selected.");
}

$department = $departments[$dept_id];

$sql = "SELECT id FROM users WHERE email = ?";
$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    exit("Unable to check email. Please try again.");
}

mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) > 0) {
    mysqli_stmt_close($stmt);
    exit("Email already registered. Please use another email.");
}

mysqli_stmt_close($stmt);

$sql = "SELECT id FROM users WHERE roll_number = ?";
$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    exit("Unable to check roll number. Please try again.");
}

mysqli_stmt_bind_param($stmt, "s", $roll_num);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) > 0) {
    mysqli_stmt_close($stmt);
    exit("Roll number already registered.");
}

mysqli_stmt_close($stmt);

$hashed_password = password_hash($password, PASSWORD_DEFAULT);

$sql = "INSERT INTO users
        (full_name, email, roll_number, phone, department, batch, semester, password, role)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'student')";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    exit("Unable to prepare registration. Please try again.");
}

mysqli_stmt_bind_param(
    $stmt,
    "ssssssss",
    $full_name,
    $email,
    $roll_num,
    $phone,
    $department,
    $batch,
    $semester,
    $hashed_password
);

if (mysqli_stmt_execute($stmt)) {
    mysqli_stmt_close($stmt);
    mysqli_close($conn);

    header("Location: login.php?registered=1");
    exit();
} else {
    $error = mysqli_stmt_error($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($conn);

    exit("Registration failed: " . htmlspecialchars($error));
}
?>
