<?php

require_once __DIR__ . "/../../includes/auth.php";
require_once __DIR__ . "/../../config/db.php";

// Check whether the user is logged in
if (!isLoggedIn()) {
    header("Location: ../../auth/login.php");
    exit;
}

// Only administrators can create departments
if (!hasRole("admin")) {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// Generate CSRF token if it does not exist
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$department_name = "";
$department_code = "";
$description = "";

// Process the submitted form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        http_response_code(403);
        exit("Invalid request.");
    }

    $department_name = trim($_POST["department_name"] ?? "");
    $department_code = trim($_POST["department_code"] ?? "");
    $description = trim($_POST["description"] ?? "");

    // Validate required fields
    if (empty($department_name) || empty($department_code)) {

        $error = "Department name and code are required.";

    } elseif (strlen($department_name) > 150 || strlen($department_code) > 30) {

        $error = "Department name or code is too long.";

    } else {

        try {

            $sql = "INSERT INTO departments
                    (department_name, department_code, description)
                    VALUES
                    (:department_name, :department_code, :description)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ":department_name" => $department_name,
                ":department_code" => strtoupper($department_code),
                ":description" => $description
            ]);

            header("Location: index.php?success=created");
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "Department name or code already exists.";
            } else {
                error_log($e->getMessage());
                $error = "Unable to create department. Please try again.";
            }
        }
    }
}

?>