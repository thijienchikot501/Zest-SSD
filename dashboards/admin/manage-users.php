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

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['bulk_action']) && isset($_POST['user_ids'])) {
        $userIds = $_POST['user_ids'];
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        
        if ($_POST['bulk_action'] === 'activate') {
            $stmt = $db->prepare("UPDATE users SET status = 'active', updated_at = NOW() WHERE id IN ($placeholders)");
            $stmt->execute($userIds);
            $success = count($userIds) . " users activated successfully!";
        } elseif ($_POST['bulk_action'] === 'suspend') {
            $stmt = $db->prepare("UPDATE users SET status = 'suspended', updated_at = NOW() WHERE id IN ($placeholders)");
            $stmt->execute($userIds);
            $success = count($userIds) . " users suspended successfully!";
        } elseif ($_POST['bulk_action'] === 'delete') {
            $stmt = $db->prepare("DELETE FROM users WHERE id IN ($placeholders)");
            $stmt->execute($userIds);
            $success = count($userIds) . " users deleted successfully!";
        }
    }
}

// Get filter parameters
$role = $_GET['role'] ?? 'all';
$status = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

// Build query based on filters
$sql = "
    SELECT 
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.country,
        u.role,
        u.status,
        u.education_level,
        u.created_at,
        u.last_login,
        CASE 
            WHEN u.role = 'teacher' THEN (SELECT COUNT(*) FROM resources WHERE teacher_id = u.id)
            WHEN u.role = 'student' THEN (SELECT COUNT(*) FROM student_progress WHERE student_id = u.id)
            ELSE 0
        END as activity_count
    FROM users u
    WHERE 1=1
";

$params = [];

if ($role !== 'all') {
    $sql .= " AND u.role = ?";
    $params[] = $role;
}

if ($status !== 'all') {
    $sql .= " AND u.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$sql .= " ORDER BY u.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats = [
    'total' => 0,
    'students' => 0,
    'teachers' => 0,
    'admins' => 0,
    'active' => 0,
    'pending' => 0,
    'suspended' => 0
];

foreach ($users as $user) {
    $stats['total']++;
    $stats[$user['role'] . 's'] = ($stats[$user['role'] . 's'] ?? 0) + 1;
    $stats[$user['status']] = ($stats[$user['status']] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Admin Dashboard</title>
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
        .manage-container {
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
            padding: 0.625rem 1.25rem;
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

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
            font-size: 1.25rem;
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

        /* Filters */
        .filters-section {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .search-box {
            flex: 1;
            min-width: 300px;
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
        }

        .search-box input {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 2.5rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
        }

        .search-box input:focus {
            outline: none;
            border-color: var(--primary);
        }

        .filter-group {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .filter-select {
            padding: 0.75rem 2rem 0.75rem 1rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            background: white;
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.5rem center;
        }

        .filter-select:focus {
            outline: none;
            border-color: var(--primary);
        }

        /* Bulk Actions */
        .bulk-actions {
            background: white;
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            border: 1px solid var(--border);
        }

        .bulk-actions select {
            padding: 0.5rem;
            border: 1px solid var(--border);
            border-radius: 6px;
            min-width: 150px;
        }

        .bulk-actions button {
            padding: 0.5rem 1rem;
        }

        .selected-count {
            margin-left: auto;
            font-size: 0.875rem;
            color: var(--text-light);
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

        /* Users Table */
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 1rem 1.5rem;
            background: var(--light);
            font-weight: 600;
            font-size: 0.875rem;
            color: var(--text-light);
            border-bottom: 1px solid var(--border);
        }

        td {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border);
            font-size: 0.875rem;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover td {
            background: var(--light);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1rem;
        }

        .user-details {
            min-width: 150px;
        }

        .user-name {
            font-weight: 600;
            color: var(--dark);
        }

        .user-email {
            font-size: 0.75rem;
            color: var(--text-light);
        }

        .role-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .role-student {
            background: #dbeafe;
            color: #1e40af;
        }

        .role-teacher {
            background: #fed7aa;
            color: #92400e;
        }

        .role-admin {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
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

        .status-suspended {
            background: #fee2e2;
            color: #991b1b;
        }

        .education-level {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            background: var(--light);
            border-radius: 4px;
            font-size: 0.75rem;
            color: var(--text);
        }

        .activity-count {
            font-weight: 600;
            color: var(--primary);
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .action-btn {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text);
            background: white;
            border: 1px solid var(--border);
            text-decoration: none;
            transition: all 0.2s;
        }

        .action-btn:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .action-btn.activate:hover {
            background: var(--success);
            border-color: var(--success);
        }

        .action-btn.suspend:hover {
            background: var(--warning);
            border-color: var(--warning);
        }

        .action-btn.delete:hover {
            background: var(--danger);
            border-color: var(--danger);
        }

        .checkbox-col {
            width: 40px;
            text-align: center;
        }

        /* Empty State */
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

        /* Responsive */
        @media (max-width: 768px) {
            .filters-section {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-box {
                min-width: auto;
            }
            
            .filter-group {
                flex-direction: column;
            }
            
            .bulk-actions {
                flex-wrap: wrap;
            }
            
            td {
                min-width: 120px;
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

    <div class="manage-container">
        <!-- Breadcrumb -->
        <nav class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="fas fa-chevron-right"></i>
            <span>Manage Users</span>
        </nav>

        <!-- Page Header -->
        <div class="page-header">
            <div class="header-title">
                <h1>Manage Users</h1>
                <p>View and manage all user accounts</p>
            </div>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4361ee, #3a56d4);">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['total']; ?></h3>
                    <p>Total Users</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['students']; ?></h3>
                    <p>Students</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['teachers']; ?></h3>
                    <p>Teachers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                    <i class="fas fa-user-shield"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['admins']; ?></h3>
                    <p>Admins</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['active']; ?></h3>
                    <p>Active</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['pending']; ?></h3>
                    <p>Pending</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filters-section">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <form method="GET" id="filterForm">
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="Search by name, email, or phone..." 
                        value="<?php echo htmlspecialchars($search); ?>"
                    >
                    <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                </form>
            </div>
            <div class="filter-group">
                <select name="role" class="filter-select" onchange="updateFilter('role', this.value)">
                    <option value="all" <?php echo $role === 'all' ? 'selected' : ''; ?>>All Roles</option>
                    <option value="student" <?php echo $role === 'student' ? 'selected' : ''; ?>>Students</option>
                    <option value="teacher" <?php echo $role === 'teacher' ? 'selected' : ''; ?>>Teachers</option>
                    <option value="admin" <?php echo $role === 'admin' ? 'selected' : ''; ?>>Admins</option>
                </select>
                <select name="status" class="filter-select" onchange="updateFilter('status', this.value)">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Status</option>
                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="suspended" <?php echo $status === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                </select>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <!-- Bulk Actions -->
        <?php if (!empty($users)): ?>
        <form method="POST" id="bulkForm">
            <div class="bulk-actions">
                <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                <select name="bulk_action" required>
                    <option value="">Bulk Actions</option>
                    <option value="activate">Activate Selected</option>
                    <option value="suspend">Suspend Selected</option>
                    <option value="delete">Delete Selected</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm" onclick="return confirmBulkAction()">Apply</button>
                <span class="selected-count" id="selectedCount">0 selected</span>
            </div>

            <!-- Users Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th class="checkbox-col"></th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Contact</th>
                            <th>Status</th>
                            <th>Education</th>
                            <th>Activity</th>
                            <th>Joined</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td class="checkbox-col">
                                <input type="checkbox" name="user_ids[]" value="<?php echo $user['id']; ?>" class="user-checkbox" onclick="updateSelectedCount()">
                            </td>
                            <td>
                                <div class="user-info">
                                    <div class="user-avatar">
                                        <?php 
                                        $nameParts = explode(' ', trim($user['full_name']));
                                        $initials = '';
                                        foreach ($nameParts as $part) {
                                            if (!empty($part)) {
                                                $initials .= strtoupper(substr($part, 0, 1));
                                            }
                                        }
                                        echo substr($initials, 0, 2);
                                        ?>
                                    </div>
                                    <div class="user-details">
                                        <div class="user-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                        <div class="user-email"><?php echo htmlspecialchars($user['email']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="role-badge role-<?php echo $user['role']; ?>">
                                    <?php echo ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($user['phone'])): ?>
                                    <div><i class="fas fa-phone"></i> <?php echo htmlspecialchars($user['phone']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($user['country'])): ?>
                                    <div><i class="fas fa-globe"></i> <?php echo htmlspecialchars($user['country']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $user['status']; ?>">
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($user['education_level'])): ?>
                                    <span class="education-level">
                                        <?php echo htmlspecialchars($user['education_level']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="activity-count"><?php echo $user['activity_count']; ?></span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            <td>
                                <?php echo $user['last_login'] ? date('M d, H:i', strtotime($user['last_login'])) : 'Never'; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="user-details.php?id=<?php echo $user['id']; ?>" class="action-btn" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($user['status'] !== 'active'): ?>
                                        <a href="#" onclick="activateUser(<?php echo $user['id']; ?>)" class="action-btn activate" title="Activate">
                                            <i class="fas fa-check"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($user['status'] !== 'suspended' && $user['role'] !== 'admin'): ?>
                                        <a href="#" onclick="suspendUser(<?php echo $user['id']; ?>)" class="action-btn suspend" title="Suspend">
                                            <i class="fas fa-pause"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($user['role'] !== 'admin'): ?>
                                        <a href="#" onclick="deleteUser(<?php echo $user['id']; ?>)" class="action-btn delete" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users"></i>
                <h3>No Users Found</h3>
                <p>There are no users matching your criteria.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Update filter
        function updateFilter(type, value) {
            const url = new URL(window.location.href);
            url.searchParams.set(type, value);
            window.location.href = url.toString();
        }

        // Select/Deselect all checkboxes
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.getElementsByClassName('user-checkbox');
            
            for (let checkbox of checkboxes) {
                checkbox.checked = selectAll.checked;
            }
            
            updateSelectedCount();
        }

        // Update selected count display
        function updateSelectedCount() {
            const checkboxes = document.getElementsByClassName('user-checkbox');
            let count = 0;
            
            for (let checkbox of checkboxes) {
                if (checkbox.checked) count++;
            }
            
            document.getElementById('selectedCount').textContent = count + ' selected';
            document.getElementById('selectAll').checked = count === checkboxes.length && checkboxes.length > 0;
        }

        // Confirm bulk action
        function confirmBulkAction() {
            const action = document.querySelector('select[name="bulk_action"]').value;
            const selected = document.querySelectorAll('.user-checkbox:checked').length;
            
            if (selected === 0) {
                alert('Please select at least one user.');
                return false;
            }
            
            if (!action) {
                alert('Please select an action.');
                return false;
            }
            
            let message = '';
            switch(action) {
                case 'activate':
                    message = `Are you sure you want to activate ${selected} user(s)?`;
                    break;
                case 'suspend':
                    message = `Are you sure you want to suspend ${selected} user(s)?`;
                    break;
                case 'delete':
                    message = `WARNING: This will permanently delete ${selected} user(s) and all associated data. Are you absolutely sure?`;
                    break;
            }
            
            return confirm(message);
        }

        // Individual user actions
        function activateUser(id) {
            if (confirm('Are you sure you want to activate this user?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bulk_action" value="activate">
                    <input type="hidden" name="user_ids[]" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function suspendUser(id) {
            if (confirm('Are you sure you want to suspend this user?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bulk_action" value="suspend">
                    <input type="hidden" name="user_ids[]" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function deleteUser(id) {
            if (confirm('WARNING: This will permanently delete this user and all associated data. Are you absolutely sure?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bulk_action" value="delete">
                    <input type="hidden" name="user_ids[]" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>
</html>