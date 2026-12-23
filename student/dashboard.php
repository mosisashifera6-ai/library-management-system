<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("student")) { http_response_code(403); exit("Access denied."); }
if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
$studentName = htmlspecialchars($_SESSION["full_name"] ?? "Student", ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Student Dashboard | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">
            <button type="submit">Sign out <span aria-hidden="true">↗</span></button>
        </form>
    </nav>
</header>
<main class="dash-main">
    <section class="student-welcome">
        <div>
            <div class="dash-kicker"><span></span> YOUR PERSONAL LIBRARY SPACE</div>
            <h1>Welcome back,<br><em><?= $studentName ?></em></h1>
            <p>Continue your learning journey. Your library tools and academic resources are gathered here.</p>
        </div>
        <div class="welcome-art" aria-hidden="true">
            <div class="art-orbit"></div>
            <div class="art-book book-one"></div>
            <div class="art-book book-two"></div>
            <div class="art-book book-three"></div>
            <span>READ / LEARN / GROW</span>
        </div>
        <div class="welcome-index">01 — STUDENT PORTAL</div>
    </section>

    <section class="student-section">
        <div class="student-section-heading">
            <div>
                <div class="dash-kicker dark-kicker">YOUR WORKSPACE</div>
                <h2>Library services</h2>
                <p>Choose a service to explore your library activity.</p>
            </div>
            <span class="workspace-label">STUDENT ACCESS</span>
        </div>
        <div class="student-module-grid">
            <?php
            $items = [
                ["01", "Search books", "Discover books in the library collection.", "⌕", "search-books.php", "OPEN CATALOGUE"],
                ["02", "Digital resources", "Explore academic and digital learning materials.", "▤", null, "COMING SOON"],
                ["03", "Borrowed books", "Review books issued to your student account.", "▣", null, "COMING SOON"],
                ["04", "Reservations", "Keep track of your book reservation requests.", "↗", null, "COMING SOON"],
                ["05", "My downloads", "Review your downloaded learning resources.", "↓", null, "COMING SOON"],
                ["06", "Notifications", "Stay informed about library updates.", "◉", null, "COMING SOON"],
                ["07", "My profile", "Review your student account information.", "◎", null, "COMING SOON"]
            ];
            foreach ($items as [$number, $title, $description, $icon, $href, $status]):
            ?>
                <article class="student-module">
                    <?php if ($href): ?><a class="student-module-link" href="<?= htmlspecialchars($href, ENT_QUOTES, "UTF-8") ?>" aria-label="<?= htmlspecialchars($title, ENT_QUOTES, "UTF-8") ?>"><?php endif; ?>
                    <div class="module-top"><span><?= $number ?></span><span class="module-icon" aria-hidden="true"><?= $icon ?></span></div>
                    <h3><?= htmlspecialchars($title, ENT_QUOTES, "UTF-8") ?></h3>
                    <p><?= htmlspecialchars($description, ENT_QUOTES, "UTF-8") ?></p>
                    <span class="module-status"><?= htmlspecialchars($status, ENT_QUOTES, "UTF-8") ?></span>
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
