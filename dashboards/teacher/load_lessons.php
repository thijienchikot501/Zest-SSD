<?php

include "../includes/config.php";

header("Content-Type: application/json");

if(!isset($_SESSION['user_id'])){

    echo json_encode([
        "success" => false
    ]);

    exit();
}

$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT *
    FROM lesson_plans
    WHERE user_id = ?
    ORDER BY id DESC
");

$stmt->bind_param("i", $user_id);

$stmt->execute();

$result = $stmt->get_result();

$lessons = [];

while($row = $result->fetch_assoc()){

    $lessons[] = $row;
}

echo json_encode([
    "success" => true,
    "lessons" => $lessons
]);
?>