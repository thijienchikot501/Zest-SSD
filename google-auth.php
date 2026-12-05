
<?php

session_start();
require_once 'includes/config.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['credential'])) {
    echo json_encode([
        'success' => false,
        'message' => 'No credential received'
    ]);
    exit;
}

$credential = $data['credential'];

/*
 * Next step:
 * Verify the Google token
 * Extract email/name
 * Create user if not exists
 * Log user in
 */

echo json_encode([
    'success' => true,
    'message' => 'Credential received'
]);