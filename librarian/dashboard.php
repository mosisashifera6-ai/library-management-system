
<?php

require_once __DIR__ . "/../includes/auth.php";

// Check whether the user is logged in
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

// Only librarians can access this page
if (!hasRole("librarian")) {
    http_response_code(403);
    exit("Access denied. Librarians only.");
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
    <title>Librarian Dashboard - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>

    <h2>Librarian Dashboard</h2>

    <hr>

    <h3>
        Welcome, <?= htmlspecialchars($_SESSION["full_name"]) ?>!
    </h3>

    <p>Welcome to your librarian account.</p>

    <h3>Library Management Services</h3>

    <ul>
        <li><a href="#">Manage Books</a></li>
        <li><a href="#">Manage Book Copies</a></li>
       <li><a href="issue-book.php">Issue Books</a></li>
        <li><a href="#">Return Books</a></li>
        <li><a href="#">Manage Reservations</a></li>
        <li><a href="#">View Overdue Books</a></li>
        <li><a href="#">View Student Borrowing Records</a></li>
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
