
<?php

require_once __DIR__ . "/../includes/session.php";
require_once __DIR__ . "/../config/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        // Find the user in the database
        $sql = "SELECT id, full_name, email, password_hash, role, status
                FROM users
                WHERE email = :email
                LIMIT 1";

        $stmt = $conn->prepare($sql);

        $stmt->execute([
            ":email" => $email
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Verify password and account status
        if (
            $user &&
            password_verify($password, $user["password_hash"]) &&
            $user["status"] === "active"
        ) {

            // Regenerate session ID after login
            session_regenerate_id(true);

            // Store user information in session
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["role"] = $user["role"];

            // Redirect according to user role
            switch ($user["role"]) {

                case "student":
                    header("Location: ../student/dashboard.php");
                    break;

                case "lecturer":
                    header("Location: ../lecturer/dashboard.php");
                    break;

                case "librarian":
                    header("Location: ../librarian/dashboard.php");
                    break;

                case "admin":
                    header("Location: ../admin/dashboard.php");
                    break;

                default:
                    $error = "Invalid user role.";
                    break;
            }

            if (empty($error)) {
                exit;
            }

        } else {

            $error = "Invalid email or password, or inactive account.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Library Management System</title>
</head>

<body>

    <h2>Library Management System</h2>
    <h3>User Login</h3>

    <?php if (!empty($error)): ?>
        <p style="color: red;">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="">

        <label>Email:</label><br>
        <input type="email" name="email" required>
        <br><br>

        <label>Password:</label><br>
        <input type="password" name="password" required>
        <br><br>

        <button type="submit">Login</button>

    </form>

</body>
</html>
