<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("admin")) { http_response_code(403); exit("Access denied. Administrators only."); }
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
function h($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }

$error = "";
$success = "";
$search = trim($_GET["q"] ?? "");
$editCategory = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"], $_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
        http_response_code(403); exit("Invalid request. Please reload the page.");
    }

    $action = $_POST["action"] ?? "create";
    $name = trim($_POST["category_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $id = filter_input(INPUT_POST, "category_id", FILTER_VALIDATE_INT);

    if ($name === "" || mb_strlen($name) > 100) {
        $error = "Enter a category name containing no more than 100 characters.";
    } elseif (mb_strlen($description) > 1000) {
        $error = "Description must not exceed 1,000 characters.";
    } else {
        try {
            if ($action === "update") {
                if (!$id) { throw new RuntimeException("Invalid category selected."); }
                $stmt = $conn->prepare(
                    "UPDATE book_categories SET category_name = :name, description = :description WHERE id = :id"
                );
                $stmt->execute([":name"=>$name, ":description"=>$description !== "" ? $description : null, ":id"=>$id]);
                $success = "Category updated successfully. The change is available in book registration.";
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO book_categories (category_name, description) VALUES (:name, :description)"
                );
                $stmt->execute([":name"=>$name, ":description"=>$description !== "" ? $description : null]);
                $success = "New book category added successfully. It is now available in book registration.";
            }
        } catch (PDOException $e) {
            error_log("[Book categories] ".$e->getMessage());
            $error = $e->getCode() === "23000"
                ? "A category with this name already exists."
                : "The category could not be saved. Please try again.";
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET["edit"]) && ctype_digit((string)$_GET["edit"])) {
    $editStmt = $conn->prepare("SELECT id, category_name, description FROM book_categories WHERE id = :id");
    $editStmt->execute([":id" => (int)$_GET["edit"]]);
    $editCategory = $editStmt->fetch() ?: null;
}

$listSql = "SELECT c.id, c.category_name, c.description, c.created_at,
                   COUNT(b.id) AS book_count
            FROM book_categories c
            LEFT JOIN books b ON b.category_id = c.id
            WHERE (:q = '' OR c.category_name LIKE :name_q OR c.description LIKE :description_q)
            GROUP BY c.id, c.category_name, c.description, c.created_at
            ORDER BY c.category_name ASC";
$listStmt = $conn->prepare($listSql);
$term = "%".$search."%";
$listStmt->execute([":q"=>$search, ":name_q"=>$term, ":description_q"=>$term]);
$categories = $listStmt->fetchAll();

$totalCategories = (int)$conn->query("SELECT COUNT(*) FROM book_categories")->fetchColumn();
$totalBooks = (int)$conn->query("SELECT COUNT(*) FROM books")->fetchColumn();
$categoriesInUse = (int)$conn->query("SELECT COUNT(DISTINCT category_id) FROM books")->fetchColumn();

$formName = $editCategory["category_name"] ?? "";
$formDescription = $editCategory["description"] ?? "";
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#090909">
<title>Book Categories | University Library Admin</title>
<style>
:root{--ink:#171717;--muted:#777;--line:#e8e6e1;--paper:#f4f3f0;--gold:#b18a50}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,Arial,sans-serif}
a{color:inherit}.shell{min-height:100vh;display:grid;grid-template-columns:245px minmax(0,1fr)}
.sidebar{background:#090909;color:#fff;padding:27px 18px;display:flex;flex-direction:column;min-height:100vh}
.brand{display:flex;align-items:center;gap:11px;text-decoration:none;padding:0 7px 27px;border-bottom:1px solid #292929}
.brand-mark{width:40px;height:40px;border-radius:50%;background:#fff;color:#111;display:grid;place-items:center;font-weight:900;font-size:12px}
.brand strong,.brand small{display:block}.brand strong{font-size:10px;letter-spacing:1.3px}.brand small{font-size:9px;color:#888;letter-spacing:2px;margin-top:5px}
.side-label{font-size:9px;color:#777;letter-spacing:2px;font-weight:800;padding:28px 10px 12px}
.nav{display:grid;gap:5px}.nav a{padding:12px 13px;color:#aaa;text-decoration:none;font-size:12px;border-radius:3px}.nav a:hover,.nav a.active{background:#242424;color:#fff}.nav a.active{box-shadow:inset 2px 0 #fff}
.side-bottom{margin-top:auto;padding:15px 10px 0;border-top:1px solid #292929}.side-bottom a{color:#aaa;text-decoration:none;font-size:11px}
.main{min-width:0}.topbar{height:72px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 4.5%}
.breadcrumb{font-size:10px;letter-spacing:1.2px;color:#888}.breadcrumb a{text-decoration:none;color:#444}
.account{font-size:11px;color:#555}.account strong{color:#222}
.content{max-width:1450px;margin:auto;padding:38px 4.5% 30px}
.eyebrow{font-size:9px;font-weight:800;letter-spacing:2.4px;color:var(--gold)}
.hero{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-bottom:28px}
h1{font:clamp(35px,4vw,48px) Georgia,serif;font-weight:400;margin:9px 0}
.subtitle{font-size:13px;line-height:1.7;color:#777;margin:0;max-width:620px}
.hero-note{font-size:9px;letter-spacing:1.5px;color:#888;border:1px solid #d9d6cf;padding:11px 13px;white-space:nowrap}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:13px;margin-bottom:20px}
.stat{background:#fff;border:1px solid var(--line);padding:18px 20px}
.stat span{font-size:9px;letter-spacing:1.5px;color:#888;font-weight:800}.stat strong{display:block;font:31px Georgia,serif;margin-top:8px}.stat small{display:block;color:#999;font-size:10px;margin-top:3px}
.columns{display:grid;grid-template-columns:minmax(280px,.75fr) minmax(0,1.5fr);gap:18px;align-items:start}
.panel{background:#fff;border:1px solid var(--line);box-shadow:0 10px 30px rgba(0,0,0,.025);min-width:0}
.panel-head{padding:22px 23px 17px;border-bottom:1px solid #eee}
.panel-head span{font-size:9px;letter-spacing:1.7px;color:#999;font-weight:800}
.panel-head h2{font:24px Georgia,serif;font-weight:400;margin:8px 0 4px}
.panel-head p{font-size:11px;color:#888;line-height:1.6;margin:0}
.form-body{padding:22px 23px 25px}
.notice{padding:12px 14px;margin-bottom:16px;font-size:12px;line-height:1.6;border:1px solid}
.notice.success{background:#eff5ef;border-color:#d8e7d7;color:#315c36}.notice.error{background:#fff0ed;border-color:#efd1ca;color:#8c3027}
.field{margin-bottom:17px}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:8px;color:#333}
input,textarea{width:100%;border:1px solid #dedcd6;background:#fff;padding:12px 13px;font:12px Arial;color:#222;outline:none;border-radius:0}
input{height:44px}textarea{resize:vertical;min-height:115px;line-height:1.6}
input:focus,textarea:focus{border-color:#9a794c;box-shadow:0 0 0 3px rgba(177,138,80,.1)}
.hint{font-size:10px;color:#999;line-height:1.5;margin:7px 0 0}
.actions{display:flex;gap:9px;align-items:center;margin-top:5px}
.primary{height:44px;padding:0 18px;background:#111;color:#fff;border:1px solid #111;font-size:10px;font-weight:800;letter-spacing:1px;cursor:pointer}
.primary:hover{background:#38332c}.cancel{font-size:11px;color:#777;text-decoration:none}
.list-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:22px 23px 16px}
.list-head h2{font:24px Georgia,serif;font-weight:400;margin:0}.count{font-size:9px;color:#888;letter-spacing:1px}
.search{display:flex;gap:8px;padding:0 23px 17px}.search input{flex:1;min-width:0}.search button{padding:0 15px;background:#f0efec;border:1px solid #dedcd6;font-size:10px;font-weight:800;letter-spacing:1px;cursor:pointer}
.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;text-align:left;min-width:650px}
th{padding:12px 14px;background:#f8f7f4;border-top:1px solid #eee;border-bottom:1px solid #eee;color:#888;font-size:9px;letter-spacing:1.2px}
td{padding:14px;border-bottom:1px solid #eee;font-size:11px;color:#555;vertical-align:top}
tbody tr:last-child td{border-bottom:0}.cat-name{font-size:12px;font-weight:700;color:#222}.cat-id{font-size:10px;color:#aaa}.description{max-width:260px;line-height:1.6;color:#777}.book-count{display:inline-block;background:#f0efec;padding:6px 8px;color:#444;font-size:10px}
.row-action{display:inline-block;font-size:10px;text-decoration:none;color:#765a35;border-bottom:1px solid #c9b99f;padding-bottom:3px}
.empty{padding:30px 20px;text-align:center;color:#888;font-size:12px}.footer{margin-top:28px;border-top:1px solid #ddd;padding:16px 0;display:flex;justify-content:space-between;gap:15px;color:#999;font-size:9px;letter-spacing:1px}
@media(max-width:1000px){.columns{grid-template-columns:1fr}.stats{grid-template-columns:repeat(3,1fr)}}
@media(max-width:650px){.shell{grid-template-columns:1fr}.sidebar{min-height:0;padding:15px 18px}.brand{padding:0 0 13px;border:0}.side-label,.side-bottom{display:none}.nav{display:flex;overflow:auto;padding-top:10px}.nav a{white-space:nowrap}.topbar{height:58px;padding:0 18px}.content{padding:27px 16px}.hero{align-items:flex-start;flex-direction:column}.hero-note{display:none}.stats{grid-template-columns:1fr 1fr;gap:8px}.stat{padding:15px}.stat:last-child{grid-column:1/-1}.panel-head,.form-body,.list-head{padding-left:17px;padding-right:17px}.search{padding-left:17px;padding-right:17px}.footer{flex-direction:column}}
</style>
</head>
<body>
<div class="shell">
<aside class="sidebar">
<a class="brand" href="dashboard.php"><span class="brand-mark">UL</span><span><strong>UNIVERSITY LIBRARY</strong><small>ADMINISTRATION</small></span></a>
<div class="side-label">ADMIN WORKSPACE</div>
<nav class="nav" aria-label="Admin navigation">
<a href="dashboard.php">▦ &nbsp; Overview</a><a href="users.php">♙ &nbsp; User management</a><a href="books.php">▤ &nbsp; Books catalogue</a><a href="book-copies.php">▥ &nbsp; Book copies</a><a class="active" href="book-categories.php">◫ &nbsp; Book categories</a><a href="departments/index.php">⌂ &nbsp; Departments</a>
</nav>
<div class="side-bottom"><a href="../index.php">← View public library</a></div>
</aside>
<div class="main">
<header class="topbar"><div class="breadcrumb"><a href="dashboard.php">ADMINISTRATION</a> / CATALOGUE / CATEGORIES</div><div class="account">Signed in as <strong><?=h($_SESSION["full_name"] ?? "Administrator")?></strong></div></header>
<main class="content">
<section class="hero"><div><div class="eyebrow">COLLECTION ORGANIZATION</div><h1>Book categories.</h1><p class="subtitle">Organize the library collection into clear subjects. Categories created here become available immediately when administrators register books.</p></div><div class="hero-note">LIVE DATABASE · ADMIN ACCESS</div></section>
<section class="stats" aria-label="Category statistics">
<div class="stat"><span>TOTAL CATEGORIES</span><strong><?=number_format($totalCategories)?></strong><small>Subjects in the catalogue</small></div>
<div class="stat"><span>CATEGORIES IN USE</span><strong><?=number_format($categoriesInUse)?></strong><small>Categories linked to books</small></div>
<div class="stat"><span>REGISTERED BOOK TITLES</span><strong><?=number_format($totalBooks)?></strong><small>Across all categories</small></div>
</section>
<div class="columns">
<section class="panel">
<div class="panel-head"><span><?= $editCategory ? "EDIT EXISTING SUBJECT" : "CREATE A NEW SUBJECT" ?></span><h2><?= $editCategory ? "Update category." : "Add a category." ?></h2><p><?= $editCategory ? "Update the category details. Existing books remain linked to this category." : "Create a subject category for organizing books in the library catalogue." ?></p></div>
<div class="form-body">
<?php if($success):?><div class="notice success" role="status"><?=h($success)?></div><?php endif;?>
<?php if($error):?><div class="notice error" role="alert"><?=h($error)?></div><?php endif;?>
<form method="post" action="book-categories.php<?= $editCategory ? "?edit=".(int)$editCategory["id"] : "" ?>">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>">
<input type="hidden" name="action" value="<?=$editCategory ? "update" : "create"?>">
<?php if($editCategory):?><input type="hidden" name="category_id" value="<?=(int)$editCategory["id"]?>"><?php endif;?>
<div class="field"><label for="category_name">Category name</label><input id="category_name" type="text" name="category_name" maxlength="100" value="<?=h($formName)?>" placeholder="e.g. Computer Science" required><p class="hint">Use a short, clear subject name (maximum 100 characters).</p></div>
<div class="field"><label for="description">Description <span style="font-weight:400;color:#999">(optional)</span></label><textarea id="description" name="description" maxlength="1000" placeholder="Describe the types of books that belong in this category..."><?=h($formDescription)?></textarea></div>
<div class="actions"><button class="primary" type="submit"><?=$editCategory ? "SAVE CATEGORY CHANGES" : "ADD CATEGORY"?> &nbsp; →</button><?php if($editCategory):?><a class="cancel" href="book-categories.php">Cancel</a><?php endif;?></div>
</form>
</div></section>
<section class="panel">
<div class="list-head"><h2>Existing categories</h2><span class="count"><?=count($categories)?> SHOWN</span></div>
<form class="search" method="get" action="book-categories.php"><input type="search" name="q" value="<?=h($search)?>" placeholder="Search category name or description" aria-label="Search categories"><button type="submit">SEARCH</button></form>
<div class="table-wrap">
<?php if($categories):?><table><thead><tr><th>ID</th><th>CATEGORY</th><th>DESCRIPTION</th><th>BOOKS</th><th>CREATED</th><th>ACTION</th></tr></thead><tbody>
<?php foreach($categories as $category):?><tr>
<td class="cat-id">#<?=(int)$category["id"]?></td><td><span class="cat-name"><?=h($category["category_name"])?></span></td>
<td class="description"><?=h($category["description"] ?: "No description provided.")?></td>
<td><span class="book-count"><?=number_format((int)$category["book_count"])?></span></td>
<td><?=h(date("d M Y",strtotime($category["created_at"])))?></td>
<td><a class="row-action" href="book-categories.php?edit=<?=(int)$category["id"]?>">EDIT</a></td>
</tr><?php endforeach;?></tbody></table>
<?php else:?><div class="empty"><?=$search!==""?"No categories match your search.":"No categories have been created yet."?></div><?php endif;?>
</div></section>
</div>
<footer class="footer"><a href="dashboard.php" style="text-decoration:none">← BACK TO ADMIN DASHBOARD</a><span>UNIVERSITY LIBRARY · CATALOGUE MANAGEMENT</span></footer>
</main></div></div>
</body></html>