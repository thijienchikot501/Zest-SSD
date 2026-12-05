<?php

include "../includes/config.php";

header("Content-Type: application/json");

if(!isset($_SESSION['user_id'])){

    echo json_encode([
        "success" => false,
        "message" => "Unauthorized"
    ]);

    exit();
}

$data = json_decode(
    file_get_contents("php://input"),
    true
);

$user_id = $_SESSION['user_id'];

$topic = trim($data['topic'] ?? '');
$grade = trim($data['grade'] ?? '');
$duration = trim($data['duration'] ?? '');
$type = trim($data['type'] ?? '');
$content = trim($data['content'] ?? '');

if(empty($topic) || empty($content)){

    echo json_encode([
        "success" => false,
        "message" => "Missing required fields"
    ]);

    exit();
}

$stmt = $conn->prepare("
    INSERT INTO lesson_plans
    (
        user_id,
        topic,
        grade,
        duration,
        type,
        lesson_content
    )
    VALUES (?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "isssss",
    $user_id,
    $topic,
    $grade,
    $duration,
    $type,
    $content
);

if($stmt->execute()){

    echo json_encode([
        "success" => true,
        "message" => "Lesson saved successfully"
    ]);

}else{

    echo json_encode([
        "success" => false,
        "message" => "Failed to save lesson"
    ]);
}
?>