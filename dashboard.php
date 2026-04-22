<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = trim($_POST['status'] ?? 'pending');
    $allowedStatus = ['pending', 'in_progress', 'completed'];

    if ($title === '') {
        $errors[] = 'Task title is required.';
    }
    if (!in_array($status, $allowedStatus, true)) {
        $errors[] = 'Invalid task status.';
    }

    if (!$errors) {
        $insert = $conn->prepare('INSERT INTO app_tasks (user_id, title, description, status, created_at) VALUES (?, ?, ?, ?, NOW())');
        $insert->bind_param('isss', $userId, $title, $description, $status);
        $insert->execute();
        $insert->close();
        header('Location: dashboard.php');
        exit;
    }
}

$stmt = $conn->prepare('SELECT id, title, description, status, created_at FROM app_tasks WHERE user_id = ? ORDER BY id DESC');
$stmt->bind_param('i', $userId);
$stmt->execute();
$tasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Dashboard';
include __DIR__ . '/header.php';
?>

<div class="card">
    <div class="profile">
        <?php $profilePic = $_SESSION['profile_pic'] ?: 'https://via.placeholder.com/52x52.png?text=U'; ?>
        <img src="<?= htmlspecialchars($profilePic) ?>" alt="Profile Picture">
        <div>
            <strong><?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?></strong><br>
            <span class="muted"><?= htmlspecialchars($_SESSION['user_email'] ?? '') ?></span>
        </div>
    </div>

    <h2>Task Dashboard</h2>
    <p class="muted">Track, review, and filter your tasks in real time.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endforeach; ?>

    <form method="post" class="card" style="margin-bottom:16px; padding:16px;">
        <h3 style="margin-bottom: 8px;">Add New Task</h3>
        <div class="grid">
            <div class="form-group">
                <label for="title">Task Title</label>
                <input type="text" id="title" name="title" required>
            </div>
            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="pending">Pending</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="3" placeholder="Task details"></textarea>
        </div>
        <button type="submit">Save Task</button>
    </form>

    <div class="form-group">
        <label for="taskSearch">Search Tasks</label>
        <input type="text" id="taskSearch" placeholder="Filter by title, description, status, or date">
    </div>

    <div class="table-wrap">
        <table id="tasksTable">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Title</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Created At</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$tasks): ?>
                    <tr>
                        <td colspan="5" class="muted">No tasks found. Add your first task above.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tasks as $task): ?>
                        <tr class="task-row">
                            <td><?= (int) $task['id'] ?></td>
                            <td class="task-title"><?= htmlspecialchars($task['title']) ?></td>
                            <td class="task-description"><?= htmlspecialchars($task['description'] ?: '-') ?></td>
                            <td><span class="badge task-status"><?= htmlspecialchars($task['status']) ?></span></td>
                            <td class="task-created"><?= htmlspecialchars($task['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('taskSearch');
    const rows = document.querySelectorAll('#tasksTable tbody tr.task-row');

    if (!searchInput || rows.length === 0) {
        return;
    }

    searchInput.addEventListener('input', function () {
        const keyword = this.value.trim().toLowerCase();

        rows.forEach(function (row) {
            const title = row.querySelector('.task-title')?.textContent.toLowerCase() || '';
            const description = row.querySelector('.task-description')?.textContent.toLowerCase() || '';
            const status = row.querySelector('.task-status')?.textContent.toLowerCase() || '';
            const created = row.querySelector('.task-created')?.textContent.toLowerCase() || '';
            const match = title.includes(keyword) || description.includes(keyword) || status.includes(keyword) || created.includes(keyword);
            row.style.display = match ? '' : 'none';
        });
    });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
