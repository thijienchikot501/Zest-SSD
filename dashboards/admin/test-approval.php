<?php
// Save as: C:\xampp\htdocs\School\dashboards\Admin\test-approval.php
session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../controllers/AuthController.php');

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

// Get pending teachers
$stmt = $db->query("
    SELECT u.id, u.full_name, u.email, u.status, u.created_at,
           td.institution, td.role as teacher_role, td.subjects
    FROM users u
    LEFT JOIN teacher_details td ON u.id = td.user_id
    WHERE u.role = 'teacher'
    ORDER BY FIELD(u.status, 'pending', 'active', 'rejected'), u.created_at DESC
");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Teacher Approval</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background: #f0f2f5;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .header {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        table {
            width: 100%;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            border-collapse: collapse;
        }
        th {
            background: #4361ee;
            color: white;
            padding: 12px;
            text-align: left;
        }
        td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        tr:hover {
            background: #f8fafc;
        }
        .status-pending {
            background: #fef3c7;
            color: #92400e;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-active {
            background: #d1fae5;
            color: #065f46;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            margin: 0 2px;
        }
        .btn-approve {
            background: #10b981;
            color: white;
        }
        .btn-approve:hover {
            background: #059669;
        }
        .btn-reject {
            background: #ef4444;
            color: white;
        }
        .btn-reject:hover {
            background: #dc2626;
        }
        .btn-view {
            background: #3b82f6;
            color: white;
        }
        .btn-view:hover {
            background: #2563eb;
        }
        .message {
            padding: 10px;
            border-radius: 4px;
            margin-bottom: 20px;
            display: none;
        }
        .message.success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
            display: block;
        }
        .message.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
            display: block;
        }
        .nav-links {
            margin-bottom: 20px;
        }
        .nav-links a {
            color: #4361ee;
            text-decoration: none;
            margin-right: 15px;
        }
        .nav-links a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🧪 Test Teacher Approval Page</h1>
            <div class="nav-links">
                <a href="dashboard.php">← Back to Dashboard</a>
                <a href="profile.php">My Profile</a>
            </div>
        </div>

        <div id="message" class="message"></div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Institution</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Registered</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($teachers as $teacher): ?>
                <tr id="teacher-<?php echo $teacher['id']; ?>">
                    <td><?php echo $teacher['id']; ?></td>
                    <td><?php echo htmlspecialchars($teacher['full_name']); ?></td>
                    <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                    <td><?php echo htmlspecialchars($teacher['institution'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($teacher['teacher_role'] ?? 'N/A'); ?></td>
                    <td>
                        <span class="status-<?php echo $teacher['status']; ?>">
                            <?php echo ucfirst($teacher['status']); ?>
                        </span>
                    </td>
                    <td><?php echo date('M d, Y', strtotime($teacher['created_at'])); ?></td>
                    <td>
                        <?php if ($teacher['status'] === 'pending'): ?>
                            <button class="btn btn-approve" onclick="handleTeacher(<?php echo $teacher['id']; ?>, 'approve')">
                                <i class="fas fa-check"></i> Approve
                            </button>
                            <button class="btn btn-reject" onclick="handleTeacher(<?php echo $teacher['id']; ?>, 'reject')">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        <?php endif; ?>
                        <button class="btn btn-view" onclick="viewTeacher(<?php echo $teacher['id']; ?>)">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <script>
        function handleTeacher(teacherId, action) {
            if (!confirm('Are you sure you want to ' + action + ' this teacher?')) {
                return;
            }

            const messageDiv = document.getElementById('message');
            messageDiv.className = 'message';
            messageDiv.innerHTML = 'Processing...';

            fetch('approve-teacher.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    teacher_id: teacherId,
                    action: action
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    messageDiv.className = 'message success';
                    messageDiv.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
                    
                    // Update the row
                    const row = document.getElementById('teacher-' + teacherId);
                    if (row) {
                        const statusCell = row.querySelector('td:nth-child(6)');
                        if (statusCell) {
                            const newStatus = action === 'approve' ? 'active' : 'rejected';
                            statusCell.innerHTML = `<span class="status-${newStatus}">${newStatus.charAt(0).toUpperCase() + newStatus.slice(1)}</span>`;
                        }
                        
                        // Remove action buttons
                        const actionCell = row.querySelector('td:last-child');
                        if (actionCell) {
                            const viewButton = actionCell.querySelector('.btn-view');
                            actionCell.innerHTML = '';
                            actionCell.appendChild(viewButton);
                        }
                    }
                } else {
                    messageDiv.className = 'message error';
                    messageDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + data.message;
                }
                
                // Auto hide message after 3 seconds
                setTimeout(() => {
                    messageDiv.className = 'message';
                }, 3000);
            })
            .catch(error => {
                console.error('Error:', error);
                messageDiv.className = 'message error';
                messageDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Network error occurred';
                
                setTimeout(() => {
                    messageDiv.className = 'message';
                }, 3000);
            });
        }

        function viewTeacher(teacherId) {
            window.location.href = 'teacher-details.php?id=' + teacherId;
        }
    </script>
</body>
</html>