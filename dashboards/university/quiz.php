<?php
session_start();
require_once __DIR__ . '/../../config/config.php';

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../../login.php");
    exit();
}

// Check if user is university level
if(!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'university'){
    header("Location: ../secondary/dashboard.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'University Student';
$userId = $_SESSION['user_id'];
$firstName = explode(' ', $fullname)[0];
$initials = strtoupper(substr($fullname, 0, 1));

// Get user's course from database
$userCourse = '';
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT course_name FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userCourse = $stmt->fetchColumn() ?: 'General Studies';
} catch (Exception $e) {
    error_log("Error fetching course: " . $e->getMessage());
    $userCourse = 'General Studies';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>University Quiz Generator | AI-Powered Assessment</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-light); }
        
        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            padding: 12px 0;
            border-bottom: 1px solid var(--border);
        }
        
        .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .logo-icon {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .logo-text {
            font-size: 1.3rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        
        .badge {
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .avatar {
            width: 42px;
            height: 42px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
        }
        
        .hero-section {
            text-align: center;
            margin: 40px 0 30px;
        }
        
        .hero-section h1 {
            font-size: 2rem;
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        .hero-section p {
            color: var(--text-soft);
        }
        
        .settings-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 30px;
            box-shadow: var(--shadow);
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
        
        .setting-group label {
            font-weight: 600;
            color: var(--text-soft);
            font-size: 0.85rem;
        }
        
        .setting-group input, .setting-group select {
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 0.9rem;
            transition: all 0.2s;
        }
        
        .setting-group input:focus, .setting-group select:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .generate-btn {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 30px;
            transition: all 0.3s;
        }
        
        .generate-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        .generate-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .quiz-container { display: none; }
        
        .quiz-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: var(--shadow);
            border-left: 5px solid var(--primary);
        }
        
        .question-text {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--primary);
            line-height: 1.5;
        }
        
        .options-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 20px;
        }
        
        .option-label {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            background: var(--bg-light);
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .option-label:hover {
            background: rgba(15, 71, 175, 0.1);
        }
        
        .option-label input {
            width: 18px;
            height: 18px;
            accent-color: var(--primary);
            cursor: pointer;
        }
        
        .explanation-box {
            background: #e0e7ff;
            padding: 12px 16px;
            border-radius: 12px;
            margin-top: 15px;
            font-size: 0.85rem;
            color: #4338ca;
            display: none;
        }
        
        .explanation-box.show {
            display: block;
        }
        
        .submit-btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
            transition: all 0.3s;
        }
        
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }
        
        .results-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 30px;
            margin-top: 30px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .score-circle {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 20px auto;
        }
        
        .score-number {
            font-size: 48px;
            font-weight: 700;
            color: white;
        }
        
        .result-feedback {
            text-align: left;
            margin-top: 20px;
            padding: 20px;
            background: var(--bg-light);
            border-radius: 16px;
            line-height: 1.7;
        }
        
        .loading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 60px;
        }
        
        .spinner {
            width: 30px;
            height: 30px;
            border: 3px solid var(--border);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: white;
            border-left: 4px solid var(--primary);
            border-radius: 12px;
            padding: 12px 20px;
            box-shadow: var(--shadow-lg);
            z-index: 1100;
            animation: slideRight 0.3s ease;
        }
        
        @keyframes slideRight {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--primary);
            text-decoration: none;
            margin: 20px 0;
            font-weight: 500;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        @media (max-width: 768px) {
            .container { padding: 0 16px; }
            .hero-section h1 { font-size: 1.5rem; }
            .settings-grid { grid-template-columns: 1fr; }
            .quiz-card { padding: 16px; }
        }
    </style>
</head>
<body>
<div class="dashboard-header">
    <div class="container header-content">
        <a href="dashboard.php" class="logo">
            <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
            <span class="logo-text">ZEST SSD</span>
            <span class="badge">University</span>
        </a>
        <div class="avatar"><?php echo $initials; ?></div>
    </div>
</div>

<div class="container">
    <a href="dashboard.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    
    <div class="hero-section">
        <h1><i class="fas fa-graduation-cap"></i> University-Level Quiz Generator</h1>
        <p>Generate academic quizzes with Bloom's Taxonomy questions for deeper learning</p>
    </div>
    
    <div class="settings-card">
        <div class="settings-grid">
            <div class="setting-group">
                <label><i class="fas fa-book"></i> Subject / Course</label>
                <input type="text" id="topic" placeholder="e.g., Advanced Database Systems, Quantum Mechanics" value="<?php echo htmlspecialchars($userCourse ?: 'Computer Science'); ?>">
            </div>
            <div class="setting-group">
                <label><i class="fas fa-layer-group"></i> Number of Questions</label>
                <select id="numQuestions">
                    <option value="5">5 Questions</option>
                    <option value="10" selected>10 Questions</option>
                    <option value="15">15 Questions</option>
                    <option value="20">20 Questions</option>
                </select>
            </div>
            <div class="setting-group">
                <label><i class="fas fa-chart-line"></i> Difficulty Level</label>
                <select id="difficulty">
                    <option value="Introductory">Introductory (100-200 level)</option>
                    <option value="Intermediate" selected>Intermediate (300 level)</option>
                    <option value="Advanced">Advanced (400+ level)</option>
                    <option value="Graduate">Graduate Level</option>
                </select>
            </div>
            <div class="setting-group">
                <label><i class="fas fa-brain"></i> Bloom's Level</label>
                <select id="bloomLevel">
                    <option value="all">All Levels</option>
                    <option value="remember">Remember/Understand</option>
                    <option value="apply">Apply/Analyze</option>
                    <option value="evaluate">Evaluate/Create</option>
                </select>
            </div>
        </div>
    </div>
    
    <div style="text-align: center;">
        <button class="generate-btn" id="generateBtn" onclick="generateQuiz()">
            <i class="fas fa-magic"></i> Generate University Quiz
        </button>
    </div>
    
    <div id="quizContainer" class="quiz-container"></div>
</div>

<script>
let currentQuizData = null;
let userAnswers = {};
let explanations = {};

function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i> ${message}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

async function generateQuiz() {
    const topic = document.getElementById('topic').value.trim();
    const numQuestions = parseInt(document.getElementById('numQuestions').value);
    const difficulty = document.getElementById('difficulty').value;
    const bloomLevel = document.getElementById('bloomLevel').value;
    
    if (topic === "") {
        showToast("Please enter a subject or course name", "error");
        return;
    }
    
    const quizContainer = document.getElementById('quizContainer');
    const generateBtn = document.getElementById('generateBtn');
    
    quizContainer.style.display = 'block';
    quizContainer.innerHTML = `<div class="loading"><div class="spinner"></div><span>🤖 AI Professor is generating ${difficulty} level questions about "${topic}"...</span></div>`;
    
    generateBtn.disabled = true;
    generateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
    
    try {
        // ✅ Using the same API pattern as chat_api.php
        const response = await fetch('quiz_api.php', {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ 
                topic: topic, 
                numQuestions: numQuestions, 
                difficulty: difficulty,
                bloomLevel: bloomLevel,
                level: 'university'
            })
        });
        
        const data = await response.json();
        
        if (data.success && data.quiz && data.quiz.length > 0) {
            currentQuizData = data.quiz;
            userAnswers = {};
            explanations = {};
            displayQuiz(data.quiz);
            showToast(`✅ ${numQuestions} university-level questions generated!`, 'success');
        } else {
            showToast(`❌ ${data.error || 'Could not generate quiz'}`, 'error');
            quizContainer.innerHTML = '<div class="results-card"><p>Failed to generate quiz. Please try again.</p></div>';
        }
    } catch(error) {
        console.error("Quiz Error:", error);
        showToast(`❌ Error: ${error.message}`, 'error');
        quizContainer.innerHTML = '<div class="results-card"><p>Connection error. Please try again.</p></div>';
    } finally {
        generateBtn.disabled = false;
        generateBtn.innerHTML = '<i class="fas fa-magic"></i> Generate University Quiz';
    }
}

function displayQuiz(quizData) {
    const quizContainer = document.getElementById('quizContainer');
    let html = '';
    
    quizData.forEach((item, index) => {
        const options = item.options || [];
        html += `
            <div class="quiz-card" data-qid="${index}">
                <div class="question-text">
                    <span style="background: var(--primary); color: white; padding: 2px 10px; border-radius: 20px; font-size: 0.75rem; margin-right: 10px;">
                        Q${index + 1} | ${item.bloomLevel || 'Analysis'}
                    </span>
                    ${escapeHtml(item.question)}
                </div>
                <div class="options-list">
                    ${options.map((opt, optIndex) => {
                        const letter = String.fromCharCode(65 + optIndex);
                        return `
                            <label class="option-label">
                                <input type="radio" name="q${index}" value="${letter}" onchange="saveAnswer(${index}, '${letter}', '${escapeJs(item.explanation || '')}')">
                                <span><strong>${letter}.</strong> ${escapeHtml(opt)}</span>
                            </label>
                        `;
                    }).join('')}
                </div>
                <div class="explanation-box" id="explanation${index}"></div>
            </div>
        `;
    });
    
    html += `<button class="submit-btn" onclick="submitQuiz()"><i class="fas fa-check-circle"></i> Submit Answers</button>`;
    quizContainer.innerHTML = html;
}

function saveAnswer(questionIndex, answer, explanation) {
    userAnswers[questionIndex] = answer;
    explanations[questionIndex] = explanation;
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
    let detailedResults = [];
    
    for (let i = 0; i < totalQuestions; i++) {
        const isCorrect = userAnswers[i] === currentQuizData[i].correct;
        if (isCorrect) score++;
        
        detailedResults.push({
            question: currentQuizData[i].question,
            userAnswer: userAnswers[i],
            correctAnswer: currentQuizData[i].correct,
            correctAnswerText: currentQuizData[i].options[currentQuizData[i].correct.charCodeAt(0) - 65],
            isCorrect: isCorrect,
            explanation: currentQuizData[i].explanation || 'No explanation provided.'
        });
        
        // Show explanation for each question
        const explanationBox = document.getElementById(`explanation${i}`);
        if (explanationBox) {
            explanationBox.innerHTML = `
                <strong>${isCorrect ? '✅ Correct!' : '❌ Incorrect'}</strong><br>
                <strong>Correct answer:</strong> ${currentQuizData[i].options[currentQuizData[i].correct.charCodeAt(0) - 65]}<br>
                <strong>Explanation:</strong> ${currentQuizData[i].explanation || 'Review the material for this topic.'}
            `;
            explanationBox.classList.add('show');
        }
    }
    
    const percentage = (score / totalQuestions) * 100;
    let gradeMessage = '';
    let gradeColor = '';
    
    if (percentage >= 90) {
        gradeMessage = "Excellent! Mastery level achieved! 🎓";
        gradeColor = '#10b981';
    } else if (percentage >= 75) {
        gradeMessage = "Very Good! Strong understanding demonstrated 👍";
        gradeColor = '#3b82f6';
    } else if (percentage >= 60) {
        gradeMessage = "Good! Keep reviewing the material 📚";
        gradeColor = '#f59e0b';
    } else if (percentage >= 45) {
        gradeMessage = "Satisfactory. Focus on weak areas for improvement 💪";
        gradeColor = '#ea580c';
    } else {
        gradeMessage = "Needs Improvement. Consider additional study sessions 📖";
        gradeColor = '#dc2626';
    }
    
    const quizContainer = document.getElementById('quizContainer');
    quizContainer.innerHTML = `
        <div class="results-card">
            <h2>📊 Quiz Results</h2>
            <div class="score-circle" style="background: linear-gradient(135deg, ${gradeColor}, ${gradeColor}cc);">
                <div class="score-number">${score}/${totalQuestions}</div>
            </div>
            <div style="font-size: 2rem; font-weight: 700; color: ${gradeColor};">${percentage}%</div>
            <div style="font-size: 1.1rem; margin: 10px 0;">${gradeMessage}</div>
            <div class="result-feedback">
                <h3>📝 Detailed Feedback</h3>
                ${detailedResults.map((result, i) => `
                    <div style="margin-bottom: 20px; padding: 15px; background: rgba(0,0,0,0.05); border-radius: 12px;">
                        <strong>Q${i + 1}:</strong> ${escapeHtml(result.question)}<br>
                        <span style="color: ${result.isCorrect ? '#10b981' : '#dc2626'}">
                            ${result.isCorrect ? '✅' : '❌'} Your answer: ${result.userAnswer}
                        </span><br>
                        <strong>Correct answer:</strong> ${escapeHtml(result.correctAnswerText)}<br>
                        <strong>Explanation:</strong> ${escapeHtml(result.explanation)}
                    </div>
                `).join('')}
            </div>
            <button class="generate-btn" onclick="location.reload()" style="margin-top: 20px;">
                <i class="fas fa-redo"></i> Take New Quiz
            </button>
        </div>
    `;
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function escapeJs(str) {
    if (!str) return '';
    return str.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
}
</script>
</body>
</html>