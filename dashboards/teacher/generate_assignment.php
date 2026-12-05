<?php
// ============================================
// AI ASSIGNMENT GENERATOR - DEEPSEEK API
// ============================================

ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();

// Correct path for InfinityFree
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

// Check if this is an API request (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    // Security check
    if(!isset($_SESSION['user_id'])){
        echo json_encode([
            'success' => false,
            'message' => 'Please login first'
        ]);
        exit();
    }
    
    // Get JSON data
    $data = json_decode(file_get_contents("php://input"), true);
    
    if(!$data){
        echo json_encode([
            'success' => false,
            'message' => 'Invalid request data'
        ]);
        exit();
    }
    
    // Inputs
    $topic = trim($data['topic'] ?? '');
    $grade = trim($data['grade'] ?? 'Grade 7');
    $due_date = trim($data['due_date'] ?? '');
    $type = trim($data['type'] ?? 'essay');
    $instructions = trim($data['instructions'] ?? '');
    
    // Validation
    if(empty($topic)){
        echo json_encode([
            'success' => false,
            'message' => 'Topic is required'
        ]);
        exit();
    }
    
    // API Configuration
    if(!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)){
        // Return mock response for testing
        $mockResponse = generateMockAssignment($topic, $grade, $due_date, $type, $instructions);
        echo json_encode([
            'success' => true,
            'reply' => $mockResponse,
            'debug' => 'Mock response - Add DeepSeek API key to config.php for real AI generation'
        ]);
        exit();
    }
    
    $apiKey = DEEPSEEK_API_KEY;
    $url = DEEPSEEK_API_URL;
    
    function generateAssignmentPrompt($topic, $grade, $due_date, $type, $instructions){
        $typeNames = [
            'essay' => 'Essay Assignment',
            'research' => 'Research Paper',
            'problem_set' => 'Problem Set',
            'project' => 'Project',
            'quiz' => 'Quiz'
        ];
        
        $assignmentType = $typeNames[$type] ?? 'Assignment';
        $dueText = $due_date ? "Due Date: " . date('F j, Y', strtotime($due_date)) : "Due Date: To be announced";
        
        $prompt = "Create a professional $assignmentType for students about '$topic'.
        
Grade Level: $grade
$dueText

Assignment Type: $type
Additional Instructions: $instructions

The assignment should include:
1. Clear title and header
2. Learning objectives
3. Detailed instructions
4. Required sections based on assignment type
5. Grading criteria or rubric (use markdown table format)
6. Submission guidelines

For essay: Include prompt, structure guidelines, and length requirements.
For research: Include topic selection, sources required, and formatting.
For problem set: Include 5-10 problems with varying difficulty.
For project: Include phases, deliverables, and timeline.
For quiz: Include 10 questions with different types.

Make it realistic, classroom-ready, and properly formatted with markdown (## for headings, - for lists, ** for bold, | for tables). Make tables responsive and well-structured.";

        return $prompt;
    }
    
    function generateMockAssignment($topic, $grade, $due_date, $type, $instructions){
        $typeNames = [
            'essay' => 'Essay Assignment',
            'research' => 'Research Paper',
            'problem_set' => 'Problem Set',
            'project' => 'Project',
            'quiz' => 'Quiz'
        ];
        
        $assignmentType = $typeNames[$type] ?? 'Assignment';
        $dueText = $due_date ? "**Due Date:** " . date('F j, Y', strtotime($due_date)) : "**Due Date:** To be announced";
        
        $response = "# 📚 $assignmentType: $topic\n\n";
        $response .= "**Grade Level:** $grade  \n";
        $response .= "$dueText  \n\n";
        $response .= "---\n\n";
        
        $response .= "## 🎯 Learning Objectives\n";
        $response .= "- Demonstrate understanding of key concepts related to **$topic**\n";
        $response .= "- Apply critical thinking skills to analyze $topic\n";
        $response .= "- Communicate ideas clearly and effectively\n\n";
        
        if($type == 'essay'){
            $response .= "## 📝 Essay Prompt\n\n";
            $response .= "Write a well-structured essay answering the following prompt:\n\n";
            $response .= "**Prompt:** Discuss the importance of $topic and its impact.\n\n";
            $response .= "### Requirements:\n";
            $response .= "- **Length:** 500-750 words\n";
            $response .= "- **Format:** Introduction, body paragraphs, conclusion\n";
            $response .= "- **Sources:** At least 2 credible sources\n\n";
        } elseif($type == 'research'){
            $response .= "## 🔬 Research Guidelines\n\n";
            $response .= "### Research Question:\n";
            $response .= "How does $topic influence the specific area of study?\n\n";
            $response .= "### Requirements:\n";
            $response .= "- **Sources:** Minimum 4 academic sources\n";
            $response .= "- **Length:** 1000-1500 words\n";
            $response .= "- **Format:** APA format (7th ed.)\n\n";
        } elseif($type == 'problem_set'){
            $response .= "## 📊 Problem Set\n\n";
            $response .= "Solve the following problems. Show all your work.\n\n";
            for($i = 1; $i <= 5; $i++){
                $response .= "**$i.** [Problem $i about $topic]\n\n";
            }
        } elseif($type == 'project'){
            $response .= "## 🎨 Project Guidelines\n\n";
            $response .= "### Deliverables:\n";
            $response .= "1. **Phase 1:** Research proposal\n";
            $response .= "2. **Phase 2:** Draft\n";
            $response .= "3. **Phase 3:** Final presentation\n\n";
        } else {
            $response .= "## 📝 Quiz: $topic\n\n";
            $response .= "**Total Points:** 50  \n";
            for($i = 1; $i <= 5; $i++){
                $response .= "$i. [Question $i about $topic]\n";
                $response .= "   a) Option A\n";
                $response .= "   b) Option B\n";
                $response .= "   c) Option C\n";
                $response .= "   d) Option D\n\n";
            }
        }
        
        $response .= "## 📋 Grading Rubric\n\n";
        $response .= "| Criteria | Excellent (90-100%) | Good (70-89%) | Needs Improvement (<70%) |\n";
        $response .= "|----------|---------------------|---------------|-------------------------|\n";
        $response .= "| Content | Comprehensive and accurate | Mostly accurate | Incomplete or inaccurate |\n";
        $response .= "| Organization | Logical and clear | Mostly organized | Disorganized |\n";
        $response .= "| Clarity | Exceptional | Clear | Unclear |\n";
        $response .= "| Effort | Outstanding | Satisfactory | Insufficient |\n\n";
        
        $response .= "## 📤 Submission Guidelines\n\n";
        $response .= "- **Format:** PDF or Word document\n";
        $response .= "- **Submit via:** LMS or in class\n\n";
        
        if(!empty($instructions)){
            $response .= "## 📌 Additional Instructions\n\n";
            $response .= "$instructions\n\n";
        }
        
        $response .= "---\n\n";
        $response .= "*Good luck!* \n";
        
        return $response;
    }
    
    $prompt = generateAssignmentPrompt($topic, $grade, $due_date, $type, $instructions);
    
    $postData = [
        "model" => "deepseek-chat",
        "messages" => [
            [
                "role" => "system",
                "content" => "You are an expert educational AI assistant. Create realistic, classroom-ready assignments with proper formatting. Be concise but thorough. Use markdown tables for rubrics."
            ],
            [
                "role" => "user",
                "content" => $prompt
            ]
        ],
        "temperature" => 0.7,
        "max_tokens" => 4000
    ];
    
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
            'message' => "API Error (HTTP $httpCode)"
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
    
    // Save to database
    if(isset($conn) && $conn){
        try{
            $conn->query("
                CREATE TABLE IF NOT EXISTS assignments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    topic VARCHAR(255),
                    grade VARCHAR(100),
                    assignment_type VARCHAR(50),
                    due_date DATE,
                    content LONGTEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            
            $stmt = $conn->prepare("
                INSERT INTO assignments (user_id, topic, grade, assignment_type, due_date, content)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $due_date_sql = !empty($due_date) ? $due_date : null;
            $stmt->bind_param("isssss", $_SESSION['user_id'], $topic, $grade, $type, $due_date_sql, $reply);
            
            if(!$stmt->execute()){
                error_log("Database insert error: " . $stmt->error);
            }
            
            $stmt->close();
        } catch(Exception $e){
            error_log("Database error: " . $e->getMessage());
        }
    }
    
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Assignment Generator - ZEST SSD</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/github-markdown-css/5.5.0/github-markdown.min.css">
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        
        /* Header */
        .header {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .back-dashboard {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 0.5rem 1.2rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .back-dashboard:hover {
            transform: translateX(-3px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        
        .logo h1 {
            color: #667eea;
            font-size: 1.5rem;
        }
        
        .logo p {
            color: #666;
            font-size: 0.8rem;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-name {
            color: #333;
            font-weight: 500;
        }
        
        .logout-btn {
            background: #fee;
            color: #c00;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        
        .logout-btn:hover {
            background: #fdd;
            transform: translateY(-1px);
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
        
        @media (max-width: 900px) {
            .container {
                grid-template-columns: 1fr;
                padding: 0 1rem;
            }
        }
        
        /* Form Panel */
        .form-panel, .result-panel {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .form-panel h2, .result-panel h2 {
            color: #333;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 3px solid #667eea;
            font-size: 1.3rem;
        }
        
        .info-box {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 0.8rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.8rem;
            color: #333;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        label {
            display: block;
            margin-bottom: 0.4rem;
            font-weight: 600;
            color: #555;
            font-size: 0.85rem;
        }
        
        input, select, textarea {
            width: 100%;
            padding: 0.6rem;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.3s;
            font-family: inherit;
        }
        
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        textarea {
            resize: vertical;
            min-height: 60px;
        }
        
        .generate-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 0.7rem;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s;
        }
        
        .generate-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .generate-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.8rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        
        .action-btn {
            flex: 1;
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .copy-btn { background: #4CAF50; color: white; }
        .copy-btn:hover { background: #45a049; transform: translateY(-2px); }
        
        .download-btn { background: #2196F3; color: white; }
        .download-btn:hover { background: #0b7dda; transform: translateY(-2px); }
        
        .print-btn { background: #FF9800; color: white; }
        .print-btn:hover { background: #e68900; transform: translateY(-2px); }
        
        .pdf-btn { background: #dc3545; color: white; }
        .pdf-btn:hover { background: #c82333; transform: translateY(-2px); }
        
        /* Result Area - Fixed for tables */
        .result-content {
            max-height: 70vh;
            overflow-y: auto;
            padding: 1rem;
            background: #fafafa;
            border-radius: 10px;
            border: 1px solid #e0e0e0;
        }
        
        .result-content .markdown-body {
            font-size: 14px;
            line-height: 1.6;
        }
        
        /* Table styling for better fit */
        .result-content .markdown-body table {
            display: block;
            width: 100%;
            overflow-x: auto;
            border-collapse: collapse;
            margin: 1rem 0;
            font-size: 13px;
        }
        
        .result-content .markdown-body table th,
        .result-content .markdown-body table td {
            border: 1px solid #dfe2e5;
            padding: 8px 12px;
            text-align: left;
            vertical-align: top;
        }
        
        .result-content .markdown-body table th {
            background: #f6f8fa;
            font-weight: 600;
        }
        
        .result-content .markdown-body table tr:nth-child(even) {
            background: #f9f9f9;
        }
        
        /* Scrollbar */
        .result-content::-webkit-scrollbar {
            width: 6px;
        }
        .result-content::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        .result-content::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 10px;
        }
        
        /* Loading */
        .loading {
            display: none;
            text-align: center;
            padding: 2rem;
        }
        
        .spinner {
            width: 40px;
            height: 40px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .error {
            background: #fee;
            border-left: 4px solid #f00;
            padding: 1rem;
            border-radius: 8px;
            color: #c00;
        }
        
        .success {
            background: #d4edda;
            border-left: 4px solid #28a745;
            padding: 0.8rem;
            border-radius: 8px;
            color: #155724;
            margin-bottom: 1rem;
            font-size: 0.85rem;
        }
        
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #333;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            z-index: 1000;
            animation: slideIn 0.3s ease;
            font-size: 0.85rem;
        }
        
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @media (max-width: 768px) {
            .action-buttons {
                flex-direction: column;
            }
            .header {
                flex-direction: column;
                text-align: center;
            }
            .header-left {
                justify-content: center;
            }
        }
        
        /* Print styles */
        @media print {
            body {
                background: white;
                padding: 0;
                margin: 0;
            }
            .header, .form-panel, .action-buttons, .back-dashboard, .logout-btn, .generate-btn, .toast {
                display: none !important;
            }
            .container {
                display: block;
                margin: 0;
                padding: 0;
            }
            .result-panel {
                box-shadow: none;
                padding: 0;
                margin: 0;
            }
            .result-content {
                max-height: none;
                overflow: visible;
            }
            .markdown-body table {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-left">
            <a href="dashboard.php" class="back-dashboard">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
            <div class="logo">
                <h1>🎓 ZEST SSD</h1>
                <p>AI Assignment Generator</p>
            </div>
        </div>
        <div class="user-info">
            <span class="user-name">Welcome, <?php echo htmlspecialchars($_SESSION['fullname'] ?? 'Teacher'); ?></span>
            <a href="../logout.php" class="logout-btn">Logout</a>
        </div>
    </div>
    
    <div class="container">
        <div class="form-panel">
            <h2>📝 Assignment Details</h2>
            
            <div class="info-box">
                <strong>💡 Tip:</strong> Be specific with your topic for better results. Example: "Photosynthesis process in plants"
            </div>
            
            <form id="generateForm">
                <div class="form-group">
                    <label for="topic">📖 Topic / Subject *</label>
                    <input type="text" id="topic" name="topic" required 
                           placeholder="e.g., Photosynthesis, Algebra, World War II" value="Photosynthesis">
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
                    <label for="type">📚 Assignment Type</label>
                    <select id="type" name="type">
                        <option value="essay">📝 Essay</option>
                        <option value="research">🔬 Research Paper</option>
                        <option value="problem_set">📊 Problem Set</option>
                        <option value="project">🎨 Project</option>
                        <option value="quiz">✅ Quiz</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="due_date">📅 Due Date</label>
                    <input type="date" id="due_date" name="due_date">
                </div>
                
                <div class="form-group">
                    <label for="instructions">📌 Additional Instructions (Optional)</label>
                    <textarea id="instructions" name="instructions" 
                              placeholder="e.g., Include group work, Focus on critical thinking, Add a rubric..."></textarea>
                </div>
                
                <button type="submit" class="generate-btn" id="generateBtn">
                    <i class="fas fa-magic"></i> Generate Assignment
                </button>
            </form>
        </div>
        
        <div class="result-panel">
            <h2>📄 Generated Assignment</h2>
            <div id="actionButtons" style="display: none;">
                <div class="action-buttons">
                    <button class="action-btn copy-btn" id="copyBtn"><i class="fas fa-copy"></i> Copy</button>
                    <button class="action-btn download-btn" id="downloadBtn"><i class="fas fa-download"></i> Text</button>
                    <button class="action-btn print-btn" id="printBtn"><i class="fas fa-print"></i> Print</button>
                    <button class="action-btn pdf-btn" id="pdfBtn"><i class="fas fa-file-pdf"></i> PDF</button>
                </div>
            </div>
            <div id="resultArea">
                <div class="info-box">
                    ✨ Ready to generate assignment! Fill in the form and click "Generate Assignment".
                </div>
            </div>
            <div class="loading" id="loading">
                <div class="spinner"></div>
                <p>🤖 AI is generating your assignment...</p>
            </div>
        </div>
    </div>
    
    <script>
        let currentContent = '';
        let currentHtmlContent = '';
        
        const form = document.getElementById('generateForm');
        const generateBtn = document.getElementById('generateBtn');
        const loading = document.getElementById('loading');
        const resultArea = document.getElementById('resultArea');
        const actionButtons = document.getElementById('actionButtons');
        
        // Set default due date to 7 days from now
        const defaultDate = new Date();
        defaultDate.setDate(defaultDate.getDate() + 7);
        document.getElementById('due_date').value = defaultDate.toISOString().split('T')[0];
        
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = {
                topic: document.getElementById('topic').value.trim(),
                grade: document.getElementById('grade').value,
                type: document.getElementById('type').value,
                due_date: document.getElementById('due_date').value,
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
                
                const result = await response.json();
                
                if(result.success) {
                    currentContent = result.reply;
                    displayResult(currentContent);
                    actionButtons.style.display = 'block';
                    if(result.debug) console.log('Debug:', result.debug);
                } else {
                    showError(result.message || 'An error occurred');
                }
            } catch(error) {
                console.error('Error:', error);
                showError('Network error: ' + error.message);
            } finally {
                generateBtn.disabled = false;
                generateBtn.innerHTML = '<i class="fas fa-magic"></i> Generate Assignment';
                loading.style.display = 'none';
            }
        });
        
        function displayResult(content) {
            marked.setOptions({ breaks: true, gfm: true });
            currentHtmlContent = marked.parse(content);
            
            resultArea.innerHTML = `
                <div class="success">
                    <strong>✅ Assignment Generated Successfully!</strong>
                </div>
                <div class="result-content markdown-body" id="printableContent">
                    ${currentHtmlContent}
                </div>
            `;
            
            // Apply additional table styling for better fit
            const tables = document.querySelectorAll('#printableContent table');
            tables.forEach(table => {
                table.style.width = '100%';
                table.style.display = 'block';
                table.style.overflowX = 'auto';
                table.style.whiteSpace = 'nowrap';
            });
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
            toast.style.background = isError ? '#f44336' : '#4CAF50';
            toast.innerHTML = `<i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i> ${message}`;
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }
        
        // Copy to clipboard
        document.getElementById('copyBtn')?.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(currentContent);
                showToast('Content copied to clipboard!');
            } catch(err) {
                const textarea = document.createElement('textarea');
                textarea.value = currentContent;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                showToast('Content copied to clipboard!');
            }
        });
        
        // Download as text
        document.getElementById('downloadBtn')?.addEventListener('click', () => {
            const topic = document.getElementById('topic').value.trim() || 'assignment';
            const type = document.getElementById('type').value;
            const filename = `${topic.replace(/[^a-z0-9]/gi, '_')}_${type}.txt`;
            
            const blob = new Blob([currentContent], { type: 'text/plain;charset=utf-8' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = filename;
            link.click();
            URL.revokeObjectURL(link.href);
            showToast('File downloaded!');
        });
        
        // Print
        document.getElementById('printBtn')?.addEventListener('click', () => {
            const printWindow = window.open('', '_blank');
            const topic = document.getElementById('topic').value.trim() || 'Assignment';
            const type = document.getElementById('type').value;
            const grade = document.getElementById('grade').value;
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>${escapeHtml(topic)} - Assignment</title>
                    <meta charset="UTF-8">
                    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/github-markdown-css/5.5.0/github-markdown.min.css">
                    <style>
                        body { padding: 40px; font-family: Arial, sans-serif; }
                        .header { text-align: center; margin-bottom: 40px; border-bottom: 2px solid #667eea; padding-bottom: 20px; }
                        .header h1 { color: #667eea; }
                        .markdown-body { max-width: 1000px; margin: 0 auto; }
                        .markdown-body table { width: 100%; border-collapse: collapse; overflow-x: auto; display: block; }
                        .markdown-body th, .markdown-body td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        .markdown-body th { background: #f5f5f5; }
                        .footer { text-align: center; margin-top: 40px; padding-top: 20px; border-top: 1px solid #ddd; font-size: 12px; color: #999; }
                        @media print { body { padding: 20px; } }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h1>${escapeHtml(topic)}</h1>
                        <p>${escapeHtml(type)} | Grade: ${escapeHtml(grade)}</p>
                    </div>
                    <div class="markdown-body">${currentHtmlContent}</div>
                    <div class="footer">Generated by ZEST SSD AI | ${new Date().toLocaleDateString()}</div>
                    <script>window.onload = () => window.print();<\/script>
                </body>
                </html>
            `);
            printWindow.document.close();
            showToast('Print window opened');
        });
        
        // Save as PDF
        document.getElementById('pdfBtn')?.addEventListener('click', async () => {
            const element = document.getElementById('printableContent');
            if (!element || !currentContent) {
                showToast('No content to save as PDF', true);
                return;
            }
            
            showToast('Generating PDF...');
            
            try {
                const topic = document.getElementById('topic').value.trim() || 'assignment';
                const type = document.getElementById('type').value;
                const filename = `${topic.replace(/[^a-z0-9]/gi, '_')}_${type}.pdf`;
                
                // Clone the content for PDF
                const cloneContent = element.cloneNode(true);
                cloneContent.style.width = '100%';
                cloneContent.style.padding = '20px';
                cloneContent.style.backgroundColor = 'white';
                cloneContent.style.fontSize = '12px';
                
                // Make tables scrollable in PDF
                const tables = cloneContent.querySelectorAll('table');
                tables.forEach(table => {
                    table.style.width = '100%';
                    table.style.borderCollapse = 'collapse';
                    table.style.fontSize = '11px';
                    const wrapper = document.createElement('div');
                    wrapper.style.overflowX = 'auto';
                    wrapper.style.width = '100%';
                    table.parentNode.insertBefore(wrapper, table);
                    wrapper.appendChild(table);
                });
                
                const wrapper = document.createElement('div');
                wrapper.style.padding = '20px';
                wrapper.style.backgroundColor = 'white';
                wrapper.style.fontFamily = 'Arial, sans-serif';
                
                // Add header
                const header = document.createElement('div');
                header.style.textAlign = 'center';
                header.style.marginBottom = '20px';
                header.style.paddingBottom = '10px';
                header.style.borderBottom = '2px solid #667eea';
                header.innerHTML = `
                    <h1 style="color:#667eea; margin:0;">${escapeHtml(topic)}</h1>
                    <p style="margin:5px 0 0; color:#666;">${escapeHtml(type)} | Grade: ${escapeHtml(document.getElementById('grade').value)}</p>
                `;
                wrapper.appendChild(header);
                wrapper.appendChild(cloneContent);
                
                // Add footer
                const footer = document.createElement('div');
                footer.style.textAlign = 'center';
                footer.style.marginTop = '20px';
                footer.style.paddingTop = '10px';
                footer.style.borderTop = '1px solid #ddd';
                footer.style.fontSize = '10px';
                footer.style.color = '#999';
                footer.innerHTML = `Generated by ZEST SSD AI | ${new Date().toLocaleDateString()}`;
                wrapper.appendChild(footer);
                
                // PDF options
                const opt = {
                    margin: [0.5, 0.5, 0.5, 0.5],
                    filename: filename,
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: { scale: 2, letterRendering: true, useCORS: true },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' }
                };
                
                // Generate PDF
                html2pdf().set(opt).from(wrapper).save();
                showToast('PDF saved successfully!');
                
            } catch(error) {
                console.error('PDF Error:', error);
                showToast('Failed to generate PDF: ' + error.message, true);
            }
        });
    </script>
</body>
</html>