<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}
if (!hasRole("lecturer")) {
    http_response_code(403);
    exit("Access denied. Lecturers only.");
}
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function lecturerEscape($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$lecturer = [
    "employee_id" => "Not provided",
    "qualification" => "Not provided",
    "specialization" => "Not provided",
    "department_name" => "Department not assigned",
    "department_id" => null,
    "account_status" => "active"
];
$metrics = ["courses" => 0, "books" => 0, "available_copies" => 0, "digital_resources" => 0];
$recentResources = [];
$dashboardNotice = "";

try {
    $profileStmt = $conn->prepare(
        "SELECT lp.employee_id, lp.qualification, lp.specialization,
                lp.department_id, d.department_name, u.status AS account_status
         FROM lecturer_profiles lp
         INNER JOIN users u ON u.id = lp.user_id
         LEFT JOIN departments d ON d.id = lp.department_id
         WHERE lp.user_id = :user_id
         LIMIT 1"
    );
    $profileStmt->execute([":user_id" => (int)$_SESSION["user_id"]]);
    $profile = $profileStmt->fetch();
    if ($profile) {
        $lecturer = array_merge($lecturer, $profile);
    }

    $metrics["books"] = (int)$conn->query("SELECT COUNT(*) FROM books")->fetchColumn();
    $metrics["available_copies"] = (int)$conn->query("SELECT COUNT(*) FROM book_copies WHERE status = 'available'")->fetchColumn();

    if (!empty($lecturer["department_id"])) {
        $courseStmt = $conn->prepare("SELECT COUNT(*) FROM courses WHERE department_id = :department_id");
        $courseStmt->execute([":department_id" => (int)$lecturer["department_id"]]);
        $metrics["courses"] = (int)$courseStmt->fetchColumn();
    }

    // Resource totals are optional until the resource workflow is fully configured.
    try {
        $resourceStmt = $conn->prepare(
            "SELECT COUNT(*) FROM digital_resources WHERE uploaded_by = :user_id"
        );
        $resourceStmt->execute([":user_id" => (int)$_SESSION["user_id"]]);
        $metrics["digital_resources"] = (int)$resourceStmt->fetchColumn();

        $recentStmt = $conn->prepare(
            "SELECT id, title, created_at
             FROM digital_resources
             WHERE uploaded_by = :user_id
             ORDER BY created_at DESC
             LIMIT 5"
        );
        $recentStmt->execute([":user_id" => (int)$_SESSION["user_id"]]);
        $recentResources = $recentStmt->fetchAll();
    } catch (PDOException $resourceError) {
        // Do not break the lecturer dashboard if the resource module is not ready.
        error_log("[Lecturer resources] " . $resourceError->getMessage());
    }
} catch (PDOException $e) {
    error_log("[Lecturer dashboard] " . $e->getMessage());
    $dashboardNotice = "Some academic information could not be loaded. Please check your database setup.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lecturer Portal | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/lecturer.css">
</head>
<body class="lecturer-page">
<div class="lecturer-shell">
    <aside class="lecturer-sidebar">
        <a class="lecturer-brand" href="../index.php">
            <span class="lecturer-brand-mark">UL</span>
            <span><strong>UNIVERSITY LIBRARY</strong><small>LECTURER PORTAL</small></span>
        </a>
        <div class="lecturer-side-label">ACADEMIC WORKSPACE</div>
        <nav class="lecturer-nav" aria-label="Lecturer navigation">
            <a class="active" href="dashboard.php"><span>▦</span> Overview</a>
            <a href="../index.php#services"><span>▤</span> Library catalogue</a>
        </nav>
        <div class="lecturer-sidebar-bottom">
            <div class="lecturer-secure"><span>●</span><div><strong>Secure session</strong><small>Lecturer account</small></div></div>
            <a href="../index.php">← Public library website</a>
        </div>
    </aside>

    <main class="lecturer-content">
        <header class="lecturer-topbar">
            <div class="lecturer-mobile-brand">UNIVERSITY LIBRARY <span>/ LECTURER</span></div>
            <div class="lecturer-topbar-right">
                <span class="lecturer-online"><i></i> Academic workspace</span>
                <div class="lecturer-user-chip"><span class="lecturer-avatar"><?= lecturerEscape(mb_strtoupper(mb_substr($_SESSION["full_name"] ?? "L", 0, 1))) ?></span><span><?= lecturerEscape($_SESSION["full_name"] ?? "Lecturer") ?><small>Lecturer</small></span></div>
                <form action="../auth/logout.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= lecturerEscape($_SESSION["csrf_token"]) ?>">
                    <button class="lecturer-logout" type="submit">Sign out</button>
                </form>
            </div>
        </header>

        <div class="lecturer-main-inner">
            <section class="lecturer-welcome">
                <div>
                    <div class="lecturer-eyebrow">ACADEMIC RESOURCES · PERSONAL OVERVIEW</div>
                    <h1>Welcome, <?= lecturerEscape(explode(" ", trim($_SESSION["full_name"] ?? "Lecturer"))[0]) ?>.</h1>
                    <p>Your academic workspace connects your department information with the university library catalogue.</p>
                </div>
                <div class="lecturer-welcome-art" aria-hidden="true"><div class="lecturer-orbit"></div><div class="lecturer-book lecturer-book-a"></div><div class="lecturer-book lecturer-book-b"></div><div class="lecturer-book lecturer-book-c"></div></div>
            </section>

            <?php if ($dashboardNotice !== ""): ?>
                <div class="lecturer-alert" role="alert"><?= lecturerEscape($dashboardNotice) ?></div>
            <?php endif; ?>

            <section class="lecturer-section-heading">
                <div><span>YOUR ACADEMIC SNAPSHOT</span><h2>Workspace overview</h2></div>
                <span class="lecturer-data-label">LIVE DATABASE DATA</span>
            </section>

            <section class="lecturer-stats-grid">
                <article class="lecturer-stat"><div><span>Department courses</span><i>▦</i></div><strong><?= number_format($metrics["courses"]) ?></strong><small>Courses in your assigned department</small></article>
                <article class="lecturer-stat"><div><span>Library book titles</span><i>▤</i></div><strong><?= number_format($metrics["books"]) ?></strong><small>Titles available in the catalogue</small></article>
                <article class="lecturer-stat"><div><span>Available copies</span><i>▥</i></div><strong><?= number_format($metrics["available_copies"]) ?></strong><small>Physical copies currently available</small></article>
                <article class="lecturer-stat"><div><span>My digital resources</span><i>⇧</i></div><strong><?= number_format($metrics["digital_resources"]) ?></strong><small>Resources attributed to your account, if configured</small></article>
            </section>

            <section class="lecturer-lower-grid">
                <article class="lecturer-panel">
                    <div class="lecturer-panel-heading"><div><span>ACADEMIC DETAILS</span><h2>My lecturer profile</h2></div><span class="lecturer-profile-icon">♙</span></div>
                    <div class="lecturer-profile-list">
                        <div><span>Full name</span><strong><?= lecturerEscape($_SESSION["full_name"] ?? "Lecturer") ?></strong></div>
                        <div><span>Employee ID</span><strong><?= lecturerEscape($lecturer["employee_id"]) ?></strong></div>
                        <div><span>Department</span><strong><?= lecturerEscape($lecturer["department_name"]) ?></strong></div>
                        <div><span>Qualification</span><strong><?= lecturerEscape($lecturer["qualification"]) ?></strong></div>
                        <div><span>Specialization</span><strong><?= lecturerEscape($lecturer["specialization"]) ?></strong></div>
                        <div><span>Account status</span><strong><em class="lecturer-status"><?= lecturerEscape(ucfirst($lecturer["account_status"])) ?></em></strong></div>
                    </div>
                </article>

                <article class="lecturer-panel">
                    <div class="lecturer-panel-heading"><div><span>RESOURCE ACTIVITY</span><h2>Recently uploaded</h2></div></div>
                    <?php if (!$recentResources): ?>
                        <div class="lecturer-empty"><span>▤</span><strong>No uploaded resources to show</strong><p>Your uploaded learning materials will appear here when the digital-resource workflow is configured.</p></div>
                    <?php else: ?>
                        <div class="lecturer-resource-list">
                            <?php foreach ($recentResources as $resource): ?>
                                <div><span class="lecturer-resource-icon">▤</span><div><strong><?= lecturerEscape($resource["title"]) ?></strong><small><?= lecturerEscape($resource["created_at"]) ?></small></div></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            </section>

            <section class="lecturer-library-note">
                <div><span>LIBRARY ACCESS</span><h2>Explore academic collections</h2><p>Browse the public library website to discover books and available learning resources.</p></div>
                <a href="../index.php">Visit library website <b>→</b></a>
            </section>
            <footer class="lecturer-footer">UNIVERSITY LIBRARY MANAGEMENT SYSTEM <span>LECTURER WORKSPACE</span></footer>
        </div>
    </main>
</div>
</body>
</html>
