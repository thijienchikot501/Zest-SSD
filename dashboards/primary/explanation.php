<?php
// ============================================================
// explanation.php - AI Question Explanation Generator
// ZEST SSD E-Learning Platform
// ============================================================

session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

// Include database connection and functions
require_once '../config/database.php';
require_once '../includes/functions.php';

$user_id = $_SESSION['user_id'];
$question_id = intval($_GET['id'] ?? 0);
$attempt_id = intval($_GET['attempt_id'] ?? 0);

if ($question_id <= 0) {
    header('Location: ../dashboard.php');
    exit();
}

// Get question data
$question = getQuestionData($question_id, $user_id, $attempt_id);
if (!$question) {
    header('Location: ../dashboard.php');
    exit();
}

// Get explanation from AI or database
$explanation = generateExplanation($question);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explanation - ZEST SSD</title>
    <link rel="stylesheet" href="../css/dashboard.css">
    <link rel="stylesheet" href="css/exam.css">
    <link rel="stylesheet" href="css/results.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo-container">
                    <img src="../assets/images/logo.png" alt="ZEST SSD Logo" class="logo">
                    <span class="logo-text">ZEST SSD</span>
                </div>
            </div>
            <nav class="sidebar-nav">
                <ul class="nav-list">
                    <li class="nav-item">
                        <a href="../dashboard.php" class="nav-link">
                            <i class="fas fa-th-large"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="practice.php" class="nav-link active">
                            <i class="fas fa-brain"></i>
                            <span>AI Practice</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="../subjects.php" class="nav-link">
                            <i class="fas fa-book"></i>
                            <span>Subjects</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="../progress.php" class="nav-link">
                            <i class="fas fa-chart-line"></i>
                            <span>Progress</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <div class="sidebar-footer">
                <div class="user-profile-mini">
                    <img src="../assets/images/avatar.png" alt="User Avatar" class="user-avatar-mini">
                    <div class="user-info-mini">
                        <span class="user-name-mini"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Student'); ?></span>
                        <span class="user-role-mini">Student</span>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <header class="main-header">
                <div class="header-left">
                    <button class="sidebar-toggle" aria-label="Toggle Sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <nav aria-label="Breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="../dashboard.php">Home</a>
                            </li>
                            <li class="breadcrumb-item">
                                <a href="practice.php">AI Practice</a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page">
                                Explanation
                            </li>
                        </ol>
                    </nav>
                </div>
                <div class="header-right">
                    <button class="header-btn" onclick="window.print()" aria-label="Print">
                        <i class="fas fa-print"></i>
                    </button>
                </div>
            </header>

            <!-- Explanation Content -->
            <div class="explanation-container">
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">
                            <i class="fas fa-lightbulb"></i>
                            Question Explanation
                        </h2>
                    </div>
                    <div class="card-body">
                        <!-- Question -->
                        <div class="question-section">
                            <h3>Question</h3>
                            <div class="question-text">
                                <p><?php echo htmlspecialchars($question['question_text']); ?></p>
                                <?php if (!empty($question['options'])): ?>
                                    <ul class="options-list">
                                        <?php foreach ($question['options'] as $option): ?>
                                            <li><?php echo htmlspecialchars($option); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            <div class="question-meta">
                                <span>Subject: <?php echo htmlspecialchars($question['subject']); ?></span>
                                <span>Topic: <?php echo htmlspecialchars($question['topic']); ?></span>
                                <span>Difficulty: <?php echo htmlspecialchars($question['difficulty']); ?></span>
                            </div>
                        </div>

                        <!-- Correct Answer -->
                        <div class="answer-section">
                            <h3>Correct Answer</h3>
                            <div class="correct-answer">
                                <p><?php echo htmlspecialchars($question['correct_answer'] ?? 'Not available'); ?></p>
                            </div>
                            <?php if (!empty($question['user_answer'])): ?>
                                <div class="user-answer <?php echo $question['is_correct'] ? 'correct' : 'incorrect'; ?>">
                                    <strong>Your Answer:</strong>
                                    <p><?php echo htmlspecialchars($question['user_answer']); ?></p>
                                    <span class="result-badge <?php echo $question['is_correct'] ? 'pass' : 'fail'; ?>">
                                        <?php echo $question['is_correct'] ? '✓ Correct' : '✗ Incorrect'; ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- AI Explanation -->
                        <div class="explanation-section">
                            <h3>AI Explanation</h3>
                            <div class="explanation-content">
                                <?php echo nl2br(htmlspecialchars($explanation['explanation'] ?? 'Explanation not available')); ?>
                            </div>
                        </div>

                        <!-- Step-by-Step Working -->
                        <?php if (!empty($explanation['working'])): ?>
                            <div class="working-section">
                                <h3>Step-by-Step Working</h3>
                                <div class="working-content">
                                    <?php echo nl2br(htmlspecialchars($explanation['working'])); ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Common Mistakes -->
                        <?php if (!empty($explanation['common_mistakes'])): ?>
                            <div class="mistakes-section">
                                <h3>Common Mistakes</h3>
                                <ul class="mistakes-list">
                                    <?php foreach ($explanation['common_mistakes'] as $mistake): ?>
                                        <li><?php echo htmlspecialchars($mistake); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <!-- Extra Examples -->
                        <?php if (!empty($explanation['examples'])): ?>
                            <div class="examples-section">
                                <h3>Extra Examples</h3>
                                <?php foreach ($explanation['examples'] as $example): ?>
                                    <div class="example-item">
                                        <p><?php echo htmlspecialchars($example); ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Related Topics -->
                        <?php if (!empty($explanation['related_topics'])): ?>
                            <div class="related-section">
                                <h3>Related Topics</h3>
                                <div class="topic-tags">
                                    <?php foreach ($explanation['related_topics'] as $topic): ?>
                                        <span class="topic-tag"><?php echo htmlspecialchars($topic); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer">
                        <a href="<?php echo $_SERVER['HTTP_REFERER'] ?? 'practice.php'; ?>" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                        <a href="practice.php" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Practice More
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        document.querySelector('.sidebar-toggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
            document.body.classList.toggle('sidebar-open');
        });
    </script>
</body>
</html>

<?php
// ============================================================
// FUNCTION DEFINITIONS
// ============================================================

function getQuestionData($question_id, $user_id, $attempt_id) {
    global $conn;
    
    if ($attempt_id > 0) {
        // Get question from attempt history
        $sql = "SELECT qh.*, pq.subject, pq.topic, pq.difficulty
                FROM question_history qh
                JOIN practice_questions pq ON qh.practice_id = pq.id
                WHERE qh.id = ? AND qh.user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ii', $question_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        // Get question from question bank
        $sql = "SELECT * FROM question_bank WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ii', $question_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
    }
    
    if ($result->num_rows === 0) {
        return null;
    }
    
    $data = $result->fetch_assoc();
    
    // Parse options if JSON
    if (isset($data['options']) && is_string($data['options'])) {
        $data['options'] = json_decode($data['options'], true);
    }
    
    return $data;
}

function generateExplanation($question) {
    // In production, this would use AI to generate explanations
    // For now, generate based on question data
    
    $explanation = [
        'explanation' => '',
        'working' => '',
        'common_mistakes' => [],
        'examples' => [],
        'related_topics' => []
    ];
    
    // Generate explanation based on subject and topic
    $subject = strtolower($question['subject'] ?? '');
    
    if (strpos($subject, 'math') !== false) {
        $explanation = generateMathExplanation($question);
    } elseif (strpos($subject, 'english') !== false) {
        $explanation = generateEnglishExplanation($question);
    } elseif (strpos($subject, 'science') !== false) {
        $explanation = generateScienceExplanation($question);
    } else {
        $explanation = generateGeneralExplanation($question);
    }
    
    return $explanation;
}

function generateMathExplanation($question) {
    return [
        'explanation' => 'This is a mathematics question. To solve it, identify the key information and apply the appropriate formula or method.',
        'working' => "1. Read the question carefully\n2. Identify what is given\n3. Determine what is asked\n4. Apply the relevant formula\n5. Calculate the answer\n6. Check your work",
        'common_mistakes' => [
            'Forgetting to carry numbers',
            'Misreading the question',
            'Using the wrong formula',
            'Calculation errors'
        ],
        'examples' => [
            'Practice with similar problems',
            'Try different variations of the question'
        ],
        'related_topics' => [
            'Basic arithmetic',
            'Algebra',
            'Geometry',
            'Word problems'
        ]
    ];
}

function generateEnglishExplanation($question) {
    return [
        'explanation' => 'This is an English language question. Focus on grammar rules, vocabulary, and context.',
        'working' => "1. Read the question thoroughly\n2. Consider the context\n3. Apply grammar rules\n4. Check for consistency\n5. Review your answer",
        'common_mistakes' => [
            'Confusing similar words',
            'Incorrect grammar usage',
            'Misunderstanding context',
            'Spelling errors'
        ],
        'examples' => [
            'Practice with similar sentences',
            'Review grammar rules'
        ],
        'related_topics' => [
            'Grammar',
            'Vocabulary',
            'Comprehension',
            'Writing skills'
        ]
    ];
}

function generateScienceExplanation($question) {
    return [
        'explanation' => 'This is a science question. Apply scientific principles and knowledge to find the answer.',
        'working' => "1. Identify the scientific principle involved\n2. Recall relevant facts\n3. Apply reasoning\n4. Formulate your answer\n5. Verify with scientific knowledge",
        'common_mistakes' => [
            'Confusing scientific terms',
            'Misapplying concepts',
            'Forgetting key facts',
            'Incomplete reasoning'
        ],
        'examples' => [
            'Review similar scientific principles',
            'Practice with real-world examples'
        ],
        'related_topics' => [
            'Scientific method',
            'Key concepts',
            'Applications',
            'Research skills'
        ]
    ];
}

function generateGeneralExplanation($question) {
    return [
        'explanation' => 'Carefully analyze the question and apply your knowledge.',
        'working' => "1. Read and understand the question\n2. Identify key points\n3. Recall relevant information\n4. Organize your thoughts\n5. Write a clear answer",
        'common_mistakes' => [
            'Not reading carefully',
            'Missing key details',
            'Incomplete answers'
        ],
        'examples' => [
            'Practice with similar questions',
            'Review key concepts'
        ],
        'related_topics' => [
            'Critical thinking',
            'Analysis',
            'Problem-solving'
        ]
    ];
}
?>