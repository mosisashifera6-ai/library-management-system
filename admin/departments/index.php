
<?php

require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../config/db.php";

// Check whether the user is logged in
if (!isLoggedIn()) {
    header("Location: ../../auth/login.php");
    exit;
}

// Only administrators can access this page
if (!hasRole("admin")) {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// Retrieve all departments
$sql = "SELECT id, department_name, department_code, description, status
        FROM departments
        ORDER BY department_name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute();

$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Departments - Library Management System</title>
</head>

<body>

    <h1>Library Management System</h1>

    <h2>Department Management</h2>

    <p>View and manage academic departments.</p>

    <hr>

    <h3>All Departments</h3>

    <table border="1" cellpadding="10" cellspacing="0">

        <thead>

            <tr>
                <th>ID</th>
                <th>Department Name</th>
                <th>Department Code</th>
                <th>Description</th>
                <th>Status</th>
            </tr>

        </thead>

        <tbody>

            <?php if (count($departments) > 0): ?>

                <?php foreach ($departments as $department): ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars((string) $department["id"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($department["department_name"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($department["department_code"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($department["description"] ?? "") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($department["status"]) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="5">No departments found.</td>
                </tr>

            <?php endif; ?>

        </tbody>

    </table>

    <br>

    <a href="../dashboard.php">Back to Admin Dashboard</a>

</body>

</html>
