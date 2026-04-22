<?php
declare(strict_types=1);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
session_start();
require __DIR__ . '/db.php';

$errors = [];
$success = '';

/**
 * Return available columns from app_users so queries can match actual schema.
 *
 * @return array<string, bool>
 */
function getUserColumns(mysqli $conn): array
{
    $columns = [];
    $result = $conn->query('SHOW COLUMNS FROM app_users');
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            if (isset($row['Field'])) {
                $columns[(string) $row['Field']] = true;
            }
        }
        $result->free();
    }
    return $columns;
}

function uploadErrorMessage(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_OK:
            return 'UPLOAD_ERR_OK';
        case UPLOAD_ERR_INI_SIZE:
            return 'UPLOAD_ERR_INI_SIZE: The uploaded file exceeds upload_max_filesize in php.ini.';
        case UPLOAD_ERR_FORM_SIZE:
            return 'UPLOAD_ERR_FORM_SIZE: The uploaded file exceeds MAX_FILE_SIZE from the form.';
        case UPLOAD_ERR_PARTIAL:
            return 'UPLOAD_ERR_PARTIAL: The file was only partially uploaded.';
        case UPLOAD_ERR_NO_FILE:
            return 'UPLOAD_ERR_NO_FILE: No file was uploaded.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'UPLOAD_ERR_NO_TMP_DIR: Missing temporary upload directory.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'UPLOAD_ERR_CANT_WRITE: Failed to write file to disk.';
        case UPLOAD_ERR_EXTENSION:
            return 'UPLOAD_ERR_EXTENSION: A PHP extension stopped the upload.';
        default:
            return 'UNKNOWN_UPLOAD_ERROR';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $profilePath = null;
    $exists = null;

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }

    // Handle profile picture upload with diagnostics.
    if (isset($_FILES['profile_pic']) && isset($_FILES['profile_pic']['error']) && $_FILES['profile_pic']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['profile_pic']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Profile image upload failed at PHP upload stage: ' . uploadErrorMessage((int) $_FILES['profile_pic']['error']);
        } else {
            $tmpName = $_FILES['profile_pic']['tmp_name'];
            $fileSize = (int) $_FILES['profile_pic']['size'];
            $originalName = $_FILES['profile_pic']['name'];
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $maxSize = 2 * 1024 * 1024;

            if (!in_array($ext, $allowed, true)) {
                $errors[] = 'Invalid extension "' . $ext . '". Allowed: jpg, jpeg, png, gif, webp.';
            }
            if ($fileSize > $maxSize) {
                $errors[] = 'File too large: ' . $fileSize . ' bytes. Max allowed is ' . $maxSize . ' bytes (2MB).';
            }
            if (!is_uploaded_file($tmpName)) {
                $errors[] = 'Temporary upload file is invalid. tmp_name: ' . $tmpName;
            }

            if (!$errors) {
                $newName = uniqid('profile_', true) . '.' . $ext;
                $targetDir = 'assets/uploads/';
                $targetPath = $targetDir . $newName;

                if (!is_dir($targetDir)) {
                    if (!mkdir($targetDir, 0775, true)) {
                        $errors[] = 'Could not create uploads folder at: ' . $targetDir;
                    }
                }

                if (!$errors && !is_writable($targetDir)) {
                    $errors[] = 'Uploads folder is not writable: ' . $targetDir;
                }

                if (!$errors && !@move_uploaded_file($tmpName, $targetPath)) {
                    $errors[] = 'Could not save profile image. Destination path: ' . $targetPath;
                    $errors[] = 'Folder writable check: ' . (is_writable($targetDir) ? 'YES' : 'NO');
                    $errors[] = 'tmp_name exists: ' . (file_exists($tmpName) ? 'YES' : 'NO');
                    $lastError = error_get_last();
                    if ($lastError !== null) {
                        $errors[] = 'PHP last error: ' . $lastError['message'];
                    }
                } else {
                    $profilePath = 'assets/uploads/' . $newName;
                }
            }
        }
    }

    if (!$errors) {
        $columns = getUserColumns($conn);
        if (!$columns) {
            $errors[] = 'Could not read app_users schema. Please verify table exists in task_db.';
        }
    }

    if (!$errors) {
        $identityColumn = isset($columns['email']) ? 'email' : (isset($columns['username']) ? 'username' : null);
        if ($identityColumn === null) {
            $errors[] = 'app_users must contain at least one identity column: email or username.';
        }
    }

    if (!$errors) {
        $identityValue = $identityColumn === 'email' ? $email : $name;
        $checkSql = "SELECT id FROM app_users WHERE {$identityColumn} = ? LIMIT 1";
        $check = $conn->prepare($checkSql);
        if (!$check) {
            $errors[] = 'User check query failed: ' . $conn->error;
        } else {
            $check->bind_param('s', $identityValue);
            $check->execute();
            $exists = $check->get_result()->fetch_assoc();
            $check->close();
        }

        if (!$errors && !empty($exists)) {
            $errors[] = $identityColumn === 'email' ? 'Email already registered.' : 'Username already registered.';
        }
    }

    if (!$errors) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $insertColumns = [];
        $insertValues = [];
        $types = '';

        if (isset($columns['name'])) {
            $insertColumns[] = 'name';
            $insertValues[] = $name;
            $types .= 's';
        }
        if (isset($columns['username'])) {
            $insertColumns[] = 'username';
            $insertValues[] = $name;
            $types .= 's';
        }
        if (isset($columns['email'])) {
            $insertColumns[] = 'email';
            $insertValues[] = $email;
            $types .= 's';
        }
        if (isset($columns['password'])) {
            $insertColumns[] = 'password';
            $insertValues[] = $passwordHash;
            $types .= 's';
        }
        if (isset($columns['profile_pic'])) {
            $insertColumns[] = 'profile_pic';
            $insertValues[] = $profilePath;
            $types .= 's';
        }

        if (!in_array('password', $insertColumns, true)) {
            $errors[] = 'app_users table is missing required column: password.';
        } else {
            $placeholders = implode(', ', array_fill(0, count($insertColumns), '?'));
            $insertSql = 'INSERT INTO app_users (' . implode(', ', $insertColumns) . ') VALUES (' . $placeholders . ')';
            $stmt = $conn->prepare($insertSql);

            if (!$stmt) {
                $errors[] = 'Insert query failed: ' . $conn->error;
            } else {
                $params = [$types];
                foreach ($insertValues as $key => $value) {
                    $params[] = &$insertValues[$key];
                }
                call_user_func_array([$stmt, 'bind_param'], $params);
                if ($stmt->execute()) {
                    $success = 'Registration completed. You can now login.';
                } else {
                    $errors[] = 'Registration failed: ' . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

$pageTitle = 'Register';
include __DIR__ . '/header.php';
?>

<div class="card" style="max-width: 560px; margin: 0 auto;">
    <h2>Create Your Account</h2>
    <p class="muted">Fill in your details to access the dashboard.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endforeach; ?>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <div class="form-group">
            <label for="name">Full Name</label>
            <input type="text" id="name" name="name" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>
        </div>

        <div class="form-group">
            <label for="profile_pic">Profile Picture (optional)</label>
            <input type="file" id="profile_pic" name="profile_pic" accept=".jpg,.jpeg,.png,.gif,.webp,image/*">
        </div>

        <button type="submit">Register</button>
    </form>
</div>

<?php include __DIR__ . '/footer.php'; ?>
