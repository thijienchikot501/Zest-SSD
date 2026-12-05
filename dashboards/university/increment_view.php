<?php
// increment_view.php
require_once __DIR__ . '/../../config/config.php';

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resourceId = isset($_POST['resource_id']) ? (int)$_POST['resource_id'] : 0;
    $type = isset($_POST['type']) ? $_POST['type'] : 'view';
    
    if ($resourceId > 0) {
        try {
            $pdo = getDBConnection();
            
            if ($type === 'view') {
                $stmt = $pdo->prepare("UPDATE student_uploads SET view_count = view_count + 1 WHERE id = ?");
            } else if ($type === 'download') {
                $stmt = $pdo->prepare("UPDATE student_uploads SET download_count = download_count + 1 WHERE id = ?");
            }
            
            if (isset($stmt)) {
                $stmt->execute([$resourceId]);
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid type']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid resource ID']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
?>