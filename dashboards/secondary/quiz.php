<?php
session_start();
require_once __DIR__ . "/../../includes/config.php";

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../../login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Student';

// ============================================
// HANDLE AJAX POST REQUEST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    if(!$data){
        echo json_encode(['success' => false, 'error' => 'Invalid request data']);
        exit();
    }
    
    $topic = trim($data['topic'] ?? '');
    $numQuestions = isset($data['numQuestions']) ? (int)$data['numQuestions'] : 5;
    $difficulty = trim($data['difficulty'] ?? 'Medium');
    
    if(empty($topic)){
        echo json_encode(['success' => false, 'error' => 'Topic is required']);
        exit();
    }
    
    // Limit questions
    if($numQuestions < 1) $numQuestions = 3;
    if($numQuestions > 10) $numQuestions = 10;
    
    // Generate mock quiz (no API dependency for reliability)
    $mockQuiz = generateMockQuiz($topic, $numQuestions, $difficulty);
    echo json_encode(['success' => true, 'quiz' => $mockQuiz]);
    exit();
}

// ============================================
// MOCK QUIZ GENERATOR
// ============================================
function generateMockQuiz($topic, $numQuestions, $difficulty) {
    $topicLower = strtolower($topic);
    $quiz = [];
    
    // Photosynthesis questions
    if(strpos($topicLower, 'photosynthesis') !== false || strpos($topicLower, 'plant') !== false){
        $allQuestions = [
            ["question" => "What is the primary function of photosynthesis?", "options" => ["To produce carbon dioxide", "To convert light energy into chemical energy", "To release oxygen only", "To absorb water"], "correct" => "B", "explanation" => "Photosynthesis converts light energy into chemical energy stored in glucose."],
            ["question" => "Where does photosynthesis primarily occur in plant cells?", "options" => ["Mitochondria", "Nucleus", "Chloroplasts", "Vacuoles"], "correct" => "C", "explanation" => "Chloroplasts contain chlorophyll, the green pigment that captures light energy."],
            ["question" => "Which gas is released as a byproduct of photosynthesis?", "options" => ["Carbon dioxide (CO₂)", "Oxygen (O₂)", "Nitrogen (N₂)", "Hydrogen (H₂)"], "correct" => "B", "explanation" => "Plants release oxygen (O₂) as a waste product during photosynthesis."],
            ["question" => "What is the chemical equation for photosynthesis?", "options" => ["6CO₂ + 6H₂O → C₆H₁₂O₆ + 6O₂", "C₆H₁₂O₆ + 6O₂ → 6CO₂ + 6H₂O", "CO₂ + H₂O → Glucose", "6O₂ + C₆H₁₂O₆ → 6CO₂"], "correct" => "A", "explanation" => "The correct equation is 6CO₂ + 6H₂O + Light energy → C₆H₁₂O₆ + 6O₂."],
            ["question" => "What pigment captures light energy in plants?", "options" => ["Carotene", "Chlorophyll", "Xanthophyll", "Anthocyanin"], "correct" => "B", "explanation" => "Chlorophyll gives plants their green color and captures light energy for photosynthesis."]
        ];
        $quiz = array_slice($allQuestions, 0, $numQuestions);
    }
    // Algebra/Math questions
    elseif(strpos($topicLower, 'algebra') !== false || strpos($topicLower, 'math') !== false || strpos($topicLower, 'equation') !== false){
        $allQuestions = [
            ["question" => "Solve for x: 3x + 5 = 20", "options" => ["x = 3", "x = 5", "x = 7", "x = 10"], "correct" => "B", "explanation" => "3x + 5 = 20 → 3x = 15 → x = 5"],
            ["question" => "What is the slope of the line y = 3x - 2?", "options" => ["-2", "2", "3", "-3"], "correct" => "C", "explanation" => "In y = mx + b, m represents the slope. Here m = 3."],
            ["question" => "Solve: 2(x - 3) = 8", "options" => ["x = 4", "x = 5", "x = 6", "x = 7"], "correct" => "D", "explanation" => "2(x - 3) = 8 → 2x - 6 = 8 → 2x = 14 → x = 7"],
            ["question" => "What is the y-intercept of y = -4x + 7?", "options" => ["-4", "4", "7", "-7"], "correct" => "C", "explanation" => "In y = mx + b, b is the y-intercept. Here b = 7."],
            ["question" => "Solve: 2x² - 8 = 0", "options" => ["x = ±2", "x = ±4", "x = 2", "x = -2"], "correct" => "A", "explanation" => "2x² - 8 = 0 → 2x² = 8 → x² = 4 → x = ±2"]
        ];
        $quiz = array_slice($allQuestions, 0, $numQuestions);
    }
    // Physics questions
    elseif(strpos($topicLower, 'physics') !== false || strpos($topicLower, 'newton') !== false){
        $allQuestions = [
            ["question" => "Newton's First Law of Motion is also known as:", "options" => ["Law of Acceleration", "Law of Inertia", "Action-Reaction Law", "Gravity Law"], "correct" => "B", "explanation" => "Newton's First Law states objects stay at rest or in motion unless acted upon by an external force (inertia)."],
            ["question" => "What is the formula for force?", "options" => ["F = m × a", "F = m / a", "F = m + a", "F = m - a"], "correct" => "A", "explanation" => "Force equals mass times acceleration (F = ma)."],
            ["question" => "What is the unit of force?", "options" => ["Joule", "Watt", "Newton", "Pascal"], "correct" => "C", "explanation" => "The Newton (N) is the SI unit of force."]
        ];
        $quiz = array_slice($allQuestions, 0, $numQuestions);
    }
    // History questions
    elseif(strpos($topicLower, 'history') !== false || strpos($topicLower, 'world war') !== false){
        $allQuestions = [
            ["question" => "When did World War II begin?", "options" => ["1914", "1939", "1941", "1945"], "correct" => "B", "explanation" => "World War II began on September 1, 1939, when Germany invaded Poland."],
            ["question" => "Who was the leader of Nazi Germany during World War II?", "options" => ["Winston Churchill", "Joseph Stalin", "Adolf Hitler", "Franklin Roosevelt"], "correct" => "C", "explanation" => "Adolf Hitler was the Führer of Nazi Germany from 1934 to 1945."],
            ["question" => "What event prompted the United States to enter World War II?", "options" => ["D-Day", "Battle of Britain", "Pearl Harbor", "Invasion of Poland"], "correct" => "C", "explanation" => "The Japanese attack on Pearl Harbor on December 7, 1941, led to the US entering WWII."]
        ];
        $quiz = array_slice($allQuestions, 0, $numQuestions);
    }
    
    // If no specific questions, generate generic ones
    if(empty($quiz)){
        for($i = 1; $i <= $numQuestions; $i++){
            $quiz[] = [
                "question" => "What is a key concept to understand about " . ucfirst($topic) . "?",
                "options" => ["The fundamental principles of " . $topic, "The historical background of " . $topic, "The practical applications of " . $topic, "All of the above"],
                "correct" => "D",
                "explanation" => "Understanding " . $topic . " involves grasping its principles, history, and real-world applications."
            ];
        }
    }
    
    return array_slice($quiz, 0, $numQuestions);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Quiz Generator | EduAI</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #0a0f1e 100%);
            color: #e2e8f0;
            min-height: 100vh;
        }
        .header {
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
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
        .header h2 {
            font-size: 28px;
            background: linear-gradient(135deg, #60a5fa, #c084fc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .header h2::before { content: '🎯'; background: none; color: #60a5fa; }
        .profile-badge {
            display: flex;
            align-items: center;
            gap: 12px;
            background: rgba(255, 255, 255, 0.05);
            padding: 6px 16px 6px 20px;
            border-radius: 50px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .profile-circle {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, #2563eb, #1e40af);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 16px;
        }
        .container { max-width: 1200px; margin: 0 auto; padding: 40px 24px; }
        .hero-section { text-align: center; margin-bottom: 40px; }
        .hero-section h1 { font-size: 36px; background: linear-gradient(135deg, #60a5fa, #a78bfa); -webkit-background-clip: text; background-clip: text; color: transparent; margin-bottom: 12px; }
        .hero-section p { color: #94a3b8; font-size: 16px; }
        .settings-card {
            background: rgba(255, 255, 255, 0.04);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 24px;
            padding: 24px;
            margin-bottom: 30px;
        }
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        .setting-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .setting-group label { font-size: 13px; color: #94a3b8; font-weight: 500; }
        .setting-group input, .setting-group select {
            padding: 12px 16px;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            font-size: 14px;
        }
        .generate-btn {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 40px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 30px;
            transition: all 0.3s;
        }
        .generate-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(37,99,235,0.4); }
        .generate-btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .quiz-container { display: none; }
        .quiz-card {
            background: rgba(255, 255, 255, 0.04);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 24px;
            padding: 24px;
            margin-bottom: 20px;
        }
        .question-text { font-size: 18px; font-weight: 600; margin-bottom: 16px; color: #60a5fa; }
        .options-list { display: flex; flex-direction: column; gap: 12px; margin-bottom: 20px; }
        .option-label {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 16px;
            background: rgba(255, 255, 255, 0.03);
            border-radius: 12px;
            cursor: pointer;
        }
        .option-label:hover { background: rgba(37,99,235,0.15); }
        .option-label input { width: 18px; height: 18px; accent-color: #2563eb; cursor: pointer; }
        .submit-btn {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 40px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 10px;
        }
        .submit-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(16,185,129,0.4); }
        .results-card {
            background: rgba(255, 255, 255, 0.04);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 24px;
            padding: 30px;
            margin-top: 30px;
            text-align: center;
        }
        .score-circle {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 20px auto;
        }
        .score-number { font-size: 48px; font-weight: 700; color: white; }
        .result-feedback { white-space: pre-wrap; line-height: 1.6; text-align: left; }
        .loading { display: flex; align-items: center; justify-content: center; gap: 12px; padding: 60px; }
        .spinner {
            width: 30px;
            height: 30px;
            border: 3px solid rgba(255,255,255,0.3);
            border-top-color: #2563eb;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #1e293b;
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 12px;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 1100;
            animation: slideRight 0.3s ease;
        }
        .toast.success { border-left: 3px solid #10b981; }
        .toast.error { border-left: 3px solid #ef4444; }
        @keyframes slideRight {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @media (max-width: 768px) {
            .container { padding: 24px 20px; }
            .hero-section h1 { font-size: 28px; }
            .settings-grid { grid-template-columns: 1fr; }
            .quiz-card { padding: 16px; }
            .question-text { font-size: 16px; }
        }
    </style>
</head>
<body>

<div class="header">
    <h2>AI Quiz Generator</h2>
    <div class="profile-badge">
        <span><?php echo htmlspecialchars($fullname); ?></span>
        <div class="profile-circle"><?php echo strtoupper(substr($fullname, 0, 1)); ?></div>
    </div>
</div>

<div class="container">
    <div class="hero-section">
        <h1>🎯 AI Quiz Generator</h1>
        <p>Generate custom quizzes on any topic and test your knowledge</p>
    </div>

    <div class="settings-card">
        <div class="settings-grid">
            <div class="setting-group">
                <label>📖 Topic / Subject</label>
                <input type="text" id="topic" placeholder="e.g., Photosynthesis, Algebra, World War II" value="Photosynthesis">
            </div>
            <div class="setting-group">
                <label>📊 Number of Questions</label>
                <select id="numQuestions">
                    <option value="3">3 Questions</option>
                    <option value="5" selected>5 Questions</option>
                    <option value="10">10 Questions</option>
                </select>
            </div>
            <div class="setting-group">
                <label>🎓 Difficulty Level</label>
                <select id="difficulty">
                    <option value="Easy">Easy</option>
                    <option value="Medium" selected>Medium</option>
                    <option value="Hard">Hard</option>
                </select>
            </div>
        </div>
    </div>

    <button class="generate-btn" id="generateBtn" onclick="generateQuiz()">
        🤖 Generate Quiz
    </button>

    <div id="quizContainer" class="quiz-container"></div>
</div>

<script>
let currentQuizData = null;
let userAnswers = {};

function showToast(message, type) {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `<span>${type === 'success' ? '✅' : '❌'}</span><span>${message}</span>`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

async function generateQuiz() {
    const topic = document.getElementById('topic').value.trim();
    const numQuestions = parseInt(document.getElementById('numQuestions').value);
    const difficulty = document.getElementById('difficulty').value;
    
    if (topic === "") {
        showToast("Please enter a topic", "error");
        return;
    }
    
    const quizContainer = document.getElementById('quizContainer');
    const generateBtn = document.getElementById('generateBtn');
    
    quizContainer.style.display = 'block';
    quizContainer.innerHTML = `<div class="loading"><div class="spinner"></div><span>🤖 Generating ${numQuestions} ${difficulty} questions about "${topic}"...</span></div>`;
    
    generateBtn.disabled = true;
    generateBtn.innerHTML = '⏳ Generating...';
    
    try {
        let response = await fetch(window.location.href, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ topic: topic, numQuestions: numQuestions, difficulty: difficulty })
        });
        
        let data = await response.json();
        
        if (data.success && data.quiz && data.quiz.length > 0) {
            currentQuizData = data.quiz;
            userAnswers = {};
            displayQuiz(data.quiz);
            showToast(`✅ Quiz generated successfully!`, 'success');
        } else {
            showToast(`❌ ${data.error || 'Could not generate quiz'}`, 'error');
        }
    } catch(error) {
        console.error(error);
        showToast(`❌ Error: ${error.message}`, 'error');
    } finally {
        generateBtn.disabled = false;
        generateBtn.innerHTML = '🤖 Generate Quiz';
    }
}

function displayQuiz(quizData) {
    const quizContainer = document.getElementById('quizContainer');
    let html = '';
    
    quizData.forEach((item, index) => {
        const options = item.options || ['Option A', 'Option B', 'Option C', 'Option D'];
        html += `
            <div class="quiz-card">
                <div class="question-text">${index + 1}. ${escapeHtml(item.question)}</div>
                <div class="options-list">
                    ${options.map((opt, optIndex) => {
                        const letter = String.fromCharCode(65 + optIndex);
                        return `
                            <label class="option-label">
                                <input type="radio" name="q${index}" value="${letter}" onchange="saveAnswer(${index}, '${letter}')">
                                <span><strong>${letter}.</strong> ${escapeHtml(opt)}</span>
                            </label>
                        `;
                    }).join('')}
                </div>
                ${item.explanation ? `<div style="font-size: 12px; color: #64748b; margin-top: 10px; padding: 8px; background: rgba(0,0,0,0.2); border-radius: 8px;"><strong>💡 Hint:</strong> ${escapeHtml(item.explanation)}</div>` : ''}
            </div>
        `;
    });
    
    html += `<button class="submit-btn" onclick="submitQuiz()">📝 Submit Quiz</button>`;
    quizContainer.innerHTML = html;
}

function saveAnswer(questionIndex, answer) {
    userAnswers[questionIndex] = answer;
}

function submitQuiz() {
    if (!currentQuizData) {
        showToast("No quiz to submit. Generate a quiz first.", "error");
        return;
    }
    
    const totalQuestions = currentQuizData.length;
    const answeredCount = Object.keys(userAnswers).length;
    
    if (answeredCount < totalQuestions) {
        showToast(`Please answer all ${totalQuestions} questions.`, "error");
        return;
    }
    
    let score = 0;
    for (let i = 0; i < totalQuestions; i++) {
        if (userAnswers[i] === currentQuizData[i].correct) score++;
    }
    
    const percentage = (score / totalQuestions) * 100;
    let gradeColor = percentage >= 70 ? '#10b981' : (percentage >= 50 ? '#f59e0b' : '#ef4444');
    let gradeMessage = percentage >= 80 ? "Excellent!" : (percentage >= 60 ? "Good Job!" : (percentage >= 40 ? "Keep Practicing" : "Need Improvement"));
    
    let feedback = `You scored ${score}/${totalQuestions} (${percentage}%)\n\n`;
    for (let i = 0; i < totalQuestions; i++) {
        if (userAnswers[i] !== currentQuizData[i].correct) {
            const correctLetter = currentQuizData[i].correct;
            const correctIndex = correctLetter.charCodeAt(0) - 65;
            feedback += `❌ ${currentQuizData[i].question}\n   Correct: ${currentQuizData[i].options[correctIndex]}\n   ${currentQuizData[i].explanation || ''}\n\n`;
        }
    }
    
    const quizContainer = document.getElementById('quizContainer');
    quizContainer.innerHTML = `
        <div class="results-card">
            <h2>📊 Quiz Results</h2>
            <div class="score-circle" style="background: linear-gradient(135deg, ${gradeColor}, ${gradeColor}cc);">
                <div class="score-number">${score}/${totalQuestions}</div>
            </div>
            <div style="font-size: 24px; font-weight: 700;">${percentage}%</div>
            <div style="font-size: 18px; color: ${gradeColor};">${gradeMessage}</div>
            <div class="result-feedback" style="margin-top: 20px; padding: 20px; background: rgba(0,0,0,0.3); border-radius: 16px;">${feedback.replace(/\n/g, '<br>')}</div>
            <button class="generate-btn" onclick="location.reload()" style="margin-top: 20px;">🔄 Take New Quiz</button>
        </div>
    `;
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

document.getElementById('topic').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') generateQuiz();
});
</script>

</body>
</html>