
<?php

require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../config/db.php";

// 1. Authentication and authorization
if (!isLoggedIn()) {
    header("Location: ../auth/login.php");
    exit;
}

if (!hasRole("librarian")) {
    http_response_code(403);
    exit("Access denied. Librarians only.");
}

// 2. Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// 3. Retrieve active students
$studentStmt = $conn->query(
    "SELECT
        u.id,
        u.full_name,
        sp.student_number
     FROM users u
     INNER JOIN student_profiles sp
        ON sp.user_id = u.id
     WHERE u.role = 'student'
       AND u.status = 'active'
     ORDER BY u.full_name ASC"
);

$students = $studentStmt->fetchAll();

// 4. Retrieve available book copies
$copySql = "
    SELECT
        bc.id,
        bc.accession_number,
        bc.shelf_location,
        b.title,
        b.author
    FROM book_copies bc
    INNER JOIN books b
        ON b.id = bc.book_id
    WHERE bc.status = 'available'
    ORDER BY b.title ASC
";

$copyStmt = $conn->query($copySql);
$copies = $copyStmt->fetchAll();

// 5. Process book issue request
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $student_id = filter_input(
        INPUT_POST,
        "student_id",
        FILTER_VALIDATE_INT
    );

    $copy_id = filter_input(
        INPUT_POST,
        "copy_id",
        FILTER_VALIDATE_INT
    );

    $loan_days = filter_input(
        INPUT_POST,
        "loan_days",
        FILTER_VALIDATE_INT
    );

    // Validate form data
    if (!$student_id || !$copy_id || !$loan_days) {

        $error = "Please complete all required fields correctly.";

    } elseif ($loan_days < 1 || $loan_days > 30) {

        $error = "Loan period must be between 1 and 30 days.";

    } else {

        try {

            // Start transaction
            $conn->beginTransaction();

            // Check and lock active student
            $studentCheck = $conn->prepare(
                "SELECT id
                 FROM users
                 WHERE id = :id
                   AND role = 'student'
                   AND status = 'active'
                 FOR UPDATE"
            );

            $studentCheck->execute([
                ":id" => $student_id
            ]);

            if (!$studentCheck->fetch()) {
                throw new Exception(
                    "Selected student is not active."
                );
            }

            // Check and lock available book copy
            $copyCheck = $conn->prepare(
                "SELECT id
                 FROM book_copies
                 WHERE id = :id
                   AND status = 'available'
                 FOR UPDATE"
            );

            $copyCheck->execute([
                ":id" => $copy_id
            ]);

            if (!$copyCheck->fetch()) {
                throw new Exception(
                    "Selected book copy is not available."
                );
            }

            // Calculate dates
            $issue_date = date("Y-m-d");

            $due_date = date(
                "Y-m-d",
                strtotime("+".$loan_days." days")
            );

            // Insert loan record
            $loanInsert = $conn->prepare(
                "INSERT INTO book_loans
                (
                    copy_id,
                    student_id,
                    issued_by,
                    issue_date,
                    due_date,
                    status
                )
                VALUES
                (
                    :copy_id,
                    :student_id,
                    :issued_by,
                    :issue_date,
                    :due_date,
                    'borrowed'
                )"
            );

            $loanInsert->execute([
                ":copy_id" => $copy_id,
                ":student_id" => $student_id,
                ":issued_by" => $_SESSION["user_id"],
                ":issue_date" => $issue_date,
                ":due_date" => $due_date
            ]);

            // Update book copy status
            $copyUpdate = $conn->prepare(
                "UPDATE book_copies
                 SET status = 'borrowed'
                 WHERE id = :id
                   AND status = 'available'"
            );

            $copyUpdate->execute([
                ":id" => $copy_id
            ]);

            if ($copyUpdate->rowCount() !== 1) {
                throw new Exception(
                    "Unable to update book copy status."
                );
            }

            // Save all database changes
            $conn->commit();

            $success = "Book issued successfully. Due date: "
                . $due_date;

            // Refresh available book copies
            $copyStmt = $conn->query($copySql);
            $copies = $copyStmt->fetchAll();

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log($e->getMessage());

            $error = $e instanceof Exception
                ? $e->getMessage()
                : "Unable to issue book. Please try again.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Issue Book - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>

    <h2>Issue Book Management</h2>

    <hr>

    <!-- Display error message -->
    <?php if ($error !== ""): ?>

        <p style="color:red;">
            <?= htmlspecialchars($error) ?>
        </p>

    <?php endif; ?>

    <!-- Display success message -->
    <?php if ($success !== ""): ?>

        <p style="color:green;">
            <?= htmlspecialchars($success) ?>
        </p>

    <?php endif; ?>

    <h3>Issue a Book to Student</h3>

    <form method="POST">

        <!-- CSRF protection -->
        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <!-- Student selection -->
        <label>Select Student:</label>

        <br><br>

        <select name="student_id" required>

            <option value="">Select Student</option>

            <?php foreach ($students as $student): ?>

                <option
                    value="<?= htmlspecialchars((string)$student["id"]) ?>"
                    <?= (
                        isset($student_id) &&
                        (int)$student_id === (int)$student["id"]
                    ) ? "selected" : "" ?>
                >

                    <?= htmlspecialchars($student["full_name"]) ?>

                    (<?= htmlspecialchars($student["student_number"]) ?>)

                </option>

            <?php endforeach; ?>

        </select>

        <br><br>

        <!-- Book copy selection -->
        <label>Select Available Book Copy:</label>

        <br><br>

        <select name="copy_id" required>

            <option value="">Select Book Copy</option>

            <?php foreach ($copies as $copy): ?>

                <option
                    value="<?= htmlspecialchars((string)$copy["id"]) ?>"
                    <?= (
                        isset($copy_id) &&
                        (int)$copy_id === (int)$copy["id"]
                    ) ? "selected" : "" ?>
                >

                    <?= htmlspecialchars($copy["title"]) ?>

                    - <?= htmlspecialchars($copy["author"]) ?>

                    | Accession:
                    <?= htmlspecialchars($copy["accession_number"]) ?>

                    | Shelf:
                    <?= htmlspecialchars(
                        $copy["shelf_location"] ?? "Not assigned"
                    ) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <br><br>

        <!-- Loan period -->
        <label>Loan Period (Days):</label>

        <br><br>

        <input
            type="number"
            name="loan_days"
            min="1"
            max="30"
            value="<?= htmlspecialchars((string)($loan_days ?? 14)) ?>"
            required
        >

        <br><br>

        <button
            type="submit"
            <?= count($copies) === 0 || count($students) === 0
                ? "disabled"
                : "" ?>
        >
            Issue Book
        </button>

    </form>

    <hr>

    <h3>Information</h3>

    <p>
        Available students:
        <?= count($students) ?>
    </p>

    <p>
        Available book copies:
        <?= count($copies) ?>
    </p>

    <hr>

    <a href="dashboard.php">
        Back to Librarian Dashboard
    </a>

</body>

</html>
