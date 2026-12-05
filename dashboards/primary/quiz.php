<?php
session_start();
require_once __DIR__ . "/../../includes/config.php";

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../../login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Student';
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
        // Call the API endpoint
        let response = await fetch("/api/quiz_api.php", {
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
            if(data.note) console.log("Note:", data.note);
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