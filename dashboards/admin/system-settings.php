<?php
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

// Handle settings updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $section = $_POST['section'] ?? '';
    
    if ($section === 'general') {
        // Update general settings
        $siteName = $_POST['site_name'] ?? '';
        $siteDescription = $_POST['site_description'] ?? '';
        $adminEmail = $_POST['admin_email'] ?? '';
        $timezone = $_POST['timezone'] ?? 'Africa/Nairobi';
        
        // In a real application, save these to database or config file
        $_SESSION['settings']['site_name'] = $siteName;
        $_SESSION['settings']['site_description'] = $siteDescription;
        $_SESSION['settings']['admin_email'] = $adminEmail;
        $_SESSION['settings']['timezone'] = $timezone;
        
        $success = "General settings updated successfully!";
        
    } elseif ($section === 'registration') {
        // Update registration settings
        $allowStudentRegistration = isset($_POST['allow_student_registration']) ? 1 : 0;
        $allowTeacherRegistration = isset($_POST['allow_teacher_registration']) ? 1 : 0;
        $requireEmailVerification = isset($_POST['require_email_verification']) ? 1 : 0;
        $defaultUserRole = $_POST['default_user_role'] ?? 'student';
        
        $_SESSION['settings']['allow_student_registration'] = $allowStudentRegistration;
        $_SESSION['settings']['allow_teacher_registration'] = $allowTeacherRegistration;
        $_SESSION['settings']['require_email_verification'] = $requireEmailVerification;
        $_SESSION['settings']['default_user_role'] = $defaultUserRole;
        
        $success = "Registration settings updated successfully!";
        
    } elseif ($section === 'email') {
        // Update email settings
        $smtpHost = $_POST['smtp_host'] ?? '';
        $smtpPort = $_POST['smtp_port'] ?? '587';
        $smtpUsername = $_POST['smtp_username'] ?? '';
        $smtpPassword = $_POST['smtp_password'] ?? '';
        $smtpEncryption = $_POST['smtp_encryption'] ?? 'tls';
        $fromEmail = $_POST['from_email'] ?? '';
        $fromName = $_POST['from_name'] ?? '';
        
        $_SESSION['settings']['smtp_host'] = $smtpHost;
        $_SESSION['settings']['smtp_port'] = $smtpPort;
        $_SESSION['settings']['smtp_username'] = $smtpUsername;
        $_SESSION['settings']['smtp_encryption'] = $smtpEncryption;
        $_SESSION['settings']['from_email'] = $fromEmail;
        $_SESSION['settings']['from_name'] = $fromName;
        
        $success = "Email settings updated successfully!";
        
    } elseif ($section === 'security') {
        // Update security settings
        $sessionTimeout = $_POST['session_timeout'] ?? '30';
        $passwordMinLength = $_POST['password_min_length'] ?? '8';
        $requireStrongPassword = isset($_POST['require_strong_password']) ? 1 : 0;
        $maxLoginAttempts = $_POST['max_login_attempts'] ?? '5';
        $lockoutTime = $_POST['lockout_time'] ?? '15';
        
        $_SESSION['settings']['session_timeout'] = $sessionTimeout;
        $_SESSION['settings']['password_min_length'] = $passwordMinLength;
        $_SESSION['settings']['require_strong_password'] = $requireStrongPassword;
        $_SESSION['settings']['max_login_attempts'] = $maxLoginAttempts;
        $_SESSION['settings']['lockout_time'] = $lockoutTime;
        
        $success = "Security settings updated successfully!";
        
    } elseif ($section === 'backup') {
        // Handle backup
        if (isset($_POST['create_backup'])) {
            // Create database backup
            $backupFile = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            $backupPath = __DIR__ . '/../../backups/' . $backupFile;
            
            // Ensure backup directory exists
            if (!is_dir(__DIR__ . '/../../backups')) {
                mkdir(__DIR__ . '/../../backups', 0777, true);
            }
            
            // Get database name from config
            $dbname = 'edusmart_db';
            
            // Create backup using mysqldump (if available) or fallback to SQL dump
            try {
                // Try to use mysqldump first
                $command = "mysqldump --user=root --host=localhost $dbname > \"$backupPath\" 2>&1";
                $output = shell_exec($command);
                
                if (file_exists($backupPath) && filesize($backupPath) > 0) {
                    $success = "Backup created successfully: $backupFile";
                } else {
                    // Fallback: create backup using SQL queries
                    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    $sql = "-- Database Backup for $dbname\n-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
                    
                    foreach ($tables as $table) {
                        // Get create table syntax
                        $createTable = $db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_ASSOC);
                        $sql .= "\n-- Table structure for table `$table`\n";
                        $sql .= $createTable['Create Table'] . ";\n\n";
                        
                        // Get table data
                        $rows = $db->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
                        if (!empty($rows)) {
                            $sql .= "-- Dumping data for table `$table`\n";
                            foreach ($rows as $row) {
                                $values = array_map(function($value) use ($db) {
                                    return $value === null ? 'NULL' : $db->quote($value);
                                }, array_values($row));
                                $sql .= "INSERT INTO `$table` VALUES (" . implode(', ', $values) . ");\n";
                            }
                            $sql .= "\n";
                        }
                    }
                    
                    file_put_contents($backupPath, $sql);
                    $success = "Backup created successfully (PHP fallback): $backupFile";
                }
            } catch (Exception $e) {
                $error = "Backup failed: " . $e->getMessage();
            }
        } elseif (isset($_POST['restore_backup']) && isset($_FILES['backup_file'])) {
            // Restore from backup
            $file = $_FILES['backup_file'];
            
            if ($file['error'] === UPLOAD_ERR_OK) {
                $sql = file_get_contents($file['tmp_name']);
                
                try {
                    // Disable foreign key checks temporarily
                    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
                    
                    // Execute the SQL dump
                    $db->exec($sql);
                    
                    // Re-enable foreign key checks
                    $db->exec("SET FOREIGN_KEY_CHECKS = 1");
                    
                    $success = "Database restored successfully!";
                } catch (PDOException $e) {
                    $error = "Restore failed: " . $e->getMessage();
                }
            } else {
                $error = "File upload failed.";
            }
        } elseif (isset($_POST['delete_backup']) && isset($_POST['backup_file'])) {
            // Delete a backup file
            $backupFile = $_POST['backup_file'];
            $backupPath = __DIR__ . '/../../backups/' . basename($backupFile);
            
            if (file_exists($backupPath) && unlink($backupPath)) {
                $success = "Backup deleted successfully!";
            } else {
                $error = "Failed to delete backup.";
            }
        }
    } elseif ($section === 'maintenance') {
        // Maintenance mode
        $maintenanceMode = isset($_POST['maintenance_mode']) ? 1 : 0;
        $maintenanceMessage = $_POST['maintenance_message'] ?? 'Site is under maintenance. Please check back later.';
        
        $_SESSION['settings']['maintenance_mode'] = $maintenanceMode;
        $_SESSION['settings']['maintenance_message'] = $maintenanceMessage;
        
        $success = "Maintenance settings updated successfully!";
    }
}

// Get current settings (from session or defaults)
$settings = [
    'site_name' => $_SESSION['settings']['site_name'] ?? 'EduSmart',
    'site_description' => $_SESSION['settings']['site_description'] ?? 'AI-Powered Learning Platform',
    'admin_email' => $_SESSION['settings']['admin_email'] ?? 'admin@edusmart.com',
    'timezone' => $_SESSION['settings']['timezone'] ?? 'Africa/Nairobi',
    'allow_student_registration' => $_SESSION['settings']['allow_student_registration'] ?? 1,
    'allow_teacher_registration' => $_SESSION['settings']['allow_teacher_registration'] ?? 1,
    'require_email_verification' => $_SESSION['settings']['require_email_verification'] ?? 0,
    'default_user_role' => $_SESSION['settings']['default_user_role'] ?? 'student',
    'smtp_host' => $_SESSION['settings']['smtp_host'] ?? 'smtp.gmail.com',
    'smtp_port' => $_SESSION['settings']['smtp_port'] ?? '587',
    'smtp_username' => $_SESSION['settings']['smtp_username'] ?? '',
    'smtp_encryption' => $_SESSION['settings']['smtp_encryption'] ?? 'tls',
    'from_email' => $_SESSION['settings']['from_email'] ?? 'noreply@edusmart.com',
    'from_name' => $_SESSION['settings']['from_name'] ?? 'EduSmart',
    'session_timeout' => $_SESSION['settings']['session_timeout'] ?? '30',
    'password_min_length' => $_SESSION['settings']['password_min_length'] ?? '8',
    'require_strong_password' => $_SESSION['settings']['require_strong_password'] ?? 1,
    'max_login_attempts' => $_SESSION['settings']['max_login_attempts'] ?? '5',
    'lockout_time' => $_SESSION['settings']['lockout_time'] ?? '15',
    'maintenance_mode' => $_SESSION['settings']['maintenance_mode'] ?? 0,
    'maintenance_message' => $_SESSION['settings']['maintenance_message'] ?? 'Site is under maintenance. Please check back later.',
    'version' => '1.0.0',
    'last_updated' => '2026-02-16'
];

// Get list of available timezones
$timezones = [
    'Africa/Nairobi' => 'Nairobi (EAT)',
    'Africa/Kampala' => 'Kampala (EAT)',
    'Africa/Dar_es_Salaam' => 'Dar es Salaam (EAT)',
    'Africa/Johannesburg' => 'Johannesburg (SAST)',
    'Africa/Lagos' => 'Lagos (WAT)',
    'Africa/Cairo' => 'Cairo (EET)',
    'Europe/London' => 'London (GMT/BST)',
    'America/New_York' => 'New York (EST/EDT)',
    'America/Chicago' => 'Chicago (CST/CDT)',
    'America/Denver' => 'Denver (MST/MDT)',
    'America/Los_Angeles' => 'Los Angeles (PST/PDT)',
    'Asia/Dubai' => 'Dubai (GST)',
    'Asia/Singapore' => 'Singapore (SGT)',
    'Australia/Sydney' => 'Sydney (AEST/AEDT)'
];

// Get list of backup files
$backupDir = __DIR__ . '/../../backups';
$backups = [];
if (is_dir($backupDir)) {
    $files = scandir($backupDir);
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $backups[] = [
                'name' => $file,
                'size' => filesize($backupDir . '/' . $file),
                'date' => date('Y-m-d H:i:s', filemtime($backupDir . '/' . $file))
            ];
        }
    }
    // Sort by date descending
    usort($backups, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Admin Dashboard</title>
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
        .settings-container {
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
            font-size: 0.9rem;
        }

        .breadcrumb a {
            color: var(--primary);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        .breadcrumb i {
            font-size: 0.75rem;
        }

        /* Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-title h1 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 0.25rem;
        }

        .header-title p {
            color: var(--text-light);
        }

        .version-badge {
            background: var(--primary);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 9999px;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.875rem;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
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
        }

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .btn-secondary {
            background: white;
            color: var(--text);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: var(--light);
        }

        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.75rem;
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

        .alert-info {
            background: #dbeafe;
            border: 1px solid #bfdbfe;
            color: #1e40af;
        }

        .alert-warning {
            background: #fed7aa;
            border: 1px solid #fde68a;
            color: #92400e;
        }

        /* Settings Tabs */
        .settings-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            background: white;
            padding: 1rem;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .tab-btn {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            background: white;
            color: var(--text);
            border: 1px solid var(--border);
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .tab-btn:hover {
            background: var(--light);
            border-color: var(--primary);
        }

        .tab-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .tab-btn i {
            font-size: 1rem;
        }

        /* Settings Panels */
        .settings-panel {
            display: none;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .settings-panel.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .panel-header {
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }

        .panel-header h2 {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .panel-header p {
            color: var(--text-light);
        }

        /* Form Styles */
        .settings-form {
            max-width: 800px;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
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

        .form-input, .form-select, .form-textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            transition: all 0.2s;
            background: white;
        }

        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }

        .form-textarea {
            min-height: 100px;
            resize: vertical;
        }

        .form-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            padding: 0.5rem 0;
        }

        .form-checkbox input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .form-checkbox span {
            font-size: 0.875rem;
            color: var(--text);
        }

        .form-hint {
            font-size: 0.75rem;
            color: var(--text-light);
            margin-top: 0.25rem;
        }

        /* Info Cards */
        .info-card {
            background: var(--light);
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--info);
        }

        .info-card.warning {
            border-left-color: var(--warning);
        }

        .info-card h4 {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }

        .info-card p {
            font-size: 0.875rem;
            color: var(--text-light);
        }

        /* Backup List */
        .backup-list {
            margin-top: 2rem;
        }

        .backup-list h3 {
            margin-bottom: 1rem;
            font-size: 1.25rem;
        }

        .backup-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 0.5rem;
            background: var(--light);
        }

        .backup-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .backup-info i {
            font-size: 1.5rem;
            color: var(--primary);
        }

        .backup-details h4 {
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }

        .backup-details small {
            color: var(--text-light);
        }

        .backup-actions {
            display: flex;
            gap: 0.5rem;
        }

        /* File Upload */
        .file-upload {
            border: 2px dashed var(--border);
            border-radius: 8px;
            padding: 2rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            margin-bottom: 1rem;
        }

        .file-upload:hover {
            border-color: var(--primary);
            background: var(--light);
        }

        .file-upload i {
            font-size: 2rem;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }

        .file-upload p {
            color: var(--text-light);
        }

        .file-upload small {
            color: var(--text-light);
            font-size: 0.75rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .settings-tabs {
                flex-direction: column;
            }
            
            .tab-btn {
                width: 100%;
                justify-content: center;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .backup-item {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .backup-info {
                flex-direction: column;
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
            <span><i class="fas fa-user-shield"></i> <?php echo htmlspecialchars($_SESSION['name'] ?? $_SESSION['email'] ?? 'Admin'); ?></span>
            <a href="../../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </nav>

    <div class="settings-container">
        <!-- Breadcrumb -->
        <nav class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="fas fa-chevron-right"></i>
            <span>System Settings</span>
        </nav>

        <!-- Page Header -->
        <div class="page-header">
            <div class="header-title">
                <h1>System Settings</h1>
                <p>Configure and manage your EduSmart platform</p>
            </div>
            <div class="version-badge">
                <i class="fas fa-code-branch"></i> v<?php echo $settings['version']; ?>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Settings Tabs -->
        <div class="settings-tabs">
            <button class="tab-btn active" onclick="showTab('general', this)">
                <i class="fas fa-globe"></i> General
            </button>
            <button class="tab-btn" onclick="showTab('registration', this)">
                <i class="fas fa-user-plus"></i> Registration
            </button>
            <button class="tab-btn" onclick="showTab('email', this)">
                <i class="fas fa-envelope"></i> Email
            </button>
            <button class="tab-btn" onclick="showTab('security', this)">
                <i class="fas fa-shield-alt"></i> Security
            </button>
            <button class="tab-btn" onclick="showTab('backup', this)">
                <i class="fas fa-database"></i> Backup
            </button>
            <button class="tab-btn" onclick="showTab('maintenance', this)">
                <i class="fas fa-tools"></i> Maintenance
            </button>
            <button class="tab-btn" onclick="showTab('system', this)">
                <i class="fas fa-info-circle"></i> System Info
            </button>
        </div>

        <!-- General Settings Panel -->
        <div id="general" class="settings-panel active">
            <div class="panel-header">
                <h2><i class="fas fa-globe"></i> General Settings</h2>
                <p>Configure basic platform information and preferences</p>
            </div>
            <form method="POST" class="settings-form">
                <input type="hidden" name="section" value="general">
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-school"></i> Site Name
                    </label>
                    <input type="text" name="site_name" class="form-input" 
                           value="<?php echo htmlspecialchars($settings['site_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-align-left"></i> Site Description
                    </label>
                    <textarea name="site_description" class="form-textarea" rows="3"><?php echo htmlspecialchars($settings['site_description']); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i> Admin Email
                        </label>
                        <input type="email" name="admin_email" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['admin_email']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-clock"></i> Timezone
                        </label>
                        <select name="timezone" class="form-select">
                            <?php foreach ($timezones as $value => $label): ?>
                                <option value="<?php echo $value; ?>" <?php echo $settings['timezone'] === $value ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save General Settings
                </button>
            </form>
        </div>

        <!-- Registration Settings Panel -->
        <div id="registration" class="settings-panel">
            <div class="panel-header">
                <h2><i class="fas fa-user-plus"></i> Registration Settings</h2>
                <p>Configure user registration options and defaults</p>
            </div>
            <form method="POST" class="settings-form">
                <input type="hidden" name="section" value="registration">

                <div class="info-card">
                    <h4><i class="fas fa-info-circle"></i> Registration Options</h4>
                    <p>Control who can register and what happens after registration.</p>
                </div>

                <div class="form-group">
                    <label class="form-checkbox">
                        <input type="checkbox" name="allow_student_registration" <?php echo $settings['allow_student_registration'] ? 'checked' : ''; ?>>
                        <span>Allow Student Registration</span>
                    </label>
                    <div class="form-hint">Students can create accounts without admin approval</div>
                </div>

                <div class="form-group">
                    <label class="form-checkbox">
                        <input type="checkbox" name="allow_teacher_registration" <?php echo $settings['allow_teacher_registration'] ? 'checked' : ''; ?>>
                        <span>Allow Teacher Registration</span>
                    </label>
                    <div class="form-hint">Teachers can register but require admin approval</div>
                </div>

                <div class="form-group">
                    <label class="form-checkbox">
                        <input type="checkbox" name="require_email_verification" <?php echo $settings['require_email_verification'] ? 'checked' : ''; ?>>
                        <span>Require Email Verification</span>
                    </label>
                    <div class="form-hint">Users must verify their email address before logging in</div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-user-tag"></i> Default User Role
                    </label>
                    <select name="default_user_role" class="form-select">
                        <option value="student" <?php echo $settings['default_user_role'] === 'student' ? 'selected' : ''; ?>>Student</option>
                        <option value="teacher" <?php echo $settings['default_user_role'] === 'teacher' ? 'selected' : ''; ?>>Teacher</option>
                    </select>
                    <div class="form-hint">Default role assigned to new registrations</div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Registration Settings
                </button>
            </form>
        </div>

        <!-- Email Settings Panel -->
        <div id="email" class="settings-panel">
            <div class="panel-header">
                <h2><i class="fas fa-envelope"></i> Email Settings</h2>
                <p>Configure email server and notification settings</p>
            </div>
            <form method="POST" class="settings-form">
                <input type="hidden" name="section" value="email">

                <div class="info-card warning">
                    <h4><i class="fas fa-exclamation-triangle"></i> SMTP Configuration</h4>
                    <p>These settings are required for sending emails (password resets, notifications, etc.)</p>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-server"></i> SMTP Host
                        </label>
                        <input type="text" name="smtp_host" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['smtp_host']); ?>" placeholder="smtp.gmail.com">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-plug"></i> SMTP Port
                        </label>
                        <input type="number" name="smtp_port" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['smtp_port']); ?>" placeholder="587">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user"></i> SMTP Username
                        </label>
                        <input type="text" name="smtp_username" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['smtp_username']); ?>" placeholder="your-email@gmail.com">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-lock"></i> SMTP Password
                        </label>
                        <input type="password" name="smtp_password" class="form-input" 
                               placeholder="Enter password">
                        <div class="form-hint">Leave blank to keep current password</div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-shield"></i> Encryption
                        </label>
                        <select name="smtp_encryption" class="form-select">
                            <option value="tls" <?php echo $settings['smtp_encryption'] === 'tls' ? 'selected' : ''; ?>>TLS</option>
                            <option value="ssl" <?php echo $settings['smtp_encryption'] === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                            <option value="none" <?php echo $settings['smtp_encryption'] === 'none' ? 'selected' : ''; ?>>None</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-at"></i> From Email
                        </label>
                        <input type="email" name="from_email" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['from_email']); ?>" placeholder="noreply@edusmart.com">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-tag"></i> From Name
                    </label>
                    <input type="text" name="from_name" class="form-input" 
                           value="<?php echo htmlspecialchars($settings['from_name']); ?>" placeholder="EduSmart">
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Email Settings
                </button>
            </form>
        </div>

        <!-- Security Settings Panel -->
        <div id="security" class="settings-panel">
            <div class="panel-header">
                <h2><i class="fas fa-shield-alt"></i> Security Settings</h2>
                <p>Configure security and authentication options</p>
            </div>
            <form method="POST" class="settings-form">
                <input type="hidden" name="section" value="security">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-hourglass-half"></i> Session Timeout (minutes)
                        </label>
                        <input type="number" name="session_timeout" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['session_timeout']); ?>" min="5" max="480">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i> Minimum Password Length
                        </label>
                        <input type="number" name="password_min_length" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['password_min_length']); ?>" min="6" max="20">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-checkbox">
                        <input type="checkbox" name="require_strong_password" <?php echo $settings['require_strong_password'] ? 'checked' : ''; ?>>
                        <span>Require Strong Passwords</span>
                    </label>
                    <div class="form-hint">Passwords must contain uppercase, lowercase, numbers, and special characters</div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-exclamation-triangle"></i> Max Login Attempts
                        </label>
                        <input type="number" name="max_login_attempts" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['max_login_attempts']); ?>" min="3" max="10">
                        <div class="form-hint">Number of failed attempts before lockout</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-clock"></i> Lockout Time (minutes)
                        </label>
                        <input type="number" name="lockout_time" class="form-input" 
                               value="<?php echo htmlspecialchars($settings['lockout_time']); ?>" min="5" max="60">
                        <div class="form-hint">How long to lock the account after max attempts</div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Security Settings
                </button>
            </form>
        </div>

        <!-- Backup Panel -->
        <div id="backup" class="settings-panel">
            <div class="panel-header">
                <h2><i class="fas fa-database"></i> Backup & Restore</h2>
                <p>Create database backups and restore from backups</p>
            </div>

            <div class="info-card">
                <h4><i class="fas fa-info-circle"></i> Backup Information</h4>
                <p>Regular backups help protect your data. Create backups before making major changes.</p>
            </div>

            <form method="POST" class="settings-form" style="margin-bottom: 2rem;">
                <input type="hidden" name="section" value="backup">
                <button type="submit" name="create_backup" class="btn btn-success">
                    <i class="fas fa-download"></i> Create New Backup
                </button>
            </form>

            <h3 style="margin-bottom: 1rem;">Restore from Backup</h3>
            <form method="POST" enctype="multipart/form-data" class="settings-form">
                <input type="hidden" name="section" value="backup">
                
                <div class="file-upload" onclick="document.getElementById('backupFile').click()">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p>Click to select a backup file</p>
                    <small>Only .sql files are supported</small>
                    <input type="file" id="backupFile" name="backup_file" accept=".sql" style="display: none;" required>
                </div>

                <button type="submit" name="restore_backup" class="btn btn-warning" onclick="return confirm('WARNING: This will overwrite your current database. Are you sure?')">
                    <i class="fas fa-undo-alt"></i> Restore Database
                </button>
            </form>

            <?php if (!empty($backups)): ?>
                <div class="backup-list">
                    <h3>Recent Backups</h3>
                    <?php foreach ($backups as $backup): ?>
                        <div class="backup-item">
                            <div class="backup-info">
                                <i class="fas fa-file-archive"></i>
                                <div class="backup-details">
                                    <h4><?php echo htmlspecialchars($backup['name']); ?></h4>
                                    <small>
                                        <?php echo number_format($backup['size'] / 1024, 2); ?> KB • 
                                        <?php echo $backup['date']; ?>
                                    </small>
                                </div>
                            </div>
                            <div class="backup-actions">
                                <a href="../../backups/<?php echo urlencode($backup['name']); ?>" class="btn btn-sm btn-secondary" download>
                                    <i class="fas fa-download"></i>
                                </a>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this backup?')">
                                    <input type="hidden" name="section" value="backup">
                                    <input type="hidden" name="delete_backup" value="1">
                                    <input type="hidden" name="backup_file" value="<?php echo htmlspecialchars($backup['name']); ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Maintenance Panel -->
        <div id="maintenance" class="settings-panel">
            <div class="panel-header">
                <h2><i class="fas fa-tools"></i> Maintenance Mode</h2>
                <p>Put the site in maintenance mode for updates</p>
            </div>

            <div class="info-card warning">
                <h4><i class="fas fa-exclamation-triangle"></i> Maintenance Mode</h4>
                <p>When enabled, only admins can access the site. All other users will see a maintenance message.</p>
            </div>

            <form method="POST" class="settings-form">
                <input type="hidden" name="section" value="maintenance">

                <div class="form-group">
                    <label class="form-checkbox">
                        <input type="checkbox" name="maintenance_mode" <?php echo $settings['maintenance_mode'] ? 'checked' : ''; ?>>
                        <span>Enable Maintenance Mode</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-comment"></i> Maintenance Message
                    </label>
                    <textarea name="maintenance_message" class="form-textarea" rows="4"><?php echo htmlspecialchars($settings['maintenance_message']); ?></textarea>
                    <div class="form-hint">This message will be displayed to users</div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Maintenance Settings
                </button>
            </form>
        </div>

        <!-- System Info Panel -->
        <div id="system" class="settings-panel">
            <div class="panel-header">
                <h2><i class="fas fa-info-circle"></i> System Information</h2>
                <p>Technical details about your EduSmart installation</p>
            </div>

            <div class="info-card">
                <h4><i class="fas fa-code-branch"></i> Version Information</h4>
                <p><strong>EduSmart Version:</strong> <?php echo $settings['version']; ?></p>
                <p><strong>Last Updated:</strong> <?php echo $settings['last_updated']; ?></p>
                <p><strong>PHP Version:</strong> <?php echo phpversion(); ?></p>
                <p><strong>Database:</strong> MySQL (MariaDB)</p>
                <p><strong>Server:</strong> <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></p>
            </div>

            <div class="info-card">
                <h4><i class="fas fa-folder"></i> Directory Permissions</h4>
                <p><strong>Uploads Directory:</strong> <?php echo is_writable('../../uploads') ? '✅ Writable' : '❌ Not Writable'; ?></p>
                <p><strong>Backups Directory:</strong> <?php echo is_writable('../../backups') ? '✅ Writable' : '❌ Not Writable'; ?></p>
                <p><strong>Logs Directory:</strong> <?php echo is_writable('../../logs') ? '✅ Writable' : '❌ Not Writable'; ?></p>
            </div>

            <div class="info-card">
                <h4><i class="fas fa-database"></i> Database Statistics</h4>
                <?php
                try {
                    $stats = $db->query("
                        SELECT 
                            (SELECT COUNT(*) FROM users) as total_users,
                            (SELECT COUNT(*) FROM resources) as total_resources,
                            (SELECT COUNT(*) FROM teacher_details) as total_teachers,
                            (SELECT COUNT(*) FROM enrollments) as total_enrollments
                    ")->fetch(PDO::FETCH_ASSOC);
                    ?>
                    <p><strong>Total Users:</strong> <?php echo $stats['total_users']; ?></p>
                    <p><strong>Total Resources:</strong> <?php echo $stats['total_resources']; ?></p>
                    <p><strong>Teachers with Details:</strong> <?php echo $stats['total_teachers']; ?></p>
                    <p><strong>Enrollments:</strong> <?php echo $stats['total_enrollments']; ?></p>
                <?php } catch (Exception $e) { ?>
                    <p>Unable to fetch database statistics</p>
                <?php } ?>
            </div>
        </div>
    </div>

    <script>
        // Tab switching function
        function showTab(tabId, btnElement) {
            // Hide all panels
            document.querySelectorAll('.settings-panel').forEach(panel => {
                panel.classList.remove('active');
            });
            
            // Show selected panel
            document.getElementById(tabId).classList.add('active');
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Add active class to clicked button
            btnElement.classList.add('active');
        }

        // File upload click handler
        document.querySelector('.file-upload')?.addEventListener('click', function() {
            document.getElementById('backupFile').click();
        });

        // Display selected file name
        document.getElementById('backupFile')?.addEventListener('change', function(e) {
            const fileName = e.target.files[0]?.name;
            if (fileName) {
                const uploadDiv = document.querySelector('.file-upload p');
                uploadDiv.innerHTML = `Selected: ${fileName}`;
            }
        });
    </script>
</body>
</html>