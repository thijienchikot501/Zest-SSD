<?php
// Save as: C:\xampp\htdocs\School\dashboards\Admin\settings.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

$db = Database::getInstance()->getConnection();
$adminId = $_SESSION['user_id'];
$adminName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Admin';

// Get admin's profile information
$profilePicture = '';
$adminEmail = '';
$adminPhone = '';
$adminBio = '';
$adminRole = 'Administrator';
$adminCreatedAt = '';

try {
    $stmt = $db->prepare("SELECT id, full_name, email, profile_picture, phone, bio, role, created_at FROM users WHERE id = ?");
    $stmt->execute([$adminId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $adminName = $userData['full_name'] ?? $adminName;
        $adminEmail = $userData['email'] ?? '';
        $adminPhone = $userData['phone'] ?? '';
        $adminBio = $userData['bio'] ?? '';
        $adminRole = $userData['role'] ?? 'Administrator';
        $adminCreatedAt = $userData['created_at'] ?? '';
        $profilePicture = $userData['profile_picture'] ?? '';
    }
} catch (Exception $e) {
    error_log("Error fetching profile: " . $e->getMessage());
}

// Function to get profile picture URL
function getProfilePictureUrl($path) {
    if (empty($path)) {
        return '/School/assets/images/default-avatar.png';
    }
    
    $path = str_replace('/School/School/', '/School/', $path);
    
    if (strpos($path, '/School/') === 0) {
        return $path;
    }
    
    if (strpos($path, '/uploads/') === 0) {
        return '/School' . $path;
    }
    
    if (strpos($path, 'uploads/') === 0) {
        return '/School/' . $path;
    }
    
    if (strpos($path, '/') === false) {
        return '/School/uploads/profiles/' . $path;
    }
    
    return '/School/assets/images/default-avatar.png';
}

$profilePictureUrl = getProfilePictureUrl($profilePicture);

// Get initials for avatar
$nameParts = explode(' ', trim($adminName));
$initials = '';
foreach ($nameParts as $part) {
    if (!empty($part)) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
$initials = substr($initials, 0, 2);
if (empty($initials)) {
    $initials = 'A';
}

// ============== CHECK DATABASE STRUCTURE ==============
// Check if settings tables exist and create if needed
$settingsTableExists = false;
$activityLogsTableExists = false;
$backupLogsTableExists = false;

try {
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $settingsTableExists = in_array('system_settings', $tables);
    $activityLogsTableExists = in_array('activity_logs', $tables);
    $backupLogsTableExists = in_array('backup_logs', $tables);
} catch (Exception $e) {
    error_log("Error checking tables: " . $e->getMessage());
}

// Create system_settings table if it doesn't exist
if (!$settingsTableExists) {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                setting_key VARCHAR(100) NOT NULL UNIQUE,
                setting_value TEXT NULL,
                setting_type ENUM('text', 'number', 'boolean', 'json', 'email') DEFAULT 'text',
                description TEXT NULL,
                category VARCHAR(50) DEFAULT 'general',
                is_public BOOLEAN DEFAULT FALSE,
                updated_by INT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
                INDEX idx_category (category),
                INDEX idx_key (setting_key)
            )
        ");
        
        // Insert default settings
        $defaultSettings = [
            ['site_name', 'ZEST SSD', 'text', 'School Management System', 'general', 0],
            ['site_description', 'Zambia Enhanced School Technology - Smart School Dashboard', 'text', 'Site description for SEO', 'general', 0],
            ['contact_email', 'admin@zestssd.edu.zm', 'email', 'Primary contact email', 'contact', 1],
            ['contact_phone', '+260 XXX XXX XXX', 'text', 'Primary contact phone', 'contact', 1],
            ['school_address', 'Lusaka, Zambia', 'text', 'School physical address', 'contact', 1],
            ['timezone', 'Africa/Lusaka', 'text', 'System timezone', 'regional', 0],
            ['date_format', 'Y-m-d', 'text', 'Date display format', 'regional', 0],
            ['time_format', 'H:i:s', 'text', 'Time display format', 'regional', 0],
            ['items_per_page', '20', 'number', 'Items per page in listings', 'display', 0],
            ['maintenance_mode', '0', 'boolean', 'Put site in maintenance mode', 'system', 0],
            ['allow_registration', '1', 'boolean', 'Allow new user registrations', 'security', 0],
            ['email_verification', '1', 'boolean', 'Require email verification', 'security', 0],
            ['session_timeout', '3600', 'number', 'Session timeout in seconds', 'security', 0],
            ['max_login_attempts', '5', 'number', 'Maximum login attempts before lockout', 'security', 0],
            ['lockout_duration', '900', 'number', 'Account lockout duration in seconds', 'security', 0],
            ['backup_frequency', 'daily', 'text', 'Automatic backup frequency', 'backup', 0],
            ['retain_backups', '30', 'number', 'Number of days to retain backups', 'backup', 0],
            ['enable_notifications', '1', 'boolean', 'Enable system notifications', 'notifications', 0],
            ['email_notifications', '1', 'boolean', 'Enable email notifications', 'notifications', 0],
            ['academic_year', date('Y'), 'text', 'Current academic year', 'academic', 0],
            ['current_term', '1', 'text', 'Current academic term', 'academic', 0]
        ];
        
        $insertStmt = $db->prepare("
            INSERT INTO system_settings (setting_key, setting_value, setting_type, description, category, is_public)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        foreach ($defaultSettings as $setting) {
            try {
                $insertStmt->execute($setting);
            } catch (Exception $e) {
                // Skip if duplicate
                continue;
            }
        }
        
        $settingsTableExists = true;
        error_log("System settings table created successfully");
    } catch (Exception $e) {
        error_log("Error creating system_settings table: " . $e->getMessage());
    }
}

// Create activity_logs table if it doesn't exist
if (!$activityLogsTableExists) {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS activity_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NULL,
                action VARCHAR(100) NOT NULL,
                description TEXT NULL,
                ip_address VARCHAR(45) NULL,
                user_agent TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
                INDEX idx_user (user_id),
                INDEX idx_action (action),
                INDEX idx_created (created_at)
            )
        ");
        $activityLogsTableExists = true;
        error_log("Activity logs table created successfully");
    } catch (Exception $e) {
        error_log("Error creating activity_logs table: " . $e->getMessage());
    }
}

// Create backup_logs table if it doesn't exist
if (!$backupLogsTableExists) {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS backup_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                backup_name VARCHAR(255) NOT NULL,
                backup_size INT NULL,
                backup_type ENUM('full', 'partial', 'manual') DEFAULT 'manual',
                status ENUM('success', 'failed', 'in_progress') DEFAULT 'in_progress',
                file_path VARCHAR(500) NULL,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                completed_at TIMESTAMP NULL,
                error_message TEXT NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                INDEX idx_status (status),
                INDEX idx_created (created_at)
            )
        ");
        $backupLogsTableExists = true;
        error_log("Backup logs table created successfully");
    } catch (Exception $e) {
        error_log("Error creating backup_logs table: " . $e->getMessage());
    }
}

// ============== SETTINGS HANDLING ==============
$message = '';
$messageType = '';
$activeTab = $_GET['tab'] ?? 'profile';

// Handle settings updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Update profile
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        
        if (empty($fullName) || empty($email)) {
            $message = 'Name and email are required';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Invalid email format';
            $messageType = 'error';
        } else {
            try {
                // Check if email already exists for other users
                $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $checkStmt->execute([$email, $adminId]);
                if ($checkStmt->fetch()) {
                    $message = 'Email already in use by another account';
                    $messageType = 'error';
                } else {
                    $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, bio = ? WHERE id = ?");
                    $stmt->execute([$fullName, $email, $phone, $bio, $adminId]);
                    
                    // Update session
                    $_SESSION['name'] = $fullName;
                    $_SESSION['email'] = $email;
                    
                    // Log activity
                    if ($activityLogsTableExists) {
                        $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'profile_update', ?, ?)");
                        $logStmt->execute([$adminId, 'Updated profile information', $_SERVER['REMOTE_ADDR'] ?? null]);
                    }
                    
                    $message = 'Profile updated successfully!';
                    $messageType = 'success';
                    
                    // Refresh user data
                    $adminName = $fullName;
                    $adminEmail = $email;
                    $adminPhone = $phone;
                    $adminBio = $bio;
                }
            } catch (Exception $e) {
                $message = 'Database error: ' . $e->getMessage();
                $messageType = 'error';
                error_log("Profile update error: " . $e->getMessage());
            }
        }
    }
    
    // Change password
    elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $message = 'All password fields are required';
            $messageType = 'error';
        } elseif ($newPassword !== $confirmPassword) {
            $message = 'New passwords do not match';
            $messageType = 'error';
        } elseif (strlen($newPassword) < 8) {
            $message = 'Password must be at least 8 characters long';
            $messageType = 'error';
        } elseif (!preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
            $message = 'Password must contain uppercase, lowercase and numbers';
            $messageType = 'error';
        } else {
            try {
                // Verify current password
                $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$adminId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user && password_verify($currentPassword, $user['password'])) {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updateStmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $updateStmt->execute([$hashedPassword, $adminId]);
                    
                    // Log activity
                    if ($activityLogsTableExists) {
                        $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'password_change', ?, ?)");
                        $logStmt->execute([$adminId, 'Changed password', $_SERVER['REMOTE_ADDR'] ?? null]);
                    }
                    
                    $message = 'Password changed successfully!';
                    $messageType = 'success';
                } else {
                    $message = 'Current password is incorrect';
                    $messageType = 'error';
                }
            } catch (Exception $e) {
                $message = 'Database error: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    // Upload profile picture
    elseif ($action === 'upload_picture') {
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_picture'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $maxSize = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($file['type'], $allowedTypes)) {
                $message = 'Only JPG, PNG, GIF and WEBP images are allowed';
                $messageType = 'error';
            } elseif ($file['size'] > $maxSize) {
                $message = 'File size must be less than 5MB';
                $messageType = 'error';
            } else {
                $uploadDir = __DIR__ . '/../../uploads/profiles/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'admin_' . $adminId . '_' . time() . '.' . $extension;
                $uploadPath = $uploadDir . $filename;
                
                if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                    // Delete old profile picture if exists
                    if (!empty($profilePicture)) {
                        $oldFilePath = $uploadDir . basename($profilePicture);
                        if (file_exists($oldFilePath)) {
                            unlink($oldFilePath);
                        }
                    }
                    
                    $relativePath = '/uploads/profiles/' . $filename;
                    $stmt = $db->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                    $stmt->execute([$relativePath, $adminId]);
                    
                    // Log activity
                    if ($activityLogsTableExists) {
                        $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'profile_picture_update', ?, ?)");
                        $logStmt->execute([$adminId, 'Updated profile picture', $_SERVER['REMOTE_ADDR'] ?? null]);
                    }
                    
                    $message = 'Profile picture uploaded successfully!';
                    $messageType = 'success';
                    
                    // Refresh profile picture
                    $profilePicture = $relativePath;
                    $profilePictureUrl = getProfilePictureUrl($profilePicture);
                } else {
                    $message = 'Failed to upload file';
                    $messageType = 'error';
                }
            }
        } else {
            $message = 'No file uploaded or upload error';
            $messageType = 'error';
        }
    }
    
    // Remove profile picture
    elseif ($action === 'remove_picture') {
        try {
            if (!empty($profilePicture)) {
                $uploadDir = __DIR__ . '/../../uploads/profiles/';
                $oldFile = $uploadDir . basename($profilePicture);
                if (file_exists($oldFile)) {
                    unlink($oldFile);
                }
            }
            
            $stmt = $db->prepare("UPDATE users SET profile_picture = NULL WHERE id = ?");
            $stmt->execute([$adminId]);
            
            // Log activity
            if ($activityLogsTableExists) {
                $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'profile_picture_remove', ?, ?)");
                $logStmt->execute([$adminId, 'Removed profile picture', $_SERVER['REMOTE_ADDR'] ?? null]);
            }
            
            $message = 'Profile picture removed successfully!';
            $messageType = 'success';
            
            // Refresh
            $profilePicture = '';
            $profilePictureUrl = getProfilePictureUrl('');
            
        } catch (Exception $e) {
            $message = 'Error removing profile picture';
            $messageType = 'error';
            error_log("Remove picture error: " . $e->getMessage());
        }
    }
    
    // Update system settings
    elseif ($action === 'update_settings') {
        $settings = $_POST['settings'] ?? [];
        $category = $_POST['category'] ?? 'general';
        
        try {
            $updateStmt = $db->prepare("
                UPDATE system_settings 
                SET setting_value = ?, updated_by = ?, updated_at = NOW() 
                WHERE setting_key = ?
            ");
            
            foreach ($settings as $key => $value) {
                // Handle checkbox (boolean) values
                if ($value === 'on') {
                    $value = 1;
                }
                $updateStmt->execute([$value, $adminId, $key]);
            }
            
            // Log activity
            if ($activityLogsTableExists) {
                $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'settings_update', ?, ?)");
                $logStmt->execute([$adminId, "Updated $category settings", $_SERVER['REMOTE_ADDR'] ?? null]);
            }
            
            $message = 'Settings updated successfully!';
            $messageType = 'success';
            
        } catch (Exception $e) {
            $message = 'Error updating settings: ' . $e->getMessage();
            $messageType = 'error';
            error_log("Settings update error: " . $e->getMessage());
        }
    }
    
    // Create backup
    elseif ($action === 'create_backup') {
        $backupType = $_POST['backup_type'] ?? 'manual';
        $backupId = null;
        
        try {
            $backupName = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            $backupPath = __DIR__ . '/../../backups/' . $backupName;
            
            // Ensure backup directory exists
            $backupDir = __DIR__ . '/../../backups/';
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            
            // Log backup start
            if ($backupLogsTableExists) {
                $logStmt = $db->prepare("
                    INSERT INTO backup_logs (backup_name, backup_type, status, created_by, file_path) 
                    VALUES (?, ?, 'in_progress', ?, ?)
                ");
                $logStmt->execute([$backupName, $backupType, $adminId, $backupPath]);
                $backupId = $db->lastInsertId();
            }
            
            // Get database configuration from config file
            $config = require __DIR__ . '/../../config/config.php';
            $host = $config['database']['host'] ?? 'localhost';
            $dbname = $config['database']['dbname'] ?? 'school_db';
            $username = $config['database']['username'] ?? 'root';
            $password = $config['database']['password'] ?? '';
            
            // Check if mysqldump is available
            $command = sprintf(
                'mysqldump --version 2>&1',
            );
            exec($command, $output, $returnCode);
            
            if ($returnCode !== 0) {
                throw new Exception('mysqldump is not available on this server. Please use phpMyAdmin or manual backup.');
            }
            
            // Create backup command
            if (empty($password)) {
                $command = sprintf(
                    'mysqldump -h %s -u %s %s > %s 2>&1',
                    escapeshellarg($host),
                    escapeshellarg($username),
                    escapeshellarg($dbname),
                    escapeshellarg($backupPath)
                );
            } else {
                $command = sprintf(
                    'mysqldump -h %s -u %s -p%s %s > %s 2>&1',
                    escapeshellarg($host),
                    escapeshellarg($username),
                    escapeshellarg($password),
                    escapeshellarg($dbname),
                    escapeshellarg($backupPath)
                );
            }
            
            // Execute backup
            exec($command, $output, $returnCode);
            
            if ($returnCode === 0 && file_exists($backupPath)) {
                $backupSize = filesize($backupPath);
                
                if ($backupLogsTableExists && isset($backupId)) {
                    $updateStmt = $db->prepare("
                        UPDATE backup_logs 
                        SET status = 'success', backup_size = ?, completed_at = NOW() 
                        WHERE id = ?
                    ");
                    $updateStmt->execute([$backupSize, $backupId]);
                }
                
                // Log activity
                if ($activityLogsTableExists) {
                    $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'backup_created', ?, ?)");
                    $logStmt->execute([$adminId, "Created database backup: $backupName", $_SERVER['REMOTE_ADDR'] ?? null]);
                }
                
                $message = 'Backup created successfully!';
                $messageType = 'success';
            } else {
                throw new Exception('Backup command failed: ' . implode("\n", $output));
            }
            
        } catch (Exception $e) {
            if ($backupLogsTableExists && isset($backupId)) {
                $updateStmt = $db->prepare("
                    UPDATE backup_logs 
                    SET status = 'failed', error_message = ?, completed_at = NOW() 
                    WHERE id = ?
                ");
                $updateStmt->execute([$e->getMessage(), $backupId]);
            }
            
            $message = 'Error creating backup: ' . $e->getMessage();
            $messageType = 'error';
            error_log("Backup error: " . $e->getMessage());
        }
    }
    
    // Clear activity logs
    elseif ($action === 'clear_logs') {
        $days = (int)($_POST['days'] ?? 30);
        
        try {
            $stmt = $db->prepare("DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            
            $deletedCount = $stmt->rowCount();
            
            // Log this action
            if ($activityLogsTableExists) {
                $logStmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, 'logs_cleared', ?, ?)");
                $logStmt->execute([$adminId, "Cleared activity logs older than $days days", $_SERVER['REMOTE_ADDR'] ?? null]);
            }
            
            $message = "Cleared $deletedCount log entries older than $days days";
            $messageType = 'success';
            
        } catch (Exception $e) {
            $message = 'Error clearing logs: ' . $e->getMessage();
            $messageType = 'error';
            error_log("Clear logs error: " . $e->getMessage());
        }
    }
}

// Get system settings
$systemSettings = [];
if ($settingsTableExists) {
    try {
        $stmt = $db->query("SELECT * FROM system_settings ORDER BY category, setting_key");
        $settingsResult = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Group by category
        $groupedSettings = [];
        foreach ($settingsResult as $setting) {
            $groupedSettings[$setting['category']][] = $setting;
        }
        $systemSettings = $groupedSettings;
    } catch (Exception $e) {
        error_log("Error fetching settings: " . $e->getMessage());
    }
}

// Get recent activity logs
$recentActivities = [];
if ($activityLogsTableExists) {
    try {
        $stmt = $db->query("
            SELECT al.*, u.full_name, u.email 
            FROM activity_logs al
            LEFT JOIN users u ON al.user_id = u.id
            ORDER BY al.created_at DESC
            LIMIT 50
        ");
        $recentActivities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching activity logs: " . $e->getMessage());
    }
}

// Get backup history
$backupHistory = [];
if ($backupLogsTableExists) {
    try {
        $stmt = $db->query("
            SELECT bl.*, u.full_name 
            FROM backup_logs bl
            LEFT JOIN users u ON bl.created_by = u.id
            ORDER BY bl.created_at DESC
            LIMIT 20
        ");
        $backupHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching backup history: " . $e->getMessage());
    }
}

// Get database stats with error handling
$dbStats = [
    'users' => 0,
    'active_today' => 0,
    'total_logs' => 0,
    'total_backups' => 0,
    'db_size' => 0
];

try {
    // Get list of tables
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    if (in_array('users', $tables)) {
        $dbStats['users'] = $db->query("SELECT COUNT(*) FROM users")->fetchColumn() ?: 0;
    }
    
    if (in_array('activity_logs', $tables)) {
        $dbStats['total_logs'] = $db->query("SELECT COUNT(*) FROM activity_logs")->fetchColumn() ?: 0;
        $dbStats['active_today'] = $db->query("
            SELECT COUNT(DISTINCT user_id) FROM activity_logs 
            WHERE DATE(created_at) = CURDATE()
        ")->fetchColumn() ?: 0;
    }
    
    if (in_array('backup_logs', $tables)) {
        $dbStats['total_backups'] = $db->query("SELECT COUNT(*) FROM backup_logs WHERE status = 'success'")->fetchColumn() ?: 0;
    }
    
    // Get database size
    $result = $db->query("
        SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as size
        FROM information_schema.tables 
        WHERE table_schema = DATABASE()
    ")->fetch();
    $dbStats['db_size'] = $result['size'] ?? 0;
    
} catch (Exception $e) {
    error_log("Error fetching db stats: " . $e->getMessage());
}

$greeting = '';
$hour = date('G');
if ($hour < 12) $greeting = "Good Morning";
elseif ($hour < 17) $greeting = "Good Afternoon";
else $greeting = "Good Evening";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD · Settings</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --gradient-hover: linear-gradient(135deg, #1e40af 0%, #059669 50%, #dc2626 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --radius-card: 24px;
            --radius-lg: 32px;
            --text-dark: #0f172a;
            --text-soft: #5e6f8d;
            --surface: #ffffff;
            --bg-light: #f8fafd;
            --danger: #ef4444;
            --warning: #f59e0b;
            --success: #10b981;
            --info: #3b82f6;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            min-height: 100vh;
        }

        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 50;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            text-decoration: none;
        }

        .logo-icon {
            width: 80px;
            height: 79px;
            background: transparent;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
            overflow: hidden;
        }

        .logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .logo:hover .logo-icon {
            transform: rotate(10deg) scale(1.05);
        }

        .logo-text {
            font-size: 1.75rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.5px;
        }

        .form-badge {
            display: inline-block;
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 12px;
        }

        .nav-links {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .nav-link {
            padding: 10px 20px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.2s;
            color: var(--text-soft);
            text-decoration: none;
        }

        .nav-link:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .nav-link.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 20px;
            background: var(--bg-light);
            border-radius: 40px;
            cursor: pointer;
            border: 1px solid #e2e8f0;
        }

        .profile-trigger:hover {
            background: #eef2f6;
            box-shadow: var(--shadow);
        }

        .avatar {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            overflow: hidden;
            position: relative;
            font-size: 1rem;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 0.95rem;
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--text-soft);
        }

        .profile-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 10px;
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            min-width: 240px;
            display: none;
            z-index: 1000;
            overflow: hidden;
        }

        .profile-dropdown:hover .profile-dropdown-menu {
            display: block;
            animation: slideDown 0.2s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dropdown-header {
            padding: 20px;
            background: var(--gradient);
            color: white;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            text-decoration: none;
            color: var(--text-dark);
            border-bottom: 1px solid #f0f2f5;
        }

        .dropdown-item:hover {
            background: #f8fafd;
            color: var(--primary);
        }

        .dropdown-item.text-danger {
            color: var(--danger);
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 32px 0 24px;
            flex-wrap: wrap;
            gap: 16px;
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: var(--accent);
        }

        .btn {
            padding: 12px 30px;
            border-radius: 40px;
            border: none;
            background: var(--gradient);
            color: white;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .btn:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(15,71,175,0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 0.85rem;
        }

        .btn-danger {
            background: var(--danger);
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 32px 0;
        }

        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .stat-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 16px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 4px;
        }

        .stat-label {
            color: var(--text-soft);
            font-size: 0.9rem;
        }

        .settings-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin: 24px 0;
            padding: 8px;
            background: white;
            border-radius: 50px;
            box-shadow: var(--shadow);
        }

        .tab-btn {
            padding: 12px 24px;
            border-radius: 40px;
            border: none;
            background: transparent;
            color: var(--text-soft);
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab-btn:hover {
            background: var(--bg-light);
            color: var(--primary);
        }

        .tab-btn.active {
            background: var(--gradient);
            color: white;
        }

        .settings-section {
            background: var(--surface);
            border-radius: 32px;
            padding: 32px;
            margin: 24px 0;
            box-shadow: var(--shadow);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 2px solid #eef2f6;
        }

        .section-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .section-header h2 i {
            color: var(--primary);
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            background: white;
            cursor: pointer;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            padding: 8px 0;
        }

        .checkbox-label input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .profile-upload {
            display: flex;
            align-items: center;
            gap: 24px;
            flex-wrap: wrap;
        }

        .profile-preview {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            font-weight: 700;
            overflow: hidden;
            position: relative;
            box-shadow: var(--shadow);
        }

        .profile-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-upload-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }

        .info-card {
            background: var(--bg-light);
            border-radius: 20px;
            padding: 20px;
            border: 1px solid #eef2f6;
        }

        .info-card h3 {
            font-size: 1.1rem;
            margin-bottom: 16px;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #eef2f6;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            color: var(--text-soft);
            font-weight: 500;
        }

        .info-value {
            font-weight: 600;
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
        }

        .setting-card {
            background: var(--bg-light);
            border-radius: 20px;
            padding: 20px;
            border: 1px solid #eef2f6;
        }

        .setting-card h3 {
            font-size: 1.1rem;
            margin-bottom: 20px;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .activity-log {
            background: var(--bg-light);
            border-radius: 20px;
            overflow: hidden;
        }

        .log-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 20px;
            border-bottom: 1px solid #eef2f6;
            transition: background 0.2s;
        }

        .log-item:hover {
            background: white;
        }

        .log-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1rem;
        }

        .log-content {
            flex: 1;
        }

        .log-action {
            font-weight: 600;
            margin-bottom: 4px;
        }

        .log-meta {
            font-size: 0.8rem;
            color: var(--text-soft);
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
        }

        .log-time {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .backup-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 20px;
            border-bottom: 1px solid #eef2f6;
            flex-wrap: wrap;
            gap: 12px;
        }

        .backup-info {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .backup-status {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-success {
            background: #d1fae5;
            color: #065f46;
        }

        .status-failed {
            background: #fee2e2;
            color: #b91c1c;
        }

        .status-in_progress {
            background: #dbeafe;
            color: #1e40af;
        }

        .alert-success {
            background: #d1fae5;
            border: 1px solid #10b981;
            color: #065f46;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-error {
            background: #fee2e2;
            border: 1px solid #ef4444;
            color: #b91c1c;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-info {
            background: #dbeafe;
            border: 1px solid #3b82f6;
            color: #1e40af;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .password-strength {
            margin-top: 8px;
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            overflow: hidden;
        }

        .password-strength-bar {
            height: 100%;
            width: 0;
            transition: width 0.3s, background 0.3s;
        }

        .strength-weak { background: var(--danger); width: 25%; }
        .strength-fair { background: var(--warning); width: 50%; }
        .strength-good { background: var(--info); width: 75%; }
        .strength-strong { background: var(--success); width: 100%; }

        .empty-state {
            text-align: center;
            padding: 60px 40px;
            background: var(--surface);
            border-radius: 32px;
            color: var(--text-soft);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text-dark);
        }

        .empty-state p {
            margin-bottom: 20px;
        }

        .toast-message {
            position: fixed;
            bottom: 40px;
            right: 40px;
            padding: 16px 24px;
            border-radius: 50px;
            background: var(--gradient);
            color: white;
            font-weight: 600;
            z-index: 9999;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            animation: slideInRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        @keyframes slideOutRight {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(100%); opacity: 0; }
        }

        @media (max-width: 768px) {
            .settings-tabs {
                border-radius: 20px;
                padding: 12px;
            }
            .tab-btn {
                flex: 1;
                justify-content: center;
            }
            .settings-grid {
                grid-template-columns: 1fr;
            }
            .profile-upload {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }
            .profile-upload-actions {
                justify-content: center;
            }
            .backup-item {
                flex-direction: column;
                align-items: flex-start;
            }
            .backup-info {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <img src="/School/assets/images/ty.png" alt="ZEST SSD Logo">
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Admin</span>
            </a>

            <div class="nav-links">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="users.php" class="nav-link">Users</a>
                <a href="announcements.php" class="nav-link">Announcements</a>
                <a href="settings.php" class="nav-link active">Settings</a>
            </div>

            <div class="profile-dropdown">
                <div class="profile-trigger">
                    <div class="avatar">
                        <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                            <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                 alt="Profile" 
                                 onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                        <?php else: ?>
                            <?php echo htmlspecialchars($initials); ?>
                        <?php endif; ?>
                    </div>
                    <div class="user-info">
                        <span class="user-name"><?php echo htmlspecialchars($adminName); ?></span>
                        <span class="user-role">Administrator</span>
                    </div>
                    <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-soft);"></i>
                </div>
                <div class="profile-dropdown-menu">
                    <div class="dropdown-header">
                        <div style="display: flex; align-items: center; gap: 15px;">
                            <div class="avatar" style="width: 50px; height: 50px; font-size: 1.3rem;">
                                <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                                    <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                         alt="Profile"
                                         onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                                <?php else: ?>
                                    <?php echo htmlspecialchars($initials); ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4 style="font-size: 1rem;"><?php echo htmlspecialchars($adminName); ?></h4>
                                <p style="font-size: 0.8rem; opacity: 0.9;">Administrator</p>
                            </div>
                        </div>
                    </div>
                    <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                    <a href="settings.php" class="dropdown-item"><i class="fas fa-cog"></i> Settings</a>
                    <div style="height: 1px; background: #eef2f6;"></div>
                    <a href="../../logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-cog"></i>
                Settings
            </h1>
            <div>
                <span class="greeting" style="color: var(--text-soft);"><?php echo $greeting; ?>, <?php echo htmlspecialchars(explode(' ', $adminName)[0]); ?>!</span>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if ($message): ?>
        <div class="alert-<?php echo $messageType; ?>">
            <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 
                                     ($messageType === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>
                <div class="stat-value"><?php echo $dbStats['users'] ?? 0; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-history"></i></div>
                </div>
                <div class="stat-value"><?php echo $dbStats['total_logs'] ?? 0; ?></div>
                <div class="stat-label">Activity Logs</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-database"></i></div>
                </div>
                <div class="stat-value"><?php echo $dbStats['db_size'] ?? 0; ?> MB</div>
                <div class="stat-label">Database Size</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-archive"></i></div>
                </div>
                <div class="stat-value"><?php echo $dbStats['total_backups'] ?? 0; ?></div>
                <div class="stat-label">Backups</div>
            </div>
        </div>

        <!-- Settings Tabs -->
        <div class="settings-tabs">
            <button class="tab-btn <?php echo $activeTab === 'profile' ? 'active' : ''; ?>" onclick="switchTab('profile')">
                <i class="fas fa-user"></i> Profile
            </button>
            <button class="tab-btn <?php echo $activeTab === 'security' ? 'active' : ''; ?>" onclick="switchTab('security')">
                <i class="fas fa-shield-alt"></i> Security
            </button>
            <button class="tab-btn <?php echo $activeTab === 'system' ? 'active' : ''; ?>" onclick="switchTab('system')">
                <i class="fas fa-server"></i> System
            </button>
            <button class="tab-btn <?php echo $activeTab === 'backup' ? 'active' : ''; ?>" onclick="switchTab('backup')">
                <i class="fas fa-archive"></i> Backup
            </button>
            <button class="tab-btn <?php echo $activeTab === 'logs' ? 'active' : ''; ?>" onclick="switchTab('logs')">
                <i class="fas fa-history"></i> Activity Logs
            </button>
        </div>

        <!-- Profile Settings Tab -->
        <div id="profile-tab" class="settings-section" style="display: <?php echo $activeTab === 'profile' ? 'block' : 'none'; ?>;">
            <div class="section-header">
                <h2><i class="fas fa-user-circle"></i> Profile Information</h2>
            </div>

            <!-- Profile Picture Upload -->
            <div class="profile-upload">
                <div class="profile-preview">
                    <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                        <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" alt="Profile">
                    <?php else: ?>
                        <?php echo htmlspecialchars($initials); ?>
                    <?php endif; ?>
                </div>
                
                <div class="profile-upload-actions">
                    <form method="POST" enctype="multipart/form-data" style="display: inline;">
                        <input type="hidden" name="action" value="upload_picture">
                        <input type="file" name="profile_picture" id="profilePicture" accept="image/*" style="display: none;" onchange="this.form.submit()">
                        <button type="button" class="btn btn-sm" onclick="document.getElementById('profilePicture').click()">
                            <i class="fas fa-upload"></i> Upload Photo
                        </button>
                    </form>
                    
                    <?php if (!empty($profilePicture)): ?>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="remove_picture">
                        <button type="submit" class="btn btn-sm btn-outline" onclick="return confirm('Remove profile picture?')">
                            <i class="fas fa-trash"></i> Remove
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Profile Edit Form -->
            <form method="POST" style="margin-top: 32px;">
                <input type="hidden" name="action" value="update_profile">
                
                <div class="info-grid">
                    <div class="info-card">
                        <h3><i class="fas fa-info-circle"></i> Personal Information</h3>
                        
                        <div class="form-group">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($adminName); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($adminEmail); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($adminPhone); ?>">
                        </div>
                    </div>

                    <div class="info-card">
                        <h3><i class="fas fa-address-card"></i> Bio & Role</h3>
                        
                        <div class="form-group">
                            <label class="form-label">Bio</label>
                            <textarea name="bio" class="form-control" placeholder="Tell us about yourself..."><?php echo htmlspecialchars($adminBio); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Role</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($adminRole); ?>" readonly disabled>
                            <small style="color: var(--text-soft);">Role cannot be changed</small>
                        </div>
                    </div>
                </div>

                <div style="display: flex; gap: 16px; justify-content: flex-end;">
                    <button type="submit" class="btn">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>

        <!-- Security Settings Tab -->
        <div id="security-tab" class="settings-section" style="display: <?php echo $activeTab === 'security' ? 'block' : 'none'; ?>;">
            <div class="section-header">
                <h2><i class="fas fa-shield-alt"></i> Security Settings</h2>
            </div>

            <!-- Change Password Form -->
            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                
                <div class="info-grid">
                    <div class="info-card">
                        <h3><i class="fas fa-key"></i> Change Password</h3>
                        
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" id="newPassword" class="form-control" required onkeyup="checkPasswordStrength()">
                            <div class="password-strength">
                                <div class="password-strength-bar" id="passwordStrengthBar"></div>
                            </div>
                            <small style="color: var(--text-soft);">Minimum 8 characters with uppercase, lowercase and numbers</small>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" id="confirmPassword" class="form-control" required onkeyup="checkPasswordMatch()">
                            <small id="passwordMatchMessage" style="color: var(--text-soft);"></small>
                        </div>

                        <button type="submit" class="btn">
                            <i class="fas fa-key"></i> Update Password
                        </button>
                    </div>

                    <div class="info-card">
                        <h3><i class="fas fa-shield-virus"></i> Account Security</h3>
                        
                        <div class="info-item">
                            <span class="info-label">Account Created</span>
                            <span class="info-value"><?php echo $adminCreatedAt ? date('M d, Y', strtotime($adminCreatedAt)) : 'N/A'; ?></span>
                        </div>
                        
                        <div class="info-item">
                            <span class="info-label">Last Login</span>
                            <span class="info-value"><?php echo $_SESSION['last_login'] ?? 'N/A'; ?></span>
                        </div>
                        
                        <div class="info-item">
                            <span class="info-label">Last IP Address</span>
                            <span class="info-value"><?php echo $_SERVER['REMOTE_ADDR'] ?? 'N/A'; ?></span>
                        </div>
                        
                        <div class="info-item">
                            <span class="info-label">Two-Factor Auth</span>
                            <span class="info-value"><span style="color: var(--warning);">Coming Soon</span></span>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- System Settings Tab -->
        <div id="system-tab" class="settings-section" style="display: <?php echo $activeTab === 'system' ? 'block' : 'none'; ?>;">
            <div class="section-header">
                <h2><i class="fas fa-server"></i> System Configuration</h2>
            </div>

            <?php if (!empty($systemSettings)): ?>
            <form method="POST">
                <input type="hidden" name="action" value="update_settings">
                
                <div class="settings-grid">
                    <!-- General Settings -->
                    <?php if (isset($systemSettings['general'])): ?>
                    <div class="setting-card">
                        <h3><i class="fas fa-globe"></i> General</h3>
                        <?php foreach ($systemSettings['general'] as $setting): ?>
                        <div class="form-group">
                            <label class="form-label">
                                <?php echo ucwords(str_replace('_', ' ', $setting['setting_key'])); ?>
                                <?php if ($setting['description']): ?>
                                <small style="display: block; color: var(--text-soft); font-weight: normal;"><?php echo htmlspecialchars($setting['description']); ?></small>
                                <?php endif; ?>
                            </label>
                            
                            <?php if ($setting['setting_type'] === 'boolean'): ?>
                            <label class="checkbox-label">
                                <input type="checkbox" name="settings[<?php echo $setting['setting_key']; ?>]" value="1" <?php echo $setting['setting_value'] == 1 ? 'checked' : ''; ?>>
                                <span>Enabled</span>
                            </label>
                            <?php elseif ($setting['setting_type'] === 'textarea'): ?>
                            <textarea name="settings[<?php echo $setting['setting_key']; ?>]" class="form-control"><?php echo htmlspecialchars($setting['setting_value']); ?></textarea>
                            <?php else: ?>
                            <input type="<?php echo $setting['setting_type']; ?>" 
                                   name="settings[<?php echo $setting['setting_key']; ?>]" 
                                   class="form-control" 
                                   value="<?php echo htmlspecialchars($setting['setting_value']); ?>">
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Contact Settings -->
                    <?php if (isset($systemSettings['contact'])): ?>
                    <div class="setting-card">
                        <h3><i class="fas fa-address-book"></i> Contact Information</h3>
                        <?php foreach ($systemSettings['contact'] as $setting): ?>
                        <div class="form-group">
                            <label class="form-label">
                                <?php echo ucwords(str_replace('_', ' ', $setting['setting_key'])); ?>
                                <?php if ($setting['description']): ?>
                                <small style="display: block; color: var(--text-soft); font-weight: normal;"><?php echo htmlspecialchars($setting['description']); ?></small>
                                <?php endif; ?>
                            </label>
                            <input type="<?php echo $setting['setting_type']; ?>" 
                                   name="settings[<?php echo $setting['setting_key']; ?>]" 
                                   class="form-control" 
                                   value="<?php echo htmlspecialchars($setting['setting_value']); ?>">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Security Settings -->
                    <?php if (isset($systemSettings['security'])): ?>
                    <div class="setting-card">
                        <h3><i class="fas fa-lock"></i> Security</h3>
                        <?php foreach ($systemSettings['security'] as $setting): ?>
                        <div class="form-group">
                            <label class="form-label">
                                <?php echo ucwords(str_replace('_', ' ', $setting['setting_key'])); ?>
                                <?php if ($setting['description']): ?>
                                <small style="display: block; color: var(--text-soft); font-weight: normal;"><?php echo htmlspecialchars($setting['description']); ?></small>
                                <?php endif; ?>
                            </label>
                            
                            <?php if ($setting['setting_type'] === 'boolean'): ?>
                            <label class="checkbox-label">
                                <input type="checkbox" name="settings[<?php echo $setting['setting_key']; ?>]" value="1" <?php echo $setting['setting_value'] == 1 ? 'checked' : ''; ?>>
                                <span>Enabled</span>
                            </label>
                            <?php else: ?>
                            <input type="<?php echo $setting['setting_type']; ?>" 
                                   name="settings[<?php echo $setting['setting_key']; ?>]" 
                                   class="form-control" 
                                   value="<?php echo htmlspecialchars($setting['setting_value']); ?>">
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Regional Settings -->
                    <?php if (isset($systemSettings['regional'])): ?>
                    <div class="setting-card">
                        <h3><i class="fas fa-map-marker-alt"></i> Regional</h3>
                        <?php foreach ($systemSettings['regional'] as $setting): ?>
                        <div class="form-group">
                            <label class="form-label">
                                <?php echo ucwords(str_replace('_', ' ', $setting['setting_key'])); ?>
                                <?php if ($setting['description']): ?>
                                <small style="display: block; color: var(--text-soft); font-weight: normal;"><?php echo htmlspecialchars($setting['description']); ?></small>
                                <?php endif; ?>
                            </label>
                            <input type="<?php echo $setting['setting_type']; ?>" 
                                   name="settings[<?php echo $setting['setting_key']; ?>]" 
                                   class="form-control" 
                                   value="<?php echo htmlspecialchars($setting['setting_value']); ?>">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Academic Settings -->
                    <?php if (isset($systemSettings['academic'])): ?>
                    <div class="setting-card">
                        <h3><i class="fas fa-graduation-cap"></i> Academic</h3>
                        <?php foreach ($systemSettings['academic'] as $setting): ?>
                        <div class="form-group">
                            <label class="form-label">
                                <?php echo ucwords(str_replace('_', ' ', $setting['setting_key'])); ?>
                                <?php if ($setting['description']): ?>
                                <small style="display: block; color: var(--text-soft); font-weight: normal;"><?php echo htmlspecialchars($setting['description']); ?></small>
                                <?php endif; ?>
                            </label>
                            <input type="<?php echo $setting['setting_type']; ?>" 
                                   name="settings[<?php echo $setting['setting_key']; ?>]" 
                                   class="form-control" 
                                   value="<?php echo htmlspecialchars($setting['setting_value']); ?>">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div style="display: flex; gap: 16px; justify-content: flex-end; margin-top: 24px;">
                    <button type="submit" class="btn">
                        <i class="fas fa-save"></i> Save All Settings
                    </button>
                </div>
            </form>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-cog"></i>
                <h3>System Settings</h3>
                <p>Settings table is being created. Please refresh the page.</p>
                <button class="btn" onclick="location.reload()">
                    <i class="fas fa-sync-alt"></i> Refresh Page
                </button>
            </div>
            <?php endif; ?>
        </div>

        <!-- Backup Tab -->
        <div id="backup-tab" class="settings-section" style="display: <?php echo $activeTab === 'backup' ? 'block' : 'none'; ?>;">
            <div class="section-header">
                <h2><i class="fas fa-archive"></i> Database Backup</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="create_backup">
                    <input type="hidden" name="backup_type" value="manual">
                    <button type="submit" class="btn">
                        <i class="fas fa-database"></i> Create Backup Now
                    </button>
                </form>
            </div>

            <!-- Backup History -->
            <h3 style="margin: 32px 0 16px;">Recent Backups</h3>
            
            <?php if (!empty($backupHistory)): ?>
            <div class="activity-log">
                <?php foreach ($backupHistory as $backup): ?>
                <div class="backup-item">
                    <div class="backup-info">
                        <span class="backup-status status-<?php echo $backup['status']; ?>">
                            <?php echo ucfirst($backup['status']); ?>
                        </span>
                        <div>
                            <div style="font-weight: 600;"><?php echo htmlspecialchars($backup['backup_name']); ?></div>
                            <div style="font-size: 0.8rem; color: var(--text-soft);">
                                <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($backup['full_name'] ?? 'System'); ?></span>
                                <span style="margin-left: 16px;"><i class="fas fa-calendar"></i> <?php echo date('M d, Y H:i', strtotime($backup['created_at'])); ?></span>
                                <?php if ($backup['backup_size']): ?>
                                <span style="margin-left: 16px;"><i class="fas fa-hdd"></i> <?php echo round($backup['backup_size'] / 1024 / 1024, 2); ?> MB</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($backup['status'] === 'success' && $backup['file_path']): ?>
                    <a href="download_backup.php?id=<?php echo $backup['id']; ?>" class="btn btn-sm btn-outline">
                        <i class="fas fa-download"></i> Download
                    </a>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-archive"></i>
                <h3>No Backups Yet</h3>
                <p>Create your first database backup to secure your data</p>
            </div>
            <?php endif; ?>

            <!-- Backup Settings -->
            <div style="margin-top: 32px;">
                <h3 style="margin-bottom: 16px;">Backup Settings</h3>
                
                <form method="POST">
                    <input type="hidden" name="action" value="update_settings">
                    <input type="hidden" name="category" value="backup">
                    
                    <div class="info-grid">
                        <?php if (isset($systemSettings['backup'])): ?>
                            <?php foreach ($systemSettings['backup'] as $setting): ?>
                            <div class="info-card">
                                <h3><?php echo ucwords(str_replace('_', ' ', $setting['setting_key'])); ?></h3>
                                
                                <div class="form-group">
                                    <label class="form-label"><?php echo htmlspecialchars($setting['description']); ?></label>
                                    
                                    <?php if ($setting['setting_key'] === 'backup_frequency'): ?>
                                    <select name="settings[<?php echo $setting['setting_key']; ?>]" class="form-select">
                                        <option value="manual" <?php echo $setting['setting_value'] === 'manual' ? 'selected' : ''; ?>>Manual Only</option>
                                        <option value="daily" <?php echo $setting['setting_value'] === 'daily' ? 'selected' : ''; ?>>Daily</option>
                                        <option value="weekly" <?php echo $setting['setting_value'] === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                        <option value="monthly" <?php echo $setting['setting_value'] === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                                    </select>
                                    <?php else: ?>
                                    <input type="number" 
                                           name="settings[<?php echo $setting['setting_key']; ?>]" 
                                           class="form-control" 
                                           value="<?php echo htmlspecialchars($setting['setting_value']); ?>"
                                           min="1"
                                           max="365">
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <div style="display: flex; gap: 16px; justify-content: flex-end; margin-top: 24px;">
                        <button type="submit" class="btn">
                            <i class="fas fa-save"></i> Save Backup Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Activity Logs Tab -->
        <div id="logs-tab" class="settings-section" style="display: <?php echo $activeTab === 'logs' ? 'block' : 'none'; ?>;">
            <div class="section-header">
                <h2><i class="fas fa-history"></i> Activity Logs</h2>
                
                <form method="POST" onsubmit="return confirm('Are you sure you want to clear old logs?')">
                    <input type="hidden" name="action" value="clear_logs">
                    <div style="display: flex; gap: 8px;">
                        <select name="days" class="form-select" style="width: auto;">
                            <option value="7">Last 7 days</option>
                            <option value="30" selected>Last 30 days</option>
                            <option value="90">Last 90 days</option>
                            <option value="365">Last year</option>
                        </select>
                        <button type="submit" class="btn btn-outline" style="border-color: var(--danger); color: var(--danger);">
                            <i class="fas fa-trash"></i> Clear Old Logs
                        </button>
                    </div>
                </form>
            </div>

            <?php if (!empty($recentActivities)): ?>
            <div class="activity-log">
                <?php foreach ($recentActivities as $log): ?>
                <div class="log-item">
                    <div class="log-icon">
                        <?php
                        $icon = 'fa-circle';
                        if (strpos($log['action'], 'profile') !== false) $icon = 'fa-user';
                        elseif (strpos($log['action'], 'password') !== false) $icon = 'fa-key';
                        elseif (strpos($log['action'], 'backup') !== false) $icon = 'fa-database';
                        elseif (strpos($log['action'], 'settings') !== false) $icon = 'fa-cog';
                        elseif (strpos($log['action'], 'login') !== false) $icon = 'fa-sign-in-alt';
                        ?>
                        <i class="fas <?php echo $icon; ?>"></i>
                    </div>
                    
                    <div class="log-content">
                        <div class="log-action">
                            <?php echo ucwords(str_replace('_', ' ', $log['action'])); ?>
                        </div>
                        <div class="log-meta">
                            <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($log['full_name'] ?? $log['email'] ?? 'System'); ?></span>
                            <span class="log-time"><i class="fas fa-clock"></i> <?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?></span>
                            <?php if ($log['ip_address']): ?>
                            <span><i class="fas fa-network-wired"></i> <?php echo htmlspecialchars($log['ip_address']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($log['description']): ?>
                        <div style="font-size: 0.9rem; color: var(--text-soft); margin-top: 4px;">
                            <?php echo htmlspecialchars($log['description']); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (count($recentActivities) >= 50): ?>
            <div style="text-align: center; margin-top: 24px;">
                <small style="color: var(--text-soft);">Showing last 50 entries</small>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-history"></i>
                <h3>No Activity Logs</h3>
                <p>Activity logs will appear here as users interact with the system</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Tab switching
        function switchTab(tabName) {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabName);
            window.location.href = url.toString();
        }

        // Password strength checker
        function checkPasswordStrength() {
            const password = document.getElementById('newPassword').value;
            const strengthBar = document.getElementById('passwordStrengthBar');
            
            if (!password) {
                strengthBar.className = 'password-strength-bar';
                return;
            }
            
            let strength = 0;
            
            // Length check
            if (password.length >= 8) strength += 1;
            if (password.length >= 12) strength += 1;
            
            // Character variety checks
            if (/[a-z]/.test(password)) strength += 1;
            if (/[A-Z]/.test(password)) strength += 1;
            if (/[0-9]/.test(password)) strength += 1;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 1;
            
            // Determine strength class
            if (strength <= 2) {
                strengthBar.className = 'password-strength-bar strength-weak';
            } else if (strength <= 4) {
                strengthBar.className = 'password-strength-bar strength-fair';
            } else if (strength <= 5) {
                strengthBar.className = 'password-strength-bar strength-good';
            } else {
                strengthBar.className = 'password-strength-bar strength-strong';
            }
        }

        // Password match checker
        function checkPasswordMatch() {
            const password = document.getElementById('newPassword').value;
            const confirm = document.getElementById('confirmPassword').value;
            const message = document.getElementById('passwordMatchMessage');
            
            if (!confirm) {
                message.innerHTML = '';
                return;
            }
            
            if (password === confirm) {
                message.innerHTML = '✓ Passwords match';
                message.style.color = 'var(--success)';
            } else {
                message.innerHTML = '✗ Passwords do not match';
                message.style.color = 'var(--danger)';
            }
        }

        // Toast notification
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = 'toast-message';
            toast.style.background = type === 'error' ? 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' :
                                   type === 'warning' ? 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' :
                                   'var(--gradient)';
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 
                               type === 'error' ? 'fa-exclamation-circle' : 
                               'fa-exclamation-triangle'}"></i>
                <span>${message}</span>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            // Profile form
            const profileForm = document.querySelector('form[action*="update_profile"]');
            if (profileForm) {
                profileForm.addEventListener('submit', function(e) {
                    const email = this.querySelector('input[name="email"]').value;
                    if (!email.includes('@') || !email.includes('.')) {
                        e.preventDefault();
                        showToast('Please enter a valid email address', 'error');
                    }
                });
            }
            
            // Password form
            const passwordForm = document.querySelector('form[action*="change_password"]');
            if (passwordForm) {
                passwordForm.addEventListener('submit', function(e) {
                    const newPass = document.getElementById('newPassword').value;
                    const confirmPass = document.getElementById('confirmPassword').value;
                    
                    if (newPass !== confirmPass) {
                        e.preventDefault();
                        showToast('Passwords do not match', 'error');
                    }
                    
                    if (newPass.length < 8) {
                        e.preventDefault();
                        showToast('Password must be at least 8 characters', 'error');
                    }
                });
            }
        });

        // Preview uploaded image
        document.getElementById('profilePicture')?.addEventListener('change', function(e) {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.querySelector('.profile-preview');
                    if (preview) {
                        preview.innerHTML = `<img src="${e.target.result}" alt="Profile Preview">`;
                    }
                }
                reader.readAsDataURL(this.files[0]);
            }
        });

        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert-success, .alert-error, .alert-info').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Confirm before leaving with unsaved changes
        let formChanged = false;
        
        document.querySelectorAll('form input, form select, form textarea').forEach(input => {
            input.addEventListener('change', () => {
                formChanged = true;
            });
        });
        
        window.addEventListener('beforeunload', function(e) {
            if (formChanged) {
                e.preventDefault();
                e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
            }
        });
        
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', () => {
                formChanged = false;
            });
        });
    </script>
</body>
</html>