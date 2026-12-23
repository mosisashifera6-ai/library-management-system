<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}
if (!hasRole("admin")) {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function adminCount(PDO $conn, string $sql): int {
    return (int) $conn->query($sql)->fetchColumn();
}

$stats = [
    "books" => 0,
    "copies" => 0,
    "available" => 0,
    "users" => 0,
    "students" => 0,
    "staff" => 0,
    "borrowed" => 0,
    "overdue" => 0
];
$recentLoans = [];
$recentUsers = [];
$dashboardError = "";

try {
    $stats["books"] = adminCount($conn, "SELECT COUNT(*) FROM books");
    $stats["copies"] = adminCount($conn, "SELECT COUNT(*) FROM book_copies");
    $stats["available"] = adminCount($conn, "SELECT COUNT(*) FROM book_copies WHERE status = 'available'");
    $stats["users"] = adminCount($conn, "SELECT COUNT(*) FROM users");
    $stats["students"] = adminCount($conn, "SELECT COUNT(*) FROM users WHERE role = 'student'");
    $stats["staff"] = adminCount($conn, "SELECT COUNT(*) FROM users WHERE role IN ('lecturer','librarian')");
    $stats["borrowed"] = adminCount($conn, "SELECT COUNT(*) FROM book_loans WHERE status = 'borrowed'");
    $stats["overdue"] = adminCount($conn, "SELECT COUNT(*) FROM book_loans WHERE status = 'overdue' OR (status = 'borrowed' AND due_date < CURDATE())");

    $recentLoans = $conn->query(
        "SELECT bl.id, student.full_name AS student_name, b.title AS book_title,
                bl.issue_date, bl.due_date,
                CASE
                    WHEN bl.status = 'borrowed' AND bl.due_date < CURDATE() THEN 'overdue'
                    ELSE bl.status
                END AS display_status
         FROM book_loans bl
         INNER JOIN users student ON student.id = bl.student_id
         INNER JOIN book_copies bc ON bc.id = bl.copy_id
         INNER JOIN books b ON b.id = bc.book_id
         ORDER BY bl.created_at DESC
         LIMIT 6"
    )->fetchAll();

    $recentUsers = $conn->query(
        "SELECT id, full_name, email, role, status, created_at
         FROM users
         ORDER BY created_at DESC
         LIMIT 5"
    )->fetchAll();
} catch (PDOException $e) {
    error_log("[Admin dashboard] " . $e->getMessage());
    $dashboardError = "Some dashboard information could not be loaded. Check the database tables and try again.";
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-page">
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="../index.php">
            <span class="admin-brand-mark">UL</span>
            <span><strong>UNIVERSITY LIBRARY</strong><small>ADMINISTRATION</small></span>
        </a>
        <div class="admin-side-label">WORKSPACE</div>
        <nav class="admin-nav" aria-label="Admin navigation">
            <a class="active" href="dashboard.php"><span>▦</span> Overview</a>
            <a href="users.php"><span>♙</span> User management</a>
            <a href="books.php"><span>▤</span> Books catalogue</a>
            <a href="book-copies.php"><span>▥</span> Book copies</a>
            <a href="book-categories.php"><span>◫</span> Categories</a>
            <a href="departments/index.php"><span>⌂</span> Departments</a>
        </nav>
        <div class="admin-sidebar-bottom">
            <div class="admin-secure"><span>●</span><div><strong>Secure session</strong><small>Administrator access</small></div></div>
            <a class="admin-home-link" href="../index.php">← View public website</a>
        </div>
    </aside>

    <main class="admin-content">
        <header class="admin-topbar">
            <div class="admin-mobile-brand">UNIVERSITY LIBRARY <span>/ ADMIN</span></div>
            <div class="admin-topbar-right">
                <span class="admin-online"><i></i> System workspace</span>
                <div class="admin-user-chip"><span class="admin-avatar"><?= e(mb_strtoupper(mb_substr($_SESSION["full_name"] ?? "A", 0, 1))) ?></span><span><?= e($_SESSION["full_name"] ?? "Administrator") ?><small>Administrator</small></span></div>
                <form action="../auth/logout.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                    <button class="admin-logout" type="submit">Sign out</button>
                </form>
            </div>
        </header>

        <div class="admin-main-inner">
            <section class="admin-welcome">
                <div>
                    <div class="admin-eyebrow">LIBRARY CONTROL CENTRE · OVERVIEW</div>
                    <h1>Good day, <?= e(explode(" ", trim($_SESSION["full_name"] ?? "Administrator"))[0]) ?>.</h1>
                    <p>Monitor your library, manage resources, and keep daily operations organized.</p>
                </div>
                <div class="admin-date-card"><span>ADMINISTRATOR PANEL</span><strong>Library operations</strong><small>Live figures from your database</small></div>
            </section>

            <?php if ($dashboardError !== ""): ?>
                <div class="admin-alert" role="alert"><?= e($dashboardError) ?></div>
            <?php endif; ?>

            <section class="admin-section-heading">
                <div><span>AT A GLANCE</span><h2>Library overview</h2></div>
                <a href="users.php">Manage accounts <b>→</b></a>
            </section>

            <section class="admin-stats-grid" aria-label="Library statistics">
                <article class="admin-stat-card"><div class="admin-stat-top"><span>Total books</span><i>▤</i></div><strong><?= number_format($stats["books"]) ?></strong><small>Book titles in catalogue</small></article>
                <article class="admin-stat-card"><div class="admin-stat-top"><span>Physical copies</span><i>▥</i></div><strong><?= number_format($stats["copies"]) ?></strong><small><?= number_format($stats["available"]) ?> currently available</small></article>
                <article class="admin-stat-card"><div class="admin-stat-top"><span>Registered users</span><i>♙</i></div><strong><?= number_format($stats["users"]) ?></strong><small><?= number_format($stats["students"]) ?> students · <?= number_format($stats["staff"]) ?> staff</small></article>
                <article class="admin-stat-card"><div class="admin-stat-top"><span>Books on loan</span><i>↗</i></div><strong><?= number_format($stats["borrowed"]) ?></strong><small>Currently marked as borrowed</small></article>
                <article class="admin-stat-card admin-stat-warning"><div class="admin-stat-top"><span>Overdue loans</span><i>!</i></div><strong><?= number_format($stats["overdue"]) ?></strong><small>Past due date or marked overdue</small></article>
            </section>

            <section class="admin-content-grid">
                <article class="admin-panel admin-loans-panel">
                    <div class="admin-panel-heading"><div><span>RECENT ACTIVITY</span><h2>Latest book loans</h2></div><span class="admin-live-tag">DATABASE</span></div>
                    <?php if (!$recentLoans): ?>
                        <div class="admin-empty"><strong>No loan records yet</strong><p>When a librarian issues a book, the latest loan will appear here.</p></div>
                    <?php else: ?>
                        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>STUDENT</th><th>BOOK</th><th>DUE DATE</th><th>STATUS</th></tr></thead><tbody>
                        <?php foreach ($recentLoans as $loan): ?>
                            <tr><td><strong><?= e($loan["student_name"]) ?></strong><small>Loan #<?= (int)$loan["id"] ?></small></td><td><?= e($loan["book_title"]) ?></td><td><?= e($loan["due_date"]) ?></td><td><span class="admin-status status-<?= e($loan["display_status"]) ?>"><?= e(ucfirst($loan["display_status"])) ?></span></td></tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                    <?php endif; ?>
                </article>

                <article class="admin-panel admin-users-panel">
                    <div class="admin-panel-heading"><div><span>ACCOUNT DIRECTORY</span><h2>Recently joined</h2></div><a href="users.php">View all →</a></div>
                    <?php if (!$recentUsers): ?>
                        <div class="admin-empty"><strong>No user accounts found</strong><p>New accounts will be listed here.</p></div>
                    <?php else: ?>
                        <div class="admin-recent-users">
                        <?php foreach ($recentUsers as $person): ?>
                            <div class="admin-person-row"><span class="admin-person-avatar"><?= e(mb_strtoupper(mb_substr($person["full_name"], 0, 1))) ?></span><div class="admin-person-info"><strong><?= e($person["full_name"]) ?></strong><small><?= e($person["email"]) ?></small></div><span class="admin-role"><?= e(ucfirst($person["role"])) ?></span></div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            </section>

            <section class="admin-quick-section">
                <div class="admin-section-heading"><div><span>QUICK ACCESS</span><h2>Administration tools</h2></div></div>
                <div class="admin-quick-grid">
                    <a href="users.php"><span>♙</span><strong>Manage users</strong><small>Create staff and manage student accounts</small><b>Open tool →</b></a>
                    <a href="books.php"><span>▤</span><strong>Book catalogue</strong><small>Add and review book records</small><b>Open tool →</b></a>
                    <a href="book-copies.php"><span>▥</span><strong>Book copies</strong><small>Register physical copies and shelf locations</small><b>Open tool →</b></a>
                    <a href="book-categories.php"><span>◫</span><strong>Categories</strong><small>Organize the library collection</small><b>Open tool →</b></a>
                </div>
            </section>
            <footer class="admin-footer">UNIVERSITY LIBRARY MANAGEMENT SYSTEM <span>ADMINISTRATION WORKSPACE</span></footer>
        </div>
    </main>
</div>
</body>
</html>
