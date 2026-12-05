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
    // Get last checked timestamp from session
    $lastCheck = $_SESSION['last_notification_check'] ?? date('Y-m-d H:i:s', strtotime('-1 minute'));
    
    // Check for new notifications
    $stmt = $db->prepare("
        SELECT COUNT(*) as new_count 
        FROM admin_notifications 
        WHERE created_at > ?
    ");
    $stmt->execute([$lastCheck]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Update last check time
    $_SESSION['last_notification_check'] = date('Y-m-d H:i:s');
    
    echo json_encode([
        'hasNew' => $result['new_count'] > 0,
        'newCount' => (int)$result['new_count']
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'hasNew' => false,
        'error' => $e->getMessage()
    ]);
}