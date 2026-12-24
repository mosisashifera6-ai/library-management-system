<?php
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("librarian")) { http_response_code(403); exit("Access denied. Librarians only."); }
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
function h($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }

$error = "";
$success = "";
$selectedStudent = (int)($_POST["student_id"] ?? 0);
$selectedCopy = (int)($_POST["copy_id"] ?? 0);
$loanDays = (int)($_POST["loan_days"] ?? 14);
$loanDays = max(1, min(30, $loanDays));

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"], $_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
        http_response_code(403);
        exit("Invalid request. Please reload the page and try again.");
    }

    $studentId = filter_input(INPUT_POST, "student_id", FILTER_VALIDATE_INT);
    $copyId = filter_input(INPUT_POST, "copy_id", FILTER_VALIDATE_INT);
    $days = filter_input(INPUT_POST, "loan_days", FILTER_VALIDATE_INT);

    if (!$studentId || !$copyId || !$days || $days < 1 || $days > 30) {
        $error = "Choose a student, an available book copy, and a loan period between 1 and 30 days.";
    } else {
        try {
            $conn->beginTransaction();

            $studentCheck = $conn->prepare(
                "SELECT sp.id FROM student_profiles sp
                 INNER JOIN users u ON u.id = sp.user_id
                 WHERE sp.id = :id AND u.role = 'student' AND u.status = 'active'
                 FOR UPDATE"
            );
            $studentCheck->execute([":id" => $studentId]);
            if (!$studentCheck->fetch()) {
                throw new RuntimeException("The selected student account is not active or has no student profile.");
            }

            $copyCheck = $conn->prepare(
                "SELECT id FROM book_copies WHERE id = :id AND status = 'available' FOR UPDATE"
            );
            $copyCheck->execute([":id" => $copyId]);
            if (!$copyCheck->fetch()) {
                throw new RuntimeException("This copy is no longer available. Refresh the page and select another copy.");
            }

            $librarianStmt = $conn->prepare(
                "SELECT id FROM librarian_profiles WHERE user_id = :user_id LIMIT 1 FOR UPDATE"
            );
            $librarianStmt->execute([":user_id" => (int)$_SESSION["user_id"]]);
            $librarianProfileId = $librarianStmt->fetchColumn();
            if (!$librarianProfileId) {
                throw new RuntimeException("Your librarian profile is missing. Ask the administrator to complete your librarian profile.");
            }

            $issueDate = date("Y-m-d");
            $dueDate = date("Y-m-d", strtotime("+" . $days . " days"));

            $insert = $conn->prepare(
                "INSERT INTO book_loans (copy_id, student_id, issued_by, issue_date, due_date, status)
                 VALUES (:copy_id, :student_id, :issued_by, :issue_date, :due_date, 'borrowed')"
            );
            $insert->execute([
                ":copy_id" => $copyId,
                ":student_id" => $studentId,
                ":issued_by" => (int)$librarianProfileId,
                ":issue_date" => $issueDate,
                ":due_date" => $dueDate
            ]);

            $update = $conn->prepare(
                "UPDATE book_copies SET status = 'borrowed'
                 WHERE id = :id AND status = 'available'"
            );
            $update->execute([":id" => $copyId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException("The copy status could not be updated. No loan was saved.");
            }

            $conn->commit();
            $success = "Book issued successfully. The due date is " . date("d M Y", strtotime($dueDate)) . ".";
            $selectedStudent = 0;
            $selectedCopy = 0;
            $loanDays = 14;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            error_log("[Issue book] " . $e->getMessage());
            $error = $e instanceof RuntimeException ? $e->getMessage() : "The book could not be issued. Check the database connection and try again.";
        }
    }
}

$students = $conn->query(
    "SELECT sp.id, u.full_name, u.email, sp.student_number
     FROM users u INNER JOIN student_profiles sp ON sp.user_id = u.id
     WHERE u.role = 'student' AND u.status = 'active'
     ORDER BY u.full_name"
)->fetchAll();

$copies = $conn->query(
    "SELECT bc.id, bc.accession_number, bc.shelf_location, b.title, b.author, b.isbn
     FROM book_copies bc INNER JOIN books b ON b.id = bc.book_id
     WHERE bc.status = 'available'
     ORDER BY b.title, bc.accession_number"
)->fetchAll();

$activeLoans = (int)$conn->query("SELECT COUNT(*) FROM book_loans WHERE status IN ('borrowed','overdue')")->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#090909">
<title>Issue a Book | University Library</title>
<style>
:root{--ink:#171717;--muted:#777;--line:#e7e5e0;--paper:#f4f3f0;--gold:#b18a50}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,Arial,sans-serif}
.top{height:76px;background:#090909;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 max(5%,calc((100% - 1220px)/2))}
.brand{display:flex;align-items:center;gap:12px;color:#fff;text-decoration:none;font-size:12px;font-weight:800;letter-spacing:1.8px}
.brand-mark{width:39px;height:39px;border:1px solid #888;border-radius:50%;display:grid;place-items:center;font:22px Georgia}
.brand small{display:block;margin-top:4px;color:#888;font-size:9px;letter-spacing:2px;font-weight:500}
.nav{display:flex;align-items:center;gap:22px}.nav a{color:#ccc;text-decoration:none;font-size:12px}.nav a:hover{color:white}
main{max-width:1220px;margin:42px auto;padding:0 24px}
.crumb{font-size:11px;color:#888;letter-spacing:1.4px}.crumb a{color:#555;text-decoration:none}
.hero{display:flex;justify-content:space-between;align-items:flex-end;gap:25px;margin:18px 0 30px}
.kicker{color:var(--gold);font-size:10px;font-weight:800;letter-spacing:2.5px}
h1{font:clamp(36px,5vw,54px) Georgia,serif;font-weight:400;margin:9px 0}
.lead{max-width:600px;color:#777;font-size:14px;line-height:1.7;margin:0}
.hero-tag{border:1px solid #d8d5cf;padding:11px 14px;color:#777;font-size:9px;letter-spacing:1.8px;white-space:nowrap}
.layout{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(270px,.75fr);gap:20px;align-items:start}
.panel{background:#fff;border:1px solid var(--line);box-shadow:0 12px 32px rgba(0,0,0,.035)}
.panel-head{padding:25px 28px 20px;border-bottom:1px solid #eee}
.panel-head .eyebrow{font-size:9px;letter-spacing:2px;color:#999;font-weight:800}
.panel-head h2{font:26px Georgia,serif;font-weight:400;margin:8px 0 4px}
.panel-head p{margin:0;color:#888;font-size:12px;line-height:1.6}
.form-body{padding:26px 28px 30px}
.notice{padding:14px 16px;margin-bottom:20px;font-size:13px;line-height:1.6;border:1px solid}
.notice.success{background:#f0f5ef;border-color:#d7e5d4;color:#315b35}
.notice.error{background:#fff1ef;border-color:#efd1cb;color:#8d3027}
.field{margin-bottom:22px}.field label{display:flex;justify-content:space-between;gap:10px;margin-bottom:9px;color:#333;font-size:12px;font-weight:700}
.field label small{color:#999;font-weight:400}
select,input{width:100%;height:49px;padding:0 14px;border:1px solid #dcdad4;background:#fff;color:#222;font-size:13px;outline:none;border-radius:0}
select:focus,input:focus{border-color:#9a794c;box-shadow:0 0 0 3px rgba(177,138,80,.12)}
.hint{margin:8px 0 0;color:#999;font-size:11px;line-height:1.5}
.row-fields{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.due-preview{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 23px;padding:14px 16px;background:#f6f5f2;border:1px solid #ece9e3}
.due-preview span{font-size:11px;color:#888}.due-preview strong{font-size:13px;color:#222}
.submit{width:100%;height:52px;border:0;background:#111;color:white;font-size:11px;font-weight:800;letter-spacing:1.5px;cursor:pointer;transition:background .2s}
.submit:hover{background:#38332c}.submit:disabled{opacity:.45;cursor:not-allowed}
.side{display:grid;gap:14px}.metric{padding:22px;background:#fff;border:1px solid var(--line)}
.metric span{display:block;color:#888;font-size:9px;font-weight:800;letter-spacing:1.5px}.metric strong{display:block;margin-top:11px;font:38px Georgia,serif}
.metric p{margin:5px 0 0;color:#999;font-size:11px}
.guide{padding:22px;background:#111;color:#fff}.guide h3{margin:0 0 13px;font:22px Georgia,serif;font-weight:400}
.guide ol{margin:0;padding-left:17px;color:#bbb;font-size:11px;line-height:2.1}
.guide-note{margin-top:15px;padding-top:13px;border-top:1px solid #333;color:#999;font-size:10px;line-height:1.7}
.footer{display:flex;justify-content:space-between;gap:15px;margin-top:30px;padding:18px 0;border-top:1px solid #ddd;color:#999;font-size:10px;letter-spacing:1px}
.footer a{color:#333;text-decoration:none}
@media(max-width:850px){.layout{grid-template-columns:1fr}.side{grid-template-columns:1fr 1fr}.guide{grid-column:1/-1}}
@media(max-width:560px){.top{padding:0 18px}.nav{gap:12px}.nav a:first-child{display:none}main{margin:28px auto;padding:0 16px}.hero{align-items:flex-start;flex-direction:column}.hero-tag{display:none}.form-body,.panel-head{padding-left:19px;padding-right:19px}.row-fields,.side{grid-template-columns:1fr}.guide{grid-column:auto}.footer{flex-direction:column}}
</style>
</head>
<body>
<header class="top">
<a class="brand" href="dashboard.php"><span class="brand-mark">L</span><span>UNIVERSITY LIBRARY<small>LIBRARIAN WORKSPACE</small></span></a>
<nav class="nav"><a href="dashboard.php">Dashboard</a><a href="return-book.php">Book returns</a><a href="../index.php">Library catalogue</a></nav>
</header>
<main>
<div class="crumb"><a href="dashboard.php">LIBRARIAN DASHBOARD</a> / CIRCULATION / ISSUE BOOK</div>
<section class="hero"><div><div class="kicker">CIRCULATION MANAGEMENT</div><h1>Issue a book.</h1><p class="lead">Assign an available physical copy to an active student account. The loan and copy availability are updated together in the library database.</p></div><span class="hero-tag">STAFF ACCESS · SECURE TRANSACTION</span></section>
<div class="layout">
<section class="panel">
<div class="panel-head"><div class="eyebrow">NEW CIRCULATION RECORD</div><h2>Issue book to student</h2><p>Complete the details below to create a new borrowing record.</p></div>
<div class="form-body">
<?php if($success):?><div class="notice success" role="status"><?=h($success)?> Student dashboard and catalogue availability now use the updated database record.</div><?php endif;?>
<?php if($error):?><div class="notice error" role="alert"><?=h($error)?></div><?php endif;?>
<form method="post" action="issue-book.php">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>">
<div class="field"><label for="student_id">Student account <small><?=count($students)?> active eligible students</small></label>
<select id="student_id" name="student_id" required><option value="">Choose a student</option>
<?php foreach($students as $student):?><option value="<?=(int)$student["id"]?>" <?=$selectedStudent===(int)$student["id"]?"selected":""?>><?=h($student["full_name"])?> · <?=h($student["student_number"])?> · <?=h($student["email"])?></option><?php endforeach;?>
</select><p class="hint">Only active student accounts with a student profile are listed.</p></div>
<div class="field"><label for="copy_id">Available book copy <small><?=count($copies)?> copies ready to issue</small></label>
<select id="copy_id" name="copy_id" required><option value="">Choose a book copy</option>
<?php foreach($copies as $copy):?><option value="<?=(int)$copy["id"]?>" <?=$selectedCopy===(int)$copy["id"]?"selected":""?>><?=h($copy["title"])?> — <?=h($copy["author"])?> · Accession <?=h($copy["accession_number"])?> · Shelf <?=h($copy["shelf_location"]?: "Not assigned")?></option><?php endforeach;?>
</select><p class="hint">Only copies currently marked as available appear here. Each physical copy has its own accession number.</p></div>
<div class="row-fields"><div class="field"><label for="loan_days">Loan period</label><select id="loan_days" name="loan_days" required>
<?php foreach([7,14,21,30] as $days):?><option value="<?=$days?>" <?=$loanDays===$days?"selected":""?>><?=$days?> days</option><?php endforeach;?>
</select><p class="hint">Select the permitted borrowing period.</p></div>
<div class="field"><label>Issue date</label><input value="<?=date("d M Y")?>" readonly aria-label="Issue date"></div></div>
<div class="due-preview"><span>Calculated due date</span><strong id="due-date"><?=date("d M Y",strtotime("+".$loanDays." days"))?></strong></div>
<button class="submit" type="submit" <?=$students && $copies ? "" : "disabled"?>>CONFIRM BOOK ISSUE <span aria-hidden="true">→</span></button>
<?php if(!$students):?><p class="hint">There are no active student accounts eligible for borrowing.</p><?php endif;?>
<?php if(!$copies):?><p class="hint">There are no available book copies. Register or return a copy before issuing.</p><?php endif;?>
</form>
</div></section>
<aside class="side">
<div class="metric"><span>ACTIVE STUDENTS</span><strong><?=number_format(count($students))?></strong><p>Eligible student accounts</p></div>
<div class="metric"><span>AVAILABLE COPIES</span><strong><?=number_format(count($copies))?></strong><p>Physical copies ready to issue</p></div>
<div class="metric"><span>ACTIVE LOANS</span><strong><?=number_format($activeLoans)?></strong><p>Borrowed and overdue records</p></div>
<div class="guide"><h3>Issuing checklist</h3><ol><li>Confirm the student's identity.</li><li>Select the correct book accession.</li><li>Agree on the loan period.</li><li>Confirm the due date with the student.</li></ol><div class="guide-note">The system locks the selected copy during the transaction to prevent two librarians issuing the same copy simultaneously.</div></div>
</aside></div>
<footer class="footer"><a href="dashboard.php">← BACK TO LIBRARIAN DASHBOARD</a><span>UNIVERSITY LIBRARY · CIRCULATION</span></footer>
</main>
<script>
(function(){
 const days=document.getElementById("loan_days");
 const output=document.getElementById("due-date");
 if(!days||!output)return;
 function updateDueDate(){
   const date=new Date(); date.setHours(12,0,0,0);
   date.setDate(date.getDate()+Number(days.value));
   output.textContent=new Intl.DateTimeFormat(undefined,{day:"2-digit",month:"short",year:"numeric"}).format(date);
 }
 days.addEventListener("change",updateDueDate);
})();
</script>
</body></html>