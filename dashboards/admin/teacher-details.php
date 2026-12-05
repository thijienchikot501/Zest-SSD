<?php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/AuthController.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

// Check if teacher ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$teacherId = intval($_GET['id']);

// Database connection
try {
    $db = new PDO("mysql:host=localhost;dbname=edusmart_db;charset=utf8mb4", "root", "");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Get teacher details with all related information
$stmt = $db->prepare("
    SELECT 
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.country,
        u.status,
        u.profile_picture,
        u.created_at as user_created,
        u.updated_at,
        td.institution,
        td.role as teacher_role,
        td.years_experience,
        td.subjects,
        td.created_at as details_created
    FROM users u
    LEFT JOIN teacher_details td ON u.id = td.user_id
    WHERE u.id = ? AND u.role = 'teacher'
");
$stmt->execute([$teacherId]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    header("Location: dashboard.php?error=Teacher not found");
    exit();
}

// Get teacher's resources if any
$resources = [];
try {
    $stmt = $db->prepare("
        SELECT 
            id,
            title,
            description,
            subject,
            education_level,
            type,
            view_count,
            download_count,
            created_at
        FROM resources 
        WHERE teacher_id = ?
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$teacherId]);
    $resources = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Resources table might not exist, just log the error
    error_log("Error fetching resources: " . $e->getMessage());
}

// Get activity logs for this teacher (with error handling)
$logs = [];
$activityTableExists = false;

// Check if activity_logs table exists
try {
    $result = $db->query("SHOW TABLES LIKE 'activity_logs'");
    $activityTableExists = $result->rowCount() > 0;
} catch (PDOException $e) {
    // Ignore error, table doesn't exist
}

if ($activityTableExists) {
    try {
        $stmt = $db->prepare("
            SELECT 
                action,
                description,
                created_at
            FROM activity_logs 
            WHERE user_id = ?
            ORDER BY created_at DESC
            LIMIT 20
        ");
        $stmt->execute([$teacherId]);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Log error but continue
        error_log("Error fetching activity logs: " . $e->getMessage());
    }
}

// Handle approval/rejection actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'approve') {
        try {
            $db->beginTransaction();
            
            // Update user status
            $stmt = $db->prepare("UPDATE users SET status = 'active', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$teacherId]);
            
            // Log the approval if table exists
            if ($activityTableExists) {
                try {
                    $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, created_at) VALUES (?, 'teacher_approve', ?, NOW())");
                    $stmt->execute([$_SESSION['user_id'], "Approved teacher: " . $teacher['full_name']]);
                } catch (Exception $e) {
                    // Log but don't fail the transaction
                    error_log("Failed to log activity: " . $e->getMessage());
                }
            }
            
            $db->commit();
            
            $success = "Teacher approved successfully!";
            
            // Refresh teacher data
            $teacher['status'] = 'active';
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error approving teacher: " . $e->getMessage();
        }
    }
    
    if ($action === 'reject') {
        try {
            $db->beginTransaction();
            
            // Update user status
            $stmt = $db->prepare("UPDATE users SET status = 'rejected', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$teacherId]);
            
            // Log the rejection if table exists
            if ($activityTableExists) {
                try {
                    $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, created_at) VALUES (?, 'teacher_reject', ?, NOW())");
                    $stmt->execute([$_SESSION['user_id'], "Rejected teacher: " . $teacher['full_name']]);
                } catch (Exception $e) {
                    // Log but don't fail the transaction
                    error_log("Failed to log activity: " . $e->getMessage());
                }
            }
            
            $db->commit();
            
            $success = "Teacher rejected successfully!";
            
            // Refresh teacher data
            $teacher['status'] = 'rejected';
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error rejecting teacher: " . $e->getMessage();
        }
    }
    
    if ($action === 'delete') {
        try {
            $db->beginTransaction();
            
            // Log before deletion if table exists
            if ($activityTableExists) {
                try {
                    $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, created_at) VALUES (?, 'teacher_delete', ?, NOW())");
                    $stmt->execute([$_SESSION['user_id'], "Deleted teacher: " . $teacher['full_name']]);
                } catch (Exception $e) {
                    // Log but don't fail the transaction
                    error_log("Failed to log activity: " . $e->getMessage());
                }
            }
            
            // Delete teacher (cascade will handle teacher_details)
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$teacherId]);
            
            $db->commit();
            
            // Redirect to dashboard after deletion
            header("Location: dashboard.php?success=Teacher deleted successfully");
            exit();
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error deleting teacher: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Details - Admin Dashboard</title>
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
        .teacher-details-container {
            max-width: 1400px;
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
        .details-header {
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
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.625rem 1.25rem;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.875rem;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0d9488;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(16, 185, 129, 0.2);
        }

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(245, 158, 11, 0.2);
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(239, 68, 68, 0.2);
        }

        .btn-secondary {
            background: white;
            color: var(--text);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: var(--light);
        }

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.5rem 1rem;
            border-radius: 9999px;
            font-size: 0.875rem;
            font-weight: 500;
        }

        .status-active {
            background: #d1fae5;
            color: #065f46;
        }

        .status-pending {
            background: #fed7aa;
            color: #92400e;
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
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
            padding: 0.75rem;
            border-radius: 6px;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Details Grid */
        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }

        @media (max-width: 1024px) {
            .details-grid {
                grid-template-columns: 1fr;
            }
        }

        .detail-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .card-header {
            padding: 1.25rem 1.5rem;
            background: var(--light);
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h2 {
            font-size: 1.125rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-header h2 i {
            color: var(--primary);
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Profile Section */
        .profile-section {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border);
        }

        .profile-image {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            overflow: hidden;
            background: var(--light);
            border: 3px solid white;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .profile-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-initials {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            font-size: 1.5rem;
            font-weight: 600;
        }

        .profile-info h3 {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .profile-info p {
            color: var(--text-light);
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .profile-info p i {
            width: 16px;
            color: var(--primary);
        }

        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .info-item label {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--text-light);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-item span {
            font-size: 0.875rem;
            font-weight: 500;
        }

        /* Info List */
        .info-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .info-row {
            display: flex;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--border);
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-row label {
            width: 140px;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-light);
        }

        .info-row span {
            flex: 1;
            font-size: 0.875rem;
        }

        /* Subjects Tags */
        .subjects-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .subject-tag {
            background: var(--light);
            color: var(--primary);
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
            border: 1px solid var(--border);
        }

        /* Resources List */
        .resources-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .resource-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            background: var(--light);
            border-radius: 8px;
            transition: all 0.2s;
        }

        .resource-item:hover {
            background: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }

        .resource-info h4 {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .resource-info p {
            font-size: 0.875rem;
            color: var(--text-light);
            margin-bottom: 0.5rem;
        }

        .resource-meta {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .meta-item {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            font-size: 0.75rem;
            color: var(--text-light);
        }

        .meta-item i {
            color: var(--primary);
        }

        .resource-actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-icon {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            color: var(--text);
            border: 1px solid var(--border);
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-icon:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        /* Activity Timeline */
        .activity-timeline {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .activity-item {
            display: flex;
            gap: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }

        .activity-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .activity-icon {
            color: var(--primary);
            font-size: 0.5rem;
            margin-top: 0.5rem;
        }

        .activity-content {
            flex: 1;
        }

        .activity-content p {
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }

        .activity-content small {
            font-size: 0.75rem;
            color: var(--text-light);
        }

        .badge {
            background: var(--primary);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .badge-warning {
            background: var(--warning);
            color: white;
        }

        .text-muted {
            color: var(--text-light);
        }

        .text-center {
            text-align: center;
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

    <div class="teacher-details-container">
        <!-- Breadcrumb Navigation -->
        <nav class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="fas fa-chevron-right"></i>
            <a href="manage-teachers.php">Manage Teachers</a>
            <i class="fas fa-chevron-right"></i>
            <span>Teacher Details</span>
        </nav>

        <!-- Header with Actions -->
        <div class="details-header">
            <div class="header-title">
                <h1>Teacher Details</h1>
                <p>View and manage teacher information</p>
            </div>
            
            <div class="header-actions">
                <?php if ($teacher['status'] === 'pending'): ?>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="approve">
                        <button type="submit" class="btn btn-success" onclick="return confirm('Are you sure you want to approve this teacher?')">
                            <i class="fas fa-check-circle"></i> Approve Teacher
                        </button>
                    </form>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="reject">
                        <button type="submit" class="btn btn-warning" onclick="return confirm('Are you sure you want to reject this teacher?')">
                            <i class="fas fa-times-circle"></i> Reject Application
                        </button>
                    </form>
                <?php endif; ?>
                
                <?php if ($teacher['status'] === 'active'): ?>
                    <span class="status-badge status-active">
                        <i class="fas fa-check-circle"></i> Active Teacher
                    </span>
                <?php elseif ($teacher['status'] === 'rejected'): ?>
                    <span class="status-badge status-rejected">
                        <i class="fas fa-times-circle"></i> Rejected
                    </span>
                <?php endif; ?>
                
                <form method="POST" style="display: inline;" onsubmit="return confirm('WARNING: This will permanently delete this teacher and all associated data. Are you absolutely sure?')">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-trash"></i> Delete Teacher
                    </button>
                </form>
                <a href="manage-teachers.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Teacher Details Grid -->
        <div class="details-grid">
            <!-- Personal Information Card -->
            <div class="detail-card personal-info">
                <div class="card-header">
                    <h2><i class="fas fa-user"></i> Personal Information</h2>
                </div>
                <div class="card-body">
                    <div class="profile-section">
                        <div class="profile-image">
                            <?php if (!empty($teacher['profile_picture']) && file_exists('../../' . $teacher['profile_picture'])): ?>
                                <img src="../../<?php echo htmlspecialchars($teacher['profile_picture']); ?>" alt="Profile">
                            <?php else: ?>
                                <div class="profile-initials">
                                    <?php 
                                    $nameParts = explode(' ', trim($teacher['full_name']));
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
                            <h3><?php echo htmlspecialchars($teacher['full_name']); ?></h3>
                            <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($teacher['email']); ?></p>
                            <?php if (!empty($teacher['phone'])): ?>
                                <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($teacher['phone']); ?></p>
                            <?php endif; ?>
                            <p><i class="fas fa-globe"></i> <?php echo htmlspecialchars($teacher['country'] ?? 'Not specified'); ?></p>
                        </div>
                    </div>
                    
                    <div class="info-grid">
                        <div class="info-item">
                            <label>Account Status</label>
                            <span class="status-badge status-<?php echo $teacher['status']; ?>">
                                <?php echo ucfirst($teacher['status']); ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <label>Registered On</label>
                            <span><?php echo date('F j, Y', strtotime($teacher['user_created'])); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Last Updated</label>
                            <span><?php echo date('F j, Y', strtotime($teacher['updated_at'])); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Professional Information Card -->
            <div class="detail-card professional-info">
                <div class="card-header">
                    <h2><i class="fas fa-briefcase"></i> Professional Information</h2>
                </div>
                <div class="card-body">
                    <div class="info-list">
                        <div class="info-row">
                            <label>Institution:</label>
                            <span><?php echo htmlspecialchars($teacher['institution'] ?? 'Not specified'); ?></span>
                        </div>
                        <div class="info-row">
                            <label>Role:</label>
                            <span><?php echo htmlspecialchars(ucfirst($teacher['teacher_role'] ?? 'Not specified')); ?></span>
                        </div>
                        <div class="info-row">
                            <label>Years of Experience:</label>
                            <span><?php echo htmlspecialchars($teacher['years_experience'] ?? '0'); ?> years</span>
                        </div>
                        <div class="info-row">
                            <label>Subjects:</label>
                            <div class="subjects-tags">
                                <?php 
                                if (!empty($teacher['subjects'])) {
                                    $subjects = explode(', ', $teacher['subjects']);
                                    foreach ($subjects as $subject) {
                                        echo '<span class="subject-tag">' . htmlspecialchars($subject) . '</span>';
                                    }
                                } else {
                                    echo '<span class="text-muted">No subjects specified</span>';
                                }
                                ?>
                            </div>
                        </div>
                        <div class="info-row">
                            <label>Teacher Details Added:</label>
                            <span><?php echo $teacher['details_created'] ? date('F j, Y', strtotime($teacher['details_created'])) : 'N/A'; ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Resources Card -->
            <div class="detail-card resources-info">
                <div class="card-header">
                    <h2><i class="fas fa-book"></i> Resources Created</h2>
                    <span class="badge"><?php echo count($resources); ?> total</span>
                </div>
                <div class="card-body">
                    <?php if (empty($resources)): ?>
                        <p class="text-muted text-center">No resources created yet</p>
                    <?php else: ?>
                        <div class="resources-list">
                            <?php foreach ($resources as $resource): ?>
                                <div class="resource-item">
                                    <div class="resource-info">
                                        <h4><?php echo htmlspecialchars($resource['title']); ?></h4>
                                        <p><?php echo htmlspecialchars(substr($resource['description'] ?? '', 0, 100)) . '...'; ?></p>
                                        <div class="resource-meta">
                                            <span class="meta-item">
                                                <i class="fas fa-tag"></i> <?php echo ucfirst($resource['type'] ?? 'unknown'); ?>
                                            </span>
                                            <span class="meta-item">
                                                <i class="fas fa-graduation-cap"></i> <?php echo ucfirst($resource['education_level'] ?? 'N/A'); ?>
                                            </span>
                                            <span class="meta-item">
                                                <i class="fas fa-eye"></i> <?php echo $resource['view_count'] ?? 0; ?> views
                                            </span>
                                            <span class="meta-item">
                                                <i class="fas fa-download"></i> <?php echo $resource['download_count'] ?? 0; ?> downloads
                                            </span>
                                        </div>
                                    </div>
                                    <div class="resource-actions">
                                        <a href="view-resource.php?id=<?php echo $resource['id']; ?>" class="btn-icon" title="View Resource">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Activity Logs Card -->
            <div class="detail-card activity-info">
                <div class="card-header">
                    <h2><i class="fas fa-history"></i> Recent Activity</h2>
                    <?php if (!$activityTableExists): ?>
                        <span class="badge badge-warning">Logging Disabled</span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!$activityTableExists): ?>
                        <div class="alert-info">
                            <i class="fas fa-info-circle"></i> Activity logging is not enabled.
                        </div>
                    <?php elseif (empty($logs)): ?>
                        <p class="text-muted text-center">No activity logs found</p>
                    <?php else: ?>
                        <div class="activity-timeline">
                            <?php foreach ($logs as $log): ?>
                                <div class="activity-item">
                                    <div class="activity-icon">
                                        <i class="fas fa-circle"></i>
                                    </div>
                                    <div class="activity-content">
                                        <p><?php echo htmlspecialchars($log['description'] ?? ''); ?></p>
                                        <small><?php echo date('M j, Y g:i A', strtotime($log['created_at'])); ?></small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>