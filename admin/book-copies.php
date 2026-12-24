<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("admin")) { http_response_code(403); exit("Access denied."); }
require_once __DIR__ . "/../config/db.php";
if (empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
function h($v): string { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
$error = ""; $success = ""; $q = trim($_GET["q"] ?? "");
$edit = null;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
 if (!isset($_POST["csrf_token"], $_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) { http_response_code(403); exit("Invalid request."); }
 $action = $_POST["action"] ?? "create"; $id = filter_input(INPUT_POST, "copy_id", FILTER_VALIDATE_INT);
 $accession = trim($_POST["accession_number"] ?? ""); $shelf = trim($_POST["shelf_location"] ?? "");
 try {
  if ($accession === "" || mb_strlen($accession)>50 || mb_strlen($shelf)>100) throw new RuntimeException("Enter an accession number (maximum 50 characters); shelf location is limited to 100 characters.");
  if ($action === "update" && $id) {
   $s = $conn->prepare("UPDATE book_copies SET accession_number=:a, shelf_location=:l WHERE id=:id");
   $s->execute([":a"=>$accession,":l"=>$shelf ?: null,":id"=>$id]);
   $success = "Copy details updated. Circulation status was preserved.";
  } else {
   $bookId = filter_input(INPUT_POST, "book_id", FILTER_VALIDATE_INT);
   $check = $conn->prepare("SELECT id FROM books WHERE id=:id"); $check->execute([":id"=>$bookId]);
   if (!$bookId || !$check->fetchColumn()) throw new RuntimeException("Select a valid registered book.");
   $s = $conn->prepare("INSERT INTO book_copies (book_id, accession_number, shelf_location) VALUES (:b,:a,:l)");
   $s->execute([":b"=>$bookId,":a"=>$accession,":l"=>$shelf ?: null]);
   $success = "Physical copy registered and available to the librarian circulation workflow.";
  }
 } catch (RuntimeException $e) { $error = $e->getMessage(); }
 catch (PDOException $e) { error_log("[Book copies] ".$e->getMessage()); $error = $e->getCode()==="23000" ? "That accession number is already registered." : "Unable to save the copy. Check the database."; }
}
if (isset($_GET["edit"]) && ctype_digit((string)$_GET["edit"])) { $s=$conn->prepare("SELECT id,accession_number,shelf_location FROM book_copies WHERE id=:id"); $s->execute([":id" => (int)$_GET["edit"]]); $edit=$s->fetch() ?: null; }
$books=$conn->query("SELECT id,title,author FROM books ORDER BY title")->fetchAll();
$term="%".$q."%";
$s=$conn->prepare("SELECT bc.id,bc.accession_number,bc.shelf_location,bc.status,bc.created_at,b.title,b.author FROM book_copies bc JOIN books b ON b.id=bc.book_id WHERE (:q='' OR b.title LIKE :t OR b.author LIKE :a OR bc.accession_number LIKE :n OR bc.shelf_location LIKE :l OR bc.status LIKE :st) ORDER BY bc.id DESC");
$s->execute([":q"=>$q,":t"=>$term,":a"=>$term,":n"=>$term,":l"=>$term,":st"=>$term]); $copies=$s->fetchAll();
$total=(int)$conn->query("SELECT COUNT(*) FROM book_copies")->fetchColumn();
$available=(int)$conn->query("SELECT COUNT(*) FROM book_copies WHERE status='available'")->fetchColumn();
$borrowed=(int)$conn->query("SELECT COUNT(*) FROM book_copies WHERE status='borrowed'")->fetchColumn();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Book Copies | University Library</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f3f0;color:#171717;font-family:Arial,sans-serif}.shell{display:grid;grid-template-columns:230px 1fr;min-height:100vh}.side{background:#090909;color:white;padding:25px 18px}.side h3{font-size:12px;letter-spacing:2px;margin:8px}.side a{display:block;color:#bbb;text-decoration:none;padding:13px 10px;font-size:12px}.side a.active,.side a:hover{background:#292929;color:white}.main{min-width:0}.top{background:white;padding:23px 4%;border-bottom:1px solid #e6e3dc;font-size:11px;color:#777}.content{max-width:1400px;margin:auto;padding:38px 4%}.kicker{color:#a17c47;font-size:10px;letter-spacing:2px;font-weight:bold}h1{font:44px Georgia;margin:10px 0}.lead{color:#777;font-size:13px;line-height:1.7}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:25px 0}.stat,.panel{background:white;border:1px solid #e7e4dd;padding:20px}.stat small{display:block;color:#888;font-size:10px;letter-spacing:1px}.stat strong{display:block;font:30px Georgia;margin-top:8px}.grid{display:grid;grid-template-columns:minmax(260px,.7fr) minmax(0,1.5fr);gap:16px}.panel h2{font:24px Georgia;margin:0 0 8px}.muted{color:#888;font-size:11px;line-height:1.6}.field{margin:18px 0}.field label{display:block;font-size:11px;font-weight:bold;margin-bottom:8px}input,select{width:100%;height:43px;padding:10px;border:1px solid #ddd;background:white}button{background:#111;color:white;border:0;padding:14px 18px;font-size:10px;font-weight:bold;letter-spacing:1px;cursor:pointer}.notice{padding:12px;margin:12px 0;font-size:12px}.ok{background:#edf5ed;color:#315c36}.err{background:#fff0ed;color:#8c3027}.search{display:flex;gap:8px;margin:15px 0}.search input{flex:1}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:700px}th,td{text-align:left;padding:13px;border-bottom:1px solid #eee;font-size:11px}th{background:#f8f7f4;color:#888;font-size:9px;letter-spacing:1px}.pill{padding:6px 8px;background:#eee;font-size:9px;text-transform:uppercase}.available{background:#edf5ed;color:#32623a}.borrowed{background:#fff4e6;color:#8a5a19}.edit{color:#87683e;font-size:10px}.foot{margin-top:25px;color:#888;font-size:10px}@media(max-width:900px){.grid{grid-template-columns:1fr}}@media(max-width:650px){.shell{grid-template-columns:1fr}.side{padding:12px}.side a{display:inline-block}.content{padding:24px 14px}.stats{grid-template-columns:1fr}.grid{grid-template-columns:1fr}}
</style></head><body><div class="shell"><aside class="side"><h3>UNIVERSITY LIBRARY</h3><a href="dashboard.php">Overview</a><a href="users.php">User management</a><a href="books.php">Books catalogue</a><a class="active" href="book-copies.php">Book copies</a><a href="book-categories.php">Book categories</a><a href="departments/index.php">Departments</a></aside>
<div class="main"><header class="top">ADMINISTRATION / CATALOGUE / PHYSICAL COPIES</header><main class="content"><div class="kicker">COLLECTION INVENTORY · ADMIN ACCESS</div><h1>Book copies.</h1><p class="lead">Register and track each physical copy. Accession numbers identify individual items used by the librarian issue and return workflows.</p>
<section class="stats"><div class="stat"><small>TOTAL PHYSICAL COPIES</small><strong><?=number_format($total)?></strong></div><div class="stat"><small>AVAILABLE TO ISSUE</small><strong><?=number_format($available)?></strong></div><div class="stat"><small>CURRENTLY BORROWED</small><strong><?=number_format($borrowed)?></strong></div></section>
<div class="grid"><section class="panel"><h2><?=$edit?"Edit copy details":"Register a book copy"?></h2><p class="muted">Choose a registered title and assign a unique accession number. The issue/return process controls circulation status.</p>
<?php if($success):?><div class="notice ok"><?=h($success)?></div><?php endif;?><?php if($error):?><div class="notice err"><?=h($error)?></div><?php endif;?>
<form method="post" action="book-copies.php<?=$edit?"?edit=".(int)$edit["id"]:""?>"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>">
<?php if($edit):?><input type="hidden" name="action" value="update"><input type="hidden" name="copy_id" value="<?=(int)$edit["id"]?>"><?php else:?><input type="hidden" name="action" value="create"><div class="field"><label for="book_id">Select book</label><select id="book_id" name="book_id" required><option value="">Choose a registered book</option><?php foreach($books as $b):?><option value="<?=(int)$b["id"]?>"><?=h($b["title"])?> — <?=h($b["author"])?></option><?php endforeach;?></select></div><?php endif;?>
<div class="field"><label for="accession_number">Accession number</label><input id="accession_number" name="accession_number" maxlength="50" value="<?=h($edit["accession_number"]??"")?>" placeholder="e.g. LIB-BOOK-001" required></div><div class="field"><label for="shelf_location">Shelf location</label><input id="shelf_location" name="shelf_location" maxlength="100" value="<?=h($edit["shelf_location"]??"")?>" placeholder="e.g. A-01"></div><button type="submit"><?=$edit?"SAVE COPY DETAILS":"REGISTER BOOK COPY"?></button><?php if($edit):?> <a class="edit" href="book-copies.php">Cancel</a><?php endif;?></form></section>
<section class="panel"><h2>Registered copies</h2><p class="muted"><?=count($copies)?> records shown · Search title, author, accession, shelf, or status.</p><form class="search" method="get"><input name="q" value="<?=h($q)?>" placeholder="Search copies"><button>SEARCH</button></form><div class="tablewrap"><?php if($copies):?><table><thead><tr><th>ID</th><th>BOOK / AUTHOR</th><th>ACCESSION</th><th>SHELF</th><th>STATUS</th><th>CREATED</th><th>ACTION</th></tr></thead><tbody><?php foreach($copies as $c):?><tr><td>#<?=(int)$c["id"]?></td><td><strong><?=h($c["title"])?></strong><div class="muted"><?=h($c["author"])?></div></td><td><?=h($c["accession_number"])?></td><td><?=h($c["shelf_location"]?: "Not assigned")?></td><td><span class="pill <?=h($c["status"])?>"><?=h($c["status"])?></span></td><td><?=h($c["created_at"])?></td><td><a class="edit" href="book-copies.php?edit=<?=(int)$c["id"]?>">EDIT</a></td></tr><?php endforeach;?></tbody></table><?php else:?><p class="muted">No copies match your search.</p><?php endif;?></div></section></div><div class="foot"><a href="dashboard.php">← Back to Admin Dashboard</a></div></main></div></div></body></html>