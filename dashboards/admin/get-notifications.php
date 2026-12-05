<?php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

header('Content-Type: application/json');

$db = getDBConnection();

try {
    // Get all notifications with read status
    $stmt = $db->prepare("
        SELECT * FROM admin_notifications 
        ORDER BY created_at DESC 
        LIMIT 50
    ");
    $stmt->execute();
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unread count
    $countStmt = $db->prepare("SELECT COUNT(*) FROM admin_notifications WHERE is_read = 0");
    $countStmt->execute();
    $unreadCount = $countStmt->fetchColumn();
    
    // Get last check time from session
    $lastCheck = $_SESSION['last_notification_check'] ?? date('Y-m-d H:i:s', strtotime('-1 minute'));
    
    // Check for new notifications
    $newStmt = $db->prepare("SELECT COUNT(*) FROM admin_notifications WHERE created_at > ?");
    $newStmt->execute([$lastCheck]);
    $newCount = $newStmt->fetchColumn();
    
    // Update last check time
    $_SESSION['last_notification_check'] = date('Y-m-d H:i:s');
    
    echo json_encode([
        'success' => true,
        'notifications' => $notifications,
        'unreadCount' => (int)$unreadCount,
        'newCount' => (int)$newCount
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}