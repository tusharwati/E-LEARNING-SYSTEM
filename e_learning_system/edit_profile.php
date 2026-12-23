<?php
include 'auth.php';
start_secure_session();
include 'db_config.php';

require_login('edit_profile.php', 'login.php', $conn);

$user_id = $_SESSION['user_id'];
$sql_user = "SELECT name, email, password FROM users WHERE id = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$result_user = $stmt_user->get_result();
$user = $result_user->fetch_assoc();

$name = $user['name'];
$email = $user['email'];
$current_password = '';
$password = '';
$error_message = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    require_valid_csrf();
    $name = trim($_POST['name']);
    $email = normalize_email($_POST['email'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $password = $_POST['password'] ?? '';

    if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Enter a valid name and email address.";
    } elseif ($current_password === '' || !password_verify($current_password, $user['password'])) {
        $error_message = "Enter your current password correctly.";
    } elseif (!validate_password($password)) {
        $error_message = "Password must be at least 8 characters and include uppercase, lowercase, and a number.";
    } else {
        $unique_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
        $unique_stmt->bind_param("si", $email, $user_id);
        $unique_stmt->execute();
        if ($unique_stmt->get_result()->fetch_assoc()) {
            $error_message = "That email address is already in use.";
        }
    }

    if ($error_message === '') {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $email_changed = normalize_email($user['email']) !== $email;
        if ($email_changed) {
            $token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token);
            $expires = date('Y-m-d H:i:s', time() + 86400);
            $stmt_update = $conn->prepare(
                "UPDATE users
                 SET name = ?, email = ?, password = ?, email_verified = 0,
                     verification_token = ?, verification_expires = ?
                 WHERE id = ?"
            );
            $stmt_update->bind_param(
                "sssssi",
                $name,
                $email,
                $password_hash,
                $token_hash,
                $expires,
                $user_id
            );
        } else {
            $stmt_update = $conn->prepare(
                "UPDATE users SET name = ?, email = ?, password = ? WHERE id = ?"
            );
            $stmt_update->bind_param("sssi", $name, $email, $password_hash, $user_id);
        }

        if ($stmt_update->execute()) {
            if ($email_changed) {
                send_verification_email($email, $name, verification_url($token));
                $_SESSION['auth_message'] = 'Profile updated. Verify your new email address before logging in again.';
            }
            header("Location: profile.php");
            exit();
        } else {
            $error_message = "An error occurred. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile | E-Learning</title>
    <style>
       /* General Styles */
body {
    font-family: 'Poppins', sans-serif;
    background: linear-gradient(to right, #f8f9fa, #ffecec);
    margin: 0;
    padding: 0;
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    animation: fadeIn 0.6s ease-in-out;
}

/* Profile Container */
.edit-profile-container {
    background: #fff;
    padding: 25px;
    box-shadow: 0px 8px 16px rgba(0, 0, 0, 0.2);
    border-radius: 12px;
    text-align: center;
    width: 100%;
    max-width: 450px;
    transition: transform 0.3s ease-in-out;
}

.edit-profile-container:hover {
    transform: scale(1.02);
}

/* Form Styles */
.form-group {
    margin-bottom: 20px;
    text-align: left;
}

label {
    font-weight: bold;
    display: block;
    color: #333;
}

input {
    width: 100%;
    padding: 10px;
    border: 2px solid #ccc;
    border-radius: 8px;
    margin-top: 5px;
    transition: border-color 0.3s ease-in-out;
    font-size: 16px;
}

input:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0px 0px 5px rgba(0, 123, 255, 0.4);
}

/* Buttons */
.btn {
    display: inline-block;
    margin-top: 15px;
    padding: 12px 18px;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    font-size: 16px;
    transition: all 0.3s ease-in-out;
}

.btn-primary {
    background:rgb(53, 41, 129);
    color: white;
    border: none;
}

.btn-primary:hover {
    background:rgb(174, 167, 255);
    transform: scale(1.05);
}

.btn-secondary {
    background: rgb(53, 41, 129);
    color: white;
    border: none;
}

.btn-secondary:hover {
    background:rgb(174, 167, 255);
    transform: scale(1.05);
}

/* Error Message */
.error {
    color: red;
    font-size: 14px;
    margin-bottom: 15px;
}

/* Animations */
@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(-20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Responsive Design */
@media (max-width: 600px) {
    .edit-profile-container {
        width: 90%;
        padding: 20px;
    }
}

    </style>
</head>
<body>
    <div class="edit-profile-container">
        <h2>Edit Profile</h2>
        <?php if (!empty($error_message)): ?>
            <p class="error"><?= htmlspecialchars($error_message) ?></p>
        <?php endif; ?>
        <form action="edit_profile.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <div class="form-group">
                <label for="name">Name:</label>
                <input type="text" id="name" name="name" value="<?= htmlspecialchars($name) ?>" required>
            </div>
            <div class="form-group">
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" required>
            </div>
            <div class="form-group">
                <label for="current_password">Current password:</label>
                <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="form-group">
                <label for="password">New password:</label>
                <input type="password" id="password" name="password" required
                    pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}">
            </div>
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="profile.php" class="btn btn-secondary">Cancel</a>
        </form>
    </div>
</body>
</html>
