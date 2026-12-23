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
        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password_hash, role, status
             FROM users
             WHERE email = :email
             LIMIT 1"
        );
        $stmt->execute([":email" => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user["password_hash"]) && $user["status"] === "active") {
            session_regenerate_id(true);
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["role"] = $user["role"];

            $routes = [
                "student" => "../student/dashboard.php",
                "lecturer" => "../lecturer/dashboard.php",
                "librarian" => "../librarian/dashboard.php",
                "admin" => "../admin/dashboard.php"
            ];

            if (isset($routes[$user["role"]])) {
                header("Location: " . $routes[$user["role"]]);
                exit;
            }

            $error = "This account has an unsupported role.";
        } else {
            $error = $user && $user["status"] !== "active"
                ? "Your account is not active yet. Please contact the library administrator."
                : "Invalid email or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in | University Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-showcase" aria-label="Library introduction">
            <a class="login-brand" href="../index.php">
                <span class="login-brand-mark">L</span>
                <span>UNIVERSITY LIBRARY<small>KNOWLEDGE • DISCOVERY • GROWTH</small></span>
            </a>

            <div class="login-showcase-copy">
                <span class="login-eyebrow"><i></i> YOUR DIGITAL LIBRARY</span>
                <h1>Knowledge opens <em>every door.</em></h1>
                <p>Discover books, access academic resources, and manage your library activities in one place.</p>
            </div>

            <div class="login-showcase-bottom">
                <span>READ. LEARN. GROW.</span>
                <span>01 / LIBRARY PORTAL</span>
            </div>
        </section>

        <section class="login-panel">
            <div class="login-form-wrap">
                <a class="login-mobile-brand" href="../index.php">← University Library</a>
                <span class="login-eyebrow login-dark-eyebrow">WELCOME BACK</span>
                <h2>Sign in to your account</h2>
                <p class="login-intro">Enter your account details to continue to the library portal.</p>

                <?php if ($error): ?>
                    <div class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?></div>
                <?php endif; ?>

                <form method="POST" action="" class="login-form">
                    <div class="login-field">
                        <label for="email">Email address</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            placeholder="you@example.com"
                            autocomplete="username"
                            required
                            value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                        >
                    </div>

                    <div class="login-field">
                        <div class="login-label-row">
                            <label for="password">Password</label>
                        </div>
                        <div class="login-password-wrap">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >
                            <button class="password-toggle" type="button" id="togglePassword" aria-label="Show password" aria-pressed="false">Show</button>
                        </div>
                    </div>

                    <button class="login-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
                </form>

                <div class="login-divider"><span>SECURE LIBRARY ACCESS</span></div>

                <p class="login-register">New student? <a href="register.php">Create an account</a></p>
                <a class="login-home-link" href="../index.php">← Back to library homepage</a>
                <p class="login-security-note">Your account access is protected by your library login credentials.</p>
            </div>
        </section>
    </main>

    <script>
    (() => {
        const password = document.getElementById("password");
        const toggle = document.getElementById("togglePassword");

        toggle.addEventListener("click", () => {
            const showing = password.type === "text";
            password.type = showing ? "password" : "text";
            toggle.textContent = showing ? "Show" : "Hide";
            toggle.setAttribute("aria-label", showing ? "Show password" : "Hide password");
            toggle.setAttribute("aria-pressed", String(!showing));
        });
    })();
    </script>
</body>
</html>
