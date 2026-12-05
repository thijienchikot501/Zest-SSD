<?php
// Save as: C:\xampp\htdocs\School\dashboards\Admin\profile.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

// Database connection
try {
    $db = new PDO("mysql:host=localhost;dbname=edusmart_db;charset=utf8mb4", "root", "");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Get admin details
$adminId = $_SESSION['user_id'];
$stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 'admin'");
$stmt->execute([$adminId]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    header("Location: dashboard.php");
    exit();
}

// Handle profile update
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        // Validate
        if (empty($full_name) || empty($email)) {
            $error = "Name and email are required";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email format";
        } else {
            try {
                // Check if email exists for another user
                $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$email, $adminId]);
                
                if ($stmt->fetch()) {
                    $error = "Email already in use by another account";
                } else {
                    // Handle profile picture upload
                    $profile_picture = $admin['profile_picture'];
                    
                    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                        $uploadDir = __DIR__ . '/../../uploads/profile_pictures/';
                        
                        // Create directory if it doesn't exist
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0777, true);
                        }
                        
                        $file = $_FILES['profile_picture'];
                        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                        $fileType = mime_content_type($file['tmp_name']);
                        $fileSize = $file['size'];
                        
                        if (in_array($fileType, $allowedTypes) && $fileSize <= 2 * 1024 * 1024) {
                            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                            $filename = 'admin_' . $adminId . '_' . time() . '.' . $extension;
                            $uploadPath = $uploadDir . $filename;
                            
                            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                                // Delete old profile picture if exists
                                if (!empty($admin['profile_picture']) && file_exists(__DIR__ . '/../../' . $admin['profile_picture'])) {
                                    unlink(__DIR__ . '/../../' . $admin['profile_picture']);
                                }
                                
                                $profile_picture = 'uploads/profile_pictures/' . $filename;
                            }
                        } else {
                            $error = "Invalid file type or size (max 2MB, JPEG/PNG/GIF only)";
                        }
                    }
                    
                    if (empty($error)) {
                        $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, profile_picture = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$full_name, $email, $phone, $profile_picture, $adminId]);
                        
                        // Update session
                        $_SESSION['name'] = $full_name;
                        $_SESSION['email'] = $email;
                        
                        // Refresh admin data
                        $admin['full_name'] = $full_name;
                        $admin['email'] = $email;
                        $admin['phone'] = $phone;
                        $admin['profile_picture'] = $profile_picture;
                        
                        $success = "Profile updated successfully!";
                    }
                }
            } catch (PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    } elseif ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = "All password fields are required";
        } elseif (strlen($new_password) < 8) {
            $error = "New password must be at least 8 characters";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match";
        } else {
            // Verify current password
            if (password_verify($current_password, $admin['password'])) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$hashed_password, $adminId]);
                $success = "Password changed successfully!";
            } else {
                $error = "Current password is incorrect";
            }
        }
    }
}

// Get admin statistics
$stats = [];

// Total users
$stmt = $db->query("SELECT COUNT(*) FROM users");
$stats['total_users'] = $stmt->fetchColumn();

// Total teachers
$stmt = $db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'");
$stats['total_teachers'] = $stmt->fetchColumn();

// Total students
$stmt = $db->query("SELECT COUNT(*) FROM users WHERE role = 'student'");
$stats['total_students'] = $stmt->fetchColumn();

// Pending teachers
$stmt = $db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'pending'");
$stats['pending_teachers'] = $stmt->fetchColumn();

// Total resources
$stmt = $db->query("SELECT COUNT(*) FROM resources");
$stats['total_resources'] = $stmt->fetchColumn();

// Recent activity
$stmt = $db->prepare("
    SELECT action, description, created_at 
    FROM activity_logs 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt->execute([$adminId]);
$recentActivity = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Login history
$loginHistory = [];
try {
    $stmt = $db->prepare("
        SELECT login_time, ip_address 
        FROM login_logs 
        WHERE user_id = ? 
        ORDER BY login_time DESC 
        LIMIT 10
    ");
    $stmt->execute([$adminId]);
    $loginHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Table might not exist
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile - Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --dark: #1e293b;
            --light: #f8fafc;
            --border: #e2e8f0;
            --text: #1e293b;
            --text-light: #64748b;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: #f1f5f9;
            color: var(--text);
            line-height: 1.6;
        }

        /* Dashboard Navigation */
        .dashboard-nav {
            background: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 1rem;
            text-decoration: none;
            color: var(--dark);
            font-weight: 700;
            font-size: 1.25rem;
        }

        .nav-logo {
            width: 40px;
            height: 40px;
            background: var(--primary);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        .nav-user {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .nav-user span {
            padding: 0.5rem 1rem;
            background: var(--light);
            border-radius: 9999px;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .logout-btn {
            color: var(--danger);
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            border: 1px solid var(--danger);
            transition: all 0.2s;
        }

        .logout-btn:hover {
            background: var(--danger);
            color: white;
        }

        /* Main Container */
        .profile-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        /* Breadcrumb */
        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 2rem;
            color: var(--text-light);
        }

        .breadcrumb a {
            color: var(--primary);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        /* Profile Header */
        .profile-header {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .profile-avatar {
            position: relative;
            width: 120px;
            height: 120px;
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid white;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .avatar-placeholder {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            font-weight: 600;
            border: 4px solid white;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .profile-info h1 {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .profile-info p {
            color: var(--text-light);
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .profile-info i {
            width: 20px;
            color: var(--primary);
        }

        .profile-badge {
            display: inline-block;
            padding: 0.25rem 1rem;
            background: var(--success);
            color: white;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }

        .stat-info h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .stat-info p {
            color: var(--text-light);
            font-size: 0.875rem;
        }

        /* Profile Content */
        .profile-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        @media (max-width: 768px) {
            .profile-content {
                grid-template-columns: 1fr;
            }
        }

        .profile-card {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }

        .card-header h2 {
            font-size: 1.25rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-header h2 i {
            color: var(--primary);
        }

        .edit-btn {
            padding: 0.5rem 1rem;
            background: var(--light);
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.875rem;
        }

        .edit-btn:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            font-size: 0.875rem;
            color: var(--text);
        }

        .form-label i {
            color: var(--primary);
            width: 20px;
            margin-right: 0.5rem;
        }

        .form-input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            transition: all 0.2s;
            background: white;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }

        .form-input:read-only {
            background: var(--light);
            cursor: not-allowed;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.875rem;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(67, 97, 238, 0.2);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0d9488;
            transform: translateY(-1px);
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-success {
            background: #d1fae5;
            border: 1px solid #a7f3d0;
            color: #065f46;
        }

        .alert-danger {
            background: #fee2e2;
            border: 1px solid #fecaca;
            color: #991b1b;
        }

        /* Activity List */
        .activity-list {
            list-style: none;
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid var(--border);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: var(--light);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
        }

        .activity-content {
            flex: 1;
        }

        .activity-content p {
            margin-bottom: 0.25rem;
        }

        .activity-time {
            font-size: 0.75rem;
            color: var(--text-light);
        }

        /* File Upload */
        .file-upload {
            position: relative;
            margin-top: 1rem;
        }

        .file-upload-label {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background: var(--light);
            border: 1px dashed var(--border);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.875rem;
        }

        .file-upload-label:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .file-upload-input {
            display: none;
        }

        .file-name {
            margin-left: 1rem;
            font-size: 0.875rem;
            color: var(--text-light);
        }

        /* Form Actions */
        .form-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-info p {
                justify-content: center;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <nav class="dashboard-nav">
        <a href="dashboard.php" class="nav-brand">
            <div class="nav-logo">
                <i class="fas fa-shield-alt"></i>
            </div>
            <span>Admin Dashboard</span>
        </a>
        <div class="nav-user">
            <span><i class="fas fa-user-shield"></i> <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?></span>
            <a href="../../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </nav>

    <div class="profile-container">
        <!-- Breadcrumb -->
        <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="fas fa-chevron-right"></i>
            <span>My Profile</span>
        </div>

        <!-- Alert Messages -->
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Profile Header -->
        <div class="profile-header">
            <div class="profile-avatar">
                <?php if (!empty($admin['profile_picture']) && file_exists(__DIR__ . '/../../' . $admin['profile_picture'])): ?>
                    <img src="../../<?php echo htmlspecialchars($admin['profile_picture']); ?>" alt="Profile">
                <?php else: ?>
                    <div class="avatar-placeholder">
                        <?php 
                        $nameParts = explode(' ', trim($admin['full_name']));
                        $initials = '';
                        foreach ($nameParts as $part) {
                            if (!empty($part)) {
                                $initials .= strtoupper(substr($part, 0, 1));
                            }
                        }
                        echo substr($initials, 0, 2);
                        ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($admin['full_name']); ?></h1>
                <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($admin['email']); ?></p>
                <?php if (!empty($admin['phone'])): ?>
                    <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($admin['phone']); ?></p>
                <?php endif; ?>
                <p><i class="fas fa-calendar"></i> Joined <?php echo date('F j, Y', strtotime($admin['created_at'])); ?></p>
                <span class="profile-badge"><i class="fas fa-crown"></i> Administrator</span>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4361ee, #3a56d4);">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_users']); ?></h3>
                    <p>Total Users</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_teachers']); ?></h3>
                    <p>Teachers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_students']); ?></h3>
                    <p>Students</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['pending_teachers']); ?></h3>
                    <p>Pending Approvals</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                    <i class="fas fa-book"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_resources']); ?></h3>
                    <p>Resources</p>
                </div>
            </div>
        </div>

        <!-- Profile Content -->
        <div class="profile-content">
            <!-- Edit Profile Form -->
            <div class="profile-card">
                <div class="card-header">
                    <h2><i class="fas fa-user-edit"></i> Edit Profile</h2>
                    <button class="edit-btn" onclick="enableEdit()" id="editButton">
                        <i class="fas fa-pen"></i> Edit
                    </button>
                </div>

                <form method="POST" enctype="multipart/form-data" id="profileForm">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user"></i> Full Name
                        </label>
                        <input type="text" name="full_name" class="form-input" 
                               value="<?php echo htmlspecialchars($admin['full_name']); ?>" 
                               readonly id="fullName" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i> Email Address
                        </label>
                        <input type="email" name="email" class="form-input" 
                               value="<?php echo htmlspecialchars($admin['email']); ?>" 
                               readonly id="email" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-phone"></i> Phone Number
                        </label>
                        <input type="tel" name="phone" class="form-input" 
                               value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>" 
                               readonly id="phone" placeholder="Not provided">
                    </div>

                    <div class="form-group" id="profileUpload" style="display: none;">
                        <label class="form-label">
                            <i class="fas fa-camera"></i> Profile Picture
                        </label>
                        <div class="file-upload">
                            <label for="profile_picture" class="file-upload-label">
                                <i class="fas fa-upload"></i> Choose new picture
                            </label>
                            <input type="file" id="profile_picture" name="profile_picture" 
                                   class="file-upload-input" accept="image/jpeg,image/jpg,image/png,image/gif">
                            <span class="file-name" id="fileName"></span>
                            <small style="display: block; margin-top: 0.5rem; color: var(--text-light);">
                                Max 2MB. JPG, PNG or GIF only.
                            </small>
                        </div>
                    </div>

                    <div id="formActions" style="display: none;">
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                            <button type="button" class="btn btn-danger" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Change Password Form -->
            <div class="profile-card">
                <div class="card-header">
                    <h2><i class="fas fa-lock"></i> Change Password</h2>
                </div>

                <form method="POST" onsubmit="return validatePassword()">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i> Current Password
                        </label>
                        <input type="password" name="current_password" class="form-input" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-lock"></i> New Password
                        </label>
                        <input type="password" name="new_password" class="form-input" required minlength="8" id="newPassword">
                        <small style="color: var(--text-light);">Minimum 8 characters</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-check-circle"></i> Confirm New Password
                        </label>
                        <input type="password" name="confirm_password" class="form-input" required id="confirmPassword">
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-sync-alt"></i> Update Password
                    </button>
                </form>
            </div>

            <!-- Recent Activity -->
            <div class="profile-card">
                <div class="card-header">
                    <h2><i class="fas fa-history"></i> Recent Activity</h2>
                </div>

                <?php if (empty($recentActivity)): ?>
                    <p class="text-muted" style="color: var(--text-light); text-align: center; padding: 2rem;">
                        No recent activity found.
                    </p>
                <?php else: ?>
                    <ul class="activity-list">
                        <?php foreach ($recentActivity as $activity): ?>
                            <li class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-circle"></i>
                                </div>
                                <div class="activity-content">
                                    <p><?php echo htmlspecialchars($activity['description'] ?? $activity['action']); ?></p>
                                    <span class="activity-time">
                                        <?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?>
                                    </span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Login History -->
            <div class="profile-card">
                <div class="card-header">
                    <h2><i class="fas fa-sign-in-alt"></i> Login History</h2>
                </div>

                <?php if (empty($loginHistory)): ?>
                    <p class="text-muted" style="color: var(--text-light); text-align: center; padding: 2rem;">
                        No login history available.
                    </p>
                <?php else: ?>
                    <ul class="activity-list">
                        <?php foreach ($loginHistory as $login): ?>
                            <li class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-laptop"></i>
                                </div>
                                <div class="activity-content">
                                    <p>Logged in from <?php echo htmlspecialchars($login['ip_address'] ?? 'Unknown IP'); ?></p>
                                    <span class="activity-time">
                                        <?php echo date('M j, Y g:i A', strtotime($login['login_time'])); ?>
                                    </span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function enableEdit() {
            document.getElementById('fullName').readOnly = false;
            document.getElementById('email').readOnly = false;
            document.getElementById('phone').readOnly = false;
            document.getElementById('profileUpload').style.display = 'block';
            document.getElementById('formActions').style.display = 'block';
            document.getElementById('editButton').style.display = 'none';
            
            // Focus on first field
            document.getElementById('fullName').focus();
        }

        function cancelEdit() {
            document.getElementById('fullName').readOnly = true;
            document.getElementById('email').readOnly = true;
            document.getElementById('phone').readOnly = true;
            document.getElementById('profileUpload').style.display = 'none';
            document.getElementById('formActions').style.display = 'none';
            document.getElementById('editButton').style.display = 'block';
            
            // Reset to original values (reload page)
            location.reload();
        }

        // Preview image before upload
        document.getElementById('profile_picture')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            const fileNameSpan = document.getElementById('fileName');
            
            if (file) {
                if (file.size > 2 * 1024 * 1024) {
                    alert('File size must be less than 2MB');
                    this.value = '';
                    fileNameSpan.textContent = '';
                } else {
                    fileNameSpan.textContent = file.name;
                }
            }
        });

        // Password validation
        function validatePassword() {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            if (newPassword !== confirmPassword) {
                alert('New passwords do not match!');
                return false;
            }
            
            if (newPassword.length < 8) {
                alert('Password must be at least 8 characters long!');
                return false;
            }
            
            return true;
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>