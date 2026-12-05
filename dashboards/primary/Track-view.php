<?php
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$resourceId = $data['resource_id'] ?? null;
$sourceTable = $data['source_table'] ?? null;

if (!$resourceId) {
    echo json_encode(['success' => false, 'message' => 'Resource ID required']);
    exit();
}

try {
    $db = Database::getInstance()->getConnection();
    
    if ($sourceTable) {
        $updateStmt = $db->prepare("UPDATE $sourceTable SET view_count = view_count + 1 WHERE id = ?");
        $updateStmt->execute([$resourceId]);
        
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Source table required']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>