<?php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

header('Content-Type: application/json');

$db = getDBConnection();
$notificationId = $_POST['notification_id'] ?? 0;
$markAll = isset($_POST['mark_all']) && $_POST['mark_all'] === 'true';

try {
    if ($markAll) {
        $stmt = $db->prepare("UPDATE admin_notifications SET is_read = 1 WHERE is_read = 0");
        $stmt->execute();
    } else {
        $stmt = $db->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notificationId]);
    }
    
    echo json_encode(['success' => true]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}