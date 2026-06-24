<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AAU Digital Project Showcase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="css/style.css">
    <script>
    (function(){
        var saved = localStorage.getItem('aau-theme');
        var theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        document.documentElement.setAttribute('data-theme', theme);
    })();
    </script>
</head>
<body>
<header>
    <a href="index.php" class="header-brand">
        <div class="header-brand-icon">A</div>
        <h1>AAU <span>Showcase</span></h1>
    </a>
    <nav>
        <a href="index.php">Projects</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php if ($_SESSION['role'] === 'student'): ?>
                <a href="profile.php">My Profile</a>
                <a href="submit-project.php" class="nav-cta">+ Submit Project</a>
            <?php elseif ($_SESSION['role'] === 'admin'): ?>
                <a href="admin-dashboard.php">Moderation</a>
            <?php endif; ?>
            <a href="logout.php">Sign Out (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register.php" class="nav-cta">Register</a>
        <?php endif; ?>
        <button type="button" class="theme-toggle" id="themeToggle" title="Toggle dark mode" aria-label="Toggle dark mode">
            <span class="icon-moon">🌙</span>
            <span class="icon-sun">☀️</span>
        </button>
    </nav>
</header>
<div class="container">