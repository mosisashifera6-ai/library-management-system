
<?php

require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../config/db.php";

// Check login
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

// Admin access only
if (!hasRole("admin")) {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Retrieve registered books
$bookStmt = $conn->query(
    "SELECT id, title, author
     FROM books
     ORDER BY title ASC"
);

$books = $bookStmt->fetchAll();

// Process new copy registration
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $book_id = filter_input(INPUT_POST, "book_id", FILTER_VALIDATE_INT);
    $accession_number = trim($_POST["accession_number"] ?? "");
    $shelf_location = trim($_POST["shelf_location"] ?? "");

    if (!$book_id || $accession_number === "") {
        $error = "Please select a book and enter an accession number.";
    } elseif (strlen($accession_number) > 50) {
        $error = "Accession number must not exceed 50 characters.";
    } elseif (strlen($shelf_location) > 100) {
        $error = "Shelf location must not exceed 100 characters.";
    } else {

        // Confirm that the selected book exists
        $checkBook = $conn->prepare(
            "SELECT id FROM books WHERE id = :id"
        );

        $checkBook->execute([":id" => $book_id]);

        if (!$checkBook->fetch()) {
            $error = "Selected book does not exist.";
        } else {

            try {

                $sql = "INSERT INTO book_copies
                        (book_id, accession_number, shelf_location)
                        VALUES
                        (:book_id, :accession_number, :shelf_location)";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ":book_id" => $book_id,
                    ":accession_number" => $accession_number,
                    ":shelf_location" => $shelf_location !== ""
                        ? $shelf_location
                        : null
                ]);

                $success = "Book copy registered successfully.";

            } catch (PDOException $e) {

                if ($e->getCode() === "23000") {
                    $error = "This accession number already exists.";
                } else {
                    error_log($e->getMessage());
                    $error = "Unable to register book copy.";
                }
            }
        }
    }
}

// Retrieve all registered copies
$copyStmt = $conn->query(
    "SELECT
        bc.id,
        bc.accession_number,
        bc.shelf_location,
        bc.status,
        bc.created_at,
        b.title,
        b.author
     FROM book_copies bc
     INNER JOIN books b ON bc.book_id = b.id
     ORDER BY bc.id DESC"
);

$copies = $copyStmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Copies - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>
    <h2>Book Copies Management</h2>

    <hr>

    <?php if ($error !== ""): ?>
        <p style="color:red;">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <p style="color:green;">
            <?= htmlspecialchars($success) ?>
        </p>
    <?php endif; ?>

    <h3>Register New Book Copy</h3>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <label>Select Book:</label><br>

        <select name="book_id" required>
            <option value="">Select a Book</option>

            <?php foreach ($books as $book): ?>

                <option value="<?= htmlspecialchars((string)$book["id"]) ?>">
                    <?= htmlspecialchars($book["title"]) ?>
                    - <?= htmlspecialchars($book["author"]) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <br><br>

        <label>Accession Number:</label><br>

        <input
            type="text"
            name="accession_number"
            maxlength="50"
            required
        >

        <br><br>

        <label>Shelf Location:</label><br>

        <input
            type="text"
            name="shelf_location"
            maxlength="100"
            placeholder="Example: A-01"
        >

        <br><br>

        <button type="submit">Register Book Copy</button>

    </form>

    <hr>

    <h3>Registered Book Copies</h3>

    <?php if (count($copies) > 0): ?>

        <table border="1" cellpadding="10">

            <tr>
                <th>ID</th>
                <th>Book Title</th>
                <th>Author</th>
                <th>Accession Number</th>
                <th>Shelf Location</th>
                <th>Status</th>
                <th>Created At</th>
            </tr>

            <?php foreach ($copies as $copy): ?>

                <tr>
                    <td><?= htmlspecialchars((string)$copy["id"]) ?></td>
                    <td><?= htmlspecialchars($copy["title"]) ?></td>
                    <td><?= htmlspecialchars($copy["author"]) ?></td>
                    <td><?= htmlspecialchars($copy["accession_number"]) ?></td>
                    <td><?= htmlspecialchars($copy["shelf_location"] ?? "") ?></td>
                    <td><?= htmlspecialchars($copy["status"]) ?></td>
                    <td><?= htmlspecialchars($copy["created_at"]) ?></td>
                </tr>

            <?php endforeach; ?>

        </table>

    <?php else: ?>

        <p>No book copies registered yet.</p>

    <?php endif; ?>

    <br>

    <a href="dashboard.php">Back to Admin Dashboard</a>

</body>
</html>
