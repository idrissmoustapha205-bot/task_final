<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/db.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '') {
        $errors[] = 'Username is required.';
    }
    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (!$errors) {
        $stmt = $conn->prepare('SELECT id, username, password, profile_pic FROM app_users WHERE username = ? LIMIT 1');
        if (!$stmt) {
            $errors[] = 'Login query failed: ' . $conn->error;
        } else {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }

        if (isset($user) && $user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_name'] = $user['username'];
            $_SESSION['user_email'] = '';
            $_SESSION['profile_pic'] = $user['profile_pic'] ?: '';
            header('Location: dashboard.php');
            exit;
        }

        $errors[] = 'Invalid login credentials.';
    }
}

$pageTitle = 'Login';
include __DIR__ . '/header.php';
?>

<div class="card" style="max-width: 520px; margin: 0 auto;">
    <h2>Login</h2>
    <p class="muted">Welcome back. Sign in to manage your tasks.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endforeach; ?>

    <form method="post">
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>
        </div>

        <button type="submit">Login</button>
    </form>
</div>

<?php include __DIR__ . '/footer.php'; ?>
