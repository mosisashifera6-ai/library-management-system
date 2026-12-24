<?php
require_once __DIR__ . "/../includes/auth.php";

if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}
if (!hasRole("librarian")) {
    http_response_code(403);
    exit("Access denied. Librarians only.");
}

require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$dashboardError = "";
$stats = [
    "titles" => 0,
    "copies" => 0,
    "available" => 0,
    "borrowed" => 0,
    "overdue" => 0,
    "students" => 0
];
$recentLoans = [];
$librarianProfile = null;

try {
    $statSql = [
        "titles" => "SELECT COUNT(*) FROM books",
        "copies" => "SELECT COUNT(*) FROM book_copies",
        "available" => "SELECT COUNT(*) FROM book_copies WHERE status = 'available'",
        "borrowed" => "SELECT COUNT(*) FROM book_loans WHERE status = 'borrowed'",
        "overdue" => "SELECT COUNT(*) FROM book_loans WHERE status = 'overdue' OR (status = 'borrowed' AND due_date < CURDATE())",
        "students" => "SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'active'"
    ];

    foreach ($statSql as $key => $sql) {
        $stats[$key] = (int)$conn->query($sql)->fetchColumn();
    }

    $profileStmt = $conn->prepare(
        "SELECT employee_id, job_title
         FROM librarian_profiles
         WHERE user_id = :user_id
         LIMIT 1"
    );
    $profileStmt->execute([":user_id" => $_SESSION["user_id"]]);
    $librarianProfile = $profileStmt->fetch();

    $recentStmt = $conn->query(
        "SELECT
            bl.id,
            bl.issue_date,
            bl.due_date,
            bl.return_date,
            bl.status,
            u.full_name AS student_name,
            b.title AS book_title,
            bc.accession_number
         FROM book_loans bl
         INNER JOIN student_profiles sp ON sp.id = bl.student_id
         INNER JOIN users u ON u.id = sp.user_id
         INNER JOIN book_copies bc ON bc.id = bl.copy_id
         INNER JOIN books b ON b.id = bc.book_id
         ORDER BY bl.id DESC
         LIMIT 8"
    );
    $recentLoans = $recentStmt->fetchAll();
} catch (PDOException $e) {
    error_log("[Librarian dashboard] " . $e->getMessage());
    $dashboardError = "Some dashboard information could not be loaded. Check the database connection and table structure.";
}

function h($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Librarian Dashboard | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="dashboard-layout librarian-dashboard">
    <header class="librarian-topbar">
        <a class="librarian-brand" href="../index.php">
            <span class="librarian-brand-mark">L</span>
            <span>UNIVERSITY LIBRARY<small>LIBRARIAN WORKSPACE</small></span>
        </a>
        <nav class="librarian-top-actions">
            <a href="../index.php">Public library</a>
            <form class="logout-form" action="../auth/logout.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                <button type="submit">Sign out</button>
            </form>
        </nav>
    </header>

    <main class="librarian-main">
        <section class="librarian-welcome">
            <div>
                <span class="librarian-kicker"><i></i> LIBRARY OPERATIONS</span>
                <h1>Good day, <?= h($_SESSION["full_name"] ?? "Librarian") ?>.</h1>
                <p>Manage circulation, monitor your collection, and keep library services moving.</p>
                <?php if ($librarianProfile && !empty($librarianProfile["employee_id"])): ?>
                    <span class="librarian-employee">EMPLOYEE ID · <?= h($librarianProfile["employee_id"]) ?></span>
                <?php endif; ?>
            </div>
            <div class="librarian-welcome-art" aria-hidden="true">
                <div class="librarian-orbit"></div>
                <div class="librarian-book book-a"></div>
                <div class="librarian-book book-b"></div>
                <div class="librarian-book book-c"></div>
                <span>COLLECTION · CIRCULATION · CARE</span>
            </div>
            <div class="librarian-welcome-index">LIBRARY MANAGEMENT SYSTEM / STAFF PORTAL</div>
        </section>

        <?php if ($dashboardError !== ""): ?>
            <div class="librarian-alert" role="alert"><?= h($dashboardError) ?></div>
        <?php endif; ?>

        <section class="librarian-section">
            <div class="librarian-section-heading">
                <div>
                    <span class="librarian-section-kicker">LIVE DATABASE SUMMARY</span>
                    <h2>Library overview</h2>
                    <p>These figures are retrieved from your library database.</p>
                </div>
                <span class="librarian-live-label"><i></i> DATABASE</span>
            </div>

            <div class="librarian-stats-grid">
                <article class="librarian-stat-card">
                    <span class="librarian-stat-label">BOOK TITLES</span>
                    <strong><?= number_format($stats["titles"]) ?></strong>
                    <small>Registered titles</small>
                    <span class="librarian-stat-symbol">▤</span>
                </article>
                <article class="librarian-stat-card">
                    <span class="librarian-stat-label">PHYSICAL COPIES</span>
                    <strong><?= number_format($stats["copies"]) ?></strong>
                    <small>Total book copies</small>
                    <span class="librarian-stat-symbol">▥</span>
                </article>
                <article class="librarian-stat-card">
                    <span class="librarian-stat-label">AVAILABLE</span>
                    <strong><?= number_format($stats["available"]) ?></strong>
                    <small>Ready to issue</small>
                    <span class="librarian-stat-symbol">✓</span>
                </article>
                <article class="librarian-stat-card">
                    <span class="librarian-stat-label">CURRENTLY BORROWED</span>
                    <strong><?= number_format($stats["borrowed"]) ?></strong>
                    <small>Active loan records</small>
                    <span class="librarian-stat-symbol">↗</span>
                </article>
                <article class="librarian-stat-card librarian-stat-warning">
                    <span class="librarian-stat-label">OVERDUE LOANS</span>
                    <strong><?= number_format($stats["overdue"]) ?></strong>
                    <small>Require follow-up</small>
                    <span class="librarian-stat-symbol">!</span>
                </article>
                <article class="librarian-stat-card">
                    <span class="librarian-stat-label">ACTIVE STUDENTS</span>
                    <strong><?= number_format($stats["students"]) ?></strong>
                    <small>Student accounts</small>
                    <span class="librarian-stat-symbol">♙</span>
                </article>
            </div>
        </section>

        <section class="librarian-workspace">
            <div class="librarian-primary-column">
                <div class="librarian-section-heading librarian-activity-heading">
                    <div>
                        <span class="librarian-section-kicker">CIRCULATION RECORDS</span>
                        <h2>Recent book activity</h2>
                        <p>Latest loans recorded in the database.</p>
                    </div>
                    <span class="librarian-record-count"><?= count($recentLoans) ?> RECORDS</span>
                </div>

                <div class="librarian-table-card">
                    <?php if (count($recentLoans) > 0): ?>
                        <div class="librarian-table-scroll">
                            <table class="librarian-table">
                                <thead>
                                    <tr>
                                        <th>BOOK / ACCESSION</th>
                                        <th>STUDENT</th>
                                        <th>ISSUED</th>
                                        <th>DUE DATE</th>
                                        <th>STATUS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentLoans as $loan): ?>
                                        <?php
                                            $isOverdue = $loan["status"] === "overdue" ||
                                                ($loan["status"] === "borrowed" && $loan["due_date"] < date("Y-m-d"));
                                            $displayStatus = $isOverdue ? "Overdue" : ucfirst($loan["status"]);
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?= h($loan["book_title"]) ?></strong>
                                                <small><?= h($loan["accession_number"]) ?></small>
                                            </td>
                                            <td><?= h($loan["student_name"]) ?></td>
                                            <td><?= h($loan["issue_date"]) ?></td>
                                            <td><?= h($loan["due_date"]) ?></td>
                                            <td><span class="librarian-status <?= $isOverdue ? "status-overdue" : "status-" . h($loan["status"]) ?>"><?= h($displayStatus) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="librarian-empty-state">
                            <span>▤</span>
                            <strong>No loan records yet</strong>
                            <p>When a librarian issues a book, the latest circulation record will appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <aside class="librarian-side-column">
                <section class="librarian-quick-card">
                    <span class="librarian-section-kicker">DAILY TASKS</span>
                    <h2>Quick actions</h2>
                    <a class="librarian-action-link" href="issue-book.php">
                        <span class="action-icon">＋</span>
                        <span><strong>Issue a book</strong><small>Assign an available copy to a student</small></span>
                        <b>→</b>
                    </a>
                    <a class="librarian-action-link" href="return-book.php">
                        <span class="action-icon">↩</span>
                        <span><strong>Receive a returned book</strong><small>Record a return and update copy availability</small></span>
                        <b>→</b>
                    </a>
                    <a class="librarian-action-link" href="../index.php">
                        <span class="action-icon">▤</span>
                        <span><strong>Browse library catalogue</strong><small>Open the public book collection</small></span>
                        <b>→</b>
                    </a>
                    <div class="librarian-action-note">
                        <strong>Circulation reminder</strong>
                        <p>Check due dates regularly and record every return so book availability stays accurate.</p>
                    </div>
                </section>

                <section class="librarian-profile-card">
                    <span class="librarian-section-kicker">SIGNED-IN ACCOUNT</span>
                    <div class="librarian-profile-avatar"><?= h(strtoupper(substr($_SESSION["full_name"] ?? "L", 0, 1))) ?></div>
                    <h3><?= h($_SESSION["full_name"] ?? "Librarian") ?></h3>
                    <p><?= h($_SESSION["email"] ?? "") ?></p>
                    <span class="librarian-role-chip">LIBRARIAN</span>
                    <?php if ($librarianProfile && !empty($librarianProfile["job_title"])): ?>
                        <small class="librarian-job-title"><?= h($librarianProfile["job_title"]) ?></small>
                    <?php endif; ?>
                </section>
            </aside>
        </section>

        <footer class="librarian-footer">
            <span>UNIVERSITY LIBRARY · LIBRARIAN WORKSPACE</span>
            <a href="../index.php">Return to public library ↗</a>
        </footer>
    </main>
</body>
</html>
