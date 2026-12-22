
<?php

require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../config/db.php";

// Only administrators can access this page
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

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

// Add a new category
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $category_name = trim($_POST["category_name"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($category_name === "") {
        $error = "Category name is required.";
    } elseif (strlen($category_name) > 100) {
        $error = "Category name must not exceed 100 characters.";
    } else {
        try {
            $sql = "INSERT INTO book_categories
                    (category_name, description)
                    VALUES (:category_name, :description)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ":category_name" => $category_name,
                ":description" => $description !== "" ? $description : null
            ]);

            $success = "Book category added successfully.";

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "This category already exists.";
            } else {
                error_log($e->getMessage());
                $error = "Something went wrong. Please try again.";
            }
        }
    }
}

// Retrieve all categories
$stmt = $conn->query(
    "SELECT id, category_name, description, created_at
     FROM book_categories
     ORDER BY id DESC"
);

$categories = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Categories - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>

    <h2>Manage Book Categories</h2>

    <hr>

    <h3>Add New Category</h3>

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

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <label>Category Name:</label><br>

        <input
            type="text"
            name="category_name"
            maxlength="100"
            required
        >

        <br><br>

        <label>Description:</label><br>

        <textarea
            name="description"
            rows="4"
            cols="40"
        ></textarea>

        <br><br>

        <button type="submit">Add Category</button>

    </form>

    <hr>

    <h3>Existing Book Categories</h3>

    <?php if (count($categories) > 0): ?>

        <table border="1" cellpadding="10">

            <tr>
                <th>ID</th>
                <th>Category Name</th>
                <th>Description</th>
                <th>Created At</th>
            </tr>

            <?php foreach ($categories as $category): ?>

                <tr>
                    <td><?= htmlspecialchars((string)$category["id"]) ?></td>

                    <td>
                        <?= htmlspecialchars($category["category_name"]) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($category["description"] ?? "") ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($category["created_at"]) ?>
                    </td>
                </tr>

            <?php endforeach; ?>

        </table>

    <?php else: ?>

        <p>No book categories found.</p>

    <?php endif; ?>

    <br>

    <a href="dashboard.php">Back to Admin Dashboard</a>

</body>

</html>
