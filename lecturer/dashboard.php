
<?php

require_once __DIR__ . "/../includes/auth.php";

// Check whether the user is logged in
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

// Only lecturers can access this page
if (!hasRole("lecturer")) {
    http_response_code(403);
    exit("Access denied. Lecturers only.");
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lecturer Dashboard - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>

    <h2>Lecturer Dashboard</h2>

    <hr>

    <h3>
        Welcome, <?= htmlspecialchars($_SESSION["full_name"]) ?>!
    </h3>

    <p>Welcome to your lecturer account.</p>

    <h3>Lecturer Services</h3>

    <ul>
        <li><a href="#">Upload Course Materials</a></li>
        <li><a href="#">Manage My Resources</a></li>
        <li><a href="#">View Uploaded Resources</a></li>
        <li><a href="#">Check Approval Status</a></li>
        <li><a href="#">View Notifications</a></li>
        <li><a href="#">My Profile</a></li>
    </ul>

    <hr>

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
