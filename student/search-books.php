<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}
if (!hasRole("student")) {
    http_response_code(403);
    exit("Access denied. Students only.");
}
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$search = trim($_GET["q"] ?? "");
$categoryId = filter_input(INPUT_GET, "category", FILTER_VALIDATE_INT);
$page = max(1, (int)($_GET["page"] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

$categories = $conn->query(
    "SELECT id, category_name FROM book_categories ORDER BY category_name"
)->fetchAll();

$where = [];
$params = [];
if ($search !== "") {
    $where[] = "(b.title LIKE :title OR b.author LIKE :author OR b.isbn LIKE :isbn)";
    $term = "%" . $search . "%";
    $params[":title"] = $term;
    $params[":author"] = $term;
    $params[":isbn"] = $term;
}
if ($categoryId) {
    $where[] = "b.category_id = :category_id";
    $params[":category_id"] = $categoryId;
}
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$countStmt = $conn->prepare(
    "SELECT COUNT(*) FROM books b $whereSql"
);
$countStmt->execute($params);
$totalBooks = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalBooks / $perPage));

$listSql = "
    SELECT b.id, b.title, b.author, b.isbn, b.publisher,
           b.publication_year, b.edition, b.description,
           c.category_name,
           COUNT(bc.id) AS total_copies,
           SUM(CASE WHEN bc.status = 'available' THEN 1 ELSE 0 END) AS available_copies
    FROM books b
    INNER JOIN book_categories c ON c.id = b.category_id
    LEFT JOIN book_copies bc ON bc.book_id = b.id
    $whereSql
    GROUP BY b.id, b.title, b.author, b.isbn, b.publisher,
             b.publication_year, b.edition, b.description, c.category_name
    ORDER BY b.title ASC
    LIMIT :limit OFFSET :offset
";
$listStmt = $conn->prepare($listSql);
foreach ($params as $key => $value) {
    $listStmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$listStmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
$listStmt->bindValue(":offset", $offset, PDO::PARAM_INT);
$listStmt->execute();
$books = $listStmt->fetchAll();

$studentName = $_SESSION["full_name"] ?? "Student";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Search Books | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .catalogue-page{min-height:100vh;background:#f4f3f0;color:#171717;padding:36px max(5vw,20px) 60px}
        .catalogue-wrap{max-width:1240px;margin:auto}
        .catalogue-nav{display:flex;justify-content:space-between;align-items:center;margin-bottom:42px;gap:16px}
        .catalogue-nav a{color:inherit;text-decoration:none;font-size:13px;letter-spacing:.08em}
        .catalogue-eyebrow{font-size:11px;letter-spacing:.22em;color:#8b765e;text-transform:uppercase}
        .catalogue-heading{font-family:Georgia,serif;font-size:clamp(38px,6vw,68px);font-weight:400;line-height:1.02;margin:12px 0}
        .catalogue-intro{color:#68645f;margin:0 0 28px}
        .catalogue-search{display:grid;grid-template-columns:1fr minmax(170px,220px) auto;gap:10px;background:#fff;padding:12px;border:1px solid #e2dfd9;box-shadow:0 16px 45px #1616160a}
        .catalogue-search input,.catalogue-search select{width:100%;padding:15px;border:1px solid #e5e2dc;background:#fff;font:inherit;min-width:0}
        .catalogue-search button{border:0;background:#111;color:#fff;padding:0 26px;font:inherit;cursor:pointer}
        .catalogue-meta{display:flex;justify-content:space-between;gap:12px;margin:30px 0 16px;color:#716c65;font-size:13px}
        .catalogue-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
        .book-card{background:#fff;border:1px solid #e4e1db;padding:25px;min-height:245px;display:flex;flex-direction:column}
        .book-card-top{display:flex;justify-content:space-between;gap:12px;align-items:center}
        .book-number{font-size:11px;letter-spacing:.16em;color:#9b8b78}
        .book-category{font-size:10px;letter-spacing:.1em;text-transform:uppercase;color:#776b5d;border:1px solid #e8e2d9;padding:7px 9px}
        .book-card h2{font:400 25px/1.2 Georgia,serif;margin:28px 0 8px}
        .book-author{color:#77716a;font-size:14px}
        .book-card-bottom{margin-top:auto;padding-top:25px;display:flex;justify-content:space-between;gap:10px;align-items:end;font-size:12px}
        .availability{font-weight:600}.available{color:#28734b}.unavailable{color:#a34b3f}
        .book-detail{color:#77716a;text-align:right}
        .empty-state{background:#fff;padding:45px;text-align:center;color:#716c65;grid-column:1/-1}
        .pagination{display:flex;justify-content:center;gap:8px;margin:30px 0}
        .pagination a,.pagination span{padding:10px 14px;background:#fff;border:1px solid #e2dfd9;color:#171717;text-decoration:none;font-size:13px}
        .pagination .current{background:#111;color:#fff}
        @media(max-width:850px){.catalogue-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:600px){.catalogue-search{grid-template-columns:1fr}.catalogue-search button{padding:15px}.catalogue-grid{grid-template-columns:1fr}.catalogue-page{padding-top:22px}.catalogue-nav{margin-bottom:28px}}
    </style>
</head>
<body>
<main class="catalogue-page">
<div class="catalogue-wrap">
    <nav class="catalogue-nav">
        <a href="dashboard.php">← STUDENT DASHBOARD</a>
        <a href="../index.php">UNIVERSITY LIBRARY</a>
    </nav>
    <div class="catalogue-eyebrow">Student library catalogue</div>
    <h1 class="catalogue-heading">Find your next<br>great read.</h1>
    <p class="catalogue-intro">Search the books registered by your library. Availability is updated from the live book-copy records.</p>

    <form class="catalogue-search" method="GET" action="search-books.php">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search by book title, author or ISBN..." aria-label="Search books">
        <select name="category" aria-label="Filter by category">
            <option value="">All categories</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e($category["id"]) ?>" <?= $categoryId === (int)$category["id"] ? "selected" : "" ?>><?= e($category["category_name"]) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Search catalogue</button>
    </form>

    <div class="catalogue-meta">
        <span><?= number_format($totalBooks) ?> book title(s) found</span>
        <span>Signed in as <?= e($studentName) ?></span>
    </div>

    <section class="catalogue-grid" aria-label="Book search results">
        <?php if (!$books): ?>
            <div class="empty-state">
                <h2>No books found</h2>
                <p>Try another title, author, ISBN or category.</p>
            </div>
        <?php else: ?>
            <?php foreach ($books as $index => $book): ?>
                <?php $available = (int)$book["available_copies"]; ?>
                <article class="book-card">
                    <div class="book-card-top">
                        <span class="book-number">BOOK <?= e(str_pad((string)($offset + $index + 1), 2, "0", STR_PAD_LEFT)) ?></span>
                        <span class="book-category"><?= e($book["category_name"]) ?></span>
                    </div>
                    <h2><?= e($book["title"]) ?></h2>
                    <div class="book-author">by <?= e($book["author"]) ?></div>
                    <div class="book-card-bottom">
                        <span class="availability <?= $available > 0 ? "available" : "unavailable" ?>">
                            <?= $available > 0 ? $available . " available" : "Currently unavailable" ?>
                            <small style="display:block;font-weight:400;color:#888;margin-top:4px"><?= (int)$book["total_copies"] ?> total cop(y/ies)</small>
                        </span>
                        <span class="book-detail">
                            <?= e($book["publication_year"] ?: "Year n/a") ?>
                            <?php if (!empty($book["isbn"])): ?><br>ISBN <?= e($book["isbn"]) ?><?php endif; ?>
                        </span>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Search result pages">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <?php $query = http_build_query(["q" => $search, "category" => $categoryId ?: "", "page" => $p]); ?>
                <?php if ($p === $page): ?>
                    <span class="current"><?= $p ?></span>
                <?php else: ?>
                    <a href="?<?= e($query) ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</div>
</main>
</body>
</html>
