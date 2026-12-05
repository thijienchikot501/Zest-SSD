<?php
// ============================================
// AI CONTENT GENERATOR - DEEPSEEK API
// Integrated PHP & HTML with Download/Print/Copy & Read Aloud
// ============================================

ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();

// Check if config file exists
$configPath = __DIR__ . "/../../includes/config.php";
if (!file_exists($configPath)) {
    die("Configuration file not found at: " . $configPath);
}

require_once $configPath;

// Check if $conn exists from config
if (!isset($conn)) {
    die("Database connection not established. Please check your config.php file.");
}

$teacherName = "Teacher";

if(isset($_SESSION['user_id'])){
    $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        if($user){
            $teacherName = $user['full_name'];
        }
        $stmt->close();
    }
}

// Define functions first before any conditional logic
function generatePrompt($topic, $grade, $duration, $type, $instructions){
    switch($type){
        case "full_notes":
            $task = "Create FULL detailed teaching notes. Include: Definitions, Explanations, Examples, Activities, Exercises, Summary, Assessment questions";
            break;
        case "exam_questions":
            $task = "Create a COMPLETE examination paper. Include: Multiple choice questions, Short answer questions, Essay questions, Answer key";
            break;
        case "marking_scheme":
            $task = "Create a detailed MARKING SCHEME. Include: Correct answers, Mark allocation, Rubrics, Examiner notes";
            break;
        case "student_summary":
            $task = "Create simplified STUDENT REVISION NOTES. Include: Key points, Short summaries, Memory aids, Revision questions";
            break;
        case "ppt_outline":
            $task = "Create POWERPOINT PRESENTATION OUTLINE. Include: Slide titles, Bullet points, Teacher notes, Suggested images";
            break;
        default:
            $task = "Create a PROFESSIONAL LESSON PLAN. Include: 1. Lesson objectives, 2. Introduction, 3. Main activities, 4. Teaching methodology, 5. Learning materials, 6. Assessment, 7. Homework, 8. Reflection";
    }
    
    $prompt = "
$task

Topic: $topic
Grade Level: $grade
Duration: $duration
Additional Instructions: $instructions

IMPORTANT:
- Make content realistic
- Make it classroom-ready
- Generate professional educational content.

Requirements:

1. Use:
   - Main Title
   - Section Headings
   - Subheadings

2. Use:
   - Tables where appropriate
   - Numbered lists
   - Bullet points

3. Maintain proper spacing.

4. Content must be suitable for:
   - Microsoft Word
   - PDF
   - Printing

5. Avoid excessive markdown symbols.

6. Make output classroom-ready.";
    
    return $prompt;
}

function generateMockResponse($topic, $grade, $duration, $type, $instructions){
    $response = "## 📌 DEMO MODE - Add DeepSeek API Key\n\n";
    $response .= "To get real AI responses, add your DeepSeek API key to:\n";
    $response .= "`includes/config.php`\n\n";
    $response .= "Get your free API key from: **https://platform.deepseek.com/**\n\n";
    $response .= "---\n\n";
    
    switch($type){
        case "lesson_plan":
            $response .= "# 📋 LESSON PLAN: $topic\n\n";
            $response .= "**Grade Level:** $grade  \n";
            $response .= "**Duration:** $duration  \n\n";
            
            $response .= "## 🎯 1. LEARNING OBJECTIVES\n";
            $response .= "- Students will understand the key concepts of **$topic**\n";
            $response .= "- Students will be able to explain $topic in their own words\n";
            $response .= "- Students will apply $topic to real-world scenarios\n\n";
            
            $response .= "## 🔍 2. INTRODUCTION (5 minutes)\n";
            $response .= "- **Hook:** Ask students what they already know about $topic\n";
            $response .= "- **State the learning objectives** clearly\n\n";
            
            $response .= "## 📚 3. MAIN ACTIVITIES (30 minutes)\n";
            $response .= "### Activity 1: Direct Instruction (10 min)\n";
            $response .= "- Present key concepts of $topic\n";
            $response .= "- Use visual aids and examples\n\n";
            $response .= "### Activity 2: Guided Practice (10 min)\n";
            $response .= "- Work through examples together\n";
            $response .= "- Address common misconceptions\n\n";
            $response .= "### Activity 3: Group Work (10 min)\n";
            $response .= "- Students collaborate on problems\n";
            $response .= "- Peer teaching and discussion\n\n";
            
            $response .= "## ✅ 4. ASSESSMENT (5 minutes)\n";
            $response .= "- **Exit Ticket:** 3-2-1 strategy\n";
            $response .= "- Quick quiz or verbal questioning\n\n";
            
            $response .= "## 📝 5. HOMEWORK\n";
            $response .= "- Practice problems related to $topic\n";
            $response .= "- Reading assignment for next class\n\n";
            
            $response .= "## 🛠️ 6. MATERIALS NEEDED\n";
            $response .= "- Whiteboard and markers\n";
            $response .= "- Digital presentation\n";
            $response .= "- Handouts with key information\n";
            break;
            
        case "full_notes":
            $response .= "# 📝 TEACHING NOTES: $topic\n\n";
            $response .= "**Grade Level:** $grade  \n\n";
            
            $response .= "## 📖 DEFINITIONS\n";
            $response .= "- **$topic** - The fundamental concept of understanding key principles\n";
            $response .= "- Key terminology and vocabulary related to $topic\n\n";
            
            $response .= "## 🔬 EXPLANATIONS\n";
            $response .= "- Detailed breakdown of $topic concepts\n";
            $response .= "- Step-by-step understanding of the process\n";
            $response .= "- Common misconceptions and how to address them\n\n";
            
            $response .= "## 💡 EXAMPLES\n";
            $response .= "- **Real-world examples:** How $topic applies in daily life\n";
            $response .= "- **Case studies:** Demonstrating key concepts\n";
            $response .= "- **Practical applications:** Industry examples\n\n";
            
            $response .= "## 🎯 ACTIVITIES\n";
            $response .= "1. Think-pair-share discussions\n";
            $response .= "2. Hands-on experiments or demonstrations\n";
            $response .= "3. Group problem-solving tasks\n";
            $response .= "4. Interactive quizzes\n\n";
            
            $response .= "## 📊 SUMMARY\n";
            $response .= "- **Key takeaways** from $topic\n";
            $response .= "- **Important points** to remember\n";
            $response .= "- **Connections** to future lessons\n";
            break;
            
        case "exam_questions":
            $response .= "# 📊 EXAMINATION: $topic\n\n";
            $response .= "**Grade Level:** $grade  \n";
            $response .= "**Total Marks:** 50  \n";
            $response .= "**Time Allowed:** 1 hour  \n\n";
            $response .= "---\n\n";
            
            $response .= "## SECTION A: Multiple Choice Questions (20 marks)\n";
            $response .= "*Circle the correct answer for each question.*\n\n";
            $response .= "**1.** What is the main concept of $topic?\n";
            $response .= "   a) Definition A\n";
            $response .= "   b) Definition B\n";
            $response .= "   c) Definition C\n";
            $response .= "   d) Definition D\n\n";
            $response .= "**2.** Which of the following best describes $topic?\n";
            $response .= "   a) Description A\n";
            $response .= "   b) Description B\n";
            $response .= "   c) Description C\n";
            $response .= "   d) Description D\n\n";
            
            $response .= "## SECTION B: Short Answer Questions (20 marks)\n";
            $response .= "*Answer the following questions in 2-3 sentences.*\n\n";
            $response .= "**1.** Explain the importance of $topic in education. (5 marks)\n\n";
            $response .= "**2.** Describe the key features of $topic. (5 marks)\n\n";
            $response .= "**3.** How does $topic apply to real-world situations? (5 marks)\n\n";
            $response .= "**4.** Identify and explain two examples of $topic. (5 marks)\n\n";
            
            $response .= "## SECTION C: Essay Question (10 marks)\n";
            $response .= "*Answer the following question in detail.*\n\n";
            $response .= "**1.** Discuss the impact of $topic on student learning and development. "
                       . "Provide examples and justify your answer. (10 marks)\n\n";
            $response .= "---\n\n";
            $response .= "## 🔑 ANSWER KEY\n";
            $response .= "**Section A:** 1. B, 2. C, 3. A, 4. D, 5. B\n\n";
            $response .= "**Section B:** (Model answers provided in marking scheme)\n";
            break;
            
        default:
            $response .= "# 📚 CONTENT: $topic\n\n";
            $response .= "**Type:** $type  \n";
            $response .= "**Grade:** $grade  \n";
            $response .= "**Duration:** $duration  \n\n";
            $response .= "---\n\n";
            $response .= "This is a **demo response**. Add your DeepSeek API key to get real AI-generated content "
                       . "tailored to your specific needs.\n\n";
            $response .= "## ✨ The AI will generate:\n";
            $response .= "- ✅ Professional, classroom-ready content\n";
            $response .= "- ✅ Curriculum-aligned materials\n";
            $response .= "- ✅ Detailed explanations and examples\n";
            $response .= "- ✅ Assessment tools and activities\n";
            $response .= "- ✅ Beautifully formatted documents\n";
    }
    
    if(!empty($instructions)){
        $response .= "\n---\n\n## 📌 TEACHER INSTRUCTIONS IMPLEMENTED\n";
        $response .= "$instructions\n";
    }
    
    return $response;
}

// Check if this is an API request (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    /* ============================================
       SECURITY CHECK
    ============================================ */
    if(!isset($_SESSION['user_id'])){
        echo json_encode([
            'success' => false,
            'message' => 'Please login first'
        ]);
        exit();
    }
    
    /* ============================================
       GET JSON DATA
    ============================================ */
    $data = json_decode(file_get_contents("php://input"), true);
    
    if(!$data){
        echo json_encode([
            'success' => false,
            'message' => 'Invalid request data'
        ]);
        exit();
    }
    
    /* ============================================
       INPUTS
    ============================================ */
    $topic = trim($data['topic'] ?? '');
    $grade = trim($data['grade'] ?? 'Grade 7');
    $duration = trim($data['duration'] ?? '45 minutes');
    $type = trim($data['type'] ?? 'lesson_plan');
    $instructions = trim($data['instructions'] ?? '');
    
    /* ============================================
       VALIDATION
    ============================================ */
    if(empty($topic)){
        echo json_encode([
            'success' => false,
            'message' => 'Topic is required'
        ]);
        exit();
    }
    
    /* ============================================
       API CONFIGURATION
    ============================================ */
    if(!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)){
        // Return mock response for testing
        $mockResponse = generateMockResponse($topic, $grade, $duration, $type, $instructions);
        echo json_encode([
            'success' => true,
            'reply' => $mockResponse,
            'debug' => 'Mock response - Add DeepSeek API key to config.php for real AI generation'
        ]);
        exit();
    }
    
    $apiKey = DEEPSEEK_API_KEY;
    $url = "https://api.deepseek.com/chat/completions";
    
    $prompt = generatePrompt($topic, $grade, $duration, $type, $instructions);
    
    /* ============================================
       API REQUEST DATA
    ============================================ */
    $postData = [
        "model" => "deepseek-chat",
        "messages" => [
            [
                "role" => "system",
                "content" => "You are an expert educational AI assistant. You create: Lesson plans, Notes, Exams, Marking schemes, Classroom activities, Student summaries. Always generate REAL classroom-ready content. Format your response beautifully using markdown: Use ## for headings, - for bullet points, ** for bold, and add proper spacing. Make the content visually appealing and well-structured."
            ],
            [
                "role" => "user",
                "content" => $prompt
            ]
        ],
        "temperature" => 0.7,
        "max_tokens" => 4000
    ];
    
    /* ============================================
       CURL REQUEST
    ============================================ */
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "Authorization: Bearer " . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    /* ============================================
       EXECUTE REQUEST
    ============================================ */
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if($curlError){
        echo json_encode([
            'success' => false,
            'message' => 'cURL Error: ' . $curlError
        ]);
        exit();
    }
    
    if($httpCode !== 200){
        echo json_encode([
            'success' => false,
            'message' => "API Error (HTTP $httpCode)",
            'response' => $response
        ]);
        exit();
    }
    
    $result = json_decode($response, true);
    $reply = $result['choices'][0]['message']['content'] ?? '';
    
    if(empty($reply)){
        echo json_encode([
            'success' => false,
            'message' => 'No content generated'
        ]);
        exit();
    }
    
    /* ============================================
       SAVE TO DATABASE
    ============================================ */
    if(isset($conn) && $conn){
        try{
            $conn->query("
                CREATE TABLE IF NOT EXISTS lesson_plans (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    topic VARCHAR(255),
                    grade VARCHAR(100),
                    duration VARCHAR(100),
                    type VARCHAR(100),
                    lesson_content LONGTEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            
            $stmt = $conn->prepare("
                INSERT INTO lesson_plans (user_id, topic, grade, duration, type, lesson_content)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            if ($stmt) {
                $stmt->bind_param("isssss", $_SESSION['user_id'], $topic, $grade, $duration, $type, $reply);
                
                if(!$stmt->execute()){
                    error_log("Database insert error: " . $stmt->error);
                }
                
                $stmt->close();
            }
        } catch(Exception $e){
            error_log("Database error: " . $e->getMessage());
        }
    }
    
    /* ============================================
       SUCCESS RESPONSE
    ============================================ */
    echo json_encode([
        'success' => true,
        'reply' => $reply
    ]);
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>AI Lesson Planner - ZEST SSD</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/github-markdown-css/5.5.0/github-markdown.min.css">
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #0f172a 0%, #0a0f1c 100%);
            color: #e2e8f0;
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
        }

        .app-wrapper {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 40px;
        }
        
        /* Header */
        .header {
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(96, 165, 250, 0.2);
            padding: 20px 32px;
            position: sticky;
            top: 0;
            z-index: 100;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .back-dashboard {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            padding: 8px 20px;
            border-radius: 40px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }

        .back-dashboard:hover {
            transform: translateX(-3px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .logo h1 {
            font-size: 1.8rem;
            background: linear-gradient(135deg, #60a5fa, #a78bfa);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .logo p {
            font-size: 0.85rem;
            color: #94a3b8;
            margin-top: 5px;
        }

        /* Container */
        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 2rem;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.8rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .action-btn {
            flex: 1;
            min-width: 80px;
            padding: 0.6rem 1rem;
            border: none;
            border-radius: 40px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            white-space: nowrap;
        }

        /* Speech button specific colors */
        .word-btn { background: #2563eb; color: white; }
        .copy-btn { background: #10b981; color: white; }
        .download-btn { background: #3b82f6; color: white; }
        .print-btn { background: #f59e0b; color: white; }
        .pdf-btn { background: #ef4444; color: white; }
        .speech-btn { background: #8b5cf6; color: white; }
        .pause-btn { background: #f59e0b; color: white; }
        .resume-btn { background: #3b82f6; color: white; }
        .stop-btn { background: #ef4444; color: white; }
        
        .action-btn:hover {
            transform: translateY(-2px);
            opacity: 0.9;
        }

        /* Mobile Styles */
        @media (max-width: 768px) {
            .app-wrapper {
                padding: 15px;
            }
            
            .container {
                grid-template-columns: 1fr;
                padding: 0 0.5rem;
                gap: 1rem;
                margin: 1rem auto;
            }
            
            .form-panel, .result-panel {
                padding: 1.5rem;
            }
            
            .action-buttons {
                gap: 0.5rem;
            }
            
            .action-btn {
                padding: 0.5rem 0.75rem;
                font-size: 0.75rem;
                min-width: 70px;
            }
            
            .action-btn i {
                font-size: 0.9rem;
            }
        }
        
        /* Small phones */
        @media (max-width: 480px) {
            .action-buttons {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 0.5rem;
            }
            
            .action-btn {
                white-space: normal;
                font-size: 0.7rem;
                padding: 0.5rem;
            }
            
            .action-btn i {
                font-size: 0.8rem;
            }
        }

        /* Form Panel */
        .form-panel, .result-panel {
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(10px);
            border-radius: 32px;
            border: 1px solid rgba(96, 165, 250, 0.15);
            padding: 2rem;
        }

        .form-panel h2, .result-panel h2 {
            color: #e2e8f0;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #60a5fa;
            font-size: 1.3rem;
        }

        .info-box {
            background: rgba(59, 130, 246, 0.1);
            border-left: 4px solid #3b82f6;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            font-size: 0.85rem;
            color: #cbd5e1;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #cbd5e1;
            font-size: 0.85rem;
        }

        input, select, textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid rgba(96, 165, 250, 0.2);
            border-radius: 12px;
            font-size: 0.9rem;
            transition: all 0.3s;
            background: rgba(0, 0, 0, 0.3);
            color: #e2e8f0;
        }

        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.1);
        }

        textarea {
            resize: vertical;
            min-height: 80px;
        }

        .generate-btn {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s;
        }

        .generate-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.4);
        }

        .generate-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Result Area */
        .result-content {
            max-height: 60vh;
            overflow-y: auto;
            padding: 1.5rem;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 16px;
            border: 1px solid rgba(96, 165, 250, 0.2);
        }

        .markdown-body {
            background: transparent !important;
            color: #e2e8f0 !important;
            font-size: 14px;
            line-height: 1.7;
        }

        .markdown-body h1 {
            color: #60a5fa !important;
            border-bottom-color: #60a5fa !important;
        }

        .markdown-body h2 {
            color: #a78bfa !important;
        }

        .markdown-body h3 {
            color: #c084fc !important;
        }

        .markdown-body p, .markdown-body li {
            color: #cbd5e6 !important;
        }

        .markdown-body code {
            background: rgba(0, 0, 0, 0.3) !important;
            color: #fbbf24 !important;
        }

        .markdown-body pre {
            background: rgba(0, 0, 0, 0.3) !important;
        }

        .markdown-body table {
            border-collapse: collapse;
            width: 100%;
            margin: 20px 0;
        }
        
        .markdown-body th,
        .markdown-body td {
            border: 1px solid rgba(96, 165, 250, 0.3);
            padding: 8px 12px;
            text-align: left;
        }

        .markdown-body th {
            background: rgba(59, 130, 246, 0.2) !important;
            color: #60a5fa !important;
            font-weight: bold;
        }

        .error {
            background: rgba(239, 68, 68, 0.1);
            border-left: 4px solid #ef4444;
            padding: 1rem;
            border-radius: 12px;
            color: #fecaca;
        }

        .success {
            background: rgba(16, 185, 129, 0.1);
            border-left: 4px solid #10b981;
            padding: 1rem;
            border-radius: 12px;
            color: #a7f3d0;
            margin-bottom: 1rem;
        }

        .loading {
            display: none;
            text-align: center;
            padding: 2rem;
        }

        .spinner {
            width: 40px;
            height: 40px;
            border: 3px solid rgba(255,255,255,0.3);
            border-top: 3px solid #3b82f6;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #1e293b;
            backdrop-filter: blur(10px);
            padding: 12px 24px;
            border-radius: 60px;
            border-left: 4px solid #10b981;
            color: white;
            font-weight: 500;
            z-index: 1000;
            animation: slideIn 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }

        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        .fade-out {
            opacity: 0;
            transform: translateX(20px);
            transition: all 0.3s ease;
        }

        .result-content::-webkit-scrollbar {
            width: 6px;
        }

        .result-content::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.2);
            border-radius: 10px;
        }

        .result-content::-webkit-scrollbar-thumb {
            background: #60a5fa;
            border-radius: 10px;
        }
        
        /* Reading highlight effect */
        .reading-highlight {
            background-color: rgba(139, 92, 246, 0.3);
            transition: background-color 0.3s ease;
        }
    </style>
</head>
<body>
    <div class="app-wrapper">
        <div class="header">
            <div class="header-left">
                <a href="dashboards.php" class="back-dashboard">
                    <i class="fas fa-arrow-left"></i> Back to Chatbot
                </a>
                <div class="logo">
                    <h1>🎓 ZEST SSD</h1>
                    <p>AI Lesson Planner</p>
                </div>
            </div>
        </div>

        <div class="container">
            <div class="form-panel">
                <h2>📝 Generate Content</h2>
                
                <div class="info-box">
                    <strong>💡 Tip:</strong> Be specific with your topic for better results. Example: "Photosynthesis process in plants" instead of just "Photosynthesis"
                </div>
                
                <form id="generateForm">
                    <div class="form-group">
                        <label for="topic">📖 Topic *</label>
                        <input type="text" id="topic" name="topic" required 
                               placeholder="e.g., Photosynthesis, Algebra, World War II">
                    </div>
                    
                    <div class="form-group">
                        <label for="grade">🎓 Grade Level</label>
                        <select id="grade" name="grade">
                            <option value="Grade 5">Grade 5</option>
                            <option value="Grade 6">Grade 6</option>
                            <option value="Grade 7" selected>Grade 7</option>
                            <option value="Grade 8">Grade 8</option>
                            <option value="Grade 9">Grade 9</option>
                            <option value="Grade 10">Grade 10</option>
                            <option value="Grade 11">Grade 11</option>
                            <option value="Grade 12">Grade 12</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="type">📚 Content Type</label>
                        <select id="type" name="type">
                            <option value="lesson_plan">📋 Lesson Plan</option>
                            <option value="full_notes">📝 Full Teaching Notes</option>
                            <option value="exam_questions">📊 Exam Questions</option>
                            <option value="marking_scheme">✅ Marking Scheme</option>
                            <option value="student_summary">📖 Student Summary</option>
                            <option value="ppt_outline">📽️ PowerPoint Outline</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="duration">⏱️ Duration</label>
                        <input type="text" id="duration" name="duration" 
                               placeholder="e.g., 45 minutes, 1 hour"
                               value="45 minutes">
                    </div>
                    
                    <div class="form-group">
                        <label for="instructions">📌 Additional Instructions (Optional)</label>
                        <textarea id="instructions" name="instructions" 
                                  placeholder="e.g., Include group activities, Focus on practical examples, Add assessment criteria..."></textarea>
                    </div>
                    
                    <button type="submit" class="generate-btn" id="generateBtn">
                        <i class="fas fa-magic"></i> Generate Content
                    </button>
                </form>
            </div>
            
            <div class="result-panel">
                <h2>📄 Generated Content</h2>
                <div id="actionButtons" style="display: none;">
                    <div class="action-buttons">
                        <button class="action-btn word-btn" id="wordBtn">
                            <i class="fas fa-file-word"></i> <span>Word</span>
                        </button>
                        <button class="action-btn copy-btn" id="copyBtn">
                            <i class="fas fa-copy"></i> <span>Copy</span>
                        </button>
                        <button class="action-btn download-btn" id="downloadBtn">
                            <i class="fas fa-download"></i> <span>Text</span>
                        </button>
                        <button class="action-btn print-btn" id="printBtn">
                            <i class="fas fa-print"></i> <span>Print</span>
                        </button>
                        <button class="action-btn pdf-btn" id="pdfBtn">
                            <i class="fas fa-file-pdf"></i> <span>PDF</span>
                        </button>
                        <!-- Read Aloud Buttons -->
                        <button class="action-btn speech-btn" id="readBtn">
                            <i class="fas fa-volume-up"></i> <span>Read</span>
                        </button>
                        <button class="action-btn pause-btn" id="pauseBtn">
                            <i class="fas fa-pause"></i> <span>Pause</span>
                        </button>
                        <button class="action-btn resume-btn" id="resumeBtn">
                            <i class="fas fa-play"></i> <span>Resume</span>
                        </button>
                        <button class="action-btn stop-btn" id="stopBtn">
                            <i class="fas fa-stop"></i> <span>Stop</span>
                        </button>
                    </div>
                </div>
                <div id="resultArea">
                    <div class="info-box">
                        ✨ Ready to generate educational content! Fill in the form and click "Generate Content".
                    </div>
                </div>
                <div class="loading" id="loading">
                    <div class="spinner"></div>
                    <p>🤖 Generating your content... This may take a few seconds.</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentContent = '';
        let currentHtmlContent = '';
        let teacherName = '<?php echo addslashes($teacherName); ?>';
        let speech = null;
        
        const form = document.getElementById('generateForm');
        const generateBtn = document.getElementById('generateBtn');
        const loading = document.getElementById('loading');
        const resultArea = document.getElementById('resultArea');
        const actionButtons = document.getElementById('actionButtons');
        
        if (typeof marked !== 'undefined') {
            marked.setOptions({
                breaks: true,
                gfm: true,
                tables: true
            });
        }
        
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = {
                topic: document.getElementById('topic').value.trim(),
                grade: document.getElementById('grade').value,
                type: document.getElementById('type').value,
                duration: document.getElementById('duration').value,
                instructions: document.getElementById('instructions').value
            };
            
            if(!formData.topic) {
                showError('Please enter a topic');
                return;
            }
            
            generateBtn.disabled = true;
            generateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
            loading.style.display = 'block';
            resultArea.innerHTML = '';
            actionButtons.style.display = 'none';
            
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(formData)
                });
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                
                const result = await response.json();
                
                if(result.success) {
                    currentContent = result.reply;
                    displayResult(currentContent);
                    actionButtons.style.display = 'block';
                    if(result.debug) console.log('Debug:', result.debug);
                    
                    // Auto-read after generation (1 second delay)
                    setTimeout(() => {
                        document.getElementById('readBtn').click();
                    }, 1000);
                } else {
                    showError(result.message || 'An error occurred');
                }
            } catch(error) {
                console.error('Error:', error);
                showError('Network error: ' + error.message);
            } finally {
                generateBtn.disabled = false;
                generateBtn.innerHTML = '<i class="fas fa-magic"></i> Generate Content';
                loading.style.display = 'none';
            }
        });
        
        function displayResult(content) {
            if (typeof marked !== 'undefined') {
                currentHtmlContent = marked.parse(content);
            } else {
                currentHtmlContent = '<pre>' + escapeHtml(content) + '</pre>';
            }
            resultArea.innerHTML = `
                <div class="success">
                    <strong>✅ Content Generated Successfully!</strong>
                </div>
                <div class="result-content markdown-body" id="printableContent">
                    ${currentHtmlContent}
                    <div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #60a5fa; text-align: center; font-size: 12px; color: #94a3b8;">
                        <i class="fas fa-chalkboard-teacher"></i> Generated by: <strong>${escapeHtml(teacherName)}</strong> | 
                        ZEST SSD AI Lesson Planner | ${new Date().toLocaleDateString()}
                    </div>
                </div>
            `;
        }
        
        function showError(message) {
            resultArea.innerHTML = `<div class="error"><strong>❌ Error:</strong><br>${escapeHtml(message)}</div>`;
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function showToast(message, isError = false) {
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.style.background = isError ? '#ef4444' : '#10b981';
            toast.innerHTML = `<i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i> ${message}`;
            document.body.appendChild(toast);
            setTimeout(() => {
                toast.classList.add('fade-out');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
        
        // ============================================
        // READ ALOUD FUNCTIONALITY
        // ============================================
        
        // Read button - Start reading
        document.getElementById('readBtn').addEventListener('click', () => {
            if(!currentContent){
                showToast('Generate content first', true);
                return;
            }
            
            // Cancel any ongoing speech
            speechSynthesis.cancel();
            
            // Create new speech utterance
            speech = new SpeechSynthesisUtterance();
            
            // Get text content from printable content
            const printableElement = document.getElementById('printableContent');
            if(printableElement) {
                speech.text = printableElement.innerText || printableElement.textContent;
            } else {
                speech.text = currentContent;
            }
            
            // Configure speech settings
            speech.lang = 'en-US';
            speech.rate = 0.95;    // Slightly slower for better comprehension
            speech.pitch = 1;       // Normal pitch
            speech.volume = 1;      // Full volume
            
            // Try to select a female voice for better student engagement
            const voices = speechSynthesis.getVoices();
            const femaleVoice = voices.find(voice => 
                voice.name.includes('Google UK English Female') ||
                voice.name.includes('Google US English Female') ||
                voice.name.includes('Samantha') ||
                voice.name.includes('Female')
            );
            
            if(femaleVoice){
                speech.voice = femaleVoice;
            }
            
            // Event handlers
            speech.onstart = () => {
                showToast('🔊 Reading started');
                // Highlight the content being read
                const contentDiv = document.getElementById('printableContent');
                if(contentDiv) {
                    contentDiv.classList.add('reading-highlight');
                }
            };
            
            speech.onend = () => {
                showToast('✅ Reading completed');
                // Remove highlight
                const contentDiv = document.getElementById('printableContent');
                if(contentDiv) {
                    contentDiv.classList.remove('reading-highlight');
                }
            };
            
            speech.onerror = (event) => {
                console.error('Speech error:', event);
                showToast('Speech error occurred. Please try again.', true);
                const contentDiv = document.getElementById('printableContent');
                if(contentDiv) {
                    contentDiv.classList.remove('reading-highlight');
                }
            };
            
            speech.onpause = () => {
                console.log('Speech paused');
            };
            
            speech.onresume = () => {
                console.log('Speech resumed');
            };
            
            // Start speaking
            speechSynthesis.speak(speech);
        });
        
        // Pause button
        document.getElementById('pauseBtn').addEventListener('click', () => {
            if(speechSynthesis.speaking) {
                speechSynthesis.pause();
                showToast('⏸ Reading paused');
            } else {
                showToast('No active reading to pause', true);
            }
        });
        
        // Resume button
        document.getElementById('resumeBtn').addEventListener('click', () => {
            if(speechSynthesis.paused) {
                speechSynthesis.resume();
                showToast('▶ Reading resumed');
            } else if(speechSynthesis.speaking) {
                showToast('Reading is already in progress');
            } else {
                showToast('No paused reading to resume', true);
            }
        });
        
        // Stop button
        document.getElementById('stopBtn').addEventListener('click', () => {
            if(speechSynthesis.speaking || speechSynthesis.paused) {
                speechSynthesis.cancel();
                showToast('⏹ Reading stopped');
                // Remove highlight
                const contentDiv = document.getElementById('printableContent');
                if(contentDiv) {
                    contentDiv.classList.remove('reading-highlight');
                }
            } else {
                showToast('No active reading to stop', true);
            }
        });
        
        // Load voices when they become available
        window.speechSynthesis.onvoiceschanged = () => {
            const voices = speechSynthesis.getVoices();
            console.log('Available voices:', voices.map(v => v.name));
        };
        
        // Optional: Keyboard shortcuts for accessibility
        document.addEventListener('keydown', (e) => {
            // Ctrl+Alt+R to read
            if(e.ctrlKey && e.altKey && e.key === 'r') {
                e.preventDefault();
                document.getElementById('readBtn').click();
            }
            // Ctrl+Alt+P to pause
            if(e.ctrlKey && e.altKey && e.key === 'p') {
                e.preventDefault();
                document.getElementById('pauseBtn').click();
            }
            // Ctrl+Alt+S to stop
            if(e.ctrlKey && e.altKey && e.key === 's') {
                e.preventDefault();
                document.getElementById('stopBtn').click();
            }
        });
        
        // Word document download (simplified)
        document.getElementById('wordBtn')?.addEventListener('click', () => {
            if(!currentHtmlContent){
                showToast('No content available', true);
                return;
            }
            
            const topic = document.getElementById('topic').value.trim() || 'Document';
            const grade = document.getElementById('grade').value;
            const duration = document.getElementById('duration').value;
            
            const fullHtml = `<!DOCTYPE html>
            <html>
            <head><meta charset="UTF-8"><title>${escapeHtml(topic)}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 40px; }
                table { border-collapse: collapse; width: 100%; margin: 20px 0; }
                th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                th { background-color: #f2f2f2; }
            </style>
            </head>
            <body>
                <h1>${escapeHtml(topic)}</h1>
                <p><strong>Grade:</strong> ${escapeHtml(grade)} | <strong>Duration:</strong> ${escapeHtml(duration)}</p>
                ${currentHtmlContent}
                <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #ccc; text-align: center;">
                    Generated by: ${escapeHtml(teacherName)} | ${new Date().toLocaleDateString()}
                </div>
            </body>
            </html>`;
            
            const blob = new Blob([fullHtml], { type: 'application/msword' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `${topic.replace(/[^a-z0-9]/gi, '_')}.doc`;
            link.click();
            URL.revokeObjectURL(link.href);
            showToast('📝 Word document downloaded!');
        });
        
        // Copy to clipboard
        document.getElementById('copyBtn')?.addEventListener('click', async () => {
            const contentWithFooter = currentContent + `\n\n---\nGenerated by: ${teacherName} | ZEST SSD | ${new Date().toLocaleDateString()}`;
            try {
                await navigator.clipboard.writeText(contentWithFooter);
                showToast('✅ Copied to clipboard!');
            } catch(err) {
                const textarea = document.createElement('textarea');
                textarea.value = contentWithFooter;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                showToast('✅ Copied to clipboard!');
            }
        });
        
        // Download as text
        document.getElementById('downloadBtn')?.addEventListener('click', () => {
            const topic = document.getElementById('topic').value.trim() || 'content';
            const contentWithFooter = currentContent + `\n\n===========================================\nGenerated by: ${teacherName}\nZEST SSD AI Lesson Planner\nDate: ${new Date().toLocaleDateString()}\n===========================================`;
            const blob = new Blob([contentWithFooter], { type: 'text/plain;charset=utf-8' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `${topic.replace(/[^a-z0-9]/gi, '_')}.txt`;
            link.click();
            URL.revokeObjectURL(link.href);
            showToast('💾 Text file downloaded!');
        });
        
        // Print
        document.getElementById('printBtn')?.addEventListener('click', () => {
            const printContent = document.getElementById('printableContent').cloneNode(true);
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>${escapeHtml(document.getElementById('topic').value)} - Lesson Plan</title>
                    <meta charset="UTF-8">
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        table { border-collapse: collapse; width: 100%; margin: 20px 0; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        @media print { body { margin: 0; padding: 20px; } }
                    </style>
                </head>
                <body>${printContent.innerHTML}</body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
            showToast('🖨️ Print dialog opened');
        });
        
        // PDF Generation (using browser print as PDF)
        document.getElementById('pdfBtn')?.addEventListener('click', () => {
            const printContent = document.getElementById('printableContent').cloneNode(true);
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>${escapeHtml(document.getElementById('topic').value)} - Lesson Plan</title>
                    <meta charset="UTF-8">
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        table { border-collapse: collapse; width: 100%; margin: 20px 0; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                    </style>
                </head>
                <body>${printContent.innerHTML}</body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
            showToast('📄 PDF dialog opened - Choose "Save as PDF"');
        });
    </script>
</body>
</html>