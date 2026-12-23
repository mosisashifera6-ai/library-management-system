<?php
require_once __DIR__ . "/../includes/session.php";
require_once __DIR__ . "/../config/db.php";
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    if ($email === "" || $password === "") {
        $error = "Please enter your email and password.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        $stmt = $conn->prepare("SELECT id,full_name,email,password_hash,role,status FROM users WHERE email=:email LIMIT 1");
        $stmt->execute([":email"=>$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password,$user["password_hash"]) && $user["status"] === "active") {
            session_regenerate_id(true);
            $_SESSION["user_id"]=$user["id"]; $_SESSION["full_name"]=$user["full_name"]; $_SESSION["email"]=$user["email"]; $_SESSION["role"]=$user["role"];
            $routes=["student"=>"../student/dashboard.php","lecturer"=>"../lecturer/dashboard.php","librarian"=>"../librarian/dashboard.php","admin"=>"../admin/dashboard.php"];
            if(isset($routes[$user["role"]])){header("Location: ".$routes[$user["role"]]);exit;}
            $error="This account has an unsupported role.";
        } else {
            $error = $user && $user["status"] !== "active" ? "Your account is not active yet. Please contact the library administrator." : "Invalid email or password.";
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login | University Library</title><link rel="stylesheet" href="../assets/css/style.css"></head><body><main class="auth-shell"><section class="auth-card"><div class="auth-brand"><div class="brand-mark">AU</div><h1>University Library</h1><div class="sub">Sign in to your library account</div></div><?php if($error): ?><div class="alert" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?><form method="POST" action=""><div class="form-group"><label for="email">Email address</label><input id="email" type="email" name="email" autocomplete="username" required value="<?= htmlspecialchars($_POST["email"] ?? "") ?>"></div><div class="form-group"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div><button class="btn btn-primary" type="submit">Sign in</button></form><div class="auth-links">New student? <a href="register.php">Create an account</a><br><a href="../index.php">← Back to home</a></div></section></main></body></html>