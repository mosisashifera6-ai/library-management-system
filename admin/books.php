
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

// Get book categories
$categoryStmt = $conn->query(
    "SELECT id, category_name
     FROM book_categories
     ORDER BY category_name ASC"
);

$categories = $categoryStmt->fetchAll();

// Process book registration
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $category_id = filter_input(INPUT_POST, "category_id", FILTER_VALIDATE_INT);
    $title = trim($_POST["title"] ?? "");
    $author = trim($_POST["author"] ?? "");
    $isbn = trim($_POST["isbn"] ?? "");
    $publisher = trim($_POST["publisher"] ?? "");
    $publication_year = trim($_POST["publication_year"] ?? "");
    $edition = trim($_POST["edition"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if (!$category_id || $title === "" || $author === "") {
        $error = "Please provide a valid category, title, and author.";
    } elseif (strlen($title) > 200 || strlen($author) > 150) {
        $error = "Title or author is too long.";
    } elseif (strlen($isbn) > 30 || strlen($publisher) > 150 || strlen($edition) > 50) {
        $error = "One or more fields exceed the allowed length.";
    } elseif (
        $publication_year !== "" &&
        (!preg_match('/^\d{4}$/', $publication_year) ||
         (int)$publication_year < 1901 ||
         (int)$publication_year > 2155)
    ) {
        $error = "Please enter a valid publication year.";
    } else {

        // Confirm that the selected category exists
        $checkCategory = $conn->prepare(
            "SELECT id FROM book_categories WHERE id = :id"
        );

        $checkCategory->execute([":id" => $category_id]);

        if (!$checkCategory->fetch()) {
            $error = "Selected category does not exist.";
        } else {

            try {
                $sql = "INSERT INTO books
                    (category_id, title, author, isbn, publisher,
                     publication_year, edition, description)
                    VALUES
                    (:category_id, :title, :author, :isbn, :publisher,
                     :publication_year, :edition, :description)";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ":category_id" => $category_id,
                    ":title" => $title,
                    ":author" => $author,
                    ":isbn" => $isbn !== "" ? $isbn : null,
                    ":publisher" => $publisher !== "" ? $publisher : null,
                    ":publication_year" => $publication_year !== "" ? $publication_year : null,
                    ":edition" => $edition !== "" ? $edition : null,
                    ":description" => $description !== "" ? $description : null
                ]);

                $success = "Book registered successfully.";

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "Unable to register the book. Please try again.";
            }
        }
    }
}

// Retrieve registered books
$bookStmt = $conn->query(
    "SELECT b.id, b.title, b.author, b.isbn,
            c.category_name, b.created_at
     FROM books b
     INNER JOIN book_categories c ON b.category_id = c.id
     ORDER BY b.id DESC"
);

$books = $bookStmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Books - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>
    <h2>Book Registration</h2>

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

    <h3>Register New Book</h3>

    <form method="POST">

        <input type="hidden" name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

        <label>Book Title:</label><br>
        <input type="text" name="title" maxlength="200" required>
        <br><br>

        <label>Author:</label><br>
        <input type="text" name="author" maxlength="150" required>
        <br><br>

        <label>Book Category:</label><br>

        <select name="category_id" required>
            <option value="">Select Category</option>

            <?php foreach ($categories as $category): ?>
                <option value="<?= htmlspecialchars((string)$category["id"]) ?>">
                    <?= htmlspecialchars($category["category_name"]) ?>
                </option>
            <?php endforeach; ?>

        </select>

        <br><br>

        <label>ISBN:</label><br>
        <input type="text" name="isbn" maxlength="30">
        <br><br>

        <label>Publisher:</label><br>
        <input type="text" name="publisher" maxlength="150">
        <br><br>

        <label>Publication Year:</label><br>
        <input type="number" name="publication_year" min="1901" max="2155">
        <br><br>

        <label>Edition:</label><br>
        <input type="text" name="edition" maxlength="50">
        <br><br>

        <label>Description:</label><br>
        <textarea name="description" rows="4" cols="40"></textarea>

        <br><br>

        <button type="submit">Register Book</button>

    </form>

    <hr>

    <h3>Registered Books</h3>

    <?php if (count($books) > 0): ?>

        <table border="1" cellpadding="10">
            <tr>
                <th>ID</th>
                <th>Title</th>
                <th>Author</th>
                <th>Category</th>
                <th>ISBN</th>
                <th>Created At</th>
            </tr>

            <?php foreach ($books as $book): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$book["id"]) ?></td>
                    <td><?= htmlspecialchars($book["title"]) ?></td>
                    <td><?= htmlspecialchars($book["author"]) ?></td>
                    <td><?= htmlspecialchars($book["category_name"]) ?></td>
                    <td><?= htmlspecialchars($book["isbn"] ?? "") ?></td>
                    <td><?= htmlspecialchars($book["created_at"]) ?></td>
                </tr>
            <?php endforeach; ?>

        </table>

    <?php else: ?>

        <p>No books registered yet.</p>

    <?php endif; ?>

    <br>

    <a href="dashboard.php">Back to Admin Dashboard</a>

</body>
</html>
