<?php
// ============================================================
// practice.php - AI Practice Question Generator Main Page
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
$user_name = $_SESSION['user_name'] ?? 'Student';
$user_email = $_SESSION['user_email'] ?? '';

// Get user statistics
$stats = getUserStatistics($user_id);
$recent_activity = getRecentActivity($user_id);
$saved_papers = getSavedPapers($user_id);

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Get user settings
$settings = getUserSettings($user_id);

// Default values from settings
$default_question_count = $settings['default_question_count'] ?? 10;
$default_difficulty = $settings['default_difficulty'] ?? 'Medium';
$default_subject = $settings['default_subject'] ?? 'Mathematics';

// Handle "Generate" button click via AJAX
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Practice Generator - ZEST SSD</title>
    <meta name="description" content="AI-powered practice question generator for students">
    
    <!-- CSS -->
    <link rel="stylesheet" href="../css/dashboard.css">
    <link rel="stylesheet" href="css/practice.css">
    
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
    <!-- ============================================================
    DASHBOARD WRAPPER
    ============================================================ -->
    <div class="dashboard-wrapper">
        
        <!-- ============================================================
        SIDEBAR
        ============================================================ -->
        <aside class="sidebar" role="navigation" aria-label="Main Navigation">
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
                    <li class="nav-item">
                        <a href="../saved.php" class="nav-link">
                            <i class="fas fa-save"></i>
                            <span>Saved Papers</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="../question-bank.php" class="nav-link">
                            <i class="fas fa-database"></i>
                            <span>Question Bank</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="../recommendations.php" class="nav-link">
                            <i class="fas fa-lightbulb"></i>
                            <span>Recommendations</span>
                            <span class="badge" id="recommendation-badge">0</span>
                        </a>
                    </li>
                </ul>
            </nav>
            
            <div class="sidebar-footer">
                <div class="user-profile-mini">
                    <img src="../assets/images/avatar.png" alt="User Avatar" class="user-avatar-mini">
                    <div class="user-info-mini">
                        <span class="user-name-mini"><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="user-role-mini">Student</span>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </aside>
        
        <!-- ============================================================
        MAIN CONTENT
        ============================================================ -->
        <main class="main-content">
            
            <!-- ============================================================
            HEADER
            ============================================================ -->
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
                                Generate Questions
                            </li>
                        </ol>
                    </nav>
                </div>
                
                <div class="header-right">
                    <div class="search-container">
                        <input type="text" id="globalSearch" placeholder="Search questions, topics..." aria-label="Search">
                        <i class="fas fa-search search-icon"></i>
                    </div>
                    
                    <div class="header-actions">
                        <button class="header-btn" id="notificationBtn" aria-label="Notifications">
                            <i class="fas fa-bell"></i>
                            <span class="notification-dot"></span>
                        </button>
                        <button class="header-btn" id="settingsBtn" aria-label="Settings">
                            <i class="fas fa-cog"></i>
                        </button>
                        <div class="profile-dropdown">
                            <button class="profile-btn" aria-label="User Menu">
                                <img src="../assets/images/avatar.png" alt="User Avatar" class="user-avatar-header">
                            </button>
                            <div class="dropdown-menu" id="profileDropdown">
                                <a href="../profile.php"><i class="fas fa-user"></i> Profile</a>
                                <a href="../settings.php"><i class="fas fa-cog"></i> Settings</a>
                                <a href="../help.php"><i class="fas fa-question-circle"></i> Help</a>
                                <hr>
                                <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                            </div>
                        </div>
                    </div>
                </div>
            </header>
            
            <!-- ============================================================
            STATISTICS CARDS
            ============================================================ -->
            <section class="stats-section" aria-label="Statistics Overview">
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon" style="background: rgba(99, 102, 241, 0.15); color: #6366f1;">
                            <i class="fas fa-pencil-alt"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Questions Attempted</span>
                            <span class="stat-value"><?php echo number_format($stats['total_questions'] ?? 0); ?></span>
                            <span class="stat-change positive">+<?php echo $stats['weekly_increase'] ?? 0; ?>% this week</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon" style="background: rgba(52, 211, 153, 0.15); color: #34d399;">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Accuracy Rate</span>
                            <span class="stat-value"><?php echo number_format($stats['accuracy_rate'] ?? 0, 1); ?>%</span>
                            <span class="stat-change <?php echo ($stats['accuracy_trend'] ?? 0) >= 0 ? 'positive' : 'negative'; ?>">
                                <?php echo $stats['accuracy_trend'] ?? 0; ?>% this week
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon" style="background: rgba(251, 146, 60, 0.15); color: #fb923c;">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Average Score</span>
                            <span class="stat-value"><?php echo number_format($stats['average_score'] ?? 0, 1); ?>%</span>
                            <span class="stat-change positive">+<?php echo $stats['score_increase'] ?? 0; ?>% overall</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon" style="background: rgba(96, 165, 250, 0.15); color: #60a5fa;">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Study Time</span>
                            <span class="stat-value"><?php echo formatTime($stats['total_time'] ?? 0); ?></span>
                            <span class="stat-change"><?php echo $stats['sessions_today'] ?? 0; ?> sessions today</span>
                        </div>
                    </div>
                </div>
            </section>
            
            <!-- ============================================================
            MAIN CONTENT GRID
            ============================================================ -->
            <div class="content-grid">
                
                <!-- LEFT COLUMN - Question Generator -->
                <div class="generator-column">
                    <div class="card generator-card">
                        <div class="card-header">
                            <h2 class="card-title">
                                <i class="fas fa-wand-magic-sparkles"></i>
                                AI Question Generator
                            </h2>
                            <p class="card-subtitle">Generate custom practice questions powered by AI</p>
                        </div>
                        
                        <div class="card-body">
                            <form id="questionGeneratorForm" class="generator-form" method="POST" action="generate_questions.php">
                                <!-- CSRF Token -->
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                
                                <!-- Form Row 1: Subject & Curriculum -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="subject">
                                            <i class="fas fa-book"></i> Subject <span class="required">*</span>
                                        </label>
                                        <select id="subject" name="subject" required>
                                            <option value="">Select Subject</option>
                                            <option value="Mathematics" <?php echo $default_subject === 'Mathematics' ? 'selected' : ''; ?>>Mathematics</option>
                                            <option value="English" <?php echo $default_subject === 'English' ? 'selected' : ''; ?>>English</option>
                                            <option value="Kiswahili">Kiswahili</option>
                                            <option value="Biology">Biology</option>
                                            <option value="Physics">Physics</option>
                                            <option value="Chemistry">Chemistry</option>
                                            <option value="History">History</option>
                                            <option value="Geography">Geography</option>
                                            <option value="Computer Science">Computer Science</option>
                                            <option value="Business Studies">Business Studies</option>
                                            <option value="Religious Education">Religious Education</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="curriculum">
                                            <i class="fas fa-graduation-cap"></i> Curriculum <span class="required">*</span>
                                        </label>
                                        <select id="curriculum" name="curriculum" required>
                                            <option value="">Select Curriculum</option>
                                            <option value="CBC">CBC (Competency-Based)</option>
                                            <option value="8-4-4">8-4-4</option>
                                            <option value="IGCSE">IGCSE</option>
                                            <option value="IB">International Baccalaureate</option>
                                            <option value="UCE">UCE (Uganda)</option>
                                            <option value="National">National Curriculum</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- Form Row 2: Country & Class -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="country">
                                            <i class="fas fa-globe-africa"></i> Country <span class="required">*</span>
                                        </label>
                                        <select id="country" name="country" required>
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
                                        <label for="class_level">
                                            <i class="fas fa-users"></i> Class <span class="required">*</span>
                                        </label>
                                        <select id="class_level" name="class_level" required>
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
                                            <option value="College">College</option>
                                            <option value="University">University</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- Form Row 3: Term & Topic -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="term">
                                            <i class="fas fa-calendar-alt"></i> Term
                                        </label>
                                        <select id="term" name="term">
                                            <option value="">Select Term</option>
                                            <option value="Term 1">Term 1</option>
                                            <option value="Term 2">Term 2</option>
                                            <option value="Term 3">Term 3</option>
                                            <option value="Revision">Revision</option>
                                            <option value="Exam">Exam</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="topic">
                                            <i class="fas fa-tag"></i> Topic <span class="required">*</span>
                                        </label>
                                        <input type="text" id="topic" name="topic" placeholder="e.g., Algebra, Grammar, Photosynthesis" required>
                                    </div>
                                </div>
                                
                                <!-- Form Row 4: Subtopic & Question Type -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="subtopic">
                                            <i class="fas fa-tag"></i> Subtopic
                                        </label>
                                        <input type="text" id="subtopic" name="subtopic" placeholder="e.g., Quadratic Equations, Tenses, Cell Division">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="question_type">
                                            <i class="fas fa-question-circle"></i> Question Type <span class="required">*</span>
                                        </label>
                                        <select id="question_type" name="question_type" required>
                                            <option value="">Select Type</option>
                                            <option value="Multiple Choice">Multiple Choice</option>
                                            <option value="Structured Questions">Structured Questions</option>
                                            <option value="Essay Questions">Essay Questions</option>
                                            <option value="Short Answer">Short Answer</option>
                                            <option value="Fill in the Blanks">Fill in the Blanks</option>
                                            <option value="True or False">True or False</option>
                                            <option value="Matching">Matching</option>
                                            <option value="Mixed Paper">Mixed Paper</option>
                                            <option value="Practical Questions">Practical Questions</option>
                                            <option value="Revision Questions">Revision Questions</option>
                                            <option value="Standard Examination Paper">Standard Examination</option>
                                            <option value="Mock Examination">Mock Examination</option>
                                            <option value="Past Paper Style">Past Paper Style</option>
                                            <option value="CBC Assessment">CBC Assessment</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- Form Row 5: Difficulty & Bloom Taxonomy -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="difficulty">
                                            <i class="fas fa-signal"></i> Difficulty <span class="required">*</span>
                                        </label>
                                        <select id="difficulty" name="difficulty" required>
                                            <option value="Easy">Easy</option>
                                            <option value="Medium" <?php echo $default_difficulty === 'Medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="Hard">Hard</option>
                                            <option value="Adaptive">Adaptive</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="bloom_taxonomy">
                                            <i class="fas fa-layer-group"></i> Bloom's Taxonomy
                                        </label>
                                        <select id="bloom_taxonomy" name="bloom_taxonomy">
                                            <option value="">Select Level</option>
                                            <option value="Remember">Remember</option>
                                            <option value="Understand">Understand</option>
                                            <option value="Apply">Apply</option>
                                            <option value="Analyze">Analyze</option>
                                            <option value="Evaluate">Evaluate</option>
                                            <option value="Create">Create</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- Form Row 6: Learning Objective & Number of Questions -->
                                <div class="form-row">
                                    <div class="form-group full-width">
                                        <label for="learning_objective">
                                            <i class="fas fa-bullseye"></i> Learning Objective
                                        </label>
                                        <textarea id="learning_objective" name="learning_objective" rows="2" placeholder="e.g., Students should be able to solve quadratic equations using the quadratic formula"></textarea>
                                    </div>
                                </div>
                                
                                <!-- Form Row 7: Number of Questions & Duration -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="num_questions">
                                            <i class="fas fa-list-ol"></i> Number of Questions <span class="required">*</span>
                                        </label>
                                        <input type="number" id="num_questions" name="num_questions" value="<?php echo $default_question_count; ?>" min="1" max="100" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="exam_duration">
                                            <i class="fas fa-hourglass-half"></i> Exam Duration (minutes) <span class="required">*</span>
                                        </label>
                                        <input type="number" id="exam_duration" name="exam_duration" value="60" min="5" max="300" required>
                                    </div>
                                </div>
                                
                                <!-- Form Row 8: Language & Special Instructions -->
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="language">
                                            <i class="fas fa-language"></i> Language
                                        </label>
                                        <select id="language" name="language">
                                            <option value="English">English</option>
                                            <option value="Kiswahili">Kiswahili</option>
                                            <option value="French">French</option>
                                            <option value="Arabic">Arabic</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group full-width">
                                        <label for="special_instructions">
                                            <i class="fas fa-comment"></i> Special Instructions
                                        </label>
                                        <textarea id="special_instructions" name="special_instructions" rows="2" placeholder="e.g., Include diagrams, focus on problem-solving, use real-world examples"></textarea>
                                    </div>
                                </div>
                                
                                <!-- Form Actions -->
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary btn-generate" id="generateBtn">
                                        <i class="fas fa-wand-magic-sparkles"></i>
                                        <span>Generate Questions</span>
                                    </button>
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i>
                                        <span>Reset</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- RIGHT COLUMN - Recent Activity -->
                <div class="activity-column">
                    <!-- Recent Activity Card -->
                    <div class="card activity-card">
                        <div class="card-header">
                            <h2 class="card-title">
                                <i class="fas fa-clock-rotate-left"></i>
                                Recent Activity
                            </h2>
                            <a href="#" class="view-all">View All</a>
                        </div>
                        <div class="card-body">
                            <div class="activity-list" id="activityList">
                                <?php if (!empty($recent_activity)): ?>
                                    <?php foreach ($recent_activity as $activity): ?>
                                        <div class="activity-item">
                                            <div class="activity-icon <?php echo $activity['type']; ?>">
                                                <i class="fas <?php echo $activity['icon']; ?>"></i>
                                            </div>
                                            <div class="activity-content">
                                                <p class="activity-text"><?php echo htmlspecialchars($activity['description']); ?></p>
                                                <span class="activity-time"><?php echo time_ago($activity['created_at']); ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        <p>No recent activity yet. Start practicing!</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Saved Papers Card -->
                    <div class="card saved-papers-card">
                        <div class="card-header">
                            <h2 class="card-title">
                                <i class="fas fa-bookmark"></i>
                                Saved Papers
                            </h2>
                            <a href="../saved.php" class="view-all">View All</a>
                        </div>
                        <div class="card-body">
                            <div class="saved-papers-list" id="savedPapersList">
                                <?php if (!empty($saved_papers)): ?>
                                    <?php foreach ($saved_papers as $paper): ?>
                                        <div class="saved-paper-item">
                                            <div class="paper-info">
                                                <span class="paper-title"><?php echo htmlspecialchars($paper['title']); ?></span>
                                                <span class="paper-meta"><?php echo htmlspecialchars($paper['subject']); ?> • <?php echo $paper['num_questions']; ?> questions</span>
                                            </div>
                                            <div class="paper-actions">
                                                <button class="btn-icon load-paper" data-id="<?php echo $paper['id']; ?>" title="Load Paper">
                                                    <i class="fas fa-play"></i>
                                                </button>
                                                <button class="btn-icon delete-paper" data-id="<?php echo $paper['id']; ?>" title="Delete Paper">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-book-open"></i>
                                        <p>No saved papers yet. Generate and save your first paper!</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- ============================================================
            LOADING OVERLAY
            ============================================================ -->
            <div id="loadingOverlay" class="loading-overlay" style="display: none;">
                <div class="loading-container">
                    <div class="loading-spinner"></div>
                    <div class="loading-content">
                        <h3>Generating Your Practice Paper</h3>
                        <p id="loadingStatus">Connecting to AI...</p>
                        <div class="progress-container">
                            <div class="progress-bar" id="progressBar" style="width: 0%;"></div>
                        </div>
                        <div class="loading-tips">
                            <p><i class="fas fa-lightbulb"></i> <span id="loadingTip">AI is creating personalized questions just for you</span></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- ============================================================
            TOAST NOTIFICATION CONTAINER
            ============================================================ -->
            <div id="toastContainer" class="toast-container"></div>
            
        </main>
    </div>
    
    <!-- ============================================================
    JAVASCRIPT
    ============================================================ -->
    <script src="../js/dashboard.js"></script>
    <script src="js/practice.js"></script>
    <script src="js/timer.js"></script>
    
    <script>
        // Initialize practice page
        document.addEventListener('DOMContentLoaded', function() {
            initializePracticePage();
            
            // Form submission handler
            const form = document.getElementById('questionGeneratorForm');
            form.addEventListener('submit', handleGenerateSubmit);
            
            // Reset handler
            form.querySelector('button[type="reset"]').addEventListener('click', function(e) {
                e.preventDefault();
                form.reset();
                showToast('Form reset successfully', 'info');
            });
            
            // Load saved papers
            document.querySelectorAll('.load-paper').forEach(btn => {
                btn.addEventListener('click', function() {
                    const paperId = this.dataset.id;
                    loadSavedPaper(paperId);
                });
            });
            
            // Delete saved papers
            document.querySelectorAll('.delete-paper').forEach(btn => {
                btn.addEventListener('click', function() {
                    const paperId = this.dataset.id;
                    deleteSavedPaper(paperId);
                });
            });
            
            // Global search
            const searchInput = document.getElementById('globalSearch');
            searchInput.addEventListener('keyup', function(e) {
                if (e.key === 'Enter') {
                    performSearch(this.value);
                }
            });
        });
    </script>
</body>
</html>

<?php
// ============================================================
// Helper Functions
// ============================================================

function getUserStatistics($user_id) {
    // In production, fetch from database
    return [
        'total_questions' => 145,
        'weekly_increase' => 12,
        'accuracy_rate' => 78.5,
        'accuracy_trend' => 5.2,
        'average_score' => 72.3,
        'score_increase' => 8,
        'total_time' => 86400, // 24 hours in seconds
        'sessions_today' => 3
    ];
}

function getRecentActivity($user_id) {
    // In production, fetch from database
    return [
        [
            'type' => 'completed',
            'icon' => 'fa-check-circle',
            'description' => 'Completed Algebra Practice Test - Score: 85%',
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours'))
        ],
        [
            'type' => 'generated',
            'icon' => 'fa-wand-magic-sparkles',
            'description' => 'Generated Biology: Cell Division paper',
            'created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))
        ],
        [
            'type' => 'saved',
            'icon' => 'fa-bookmark',
            'description' => 'Saved English Grammar Revision paper',
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 days'))
        ]
    ];
}

function getSavedPapers($user_id) {
    // In production, fetch from database
    return [
        [
            'id' => 1,
            'title' => 'Mathematics - Quadratic Equations',
            'subject' => 'Mathematics',
            'num_questions' => 20
        ],
        [
            'id' => 2,
            'title' => 'Biology - Cell Division',
            'subject' => 'Biology',
            'num_questions' => 15
        ],
        [
            'id' => 3,
            'title' => 'English Grammar Revision',
            'subject' => 'English',
            'num_questions' => 25
        ]
    ];
}

function getUserSettings($user_id) {
    // In production, fetch from database
    return [
        'default_question_count' => 10,
        'default_difficulty' => 'Medium',
        'default_subject' => 'Mathematics'
    ];
}

function formatTime($seconds) {
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    if ($hours > 0) {
        return $hours . 'h ' . $minutes . 'm';
    }
    return $minutes . 'm';
}

function time_ago($timestamp) {
    $time = strtotime($timestamp);
    $diff = time() - $time;
    
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M d', $time);
}
?>