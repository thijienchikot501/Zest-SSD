<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Invalid request method.");
}

if (!isset($_POST['token']) || !isset($_POST['password'])) {
    die("Missing required fields.");
}

$token = trim($_POST['token']);
$newPassword = trim($_POST['password']);

if (empty($token)) {
    die("Token is missing.");
}

if (empty($newPassword)) {
    die("Password cannot be empty.");
}

// Find token in database
$stmt = $conn->prepare(
    "SELECT email
     FROM password_resets
     WHERE token = ?
     AND expires_at > NOW()
     LIMIT 1"
);

if (!$stmt) {
    die("Prepare Error: " . $conn->error);
}

$stmt->bind_param("s", $token);

if (!$stmt->execute()) {
    die("Execute Error: " . $stmt->error);
}

$stmt->bind_result($email);

if (!$stmt->fetch()) {
    $stmt->close();
    die("Invalid or expired token.");
}

$stmt->close();

// Hash new password
$passwordHash = password_hash(
    $newPassword,
    PASSWORD_DEFAULT
);

// Update user password
$stmt = $conn->prepare(
    "UPDATE users
     SET password = ?
     WHERE email = ?"
);

if (!$stmt) {
    die("Update Prepare Error: " . $conn->error);
}

$stmt->bind_param(
    "ss",
    $passwordHash,
    $email
);

if (!$stmt->execute()) {
    die("Update Execute Error: " . $stmt->error);
}

$stmt->close();

// Delete used token
$stmt = $conn->prepare(
    "DELETE FROM password_resets
     WHERE token = ?"
);

if (!$stmt) {
    die("Delete Prepare Error: " . $conn->error);
}

$stmt->bind_param("s", $token);

if (!$stmt->execute()) {
    die("Delete Execute Error: " . $stmt->error);
}

$stmt->close();

echo "
<!DOCTYPE html>
<html>
<head>
    <title>Password Reset Successful</title>
    <style>
        body{
            font-family: Arial, sans-serif;
            background:#f4f6f9;
            display:flex;
            justify-content:center;
            align-items:center;
            height:100vh;
        }
        .card{
            background:white;
            padding:30px;
            border-radius:10px;
            box-shadow:0 0 10px rgba(0,0,0,0.1);
            text-align:center;
            width:400px;
        }
        .success{
            color:green;
            font-size:20px;
            margin-bottom:15px;
        }
        a{
            display:inline-block;
            margin-top:15px;
            padding:10px 20px;
            background:#007bff;
            color:white;
            text-decoration:none;
            border-radius:5px;
        }
    </style>
</head>
<body>

<div class='card'>
    <div class='success'>✓ Password Updated Successfully</div>
    <p>Your password has been changed.</p>
    <a href='login.php'>Login Now</a>
</div>

</body>
</html>
";
?>