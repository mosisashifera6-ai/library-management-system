<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("librarian")) { http_response_code(403); exit("Access denied. Librarians only."); }
require_once __DIR__ . "/../config/db.php";
if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
function h($v): string { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
$error = ""; $success = ""; $search = trim($_GET["q"] ?? "");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"], $_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
        http_response_code(403); exit("Invalid request.");
    }
    $loanId = filter_input(INPUT_POST, "loan_id", FILTER_VALIDATE_INT);
    if (!$loanId) { $error = "Invalid loan record."; }
    else {
        try {
            $conn->beginTransaction();
            $stmt = $conn->prepare("SELECT id, copy_id, status FROM book_loans WHERE id = :id FOR UPDATE");
            $stmt->execute([":id" => $loanId]); $loan = $stmt->fetch();
            if (!$loan || !in_array($loan["status"], ["borrowed", "overdue"], true)) {
                throw new RuntimeException("This loan is not active or has already been returned.");
            }
            $copyStmt = $conn->prepare("SELECT id, status FROM book_copies WHERE id = :id FOR UPDATE");
            $copyStmt->execute([":id" => $loan["copy_id"]]); $copy = $copyStmt->fetch();
            if (!$copy || $copy["status"] !== "borrowed") {
                throw new RuntimeException("The linked copy is not marked as borrowed. Check its record before continuing.");
            }
            $updateLoan = $conn->prepare("UPDATE book_loans SET status = 'returned', return_date = CURDATE() WHERE id = :id AND status IN ('borrowed','overdue')");
            $updateLoan->execute([":id" => $loanId]);
            if ($updateLoan->rowCount() !== 1) { throw new RuntimeException("Could not update the loan record."); }
            $updateCopy = $conn->prepare("UPDATE book_copies SET status = 'available' WHERE id = :id AND status = 'borrowed'");
            $updateCopy->execute([":id" => $loan["copy_id"]]);
            if ($updateCopy->rowCount() !== 1) { throw new RuntimeException("Could not update the book copy."); }
            $conn->commit();
            $success = "Return recorded. The book copy is available again in the catalogue.";
        } catch (Throwable $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            error_log("[Librarian return] ".$e->getMessage());
            $error = $e instanceof RuntimeException ? $e->getMessage() : "Unable to record this return.";
        }
    }
}
$sql = "SELECT bl.id, bl.issue_date, bl.due_date, bl.status, u.full_name student_name,
               b.title book_title, bc.accession_number, bc.shelf_location
        FROM book_loans bl
        INNER JOIN student_profiles sp ON sp.id=bl.student_id
        INNER JOIN users u ON u.id=sp.user_id
        INNER JOIN book_copies bc ON bc.id=bl.copy_id
        INNER JOIN books b ON b.id=bc.book_id
        WHERE bl.status IN ('borrowed','overdue')
          AND (:q='' OR u.full_name LIKE :student_q OR b.title LIKE :title_q OR bc.accession_number LIKE :accession_q)
        ORDER BY bl.due_date ASC, bl.id DESC";
$list = $conn->prepare($sql); $term = "%".$search."%";
$list->execute([":q"=>$search,":student_q"=>$term,":title_q"=>$term,":accession_q"=>$term]);
$loans = $list->fetchAll();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Book Returns | University Library</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f4f1;color:#171717;font-family:Arial,sans-serif}header{background:#111;color:#fff;padding:20px 5%;display:flex;justify-content:space-between;align-items:center}.brand{color:white;text-decoration:none;font-weight:bold;letter-spacing:2px}.brand small{display:block;color:#aaa;font-size:9px;margin-top:5px}nav a{color:white;text-decoration:none;margin-left:20px;font-size:13px}main{max-width:1180px;margin:45px auto;padding:0 22px}.kicker{font-size:11px;letter-spacing:3px;color:#a77e43;font-weight:bold}h1{font:46px Georgia,serif;font-weight:normal;margin:12px 0}.lead{color:#777;margin-bottom:28px}.notice{padding:14px 18px;margin:18px 0;background:#edf5ed;color:#28633b}.error{background:#f8eeee;color:#934343}.toolbar{display:flex;gap:10px;margin:25px 0}.toolbar input{flex:1;min-width:0;padding:14px;border:1px solid #e3e0da;background:#fff}.toolbar button,.return-btn{border:0;background:#171717;color:white;padding:13px 20px;cursor:pointer}.table-wrap{overflow-x:auto;background:#fff;border:1px solid #e6e3de}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:16px;border-bottom:1px solid #eee;font-size:13px}th{font-size:10px;letter-spacing:1.2px;color:#777;background:#faf9f7}td strong{display:block}td small{display:block;color:#888;margin-top:5px}.overdue{color:#a33}.due{color:#87602c}.empty{padding:35px;text-align:center;color:#777}.return-form{margin:0}.return-btn{font-size:11px;letter-spacing:.5px}.back{display:inline-block;margin:25px 0;color:#333}
</style></head><body><header><a class="brand" href="dashboard.php">UNIVERSITY LIBRARY<small>LIBRARIAN WORKSPACE</small></a><nav><a href="dashboard.php">Dashboard</a><a href="issue-book.php">Issue a book</a></nav></header>
<main><div class="kicker">CIRCULATION MANAGEMENT</div><h1>Receive book returns.</h1><p class="lead">Find an active loan, confirm the physical book has been returned, and record the return in the database.</p>
<?php if($success):?><div class="notice"><?=h($success)?></div><?php endif;?><?php if($error):?><div class="notice error"><?=h($error)?></div><?php endif;?>
<form class="toolbar" method="get"><input name="q" value="<?=h($search)?>" placeholder="Search student, book title, or accession number"><button>SEARCH LOANS</button></form>
<div class="table-wrap"><?php if($loans):?><table><thead><tr><th>BOOK / ACCESSION</th><th>STUDENT</th><th>ISSUED</th><th>DUE DATE</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody>
<?php foreach($loans as $loan):$late=($loan["status"]==="overdue"||$loan["due_date"]<date("Y-m-d"));?><tr><td><strong><?=h($loan["book_title"])?></strong><small><?=h($loan["accession_number"])?> · Shelf <?=h($loan["shelf_location"]?: "N/A")?></small></td><td><?=h($loan["student_name"])?></td><td><?=h($loan["issue_date"])?></td><td><?=h($loan["due_date"])?></td><td class="<?=$late?"overdue":"due"?>"><?=$late?"OVERDUE":"BORROWED"?></td><td><form class="return-form" method="post" onsubmit="return confirm('Confirm that this physical book has been returned?');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="loan_id" value="<?=(int)$loan["id"]?>"><button class="return-btn" type="submit">RECORD RETURN</button></form></td></tr><?php endforeach;?></tbody></table><?php else:?><div class="empty">No active loans found.</div><?php endif;?></div><a class="back" href="dashboard.php">← Back to librarian dashboard</a></main></body></html>