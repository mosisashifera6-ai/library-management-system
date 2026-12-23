<?php
require_once __DIR__ . "/../includes/session.php";
require_once __DIR__ . "/../config/db.php";
$error = "";
$success = "";
if (empty($_SESSION["register_csrf"])) { $_SESSION["register_csrf"] = bin2hex(random_bytes(32)); }
$departments = $conn->query("SELECT id, department_name FROM departments WHERE status='active' ORDER BY department_name")->fetchAll();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"]) || !hash_equals($_SESSION["register_csrf"], $_POST["csrf_token"])) {
        $error = "Your form session expired. Please reload and try again.";
    } else {
        $name = trim($_POST["full_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";
        $studentNumber = trim($_POST["student_number"] ?? "");
        $departmentId = filter_input(INPUT_POST, "department_id", FILTER_VALIDATE_INT);
        $year = filter_input(INPUT_POST, "year_of_study", FILTER_VALIDATE_INT);
        $admissionYear = filter_input(INPUT_POST, "admission_year", FILTER_VALIDATE_INT);
        if ($name === "" || $email === "" || $password === "" || $studentNumber === "" || !$departmentId || !$year || !$admissionYear) {
            $error = "Please complete every field.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Enter a valid email address.";
        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";
        } elseif ($year < 1 || $year > 7 || $admissionYear < 2000 || $admissionYear > (int)date("Y")) {
            $error = "Check your year of study and admission year.";
        } else {
            try {
                $conn->beginTransaction();
                $dept = $conn->prepare("SELECT id FROM departments WHERE id=:id AND status='active'");
                $dept->execute([":id"=>$departmentId]);
                if (!$dept->fetch()) { throw new Exception("Selected department is unavailable."); }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $user = $conn->prepare("INSERT INTO users (full_name,email,password_hash,role,status) VALUES (:name,:email,:hash,'student','inactive')");
                $user->execute([":name"=>$name,":email"=>$email,":hash"=>$hash]);
                $userId = $conn->lastInsertId();
                $profile = $conn->prepare("INSERT INTO student_profiles (user_id,department_id,student_number,year_of_study,admission_year) VALUES (:uid,:dept,:number,:year,:admission)");
                $profile->execute([":uid"=>$userId,":dept"=>$departmentId,":number"=>$studentNumber,":year"=>$year,":admission"=>$admissionYear]);
                $conn->commit();
                $success = "Registration received. Your account is inactive until a library administrator verifies your student information and activates it. You can sign in after approval.";
                $_POST = [];
            } catch (PDOException $e) {
                if ($conn->inTransaction()) { $conn->rollBack(); }
                if ($e->getCode() === "23000") { $error = "That email address or student number is already registered."; }
                else { error_log($e->getMessage()); $error = "Registration could not be completed. Please try again."; }
            } catch (Exception $e) {
                if ($conn->inTransaction()) { $conn->rollBack(); }
                $error = $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Student Registration | University Library</title><link rel="stylesheet" href="../assets/css/style.css"></head><body><main class="auth-shell"><section class="auth-card" style="width:min(100%,560px)"><div class="auth-brand"><div class="brand-mark">AU</div><h1>Student registration</h1><div class="sub">Create your university library account</div></div><?php if($error): ?><div class="alert" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?><?php if($success): ?><div class="alert success" role="status"><?= htmlspecialchars($success) ?></div><?php endif; ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["register_csrf"]) ?>"><div class="form-group"><label for="full_name">Full name</label><input id="full_name" name="full_name" required value="<?= htmlspecialchars($_POST["full_name"] ?? "") ?>"></div><div class="form-group"><label for="email">Email address</label><input id="email" type="email" name="email" required value="<?= htmlspecialchars($_POST["email"] ?? "") ?>"></div><div class="form-group"><label for="password">Password (minimum 8 characters)</label><input id="password" type="password" name="password" minlength="8" required></div><div class="form-group"><label for="student_number">Student ID / registration number</label><input id="student_number" name="student_number" required value="<?= htmlspecialchars($_POST["student_number"] ?? "") ?>"></div><div class="form-group"><label for="department_id">Department</label><select id="department_id" name="department_id" required><option value="">Choose department</option><?php foreach($departments as $d): ?><option value="<?= (int)$d["id"] ?>" <?= (string)($_POST["department_id"] ?? "") === (string)$d["id"] ? "selected" : "" ?>><?= htmlspecialchars($d["department_name"]) ?></option><?php endforeach; ?></select></div><div class="form-group"><label for="year_of_study">Year of study</label><select id="year_of_study" name="year_of_study" required><option value="">Choose year</option><?php for($i=1;$i<=7;$i++): ?><option value="<?= $i ?>" <?= (string)($_POST["year_of_study"] ?? "") === (string)$i ? "selected" : "" ?>>Year <?= $i ?></option><?php endfor; ?></select></div><div class="form-group"><label for="admission_year">Admission year</label><input id="admission_year" type="number" name="admission_year" min="2000" max="<?= (int)date("Y") ?>" required value="<?= htmlspecialchars($_POST["admission_year"] ?? "") ?>"></div><button class="btn btn-primary" type="submit">Submit registration</button></form><div class="auth-links">Already registered? <a href="login.php">Sign in</a><br><a href="../index.php">← Back to home</a></div></section></main></body></html>