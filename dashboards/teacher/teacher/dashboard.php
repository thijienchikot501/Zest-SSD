<?php
include "../includes/config.php";

if(!isset($_SESSION['user_id'])){
    header("Location: ../login.php");
    exit();
}

if($_SESSION['role'] != 'teacher'){
    header("Location: ../login.php");
    exit();
}

$fullname = $_SESSION['fullname'];

// Get current page from URL parameter or default to dashboard
$current_page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';

// Function to check active menu item
function isActive($page, $current_page) {
    return $page === $current_page ? 'active' : '';
}

// Page titles based on current page
$page_titles = [
    'dashboard' => 'Dashboard',
    'classes' => 'My Classes',
    'assignments' => 'Assignments',
    'analytics' => 'Analytics',
    'messages' => 'Messages'
];
$page_title = isset($page_titles[$current_page]) ? $page_titles[$current_page] : 'Dashboard';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
<title><?php echo $page_title; ?> | EduAI - Teacher Portal</title>
<!-- Google Fonts + Font Awesome Icons -->
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
  /* ---------- RESET & GLOBAL ---------- */
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    font-family: 'Inter', sans-serif;
    background: linear-gradient(135deg, #0b1120 0%, #111827 100%);
    color: #e2e8f0;
    display: flex;
    min-height: 100vh;
    overflow-x: hidden;
  }

  /* ---------- SIDEBAR (enhanced) ---------- */
  .sidebar {
    width: 280px;
    height: 100vh;
    background: rgba(17, 24, 39, 0.95);
    backdrop-filter: blur(2px);
    border-right: 1px solid rgba(96, 165, 250, 0.2);
    position: fixed;
    left: 0;
    top: 0;
    padding: 28px 20px;
    display: flex;
    flex-direction: column;
    transition: all 0.3s ease;
    z-index: 100;
    overflow-y: auto;
    box-shadow: 4px 0 20px rgba(0, 0, 0, 0.3);
  }

  .logo {
    text-align: center;
    margin-bottom: 48px;
    position: relative;
  }

  .logo h1 {
    font-size: 2rem;
    font-weight: 700;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    letter-spacing: -0.5px;
  }

  .logo span {
    font-size: 0.75rem;
    background: rgba(96, 165, 250, 0.2);
    display: inline-block;
    padding: 4px 10px;
    border-radius: 40px;
    margin-top: 8px;
    color: #94a3b8;
  }

  /* enhanced menu items */
  .menu {
    display: flex;
    flex-direction: column;
    gap: 12px;
    flex: 1;
  }

  .menu a {
    color: #cbd5e1;
    text-decoration: none;
    padding: 12px 18px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.02);
    transition: all 0.25s ease;
    display: flex;
    align-items: center;
    gap: 14px;
    font-weight: 500;
    font-size: 0.95rem;
    border: 1px solid transparent;
  }

  .menu a i {
    width: 24px;
    font-size: 1.2rem;
    text-align: center;
    color: #60a5fa;
    transition: 0.2s;
  }

  .menu a:hover {
    background: rgba(96, 165, 250, 0.15);
    border-color: rgba(96, 165, 250, 0.4);
    color: white;
    transform: translateX(5px);
  }

  .menu a.active {
    background: linear-gradient(95deg, rgba(96, 165, 250, 0.2), rgba(139, 92, 246, 0.1));
    border-left: 3px solid #60a5fa;
    color: white;
    font-weight: 600;
  }

  /* bottom profile card */
  .user-card {
    margin-top: auto;
    padding-top: 24px;
    border-top: 1px solid rgba(96, 165, 250, 0.2);
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
  }

  .avatar {
    width: 46px;
    height: 46px;
    background: linear-gradient(145deg, #3b82f6, #8b5cf6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 1.3rem;
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
  }

  .user-info p {
    font-size: 0.85rem;
    color: #94a3b8;
  }

  .user-info h4 {
    font-size: 1rem;
    font-weight: 600;
    color: #f1f5f9;
  }

  .logout-btn {
    background: rgba(239, 68, 68, 0.15);
    color: #f87171;
    transition: 0.2s;
    border-radius: 40px;
    padding: 8px 14px;
    font-size: 0.8rem;
    text-align: center;
    margin-top: 10px;
    cursor: pointer;
    border: none;
    width: 100%;
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-decoration: none;
  }

  .logout-btn:hover {
    background: #ef4444;
    color: white;
    transform: scale(0.98);
  }

  /* ---------- MAIN CONTENT ---------- */
  .main-content {
    margin-left: 280px;
    flex: 1;
    padding: 32px 40px;
    transition: all 0.3s;
    min-height: 100vh;
  }

  /* top header */
  .top-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-bottom: 42px;
    background: rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(8px);
    padding: 16px 24px;
    border-radius: 28px;
    border: 1px solid rgba(96, 165, 250, 0.2);
  }

  .greeting h2 {
    font-size: 1.7rem;
    font-weight: 600;
    background: linear-gradient(to right, #fff, #a5f3fc);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
  }

  .greeting p {
    color: #94a3b8;
    font-size: 0.85rem;
    margin-top: 6px;
  }

  .date-badge {
    background: #1e293b;
    padding: 10px 18px;
    border-radius: 40px;
    font-size: 0.85rem;
    font-weight: 500;
    box-shadow: 0 2px 6px rgba(0,0,0,0.2);
    display: flex;
    align-items: center;
    gap: 8px;
  }

  /* stats grid */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 24px;
    margin-bottom: 48px;
  }

  .stat-card {
    background: rgba(30, 41, 59, 0.6);
    backdrop-filter: blur(4px);
    border-radius: 28px;
    padding: 24px 20px;
    transition: all 0.2s ease;
    border: 1px solid rgba(96, 165, 250, 0.2);
    cursor: default;
  }

  .stat-card:hover {
    transform: translateY(-4px);
    background: rgba(51, 65, 85, 0.7);
    border-color: #60a5fa;
    box-shadow: 0 12px 20px -12px rgba(0,0,0,0.4);
  }

  .stat-icon {
    font-size: 2.2rem;
    margin-bottom: 16px;
    color: #60a5fa;
  }

  .stat-number {
    font-size: 2.5rem;
    font-weight: 800;
    margin-bottom: 8px;
    letter-spacing: -1px;
  }

  .stat-label {
    color: #94a3b8;
    font-weight: 500;
  }

  /* dashboard sections */
  .dashboard-section {
    margin-top: 24px;
    background: rgba(15, 23, 42, 0.4);
    border-radius: 32px;
    padding: 28px 26px;
    border: 1px solid rgba(96, 165, 250, 0.15);
    transition: 0.2s;
  }

  .section-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 26px;
    flex-wrap: wrap;
    gap: 12px;
  }

  .section-title h3 {
    font-size: 1.5rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .btn-primary {
    background: linear-gradient(95deg, #3b82f6, #8b5cf6);
    border: none;
    padding: 10px 22px;
    border-radius: 40px;
    font-weight: 600;
    color: white;
    cursor: pointer;
    transition: 0.2s;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    text-decoration: none;
  }

  .btn-primary:hover {
    transform: scale(1.02);
    background: linear-gradient(95deg, #2563eb, #7c3aed);
    box-shadow: 0 8px 18px rgba(59,130,246,0.3);
  }
  
  .btn-secondary {
    background: rgba(51, 65, 85, 0.8);
    border: 1px solid rgba(96, 165, 250, 0.3);
    padding: 8px 18px;
    border-radius: 40px;
    color: white;
    cursor: pointer;
    transition: 0.2s;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
  }

  .btn-secondary:hover {
    background: #334155;
  }

  .task-list, .announcement-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .task-item, .announce-item {
    background: rgba(0, 0, 0, 0.25);
    border-radius: 20px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    transition: all 0.2s;
    border-left: 3px solid #60a5fa;
  }

  .task-info h4, .announce-info h4 {
    font-weight: 600;
    margin-bottom: 6px;
  }

  .task-info p, .announce-info p {
    font-size: 0.8rem;
    color: #9ca3af;
  }

  .tag {
    background: #334155;
    padding: 5px 12px;
    border-radius: 30px;
    font-size: 0.7rem;
    font-weight: 500;
  }

  /* Page content containers */
  .page-content {
    display: none;
  }

  .page-content.active-page {
    display: block;
  }

  /* Tool Cards Grid */
  .tools-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 24px;
    margin-top: 20px;
  }

  .tool-card {
    background: rgba(30, 41, 59, 0.6);
    backdrop-filter: blur(4px);
    border-radius: 24px;
    padding: 28px;
    transition: all 0.3s ease;
    border: 1px solid rgba(96, 165, 250, 0.2);
    text-decoration: none;
    color: white;
    display: block;
  }

  .tool-card:hover {
    transform: translateY(-5px);
    border-color: #60a5fa;
    background: rgba(51, 65, 85, 0.7);
    box-shadow: 0 12px 24px -12px rgba(0,0,0,0.5);
  }

  .tool-icon {
    font-size: 3rem;
    color: #60a5fa;
    margin-bottom: 20px;
  }

  .tool-card h3 {
    font-size: 1.3rem;
    margin-bottom: 12px;
  }

  .tool-card p {
    color: #94a3b8;
    font-size: 0.9rem;
    line-height: 1.5;
  }

  /* quick create modal (JS) */
  .modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.8);
    backdrop-filter: blur(5px);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    visibility: hidden;
    opacity: 0;
    transition: all 0.2s ease;
  }

  .modal-overlay.active {
    visibility: visible;
    opacity: 1;
  }

  .modal-card {
    background: #1e293b;
    max-width: 500px;
    width: 90%;
    border-radius: 32px;
    padding: 28px;
    border: 1px solid #60a5fa40;
    box-shadow: 0 30px 40px rgba(0,0,0,0.5);
    transform: scale(0.95);
    transition: transform 0.2s;
  }

  .modal-overlay.active .modal-card {
    transform: scale(1);
  }

  .modal-card h3 {
    font-size: 1.6rem;
    margin-bottom: 20px;
  }

  .modal-card input, .modal-card textarea {
    width: 100%;
    background: #0f172a;
    border: 1px solid #334155;
    padding: 12px 16px;
    border-radius: 24px;
    margin-bottom: 16px;
    color: white;
    font-family: inherit;
    resize: vertical;
  }

  .modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 12px;
  }

  /* Loading animation */
  .loading-spinner {
    display: inline-block;
    width: 18px;
    height: 18px;
    border: 2px solid rgba(255,255,255,0.3);
    border-radius: 50%;
    border-top-color: white;
    animation: spin 0.8s linear infinite;
  }

  @keyframes spin {
    to { transform: rotate(360deg); }
  }

  /* Empty state */
  .empty-state {
    text-align: center;
    padding: 60px 20px;
    background: rgba(0, 0, 0, 0.2);
    border-radius: 28px;
  }
  
  .empty-state i {
    font-size: 4rem;
    color: #60a5fa;
    margin-bottom: 20px;
    opacity: 0.6;
  }
  
  .empty-state p {
    color: #94a3b8;
    font-size: 1.1rem;
  }

  /* Toast message */
  .toast-msg {
    position: fixed;
    bottom: 30px;
    right: 30px;
    background: #1e293b;
    backdrop-filter: blur(10px);
    padding: 12px 24px;
    border-radius: 60px;
    border-left: 4px solid #10b981;
    color: white;
    font-weight: 500;
    z-index: 1100;
    box-shadow: 0 6px 16px rgba(0,0,0,0.3);
    transition: all 0.2s;
    font-size: 0.9rem;
  }
  .fade-out {
    opacity: 0;
    transform: translateX(20px);
  }

  /* responsive */
  @media (max-width: 800px) {
    .sidebar {
      width: 80px;
      padding: 20px 8px;
    }
    .sidebar .logo h1, .sidebar .logo span, .menu a span, .user-card .user-info, .logout-btn span {
      display: none;
    }
    .menu a i {
      margin: 0 auto;
      font-size: 1.4rem;
    }
    .menu a {
      justify-content: center;
      padding: 12px 0;
    }
    .avatar {
      margin: 0 auto;
    }
    .user-card {
      justify-content: center;
    }
    .logout-btn {
      justify-content: center;
    }
    .main-content {
      margin-left: 80px;
      padding: 20px 24px;
    }
    .stat-number {
      font-size: 1.8rem;
    }
    .tools-grid {
      grid-template-columns: 1fr;
    }
  }
</style>
</head>
<body>

<div class="sidebar">
  <div class="logo">
    <h1>EduAI</h1>
    <span>teacher portal</span>
  </div>
  <div class="menu">
    <a href="?page=dashboard" class="<?php echo isActive('dashboard', $current_page); ?>">
      <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
    </a>
    <a href="?page=classes" class="<?php echo isActive('classes', $current_page); ?>">
      <i class="fas fa-chalkboard-user"></i> <span>My Classes</span>
    </a>
    <a href="?page=assignments" class="<?php echo isActive('assignments', $current_page); ?>">
      <i class="fas fa-tasks"></i> <span>Assignments</span>
    </a>
    <a href="lessonplanner.php">
      <i class="fas fa-robot"></i> <span>AI Lesson Planner</span>
    </a>
    <a href="assignment_generator.php">
      <i class="fas fa-magic"></i> <span>AI Assignment Gen</span>
    </a>
    <a href="grading.php">
      <i class="fas fa-chart-line"></i> <span>Grading System</span>
    </a>
    <a href="materials.php">
      <i class="fas fa-folder-open"></i> <span>Teaching Materials</span>
    </a>
    <a href="?page=analytics" class="<?php echo isActive('analytics', $current_page); ?>">
      <i class="fas fa-chart-line"></i> <span>Analytics</span>
    </a>
    <a href="?page=messages" class="<?php echo isActive('messages', $current_page); ?>">
      <i class="fas fa-envelope"></i> <span>Messages</span>
    </a>
  </div>
  <div class="user-card">
    <div class="avatar" id="avatarInitials">JD</div>
    <div class="user-info">
      <h4 id="teacherFullname"><?php echo htmlspecialchars($fullname); ?></h4>
      <p>Teacher · AI Mentor</p>
    </div>
  </div>
  <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a>
</div>

<div class="main-content">
  <div class="top-header">
    <div class="greeting">
      <h2>Welcome back, <span id="greetName"><?php echo htmlspecialchars(explode(' ', $fullname)[0]); ?></span> ✨</h2>
      <p><?php echo $page_title; ?> - Empower minds with AI-assisted insights</p>
    </div>
    <div class="date-badge">
      <i class="far fa-calendar-alt"></i>
      <span id="currentDate"></span>
    </div>
  </div>

  <!-- Dashboard Page Content -->
  <div id="dashboard-page" class="page-content <?php echo $current_page == 'dashboard' ? 'active-page' : ''; ?>">
    <!-- stats cards -->
    <div class="stats-grid" id="statsGrid">
      <div class="stat-card"><div class="stat-icon"><i class="fas fa-users"></i></div><div class="stat-number" id="totalStudents">128</div><div class="stat-label">Enrolled Students</div></div>
      <div class="stat-card"><div class="stat-icon"><i class="fas fa-book-open"></i></div><div class="stat-number" id="activeCourses">6</div><div class="stat-label">Active Courses</div></div>
      <div class="stat-card"><div class="stat-icon"><i class="fas fa-file-alt"></i></div><div class="stat-number" id="pendingAssignments">14</div><div class="stat-label">Pending Reviews</div></div>
      <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number" id="aiInsights">92<span style="font-size:1.2rem;">%</span></div><div class="stat-label">Engagement Rate</div></div>
    </div>

    <!-- AI Tools Quick Access -->
    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-robot"></i> AI Teaching Tools</h3>
        <a href="ai_lessonplanner.php" class="btn-primary"><i class="fas fa-plus-circle"></i> Try AI Tools</a>
      </div>
      <div class="tools-grid">
        <a href="ai_lessonplanner.php" class="tool-card">
          <div class="tool-icon"><i class="fas fa-robot"></i></div>
          <h3>AI Lesson Planner</h3>
          <p>Generate comprehensive lesson plans, notes, and teaching materials with AI assistance</p>
        </a>
        <a href="assignment_generator.php" class="tool-card">
          <div class="tool-icon"><i class="fas fa-magic"></i></div>
          <h3>AI Assignment Generator</h3>
          <p>Create customized assignments, quizzes, and exam questions instantly</p>
        </a>
        <a href="grading_system.php" class="tool-card">
          <div class="tool-icon"><i class="fas fa-chart-line"></i></div>
          <h3>Smart Grading System</h3>
          <p>Automated grading with instant feedback and performance analytics</p>
        </a>
        <a href="teaching_materials.php" class="tool-card">
          <div class="tool-icon"><i class="fas fa-folder-open"></i></div>
          <h3>Teaching Materials Hub</h3>
          <p>Upload, organize, and share educational resources with your students</p>
        </a>
      </div>
    </div>

    <!-- quick actions & tasks -->
    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-clipboard-list"></i> Upcoming Tasks</h3>
        <button class="btn-primary" id="quickTaskBtn"><i class="fas fa-plus-circle"></i> Quick Task</button>
      </div>
      <div class="task-list" id="taskListContainer"></div>
    </div>

    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-bullhorn"></i> Announcements</h3>
        <button class="btn-primary" id="newAnnounceBtn"><i class="fas fa-megaphone"></i> Post Announcement</button>
      </div>
      <div class="announcement-list" id="announceList"></div>
    </div>
  </div>

  <!-- Classes Page Content -->
  <div id="classes-page" class="page-content <?php echo $current_page == 'classes' ? 'active-page' : ''; ?>">
    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-chalkboard-user"></i> My Active Classes</h3>
        <button class="btn-primary" id="createClassBtn"><i class="fas fa-plus"></i> Create New Class</button>
      </div>
      <div id="classesList">
        <div class="task-list">
          <div class="task-item"><div class="task-info"><h4>CS101 - Introduction to AI</h4><p>24 students · Mon/Wed 10:00 AM</p></div><span class="tag">Active</span></div>
          <div class="task-item"><div class="task-info"><h4>CS205 - Machine Learning Fundamentals</h4><p>18 students · Tue/Thu 2:00 PM</p></div><span class="tag">Active</span></div>
          <div class="task-item"><div class="task-info"><h4>CS301 - Advanced Deep Learning</h4><p>12 students · Fri 9:00 AM</p></div><span class="tag">Upcoming</span></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Assignments Page Content -->
  <div id="assignments-page" class="page-content <?php echo $current_page == 'assignments' ? 'active-page' : ''; ?>">
    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-tasks"></i> Assignments & Submissions</h3>
        <a href="ai_assignment.php" class="btn-primary"><i class="fas fa-plus"></i> Create with AI</a>
      </div>
      <div id="assignmentsList">
        <div class="task-list">
          <div class="task-item"><div class="task-info"><h4>AI Ethics Essay</h4><p>Due: Nov 5th · 15 submissions pending</p></div><span class="tag">Grading</span></div>
          <div class="task-item"><div class="task-info"><h4>Neural Networks Project</h4><p>Due: Nov 12th · 22 submissions received</p></div><span class="tag">Reviewing</span></div>
          <div class="task-item"><div class="task-info"><h4>Weekly Quiz - Module 4</h4><p>Due: Nov 8th · Auto-graded</p></div><span class="tag">Scheduled</span></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Analytics Page Content -->
  <div id="analytics-page" class="page-content <?php echo $current_page == 'analytics' ? 'active-page' : ''; ?>">
    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-chart-line"></i> Performance Analytics</h3>
        <button class="btn-primary" id="refreshAnalyticsBtn"><i class="fas fa-sync-alt"></i> Refresh Data</button>
      </div>
      <div id="analyticsContent">
        <div class="stats-grid">
          <div class="stat-card"><div class="stat-icon"><i class="fas fa-chart-simple"></i></div><div class="stat-number">87%</div><div class="stat-label">Avg. Assignment Score</div></div>
          <div class="stat-card"><div class="stat-icon"><i class="fas fa-clock"></i></div><div class="stat-number">94%</div><div class="stat-label">On-time Submissions</div></div>
          <div class="stat-card"><div class="stat-icon"><i class="fas fa-graduation-cap"></i></div><div class="stat-number">92%</div><div class="stat-label">Student Satisfaction</div></div>
          <div class="stat-card"><div class="stat-icon"><i class="fas fa-robot"></i></div><div class="stat-number">78%</div><div class="stat-label">AI Adoption Rate</div></div>
        </div>
        <div style="text-align: center; padding: 40px; background: rgba(0,0,0,0.2); border-radius: 28px;">
          <i class="fas fa-chart-bar" style="font-size: 3rem; color: #60a5fa; margin-bottom: 16px; display: block;"></i>
          <p>Detailed analytics dashboard coming soon. Connect with your database for real metrics.</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Messages Page Content -->
  <div id="messages-page" class="page-content <?php echo $current_page == 'messages' ? 'active-page' : ''; ?>">
    <div class="dashboard-section">
      <div class="section-title">
        <h3><i class="fas fa-envelope"></i> Messages & Notifications</h3>
        <button class="btn-primary" id="composeMsgBtn"><i class="fas fa-pen"></i> Compose Message</button>
      </div>
      <div id="messagesList">
        <div class="empty-state">
          <i class="fas fa-inbox"></i>
          <p>No new messages. Check back later!</p>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- MODAL for tasks/announcements -->
<div id="dynamicModal" class="modal-overlay">
  <div class="modal-card">
    <h3 id="modalTitle">Add New Task</h3>
    <input type="text" id="modalInputTitle" placeholder="Title" autocomplete="off">
    <textarea id="modalInputDesc" rows="2" placeholder="Description / details ..."></textarea>
    <div class="modal-actions">
      <button class="btn-secondary" id="closeModalBtn">Cancel</button>
      <button class="btn-primary" id="confirmModalBtn">Create</button>
    </div>
  </div>
</div>

<script>
  // Page-specific data and functionality
  const currentPage = '<?php echo $current_page; ?>';
  
  (function() {
    // DOM elements
    const taskContainer = document.getElementById('taskListContainer');
    const announceContainer = document.getElementById('announceList');
    const quickTaskBtn = document.getElementById('quickTaskBtn');
    const newAnnounceBtn = document.getElementById('newAnnounceBtn');
    const modal = document.getElementById('dynamicModal');
    const modalTitleElem = document.getElementById('modalTitle');
    const modalInputTitle = document.getElementById('modalInputTitle');
    const modalInputDesc = document.getElementById('modalInputDesc');
    const closeModalBtn = document.getElementById('closeModalBtn');
    const confirmModalBtn = document.getElementById('confirmModalBtn');

    let currentModalType = 'task';

    // Load data from localStorage or default demo data
    let tasks = [];
    let announcements = [];

    function loadFromStorage() {
      const storedTasks = localStorage.getItem('teacher_tasks');
      if(storedTasks) {
        tasks = JSON.parse(storedTasks);
      } else {
        tasks = [
          { title: "Grade AI Quiz Submissions", desc: "12 pending submissions · Due tomorrow", priority: "High priority" },
          { title: "Update Syllabus for ML Basics", desc: "Deadline: Oct 25, 2025", priority: "In progress" },
          { title: "Virtual parent-teacher meet", desc: "Schedule: Friday 3 PM", priority: "Reminder" }
        ];
      }
      const storedAnnounce = localStorage.getItem('teacher_announcements');
      if(storedAnnounce) {
        announcements = JSON.parse(storedAnnounce);
      } else {
        announcements = [
          { title: "📢 Assignment deadline extended", desc: "AI Ethics essay now due Nov 5th", tag: "Just now" },
          { title: "🧠 New AI grading feature", desc: "Automated rubric suggestions enabled.", tag: "Yesterday" }
        ];
      }
    }

    function saveTasks() {
      localStorage.setItem('teacher_tasks', JSON.stringify(tasks));
    }
    
    function saveAnnouncements() {
      localStorage.setItem('teacher_announcements', JSON.stringify(announcements));
    }

    function renderTasks() {
      if(!taskContainer) return;
      if(tasks.length === 0) {
        taskContainer.innerHTML = `<div style="padding:20px;text-align:center;background:rgba(0,0,0,0.2);border-radius:28px;">✨ No pending tasks. Click "Quick Task" to add ✨</div>`;
        return;
      }
      taskContainer.innerHTML = tasks.map((task, idx) => `
        <div class="task-item" data-task-idx="${idx}">
          <div class="task-info">
            <h4>${escapeHtml(task.title)}</h4>
            <p>${escapeHtml(task.desc)}</p>
          </div>
          <div style="display:flex; gap:8px; align-items:center;">
            <span class="tag">${escapeHtml(task.priority || 'Task')}</span>
            <button class="delete-item-btn" data-type="task" data-idx="${idx}" style="background: none; border:none; color:#f87171; cursor:pointer; font-size:1rem;"><i class="fas fa-trash-alt"></i></button>
          </div>
        </div>
      `).join('');
      attachDeleteEvents();
    }

    function renderAnnouncements() {
      if(!announceContainer) return;
      if(announcements.length === 0) {
        announceContainer.innerHTML = `<div style="padding:20px;text-align:center;background:rgba(0,0,0,0.2);border-radius:28px;">📢 No announcements yet. Create one!</div>`;
        return;
      }
      announceContainer.innerHTML = announcements.map((ann, idx) => `
        <div class="announce-item" data-ann-idx="${idx}">
          <div class="announce-info">
            <h4>${escapeHtml(ann.title)}</h4>
            <p>${escapeHtml(ann.desc)}</p>
          </div>
          <div style="display:flex; gap:10px;">
            <span class="tag">${escapeHtml(ann.tag || 'New')}</span>
            <button class="delete-item-btn" data-type="announce" data-idx="${idx}" style="background: none; border:none; color:#f87171; cursor:pointer;"><i class="fas fa-trash-alt"></i></button>
          </div>
        </div>
      `).join('');
      attachDeleteEvents();
    }

    function attachDeleteEvents() {
      document.querySelectorAll('.delete-item-btn').forEach(btn => {
        btn.removeEventListener('click', handleDelete);
        btn.addEventListener('click', handleDelete);
      });
    }

    function handleDelete(e) {
      e.stopPropagation();
      const btn = e.currentTarget;
      const type = btn.getAttribute('data-type');
      const idx = parseInt(btn.getAttribute('data-idx'));
      if(type === 'task') {
        tasks.splice(idx, 1);
        saveTasks();
        renderTasks();
        showToast('Task removed', '#f97316');
      } else if(type === 'announce') {
        announcements.splice(idx, 1);
        saveAnnouncements();
        renderAnnouncements();
        showToast('Announcement deleted', '#f97316');
      }
      updateStatsNumbers();
    }

    function addTask(title, desc) {
      if(!title.trim()) { showToast('Title required', '#ef4444'); return false; }
      tasks.unshift({ title: title.trim(), desc: desc.trim() || 'No additional details', priority: 'New' });
      saveTasks();
      renderTasks();
      showToast(`Task "${title}" added`, '#10b981');
      updateStatsNumbers();
      return true;
    }

    function addAnnouncement(title, desc) {
      if(!title.trim()) { showToast('Announcement title needed', '#ef4444'); return false; }
      announcements.unshift({ title: title.trim(), desc: desc.trim() || 'No description', tag: 'Just now' });
      saveAnnouncements();
      renderAnnouncements();
      showToast(`Announcement posted`, '#3b82f6');
      updateStatsNumbers();
      return true;
    }

    function escapeHtml(str) {
      if(!str) return '';
      return str.replace(/[&<>]/g, function(m) {
        if(m === '&') return '&amp;';
        if(m === '<') return '&lt;';
        if(m === '>') return '&gt;';
        return m;
      });
    }

    function showToast(message, color = '#60a5fa') {
      let toast = document.querySelector('.toast-msg');
      if(toast) toast.remove();
      const div = document.createElement('div');
      div.className = 'toast-msg';
      div.style.background = '#1e293b';
      div.style.borderLeftColor = color;
      div.innerHTML = `<i class="fas fa-info-circle" style="margin-right:8px;"></i> ${escapeHtml(message)}`;
      document.body.appendChild(div);
      setTimeout(() => {
        div.classList.add('fade-out');
        setTimeout(() => div.remove(), 300);
      }, 2800);
    }

    function openModal(type) {
      currentModalType = type;
      if(type === 'task') {
        modalTitleElem.innerText = '➕ Create New Task';
        modalInputTitle.placeholder = 'Task title (e.g., Review essays)';
        modalInputDesc.placeholder = 'Description / due date';
      } else {
        modalTitleElem.innerText = '📢 Post Announcement';
        modalInputTitle.placeholder = 'Announcement headline';
        modalInputDesc.placeholder = 'Message content';
      }
      modalInputTitle.value = '';
      modalInputDesc.value = '';
      modal.classList.add('active');
    }

    function closeModal() {
      modal.classList.remove('active');
    }

    function onConfirm() {
      const titleVal = modalInputTitle.value.trim();
      const descVal = modalInputDesc.value.trim();
      if(currentModalType === 'task') {
        if(titleVal) addTask(titleVal, descVal);
        else showToast('Please enter a task title', '#f97316');
      } else {
        if(titleVal) addAnnouncement(titleVal, descVal);
        else showToast('Please enter announcement title', '#f97316');
      }
      closeModal();
    }

    function updateStatsNumbers() {
      const pendingElem = document.getElementById('pendingAssignments');
      if(pendingElem) {
        pendingElem.innerText = tasks.length;
      }
      const totalStudentsElem = document.getElementById('totalStudents');
      if(totalStudentsElem) totalStudentsElem.innerText = 128 + (tasks.length % 5);
      const aiElem = document.getElementById('aiInsights');
      if(aiElem) aiElem.innerHTML = (85 + (announcements.length % 15)) + '<span style="font-size:1.2rem;">%</span>';
    }

    function setCurrentDate() {
      const dateSpan = document.getElementById('currentDate');
      if(dateSpan) {
        const now = new Date();
        const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
        dateSpan.innerText = now.toLocaleDateString(undefined, options);
      }
    }

    function setAvatar() {
      const fullnameRaw = '<?php echo htmlspecialchars($fullname); ?>';
      const names = fullnameRaw.split(' ');
      let initials = (names[0]?.[0] || 'T') + (names[1]?.[0] || 'R');
      const avatarDiv = document.getElementById('avatarInitials');
      if(avatarDiv) avatarDiv.innerText = initials.toUpperCase();
      const greetSpan = document.getElementById('greetName');
      if(greetSpan && names[0]) greetSpan.innerText = names[0];
    }

    // Event bindings
    if(quickTaskBtn) quickTaskBtn.addEventListener('click', () => openModal('task'));
    if(newAnnounceBtn) newAnnounceBtn.addEventListener('click', () => openModal('announce'));
    if(closeModalBtn) closeModalBtn.addEventListener('click', closeModal);
    if(confirmModalBtn) confirmModalBtn.addEventListener('click', onConfirm);
    if(modal) modal.addEventListener('click', (e) => { if(e.target === modal) closeModal(); });

    // Button handlers for other pages
    const createClassBtn = document.getElementById('createClassBtn');
    const createAssignmentBtn = document.getElementById('createAssignmentBtn');
    const composeMsgBtn = document.getElementById('composeMsgBtn');
    const refreshAnalyticsBtn = document.getElementById('refreshAnalyticsBtn');

    if(createClassBtn) {
      createClassBtn.addEventListener('click', () => showToast("Create class feature coming soon", "#60a5fa"));
    }
    if(composeMsgBtn) {
      composeMsgBtn.addEventListener('click', () => showToast("Compose message feature coming soon", "#60a5fa"));
    }
    if(refreshAnalyticsBtn) {
      refreshAnalyticsBtn.addEventListener('click', () => showToast("Analytics refreshed", "#60a5fa"));
    }

    // Initialization
    loadFromStorage();
    renderTasks();
    renderAnnouncements();
    setCurrentDate();
    setAvatar();
    updateStatsNumbers();
  })();
</script>
</body>
</html>