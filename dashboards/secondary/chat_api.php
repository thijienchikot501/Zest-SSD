<?php
// chat_api.php - Separate API file to handle POST requests
session_start();
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Get the message
$data = json_decode(file_get_contents("php://input"), true);
$message = trim($data['message'] ?? '');

if (empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Please enter a question']);
    exit;
}

$fullname = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'Student';

// Check API key
if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
    echo json_encode(['success' => true, 'message' => generateMockResponse($message, $fullname)]);
    exit;
}

// Call DeepSeek API
$apiKey = DEEPSEEK_API_KEY;
$ch = curl_init('https://api.deepseek.com/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $apiKey
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'model' => 'deepseek-chat',
    'messages' => [
        ['role' => 'system', 'content' => 'You are EduAI, a helpful educational assistant. Keep responses clear and encouraging.'],
        ['role' => 'user', 'content' => $message]
    ],
    'temperature' => 0.7,
    'max_tokens' => 1000
]));
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    echo json_encode(['success' => true, 'message' => generateMockResponse($message, $fullname)]);
    exit;
}

$result = json_decode($response, true);
$reply = $result['choices'][0]['message']['content'] ?? '';

echo json_encode(['success' => true, 'message' => $reply ?: generateMockResponse($message, $fullname)]);

function generateMockResponse($question, $fullname) {
    $firstName = explode(' ', $fullname)[0];
    $q = strtolower($question);
    
    if (strpos($q, 'newton') !== false) {
        return "Hi $firstName! Great question about Newton's Laws! ⚡\n\n" .
               "**Newton's Three Laws of Motion:**\n\n" .
               "1️⃣ **First Law (Inertia)**: Objects stay still or keep moving unless a force acts on them.\n" .
               "2️⃣ **Second Law (F=ma)**: Force = mass × acceleration.\n" .
               "3️⃣ **Third Law (Action-Reaction)**: Every action has an equal opposite reaction.\n\n" .
               "Would you like me to explain each law with examples? 🚀";
    }
    
    if (strpos($q, 'photosynthesis') !== false) {
        return "Hi $firstName! Let me explain photosynthesis! 🌿\n\n" .
               "**What is Photosynthesis?**\n" .
               "Plants convert sunlight, water, and CO₂ into food and oxygen.\n\n" .
               "**The Equation:**\n" .
               "6CO₂ + 6H₂O + Light → C₆H₁₂O₆ + 6O₂\n\n" .
               "**Fun Fact:** Photosynthesis produces the oxygen we breathe! 🌍";
    }
    
    return "Hi $firstName! 👋 I'm EduAI, your study assistant.\n\n" .
           "I can help you with:\n" .
           "• 📚 Homework explanations\n" .
           "• ✅ Practice quizzes\n" .
           "• 📝 Notes summarization\n\n" .
           "**Try asking:**\n" .
           "- \"Explain Newton's laws\"\n" .
           "- \"What is photosynthesis?\"\n" .
           "- \"Help me with algebra\"\n\n" .
           "What would you like to learn? 🌟";
}
?>