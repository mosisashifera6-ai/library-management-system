
<?php

require_once __DIR__ . "/session.php";

// Check whether a user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Get the logged-in user's role
function getUserRole() {
    return $_SESSION['role'] ?? null;
}

// Check whether the user has a specific role
function hasRole($role) {
    return getUserRole() === $role;
}
