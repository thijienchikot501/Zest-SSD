<?php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

header('Content-Type: application/json');

$db = getDBConnection();
$adminId = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);

$teacherId = $input['teacher_id'] ?? 0;
$action = $input['action'] ?? '';
$reason = $input['reason'] ?? '';

if ($action === 'approve') {
    try {
        // Update user status
        $stmt = $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = 'teacher'");
        $stmt->execute([$teacherId]);
        
        // Create notification for the teacher
        try {
            $notifyStmt = $db->prepare("
                INSERT INTO upload_notifications (user_id, message, type, created_at) 
                VALUES (?, ?, 'approved', NOW())
            ");
            $notifyStmt->execute([
                $teacherId,
                'Your teacher account has been approved! You can now log in and upload resources.'
            ]);
        } catch (Exception $e) {
            error_log("Notification error: " . $e->getMessage());
        }
        
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    
} elseif ($action === 'reject') {
    try {
        // Update user status
        $stmt = $db->prepare("UPDATE users SET status = 'rejected' WHERE id = ? AND role = 'teacher'");
        $stmt->execute([$teacherId]);
        
        // Create notification for the teacher
        $message = "Your teacher account was rejected.";
        if (!empty($reason)) {
            $message .= " Reason: $reason";
        }
        
        try {
            $notifyStmt = $db->prepare("
                INSERT INTO upload_notifications (user_id, message, type, created_at) 
                VALUES (?, ?, 'rejected', NOW())
            ");
            $notifyStmt->execute([$teacherId, $message]);
        } catch (Exception $e) {
            error_log("Notification error: " . $e->getMessage());
        }
        
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}