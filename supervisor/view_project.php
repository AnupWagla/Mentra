<?php

require_once "supervisor_check.php";
require_once "../db.php";
require_once "../backend/github_ui.php";
require_once "../backend/milestone_ui.php";
require_once "../backend/notifications.php";
require_once "../backend/weekly_log.php";
require_once "../backend/meetings.php";
/** @var mysqli $conn */


if (!isset($_GET['id'])) {

    header("Location: dashboard.php");
    exit();

}


$project_id    = intval($_GET['id']);
$supervisor_id = $_SESSION['user_id'];


/*
    Get project — only if this supervisor is assigned to it
*/

$sql = "SELECT
            projects.*,
            users.full_name,
            users.email,
            users.roll_number,
            users.department

        FROM projects

        JOIN users
        ON projects.student_id = users.id

        JOIN supervisor_assignments sa
        ON sa.project_id = projects.id
        AND sa.supervisor_id = ?

        WHERE projects.id = ?";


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

    die("Project not found.");

}


$project = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);


/*
    Get feedback history
*/

$feedback_sql = "SELECT
                    feedback.*,
                    users.full_name

                 FROM feedback

                 JOIN users
                 ON feedback.supervisor_id = users.id

                 WHERE feedback.project_id = ?

                 ORDER BY feedback.created_at DESC";


$feedback_stmt = mysqli_prepare(
    $conn,
    $feedback_sql
);

mysqli_stmt_bind_param(
    $feedback_stmt,
    "i",
    $project_id
);

mysqli_stmt_execute($feedback_stmt);

$feedback_result =
    mysqli_stmt_get_result($feedback_stmt);

$gh_range = (int)($_GET['range'] ?? 30);
if (!in_array($gh_range, [30, 90], true)) $gh_range = 30;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/../includes/theme-head.php'; ?>

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Review Project - Mentra
    </title>

    <link rel="stylesheet"
          href="supervisor.css">

</head>


<body>


<header class="header">
    <a href="dashboard.php" class="logo">Mentra</a>
    <div class="header-right">
        <?php include __DIR__ . '/../includes/theme-toggle.php'; ?>
        <?php echo mentra_notification_bell($conn, $_SESSION['user_id']); ?>
        <span class="username"><?php echo htmlspecialchars($_SESSION['name']); ?></span>
        <a href="dashboard.php" class="nav-link">Dashboard</a>
        <a href="../account/logout.php" class="logout-link">Logout</a>
    </div>
</header>


<main class="container">

    <?php echo mentra_github_flash(); ?>
    <?php echo mentra_milestone_flash(); ?>
    <?php echo mentra_weekly_log_flash(); ?>
    <?php echo mentra_meeting_flash(); ?>

    <a href="dashboard.php" class="back-btn">← Back to My Students</a>

    <!-- Student information -->

    <section class="card">

        <h2>Student Information</h2>

        <p>
            <strong>Name:</strong>

            <?php
            echo htmlspecialchars(
                $project['full_name']
            );
            ?>
        </p>


        <p>
            <strong>Email:</strong>

            <?php
            echo htmlspecialchars(
                $project['email']
            );
            ?>
        </p>


        <p>
            <strong>Roll Number:</strong>

            <?php
            echo htmlspecialchars(
                $project['roll_number']
            );
            ?>
        </p>


        <p>
            <strong>Department:</strong>

            <?php
            echo htmlspecialchars(
                $project['department']
            );
            ?>
        </p>

    </section>


    <!-- Project -->

    <section class="card">

        <h1>
            <?php
            echo htmlspecialchars(
                $project['title']
            );
            ?>
        </h1>


        <p>

            <strong>Category:</strong>

            <?php
            echo htmlspecialchars(
                $project['category']
            );
            ?>

        </p>


        <p>

            <strong>Status:</strong>

            <span class="status">

                <?php
                echo htmlspecialchars(
                    $project['status']
                );
                ?>

            </span>

        </p>


        <h3>
            Project Description
        </h3>


        <p class="description">

            <?php

            echo nl2br(
                htmlspecialchars(
                    $project['description']
                )
            );

            ?>

        </p>


      <a
    href="../feedback.php?id=<?php echo $project_id; ?>"
    class="feedback-btn"
>
    Give Feedback
</a>

    </section>


    <!-- GitHub activity (Level 1) -->
    <?php echo mentra_render_github_card($conn, $project, [
        'range'     => $gh_range,
        'return_to' => 'supervisor_view',
        'can_sync'  => true,
        'auto_sync' => true,
    ]); ?>

    <!-- Milestones & progress (Phase 1) -->
    <?php echo mentra_render_milestones_card($conn, $project, [
        'range'      => $gh_range,
        'return_to'  => 'supervisor_view',
        'can_manage' => true,
        'can_delete' => false,
        'can_deadline' => true,
    ]); ?>

    <!-- Weekly log (Phase 4, read-only for supervisor) -->
    <?php echo mentra_render_weekly_log_card($conn, $project, [
        'range'     => $gh_range,
        'return_to' => 'supervisor_view',
        'can_write' => false,
    ]); ?>

    <!-- Meetings (Phase 4) -->
    <?php echo mentra_render_meetings_card($conn, $project, [
        'range'       => $gh_range,
        'return_to'   => 'supervisor_view',
        'can_request' => false,
        'can_respond' => true,
        'user_id'     => (int)$_SESSION['user_id'],
    ]); ?>

    <!-- Previous feedback -->

    <section class="card">

        <h2>
            Feedback History
        </h2>


        <?php if (mysqli_num_rows($feedback_result) > 0): ?>

            <?php while ($feedback =
                mysqli_fetch_assoc($feedback_result)): ?>

                <div class="feedback-card">

                    <h3>

                        <?php
                        echo htmlspecialchars(
                            $feedback['full_name']
                        );
                        ?>

                    </h3>


                    <p>

                        <?php
                        echo nl2br(
                            htmlspecialchars(
                                $feedback['feedback']
                            )
                        );
                        ?>

                    </p>


                    <strong>

                        <?php
                        echo htmlspecialchars(
                            $feedback['status']
                        );
                        ?>

                    </strong>

                    <small>

                        <?php
                        echo date(
                            "d M Y",
                            strtotime(
                                $feedback['created_at']
                            )
                        );
                        ?>

                    </small>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <p>
                No feedback given yet.
            </p>

        <?php endif; ?>

    </section>


</main>

</body>
</html>