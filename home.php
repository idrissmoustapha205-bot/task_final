<?php
declare(strict_types=1);
$pageTitle = 'Welcome';
include __DIR__ . '/header.php';
?>

<div class="card hero">
    <h1>Plan Better. Work Smarter.</h1>
    <p class="muted">
        Your capstone-ready task management system with secure authentication,
        profile image upload, and a professional real-time searchable dashboard.
    </p>
    <p style="margin-top:18px;">
        <a class="btn" href="register.php">Get Started</a>
        <a class="btn btn-secondary" href="login.php">Login</a>
    </p>
</div>

<?php include __DIR__ . '/footer.php'; ?>
