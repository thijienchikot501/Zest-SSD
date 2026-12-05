<?php
// Save as: C:\xampp\htdocs\School\admin\generate_all_previews.php
// Run this once to generate previews for all existing resources

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../api/generate_preview.php';

echo "Starting preview generation...\n";

$db = Database::getInstance()->getConnection();

// Process primary8_resources
echo "Processing Primary 8 resources...\n";
$stmt = $db->query("SELECT id, file_path FROM primary8_resources WHERE preview_path IS NULL OR preview_path = ''");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Generating preview for resource ID: {$row['id']}... ";
    $previewPath = generateDocumentPreview($row['file_path'], $row['id'], 'primary8');
    if ($previewPath) {
        $update = $db->prepare("UPDATE primary8_resources SET preview_path = ? WHERE id = ?");
        $update->execute([$previewPath, $row['id']]);
        echo "OK\n";
    } else {
        echo "FAILED\n";
    }
}

// Process secondary_resources
echo "Processing Secondary resources...\n";
$stmt = $db->query("SELECT id, file_path FROM secondary_resources WHERE preview_path IS NULL OR preview_path = ''");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Generating preview for resource ID: {$row['id']}... ";
    $previewPath = generateDocumentPreview($row['file_path'], $row['id'], 'secondary');
    if ($previewPath) {
        $update = $db->prepare("UPDATE secondary_resources SET preview_path = ? WHERE id = ?");
        $update->execute([$previewPath, $row['id']]);
        echo "OK\n";
    } else {
        echo "FAILED\n";
    }
}

echo "Preview generation complete!\n";
?>