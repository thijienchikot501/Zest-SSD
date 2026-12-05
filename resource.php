<?php
// Save as: C:\xampp\htdocs\School\resource.php
// This handles direct access to resources and redirects to login if not authenticated

session_start();

require_once 'config/config.php';
require_once 'config/database.php';

$db = Database::getInstance()->getConnection();

$resourceId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$level = isset($_GET['level']) ? $_GET['level'] : '';

// Validate input
if (!$resourceId || !in_array($level, ['primary8', 'secondary'])) {
    header('Location: index.php');
    exit();
}

$table = $level === 'primary8' ? 'primary8_resources' : 'secondary_resources';

// Fetch resource details
$stmt = $db->prepare("
    SELECT r.*, u.full_name as teacher_name 
    FROM $table r
    LEFT JOIN users u ON r.teacher_id = u.id
    WHERE r.id = ?
");
$stmt->execute([$resourceId]);
$resource = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$resource) {
    header('Location: index.php');
    exit();
}

// If user is not logged in, store the resource and redirect to login
if (!isset($_SESSION['user_id'])) {
    $_SESSION['requested_resource'] = [
        'id' => $resourceId,
        'level' => $level,
        'title' => $resource['title']
    ];
    $_SESSION['login_redirect'] = 'resource.php?id=' . $resourceId . '&level=' . $level;
    header('Location: login.php');
    exit();
}

// User is logged in, serve the resource
$filePath = $_SERVER['DOCUMENT_ROOT'] . '/School' . $resource['file_path'];

if (!file_exists($filePath)) {
    die('Resource file not found.');
}

// Increment view count
$updateStmt = $db->prepare("UPDATE $table SET view_count = view_count + 1 WHERE id = ?");
$updateStmt->execute([$resourceId]);

// Determine content type
$extension = strtolower(pathinfo($resource['file_path'], PATHINFO_EXTENSION));
$contentTypes = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt' => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'mp4' => 'video/mp4',
    'avi' => 'video/x-msvideo',
    'mov' => 'video/quicktime',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif'
];

$contentType = $contentTypes[$extension] ?? 'application/octet-stream';

// Serve the file
header('Content-Type: ' . $contentType);
header('Content-Disposition: inline; filename="' . basename($resource['title'] . '.' . $extension) . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

readfile($filePath);
exit();