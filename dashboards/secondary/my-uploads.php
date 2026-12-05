<?php
// Save as: /dashboards/secondary/my-uploads.php
session_start();
require_once __DIR__ . '/../../config/config.php';

// Auth check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: /login.php');
    exit();
}

$db = getDBConnection();
$userId = $_SESSION['user_id'];

// Get all user uploads
$uploads = [];
try {
    $stmt = $db->prepare("
        SELECT * FROM student_uploads 
        WHERE student_id = ? 
        ORDER BY created_at DESC
    ");
    $stmt->execute([$userId]);
    $uploads = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching uploads: " . $e->getMessage());
}

function formatFileSize($bytes) {
    if ($bytes === 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

function getStatusBadge($status) {
    $badges = [
        'pending' => '<span style="background: #fff3cd; color: #856404; padding: 4px 12px; border-radius: 20px;"><i class="fas fa-clock"></i> Pending</span>',
        'approved' => '<span style="background: #d4edda; color: #155724; padding: 4px 12px; border-radius: 20px;"><i class="fas fa-check-circle"></i> Approved</span>',
        'rejected' => '<span style="background: #f8d7da; color: #721c24; padding: 4px 12px; border-radius: 20px;"><i class="fas fa-times-circle"></i> Rejected</span>',
        'published' => '<span style="background: #d1ecf1; color: #0c5460; padding: 4px 12px; border-radius: 20px;"><i class="fas fa-globe"></i> Published</span>'
    ];
    return $badges[$status] ?? '<span>' . ucfirst($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Uploads - Student Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, sans-serif; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #0F47AF, #078930); color: white; padding: 20px; border-radius: 12px; margin-bottom: 20px; }
        .upload-card { background: white; border-radius: 12px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .upload-title { font-size: 1.2rem; font-weight: 600; margin-bottom: 10px; }
        .upload-meta { display: flex; gap: 20px; flex-wrap: wrap; margin: 15px 0; color: #666; font-size: 0.9rem; }
        .upload-meta span { display: flex; align-items: center; gap: 5px; }
        .admin-note { margin-top: 10px; padding: 10px; background: #f8f9fa; border-radius: 8px; border-left: 3px solid #0F47AF; }
        .file-link { display: inline-block; margin-top: 10px; padding: 8px 16px; background: #e2e8f0; color: #0F47AF; text-decoration: none; border-radius: 6px; }
        .empty-state { text-align: center; padding: 60px; background: white; border-radius: 12px; color: #666; }
        .btn-upload { display: inline-block; margin-top: 20px; padding: 12px 24px; background: linear-gradient(135deg, #0F47AF, #078930); color: white; text-decoration: none; border-radius: 40px; font-weight: 600; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-upload"></i> My Uploads</h1>
            <p>Track the status of your submitted resources</p>
        </div>

        <?php if (empty($uploads)): ?>
            <div class="empty-state">
                <i class="fas fa-cloud-upload-alt" style="font-size: 4rem; color: #0F47AF;"></i>
                <h3>No uploads yet</h3>
                <p>You haven't uploaded any resources yet.</p>
                <a href="upload.php" class="btn-upload"><i class="fas fa-plus"></i> Upload Your First Resource</a>
            </div>
        <?php else: ?>
            <?php foreach ($uploads as $upload): ?>
            <div class="upload-card">
                <div class="upload-title">
                    <i class="fas fa-file-alt"></i> <?php echo htmlspecialchars($upload['title']); ?>
                    <div style="float: right;"><?php echo getStatusBadge($upload['status']); ?></div>
                </div>
                <div class="upload-meta">
                    <span><i class="fas fa-book"></i> <?php echo htmlspecialchars($upload['subject']); ?></span>
                    <span><i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($upload['form']); ?></span>
                    <span><i class="fas fa-tag"></i> <?php echo ucfirst($upload['type']); ?></span>
                    <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($upload['file_size']); ?></span>
                    <span><i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($upload['created_at'])); ?></span>
                </div>
                <?php if (!empty($upload['description'])): ?>
                <div style="margin: 10px 0; color: #666;">
                    <?php echo nl2br(htmlspecialchars($upload['description'])); ?>
                </div>
                <?php endif; ?>
                
                <?php if ($upload['status'] === 'approved' || $upload['status'] === 'published'): ?>
                    <a href="/<?php echo $upload['file_path']; ?>" target="_blank" class="file-link">
                        <i class="fas fa-eye"></i> View File
                    </a>
                <?php endif; ?>
                
                <?php if (!empty($upload['admin_notes'])): ?>
                <div class="admin-note">
                    <i class="fas fa-comment"></i> <strong>Admin Feedback:</strong><br>
                    <?php echo nl2br(htmlspecialchars($upload['admin_notes'])); ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            
            <div style="text-align: center; margin-top: 20px;">
                <a href="upload.php" class="btn-upload"><i class="fas fa-plus"></i> Upload Another Resource</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>