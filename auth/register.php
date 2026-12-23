<?php
require_once __DIR__ . "/../includes/session.php";
require_once __DIR__ . "/../config/db.php";

$error = "";
$success = "";

if (empty($_SESSION["register_csrf"])) {
    $_SESSION["register_csrf"] = bin2hex(random_bytes(32));
}

$departments = [];
try {
    $departmentQuery = $conn->query(
        "SELECT id, department_name FROM departments WHERE status = 'active' ORDER BY department_name"
    );
    $departments = $departmentQuery->fetchAll();
} catch (PDOException $e) {
    error_log("[Registration] Department lookup failed: " . $e->getMessage());
    http_response_code(503);
    exit("Registration is temporarily unavailable because the department list could not be loaded. Please check MySQL and try again.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["register_csrf"], (string) $_POST["csrf_token"])
    ) {
        $error = "Your form session expired. Please reload and try again.";
    } else {
        $name = trim($_POST["full_name"] ?? "");
        $email = strtolower(trim($_POST["email"] ?? ""));
        $password = $_POST["password"] ?? "";
        $studentNumber = trim($_POST["student_number"] ?? "");
        $departmentId = filter_input(INPUT_POST, "department_id", FILTER_VALIDATE_INT);
        $year = filter_input(INPUT_POST, "year_of_study", FILTER_VALIDATE_INT);
        $admissionYear = filter_input(INPUT_POST, "admission_year", FILTER_VALIDATE_INT);

        if ($name === "" || $email === "" || $password === "" || $studentNumber === "" || !$departmentId || !$year || !$admissionYear) {
            $error = "Please complete every field.";
        } elseif (strlen($name) > 150 || strlen($email) > 150 || strlen($studentNumber) > 100) {
            $error = "One or more fields are too long.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Enter a valid email address.";
        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";
        } elseif ($year < 1 || $year > 7 || $admissionYear < 2000 || $admissionYear > (int) date("Y")) {
            $error = "Check your year of study and admission year.";
        } else {
            // Hash before opening the transaction so the database is not locked
            // while password_hash performs its intentionally expensive work.
            $hash = password_hash($password, PASSWORD_DEFAULT);

            try {
                $conn->beginTransaction();

                $dept = $conn->prepare(
                    "SELECT id FROM departments WHERE id = :id AND status = 'active' LIMIT 1"
                );
                $dept->execute([":id" => $departmentId]);

                if (!$dept->fetch()) {
                    throw new RuntimeException("The selected department is unavailable. Please choose another.");
                }

                $user = $conn->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, status)
                     VALUES (:name, :email, :hash, 'student', 'active')"
                );
                $user->execute([
                    ":name" => $name,
                    ":email" => $email,
                    ":hash" => $hash
                ]);

                $userId = (int) $conn->lastInsertId();

                $profile = $conn->prepare(
                    "INSERT INTO student_profiles
                     (user_id, department_id, student_number, year_of_study, admission_year)
                     VALUES (:uid, :dept, :number, :year, :admission)"
                );
                $profile->execute([
                    ":uid" => $userId,
                    ":dept" => $departmentId,
                    ":number" => $studentNumber,
                    ":year" => $year,
                    ":admission" => $admissionYear
                ]);

                $conn->commit();

                $success = "Registration successful! Your account is active. You can now sign in.";
                $_POST = [];
                $_SESSION["register_csrf"] = bin2hex(random_bytes(32));
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log("[Registration] Database operation failed: " . $e->getMessage());

                if ($e->getCode() === "23000") {
                    $error = "That email address or student number is already registered.";
                } else {
                    $error = "Registration could not connect to or save data in the database. Confirm MySQL is running in XAMPP, then try again.";
                }
            } catch (RuntimeException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Registration | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<main class="auth-shell">
    <section class="auth-card" style="width:min(100%,560px)">
        <div class="auth-brand">
            <div class="brand-mark">AU</div>
            <h1>Student registration</h1>
            <div class="sub">Create your university library account</div>
        </div>

        <?php if ($error): ?>
            <div class="alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success" role="status"><?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["register_csrf"], ENT_QUOTES, "UTF-8") ?>">

            <div class="form-group">
                <label for="full_name">Full name</label>
                <input id="full_name" name="full_name" maxlength="150" autocomplete="name" required value="<?= htmlspecialchars($_POST["full_name"] ?? "", ENT_QUOTES, "UTF-8") ?>">
            </div>

            <div class="form-group">
                <label for="email">Email address</label>
                <input id="email" type="email" name="email" maxlength="150" autocomplete="email" required value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, "UTF-8") ?>">
            </div>

            <div class="form-group">
                <label for="password">Password (minimum 8 characters)</label>
                <input id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
            </div>

            <div class="form-group">
                <label for="student_number">Student ID / registration number</label>
                <input id="student_number" name="student_number" maxlength="100" required value="<?= htmlspecialchars($_POST["student_number"] ?? "", ENT_QUOTES, "UTF-8") ?>">
            </div>

            <div class="form-group">
                <label for="department_id">Department</label>
                <select id="department_id" name="department_id" required>
                    <option value="">Choose department</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d["id"] ?>" <?= (string) ($_POST["department_id"] ?? "") === (string) $d["id"] ? "selected" : "" ?>>
                            <?= htmlspecialchars($d["department_name"], ENT_QUOTES, "UTF-8") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="year_of_study">Year of study</label>
                <select id="year_of_study" name="year_of_study" required>
                    <option value="">Choose year</option>
                    <?php for ($i = 1; $i <= 7; $i++): ?>
                        <option value="<?= $i ?>" <?= (string) ($_POST["year_of_study"] ?? "") === (string) $i ? "selected" : "" ?>>Year <?= $i ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="admission_year">Admission year</label>
                <input id="admission_year" type="number" name="admission_year" min="2000" max="<?= (int) date("Y") ?>" required value="<?= htmlspecialchars($_POST["admission_year"] ?? "", ENT_QUOTES, "UTF-8") ?>">
            </div>

            <button class="btn btn-primary" type="submit">Create student account</button>
        </form>

        <div class="auth-links">
            Already registered? <a href="login.php">Sign in</a><br>
            <a href="../index.php">← Back to home</a>
        </div>
    </section>
</main>
</body>
</html>
