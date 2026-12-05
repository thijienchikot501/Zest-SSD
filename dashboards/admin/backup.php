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

// Create backups directory if it doesn't exist
$backupDir = __DIR__ . '/../../backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0777, true);
}

// Handle backup actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_backup') {
        // Create database backup
        $backupFile = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        $backupPath = $backupDir . '/' . $backupFile;
        
        try {
            // Get database name
            $dbname = 'edusmart_db';
            
            // Try to use mysqldump first (better for large databases)
            $command = "mysqldump --user=root --host=localhost $dbname > \"$backupPath\" 2>&1";
            $output = shell_exec($command);
            
            if (file_exists($backupPath) && filesize($backupPath) > 0) {
                $success = "Backup created successfully: $backupFile";
            } else {
                // Fallback: create backup using PHP
                $sql = $createPhpBackup($db, $dbname);
                file_put_contents($backupPath, $sql);
                $success = "Backup created successfully (PHP method): $backupFile";
            }
        } catch (Exception $e) {
            $error = "Backup failed: " . $e->getMessage();
        }
    } 
    elseif ($action === 'restore_backup' && isset($_FILES['backup_file'])) {
        // Restore from uploaded backup file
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
                
                $success = "Database restored successfully from " . $file['name'];
            } catch (PDOException $e) {
                $error = "Restore failed: " . $e->getMessage();
            }
        } else {
            $error = "File upload failed.";
        }
    }
    elseif ($action === 'delete_backup' && isset($_POST['backup_file'])) {
        // Delete a backup file
        $backupFile = $_POST['backup_file'];
        $backupPath = $backupDir . '/' . basename($backupFile);
        
        if (file_exists($backupPath) && unlink($backupPath)) {
            $success = "Backup deleted successfully!";
        } else {
            $error = "Failed to delete backup.";
        }
    }
    elseif ($action === 'download_backup' && isset($_POST['backup_file'])) {
        // Download a backup file
        $backupFile = $_POST['backup_file'];
        $backupPath = $backupDir . '/' . basename($backupFile);
        
        if (file_exists($backupPath)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($backupPath) . '"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($backupPath));
            readfile($backupPath);
            exit;
        } else {
            $error = "Backup file not found.";
        }
    }
    elseif ($action === 'optimize_tables') {
        // Optimize database tables
        try {
            $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            $optimized = 0;
            
            foreach ($tables as $table) {
                $db->exec("OPTIMIZE TABLE $table");
                $optimized++;
            }
            
            $success = "$optimized tables optimized successfully!";
        } catch (Exception $e) {
            $error = "Optimization failed: " . $e->getMessage();
        }
    }
}

// Helper function to create PHP-based backup
function createPhpBackup($db, $dbname) {
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $sql = "-- Database Backup for $dbname\n";
    $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $sql .= "-- PHP Version: " . phpversion() . "\n\n";
    
    foreach ($tables as $table) {
        // Get create table syntax
        $createTable = $db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_ASSOC);
        $sql .= "\n-- Table structure for table `$table`\n";
        $sql .= "DROP TABLE IF EXISTS `$table`;\n";
        $sql .= $createTable['Create Table'] . ";\n\n";
        
        // Get table data
        $rows = $db->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $sql .= "-- Dumping data for table `$table`\n";
            
            // Get column names
            $columns = array_keys($rows[0]);
            $columnList = '`' . implode('`, `', $columns) . '`';
            
            foreach ($rows as $row) {
                $values = array_map(function($value) use ($db) {
                    if ($value === null) {
                        return 'NULL';
                    }
                    return $db->quote($value);
                }, array_values($row));
                
                $sql .= "INSERT INTO `$table` ($columnList) VALUES (" . implode(', ', $values) . ");\n";
            }
            $sql .= "\n";
        }
    }
    
    return $sql;
}

// Get list of backup files
$backups = [];
if (is_dir($backupDir)) {
    $files = scandir($backupDir);
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $backups[] = [
                'name' => $file,
                'size' => filesize($backupDir . '/' . $file),
                'size_formatted' => formatFileSize(filesize($backupDir . '/' . $file)),
                'date' => date('Y-m-d H:i:s', filemtime($backupDir . '/' . $file))
            ];
        }
    }
    // Sort by date descending (newest first)
    usort($backups, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
}

// Helper function to format file size
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

// Get database statistics
try {
    $dbStats = [
        'size' => 0,
        'tables' => 0,
        'rows' => 0
    ];
    
    $tables = $db->query("SHOW TABLE STATUS")->fetchAll(PDO::FETCH_ASSOC);
    $dbStats['tables'] = count($tables);
    
    foreach ($tables as $table) {
        $dbStats['size'] += $table['Data_length'] + $table['Index_length'];
        $dbStats['rows'] += $table['Rows'] ?? 0;
    }
    
    $dbStats['size_formatted'] = formatFileSize($dbStats['size']);
} catch (Exception $e) {
    $dbStats = null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Backup - Admin Dashboard</title>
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
        .backup-container {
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

        .header-actions {
            display: flex;
            gap: 1rem;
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
            padding: 0.5rem 1rem;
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

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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

        /* Action Cards */
        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .action-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
        }

        .action-card h2 {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--dark);
        }

        .action-card h2 i {
            color: var(--primary);
        }

        .action-card p {
            color: var(--text-light);
            font-size: 0.875rem;
            margin-bottom: 1.5rem;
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
            margin-bottom: 0.25rem;
        }

        .file-upload small {
            color: var(--text-light);
            font-size: 0.75rem;
        }

        .file-name {
            margin-top: 0.5rem;
            padding: 0.5rem;
            background: var(--light);
            border-radius: 4px;
            font-size: 0.875rem;
            color: var(--primary);
        }

        /* Backup List */
        .backup-list {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .list-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            background: var(--light);
            border-bottom: 1px solid var(--border);
        }

        .list-header h2 {
            font-size: 1.25rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .backup-count {
            background: var(--primary);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
        }

        .backup-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border);
            transition: all 0.2s;
        }

        .backup-item:hover {
            background: var(--light);
        }

        .backup-item:last-child {
            border-bottom: none;
        }

        .backup-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex: 1;
        }

        .backup-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            background: var(--light);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
        }

        .backup-details {
            flex: 1;
        }

        .backup-name {
            font-weight: 500;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .backup-name span {
            font-size: 0.75rem;
            color: var(--text-light);
            font-weight: normal;
        }

        .backup-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.75rem;
            color: var(--text-light);
        }

        .backup-meta i {
            margin-right: 0.25rem;
        }

        .backup-actions {
            display: flex;
            gap: 0.5rem;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            margin-bottom: 0.5rem;
            color: var(--text);
        }

        .empty-state p {
            margin-bottom: 1.5rem;
        }

        /* Loading Spinner */
        .spinner {
            display: inline-block;
            width: 1rem;
            height: 1rem;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Progress Bar */
        .progress-bar {
            width: 100%;
            height: 4px;
            background: var(--light);
            border-radius: 2px;
            overflow: hidden;
            margin-top: 1rem;
        }

        .progress-fill {
            height: 100%;
            background: var(--success);
            width: 0%;
            transition: width 0.3s ease;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .action-grid {
                grid-template-columns: 1fr;
            }
            
            .backup-item {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .backup-info {
                flex-direction: column;
                text-align: center;
            }
            
            .backup-meta {
                justify-content: center;
            }
            
            .backup-actions {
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
            <span><i class="fas fa-user-shield"></i> <?php echo htmlspecialchars($_SESSION['name'] ?? $_SESSION['email'] ?? 'Admin'); ?></span>
            <a href="../../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </nav>

    <div class="backup-container">
        <!-- Breadcrumb -->
        <nav class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="fas fa-chevron-right"></i>
            <span>Database Backup</span>
        </nav>

        <!-- Page Header -->
        <div class="page-header">
            <div class="header-title">
                <h1>Database Backup</h1>
                <p>Create, manage, and restore database backups</p>
            </div>
            <div class="header-actions">
                <a href="system-settings.php" class="btn btn-secondary">
                    <i class="fas fa-cog"></i> System Settings
                </a>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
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

        <!-- Database Statistics -->
        <?php if ($dbStats): ?>
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4361ee, #3a56d4);">
                    <i class="fas fa-database"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $dbStats['size_formatted']; ?></h3>
                    <p>Database Size</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-table"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $dbStats['tables']; ?></h3>
                    <p>Total Tables</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                    <i class="fas fa-rows"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($dbStats['rows']); ?></h3>
                    <p>Total Rows</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                    <i class="fas fa-file-archive"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo count($backups); ?></h3>
                    <p>Backup Files</p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Action Cards -->
        <div class="action-grid">
            <!-- Create Backup Card -->
            <div class="action-card">
                <h2><i class="fas fa-plus-circle"></i> Create Backup</h2>
                <p>Create a new database backup file. This may take a few moments depending on database size.</p>
                <form method="POST" id="createBackupForm">
                    <input type="hidden" name="action" value="create_backup">
                    <button type="submit" class="btn btn-success" onclick="showBackupProgress(this)">
                        <i class="fas fa-download"></i> Create New Backup
                    </button>
                </form>
                <div id="backupProgress" style="display: none;">
                    <div class="progress-bar">
                        <div class="progress-fill" id="progressFill"></div>
                    </div>
                    <p style="font-size: 0.75rem; color: var(--text-light); margin-top: 0.5rem;">
                        <i class="fas fa-spinner fa-spin"></i> Creating backup...
                    </p>
                </div>
            </div>

            <!-- Restore Backup Card -->
            <div class="action-card">
                <h2><i class="fas fa-undo-alt"></i> Restore Backup</h2>
                <p>Restore database from an uploaded backup file. This will overwrite your current database.</p>
                <form method="POST" enctype="multipart/form-data" id="restoreForm" onsubmit="return confirmRestore()">
                    <input type="hidden" name="action" value="restore_backup">
                    
                    <div class="file-upload" onclick="document.getElementById('backupFile').click()">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p>Click to select a backup file</p>
                        <small>Only .sql files are supported</small>
                        <input type="file" id="backupFile" name="backup_file" accept=".sql" style="display: none;" required>
                    </div>
                    <div id="selectedFile" class="file-name" style="display: none;"></div>

                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-undo-alt"></i> Restore Database
                    </button>
                </form>
            </div>

            <!-- Optimize Tables Card -->
            <div class="action-card">
                <h2><i class="fas fa-tachometer-alt"></i> Optimize Tables</h2>
                <p>Optimize database tables to improve performance and reduce file size.</p>
                <form method="POST" onsubmit="return confirm('Are you sure you want to optimize all tables?')">
                    <input type="hidden" name="action" value="optimize_tables">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-tachometer-alt"></i> Optimize Now
                    </button>
                </form>
            </div>
        </div>

        <!-- Backup Files List -->
        <div class="backup-list">
            <div class="list-header">
                <h2><i class="fas fa-history"></i> Backup Files</h2>
                <span class="backup-count"><?php echo count($backups); ?> files</span>
            </div>

            <?php if (empty($backups)): ?>
                <div class="empty-state">
                    <i class="fas fa-database"></i>
                    <h3>No Backups Found</h3>
                    <p>Create your first backup to protect your data.</p>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="create_backup">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-plus"></i> Create First Backup
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <?php foreach ($backups as $backup): ?>
                    <div class="backup-item">
                        <div class="backup-info">
                            <div class="backup-icon">
                                <i class="fas fa-file-archive"></i>
                            </div>
                            <div class="backup-details">
                                <div class="backup-name">
                                    <?php echo htmlspecialchars($backup['name']); ?>
                                    <?php if ($backup === reset($backups)): ?>
                                        <span class="badge" style="background: var(--success); color: white; padding: 2px 8px; border-radius: 9999px;">Latest</span>
                                    <?php endif; ?>
                                </div>
                                <div class="backup-meta">
                                    <span><i class="fas fa-weight-hanging"></i> <?php echo $backup['size_formatted']; ?></span>
                                    <span><i class="fas fa-calendar"></i> <?php echo $backup['date']; ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="backup-actions">
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="download_backup">
                                <input type="hidden" name="backup_file" value="<?php echo htmlspecialchars($backup['name']); ?>">
                                <button type="submit" class="btn btn-sm btn-secondary" title="Download">
                                    <i class="fas fa-download"></i>
                                </button>
                            </form>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to restore this backup? This will overwrite your current database.')">
                                <input type="hidden" name="action" value="restore_backup">
                                <input type="hidden" name="backup_file" value="<?php echo htmlspecialchars($backup['name']); ?>">
                                <button type="submit" class="btn btn-sm btn-warning" title="Restore">
                                    <i class="fas fa-undo-alt"></i>
                                </button>
                            </form>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this backup?')">
                                <input type="hidden" name="action" value="delete_backup">
                                <input type="hidden" name="backup_file" value="<?php echo htmlspecialchars($backup['name']); ?>">
                                <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Info Card -->
        <div class="alert alert-info" style="margin-top: 2rem;">
            <i class="fas fa-info-circle"></i>
            <div>
                <strong>Backup Information:</strong>
                <ul style="margin-top: 0.5rem; margin-left: 1.5rem;">
                    <li>Backups are stored in the <code>/backups</code> directory</li>
                    <li>Each backup is a complete SQL dump of your database</li>
                    <li>Regular backups are recommended, especially before major updates</li>
                    <li>Larger databases may take longer to backup and restore</li>
                </ul>
            </div>
        </div>
    </div>

    <script>
        // File upload handling
        document.getElementById('backupFile')?.addEventListener('change', function(e) {
            const fileName = e.target.files[0]?.name;
            const selectedFileDiv = document.getElementById('selectedFile');
            
            if (fileName) {
                selectedFileDiv.textContent = 'Selected: ' + fileName;
                selectedFileDiv.style.display = 'block';
            } else {
                selectedFileDiv.style.display = 'none';
            }
        });

        // Confirm restore
        function confirmRestore() {
            const fileInput = document.getElementById('backupFile');
            if (!fileInput.files.length) {
                alert('Please select a backup file first.');
                return false;
            }
            return confirm('WARNING: This will completely replace your current database with the backup. This action cannot be undone. Are you absolutely sure?');
        }

        // Show backup progress
        function showBackupProgress(btn) {
            const form = document.getElementById('createBackupForm');
            const progress = document.getElementById('backupProgress');
            const progressFill = document.getElementById('progressFill');
            
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner"></span> Creating Backup...';
            
            progress.style.display = 'block';
            
            // Simulate progress (actual progress would require AJAX)
            let width = 0;
            const interval = setInterval(() => {
                if (width >= 90) {
                    clearInterval(interval);
                } else {
                    width += 10;
                    progressFill.style.width = width + '%';
                }
            }, 500);
            
            // Form will submit normally
            setTimeout(() => {
                form.submit();
            }, 100);
        }

        // Delete backup confirmation
        function deleteBackup(fileName) {
            if (confirm(`Are you sure you want to delete ${fileName}?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_backup">
                    <input type="hidden" name="backup_file" value="${fileName}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Download backup
        function downloadBackup(fileName) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="download_backup">
                <input type="hidden" name="backup_file" value="${fileName}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>
</html>