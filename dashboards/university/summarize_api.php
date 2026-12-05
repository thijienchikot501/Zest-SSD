<?php
// ============================================
// UNIVERSITY SUMMARIZE API - Fixed Version
// ============================================

session_start();
require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json');

// Check authentication
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

// Check if user is university level
if(!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'university'){
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit();
}

$data = json_decode(file_get_contents("php://input"), true);
$notes = trim($data['notes'] ?? '');
$type = trim($data['type'] ?? 'academic');

if (empty($notes)) {
    echo json_encode(['success' => false, 'error' => 'No text provided']);
    exit();
}

$notes_length = strlen($notes);
$word_count = str_word_count($notes);

// Get user info
$user_name = $_SESSION['fullname'] ?? $_SESSION['full_name'] ?? 'University Student';

// Check if API key exists in config.php
if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
    error_log("DEEPSEEK_API_KEY not defined in config.php");
    $mockSummary = generateLocalSummary($notes, $type, $user_name);
    echo json_encode([
        'success' => true, 
        'summary' => $mockSummary, 
        'word_count' => $word_count,
        'char_count' => $notes_length,
        'note' => 'API key not configured. Using local summarizer.'
    ]);
    exit();
}

$apiKey = DEEPSEEK_API_KEY;

// Test if API key is valid format
if (strlen($apiKey) < 20) {
    error_log("DEEPSEEK_API_KEY appears invalid (too short)");
    $mockSummary = generateLocalSummary($notes, $type, $user_name);
    echo json_encode([
        'success' => true, 
        'summary' => $mockSummary, 
        'word_count' => $word_count,
        'char_count' => $notes_length,
        'note' => 'API key format invalid. Using local summarizer.'
    ]);
    exit();
}

// Smart prompt based on notes length
if ($notes_length < 100) {
    $summary_type = "brief bullet points (3-5 points)";
} elseif ($notes_length < 500) {
    $summary_type = "detailed bullet points (5-8 points)";
} else {
    $summary_type = "comprehensive bullet points organized by main topics (8-12 points)";
}

// Type-specific instructions
$typeInstructions = [
    'academic' => "Create a structured academic summary with: Main Arguments, Key Concepts, and Conclusions.",
    'lecture' => "Create comprehensive lecture notes with: Main Concepts, Key Definitions, and Important Examples.",
    'research' => "Create a research summary with: Research Question, Key Findings, and Implications.",
    'chapter' => "Create a textbook chapter summary with: Chapter Thesis, Key Terms, and Review Questions."
];

$instruction = $typeInstructions[$type] ?? $typeInstructions['academic'];

// Prepare request data for DeepSeek
$postData = [
    "model" => "deepseek-chat",
    "messages" => [
        [
            "role" => "system",
            "content" => "You are a university professor. Convert the provided notes into {$summary_type}. {$instruction}
            
Format the summary as:
## Summary
[Main bullet points]

## Key Takeaways
[Important points to remember]

Be clear, educational, and helpful. The student's name is {$user_name}."
        ],
        [
            "role" => "user",
            "content" => $notes
        ]
    ],
    "temperature" => 0.5,
    "max_tokens" => 1500
];

// Initialize CURL with better error handling
$url = "https://api.deepseek.com/chat/completions";
$ch = curl_init($url);

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "Authorization: Bearer " . $apiKey
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

// Execute request with error logging
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

// Log debug info
error_log("Summarizer API - HTTP Code: " . $httpCode);
if ($curlError) {
    error_log("Summarizer API - CURL Error: " . $curlError);
}

curl_close($ch);

// Handle CURL errors
if ($curlError) {
    $mockSummary = generateLocalSummary($notes, $type, $user_name);
    echo json_encode([
        'success' => true, 
        'summary' => $mockSummary, 
        'word_count' => $word_count,
        'char_count' => $notes_length,
        'note' => 'Connection issue: ' . $curlError
    ]);
    exit();
}

// Handle HTTP errors
if ($httpCode !== 200) {
    $errorResponse = json_decode($response, true);
    $errorMessage = isset($errorResponse['error']['message']) 
        ? $errorResponse['error']['message'] 
        : "HTTP " . $httpCode;
    
    error_log("Summarizer API HTTP Error: " . $errorMessage);
    
    $mockSummary = generateLocalSummary($notes, $type, $user_name);
    echo json_encode([
        'success' => true, 
        'summary' => $mockSummary, 
        'word_count' => $word_count,
        'char_count' => $notes_length,
        'note' => 'API error: ' . $errorMessage
    ]);
    exit();
}

$result = json_decode($response, true);

// Check for API errors
if (isset($result['error'])) {
    $errorMsg = $result['error']['message'];
    error_log("Summarizer API Error: " . $errorMsg);
    
    $mockSummary = generateLocalSummary($notes, $type, $user_name);
    echo json_encode([
        'success' => true, 
        'summary' => $mockSummary, 
        'word_count' => $word_count,
        'char_count' => $notes_length,
        'note' => 'API error: ' . $errorMsg
    ]);
    exit();
}

$summary = $result['choices'][0]['message']['content'] ?? '';

if (empty($summary)) {
    $mockSummary = generateLocalSummary($notes, $type, $user_name);
    echo json_encode([
        'success' => true, 
        'summary' => $mockSummary, 
        'word_count' => $word_count,
        'char_count' => $notes_length,
        'note' => 'Empty response from API'
    ]);
    exit();
}

// Return success response
echo json_encode([
    'success' => true,
    'summary' => $summary,
    'word_count' => $word_count,
    'char_count' => $notes_length
]);

// ============================================
// LOCAL SUMMARY GENERATOR (Always works)
// ============================================
function generateLocalSummary($notes, $type, $user_name) {
    $first_name = explode(' ', $user_name)[0];
    $word_count = str_word_count($notes);
    
    // Extract key sentences
    $sentences = preg_split('/(?<=[.!?])\s+(?=[A-Z])/', $notes);
    $key_sentences = array_slice($sentences, 0, min(5, count($sentences)));
    
    $summary = "## 📝 Summary\n\n";
    
    if (!empty($key_sentences)) {
        foreach ($key_sentences as $sentence) {
            if (strlen(trim($sentence)) > 20) {
                $summary .= "• " . htmlspecialchars(trim($sentence)) . "\n";
            }
        }
    } else {
        $summary .= "• The text covers important concepts related to your studies.\n";
        $summary .= "• Key ideas are presented in a structured manner.\n";
        $summary .= "• Understanding these concepts will help with your coursework.\n";
    }
    
    $summary .= "\n## 🎯 Key Takeaways\n\n";
    $summary .= "✓ Review the main points highlighted above\n";
    $summary .= "✓ Practice applying these concepts to real-world scenarios\n";
    $summary .= "✓ Discuss these ideas with classmates for deeper understanding\n\n";
    
    $summary .= "---\n";
    $summary .= "*Great job reviewing this material, {$first_name}! Keep up the excellent work.* 📚";
    
    return $summary;
}
?>