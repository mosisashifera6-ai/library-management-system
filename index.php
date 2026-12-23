<?php
require_once __DIR__ . "/includes/session.php";
$isLoggedIn = isset($_SESSION["user_id"]);
$role = $_SESSION["role"] ?? null;
$dashboard = ["admin"=>"admin/dashboard.php","librarian"=>"librarian/dashboard.php","lecturer"=>"lecturer/dashboard.php","student"=>"student/dashboard.php"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <meta name="description" content="Discover books, borrow learning materials and explore digital academic resources through the University Library.">
    <title>University Library | Discover More</title>
    <link rel="preconnect" href="https://images.unsplash.com">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="home-page">
<header class="site-header">
    <a class="brand" href="index.php" aria-label="University Library home">
        <span class="brand-mark">UL</span>
        <span class="brand-copy">UNIVERSITY LIBRARY<small>WOLISO CAMPUS</small></span>
    </a>
    <nav class="nav-links" aria-label="Main navigation">
        <a href="#services">Services</a>
        <a href="#about">About</a>
        <?php if ($isLoggedIn && isset($dashboard[$role])): ?>
            <a class="btn btn-primary nav-cta" href="<?= htmlspecialchars($dashboard[$role], ENT_QUOTES, "UTF-8") ?>">Open dashboard</a>
        <?php else: ?>
            <a href="auth/login.php">Login</a>
            <a class="btn btn-primary nav-cta" href="auth/register.php">Create account <span aria-hidden="true">↗</span></a>
        <?php endif; ?>
    </nav>
</header>

<main>
    <section class="hero">
        <div class="hero-copy">
            <div class="eyebrow"><span></span> A WORLD OF KNOWLEDGE</div>
            <h1>Enter a world<br>of <em>possibilities.</em></h1>
            <p class="hero-description">Explore the shelves. Find your next idea. Access the books and academic resources that move your learning forward.</p>
            <div class="hero-actions">
                <a class="btn btn-primary" href="auth/login.php">Explore the library <span aria-hidden="true">↗</span></a>
                <a class="text-link" href="#services">Discover our services <span aria-hidden="true">↓</span></a>
            </div>
            <div class="hero-note"><span class="note-line"></span> KNOWLEDGE HAS NO LIMITS</div>
        </div>

        <div class="hero-visual" aria-label="Photograph of a real library filled with books">
            <img
                src="https://images.unsplash.com/photo-1688411485610-28dc9301a62d?auto=format&fit=crop&w=1800&q=85"
                alt="A spacious modern library with bookshelves, reading areas and visitors"
                fetchpriority="high">
            <div class="visual-shade"></div>
            <div class="visual-label"><span class="live-dot"></span> YOUR CAMPUS LIBRARY</div>
            <div class="floating-book-card">
                <div class="book-card-top"><span>THE NEXT CHAPTER</span><span>01 / 03</span></div>
                <div class="book-stack" aria-hidden="true"><i></i><i></i><i></i></div>
                <strong>Read. Learn. Grow.</strong>
                <small>Your journey starts here.</small>
            </div>
            <div class="visual-caption">A quiet place for curious minds.</div>
        </div>
        <div class="hero-index" aria-hidden="true">01 — KNOWLEDGE / DISCOVERY / LEARNING</div>
    </section>

    <section class="intro-strip" id="about">
        <span class="strip-kicker">MORE THAN BOOKS</span>
        <p>A connected library experience built to support <strong>every curious mind.</strong></p>
        <span class="strip-mark" aria-hidden="true">✳</span>
    </section>

    <section class="section services-section" id="services">
        <div class="section-heading">
            <div class="eyebrow dark-eyebrow">THE LIBRARY EXPERIENCE</div>
            <h2>Everything you need<br>to <em>keep discovering.</em></h2>
            <p class="muted">From the printed page to digital learning, access essential library services in one place.</p>
        </div>
        <div class="feature-grid">
            <article class="feature-card">
                <div class="feature-number">01</div>
                <div class="feature-symbol" aria-hidden="true">⌕</div>
                <h3>Discover books</h3>
                <p>Search the collection and find the learning materials you need.</p>
                <a href="auth/login.php">Explore collection <span aria-hidden="true">↗</span></a>
            </article>
            <article class="feature-card">
                <div class="feature-number">02</div>
                <div class="feature-symbol" aria-hidden="true">▤</div>
                <h3>Digital resources</h3>
                <p>Find approved academic materials and continue learning online.</p>
                <a href="auth/login.php">View resources <span aria-hidden="true">↗</span></a>
            </article>
            <article class="feature-card">
                <div class="feature-number">03</div>
                <div class="feature-symbol" aria-hidden="true">↗</div>
                <h3>Manage your reading</h3>
                <p>Keep track of borrowed books, due dates and reservations.</p>
                <a href="auth/login.php">Manage account <span aria-hidden="true">↗</span></a>
            </article>
        </div>
    </section>

    <section class="closing-section">
        <div>
            <div class="eyebrow">YOUR NEXT CHAPTER STARTS HERE</div>
            <h2>Make room for<br><em>new ideas.</em></h2>
        </div>
        <a class="btn btn-light" href="<?= $isLoggedIn && isset($dashboard[$role]) ? htmlspecialchars($dashboard[$role], ENT_QUOTES, "UTF-8") : "auth/register.php" ?>">
            <?= $isLoggedIn && isset($dashboard[$role]) ? "Open your dashboard" : "Join the library" ?> <span aria-hidden="true">↗</span>
        </a>
    </section>
</main>

<footer class="site-footer">
    <a class="footer-brand" href="index.php">UNIVERSITY LIBRARY<span>WOLISO CAMPUS</span></a>
    <span>© <?= date("Y") ?> University Library Management System</span>
    <a href="#top" onclick="window.scrollTo({top:0,behavior:'smooth'});return false;">Back to top ↑</a>
</footer>
<script src="assets/js/script.js"></script>
</body>
</html>
