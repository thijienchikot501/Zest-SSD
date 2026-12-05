<?php
// ============================================================
// practice.php - AI Practice Question Generator with Quiz Taking
// ZEST SSD E-Learning Platform
// ============================================================

session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

// ============================================================
// FIX: Use the SAME config pattern as your dashboard
// ============================================================
require_once __DIR__ . '/../../includes/config.php';

// ============================================================
// FIX: Get database connection using the SAME function
// ============================================================
$pdo = getDBConnection();

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['name'] ?? $_SESSION['fullname'] ?? 'Student';
$userEmail = $_SESSION['email'] ?? 'student@zestssd.com';

// Get user data
$profilePicture = '';
$streak = 0;
$userName = $fullname;

try {
    $stmt = $pdo->prepare("SELECT profile_picture, full_name, email, streak FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $userName = $userData['full_name'] ?? $fullname;
        $userEmail = $userData['email'] ?? $userEmail;
        $profilePicture = $userData['profile_picture'] ?? '';
        $streak = $userData['streak'] ?? 0;
    }
} catch (Exception $e) {
    error_log("Error fetching user data: " . $e->getMessage());
}

// Get student stats from practice tables
$totalQuestions = 0;
$avgScore = 0;
$totalTime = 0;
$practicePapersCount = 0;

try {
    $tablesExist = false;
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'practice_questions'");
        if ($stmt->rowCount() > 0) {
            $tablesExist = true;
        }
    } catch (Exception $e) {
        $tablesExist = false;
    }
    
    if ($tablesExist) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM practice_questions WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $practicePapersCount = $result['count'] ?? 0;
        
        $stmt = $pdo->prepare("SELECT COUNT(*) as total, AVG(percentage) as avg_score, SUM(time_taken) as total_time 
                               FROM practice_attempts WHERE user_id = ? AND status = 'completed'");
        $stmt->execute([$user_id]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($stats) {
            $totalQuestions = $stats['total'] ?? 0;
            $avgScore = round($stats['avg_score'] ?? 0, 1);
            $totalTime = $stats['total_time'] ?? 0;
        }
    }
} catch (Exception $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}

// Get saved papers
$savedPapers = [];
try {
    if ($tablesExist ?? false) {
        $stmt = $pdo->prepare("SELECT sp.*, pq.subject, pq.title, pq.questions_data, pq.number_of_questions
                               FROM saved_papers sp 
                               JOIN practice_questions pq ON sp.practice_id = pq.id 
                               WHERE sp.user_id = ? 
                               ORDER BY sp.updated_at DESC LIMIT 10");
        $stmt->execute([$user_id]);
        $savedPapers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Error fetching saved papers: " . $e->getMessage());
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$firstName = explode(' ', $userName)[0];
$initials = strtoupper(substr($firstName, 0, 1));

// Profile picture function
function getProfilePictureUrl($path) {
    if (empty($path)) {
        return '/assets/images/default-avatar.png';
    }
    
    $path = str_replace('/School/', '/', $path);
    $path = str_replace('/School/School/', '/', $path);
    
    if (strpos($path, 'uploads/') === 0) {
        return '/' . $path;
    }
    
    if (strpos($path, '/uploads/') === 0) {
        return $path;
    }
    
    if (strpos($path, '/') === false && !empty($path)) {
        return '/uploads/profiles/' . $path;
    }
    
    return '/assets/images/default-avatar.png';
}

$profilePicturePath = getProfilePictureUrl($profilePicture);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Practice Generator - ZEST SSD</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #0a0f1e 100%);
            color: #e2e8f0;
            min-height: 100vh;
        }

        /* Header */
        .header {
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            padding: 16px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .header h2 {
            font-size: 24px;
            background: linear-gradient(135deg, #60a5fa, #c084fc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .back-btn {
            color: #94a3b8;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.08);
            transition: all 0.2s;
            font-size: 14px;
        }

        .back-btn:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }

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

        /* Container */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 24px;
        }

        /* Stats */
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 16px;
            text-align: center;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: rgba(37, 99, 235, 0.4);
            box-shadow: 0 10px 30px rgba(37, 99, 235, 0.15);
        }

        .stat-number {
            font-size: 28px;
            font-weight: 700;
            background: linear-gradient(135deg, #60a5fa, #a78bfa);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .stat-label {
            font-size: 12px;
            color: #94a3b8;
            margin-top: 4px;
        }

        /* Cards */
        .card {
            background: rgba(255, 255, 255, 0.04);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 20px;
            overflow: hidden;
            margin-bottom: 24px;
        }

        .card-header {
            padding: 16px 24px;
            background: rgba(0, 0, 0, 0.2);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .card-header h3 {
            font-size: 18px;
            font-weight: 500;
        }

        .card-body {
            padding: 24px;
        }

        /* Form */
        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            color: #cbd5e1;
            font-size: 14px;
        }

        .form-group label .required {
            color: #ef4444;
        }

        .form-control {
            width: 100%;
            padding: 10px 14px;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            color: white;
            font-size: 14px;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .form-control:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
        }

        .form-control::placeholder {
            color: #64748b;
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2394a3b8' d='M6 8L1 3h10z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            padding-right: 36px;
            cursor: pointer;
        }

        select.form-control option {
            background: #1e293b;
            color: white;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 60px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        /* Buttons */
        .btn {
            padding: 10px 24px;
            border: none;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: inherit;
        }

        .btn-primary {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: white;
        }

        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.4);
        }

        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: #cbd5e1;
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-2px);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .btn-success:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .btn-danger:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.4);
        }

        .button-group {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            padding: 0 24px 24px 24px;
        }

        /* Quiz Taking Interface */
        .quiz-container {
            display: none;
            animation: fadeIn 0.5s ease;
        }

        .quiz-container.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .quiz-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            padding: 16px 24px;
            background: rgba(0, 0, 0, 0.2);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 0;
        }

        .quiz-progress {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .quiz-progress .progress-bar {
            width: 200px;
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }

        .quiz-progress .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #2563eb, #60a5fa);
            border-radius: 3px;
            transition: width 0.3s ease;
        }

        .quiz-timer {
            font-size: 18px;
            font-weight: 600;
            color: #60a5fa;
        }

        .quiz-timer.warning {
            color: #ef4444;
            animation: pulse 1s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        .question-container {
            padding: 24px;
        }

        .question-number {
            font-size: 14px;
            color: #94a3b8;
            margin-bottom: 8px;
        }

        .question-text {
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .question-text .blank {
            display: inline-block;
            min-width: 120px;
            border-bottom: 2px solid #2563eb;
            padding: 0 8px;
            color: #60a5fa;
        }

        .options-grid {
            display: grid;
            gap: 10px;
        }

        .option-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            background: rgba(255, 255, 255, 0.03);
            border: 2px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .option-item:hover {
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(37, 99, 235, 0.3);
        }

        .option-item.selected {
            border-color: #2563eb;
            background: rgba(37, 99, 235, 0.1);
        }

        .option-item.correct {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.1);
        }

        .option-item.wrong {
            border-color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
        }

        .option-item input[type="radio"],
        .option-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #2563eb;
            cursor: pointer;
        }

        .option-label {
            flex: 1;
            cursor: pointer;
        }

        .option-letter {
            font-weight: 600;
            color: #94a3b8;
            min-width: 24px;
        }

        .explanation-box {
            margin-top: 16px;
            padding: 16px;
            background: rgba(16, 185, 129, 0.05);
            border: 1px solid rgba(16, 185, 129, 0.2);
            border-radius: 12px;
            display: none;
        }

        .explanation-box.show {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        .explanation-box .correct-answer {
            color: #10b981;
            font-weight: 600;
        }

        .explanation-box .wrong-answer {
            color: #ef4444;
            font-weight: 600;
        }

        .question-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 16px 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
        }

        .question-dots {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .question-dot {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, 0.1);
            background: transparent;
            color: #94a3b8;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .question-dot:hover {
            border-color: rgba(37, 99, 235, 0.5);
            color: white;
        }

        .question-dot.active {
            border-color: #2563eb;
            background: rgba(37, 99, 235, 0.2);
            color: white;
        }

        .question-dot.answered {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .question-dot.review {
            border-color: #f59e0b;
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
        }

        /* Results */
        .results-container {
            display: none;
            animation: fadeIn 0.5s ease;
        }

        .results-container.active {
            display: block;
        }

        .results-summary {
            text-align: center;
            padding: 30px;
        }

        .score-circle {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 36px;
            font-weight: 700;
            background: rgba(37, 99, 235, 0.1);
            border: 4px solid #2563eb;
        }

        .score-circle.pass {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .score-circle.fail {
            border-color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
        }

        .result-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 16px;
            margin: 20px 0;
        }

        .result-stat {
            background: rgba(255, 255, 255, 0.03);
            padding: 16px;
            border-radius: 12px;
            text-align: center;
        }

        .result-stat .value {
            font-size: 24px;
            font-weight: 700;
        }

        .result-stat .label {
            font-size: 12px;
            color: #94a3b8;
            margin-top: 4px;
        }

        .result-stat .value.correct-color { color: #10b981; }
        .result-stat .value.wrong-color { color: #ef4444; }
        .result-stat .value.time-color { color: #60a5fa; }

        /* Result questions review */
        .result-question {
            padding: 16px;
            margin-bottom: 12px;
            background: rgba(255, 255, 255, 0.02);
            border-radius: 12px;
            border-left: 3px solid #2563eb;
        }

        .result-question.correct {
            border-left-color: #10b981;
        }

        .result-question.wrong {
            border-left-color: #ef4444;
        }

        .result-question .result-answer {
            margin-top: 8px;
            font-size: 14px;
        }

        .result-question .result-answer .correct {
            color: #10b981;
        }

        .result-question .result-answer .wrong {
            color: #ef4444;
        }

        /* Toast */
        .toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 1100;
            animation: slideRight 0.3s ease;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .toast.success { border-left: 3px solid #10b981; }
        .toast.error { border-left: 3px solid #ef4444; }
        .toast.info { border-left: 3px solid #3b82f6; }

        @keyframes slideRight {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header { padding: 12px 16px; }
            .header h2 { font-size: 20px; }
            .container { padding: 16px; }
            .form-row { grid-template-columns: 1fr; }
            .stats-row { grid-template-columns: 1fr 1fr; }
            .button-group { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
            .card-body { padding: 16px; }
            .quiz-progress .progress-bar { width: 100px; }
            .question-dots { gap: 4px; }
            .question-dot { width: 28px; height: 28px; font-size: 10px; }
        }

        @media (max-width: 480px) {
            .stats-row { grid-template-columns: 1fr; }
            .header h2 { font-size: 18px; }
            .quiz-header { flex-direction: column; align-items: stretch; }
            .quiz-progress { justify-content: space-between; }
        }
    </style>
</head>
<body>

    <!-- Header -->
    <div class="header">
        <div class="header-left">
            <a href="/dashboards/secondary/dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
            <h2>🧠 AI Practice Generator</h2>
        </div>
        <div class="profile-badge">
            <span><?php echo htmlspecialchars($firstName); ?></span>
            <div class="profile-circle"><?php echo htmlspecialchars($initials); ?></div>
        </div>
    </div>

    <div class="container">
        <!-- Stats -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-number"><?php echo $practicePapersCount; ?></div>
                <div class="stat-label">Practice Papers</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalQuestions; ?></div>
                <div class="stat-label">Questions Attempted</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $avgScore; ?>%</div>
                <div class="stat-label">Average Score</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo floor($totalTime / 60); ?>m</div>
                <div class="stat-label">Time Spent</div>
            </div>
        </div>

        <!-- Generator Form -->
        <div class="card" id="generatorCard">
            <div class="card-header">
                <span>📝</span>
                <h3>Generate Practice Questions</h3>
            </div>
            
            <form id="questionForm" method="POST" action="generate_questions.php">
                <div class="card-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    
                    <!-- Subject & Curriculum -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>Subject <span class="required">*</span></label>
                            <select name="subject" class="form-control" required>
                                <option value="">Select Subject</option>
                                <option value="Mathematics">Mathematics</option>
                                <option value="English">English</option>
                                <option value="Biology">Biology</option>
                                <option value="Physics">Physics</option>
                                <option value="Chemistry">Chemistry</option>
                                <option value="History">History</option>
                                <option value="Geography">Geography</option>
                                <option value="Computer Science">Computer Science</option>
                                <option value="Business Studies">Business Studies</option>
                                <option value="Kiswahili">Kiswahili</option>
                                <option value="Religious Education">Religious Education</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Curriculum <span class="required">*</span></label>
                            <select name="curriculum" class="form-control" required>
                                <option value="">Select Curriculum</option>
                                <option value="CBC">CBC (Competency-Based)</option>
                                <option value="8-4-4">8-4-4</option>
                                <option value="IGCSE">IGCSE</option>
                                <option value="IB">International Baccalaureate</option>
                            </select>
                        </div>
                    </div>

                    <!-- Country & Class -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>Country <span class="required">*</span></label>
                            <select name="country" class="form-control" required>
                                <option value="">Select Country</option>
                                <option value="Kenya">Kenya</option>
                                <option value="Uganda">Uganda</option>
                                <option value="South Sudan">South Sudan</option>
                                <option value="Rwanda">Rwanda</option>
                                <option value="Tanzania">Tanzania</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Class Level <span class="required">*</span></label>
                            <select name="class_level" class="form-control" required>
                                <option value="">Select Class</option>
                                <option value="Grade 1">Grade 1</option>
                                <option value="Grade 2">Grade 2</option>
                                <option value="Grade 3">Grade 3</option>
                                <option value="Grade 4">Grade 4</option>
                                <option value="Grade 5">Grade 5</option>
                                <option value="Grade 6">Grade 6</option>
                                <option value="Grade 7">Grade 7</option>
                                <option value="Grade 8">Grade 8</option>
                                <option value="Grade 9">Grade 9</option>
                                <option value="Form 1">Form 1</option>
                                <option value="Form 2">Form 2</option>
                                <option value="Form 3">Form 3</option>
                                <option value="Form 4">Form 4</option>
                            </select>
                        </div>
                    </div>

                    <!-- Topic & Subtopic -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>Topic <span class="required">*</span></label>
                            <input type="text" name="topic" class="form-control" placeholder="e.g., Algebra, Grammar, Photosynthesis" required>
                        </div>
                        <div class="form-group">
                            <label>Subtopic</label>
                            <input type="text" name="subtopic" class="form-control" placeholder="e.g., Quadratic Equations, Tenses, Cell Division">
                        </div>
                    </div>

                    <!-- Question Type & Difficulty -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>Question Type <span class="required">*</span></label>
                            <select name="question_type" class="form-control" required>
                                <option value="Multiple Choice">Multiple Choice</option>
                                <option value="Structured Questions">Structured Questions</option>
                                <option value="Short Answer">Short Answer</option>
                                <option value="True or False">True or False</option>
                                <option value="Fill in the Blanks">Fill in the Blanks</option>
                                <option value="Mixed Paper">Mixed Paper</option>
                                <option value="Standard Examination Paper">Standard Examination</option>
                                <option value="Mock Examination">Mock Examination</option>
                                <option value="Past Paper Style">Past Paper Style</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Difficulty <span class="required">*</span></label>
                            <select name="difficulty" class="form-control" required>
                                <option value="Easy">Easy</option>
                                <option value="Medium" selected>Medium</option>
                                <option value="Hard">Hard</option>
                                <option value="Adaptive">Adaptive</option>
                            </select>
                        </div>
                    </div>

                    <!-- Number of Questions & Duration -->
                    <div class="form-row">
                        <div class="form-group">
                            <label>Number of Questions <span class="required">*</span></label>
                            <input type="number" name="num_questions" class="form-control" value="5" min="1" max="20" required>
                        </div>
                        <div class="form-group">
                            <label>Duration (minutes) <span class="required">*</span></label>
                            <input type="number" name="exam_duration" class="form-control" value="30" min="5" max="180" required>
                        </div>
                    </div>

                    <!-- Special Instructions -->
                    <div class="form-group">
                        <label>Special Instructions</label>
                        <textarea name="special_instructions" class="form-control" rows="2" placeholder="e.g., Include real-world examples, focus on problem-solving"></textarea>
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary" id="generateBtn">
                        <i class="fas fa-wand-magic-sparkles"></i> Generate & Start Quiz
                    </button>
                    <button type="reset" class="btn btn-secondary">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Quiz Taking Interface -->
        <div class="card quiz-container" id="quizContainer">
            <div class="quiz-header">
                <div class="quiz-progress">
                    <span id="questionCounter">Question 1 of 5</span>
                    <div class="progress-bar">
                        <div class="progress-fill" id="progressFill" style="width: 20%"></div>
                    </div>
                </div>
                <div class="quiz-timer" id="quizTimer">
                    <i class="fas fa-clock"></i> <span id="timerDisplay">30:00</span>
                </div>
            </div>
            
            <div class="question-container" id="questionContainer">
                <!-- Question will be rendered here by JavaScript -->
            </div>
            
            <div class="question-nav">
                <button class="btn btn-secondary" id="prevBtn" onclick="prevQuestion()">
                    <i class="fas fa-chevron-left"></i> Previous
                </button>
                
                <div class="question-dots" id="questionDots">
                    <!-- Dots will be rendered by JavaScript -->
                </div>
                
                <button class="btn btn-primary" id="nextBtn" onclick="nextQuestion()">
                    Next <i class="fas fa-chevron-right"></i>
                </button>
            </div>
            
            <div class="button-group" style="padding: 0 24px 24px 24px; justify-content: center;">
                <button class="btn btn-success" id="submitQuizBtn" onclick="submitQuiz()">
                    <i class="fas fa-check-circle"></i> Submit Quiz
                </button>
                <button class="btn btn-danger" id="resetQuizBtn" onclick="resetQuiz()">
                    <i class="fas fa-times-circle"></i> Reset
                </button>
            </div>
        </div>

        <!-- Results Container -->
        <div class="card results-container" id="resultsContainer">
            <div class="card-header">
                <span>📊</span>
                <h3>Quiz Results</h3>
            </div>
            <div class="card-body" id="resultsContent">
                <!-- Results will be rendered by JavaScript -->
            </div>
        </div>

        <!-- Saved Papers -->
        <?php if (!empty($savedPapers)): ?>
        <div class="card">
            <div class="card-header">
                <span>📚</span>
                <h3>Saved Papers</h3>
            </div>
            <div class="card-body">
                <?php foreach ($savedPapers as $paper): ?>
                <div class="paper-item" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; margin-bottom: 8px; background: rgba(255,255,255,0.03); border-radius: 8px; border: 1px solid rgba(255,255,255,0.05);">
                    <div class="paper-info">
                        <strong><?php echo htmlspecialchars($paper['title'] ?? 'Untitled'); ?></strong>
                        <span class="paper-meta" style="color: #94a3b8; margin-left: 10px; font-size: 13px;">
                            <?php echo htmlspecialchars($paper['subject']); ?> • 
                            <?php echo $paper['number_of_questions'] ?? 0; ?> questions
                        </span>
                    </div>
                    <div class="paper-actions" style="display: flex; gap: 8px;">
                        <button onclick="loadPaper(<?php echo $paper['practice_id']; ?>)" class="btn btn-secondary" style="padding: 4px 12px; font-size: 12px;">
                            <i class="fas fa-play"></i> Take
                        </button>
                        <button class="delete" onclick="deletePaper(<?php echo $paper['practice_id']; ?>)" style="background: none; border: none; color: #94a3b8; cursor: pointer; padding: 4px 8px; border-radius: 4px; transition: all 0.2s; font-size: 16px;">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
    // ============================================
    // GLOBAL VARIABLES
    // ============================================
    let quizData = null;
    let currentQuestionIndex = 0;
    let userAnswers = [];
    let timerInterval = null;
    let timeRemaining = 0;
    let quizSubmitted = false;

    // ============================================
    // TOAST NOTIFICATION
    // ============================================
    function showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `<span>${type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️'}</span><span>${message}</span>`;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }

    // ============================================
    // FORM SUBMISSION
    // ============================================
    document.getElementById('questionForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const form = this;
        const formData = new FormData(form);
        const generateBtn = document.getElementById('generateBtn');
        
        // Show loading
        generateBtn.disabled = true;
        generateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
        
        try {
            const response = await fetch('generate_questions.php', {
                method: 'POST',
                body: formData
            });
            
            if (!response.ok) {
                let errorMessage = `HTTP ${response.status}: ${response.statusText}`;
                try {
                    const errorData = await response.json();
                    if (errorData.message) {
                        errorMessage = errorData.message;
                    }
                } catch (e) {
                    const text = await response.text();
                    if (text.trim().startsWith('<!DOCTYPE') || text.trim().startsWith('<')) {
                        errorMessage = 'Server returned HTML instead of JSON. Check PHP error logs.';
                    } else {
                        errorMessage = text.substring(0, 200);
                    }
                }
                throw new Error(errorMessage);
            }
            
            const data = await response.json();
            
            if (data.success) {
                // Start the quiz with the generated questions
                startQuiz(data);
                showToast('✅ Questions generated successfully!', 'success');
            } else {
                showToast(data.message || 'Failed to generate questions', 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('Error: ' + error.message, 'error');
        }
        
        generateBtn.disabled = false;
        generateBtn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Generate & Start Quiz';
    });

    // ============================================
    // START QUIZ
    // ============================================
    function startQuiz(data) {
        quizData = data;
        currentQuestionIndex = 0;
        quizSubmitted = false;
        
        // Initialize user answers
        userAnswers = quizData.questions.map(() => null);
        
        // Set up timer
        timeRemaining = (quizData.exam_duration || 30) * 60;
        
        // Hide generator, show quiz
        document.getElementById('generatorCard').style.display = 'none';
        document.getElementById('quizContainer').classList.add('active');
        document.getElementById('resultsContainer').classList.remove('active');
        
        // Render quiz
        renderQuestion();
        renderDots();
        updateProgress();
        updateNavigation();
        
        // Start timer
        startTimer();
    }

    // ============================================
    // RENDER QUESTION
    // ============================================
    function renderQuestion() {
        const container = document.getElementById('questionContainer');
        const q = quizData.questions[currentQuestionIndex];
        const userAnswer = userAnswers[currentQuestionIndex];
        
        let html = `
            <div class="question-number">Question ${currentQuestionIndex + 1} of ${quizData.questions.length}</div>
            <div class="question-text">${formatQuestionText(q.text)}</div>
        `;
        
        // Render based on question type
        if (q.type === 'True or False') {
            html += `
                <div class="options-grid">
                    ${['True', 'False'].map(option => `
                        <div class="option-item ${userAnswer === option ? 'selected' : ''}" onclick="selectOption('${option}')">
                            <input type="radio" name="answer" value="${option}" ${userAnswer === option ? 'checked' : ''}>
                            <span class="option-label">${option}</span>
                        </div>
                    `).join('')}
                </div>
            `;
        } else if (q.type === 'Multiple Choice' && q.options) {
            html += `
                <div class="options-grid">
                    ${q.options.map((option, idx) => {
                        const letter = String.fromCharCode(65 + idx);
                        return `
                            <div class="option-item ${userAnswer === letter ? 'selected' : ''}" onclick="selectOption('${letter}')">
                                <input type="radio" name="answer" value="${letter}" ${userAnswer === letter ? 'checked' : ''}>
                                <span class="option-letter">${letter})</span>
                                <span class="option-label">${option.replace(/^[A-D]\)\s*/, '')}</span>
                            </div>
                        `;
                    }).join('')}
                </div>
            `;
        } else if (q.type === 'Fill in the Blanks') {
            html += `
                <div class="form-group" style="margin-top: 10px;">
                    <label>Enter your answer:</label>
                    <input type="text" class="form-control" id="fillBlankInput" 
                           placeholder="Type your answer here..." 
                           value="${userAnswer || ''}"
                           onchange="document.getElementById('fillBlankInput').value = this.value; selectOption(this.value)">
                </div>
            `;
        } else if (q.type === 'Short Answer' || q.type === 'Structured Questions') {
            html += `
                <div class="form-group" style="margin-top: 10px;">
                    <label>Enter your answer:</label>
                    <textarea class="form-control" id="shortAnswerInput" rows="4" 
                              placeholder="Type your answer here..." 
                              onchange="selectOption(this.value)">${userAnswer || ''}</textarea>
                </div>
            `;
        }
        
        // Show explanation if quiz is submitted
        if (quizSubmitted) {
            const isCorrect = q.correct && userAnswer && userAnswer.toLowerCase() === q.correct.toLowerCase();
            html += `
                <div class="explanation-box show">
                    ${isCorrect ? '<span class="correct-answer">✅ Correct!</span>' : '<span class="wrong-answer">❌ Incorrect</span>'}
                    <br><br>
                    <strong>Correct Answer:</strong> ${q.correct || 'Not specified'}
                    <br><br>
                    <strong>Explanation:</strong> ${q.explanation || 'No explanation provided'}
                </div>
            `;
        }
        
        container.innerHTML = html;
        
        // Auto-focus fill in the blank input
        if (q.type === 'Fill in the Blanks') {
            const input = document.getElementById('fillBlankInput');
            if (input) setTimeout(() => input.focus(), 100);
        }
        
        if (q.type === 'Short Answer' || q.type === 'Structured Questions') {
            const input = document.getElementById('shortAnswerInput');
            if (input) setTimeout(() => input.focus(), 100);
        }
    }

    // ============================================
    // FORMAT QUESTION TEXT (handle blanks)
    // ============================================
    function formatQuestionText(text) {
        // Replace _____ with styled blank
        return text.replace(/_____/g, '<span class="blank">_____</span>');
    }

    // ============================================
    // SELECT OPTION
    // ============================================
    function selectOption(value) {
        if (quizSubmitted) return;
        
        userAnswers[currentQuestionIndex] = value;
        renderQuestion();
        renderDots();
        updateProgress();
        updateNavigation();
    }

    // ============================================
    // NAVIGATION
    // ============================================
    function nextQuestion() {
        if (currentQuestionIndex < quizData.questions.length - 1) {
            currentQuestionIndex++;
            renderQuestion();
            renderDots();
            updateProgress();
            updateNavigation();
        }
    }

    function prevQuestion() {
        if (currentQuestionIndex > 0) {
            currentQuestionIndex--;
            renderQuestion();
            renderDots();
            updateProgress();
            updateNavigation();
        }
    }

    function goToQuestion(index) {
        if (index >= 0 && index < quizData.questions.length) {
            currentQuestionIndex = index;
            renderQuestion();
            renderDots();
            updateProgress();
            updateNavigation();
        }
    }

    // ============================================
    // UPDATE NAVIGATION
    // ============================================
    function updateNavigation() {
        document.getElementById('prevBtn').style.display = currentQuestionIndex === 0 ? 'none' : 'inline-flex';
        document.getElementById('nextBtn').style.display = currentQuestionIndex === quizData.questions.length - 1 ? 'none' : 'inline-flex';
    }

    // ============================================
    // UPDATE PROGRESS
    // ============================================
    function updateProgress() {
        const total = quizData.questions.length;
        const answered = userAnswers.filter(a => a !== null && a !== '').length;
        const progress = (answered / total) * 100;
        
        document.getElementById('progressFill').style.width = progress + '%';
        document.getElementById('questionCounter').textContent = `Question ${currentQuestionIndex + 1} of ${total}`;
    }

    // ============================================
    // RENDER DOTS
    // ============================================
    function renderDots() {
        const container = document.getElementById('questionDots');
        container.innerHTML = quizData.questions.map((q, index) => {
            const isActive = index === currentQuestionIndex;
            const isAnswered = userAnswers[index] !== null && userAnswers[index] !== '';
            let className = 'question-dot';
            if (isActive) className += ' active';
            if (isAnswered) className += ' answered';
            return `<button class="${className}" onclick="goToQuestion(${index})">${index + 1}</button>`;
        }).join('');
    }

    // ============================================
    // TIMER
    // ============================================
    function startTimer() {
        if (timerInterval) clearInterval(timerInterval);
        
        timerInterval = setInterval(() => {
            timeRemaining--;
            
            const minutes = Math.floor(timeRemaining / 60);
            const seconds = timeRemaining % 60;
            document.getElementById('timerDisplay').textContent = 
                `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
            
            // Warning when time is low
            const timerEl = document.getElementById('quizTimer');
            if (timeRemaining < 60) {
                timerEl.classList.add('warning');
            }
            
            // Auto-submit when time runs out
            if (timeRemaining <= 0) {
                clearInterval(timerInterval);
                showToast('⏰ Time is up! Submitting your quiz...', 'warning');
                setTimeout(submitQuiz, 1000);
            }
        }, 1000);
    }

    // ============================================
    // SUBMIT QUIZ
    // ============================================
    function submitQuiz() {
        if (quizSubmitted) return;
        
        // Check if all questions are answered
        const unanswered = userAnswers.filter(a => a === null || a === '').length;
        if (unanswered > 0) {
            const confirmSubmit = confirm(`You have ${unanswered} unanswered question(s). Are you sure you want to submit?`);
            if (!confirmSubmit) return;
        }
        
        quizSubmitted = true;
        clearInterval(timerInterval);
        
        // Calculate results
        const results = calculateResults();
        showResults(results);
        
        showToast('✅ Quiz submitted successfully!', 'success');
    }

    // ============================================
    // CALCULATE RESULTS
    // ============================================
    function calculateResults() {
        let correct = 0;
        let totalMarks = 0;
        let earnedMarks = 0;
        const details = [];
        
        quizData.questions.forEach((q, index) => {
            const userAnswer = userAnswers[index];
            const isCorrect = userAnswer && q.correct && 
                             userAnswer.toLowerCase() === q.correct.toLowerCase();
            
            if (isCorrect) {
                correct++;
                earnedMarks += q.marks || 2;
            }
            
            totalMarks += q.marks || 2;
            
            details.push({
                index: index,
                question: q.text,
                userAnswer: userAnswer || 'Not answered',
                correctAnswer: q.correct || 'N/A',
                isCorrect: isCorrect || false,
                marks: q.marks || 2,
                explanation: q.explanation || ''
            });
        });
        
        const percentage = totalMarks > 0 ? (earnedMarks / totalMarks) * 100 : 0;
        const timeTaken = ((quizData.exam_duration || 30) * 60) - timeRemaining;
        
        return {
            correct: correct,
            total: quizData.questions.length,
            earnedMarks: earnedMarks,
            totalMarks: totalMarks,
            percentage: Math.round(percentage),
            timeTaken: timeTaken,
            details: details,
            passed: percentage >= 50
        };
    }

    // ============================================
    // SHOW RESULTS
    // ============================================
    function showResults(results) {
        document.getElementById('quizContainer').classList.remove('active');
        document.getElementById('resultsContainer').classList.add('active');
        
        const container = document.getElementById('resultsContent');
        const passed = results.passed;
        
        let html = `
            <div class="results-summary">
                <div class="score-circle ${passed ? 'pass' : 'fail'}">
                    ${results.percentage}%
                </div>
                <h2 style="color: ${passed ? '#10b981' : '#ef4444'}; margin-bottom: 8px;">
                    ${passed ? '🎉 Passed!' : '😅 Needs Improvement'}
                </h2>
                <p style="color: #94a3b8;">${passed ? 'Great job! Keep up the good work!' : 'Keep practicing and you\'ll improve!'}</p>
                
                <div class="result-stats">
                    <div class="result-stat">
                        <div class="value correct-color">${results.correct}</div>
                        <div class="label">Correct</div>
                    </div>
                    <div class="result-stat">
                        <div class="value wrong-color">${results.total - results.correct}</div>
                        <div class="label">Incorrect</div>
                    </div>
                    <div class="result-stat">
                        <div class="value time-color">${Math.floor(results.timeTaken / 60)}m ${results.timeTaken % 60}s</div>
                        <div class="label">Time Taken</div>
                    </div>
                    <div class="result-stat">
                        <div class="value" style="color: #f59e0b;">${results.earnedMarks}/${results.totalMarks}</div>
                        <div class="label">Marks</div>
                    </div>
                </div>
            </div>
            
            <h4 style="margin: 20px 0 12px;">📋 Question Review</h4>
        `;
        
        results.details.forEach((d, index) => {
            html += `
                <div class="result-question ${d.isCorrect ? 'correct' : 'wrong'}">
                    <strong>Q${index + 1}:</strong> ${d.question}
                    <div class="result-answer">
                        <div><strong>Your Answer:</strong> ${d.userAnswer}</div>
                        <div><strong>Correct Answer:</strong> ${d.correctAnswer}</div>
                        <div style="color: ${d.isCorrect ? '#10b981' : '#ef4444'}; margin-top: 4px;">
                            ${d.isCorrect ? '✅ Correct' : '❌ Incorrect'} 
                            (${d.isCorrect ? d.marks : 0}/${d.marks} marks)
                        </div>
                        ${d.explanation ? `<div style="margin-top: 8px; font-size: 14px; color: #94a3b8;"><strong>Explanation:</strong> ${d.explanation}</div>` : ''}
                    </div>
                </div>
            `;
        });
        
        container.innerHTML = html;
        
        // Save attempt to database
        saveAttempt(results);
    }

    // ============================================
    // SAVE ATTEMPT TO DATABASE
    // ============================================
    function saveAttempt(results) {
        if (!quizData.practice_id) return;
        
        const data = {
            practice_id: quizData.practice_id,
            score: results.correct,
            total: results.total,
            percentage: results.percentage,
            time_taken: results.timeTaken,
            answers: userAnswers,
            details: results.details
        };
        
        fetch('save_attempt.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': '<?php echo $csrf_token; ?>'
            },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log('Attempt saved successfully');
            }
        })
        .catch(error => {
            console.error('Error saving attempt:', error);
        });
    }

    // ============================================
    // RESET QUIZ
    // ============================================
    function resetQuiz() {
        if (!confirm('Are you sure you want to reset the quiz? All progress will be lost.')) return;
        
        clearInterval(timerInterval);
        quizData = null;
        userAnswers = [];
        currentQuestionIndex = 0;
        quizSubmitted = false;
        
        document.getElementById('quizContainer').classList.remove('active');
        document.getElementById('resultsContainer').classList.remove('active');
        document.getElementById('generatorCard').style.display = 'block';
        
        showToast('Quiz reset', 'info');
    }

    // ============================================
    // LOAD PAPER
    // ============================================
    function loadPaper(practiceId) {
        showToast('Loading paper...', 'info');
        
        fetch(`load_practice.php?id=${practiceId}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    startQuiz(data);
                } else {
                    showToast(data.message || 'Failed to load paper', 'error');
                }
            })
            .catch(error => {
                showToast('Error loading paper', 'error');
                console.error('Error:', error);
            });
    }

    // ============================================
    // DELETE PAPER
    // ============================================
    function deletePaper(practiceId) {
        if (!confirm('Are you sure you want to delete this paper?')) return;
        
        showToast('Deleting...', 'info');
        
        fetch(`delete_practice.php?id=${practiceId}`, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': '<?php echo $csrf_token; ?>'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast('Paper deleted', 'success');
                location.reload();
            } else {
                showToast(data.message || 'Failed to delete', 'error');
            }
        })
        .catch(() => {
            showToast('An error occurred', 'error');
        });
    }

    // ============================================
    // KEYBOARD SHORTCUTS
    // ============================================
    document.addEventListener('keydown', function(e) {
        // Ctrl+Enter to submit
        if (e.ctrlKey && e.key === 'Enter') {
            e.preventDefault();
            if (document.getElementById('quizContainer').classList.contains('active')) {
                submitQuiz();
            }
        }
        
        // Arrow keys for navigation
        if (document.getElementById('quizContainer').classList.contains('active')) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                e.preventDefault();
                nextQuestion();
            }
            if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                e.preventDefault();
                prevQuestion();
            }
        }
    });
    </script>

</body>
</html>