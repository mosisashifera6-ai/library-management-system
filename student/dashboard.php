<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("student")) { http_response_code(403); exit("Access denied."); }
require_once __DIR__ . "/../config/db.php";
if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }

function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8"); }
$studentName = h($_SESSION["full_name"] ?? "Student");
$userId = (int)($_SESSION["user_id"] ?? 0);
$studentId = 0;
$stats = ["borrowed" => 0, "overdue" => 0, "available" => 0];
try {
    $profileStmt = $conn->prepare("SELECT id FROM student_profiles WHERE user_id = :user_id LIMIT 1");
    $profileStmt->execute([":user_id" => $userId]);
    $studentId = (int)$profileStmt->fetchColumn();
    if ($studentId > 0) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM book_loans WHERE student_id = :student_id AND status = 'borrowed'");
    $stmt->execute([":student_id" => $studentId]);
    $stats["borrowed"] = (int)$stmt->fetchColumn();

    $stmt = $conn->prepare("SELECT COUNT(*) FROM book_loans WHERE student_id = :student_id AND (status = 'overdue' OR (status = 'borrowed' AND due_date < CURDATE()))");
    $stmt->execute([":student_id" => $studentId]);
    $stats["overdue"] = (int)$stmt->fetchColumn();

    }
    $stats["available"] = (int)$conn->query("SELECT COUNT(*) FROM book_copies WHERE status = 'available'")->fetchColumn();
} catch (PDOException $e) {
    error_log("[Student dashboard] Stats query failed: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Student Dashboard | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
    .student-live-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:28px 0 42px}
    .student-live-stat{background:#fff;border:1px solid #e7e5e1;padding:20px 22px}
    .student-live-stat span{display:block;color:#777;font-size:11px;letter-spacing:1.5px;text-transform:uppercase}
    .student-live-stat strong{display:block;font:36px Georgia,serif;margin-top:10px}
    .student-module-link{display:block;color:inherit;text-decoration:none;height:100%}
    .student-module.is-disabled{opacity:.62}
    .student-module.is-live{border-color:#b18a50}
    .student-module.is-live .module-status{color:#85602e}
    @media(max-width:650px){.student-live-stats{grid-template-columns:1fr}}
    </style>
</head>
<body class="dashboard-layout student-dashboard">
<header class="dash-top">
    <a class="brand" href="../index.php">
        <span class="brand-mark">UL</span>
        <span class="brand-copy">UNIVERSITY LIBRARY<small>STUDENT PORTAL</small></span>
    </a>
    <nav class="dash-nav" aria-label="Dashboard navigation">
        <a href="../index.php">Library home</a>
        <form class="logout-form" action="../auth/logout.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
            <button type="submit">Sign out <span aria-hidden="true">↗</span></button>
        </form>
    </nav>
</header>
<main class="dash-main">
    <section class="student-welcome">
        <div>
            <div class="dash-kicker"><span></span> YOUR PERSONAL LIBRARY SPACE</div>
            <h1>Welcome back,<br><em><?= $studentName ?></em></h1>
            <p>Access the library catalogue and keep track of your borrowing activity.</p>
        </div>
        <div class="welcome-art" aria-hidden="true">
            <div class="art-orbit"></div><div class="art-book book-one"></div>
            <div class="art-book book-two"></div><div class="art-book book-three"></div>
            <span>READ / LEARN / GROW</span>
        </div>
        <div class="welcome-index">01 — STUDENT PORTAL</div>
    </section>

    <section class="student-section">
        <div class="student-section-heading">
            <div><div class="dash-kicker dark-kicker">YOUR WORKSPACE</div><h2>Library services</h2>
            <p>Choose a service to explore your library activity.</p></div>
            <span class="workspace-label">STUDENT ACCESS</span>
        </div>

        <div class="student-live-stats">
            <div class="student-live-stat"><span>Currently borrowed</span><strong><?= $stats["borrowed"] ?></strong></div>
            <div class="student-live-stat"><span>Overdue books</span><strong><?= $stats["overdue"] ?></strong></div>
            <div class="student-live-stat"><span>Available library copies</span><strong><?= $stats["available"] ?></strong></div>
        </div>

        <div class="student-module-grid">
            <?php
            $items = [
                ["01", "Search books", "Search the live library catalogue and check copy availability.", "⌕", "search-books.php", "OPEN CATALOGUE", true],
                ["02", "Digital resources", "Explore academic and digital learning materials.", "▤", null, "NOT YET AVAILABLE", false],
                ["03", "Borrowed books", "Review books issued to your student account.", "▣", null, "COMING NEXT", false],
                ["04", "Reservations", "Keep track of your book reservation requests.", "↗", null, "COMING NEXT", false],
                ["05", "My downloads", "Review your downloaded learning resources.", "↓", null, "COMING NEXT", false],
                ["06", "Notifications", "Stay informed about library updates.", "◉", null, "COMING NEXT", false],
                ["07", "My profile", "Review your student account information.", "◎", null, "COMING NEXT", false]
            ];
            foreach ($items as [$number, $title, $description, $icon, $href, $status, $live]):
            ?>
                <article class="student-module <?= $live ? "is-live" : "is-disabled" ?>">
                    <?php if ($href): ?><a class="student-module-link" href="<?= h($href) ?>"><?php endif; ?>
                    <div class="module-top"><span><?= h($number) ?></span><span class="module-icon" aria-hidden="true"><?= h($icon) ?></span></div>
                    <h3><?= h($title) ?></h3>
                    <p><?= h($description) ?></p>
                    <span class="module-status"><?= h($status) ?></span>
                    <?php if ($href): ?></a><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <footer class="student-footer">
        <a href="../index.php">UNIVERSITY LIBRARY</a>
        <span>© <?= date("Y") ?> Library Management System</span>
        <span>STUDENT PORTAL</span>
    </footer>
</main>
</body>
</html>
