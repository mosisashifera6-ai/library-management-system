<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("admin")) { http_response_code(403); exit("Access denied. Administrators only."); }
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
function bookH($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }

$error = "";
$success = "";
$q = trim($_GET["q"] ?? "");
$editing = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"], $_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
        http_response_code(403); exit("Invalid request. Reload the page and try again.");
    }

    $action = $_POST["action"] ?? "create";
    $id = filter_input(INPUT_POST, "book_id", FILTER_VALIDATE_INT);
    $categoryId = filter_input(INPUT_POST, "category_id", FILTER_VALIDATE_INT);
    $title = trim($_POST["title"] ?? "");
    $author = trim($_POST["author"] ?? "");
    $isbn = trim($_POST["isbn"] ?? "");
    $publisher = trim($_POST["publisher"] ?? "");
    $year = trim($_POST["publication_year"] ?? "");
    $edition = trim($_POST["edition"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if (!$categoryId || $title === "" || $author === "") {
        $error = "Choose a category and enter the book title and author.";
    } elseif (mb_strlen($title) > 200 || mb_strlen($author) > 150 ||
        mb_strlen($isbn) > 30 || mb_strlen($publisher) > 150 ||
        mb_strlen($edition) > 50 || mb_strlen($description) > 5000) {
        $error = "One or more fields exceed their allowed character limit.";
    } elseif ($year !== "" && (!preg_match('/^\d{4}$/', $year) || (int)$year < 1000 || (int)$year > 2155)) {
        $error = "Enter a valid four-digit publication year.";
    } else {
        try {
            $categoryCheck = $conn->prepare("SELECT id FROM book_categories WHERE id=:id");
            $categoryCheck->execute([":id" => $categoryId]);
            if (!$categoryCheck->fetchColumn()) {
                throw new RuntimeException("The selected category does not exist. Refresh and select a valid category.");
            }

            $values = [
                ":category_id" => $categoryId,
                ":title" => $title,
                ":author" => $author,
                ":isbn" => $isbn !== "" ? $isbn : null,
                ":publisher" => $publisher !== "" ? $publisher : null,
                ":publication_year" => $year !== "" ? (int)$year : null,
                ":edition" => $edition !== "" ? $edition : null,
                ":description" => $description !== "" ? $description : null
            ];

            if ($action === "update") {
                if (!$id) { throw new RuntimeException("Select a valid book to update."); }
                $values[":id"] = $id;
                $stmt = $conn->prepare(
                    "UPDATE books SET category_id=:category_id, title=:title, author=:author,
                     isbn=:isbn, publisher=:publisher, publication_year=:publication_year,
                     edition=:edition, description=:description WHERE id=:id"
                );
                $stmt->execute($values);
                $success = "Book details updated. Existing physical copies and loan records remain linked.";
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO books (category_id,title,author,isbn,publisher,publication_year,edition,description)
                     VALUES (:category_id,:title,:author,:isbn,:publisher,:publication_year,:edition,:description)"
                );
                $stmt->execute($values);
                $success = "Book title registered. You can now add its physical copies in Book Copies.";
            }
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        } catch (PDOException $e) {
            error_log("[Book catalogue] " . $e->getMessage());
            $error = $e->getCode() === "23000"
                ? "This ISBN or book record conflicts with an existing database record. Check the ISBN and try again."
                : "The book could not be saved. Check the database connection and try again.";
        }
    }
}

if (isset($_GET["edit"]) && ctype_digit((string)$_GET["edit"])) {
    $stmt = $conn->prepare("SELECT id,category_id,title,author,isbn,publisher,publication_year,edition,description FROM books WHERE id=:id");
    $stmt->execute([":id" => (int)$_GET["edit"]]);
    $editing = $stmt->fetch() ?: null;
}

$categories = $conn->query("SELECT id,category_name FROM book_categories ORDER BY category_name")->fetchAll();
$term = "%" . $q . "%";
$list = $conn->prepare(
    "SELECT b.id,b.title,b.author,b.isbn,b.publisher,b.publication_year,b.edition,b.created_at,
            c.category_name,COUNT(bc.id) AS total_copies,
            SUM(CASE WHEN bc.status='available' THEN 1 ELSE 0 END) AS available_copies
     FROM books b
     INNER JOIN book_categories c ON c.id=b.category_id
     LEFT JOIN book_copies bc ON bc.book_id=b.id
     WHERE (:q='' OR b.title LIKE :title_q OR b.author LIKE :author_q OR b.isbn LIKE :isbn_q OR c.category_name LIKE :category_q)
     GROUP BY b.id,b.title,b.author,b.isbn,b.publisher,b.publication_year,b.edition,b.created_at,c.category_name
     ORDER BY b.id DESC"
);
$list->execute([":q"=>$q,":title_q"=>$term,":author_q"=>$term,":isbn_q"=>$term,":category_q"=>$term]);
$books = $list->fetchAll();

$totalBooks = (int)$conn->query("SELECT COUNT(*) FROM books")->fetchColumn();
$totalCopies = (int)$conn->query("SELECT COUNT(*) FROM book_copies")->fetchColumn();
$totalCategories = (int)$conn->query("SELECT COUNT(*) FROM book_categories")->fetchColumn();

$form = $editing ?: ["category_id"=>"","title"=>"","author"=>"","isbn"=>"","publisher"=>"","publication_year"=>"","edition"=>"","description"=>""];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#090909">
<title>Books Catalogue | University Library Admin</title>
<style>
:root{--ink:#171717;--muted:#777;--line:#e8e6e1;--paper:#f4f3f0;--gold:#b18a50}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,Arial,sans-serif}a{color:inherit}
.shell{min-height:100vh;display:grid;grid-template-columns:245px minmax(0,1fr)}.sidebar{background:#090909;color:#fff;padding:27px 18px;display:flex;flex-direction:column;min-height:100vh}
.brand{display:flex;align-items:center;gap:11px;text-decoration:none;padding:0 7px 27px;border-bottom:1px solid #292929}.brand-mark{width:40px;height:40px;border-radius:50%;background:#fff;color:#111;display:grid;place-items:center;font-weight:900;font-size:12px}.brand strong,.brand small{display:block}.brand strong{font-size:10px;letter-spacing:1.3px}.brand small{font-size:9px;color:#888;letter-spacing:2px;margin-top:5px}
.side-label{font-size:9px;color:#777;letter-spacing:2px;font-weight:800;padding:28px 10px 12px}.nav{display:grid;gap:5px}.nav a{padding:12px 13px;color:#aaa;text-decoration:none;font-size:12px;border-radius:3px}.nav a:hover,.nav a.active{background:#242424;color:#fff}.nav a.active{box-shadow:inset 2px 0 #fff}.side-bottom{margin-top:auto;padding:15px 10px 0;border-top:1px solid #292929}.side-bottom a{color:#aaa;text-decoration:none;font-size:11px}
.main{min-width:0}.topbar{height:72px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 4.5%}.breadcrumb{font-size:10px;letter-spacing:1.2px;color:#888}.breadcrumb a{text-decoration:none;color:#444}.account{font-size:11px;color:#555}.account strong{color:#222}
.content{max-width:1500px;margin:auto;padding:38px 4.5% 30px}.eyebrow{font-size:9px;font-weight:800;letter-spacing:2.4px;color:var(--gold)}.hero{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-bottom:28px}h1{font:clamp(35px,4vw,48px) Georgia,serif;font-weight:400;margin:9px 0}.subtitle{font-size:13px;line-height:1.7;color:#777;margin:0;max-width:680px}.hero-note{font-size:9px;letter-spacing:1.5px;color:#888;border:1px solid #d9d6cf;padding:11px 13px;white-space:nowrap}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:13px;margin-bottom:20px}.stat{background:#fff;border:1px solid var(--line);padding:18px 20px}.stat span{font-size:9px;letter-spacing:1.5px;color:#888;font-weight:800}.stat strong{display:block;font:31px Georgia,serif;margin-top:8px}.stat small{display:block;color:#999;font-size:10px;margin-top:3px}
.columns{display:grid;grid-template-columns:minmax(280px,.78fr) minmax(0,1.6fr);gap:18px;align-items:start}.panel{background:#fff;border:1px solid var(--line);box-shadow:0 10px 30px rgba(0,0,0,.025);min-width:0}.panel-head{padding:22px 23px 17px;border-bottom:1px solid #eee}.panel-head span{font-size:9px;letter-spacing:1.7px;color:#999;font-weight:800}.panel-head h2{font:24px Georgia,serif;font-weight:400;margin:8px 0 4px}.panel-head p{font-size:11px;color:#888;line-height:1.6;margin:0}.form-body{padding:22px 23px 25px}
.notice{padding:12px 14px;margin-bottom:16px;font-size:12px;line-height:1.6;border:1px solid}.success{background:#eff5ef;border-color:#d8e7d7;color:#315c36}.error{background:#fff0ed;border-color:#efd1ca;color:#8c3027}
.field{margin-bottom:15px}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:8px;color:#333}input,select,textarea{width:100%;border:1px solid #dedcd6;background:#fff;padding:12px 13px;font:12px Arial;color:#222;outline:none;border-radius:0}input,select{height:44px}textarea{resize:vertical;min-height:90px;line-height:1.6}input:focus,select:focus,textarea:focus{border-color:#9a794c;box-shadow:0 0 0 3px rgba(177,138,80,.1)}.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.hint{font-size:10px;color:#999;line-height:1.5;margin:7px 0 0}.actions{display:flex;gap:10px;align-items:center;margin-top:7px}.primary{height:44px;padding:0 18px;background:#111;color:#fff;border:1px solid #111;font-size:10px;font-weight:800;letter-spacing:1px;cursor:pointer}.primary:hover{background:#38332c}.cancel{font-size:11px;color:#777;text-decoration:none}
.list-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:22px 23px 16px}.list-head h2{font:24px Georgia,serif;font-weight:400;margin:0}.count{font-size:9px;color:#888;letter-spacing:1px}.search{display:flex;gap:8px;padding:0 23px 17px}.search input{flex:1;min-width:0}.search button{padding:0 15px;background:#f0efec;border:1px solid #dedcd6;font-size:10px;font-weight:800;letter-spacing:1px;cursor:pointer}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;text-align:left;min-width:790px}th{padding:12px 14px;background:#f8f7f4;border-top:1px solid #eee;border-bottom:1px solid #eee;color:#888;font-size:9px;letter-spacing:1.2px}td{padding:14px;border-bottom:1px solid #eee;font-size:11px;color:#555;vertical-align:top}tbody tr:last-child td{border-bottom:0}.book-title{font-size:12px;font-weight:700;color:#222}.book-meta{font-size:10px;color:#999;margin-top:5px;line-height:1.5}.category{display:inline-block;background:#f0efec;padding:6px 8px;color:#555;font-size:10px}.availability{font-size:10px;color:#555;line-height:1.7}.edit{display:inline-block;font-size:10px;text-decoration:none;color:#765a35;border-bottom:1px solid #c9b99f;padding-bottom:3px}.empty{padding:30px 20px;text-align:center;color:#888;font-size:12px}.footer{margin-top:28px;border-top:1px solid #ddd;padding:16px 0;display:flex;justify-content:space-between;gap:15px;color:#999;font-size:9px;letter-spacing:1px}
@media(max-width:1050px){.columns{grid-template-columns:1fr}}@media(max-width:650px){.shell{grid-template-columns:1fr}.sidebar{min-height:0;padding:15px 18px}.brand{padding:0 0 13px;border:0}.side-label,.side-bottom{display:none}.nav{display:flex;overflow:auto;padding-top:10px}.nav a{white-space:nowrap}.topbar{height:58px;padding:0 18px}.content{padding:27px 16px}.hero{align-items:flex-start;flex-direction:column}.hero-note{display:none}.stats{grid-template-columns:1fr 1fr;gap:8px}.stat{padding:15px}.stat:last-child{grid-column:1/-1}.panel-head,.form-body,.list-head{padding-left:17px;padding-right:17px}.search{padding-left:17px;padding-right:17px}.field-grid{grid-template-columns:1fr}.footer{flex-direction:column}}
</style>
</head>
<body>
<div class="shell">
<aside class="sidebar">
<a class="brand" href="dashboard.php"><span class="brand-mark">UL</span><span><strong>UNIVERSITY LIBRARY</strong><small>ADMINISTRATION</small></span></a>
<div class="side-label">ADMIN WORKSPACE</div>
<nav class="nav" aria-label="Admin navigation">
<a href="dashboard.php">▦ &nbsp; Overview</a><a href="users.php">♙ &nbsp; User management</a><a class="active" href="books.php">▤ &nbsp; Books catalogue</a><a href="book-copies.php">▥ &nbsp; Book copies</a><a href="book-categories.php">◫ &nbsp; Book categories</a><a href="departments/index.php">⌂ &nbsp; Departments</a>
</nav><div class="side-bottom"><a href="../index.php">← View public library</a></div>
</aside>
<div class="main">
<header class="topbar"><div class="breadcrumb"><a href="dashboard.php">ADMINISTRATION</a> / COLLECTION / BOOKS CATALOGUE</div><div class="account">Signed in as <strong><?=bookH($_SESSION["full_name"] ?? "Administrator")?></strong></div></header>
<main class="content">
<section class="hero"><div><div class="eyebrow">LIBRARY COLLECTION · TITLE MANAGEMENT</div><h1>Books catalogue.</h1><p class="subtitle">Create and maintain book title records. Categories organize the collection; physical copies are registered separately and then made available to the librarian circulation workflow.</p></div><div class="hero-note">LIVE DATABASE · ADMIN ACCESS</div></section>
<section class="stats">
<div class="stat"><span>REGISTERED TITLES</span><strong><?=number_format($totalBooks)?></strong><small>Distinct book records</small></div>
<div class="stat"><span>PHYSICAL COPIES</span><strong><?=number_format($totalCopies)?></strong><small>Managed in Book Copies</small></div>
<div class="stat"><span>BOOK CATEGORIES</span><strong><?=number_format($totalCategories)?></strong><small>Available classification groups</small></div>
</section>
<div class="columns">
<section class="panel">
<div class="panel-head"><span>CATALOGUE RECORD</span><h2><?=$editing ? "Edit book details" : "Register a new title"?></h2><p>Required fields are marked. Save a title before registering its physical copies.</p></div>
<div class="form-body">
<?php if($success):?><div class="notice success"><?=bookH($success)?></div><?php endif;?>
<?php if($error):?><div class="notice error"><?=bookH($error)?></div><?php endif;?>
<?php if(!$categories):?><div class="notice error">No categories exist yet. Create a category before registering a book.</div><?php endif;?>
<form method="post" action="books.php<?=$editing ? "?edit=".(int)$editing["id"] : ""?>">
<input type="hidden" name="csrf_token" value="<?=bookH($_SESSION["csrf_token"])?>">
<input type="hidden" name="action" value="<?=$editing ? "update" : "create"?>">
<?php if($editing):?><input type="hidden" name="book_id" value="<?=(int)$editing["id"]?>"><?php endif;?>
<div class="field"><label for="title">Book title *</label><input id="title" name="title" maxlength="200" required value="<?=bookH($form["title"])?>" placeholder="e.g. Introduction to Algorithms"></div>
<div class="field"><label for="author">Author *</label><input id="author" name="author" maxlength="150" required value="<?=bookH($form["author"])?>" placeholder="Author full name"></div>
<div class="field"><label for="category_id">Book category *</label><select id="category_id" name="category_id" required><option value="">Select a category</option><?php foreach($categories as $c):?><option value="<?=(int)$c["id"]?>" <?=(int)$form["category_id"]===(int)$c["id"]?"selected":""?>><?=bookH($c["category_name"])?></option><?php endforeach;?></select><p class="hint">Manage classification groups in Book Categories.</p></div>
<div class="field-grid">
<div class="field"><label for="isbn">ISBN</label><input id="isbn" name="isbn" maxlength="30" value="<?=bookH($form["isbn"])?>" placeholder="ISBN number"></div>
<div class="field"><label for="publication_year">Publication year</label><input id="publication_year" type="number" name="publication_year" min="1000" max="2155" value="<?=bookH($form["publication_year"])?>" placeholder="e.g. 2024"></div>
</div>
<div class="field-grid">
<div class="field"><label for="publisher">Publisher</label><input id="publisher" name="publisher" maxlength="150" value="<?=bookH($form["publisher"])?>" placeholder="Publisher name"></div>
<div class="field"><label for="edition">Edition</label><input id="edition" name="edition" maxlength="50" value="<?=bookH($form["edition"])?>" placeholder="e.g. 3rd edition"></div>
</div>
<div class="field"><label for="description">Description</label><textarea id="description" name="description" maxlength="5000" placeholder="Short description or notes about this title"><?=bookH($form["description"])?></textarea></div>
<div class="actions"><button class="primary" type="submit" <?=$categories ? "" : "disabled"?>><?=$editing ? "SAVE BOOK CHANGES" : "REGISTER BOOK TITLE"?></button><?php if($editing):?><a class="cancel" href="books.php">Cancel edit</a><?php endif;?></div>
</form>
</div></section>
<section class="panel">
<div class="list-head"><h2>Registered titles</h2><span class="count"><?=count($books)?> RESULTS</span></div>
<form class="search" method="get" action="books.php"><input type="search" name="q" value="<?=bookH($q)?>" placeholder="Search title, author, ISBN, or category"><button type="submit">SEARCH</button></form>
<div class="table-wrap">
<?php if($books):?><table><thead><tr><th>BOOK / AUTHOR</th><th>CATEGORY</th><th>ISBN</th><th>PHYSICAL COPIES</th><th>ADDED</th><th></th></tr></thead><tbody>
<?php foreach($books as $b):?><tr>
<td><div class="book-title"><?=bookH($b["title"])?></div><div class="book-meta">by <?=bookH($b["author"])?><br><?=bookH($b["publisher"] ?? "Publisher not listed")?> · <?=bookH($b["publication_year"] ?? "Year n/a")?></div></td>
<td><span class="category"><?=bookH($b["category_name"])?></span></td><td><?=bookH($b["isbn"] ?? "—")?></td>
<td><div class="availability"><strong><?=(int)$b["total_copies"]?></strong> total<br><?=(int)$b["available_copies"]?> available</div></td>
<td><?=bookH($b["created_at"] ?? "—")?></td><td><a class="edit" href="books.php?edit=<?=(int)$b["id"]?>">EDIT</a></td>
</tr><?php endforeach;?></tbody></table><?php else:?><div class="empty">No book titles found. Register a title or change your search.</div><?php endif;?>
</div></section>
</div>
<footer class="footer"><span>UNIVERSITY LIBRARY · CATALOGUE MANAGEMENT</span><span>ADMINISTRATION WORKSPACE</span></footer>
</main></div></div>
</body></html>
