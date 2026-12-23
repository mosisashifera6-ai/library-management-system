<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("student")) { http_response_code(403); exit("Access denied."); }
require_once __DIR__ . "/../config/db.php";
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
$q = trim($_GET["q"] ?? "");
$categoryId = filter_input(INPUT_GET, "category", FILTER_VALIDATE_INT);
$categories = $conn->query("SELECT id, category_name FROM book_categories ORDER BY category_name")->fetchAll();
$sql = "SELECT b.id,b.title,b.author,b.isbn,b.publisher,b.publication_year,c.category_name,
        COUNT(bc.id) total_copies,
        SUM(CASE WHEN bc.status='available' THEN 1 ELSE 0 END) available_copies
        FROM books b INNER JOIN book_categories c ON c.id=b.category_id
        LEFT JOIN book_copies bc ON bc.book_id=b.id
        WHERE (:q='' OR b.title LIKE :tq OR b.author LIKE :aq OR b.isbn LIKE :iq)
        AND (:cat_null IS NULL OR b.category_id=:cat_filter)
        GROUP BY b.id,b.title,b.author,b.isbn,b.publisher,b.publication_year,c.category_name
        ORDER BY b.title";
$stmt=$conn->prepare($sql); $term="%".$q."%";
$stmt->execute([":q"=>$q,":tq"=>$term,":aq"=>$term,":iq"=>$term,":cat_null"=>$categoryId?:null,":cat_filter"=>$categoryId?:null]);
$books=$stmt->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Search Books | University Library</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f4f1;color:#171717;font-family:Arial,sans-serif}header{background:#111;color:#fff;padding:20px 5%;display:flex;justify-content:space-between;align-items:center}.brand{color:white;text-decoration:none;font-weight:bold;letter-spacing:2px}.brand small{display:block;color:#aaa;font-size:9px;margin-top:5px}nav a{color:white;text-decoration:none;margin-left:20px;font-size:13px}main{max-width:1150px;margin:55px auto;padding:0 22px}.eyebrow{font-size:11px;letter-spacing:3px;color:#a77e43;font-weight:bold}h1{font:48px Georgia,serif;font-weight:normal;margin:14px 0}.lead{color:#777;margin-bottom:30px}.search{display:grid;grid-template-columns:1fr 230px auto;gap:12px;background:white;padding:20px;border:1px solid #e6e3de}input,select{padding:15px;border:1px solid #e4e1dc;background:white;font-size:14px;min-width:0}button{background:#151515;color:white;border:0;padding:0 24px;cursor:pointer;font-weight:bold}.count{color:#777;font-size:13px;margin:25px 0 14px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.book{background:#fff;border:1px solid #e6e3de;padding:24px;display:flex;gap:18px}.cover{width:60px;height:92px;flex:none;background:linear-gradient(145deg,#222,#555);color:#d8c19b;display:grid;place-items:center;font:25px Georgia;box-shadow:5px 5px 0 #ddd}.book h2{font:23px Georgia;margin:0 0 8px}.muted{color:#777;font-size:14px}.meta{font-size:12px;color:#777;line-height:1.8;margin-top:12px}.status{display:inline-block;margin-top:10px;padding:7px 9px;background:#edf5ed;color:#28633b;font-size:10px;letter-spacing:1px}.none{background:#f8eded;color:#984848}.empty{background:white;padding:35px;text-align:center;color:#777;grid-column:1/-1}.back{display:inline-block;margin:30px 0;color:#333}@media(max-width:700px){.search,.grid{grid-template-columns:1fr}.search button{padding:15px}h1{font-size:38px}}
</style></head><body>
<header><a class="brand" href="../index.php">UNIVERSITY LIBRARY<small>STUDENT CATALOGUE</small></a><nav><a href="dashboard.php">Dashboard</a><a href="../auth/logout.php">Sign out</a></nav></header>
<main><div class="eyebrow">DISCOVER THE COLLECTION</div><h1>Find your next book.</h1><p class="lead">Search by title, author, ISBN, or category. Availability comes directly from the library database.</p>
<form class="search" method="get"><input type="search" name="q" value="<?=e($q)?>" placeholder="Search title, author, or ISBN..."><select name="category"><option value="">All categories</option><?php foreach($categories as $c):?><option value="<?=e($c["id"])?>" <?=$categoryId===(int)$c["id"]?"selected":""?>><?=e($c["category_name"])?></option><?php endforeach;?></select><button>SEARCH BOOKS</button></form>
<div class="count"><?=count($books)?> book title(s) found</div><section class="grid">
<?php if(!$books):?><div class="empty">No matching books found. Try a different search.</div><?php else:foreach($books as $b):$available=(int)$b["available_copies"];?>
<article class="book"><div class="cover">B</div><div><h2><?=e($b["title"])?></h2><div class="muted">by <?=e($b["author"])?></div><div class="meta"><?=e($b["category_name"])?> · <?=e($b["publication_year"]??"Year not listed")?><br>ISBN: <?=e($b["isbn"]??"Not provided")?><br>Total copies: <?= (int)$b["total_copies"] ?></div><span class="status <?=$available<1?"none":""?>"><?=$available>0?$available." AVAILABLE":"CURRENTLY UNAVAILABLE"?></span></div></article>
<?php endforeach;endif;?></section><a class="back" href="dashboard.php">← Back to student dashboard</a></main></body></html>