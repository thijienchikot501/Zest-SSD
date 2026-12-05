<?php
// Save as: /admin/review-uploads.php
session_start();
require_once __DIR__ . '/../config/config.php';

// Admin check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: /login.php');
    exit();
}

$db = getDBConnection();
$error = '';
$success = '';

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadId = $_POST['upload_id'] ?? 0;
    $action = $_POST['action'] ?? '';
    $adminNotes = trim($_POST['admin_notes'] ?? '');
    
    if ($action === 'approve') {
        $stmt = $db->prepare("
            UPDATE student_uploads 
            SET status = 'approved', admin_notes = ?, reviewed_by = ?, reviewed_at = NOW() 
            WHERE id = ?
        ");
        if ($stmt->execute([$adminNotes, $_SESSION['user_id'], $uploadId])) {
            // Get upload details to publish to main resources
            $uploadStmt = $db->prepare("SELECT * FROM student_uploads WHERE id = ?");
            $uploadStmt->execute([$uploadId]);
            $upload = $uploadStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($upload) {
                // Add to secondary_resources
                $insertStmt = $db->prepare("
                    INSERT INTO secondary_resources 
                    (teacher_id, title, description, subject, form, type, file_path, file_size, year, is_textbook, status, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'published', NOW())
                ");
                $insertStmt->execute([
                    $upload['student_id'], $upload['title'], $upload['description'],
                    $upload['subject'], $upload['form'], $upload['type'],
                    $upload['file_path'], $upload['file_size'], date('Y')
                ]);
                
                // Update the upload status to published
                $updateStmt = $db->prepare("UPDATE student_uploads SET status = 'published' WHERE id = ?");
                $updateStmt->execute([$uploadId]);
                
                // Create notification for student
                $notifyStmt = $db->prepare("
                    INSERT INTO upload_notifications (user_id, upload_id, message, type) 
                    VALUES (?, ?, ?, 'approved')
                ");
                $notifyStmt->execute([$upload['student_id'], $uploadId, "Your upload '{$upload['title']}' has been approved and published!"]);
                
                $success = "Upload approved and published successfully!";
            }
        } else {
            $error = "Failed to approve upload";
        }
    } elseif ($action === 'reject') {
        $stmt = $db->prepare("
            UPDATE student_uploads 
            SET status = 'rejected', admin_notes = ?, reviewed_by = ?, reviewed_at = NOW() 
            WHERE id = ?
        ");
        if ($stmt->execute([$adminNotes, $_SESSION['user_id'], $uploadId])) {
            // Create notification for student
            $uploadStmt = $db->prepare("SELECT student_id, title FROM student_uploads WHERE id = ?");
            $uploadStmt->execute([$uploadId]);
            $upload = $uploadStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($upload) {
                $notifyStmt = $db->prepare("
                    INSERT INTO upload_notifications (user_id, upload_id, message, type) 
                    VALUES (?, ?, ?, 'rejected')
                ");
                $notifyStmt->execute([$upload['student_id'], $uploadId, "Your upload '{$upload['title']}' was rejected. Reason: $adminNotes"]);
            }
            
            $success = "Upload rejected";
        } else {
            $error = "Failed to reject upload";
        }
    }
}

// Get pending uploads
$pendingUploads = [];
try {
    $stmt = $db->prepare("
        SELECT u.*, s.full_name as student_name, s.email as student_email
        FROM student_uploads u
        LEFT JOIN users s ON u.student_id = s.id
        WHERE u.status = 'pending'
        ORDER BY u.created_at ASC
    ");
    $stmt->execute();
    $pendingUploads = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching pending uploads: " . $e->getMessage());
}

function formatFileSize($bytes) {
    if ($bytes === 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Student Uploads - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 1400px; margin: 0 auto; }
        .header { background: linear-gradient(135deg, #0F47AF, #078930); color: white; padding: 20px; border-radius: 12px; margin-bottom: 20px; }
        .upload-card { background: white; border-radius: 12px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .upload-title { font-size: 1.2rem; font-weight: 600; margin-bottom: 10px; }
        .upload-meta { display: flex; gap: 20px; flex-wrap: wrap; margin: 15px 0; color: #666; font-size: 0.9rem; }
        .upload-meta span { display: flex; align-items: center; gap: 5px; }
        .preview-link { display: inline-block; margin: 10px 0; padding: 8px 16px; background: #e2e8f0; color: #0F47AF; text-decoration: none; border-radius: 6px; }
        .action-buttons { display: flex; gap: 10px; margin-top: 15px; }
        button { padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; }
        .approve-btn { background: #10b981; color: white; }
        .reject-btn { background: #ef4444; color: white; }
        .admin-note { margin-top: 10px; }
        .admin-note textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 6px; margin-top: 5px; }
        .alert { padding: 12px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border-left: 4px solid #10b981; }
        .alert-danger { background: #f8d7da; color: #721c24; border-left: 4px solid #ef4444; }
        .empty-state { text-align: center; padding: 60px; background: white; border-radius: 12px; color: #666; }
        hr { margin: 20px 0; border: none; border-top: 2px solid #e2e8f0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-clipboard-list"></i> Review Student Uploads</h1>
            <p>Review and approve student-submitted educational resources</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <?php if (empty($pendingUploads)): ?>
            <div class="empty-state">
                <i class="fas fa-check-circle" style="font-size: 4rem; color: #10b981;"></i>
                <h3>No pending uploads</h3>
                <p>All student uploads have been reviewed.</p>
            </div>
        <?php else: ?>
            <div class="stats" style="margin-bottom: 20px;">
                <strong><?php echo count($pendingUploads); ?> uploads pending review</strong>
            </div>
            
            <?php foreach ($pendingUploads as $upload): ?>
            <div class="upload-card">
                <div class="upload-title">
                    <i class="fas fa-file-alt"></i> <?php echo htmlspecialchars($upload['title']); ?>
                </div>
                <div class="upload-meta">
                    <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($upload['student_name']); ?></span>
                    <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($upload['student_email']); ?></span>
                    <span><i class="fas fa-book"></i> <?php echo htmlspecialchars($upload['subject']); ?></span>
                    <span><i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($upload['form']); ?></span>
                    <span><i class="fas fa-tag"></i> <?php echo ucfirst($upload['type']); ?></span>
                    <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($upload['file_size']); ?></span>
                    <span><i class="far fa-calendar"></i> <?php echo date('M d, Y H:i', strtotime($upload['created_at'])); ?></span>
                </div>
                <?php if (!empty($upload['description'])): ?>
                <div style="margin: 10px 0; color: #666;">
                    <strong>Description:</strong><br>
                    <?php echo nl2br(htmlspecialchars($upload['description'])); ?>
                </div>
                <?php endif; ?>
                
                <a href="/<?php echo $upload['file_path']; ?>" target="_blank" class="preview-link">
                    <i class="fas fa-eye"></i> Preview File
                </a>
                
                <form method="POST" style="margin-top: 15px;">
                    <input type="hidden" name="upload_id" value="<?php echo $upload['id']; ?>">
                    <div class="admin-note">
                        <label><i class="fas fa-comment"></i> Admin Notes (optional):</label>
                        <textarea name="admin_notes" rows="2" placeholder="Add feedback for the student..."></textarea>
                    </div>
                    <div class="action-buttons">
                        <button type="submit" name="action" value="approve" class="approve-btn" onclick="return confirm('Approve this upload? It will be published to the dashboard.');">
                            <i class="fas fa-check"></i> Approve & Publish
                        </button>
                        <button type="submit" name="action" value="reject" class="reject-btn" onclick="return confirm('Reject this upload? The student will be notified.');">
                            <i class="fas fa-times"></i> Reject
                        </button>
                    </div>
                </form>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <hr>
        <div style="text-align: center; margin-top: 20px;">
            <a href="/admin/dashboard.php" style="color: #0F47AF; text-decoration: none;">
                <i class="fas fa-arrow-left"></i> Back to Admin Dashboard
            </a>
        </div>
    </div>
</body>
</html>