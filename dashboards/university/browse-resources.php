<?php
// /dashboards/university/browse-resources.php

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

$authController = new AuthController();
$authController->requireLogin();

// ============================================
// CHECK USER ROLE
// ============================================
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: /index.php');
    exit();
}

$educationLevel = strtolower($_SESSION['education_level'] ?? '');

if ($educationLevel !== 'university') {
    header('Location: /dashboards/primary/dashboard.php');
    exit();
}

$userId    = $_SESSION['user_id'];
$userName  = $_SESSION['name'] ?? $_SESSION['full_name'] ?? 'Student';
$userEmail = $_SESSION['email'] ?? 'student@university.edu';

// ============================================
// GET SEARCH PARAMETERS
// ============================================
$courseSearch = isset($_GET['course']) ? trim($_GET['course']) : '';
$resourceType = isset($_GET['type']) ? trim($_GET['type']) : 'all';
$searchQuery  = isset($_GET['search']) ? trim($_GET['search']) : '';

$pdo = getDBConnection();

// ============================================
// CREATE TABLES
// ============================================
try {

    // COURSES TABLE
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS university_courses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            course_code VARCHAR(20) NOT NULL,
            course_name VARCHAR(200) NOT NULL,
            department VARCHAR(100),
            description TEXT,
            credits INT DEFAULT 3,
            semester INT,
            year_level INT,

            UNIQUE KEY unique_course (course_code),
            INDEX idx_course_name (course_name),
            INDEX idx_department (department)
        )
    ");

    // RESOURCES TABLE
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS course_resources (
            id INT AUTO_INCREMENT PRIMARY KEY,

            course_id INT NOT NULL,

            title VARCHAR(255) NOT NULL,
            description TEXT,

            resource_type VARCHAR(50) DEFAULT 'document',

            file_path VARCHAR(500),

            youtube_url VARCHAR(500),
            youtube_embed VARCHAR(500),

            is_youtube TINYINT DEFAULT 0,

            uploaded_by INT,
            uploaded_by_name VARCHAR(100),

            subject_topic VARCHAR(200),

            semester INT,
            academic_year VARCHAR(20),

            download_count INT DEFAULT 0,
            view_count INT DEFAULT 0,

            status VARCHAR(20) DEFAULT 'published',

            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

            FOREIGN KEY (course_id)
            REFERENCES university_courses(id)
            ON DELETE CASCADE,

            INDEX idx_course_id (course_id),
            INDEX idx_resource_type (resource_type),
            INDEX idx_subject (subject_topic)
        )
    ");

    // ============================================
    // INSERT SAMPLE COURSES
    // ============================================
    $checkCourses = $pdo->query("SELECT COUNT(*) FROM university_courses")->fetchColumn();

    if ($checkCourses == 0) {

        $sampleCourses = [

            ['NURS101', 'Introduction to Nursing', 'Nursing', 'Fundamentals of nursing practice and patient care', 3, 1, 1],

            ['NURS201', 'Medical Surgical Nursing', 'Nursing', 'Adult patient care and surgery nursing', 4, 2, 2],

            ['CS101', 'Introduction to Computer Science', 'Computer Science', 'Programming fundamentals and algorithms', 3, 1, 1],

            ['CS201', 'Data Structures and Algorithms', 'Computer Science', 'Advanced programming concepts', 4, 2, 2],

            ['MATH101', 'Calculus I', 'Mathematics', 'Limits derivatives and integration', 4, 1, 1],

            ['ENG101', 'English Composition', 'English', 'Academic writing and communication', 3, 1, 1],

            ['BUS101', 'Introduction to Business', 'Business', 'Business fundamentals and management', 3, 1, 1]

        ];

        $insertCourse = $pdo->prepare("
            INSERT INTO university_courses
            (
                course_code,
                course_name,
                department,
                description,
                credits,
                semester,
                year_level
            )

            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($sampleCourses as $course) {
            $insertCourse->execute($course);
        }
    }

    // ============================================
    // INSERT SAMPLE RESOURCES
    // ============================================
    $checkResources = $pdo->query("SELECT COUNT(*) FROM course_resources")->fetchColumn();

    if ($checkResources == 0) {

        $courses = [];

        $stmt = $pdo->query("
            SELECT id, course_code
            FROM university_courses
        ");

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $courses[$row['course_code']] = $row['id'];
        }

        $sampleResources = [

            [
                $courses['CS101'],
                'Python Programming Notes',
                'Complete python notes for beginners',
                'note',
                '/uploads/resources/python-notes.pdf',
                '',
                '',
                0,
                'Python Programming',
                1
            ],

            [
                $courses['CS201'],
                'Data Structures Tutorial',
                'Learn arrays linked lists trees and stacks',
                'video',
                '',
                'https://www.youtube.com/watch?v=RBSGKlAvoiM',
                'https://www.youtube.com/embed/RBSGKlAvoiM',
                1,
                'Data Structures',
                2
            ],

            [
                $courses['NURS101'],
                'IV Therapy Notes',
                'Intravenous therapy procedures',
                'note',
                '/uploads/resources/iv-therapy.pdf',
                '',
                '',
                0,
                'IV Therapy',
                1
            ],

            [
                $courses['MATH101'],
                'Calculus Past Papers',
                'Past papers with solutions',
                'past_paper',
                '/uploads/resources/calculus.pdf',
                '',
                '',
                0,
                'Calculus',
                1
            ]
        ];

        $insertResource = $pdo->prepare("
            INSERT INTO course_resources
            (
                course_id,
                title,
                description,
                resource_type,
                file_path,
                youtube_url,
                youtube_embed,
                is_youtube,
                subject_topic,
                semester
            )

            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($sampleResources as $resource) {
            $insertResource->execute($resource);
        }
    }

} catch (Exception $e) {

    error_log("Setup Error: " . $e->getMessage());
}

// ============================================
// SEARCH SYSTEM
// ============================================

$courses          = [];
$selectedCourse   = null;
$resources        = [];
$featuredResources = [];

try {

    // ============================================
    // ADVANCED COURSE + UNIT SEARCH
    // ============================================

    if (!empty($courseSearch)) {

        $stmt = $pdo->prepare("

            SELECT DISTINCT

                uc.id,
                uc.course_code,
                uc.course_name,
                uc.department,
                uc.description,
                uc.credits,
                uc.semester,
                uc.year_level,

                cr.subject_topic,
                cr.title AS resource_title

            FROM university_courses uc

            LEFT JOIN course_resources cr
                ON uc.id = cr.course_id

            WHERE

                uc.course_name LIKE :search
                OR uc.course_code LIKE :search
                OR uc.department LIKE :search

                OR cr.subject_topic LIKE :search
                OR cr.title LIKE :search
                OR cr.description LIKE :search

            ORDER BY

                CASE

                    WHEN uc.course_name LIKE :exact THEN 1
                    WHEN uc.course_code LIKE :exact THEN 2
                    WHEN cr.subject_topic LIKE :exact THEN 3
                    WHEN uc.course_name LIKE :starts THEN 4

                    ELSE 5

                END,

                uc.course_name ASC

            LIMIT 20
        ");

        $searchTerm = "%$courseSearch%";
        $exactTerm  = "$courseSearch";
        $startsTerm = "$courseSearch%";

        $stmt->bindParam(':search', $searchTerm);
        $stmt->bindParam(':exact', $exactTerm);
        $stmt->bindParam(':starts', $startsTerm);

        $stmt->execute();

        $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ============================================
    // SELECT COURSE RESOURCES
    // ============================================

    if (isset($_GET['course_id']) && !empty($_GET['course_id'])) {

        $courseId = intval($_GET['course_id']);

        $stmt = $pdo->prepare("
            SELECT *
            FROM university_courses
            WHERE id = ?
        ");

        $stmt->execute([$courseId]);

        $selectedCourse = $stmt->fetch(PDO::FETCH_ASSOC);

        $resourceParams = [$courseId];

        $resourceConditions = [
            "course_id = ?",
            "status = 'published'"
        ];

        if ($resourceType !== 'all') {

            if ($resourceType === 'youtube') {

                $resourceConditions[] = "is_youtube = 1";

            } else {

                $resourceConditions[] = "resource_type = ?";
                $resourceParams[] = $resourceType;
            }
        }

        if (!empty($searchQuery)) {

            $resourceConditions[] = "
                (
                    title LIKE ?
                    OR description LIKE ?
                    OR subject_topic LIKE ?
                )
            ";

            $searchTerm = "%$searchQuery%";

            $resourceParams[] = $searchTerm;
            $resourceParams[] = $searchTerm;
            $resourceParams[] = $searchTerm;
        }

        $whereClause = implode(" AND ", $resourceConditions);

        $stmt = $pdo->prepare("
            SELECT *
            FROM course_resources
            WHERE $whereClause
            ORDER BY created_at DESC
        ");

        $stmt->execute($resourceParams);

        $resources = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ============================================
    // FEATURED RESOURCES
    // ============================================

    $featuredStmt = $pdo->query("

        SELECT

            cr.*,
            c.course_name,
            c.course_code

        FROM course_resources cr

        JOIN university_courses c
            ON cr.course_id = c.id

        WHERE cr.status = 'published'

        ORDER BY
            (cr.download_count + cr.view_count) DESC,
            cr.created_at DESC

        LIMIT 6
    ");

    $featuredResources = $featuredStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("Database Error: " . $e->getMessage());
}

// ============================================
// PROFILE
// ============================================

$profilePicture = '';

try {

    $stmt = $pdo->prepare("
        SELECT profile_picture
        FROM users
        WHERE id = ?
    ");

    $stmt->execute([$userId]);

    $userData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($userData) {
        $profilePicture = $userData['profile_picture'] ?? '';
    }

} catch (Exception $e) {
}

// ============================================
// HELPERS
// ============================================

function getProfilePictureUrl($path)
{
    if (empty($path)) {
        return '/assets/images/default-avatar.png';
    }

    if (strpos($path, 'uploads/') === 0) {
        return '/' . $path;
    }

    if (strpos($path, '/uploads/') === 0) {
        return $path;
    }

    return '/assets/images/default-avatar.png';
}

$nameParts = explode(' ', $userName);

$initials = strtoupper(
    substr($nameParts[0], 0, 1) .
    (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : '')
);

$profilePicturePath = getProfilePictureUrl($profilePicture);

function getResourceIcon($type, $isYoutube = false)
{
    if ($isYoutube) {
        return 'fab fa-youtube';
    }

    return match ($type) {

        'past_paper' => 'fas fa-file-pdf',
        'note'       => 'fas fa-sticky-note',
        'textbook'   => 'fas fa-book',
        'video'      => 'fas fa-video',

        default      => 'fas fa-file-alt'
    };
}

function getResourceColor($type, $isYoutube = false)
{
    if ($isYoutube) {
        return '#FF0000';
    }

    return match ($type) {

        'past_paper' => '#DA121A',
        'note'       => '#e67e22',
        'textbook'   => '#8B4513',
        'video'      => '#078930',

        default      => '#0F47AF'
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Browse Resources · ZEST SSD</title>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
>

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:Arial,sans-serif;
}

body{
    background:#f1f5f9;
}

.header{
    background:white;
    padding:15px 30px;
    display:flex;
    justify-content:space-between;
    align-items:center;
}

.logo{
    font-size:24px;
    font-weight:bold;
    color:#0F47AF;
}

.avatar{
    width:45px;
    height:45px;
    border-radius:50%;
    background:#0F47AF;
    color:white;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:bold;
}

.hero{
    background:linear-gradient(135deg,#0F47AF,#078930);
    color:white;
    padding:60px 20px;
    text-align:center;
}

.hero h1{
    font-size:40px;
    margin-bottom:20px;
}

.search-box{
    max-width:700px;
    margin:auto;
    display:flex;
    background:white;
    border-radius:50px;
    overflow:hidden;
}

.search-box input{
    flex:1;
    padding:18px 25px;
    border:none;
    outline:none;
    font-size:16px;
}

.search-box button{
    padding:18px 35px;
    border:none;
    background:#DA121A;
    color:white;
    cursor:pointer;
    font-weight:bold;
}

.container{
    padding:40px;
}

.course-results{
    display:grid;
    grid-template-columns:repeat(auto-fill,minmax(320px,1fr));
    gap:20px;
}

.course-card{
    background:white;
    border-radius:18px;
    overflow:hidden;
    transition:0.3s;
}

.course-card:hover{
    transform:translateY(-5px);
}

.course-header{
    background:linear-gradient(135deg,#0F47AF,#078930);
    color:white;
    padding:20px;
}

.course-code{
    font-size:13px;
    opacity:0.9;
}

.course-name{
    font-size:20px;
    margin-top:8px;
    font-weight:bold;
}

.course-body{
    padding:20px;
}

.course-desc{
    margin-top:12px;
    color:#475569;
    font-size:14px;
    line-height:1.5;
}

.view-btn{
    display:inline-block;
    margin-top:20px;
    padding:10px 18px;
    background:#0F47AF;
    color:white;
    text-decoration:none;
    border-radius:30px;
    font-size:14px;
}

.empty-state{
    text-align:center;
    background:white;
    padding:60px;
    border-radius:20px;
}

</style>

</head>

<body>

<div class="header">

    <div class="logo">
        ZEST SSD
    </div>

    <div class="avatar">

        <?php if (!empty($profilePicturePath) && $profilePicturePath != '/assets/images/default-avatar.png'): ?>

            <img
                src="<?php echo htmlspecialchars($profilePicturePath); ?>"
                style="width:100%;height:100%;object-fit:cover;border-radius:50%;"
            >

        <?php else: ?>

            <?php echo htmlspecialchars($initials); ?>

        <?php endif; ?>

    </div>

</div>

<!-- HERO -->

<div class="hero">

    <h1>
        <i class="fas fa-search"></i>
        Search Units & Courses
    </h1>

    <p>
        Search by course, unit, topic, subject or code
    </p>

    <form method="GET" class="search-box">

        <input
            type="text"
            name="course"
            placeholder="Search course, unit, topic or code... e.g. Nursing, Python, IV Therapy, CS101..."
            value="<?php echo htmlspecialchars($courseSearch); ?>"
        >

        <button type="submit">
            <i class="fas fa-search"></i>
            Search
        </button>

    </form>

</div>

<!-- CONTENT -->

<div class="container">

<?php if (!empty($courseSearch)): ?>

    <h2 style="margin-bottom:25px;">
        Search Results for:
        "<?php echo htmlspecialchars($courseSearch); ?>"
    </h2>

    <?php if (!empty($courses)): ?>

        <div class="course-results">

            <?php foreach ($courses as $course): ?>

                <div class="course-card">

                    <div class="course-header">

                        <div class="course-code">
                            <?php echo htmlspecialchars($course['course_code']); ?>
                        </div>

                        <div class="course-name">
                            <?php echo htmlspecialchars($course['course_name']); ?>
                        </div>

                    </div>

                    <div class="course-body">

                        <div style="font-size:14px;color:#475569;">

                            <i class="fas fa-building"></i>

                            <?php echo htmlspecialchars($course['department']); ?>

                        </div>

                        <div class="course-desc">

                            <?php echo htmlspecialchars(substr($course['description'] ?? '', 0, 120)); ?>...

                        </div>

                        <?php if (!empty($course['subject_topic'])): ?>

                            <div
                                style="
                                    margin-top:12px;
                                    padding:10px;
                                    background:#eff6ff;
                                    border-radius:10px;
                                    color:#0F47AF;
                                    font-size:13px;
                                    font-weight:bold;
                                "
                            >

                                <i class="fas fa-book"></i>

                                Matching Unit:
                                <?php echo htmlspecialchars($course['subject_topic']); ?>

                            </div>

                        <?php endif; ?>

                        <a
                            href="?course_id=<?php echo $course['id']; ?>"
                            class="view-btn"
                        >
                            View Resources
                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <i
                class="fas fa-search"
                style="font-size:50px;margin-bottom:20px;color:#0F47AF;"
            ></i>

            <h2>No Results Found</h2>

            <p style="margin-top:10px;color:#64748b;">

                Try searching for:
                Nursing,
                Python,
                Data Structures,
                IV Therapy,
                Calculus,
                CS101

            </p>

        </div>

    <?php endif; ?>

<?php endif; ?>

</div>

</body>
</html>