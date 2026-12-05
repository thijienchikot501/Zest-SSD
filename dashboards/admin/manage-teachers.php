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
    if (isset($_POST['bulk_action']) && isset($_POST['teacher_ids'])) {
        $teacherIds = $_POST['teacher_ids'];
        $placeholders = implode(',', array_fill(0, count($teacherIds), '?'));
        
        if ($_POST['bulk_action'] === 'approve') {
            $stmt = $db->prepare("UPDATE users SET status = 'active', updated_at = NOW() WHERE id IN ($placeholders) AND role = 'teacher'");
            $stmt->execute($teacherIds);
            $success = count($teacherIds) . " teachers approved successfully!";
        } elseif ($_POST['bulk_action'] === 'reject') {
            $stmt = $db->prepare("UPDATE users SET status = 'rejected', updated_at = NOW() WHERE id IN ($placeholders) AND role = 'teacher'");
            $stmt->execute($teacherIds);
            $success = count($teacherIds) . " teachers rejected successfully!";
        } elseif ($_POST['bulk_action'] === 'delete') {
            // First delete from teacher_details (foreign key will handle cascade)
            $stmt = $db->prepare("DELETE FROM users WHERE id IN ($placeholders) AND role = 'teacher'");
            $stmt->execute($teacherIds);
            $success = count($teacherIds) . " teachers deleted successfully!";
        }
    }
}

// Get filter parameters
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
        u.status,
        u.created_at,
        td.institution,
        td.role as teacher_role,
        td.subjects,
        td.years_experience,
        (SELECT COUNT(*) FROM resources WHERE teacher_id = u.id) as resource_count
    FROM users u
    LEFT JOIN teacher_details td ON u.id = td.user_id
    WHERE u.role = 'teacher'
";

$params = [];

if ($status !== 'all') {
    $sql .= " AND u.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR td.institution LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$sql .= " ORDER BY u.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats = [
    'total' => count($teachers),
    'pending' => 0,
    'active' => 0,
    'rejected' => 0
];

foreach ($teachers as $teacher) {
    $stats[$teacher['status']] = ($stats[$teacher['status']] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Teachers - Admin Dashboard</title>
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

        .status-filters {
            display: flex;
            gap: 0.5rem;
        }

        .status-filter {
            padding: 0.5rem 1rem;
            border-radius: 9999px;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            background: var(--light);
            color: var(--text-light);
            border: 1px solid var(--border);
            text-decoration: none;
        }

        .status-filter.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .status-filter.pending {
            color: var(--warning);
        }

        .status-filter.active.pending {
            background: var(--warning);
            color: white;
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

        /* Teachers Table */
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

        .teacher-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .teacher-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1rem;
        }

        .teacher-name {
            font-weight: 600;
            color: var(--dark);
        }

        .teacher-email {
            font-size: 0.75rem;
            color: var(--text-light);
        }

        .institution-badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            background: var(--light);
            border-radius: 6px;
            font-size: 0.75rem;
            color: var(--text);
        }

        .subjects-preview {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--text-light);
            font-size: 0.75rem;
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

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .resource-count {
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

        .action-btn.approve:hover {
            background: var(--success);
            border-color: var(--success);
        }

        .action-btn.reject:hover {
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
            
            .status-filters {
                flex-wrap: wrap;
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
            <span>Manage Teachers</span>
        </nav>

        <!-- Page Header -->
        <div class="page-header">
            <div class="header-title">
                <h1>Manage Teachers</h1>
                <p>View and manage all teacher accounts</p>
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
                    <p>Total Teachers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['pending']; ?></h3>
                    <p>Pending Approval</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['active']; ?></h3>
                    <p>Active Teachers</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['rejected']; ?></h3>
                    <p>Rejected</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filters-section">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <form method="GET" id="searchForm">
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="Search by name, email, or institution..." 
                        value="<?php echo htmlspecialchars($search); ?>"
                        onchange="this.form.submit()"
                    >
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                </form>
            </div>
            <div class="status-filters">
                <a href="?status=all<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" 
                   class="status-filter <?php echo $status === 'all' ? 'active' : ''; ?>">All</a>
                <a href="?status=pending<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" 
                   class="status-filter pending <?php echo $status === 'pending' ? 'active' : ''; ?>">Pending</a>
                <a href="?status=active<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" 
                   class="status-filter <?php echo $status === 'active' ? 'active' : ''; ?>">Active</a>
                <a href="?status=rejected<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" 
                   class="status-filter <?php echo $status === 'rejected' ? 'active' : ''; ?>">Rejected</a>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <!-- Bulk Actions -->
        <?php if (!empty($teachers)): ?>
        <form method="POST" id="bulkForm">
            <div class="bulk-actions">
                <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                <select name="bulk_action" required>
                    <option value="">Bulk Actions</option>
                    <option value="approve">Approve Selected</option>
                    <option value="reject">Reject Selected</option>
                    <option value="delete">Delete Selected</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm" onclick="return confirmBulkAction()">Apply</button>
                <span class="selected-count" id="selectedCount">0 selected</span>
            </div>

            <!-- Teachers Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th class="checkbox-col"></th>
                            <th>Teacher</th>
                            <th>Institution</th>
                            <th>Role</th>
                            <th>Subjects</th>
                            <th>Status</th>
                            <th>Resources</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teachers as $teacher): ?>
                        <tr>
                            <td class="checkbox-col">
                                <input type="checkbox" name="teacher_ids[]" value="<?php echo $teacher['id']; ?>" class="teacher-checkbox" onclick="updateSelectedCount()">
                            </td>
                            <td>
                                <div class="teacher-info">
                                    <div class="teacher-avatar">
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
                                    <div>
                                        <div class="teacher-name"><?php echo htmlspecialchars($teacher['full_name']); ?></div>
                                        <div class="teacher-email"><?php echo htmlspecialchars($teacher['email']); ?></div>
                                        <?php if (!empty($teacher['phone'])): ?>
                                            <div class="teacher-email"><?php echo htmlspecialchars($teacher['phone']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="institution-badge">
                                    <i class="fas fa-university"></i>
                                    <?php echo htmlspecialchars($teacher['institution'] ?? 'N/A'); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars(ucfirst($teacher['teacher_role'] ?? 'N/A')); ?></td>
                            <td>
                                <div class="subjects-preview" title="<?php echo htmlspecialchars($teacher['subjects'] ?? ''); ?>">
                                    <?php echo htmlspecialchars(substr($teacher['subjects'] ?? 'No subjects', 0, 30)) . (strlen($teacher['subjects'] ?? '') > 30 ? '...' : ''); ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $teacher['status']; ?>">
                                    <?php echo ucfirst($teacher['status']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="resource-count"><?php echo $teacher['resource_count']; ?></span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($teacher['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="teacher-details.php?id=<?php echo $teacher['id']; ?>" class="action-btn" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($teacher['status'] === 'pending'): ?>
                                        <a href="#" onclick="approveTeacher(<?php echo $teacher['id']; ?>)" class="action-btn approve" title="Approve">
                                            <i class="fas fa-check"></i>
                                        </a>
                                        <a href="#" onclick="rejectTeacher(<?php echo $teacher['id']; ?>)" class="action-btn reject" title="Reject">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    <?php endif; ?>
                                    <a href="#" onclick="deleteTeacher(<?php echo $teacher['id']; ?>)" class="action-btn delete" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </a>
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
                <i class="fas fa-chalkboard-teacher"></i>
                <h3>No Teachers Found</h3>
                <p>There are no teachers matching your criteria.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Select/Deselect all checkboxes
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.getElementsByClassName('teacher-checkbox');
            
            for (let checkbox of checkboxes) {
                checkbox.checked = selectAll.checked;
            }
            
            updateSelectedCount();
        }

        // Update selected count display
        function updateSelectedCount() {
            const checkboxes = document.getElementsByClassName('teacher-checkbox');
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
            const selected = document.querySelectorAll('.teacher-checkbox:checked').length;
            
            if (selected === 0) {
                alert('Please select at least one teacher.');
                return false;
            }
            
            if (!action) {
                alert('Please select an action.');
                return false;
            }
            
            let message = '';
            switch(action) {
                case 'approve':
                    message = `Are you sure you want to approve ${selected} teacher(s)?`;
                    break;
                case 'reject':
                    message = `Are you sure you want to reject ${selected} teacher(s)?`;
                    break;
                case 'delete':
                    message = `WARNING: This will permanently delete ${selected} teacher(s) and all associated data. Are you absolutely sure?`;
                    break;
            }
            
            return confirm(message);
        }

        // Individual teacher actions
        function approveTeacher(id) {
            if (confirm('Are you sure you want to approve this teacher?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bulk_action" value="approve">
                    <input type="hidden" name="teacher_ids[]" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function rejectTeacher(id) {
            if (confirm('Are you sure you want to reject this teacher?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bulk_action" value="reject">
                    <input type="hidden" name="teacher_ids[]" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function deleteTeacher(id) {
            if (confirm('WARNING: This will permanently delete this teacher and all associated data. Are you absolutely sure?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bulk_action" value="delete">
                    <input type="hidden" name="teacher_ids[]" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>
</html>