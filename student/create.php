
<?php

require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../config/db.php";

// Only administrators can register students
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

if (!hasRole("admin")) {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

$error = "";
$success = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        exit("Invalid request.");
    }

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $student_number = trim($_POST["student_number"] ?? "");
    $department_id = filter_input(INPUT_POST, "department_id", FILTER_VALIDATE_INT);
    $year_of_study = filter_input(INPUT_POST, "year_of_study", FILTER_VALIDATE_INT);
    $admission_year = filter_input(INPUT_POST, "admission_year", FILTER_VALIDATE_INT);

    if (
        empty($full_name) || empty($email) || empty($password) ||
        empty($student_number) || !$department_id ||
        !$year_of_study || !$admission_year
    ) {
        $error = "Please complete all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } elseif ($year_of_study < 1 || $year_of_study > 7) {
        $error = "Invalid year of study.";
    } elseif ($admission_year < 2000 || $admission_year > (int)date("Y")) {
        $error = "Invalid admission year.";
    } else {
        try {
            $conn->beginTransaction();

            $checkDepartment = $conn->prepare(
                "SELECT id FROM departments
                 WHERE id = :id AND status = 'active'"
            );
            $checkDepartment->execute([":id" => $department_id]);

            if (!$checkDepartment->fetch()) {
                throw new Exception("Selected department is unavailable.");
            }

            $checkStudent = $conn->prepare(
                "SELECT id FROM student_profiles
                 WHERE student_number = :student_number"
            );
            $checkStudent->execute([
                ":student_number" => $student_number
            ]);

            if ($checkStudent->fetch()) {
                throw new Exception("Student number already exists.");
            }

            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $userStmt = $conn->prepare(
                "INSERT INTO users
                (full_name, email, password_hash, role, status)
                VALUES (:full_name, :email, :password_hash, 'student', 'active')"
            );

            $userStmt->execute([
                ":full_name" => $full_name,
                ":email" => $email,
                ":password_hash" => $password_hash
            ]);

            $user_id = $conn->lastInsertId();

            $profileStmt = $conn->prepare(
                "INSERT INTO student_profiles
                (user_id, department_id, student_number,
                 year_of_study, admission_year)
                VALUES
                (:user_id, :department_id, :student_number,
                 :year_of_study, :admission_year)"
            );

            $profileStmt->execute([
                ":user_id" => $user_id,
                ":department_id" => $department_id,
                ":student_number" => $student_number,
                ":year_of_study" => $year_of_study,
                ":admission_year" => $admission_year
            ]);

            $conn->commit();

            $success = "Student registered successfully.";

        } catch (PDOException $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($e->getCode() === "23000") {
                $error = "Email or student number already exists.";
            } else {
                error_log($e->getMessage());
                $error = "Registration failed. Please try again.";
            }

        } catch (Exception $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Student</title>
</head>
<body>

<h1>Library Management System</h1>
<h2>Register New Student</h2>

<?php if ($error): ?>
    <p style="color:red;">
        <?= htmlspecialchars($error) ?>
    </p>
<?php endif; ?>

<?php if ($success): ?>
    <p style="color:green;">
        <?= htmlspecialchars($success) ?>
    </p>
<?php endif; ?>

<form method="POST">

    <input type="hidden" name="csrf_token"
        value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

    <label>Full Name:</label><br>
    <input type="text" name="full_name" required>
    <br><br>

    <label>Email:</label><br>
    <input type="email" name="email" required>
    <br><br>

    <label>Password:</label><br>
    <input type="password" name="password" minlength="8" required>
    <br><br>

    <label>Student Number:</label><br>
    <input type="text" name="student_number" required>
    <br><br>

    <label>Department:</label><br>
    <select name="department_id" required>
        <option value="">Select Department</option>

        <?php
        $departments = $conn->query(
            "SELECT id, department_name
             FROM departments
             WHERE status = 'active'
             ORDER BY department_name"
        );

        while ($department = $departments->fetch()):
        ?>
            <option value="<?= $department["id"] ?>">
                <?= htmlspecialchars($department["department_name"]) ?>
            </option>
        <?php endwhile; ?>

    </select>
    <br><br>

    <label>Year of Study:</label><br>
    <select name="year_of_study" required>
        <option value="">Select Year</option>
        <?php for ($i = 1; $i <= 7; $i++): ?>
            <option value="<?= $i ?>"><?= $i ?></option>
        <?php endfor; ?>
    </select>
    <br><br>

    <label>Admission Year:</label><br>
    <input type="number" name="admission_year"
        min="2000" max="<?= date("Y") ?>" required>
    <br><br>

    <button type="submit">Register Student</button>

</form>

<p><a href="dashboard.php">Back to Student Dashboard</a></p>

</body>
</html>
