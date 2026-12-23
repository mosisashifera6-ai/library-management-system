<?php
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../config/db.php";
if (!isLoggedIn()) { header("Location: ../auth/login.php"); exit; }
if (!hasRole("admin")) { http_response_code(403); exit("Access denied. Administrators only."); }
if (empty($_SESSION["csrf_token"])) { $_SESSION["csrf_token"] = bin2hex(random_bytes(32)); }
$error = ""; $success = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
        $error = "Invalid form session. Please reload the page.";
    } else {
        $action = $_POST["action"] ?? "";
        $userId = filter_input(INPUT_POST, "user_id", FILTER_VALIDATE_INT);
        try {
            if ($action === "activate" || $action === "deactivate") {
                if (!$userId) { throw new Exception("Invalid account selected."); }
                $status = $action === "activate" ? "active" : "inactive";
                $stmt = $conn->prepare("UPDATE users SET status=:status WHERE id=:id AND role='student'");
                $stmt->execute([":status"=>$status,":id"=>$userId]);
                $success = $action === "activate" ? "Student account activated." : "Student account deactivated.";
            } elseif ($action === "create_staff") {
                $name = trim($_POST["full_name"] ?? "");
                $email = trim($_POST["email"] ?? "");
                $password = $_POST["password"] ?? "";
                $role = $_POST["role"] ?? "";
                $employeeId = trim($_POST["employee_id"] ?? "");
                $departmentId = filter_input(INPUT_POST, "department_id", FILTER_VALIDATE_INT);
                if ($name === "" || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<8 || $employeeId === "" || !in_array($role,["lecturer","librarian"],true)) {
                    throw new Exception("Complete the staff fields. Password must have at least 8 characters.");
                }
                if ($role === "lecturer" && !$departmentId) { throw new Exception("Select a department for the lecturer."); }
                $conn->beginTransaction();
                $hash = password_hash($password,PASSWORD_DEFAULT);
                $u = $conn->prepare("INSERT INTO users (full_name,email,password_hash,role,status) VALUES (:name,:email,:hash,:role,'active')");
                $u->execute([":name"=>$name,":email"=>$email,":hash"=>$hash,":role"=>$role]);
                $newId = $conn->lastInsertId();
                if ($role === "lecturer") {
                    $p = $conn->prepare("INSERT INTO lecturer_profiles (user_id,department_id,employee_id,qualification,specialization) VALUES (:uid,:dept,:emp,:qual,:spec)");
                    $p->execute([":uid"=>$newId,":dept"=>$departmentId,":emp"=>$employeeId,":qual"=>trim($_POST["qualification"] ?? ""),":spec"=>trim($_POST["specialization"] ?? "")]);
                } else {
                    $p = $conn->prepare("INSERT INTO librarian_profiles (user_id,employee_id,job_title) VALUES (:uid,:emp,:job)");
                    $p->execute([":uid"=>$newId,":emp"=>$employeeId,":job"=>trim($_POST["job_title"] ?? "Librarian")]);
                }
                $conn->commit();
                $success = ucfirst($role)." account created successfully.";
            } else { throw new Exception("Unknown action."); }
        } catch (PDOException $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            if ($e->getCode()==="23000") { $error = "Email or employee ID already exists."; }
            else { error_log($e->getMessage()); $error = "The operation failed. Check the account details and try again."; }
        } catch (Exception $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            $error = $e->getMessage();
        }
    }
}
$students = $conn->query("SELECT u.id,u.full_name,u.email,u.status,sp.student_number,sp.year_of_study,d.department_name FROM users u JOIN student_profiles sp ON sp.user_id=u.id JOIN departments d ON d.id=sp.department_id WHERE u.role='student' ORDER BY u.created_at DESC")->fetchAll();
$staff = $conn->query("SELECT id,full_name,email,role,status FROM users WHERE role IN ('lecturer','librarian') ORDER BY created_at DESC")->fetchAll();
$departments = $conn->query("SELECT id,department_name FROM departments WHERE status='active' ORDER BY department_name")->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>User Administration | University Library</title><link rel="stylesheet" href="../assets/css/style.css"></head><body><header class="dash-top"><a class="brand" href="dashboard.php"><span class="brand-mark">AU</span><span>University Library · Admin</span></a><a class="btn btn-outline" href="dashboard.php">Dashboard</a></header><main class="page-wrap"><h1>User administration</h1><p class="muted">Verify student information before activating accounts. Staff accounts are created only by an administrator after checking their employment.</p><?php if($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?><?php if($success): ?><div class="alert success"><?= htmlspecialchars($success) ?></div><?php endif; ?><section class="panel" style="padding:22px;margin:22px 0"><h2 style="color:var(--navy)">Create lecturer or librarian account</h2><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"><input type="hidden" name="action" value="create_staff"><div class="form-group"><label>Full name</label><input name="full_name" required></div><div class="form-group"><label>Email</label><input type="email" name="email" required></div><div class="form-group"><label>Temporary password (minimum 8 characters)</label><input type="password" name="password" minlength="8" required></div><div class="form-group"><label>Account role</label><select name="role" id="staff-role" required><option value="lecturer">Lecturer</option><option value="librarian">Librarian</option></select></div><div class="form-group"><label>Employee ID</label><input name="employee_id" required></div><div class="form-group" id="department-field"><label>Department (lecturer)</label><select name="department_id"><option value="">Choose department</option><?php foreach($departments as $d): ?><option value="<?= (int)$d["id"] ?>"><?= htmlspecialchars($d["department_name"]) ?></option><?php endforeach; ?></select></div><div class="form-group" id="qualification-field"><label>Qualification (lecturer)</label><input name="qualification"></div><div class="form-group" id="specialization-field"><label>Specialization (lecturer)</label><input name="specialization"></div><div class="form-group" id="job-field" hidden><label>Job title (librarian)</label><input name="job_title" value="Librarian"></div><button class="btn btn-primary" type="submit">Create staff account</button></form></section><section class="panel" style="padding:22px;margin:22px 0"><h2 style="color:var(--navy)">Student registrations</h2><p class="muted">Check the student number against the university's official records before activation.</p><div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;text-align:left"><thead><tr><th style="padding:10px">Student</th><th>Email</th><th>Student ID</th><th>Department</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($students as $s): ?><tr style="border-top:1px solid var(--line)"><td style="padding:10px"><?= htmlspecialchars($s["full_name"]) ?></td><td><?= htmlspecialchars($s["email"]) ?></td><td><?= htmlspecialchars($s["student_number"]) ?></td><td><?= htmlspecialchars($s["department_name"]) ?></td><td><?= htmlspecialchars($s["status"]) ?></td><td><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"><input type="hidden" name="user_id" value="<?= (int)$s["id"] ?>"><input type="hidden" name="action" value="<?= $s["status"]==="active" ? "deactivate" : "activate" ?>"><button class="btn <?= $s["status"]==="active" ? "btn-outline" : "btn-primary" ?>" type="submit"><?= $s["status"]==="active" ? "Deactivate" : "Verify & activate" ?></button></form></td></tr><?php endforeach; ?></tbody></table></div></section><section class="panel" style="padding:22px"><h2 style="color:var(--navy)">Lecturers and librarians</h2><?php foreach($staff as $s): ?><p><?= htmlspecialchars($s["full_name"]) ?> · <?= htmlspecialchars(ucfirst($s["role"])) ?> · <?= htmlspecialchars($s["email"]) ?> · <?= htmlspecialchars($s["status"]) ?></p><?php endforeach; ?></section></main><script>const roleSelect=document.getElementById('staff-role');function syncStaffFields(){const lecturer=roleSelect.value==='lecturer';['department-field','qualification-field','specialization-field'].forEach(id=>document.getElementById(id).hidden=!lecturer);document.getElementById('job-field').hidden=lecturer;}roleSelect.addEventListener('change',syncStaffFields);syncStaffFields();</script></body></html>