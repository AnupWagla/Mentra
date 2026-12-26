<?php

require_once __DIR__ . "/supervisor/supervisor_check.php";
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/backend/notifications.php";
/** @var mysqli $conn */


if (!isset($_GET['id'])) {

    header("Location: supervisor/dashboard.php");
    exit();

}


$project_id    = intval($_GET['id']);
$supervisor_id = $_SESSION['user_id'];


/*
    Get project — only if this supervisor is assigned to it
*/

$sql = "SELECT p.*
        FROM projects p
        JOIN supervisor_assignments sa
            ON sa.project_id = p.id
            AND sa.supervisor_id = ?
        WHERE p.id = ?";


$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "ii",
    $supervisor_id,
    $project_id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);


if (mysqli_num_rows($result) !== 1) {

    die("Access denied or project not found.");

}


$project = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/includes/theme-head.php'; ?>

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Give Feedback - Mentra
    </title>

    <link rel="stylesheet"
          href="supervisor/supervisor.css">

</head>


<body>


<header class="header">
    <a href="supervisor/dashboard.php" class="logo">Mentra</a>
    <div class="header-right">
        <?php include __DIR__ . '/includes/theme-toggle.php'; ?>
        <?php echo mentra_notification_bell($conn, $_SESSION['user_id']); ?>
        <span class="username"><?php echo htmlspecialchars($_SESSION['name']); ?></span>
        <a href="supervisor/dashboard.php" class="nav-link">Dashboard</a>
        <a href="account/logout.php" class="logout-link">Logout</a>
    </div>
</header>


<main class="container">

    <a href="supervisor/view_project.php?id=<?php echo $project_id; ?>" class="back-btn">← Back to Project</a>

    <section class="card">

        <h1>
            Review Project
        </h1>


        <h2>
            <?php
            echo htmlspecialchars(
                $project['title']
            );
            ?>
        </h2>


        <p>
            <?php
            echo nl2br(
                htmlspecialchars(
                    $project['description']
                )
            );
            ?>
        </p>

    </section>


    <section class="card">

        <h2>
            Submit Feedback
        </h2>


        <form
            action="backend/save_feedback.php"
            method="POST"
        >

            <input
                type="hidden"
                name="project_id"
                value="<?php
                    echo $project_id;
                ?>"
            >


            <label for="feedback">
                Feedback
            </label>


            <textarea
                id="feedback"
                name="feedback"
                rows="8"
                placeholder="Write your feedback..."
                required
            ></textarea>


            <label for="status">
                Project Status
            </label>


            <select
                name="status"
                id="status"
                required
            >

                <option value="Under Review">
                    Under Review
                </option>

                <option value="Revision Required">
                    Revision Required
                </option>

                <option value="Approved">
                    Approved
                </option>

                <option value="Rejected">
                    Rejected
                </option>

            </select>


            <button type="submit">
                Submit Feedback
            </button>

        </form>

    </section>

</main>

</body>
</html>