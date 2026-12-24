<?php
require_once __DIR__ . "/../../includes/auth.php";
if (!isLoggedIn()) { header("Location: ../../auth/login.php"); exit; }
if (!hasRole("admin")) { http_response_code(403); exit("Access denied. Administrators only."); }
require_once __DIR__ . "/../../config/db.php";
if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
function h($v): string { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }

$error = ""; $success = ""; $search = trim($_GET["q"] ?? "");
$editing = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"], $_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
        http_response_code(403); exit("Invalid request. Reload the page and try again.");
    }
    $action = $_POST["action"] ?? "";
    $id = filter_input(INPUT_POST, "department_id", FILTER_VALIDATE_INT);
    try {
        if ($action === "save") {
            $name = trim($_POST["department_name"] ?? "");
            $code = strtoupper(trim($_POST["department_code"] ?? ""));
            $description = trim($_POST["description"] ?? "");
            if ($name === "" || $code === "") { throw new RuntimeException("Department name and department code are required."); }
            if (mb_strlen($name) > 150 || mb_strlen($code) > 30 || mb_strlen($description) > 1000) {
                throw new RuntimeException("Check the field lengths: name max 150, code max 30, description max 1,000 characters.");
            }
            if ($id) {
                $stmt = $conn->prepare("UPDATE departments SET department_name=:name, department_code=:code, description=:description WHERE id=:id");
                $stmt->execute([":name"=>$name, ":code"=>$code, ":description"=>$description !== "" ? $description : null, ":id"=>$id]);
                $success = "Department details updated. Linked student, lecturer, and course records remain connected.";
            } else {
                $stmt = $conn->prepare("INSERT INTO departments (department_name, department_code, description) VALUES (:name, :code, :description)");
                $stmt->execute([":name"=>$name, ":code"=>$code, ":description"=>$description !== "" ? $description : null]);
                $success = "Department created successfully. It is now available for assignment in connected academic forms.";
            }
        } elseif ($action === "status") {
            if (!$id) { throw new RuntimeException("Invalid department selected."); }
            $newStatus = ($_POST["new_status"] ?? "") === "inactive" ? "inactive" : "active";
            $stmt = $conn->prepare("UPDATE departments SET status=:status WHERE id=:id");
            $stmt->execute([":status"=>$newStatus, ":id"=>$id]);
            $success = "Department status updated to " . $newStatus . ". Existing academic links were preserved.";
        } else { throw new RuntimeException("Unsupported action."); }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        error_log("[Department management] ".$e->getMessage());
        $error = $e->getCode() === "23000" ? "That department name or code already exists." : "The department could not be saved. Check the database and try again.";
    }
}

if (isset($_GET["edit"]) && ctype_digit((string)$_GET["edit"])) {
    $stmt = $conn->prepare("SELECT id, department_name, department_code, description, status FROM departments WHERE id=:id");
    $stmt->execute([":id"=>(int)$_GET["edit"]]);
    $editing = $stmt->fetch() ?: null;
}

$term = "%".$search."%";
$sql = "SELECT d.id, d.department_name, d.department_code, d.description, d.status,
               COUNT(DISTINCT sp.id) AS student_count,
               COUNT(DISTINCT lp.id) AS lecturer_count,
               COUNT(DISTINCT c.id) AS course_count
        FROM departments d
        LEFT JOIN student_profiles sp ON sp.department_id=d.id
        LEFT JOIN lecturer_profiles lp ON lp.department_id=d.id
        LEFT JOIN courses c ON c.department_id=d.id
        WHERE (:q='' OR d.department_name LIKE :name_q OR d.department_code LIKE :code_q OR d.description LIKE :description_q)
        GROUP BY d.id, d.department_name, d.department_code, d.description, d.status
        ORDER BY d.department_name";
$stmt = $conn->prepare($sql);
$stmt->execute([":q"=>$search, ":name_q"=>$term, ":code_q"=>$term, ":description_q"=>$term]);
$departments = $stmt->fetchAll();

$total = (int)$conn->query("SELECT COUNT(*) FROM departments")->fetchColumn();
$active = (int)$conn->query("SELECT COUNT(*) FROM departments WHERE status='active'")->fetchColumn();
$inactive = $total - $active;
$students = (int)$conn->query("SELECT COUNT(*) FROM student_profiles WHERE department_id IS NOT NULL")->fetchColumn();
$formName = $editing["department_name"] ?? "";
$formCode = $editing["department_code"] ?? "";
$formDescription = $editing["description"] ?? "";
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#090909">
<title>Department Management | University Library</title>
<style>
:root{--ink:#171717;--muted:#777;--line:#e8e6e1;--paper:#f4f3f0;--gold:#b18a50}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font-family:Inter,Arial,sans-serif}a{color:inherit}
.shell{min-height:100vh;display:grid;grid-template-columns:245px minmax(0,1fr)}.sidebar{background:#090909;color:#fff;padding:27px 18px;display:flex;flex-direction:column;min-height:100vh}
.brand{display:flex;align-items:center;gap:11px;text-decoration:none;padding:0 7px 27px;border-bottom:1px solid #292929}.brand-mark{width:40px;height:40px;border-radius:50%;background:#fff;color:#111;display:grid;place-items:center;font-weight:900;font-size:12px}.brand strong,.brand small{display:block}.brand strong{font-size:10px;letter-spacing:1.3px}.brand small{font-size:9px;color:#888;letter-spacing:2px;margin-top:5px}
.side-label{font-size:9px;color:#777;letter-spacing:2px;font-weight:800;padding:28px 10px 12px}.nav{display:grid;gap:5px}.nav a{padding:12px 13px;color:#aaa;text-decoration:none;font-size:12px;border-radius:3px}.nav a:hover,.nav a.active{background:#242424;color:#fff}.nav a.active{box-shadow:inset 2px 0 #fff}.side-bottom{margin-top:auto;padding:15px 10px 0;border-top:1px solid #292929}.side-bottom a{color:#aaa;text-decoration:none;font-size:11px}
.main{min-width:0}.topbar{height:72px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 4.5%}.breadcrumb{font-size:10px;letter-spacing:1.2px;color:#888}.breadcrumb a{text-decoration:none;color:#444}.account{font-size:11px;color:#555}.account strong{color:#222}
.content{max-width:1450px;margin:auto;padding:38px 4.5% 30px}.eyebrow{font-size:9px;font-weight:800;letter-spacing:2.4px;color:var(--gold)}.hero{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-bottom:28px}
h1{font:clamp(35px,4vw,48px) Georgia,serif;font-weight:400;margin:9px 0}.subtitle{font-size:13px;line-height:1.7;color:#777;margin:0;max-width:650px}.hero-note{font-size:9px;letter-spacing:1.5px;color:#888;border:1px solid #d9d6cf;padding:11px 13px;white-space:nowrap}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:13px;margin-bottom:20px}.stat{background:#fff;border:1px solid var(--line);padding:18px 20px}.stat span{font-size:9px;letter-spacing:1.5px;color:#888;font-weight:800}.stat strong{display:block;font:31px Georgia,serif;margin-top:8px}.stat small{display:block;color:#999;font-size:10px;margin-top:3px}
.columns{display:grid;grid-template-columns:minmax(270px,.72fr) minmax(0,1.6fr);gap:18px;align-items:start}.panel{background:#fff;border:1px solid var(--line);box-shadow:0 10px 30px rgba(0,0,0,.025);min-width:0}.panel-head{padding:22px 23px 17px;border-bottom:1px solid #eee}.panel-head span{font-size:9px;letter-spacing:1.7px;color:#999;font-weight:800}.panel-head h2{font:24px Georgia,serif;font-weight:400;margin:8px 0 4px}.panel-head p{font-size:11px;color:#888;line-height:1.6;margin:0}.form-body{padding:22px 23px 25px}
.notice{padding:12px 14px;margin-bottom:16px;font-size:12px;line-height:1.6;border:1px solid}.success{background:#eff5ef;border-color:#d8e7d7;color:#315c36}.error{background:#fff0ed;border-color:#efd1ca;color:#8c3027}
.field{margin-bottom:17px}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:8px;color:#333}input,textarea{width:100%;border:1px solid #dedcd6;background:#fff;padding:12px 13px;font:12px Arial;color:#222;outline:none;border-radius:0}input{height:44px}textarea{resize:vertical;min-height:100px;line-height:1.6}input:focus,textarea:focus{border-color:#9a794c;box-shadow:0 0 0 3px rgba(177,138,80,.1)}
.hint{font-size:10px;color:#999;line-height:1.5;margin:7px 0 0}.primary{height:44px;padding:0 18px;background:#111;color:#fff;border:1px solid #111;font-size:10px;font-weight:800;letter-spacing:1px;cursor:pointer}.primary:hover{background:#38332c}.cancel{font-size:11px;color:#777;text-decoration:none;margin-left:12px}
.list-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:22px 23px 16px}.list-head h2{font:24px Georgia,serif;font-weight:400;margin:0}.count{font-size:9px;color:#888;letter-spacing:1px}
.search{display:flex;gap:8px;padding:0 23px 17px}.search input{flex:1;min-width:0}.search button{padding:0 15px;background:#f0efec;border:1px solid #dedcd6;font-size:10px;font-weight:800;letter-spacing:1px;cursor:pointer}
.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;text-align:left;min-width:790px}th{padding:12px 13px;background:#f8f7f4;border-top:1px solid #eee;border-bottom:1px solid #eee;color:#888;font-size:9px;letter-spacing:1.1px}td{padding:14px 13px;border-bottom:1px solid #eee;font-size:11px;color:#555;vertical-align:top}tbody tr:last-child td{border-bottom:0}.dept-name{font-size:12px;font-weight:700;color:#222}.dept-code{display:inline-block;background:#f0efec;padding:6px 8px;font-size:10px;font-weight:700;letter-spacing:.6px;color:#555}.desc{max-width:210px;line-height:1.6;color:#777}.status{display:inline-block;padding:6px 8px;font-size:9px;letter-spacing:.8px;font-weight:800;text-transform:uppercase}.status.active{background:#edf5ed;color:#32623a}.status.inactive{background:#f1efec;color:#777}.counts{white-space:nowrap;color:#555}.counts b{font-size:12px;color:#222}.actions{display:flex;align-items:center;gap:10px}.edit{font-size:10px;text-decoration:none;color:#765a35;border-bottom:1px solid #c9b99f;padding-bottom:3px}.toggle{border:0;background:transparent;color:#777;font-size:10px;text-decoration:underline;cursor:pointer;padding:0}.empty{padding:30px 20px;text-align:center;color:#888;font-size:12px}.footer{margin-top:28px;border-top:1px solid #ddd;padding:16px 0;display:flex;justify-content:space-between;gap:15px;color:#999;font-size:9px;letter-spacing:1px}
@media(max-width:1050px){.columns{grid-template-columns:1fr}}@media(max-width:650px){.shell{grid-template-columns:1fr}.sidebar{min-height:0;padding:15px 18px}.brand{padding:0 0 13px;border:0}.side-label,.side-bottom{display:none}.nav{display:flex;overflow:auto;padding-top:10px}.nav a{white-space:nowrap}.topbar{height:58px;padding:0 18px}.content{padding:27px 16px}.hero{align-items:flex-start;flex-direction:column}.hero-note{display:none}.stats{grid-template-columns:1fr 1fr;gap:8px}.stat{padding:15px}.stat:last-child{grid-column:1/-1}.panel-head,.form-body,.list-head{padding-left:17px;padding-right:17px}.search{padding-left:17px;padding-right:17px}.footer{flex-direction:column}}
</style></head><body><div class="shell">
<aside class="sidebar"><a class="brand" href="../dashboard.php"><span class="brand-mark">UL</span><span><strong>UNIVERSITY LIBRARY</strong><small>ADMINISTRATION</small></span></a>
<div class="side-label">ADMIN WORKSPACE</div><nav class="nav" aria-label="Admin navigation">
<a href="../dashboard.php">▦ &nbsp; Overview</a><a href="../users.php">♙ &nbsp; User management</a><a href="../books.php">▤ &nbsp; Books catalogue</a><a href="../book-copies.php">▥ &nbsp; Book copies</a><a href="../book-categories.php">◫ &nbsp; Book categories</a><a class="active" href="index.php">⌂ &nbsp; Departments</a></nav>
<div class="side-bottom"><a href="../../index.php">← View public library</a></div></aside>
<div class="main"><header class="topbar"><div class="breadcrumb"><a href="../dashboard.php">ADMINISTRATION</a> / ACADEMIC STRUCTURE / DEPARTMENTS</div><div class="account">Signed in as <strong><?=h($_SESSION["full_name"] ?? "Administrator")?></strong></div></header>
<main class="content"><section class="hero"><div><div class="eyebrow">ACADEMIC STRUCTURE</div><h1>Departments.</h1><p class="subtitle">Manage academic departments and their connections to student profiles, lecturer profiles, and courses. Changes are stored in the shared library database.</p></div><div class="hero-note">LIVE DATABASE · ADMIN ACCESS</div></section>
<section class="stats"><div class="stat"><span>TOTAL DEPARTMENTS</span><strong><?=number_format($total)?></strong><small>Academic units registered</small></div><div class="stat"><span>ACTIVE DEPARTMENTS</span><strong><?=number_format($active)?></strong><small>Available for academic assignment</small></div><div class="stat"><span>STUDENT PROFILES ASSIGNED</span><strong><?=number_format($students)?></strong><small>Profiles linked to a department</small></div></section>
<div class="columns"><section class="panel"><div class="panel-head"><span><?=$editing?"EDIT DEPARTMENT":"CREATE A DEPARTMENT"?></span><h2><?=$editing?"Update department.":"Add a department."?></h2><p><?=$editing?"Update its name, code, or description. Existing profile and course relationships remain intact.":"Register an academic unit for use in student, lecturer, and course records."?></p></div><div class="form-body">
<?php if($success):?><div class="notice success" role="status"><?=h($success)?></div><?php endif;?><?php if($error):?><div class="notice error" role="alert"><?=h($error)?></div><?php endif;?>
<form method="post" action="index.php<?=$editing?"?edit=".(int)$editing["id"]:""?>"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="action" value="save"><?php if($editing):?><input type="hidden" name="department_id" value="<?=(int)$editing["id"]?>"><?php endif;?>
<div class="field"><label for="department_name">Department name</label><input id="department_name" name="department_name" maxlength="150" value="<?=h($formName)?>" placeholder="e.g. Computer Science" required></div>
<div class="field"><label for="department_code">Department code</label><input id="department_code" name="department_code" maxlength="30" value="<?=h($formCode)?>" placeholder="e.g. CS" required><p class="hint">A short unique code used to identify the department.</p></div>
<div class="field"><label for="description">Description <span style="font-weight:400;color:#999">(optional)</span></label><textarea id="description" name="description" maxlength="1000" placeholder="Describe this academic department..."><?=h($formDescription)?></textarea></div>
<button class="primary" type="submit"><?=$editing?"SAVE DEPARTMENT CHANGES":"ADD DEPARTMENT"?> &nbsp; →</button><?php if($editing):?><a class="cancel" href="index.php">Cancel</a><?php endif;?></form></div></section>
<section class="panel"><div class="list-head"><h2>All departments</h2><span class="count"><?=count($departments)?> SHOWN</span></div><form class="search" method="get" action="index.php"><input type="search" name="q" value="<?=h($search)?>" placeholder="Search name, code, or description" aria-label="Search departments"><button type="submit">SEARCH</button></form>
<div class="table-wrap"><?php if($departments):?><table><thead><tr><th>DEPARTMENT</th><th>CODE</th><th>ACADEMIC LINKS</th><th>STATUS</th><th>ACTIONS</th></tr></thead><tbody><?php foreach($departments as $d):?><tr>
<td><div class="dept-name"><?=h($d["department_name"])?></div><div class="desc"><?=h($d["description"] ?: "No description provided.")?></div></td><td><span class="dept-code"><?=h($d["department_code"])?></span></td>
<td class="counts"><b><?=number_format((int)$d["student_count"])?></b> students<br><b><?=number_format((int)$d["lecturer_count"])?></b> lecturers<br><b><?=number_format((int)$d["course_count"])?></b> courses</td>
<td><span class="status <?=h($d["status"])?>"><?=h($d["status"])?></span></td><td><div class="actions"><a class="edit" href="index.php?edit=<?=(int)$d["id"]?>">EDIT</a>
<form method="post" style="margin:0" onsubmit="return confirm('Change this department status? Existing academic records will remain linked.');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="action" value="status"><input type="hidden" name="department_id" value="<?=(int)$d["id"]?>"><input type="hidden" name="new_status" value="<?=$d["status"]==="active"?"inactive":"active"?>"><button class="toggle" type="submit"><?=$d["status"]==="active"?"Deactivate":"Activate"?></button></form></div></td>
</tr><?php endforeach;?></tbody></table><?php else:?><div class="empty"><?=$search?"No departments match your search.":"No departments have been registered yet."?></div><?php endif;?></div></section></div>
<footer class="footer"><a href="../dashboard.php" style="text-decoration:none">← BACK TO ADMIN DASHBOARD</a><span>UNIVERSITY LIBRARY · ACADEMIC MANAGEMENT</span></footer></main></div></div></body></html>