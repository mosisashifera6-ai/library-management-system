
<?php

require_once __DIR__ . "/../includes/auth.php";

// Check login
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

// Only students can access this dashboard
if (!hasRole("student")) {
    http_response_code(403);
    exit("Access denied. Students only.");
}

// Generate CSRF token for logout
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>

    <h2>Student Dashboard</h2>

    <hr>

    <h3>
        Welcome,
        <?= htmlspecialchars($_SESSION["full_name"]) ?>!
    </h3>

    <p>Welcome to your student library account.</p>

    <h3>Student Services</h3>

    <ul>
        <li><a href="#">Search Books</a></li>
        <li><a href="#">Browse Digital Resources</a></li>
        <li><a href="#">My Borrowed Books</a></li>
        <li><a href="#">My Reservations</a></li>
        <li><a href="#">My Downloads</a></li>
        <li><a href="#">My Notifications</a></li>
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
