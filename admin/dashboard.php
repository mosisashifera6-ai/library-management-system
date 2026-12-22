
<?php

// Include authentication functions and session
require_once __DIR__ . "/../includes/auth.php";

// 1. Check whether the user is logged in
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

// 2. Check administrator role
if (!hasRole("admin")) {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// 3. Generate CSRF token for secure logout
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Administrator Dashboard - Library Management System</title>
</head>

<body>

    <!-- Main heading -->
    <h1>Library Management System</h1>

    <h2>Administrator Dashboard</h2>

    <hr>

    <!-- Welcome message -->
    <h3>
        Welcome,
        <?= htmlspecialchars($_SESSION["full_name"]) ?>!
    </h3>

    <p>
        You are successfully logged in as an administrator.
    </p>

    <!-- Dashboard navigation -->
    <h3>Management Menu</h3>

    <ul>
        <li><a href="#">Manage Users</a></li>
        <li><a href="#">Manage Students</a></li>
        <li><a href="#">Manage Lecturers</a></li>
        <li><a href="#">Manage Librarians</a></li>
        <li><a href="#">Manage Departments</a></li>
        <li><a href="#">Manage Courses</a></li>
        <li><a href="#">Manage Books</a></li>
        <li><a href="#">Manage Digital Resources</a></li>
        <li><a href="#">View Reports</a></li>
    </ul>

    <hr>

    <!-- Secure logout form -->
    <form action="../auth/logout.php" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <button type="submit">Logout</button>

    </form>

</body>

</html>
