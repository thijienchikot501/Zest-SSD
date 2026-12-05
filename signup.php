<?php
session_start();

// ==============================================
//  COMPLETE STUDENT & TEACHER SIGNUP SYSTEM
//  With University Course & School Fields
//  Database: if0_41432984_school
// ==============================================

// Initialize message variables
$error = '';
$success = '';
$formData = [];

// Database connection
$db = null;
try {
    $host = 'sql309.infinityfree.com';
    $dbname = 'if0_41432984_school';
    $username = 'if0_41432984';
    $password = 'qMN0c84AU9pc';
    
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Create universities table if it doesn't exist
    $db->exec("CREATE TABLE IF NOT EXISTS `universities` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `name` varchar(255) NOT NULL,
        `country` varchar(100) DEFAULT NULL,
        `status` enum('active','inactive') DEFAULT 'active',
        `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Create courses table if it doesn't exist
    $db->exec("CREATE TABLE IF NOT EXISTS `courses` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `name` varchar(255) NOT NULL,
        `university_id` int(11) DEFAULT NULL,
        `faculty` varchar(255) DEFAULT NULL,
        `duration_years` int(11) DEFAULT NULL,
        `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `university_id` (`university_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Check if columns exist in users table and add if missing
    try {
        $db->exec("ALTER TABLE `users` 
            ADD COLUMN IF NOT EXISTS `university_id` INT NULL AFTER `profile_picture`,
            ADD COLUMN IF NOT EXISTS `course_name` VARCHAR(255) NULL AFTER `university_id`,
            ADD COLUMN IF NOT EXISTS `year_of_study` VARCHAR(10) NULL AFTER `course_name`,
            ADD COLUMN IF NOT EXISTS `student_id_number` VARCHAR(100) NULL AFTER `year_of_study`,
            ADD COLUMN IF NOT EXISTS `custom_university` VARCHAR(255) NULL AFTER `student_id_number`");
        
        // Add indexes for better performance
        $db->exec("ALTER TABLE `users` ADD INDEX IF NOT EXISTS `idx_university_id` (`university_id`)");
        $db->exec("ALTER TABLE `users` ADD INDEX IF NOT EXISTS `idx_course_name` (`course_name`)");
    } catch (PDOException $e) {
        // Columns might already exist, continue
    }
    
    // Insert default universities and courses for South Sudan
    $stmt = $db->prepare("SELECT COUNT(*) FROM universities");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $db->exec("INSERT INTO `universities` (`name`, `country`) VALUES
            ('University of Juba', 'South Sudan'),
            ('Upper Nile University', 'South Sudan'),
            ('University of Bahr El Ghazal', 'South Sudan'),
            ('John Garang University of Science and Technology', 'South Sudan'),
            ('Dr. John Garang Memorial University', 'South Sudan'),
            ('University of Northern Bahr El Ghazal', 'South Sudan'),
            ('Rumbek University', 'South Sudan'),
            ('Starford International University', 'South Sudan'),
            ('Catholic University of South Sudan', 'South Sudan'),
            ('African Christian University', 'South Sudan'),
            ('Makerere University', 'Uganda'),
            ('University of Nairobi', 'Kenya'),
            ('Kenyatta University', 'Kenya'),
            ('University of Khartoum', 'Sudan'),
            ('Ahfad University for Women', 'Sudan')");
        
        $db->exec("INSERT INTO `courses` (`name`, `faculty`, `duration_years`) VALUES
            ('Bachelor of Medicine and Surgery', 'Medicine', 5),
            ('Bachelor of Pharmacy', 'Medicine', 4),
            ('Bachelor of Nursing', 'Medicine', 4),
            ('Bachelor of Public Health', 'Medicine', 4),
            ('Bachelor of Science in Computer Science', 'Engineering & Technology', 4),
            ('Bachelor of Science in Information Technology', 'Engineering & Technology', 4),
            ('Bachelor of Engineering (Civil)', 'Engineering & Technology', 5),
            ('Bachelor of Engineering (Electrical)', 'Engineering & Technology', 5),
            ('Bachelor of Engineering (Mechanical)', 'Engineering & Technology', 5),
            ('Bachelor of Science in Agriculture', 'Agriculture', 4),
            ('Bachelor of Science in Veterinary Medicine', 'Agriculture', 5),
            ('Bachelor of Laws (LLB)', 'Law', 4),
            ('Bachelor of Arts in Economics', 'Economics & Social Sciences', 4),
            ('Bachelor of Arts in Political Science', 'Economics & Social Sciences', 4),
            ('Bachelor of Arts in Sociology', 'Economics & Social Sciences', 4),
            ('Bachelor of Business Administration', 'Business', 4),
            ('Bachelor of Commerce', 'Business', 4),
            ('Bachelor of Accounting', 'Business', 4),
            ('Bachelor of Education', 'Education', 4),
            ('Bachelor of Arts in English', 'Arts & Humanities', 4),
            ('Bachelor of Arts in History', 'Arts & Humanities', 4),
            ('Bachelor of Journalism', 'Arts & Humanities', 4),
            ('Diploma in Computer Science', 'Engineering & Technology', 2),
            ('Diploma in Business Administration', 'Business', 2),
            ('Certificate in Information Technology', 'Engineering & Technology', 1)");
    }
    
} catch(PDOException $e) {
    $error = "Database connection error: " . $e->getMessage();
}

// Redirect logged in users to dashboard
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? '';
    $educationLevel = $_SESSION['education_level'] ?? '';
    
    if ($role === 'admin') {
        header('Location: /dashboards/admin/dashboard.php');
    } elseif ($role === 'teacher') {
        header('Location: /dashboards/teacher/dashboard.php');
    } elseif ($role === 'student') {
        if ($educationLevel === 'primary8' || $educationLevel === 'primary') {
            header('Location: /dashboards/primary/dashboard.php');
        } elseif ($educationLevel === 'secondary') {
            header('Location: /dashboards/secondary/dashboard.php');
        } elseif ($educationLevel === 'university') {
            header('Location: /dashboards/university/dashboard.php');
        } else {
            header('Location: /dashboards/primary/dashboard.php');
        }
    } else {
        header('Location: /index.php');
    }
    exit();
}

// Get universities and courses for dropdowns
$universities = [];
$courses = [];
try {
    $uniStmt = $db->query("SELECT id, name FROM universities WHERE status = 'active' ORDER BY name");
    $universities = $uniStmt->fetchAll();
    
    $courseStmt = $db->query("SELECT id, name, faculty, duration_years FROM courses ORDER BY name");
    $courses = $courseStmt->fetchAll();
} catch (PDOException $e) {
    // Silently fail
}

// ===== PROCESS FORM SUBMISSION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // ===== STUDENT REGISTRATION WITH UNIVERSITY DETAILS =====
    if ($_POST['action'] === 'student_signup') {
        
        // Get form data
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $educationLevel = $_POST['education_level'] ?? '';
        $country = $_POST['country'] ?? '';
        $phone = $_POST['phone'] ?? '';
        
        // University-specific fields
        $universityId = $_POST['university_id'] ?? null;
        $yearOfStudy = $_POST['year_of_study'] ?? '';
        $studentId = trim($_POST['student_id_number'] ?? '');
        $customUniversity = trim($_POST['custom_university'] ?? '');
        $customCourse = trim($_POST['custom_course'] ?? '');
        $courseName = null;
        
        // Validate
        $errors = [];
        
        if (empty($fullName)) {
            $errors[] = "Full name is required";
        }
        
        if (empty($email)) {
            $errors[] = "Email is required";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        if (empty($password)) {
            $errors[] = "Password is required";
        } elseif (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters";
        }
        
        if (empty($educationLevel)) {
            $errors[] = "Education level is required";
        }
        
        // Handle university-specific fields
        $finalUniversityId = null;
        $finalCourseName = null;
        
        if ($educationLevel === 'university') {
            // Handle custom university
            if ($universityId === 'other' && !empty($customUniversity)) {
                $customUniversityName = ucwords(trim($customUniversity));
                // Check if university exists
                $checkUni = $db->prepare("SELECT id FROM universities WHERE name = ?");
                $checkUni->execute([$customUniversityName]);
                if ($checkUni->rowCount() > 0) {
                    $finalUniversityId = $checkUni->fetchColumn();
                } else {
                    // Insert new university
                    $insertUni = $db->prepare("INSERT INTO universities (name, country, status) VALUES (?, ?, 'active')");
                    $insertUni->execute([$customUniversityName, $country]);
                    $finalUniversityId = $db->lastInsertId();
                }
            } else if ($universityId && $universityId !== 'other') {
                $finalUniversityId = $universityId;
            }
            
            // Handle custom course
            if (!empty($customCourse)) {
                $finalCourseName = ucwords(trim($customCourse));
            } else {
                // Get course name from course_id if selected from dropdown
                if (!empty($_POST['course_id']) && $_POST['course_id'] !== 'other') {
                    $getCourse = $db->prepare("SELECT name FROM courses WHERE id = ?");
                    $getCourse->execute([$_POST['course_id']]);
                    $finalCourseName = $getCourse->fetchColumn();
                } else if (!empty($_POST['course_name'])) {
                    $finalCourseName = $_POST['course_name'];
                }
            }
            
            if (empty($finalUniversityId) && empty($customUniversity)) {
                $errors[] = "University is required for university students";
            }
            
            if (empty($finalCourseName)) {
                $errors[] = "Course of study is required for university students";
            }
            
            if (empty($yearOfStudy)) {
                $errors[] = "Year of study is required";
            }
        }
        
        // Map education level for database
        if ($educationLevel === 'primary') {
            $dbEducationLevel = 'primary8';
        } elseif ($educationLevel === 'secondary') {
            $dbEducationLevel = 'secondary';
        } elseif ($educationLevel === 'university') {
            $dbEducationLevel = 'university';
        } else {
            $dbEducationLevel = 'primary8';
        }
        
        // Check if email already exists
        if (empty($errors)) {
            try {
                $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ?");
                $checkStmt->execute([$email]);
                if ($checkStmt->rowCount() > 0) {
                    $errors[] = "Email already registered. Please login instead.";
                }
            } catch (PDOException $e) {
                $errors[] = "Database error: " . $e->getMessage();
            }
        }
        
        // Process profile picture if uploaded
        $profilePicturePath = null;
        if (empty($errors) && isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/uploads/profile_picture/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $fileExt = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            if (in_array($fileExt, $allowedExts)) {
                if ($_FILES['profile_picture']['size'] <= 2 * 1024 * 1024) {
                    $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $fullName) . '.' . $fileExt;
                    $filePath = $uploadDir . $fileName;
                    
                    if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $filePath)) {
                        $profilePicturePath = '/uploads/profile_picture/' . $fileName;
                    }
                } else {
                    $errors[] = "Profile picture must be less than 2MB";
                }
            } else {
                $errors[] = "Profile picture must be JPG, PNG, or GIF";
            }
        }
        
        // If no errors, insert into database
        if (empty($errors)) {
            try {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                
                // Insert using the new columns
                $insertStmt = $db->prepare("
                    INSERT INTO users (
                        full_name, email, password, role, education_level, 
                        country, phone, profile_picture,
                        university_id, course_name, year_of_study, student_id_number, custom_university,
                        status, created_at
                    ) VALUES (
                        ?, ?, ?, 'student', ?, 
                        ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        'active', NOW()
                    )
                ");
                
                $insertStmt->execute([
                    $fullName,
                    $email,
                    $hashedPassword,
                    $dbEducationLevel,
                    $country,
                    $phone,
                    $profilePicturePath,
                    $finalUniversityId,
                    $finalCourseName,
                    $yearOfStudy,
                    $studentId,
                    $customUniversity
                ]);
                
                $userId = $db->lastInsertId();
                
                $success = "Registration successful! You can now login.";
                
                // Clear form data
                $_POST = array();
                
            } catch (PDOException $e) {
                $error = "Registration failed: " . $e->getMessage();
            }
        } else {
            $error = implode("<br>", $errors);
            // Store form data for repopulation
            $formData = $_POST;
        }
    }
    
    // ===== TEACHER REGISTRATION =====
    elseif ($_POST['action'] === 'teacher_signup') {
        
        // Get form data
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $country = $_POST['country'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $institution = trim($_POST['institution'] ?? '');
        $teacherRole = $_POST['teacher_role'] ?? '';
        $yearsExperience = $_POST['years_experience'] ?? '';
        $subjects = isset($_POST['subjects']) ? implode(', ', $_POST['subjects']) : '';
        
        // Validate
        $errors = [];
        
        if (empty($fullName)) {
            $errors[] = "Full name is required";
        }
        
        if (empty($email)) {
            $errors[] = "Email is required";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        if (empty($password)) {
            $errors[] = "Password is required";
        } elseif (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters";
        }
        
        if (empty($institution)) {
            $errors[] = "Institution name is required";
        }
        
        if (empty($teacherRole)) {
            $errors[] = "Teacher role is required";
        }
        
        if (empty($subjects)) {
            $errors[] = "Please select at least one subject you teach";
        }
        
        // Check if email already exists
        if (empty($errors)) {
            try {
                $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ?");
                $checkStmt->execute([$email]);
                if ($checkStmt->rowCount() > 0) {
                    $errors[] = "Email already registered.";
                }
            } catch (PDOException $e) {
                $errors[] = "Database error: " . $e->getMessage();
            }
        }
        
        // Process profile picture if uploaded
        $profilePicturePath = null;
        if (empty($errors) && isset($_FILES['teacher_profile_picture']) && $_FILES['teacher_profile_picture']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/uploads/profile_picture/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $fileExt = strtolower(pathinfo($_FILES['teacher_profile_picture']['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            if (in_array($fileExt, $allowedExts)) {
                if ($_FILES['teacher_profile_picture']['size'] <= 2 * 1024 * 1024) {
                    $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $fullName) . '.' . $fileExt;
                    $filePath = $uploadDir . $fileName;
                    
                    if (move_uploaded_file($_FILES['teacher_profile_picture']['tmp_name'], $filePath)) {
                        $profilePicturePath = '/uploads/profile_picture/' . $fileName;
                    }
                } else {
                    $errors[] = "Profile picture must be less than 2MB";
                }
            } else {
                $errors[] = "Profile picture must be JPG, PNG, or GIF";
            }
        }
        
        // If no errors, insert into database
        if (empty($errors)) {
            try {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                
                // Start transaction
                $db->beginTransaction();
                
                // Insert into users table
                $insertStmt = $db->prepare("
                    INSERT INTO users (full_name, email, password, role, country, phone, profile_picture, status, created_at) 
                    VALUES (?, ?, ?, 'teacher', ?, ?, ?, 'pending', NOW())
                ");
                
                $insertStmt->execute([
                    $fullName,
                    $email,
                    $hashedPassword,
                    $country,
                    $phone,
                    $profilePicturePath
                ]);
                
                $userId = $db->lastInsertId();
                
                // Insert into teacher_details table
                $teacherStmt = $db->prepare("
                    INSERT INTO teacher_details (user_id, institution, role, years_experience, subjects, created_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                
                $teacherStmt->execute([
                    $userId,
                    $institution,
                    $teacherRole,
                    $yearsExperience,
                    $subjects
                ]);
                
                $db->commit();
                
                $success = "Registration successful! Your teacher account is pending admin approval.";
                
                // Clear form data
                $_POST = array();
                
            } catch (PDOException $e) {
                $db->rollBack();
                $error = "Registration failed: " . $e->getMessage();
            }
        } else {
            $error = implode("<br>", $errors);
            // Store form data for repopulation
            $formData = $_POST;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <title>ZEST SSD - Create Account | Student & Teacher Signup</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --gradient-primary: linear-gradient(135deg, #0F47AF, #078930);
            --gradient-secondary: linear-gradient(135deg, #078930, #DA121A);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
            --radius: 0.75rem;
            --radius-lg: 1rem;
            --radius-xl: 1.5rem;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--gradient);
            color: var(--dark);
            min-height: 100vh;
        }

        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            padding: 12px 0;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        @media (max-width: 640px) {
            .header-content {
                flex-direction: column;
            }
            .nav-links {
                order: 2;
            }
            .nav-actions {
                order: 3;
            }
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
            -webkit-text-fill-color: transparent;
        }

        .nav-links {
            display: flex;
            gap: 24px;
            list-style: none;
        }

        .nav-links a {
            text-decoration: none;
            color: var(--text-soft);
            font-weight: 500;
            transition: color 0.2s;
        }

        .nav-links a:hover {
            color: var(--primary);
        }

        .btn {
            padding: 8px 20px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--gradient);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .btn-secondary {
            background: white;
            border: 2px solid var(--border);
            color: var(--dark);
        }

        .btn-secondary:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .register-container {
            padding: 60px 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
        }

        .register-wrapper {
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            gap: 24px;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow-2xl);
        }

        @media (max-width: 1024px) {
            .register-wrapper {
                grid-template-columns: 1fr;
            }
        }

        .register-left {
            padding: 48px;
            background: linear-gradient(135deg, #0F47AF, #078930);
            color: white;
            position: relative;
            overflow: hidden;
        }

        @media (max-width: 768px) {
            .register-left {
                padding: 32px;
            }
        }

        .register-left::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
        }

        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .register-flag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 40px;
            backdrop-filter: blur(10px);
            margin-bottom: 30px;
            position: relative;
            z-index: 2;
        }

        .flag-stripe {
            width: 30px;
            height: 30px;
            background: linear-gradient(90deg, #000000 20%, #DA121A 20%, #DA121A 40%, #078930 40%, #078930 60%, #0F47AF 60%, #0F47AF 80%, #FCDD09 80%);
            border-radius: 6px;
        }

        .register-welcome-text {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 16px;
            line-height: 1.2;
            position: relative;
            z-index: 2;
        }

        @media (max-width: 768px) {
            .register-welcome-text {
                font-size: 2rem;
            }
        }

        .register-welcome-text span {
            color: var(--gold);
        }

        .register-welcome-subtext {
            font-size: 1rem;
            opacity: 0.95;
            margin-bottom: 30px;
            line-height: 1.6;
            position: relative;
            z-index: 2;
        }

        .register-features-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 16px;
            position: relative;
            z-index: 2;
        }

        .register-features-list li {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .register-features-list i {
            width: 32px;
            height: 32px;
            background: rgba(255, 255, 255, 0.15);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .register-right {
            padding: 48px;
            background: white;
        }

        @media (max-width: 768px) {
            .register-right {
                padding: 32px;
            }
        }

        .register-header h2 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .register-header p {
            color: var(--text-soft);
            margin-bottom: 24px;
        }

        .signup-option-card {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 24px;
            border: 2px solid var(--border);
            border-radius: 20px;
            margin-bottom: 20px;
            cursor: pointer;
            transition: all 0.3s;
        }

        @media (max-width: 480px) {
            .signup-option-card {
                flex-direction: column;
                text-align: center;
            }
        }

        .signup-option-card:hover {
            border-color: var(--primary);
            transform: translateY(-4px);
            box-shadow: var(--shadow);
        }

        .signup-option-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }

        .signup-option-content {
            flex: 1;
        }

        .signup-option-content h5 {
            font-size: 1.2rem;
            margin-bottom: 4px;
        }

        .signup-option-content p {
            color: var(--text-soft);
            font-size: 0.85rem;
        }

        .signup-note {
            display: inline-block;
            padding: 4px 12px;
            background: var(--gradient);
            color: white;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-top: 8px;
        }

        .signup-option-action {
            color: var(--primary);
            font-size: 1.2rem;
        }

        .register-footer {
            margin-top: 24px;
            text-align: center;
            color: var(--text-soft);
            font-size: 0.85rem;
        }

        .register-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }

        .alert {
            padding: 14px 18px;
            border-radius: 16px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.85rem;
        }

        .alert-danger {
            background: rgba(218, 18, 26, 0.1);
            border: 1px solid rgba(218, 18, 26, 0.2);
            color: var(--accent);
        }

        .alert-success {
            background: rgba(7, 137, 48, 0.1);
            border: 1px solid rgba(7, 137, 48, 0.2);
            color: var(--secondary);
        }

        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(10px);
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
        }

        .modal-overlay.show {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            padding: 32px;
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        @media (max-width: 640px) {
            .modal-content {
                padding: 24px;
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 2px solid var(--border);
        }

        .modal-header h3 {
            font-size: 1.4rem;
            font-weight: 700;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.8rem;
            cursor: pointer;
            color: var(--text-soft);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 0.85rem;
        }

        .required::after {
            content: '*';
            color: var(--accent);
            margin-left: 4px;
        }

        .form-input, .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width: 640px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-soft);
        }

        .subjects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            gap: 10px;
            max-height: 250px;
            overflow-y: auto;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: var(--bg-light);
        }

        .subject-checkbox {
            display: none;
        }

        .subject-label {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border: 2px solid var(--border);
            border-radius: 10px;
            background: white;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.2s;
        }

        .subject-checkbox:checked + .subject-label {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .teacher-request-info {
            background: rgba(252, 221, 9, 0.1);
            border: 1px solid rgba(252, 221, 9, 0.2);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 24px;
        }

        .teacher-request-info h4 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            color: #b45309;
        }

        .profile-picture-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 24px;
        }

        .profile-picture-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: var(--bg-light);
            border: 3px solid var(--border);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            margin-bottom: 12px;
            transition: all 0.3s;
        }

        .profile-picture-preview:hover {
            border-color: var(--primary);
            transform: scale(1.05);
        }

        .profile-picture-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-picture-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            color: var(--text-soft);
        }

        .profile-picture-upload-label {
            padding: 8px 16px;
            background: var(--bg-light);
            border: 2px dashed var(--border);
            border-radius: 30px;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .profile-picture-upload-label:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .profile-picture-input {
            display: none;
        }

        .button-group {
            display: flex;
            gap: 16px;
            margin-top: 24px;
        }

        .button-group button {
            flex: 1;
        }

        .error-message {
            color: var(--accent);
            font-size: 0.75rem;
            margin-top: 5px;
            display: none;
        }

        .help-text {
            font-size: 0.7rem;
            color: var(--text-soft);
            margin-top: 4px;
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="index.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
            </a>
            
            <ul class="nav-links">
                <li><a href="index.php">Home</a></li>
                <li><a href="#features">Features</a></li>
                <li><a href="#about">About</a></li>
                <li><a href="contact.php">Contact</a></li>
            </ul>
            
            <div class="nav-actions">
                <a href="login.php" class="btn btn-primary">
                    <i class="fas fa-sign-in-alt"></i>
                    Login
                </a>
            </div>
        </div>
    </header>

    <div class="register-container">
        <div class="container">
            <div class="register-wrapper">
                <div class="register-left">
                    <div class="register-flag">
                        <div class="flag-stripe"></div>
                        <span>Proudly South Sudanese</span>
                    </div>
                    <h1 class="register-welcome-text">
                        Join <span>ZEST SSD</span> Today
                    </h1>
                    <p class="register-welcome-subtext">
                        Create your account to access thousands of educational resources, connect with teachers, and track your learning journey.
                    </p>
                    <ul class="register-features-list">
                        <li><i class="fas fa-rocket"></i> Get started in minutes</li>
                        <li><i class="fas fa-book-open"></i> 5,000+ learning resources</li>
                        <li><i class="fas fa-chart-line"></i> Track your progress</li>
                        <li><i class="fas fa-users"></i> Join learning communities</li>
                    </ul>
                </div>
                
                <div class="register-right">
                    <div class="register-header">
                        <h2>Join ZEST SSD</h2>
                        <p>Choose your account type to get started</p>
                    </div>
                    
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($success)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo htmlspecialchars($success); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="signup-option-card" onclick="showStudentRegistration()">
                        <div class="signup-option-icon" style="background: var(--gradient-primary);">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <div class="signup-option-content">
                            <h5>Student Account</h5>
                            <p>Self-register and get instant access to learning materials.</p>
                            <span class="signup-note">Instant Access</span>
                        </div>
                        <div class="signup-option-action">
                            <i class="fas fa-arrow-right"></i>
                        </div>
                    </div>
                    
                    <div class="signup-option-card" onclick="showTeacherRegistration()">
                        <div class="signup-option-icon" style="background: var(--gradient-secondary);">
                            <i class="fas fa-chalkboard-teacher"></i>
                        </div>
                        <div class="signup-option-content">
                            <h5>Teacher Account</h5>
                            <p>Institutional verification required. Admin approval needed.</p>
                            <span class="signup-note">Admin Approval Required</span>
                        </div>
                        <div class="signup-option-action">
                            <i class="fas fa-arrow-right"></i>
                        </div>
                    </div>
                    
                    <div class="register-footer">
                        <p>Already have an account? <a href="login.php">Sign in here</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Student Registration Modal -->
    <div id="studentRegistrationModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-graduate"></i> Student Registration</h3>
                <button class="modal-close" onclick="closeStudentRegistrationModal()">&times;</button>
            </div>
            
            <form method="POST" action="" id="studentRegistrationForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="student_signup">
                
                <div class="profile-picture-container">
                    <div class="profile-picture-preview" onclick="document.getElementById('studentProfilePic').click()" id="studentPreviewContainer">
                        <div class="profile-picture-placeholder">
                            <i class="fas fa-user-circle fa-3x"></i>
                            <span>Add Photo</span>
                        </div>
                    </div>
                    <input type="file" id="studentProfilePic" name="profile_picture" class="profile-picture-input" accept="image/jpeg,image/jpg,image/png,image/gif" onchange="previewStudentProfilePicture(event)">
                    <label for="studentProfilePic" class="profile-picture-upload-label">
                        <i class="fas fa-upload"></i> Upload Profile Picture
                    </label>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Full Name</label>
                        <input type="text" name="full_name" class="form-input" placeholder="Your full name" value="<?php echo htmlspecialchars($formData['full_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Email Address</label>
                        <input type="email" name="email" class="form-input" placeholder="student@email.com" value="<?php echo htmlspecialchars($formData['email'] ?? ''); ?>" required>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="student_password" name="password" class="form-input" placeholder="Minimum 8 characters" required minlength="8">
                            <button type="button" class="password-toggle" onclick="toggleStudentPassword()">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Education Level</label>
                        <select name="education_level" id="education_level" class="form-select" required onchange="toggleUniversityFields()">
                            <option value="">Select Level</option>
                            <option value="primary" <?php echo ($formData['education_level'] ?? '') === 'primary' ? 'selected' : ''; ?>>Primary School</option>
                            <option value="secondary" <?php echo ($formData['education_level'] ?? '') === 'secondary' ? 'selected' : ''; ?>>Secondary School</option>
                            <option value="university" <?php echo ($formData['education_level'] ?? '') === 'university' ? 'selected' : ''; ?>>University / Tertiary</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Country</label>
                        <select name="country" class="form-select" required>
                            <option value="">Select Country</option>
                            <option value="South Sudan" <?php echo ($formData['country'] ?? '') === 'South Sudan' ? 'selected' : ''; ?>>South Sudan</option>
                            <option value="Kenya" <?php echo ($formData['country'] ?? '') === 'Kenya' ? 'selected' : ''; ?>>Kenya</option>
                            <option value="Uganda" <?php echo ($formData['country'] ?? '') === 'Uganda' ? 'selected' : ''; ?>>Uganda</option>
                            <option value="Tanzania" <?php echo ($formData['country'] ?? '') === 'Tanzania' ? 'selected' : ''; ?>>Tanzania</option>
                            <option value="Sudan" <?php echo ($formData['country'] ?? '') === 'Sudan' ? 'selected' : ''; ?>>Sudan</option>
                            <option value="Ethiopia" <?php echo ($formData['country'] ?? '') === 'Ethiopia' ? 'selected' : ''; ?>>Ethiopia</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone Number (Optional)</label>
                        <input type="tel" name="phone" class="form-input" placeholder="+211 900 000 000" value="<?php echo htmlspecialchars($formData['phone'] ?? ''); ?>">
                    </div>
                </div>
                
                <!-- University Specific Fields (Hidden by default) -->
                <div id="universityFields" style="display: none;">
                    <div class="form-group">
                        <label class="form-label required">University / Institution</label>
                        <select name="university_id" id="university_id" class="form-select" onchange="toggleCustomUniversity()">
                            <option value="">Select University</option>
                            <?php foreach ($universities as $uni): ?>
                                <option value="<?php echo $uni['id']; ?>" <?php echo (isset($formData['university_id']) && $formData['university_id'] == $uni['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($uni['name']); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="other">Other (Not Listed)</option>
                        </select>
                        <div id="customUniversityDiv" style="display: none; margin-top: 10px;">
                            <input type="text" name="custom_university" class="form-input" placeholder="Enter your university name" value="<?php echo htmlspecialchars($formData['custom_university'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Course of Study</label>
                        <select name="course_id" id="course_id" class="form-select" onchange="toggleCustomCourse()">
                            <option value="">Select Course</option>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?php echo $course['id']; ?>" <?php echo (isset($formData['course_id']) && $formData['course_id'] == $course['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($course['name']); ?> 
                                    <?php if ($course['faculty']): ?>(<?php echo htmlspecialchars($course['faculty']); ?>)<?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="other">Other (Not Listed)</option>
                        </select>
                        <div id="customCourseDiv" style="display: none; margin-top: 10px;">
                            <input type="text" name="custom_course" class="form-input" placeholder="Enter your course name" value="<?php echo htmlspecialchars($formData['custom_course'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label required">Year of Study</label>
                            <select name="year_of_study" class="form-select">
                                <option value="">Select Year</option>
                                <option value="1" <?php echo (isset($formData['year_of_study']) && $formData['year_of_study'] == '1') ? 'selected' : ''; ?>>1st Year (Freshman)</option>
                                <option value="2" <?php echo (isset($formData['year_of_study']) && $formData['year_of_study'] == '2') ? 'selected' : ''; ?>>2nd Year (Sophomore)</option>
                                <option value="3" <?php echo (isset($formData['year_of_study']) && $formData['year_of_study'] == '3') ? 'selected' : ''; ?>>3rd Year (Junior)</option>
                                <option value="4" <?php echo (isset($formData['year_of_study']) && $formData['year_of_study'] == '4') ? 'selected' : ''; ?>>4th Year (Senior)</option>
                                <option value="5" <?php echo (isset($formData['year_of_study']) && $formData['year_of_study'] == '5') ? 'selected' : ''; ?>>5th Year+</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Student ID Number (Optional)</label>
                            <input type="text" name="student_id_number" class="form-input" placeholder="University ID number" value="<?php echo htmlspecialchars($formData['student_id_number'] ?? ''); ?>">
                            <div class="help-text">For verification purposes</div>
                        </div>
                    </div>
                </div>
                
                <div class="button-group">
                    <button type="button" class="btn btn-secondary" onclick="closeStudentRegistrationModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Student Account</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Teacher Registration Modal -->
    <div id="teacherRegistrationModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-chalkboard-teacher"></i> Teacher Registration</h3>
                <button class="modal-close" onclick="closeTeacherRegistrationModal()">&times;</button>
            </div>
            
            <form method="POST" action="" id="teacherRegistrationForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="teacher_signup">
                
                <div class="profile-picture-container">
                    <div class="profile-picture-preview" onclick="document.getElementById('teacherProfilePic').click()" id="teacherPreviewContainer">
                        <div class="profile-picture-placeholder">
                            <i class="fas fa-user-circle fa-3x"></i>
                            <span>Add Photo</span>
                        </div>
                    </div>
                    <input type="file" id="teacherProfilePic" name="teacher_profile_picture" class="profile-picture-input" accept="image/jpeg,image/jpg,image/png,image/gif" onchange="previewTeacherProfilePicture(event)">
                    <label for="teacherProfilePic" class="profile-picture-upload-label">
                        <i class="fas fa-upload"></i> Upload Profile Picture
                    </label>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Full Name</label>
                        <input type="text" name="full_name" class="form-input" placeholder="Your full name" value="<?php echo htmlspecialchars($formData['full_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Email Address</label>
                        <input type="email" name="email" class="form-input" placeholder="teacher@institution.edu" value="<?php echo htmlspecialchars($formData['email'] ?? ''); ?>" required>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Country</label>
                        <select name="country" class="form-select" required>
                            <option value="">Select Country</option>
                            <option value="South Sudan" <?php echo ($formData['country'] ?? '') === 'South Sudan' ? 'selected' : ''; ?>>South Sudan</option>
                            <option value="Kenya" <?php echo ($formData['country'] ?? '') === 'Kenya' ? 'selected' : ''; ?>>Kenya</option>
                            <option value="Uganda" <?php echo ($formData['country'] ?? '') === 'Uganda' ? 'selected' : ''; ?>>Uganda</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" name="phone" class="form-input" placeholder="+211 900 000 000" value="<?php echo htmlspecialchars($formData['phone'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="teacher-request-info">
                    <h4><i class="fas fa-exclamation-triangle"></i> Verification Required</h4>
                    <p>Teacher accounts require institutional verification and admin approval. You'll receive email notification once your account is approved.</p>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Institution Name</label>
                        <input type="text" name="institution" class="form-input" placeholder="Official name of your school" value="<?php echo htmlspecialchars($formData['institution'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Role</label>
                        <select name="teacher_role" class="form-select" required>
                            <option value="">Select Role</option>
                            <option value="teacher" <?php echo (isset($formData['teacher_role']) && $formData['teacher_role'] === 'teacher') ? 'selected' : ''; ?>>School Teacher</option>
                            <option value="headteacher" <?php echo (isset($formData['teacher_role']) && $formData['teacher_role'] === 'headteacher') ? 'selected' : ''; ?>>Head Teacher</option>
                            <option value="lecturer" <?php echo (isset($formData['teacher_role']) && $formData['teacher_role'] === 'lecturer') ? 'selected' : ''; ?>>University Lecturer</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Years of Experience</label>
                    <select name="years_experience" class="form-select">
                        <option value="">Select years</option>
                        <option value="1" <?php echo (isset($formData['years_experience']) && $formData['years_experience'] == '1') ? 'selected' : ''; ?>>0-2 years</option>
                        <option value="3" <?php echo (isset($formData['years_experience']) && $formData['years_experience'] == '3') ? 'selected' : ''; ?>>3-5 years</option>
                        <option value="6" <?php echo (isset($formData['years_experience']) && $formData['years_experience'] == '6') ? 'selected' : ''; ?>>6-10 years</option>
                        <option value="11" <?php echo (isset($formData['years_experience']) && $formData['years_experience'] == '11') ? 'selected' : ''; ?>>11+ years</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label required">Subjects You Teach</label>
                    <div class="subjects-grid">
                        <?php
                        $allSubjects = ['Mathematics', 'English', 'Science', 'Social Studies', 'Biology', 'Chemistry', 'Physics', 'Geography', 'History', 'CRE', 'Kiswahili', 'Agriculture', 'Computer Studies', 'Business Studies', 'Economics'];
                        $selectedSubjects = isset($formData['subjects']) && is_array($formData['subjects']) ? $formData['subjects'] : [];
                        foreach ($allSubjects as $subject):
                        ?>
                        <div>
                            <input type="checkbox" id="teacher_subject_<?php echo preg_replace('/[^a-z0-9]/', '_', strtolower($subject)); ?>" name="subjects[]" value="<?php echo htmlspecialchars($subject); ?>" class="subject-checkbox" <?php echo in_array($subject, $selectedSubjects) ? 'checked' : ''; ?>>
                            <label for="teacher_subject_<?php echo preg_replace('/[^a-z0-9]/', '_', strtolower($subject)); ?>" class="subject-label">
                                <i class="fas fa-check"></i>
                                <?php echo htmlspecialchars($subject); ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="error-message" id="teacherSubjectsError">Please select at least one subject</div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label required">Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="teacher_password" name="password" class="form-input" placeholder="Minimum 8 characters" required minlength="8">
                            <button type="button" class="password-toggle" onclick="toggleTeacherPassword()">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Confirm Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="teacher_confirm_password" class="form-input" placeholder="Confirm password" required>
                            <button type="button" class="password-toggle" onclick="toggleTeacherConfirmPassword()">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="button-group">
                    <button type="button" class="btn btn-secondary" onclick="closeTeacherRegistrationModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Registration</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function showStudentRegistration() {
            document.getElementById('studentRegistrationModal').classList.add('show');
            document.body.style.overflow = 'hidden';
            toggleUniversityFields();
        }

        function closeStudentRegistrationModal() {
            document.getElementById('studentRegistrationModal').classList.remove('show');
            document.body.style.overflow = 'auto';
        }

        function showTeacherRegistration() {
            document.getElementById('teacherRegistrationModal').classList.add('show');
            document.body.style.overflow = 'hidden';
        }

        function closeTeacherRegistrationModal() {
            document.getElementById('teacherRegistrationModal').classList.remove('show');
            document.body.style.overflow = 'auto';
        }

        // Profile picture preview
        function previewStudentProfilePicture(event) {
            const file = event.target.files[0];
            const previewContainer = document.getElementById('studentPreviewContainer');
            if (file && file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewContainer.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                };
                reader.readAsDataURL(file);
            }
        }

        function previewTeacherProfilePicture(event) {
            const file = event.target.files[0];
            const previewContainer = document.getElementById('teacherPreviewContainer');
            if (file && file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewContainer.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                };
                reader.readAsDataURL(file);
            }
        }

        // Password toggles
        function toggleStudentPassword() {
            const input = document.getElementById('student_password');
            const icon = event.currentTarget.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'far fa-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'far fa-eye';
            }
        }

        function toggleTeacherPassword() {
            const input = document.getElementById('teacher_password');
            const icon = event.currentTarget.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'far fa-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'far fa-eye';
            }
        }

        function toggleTeacherConfirmPassword() {
            const input = document.getElementById('teacher_confirm_password');
            const icon = event.currentTarget.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'far fa-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'far fa-eye';
            }
        }

        // University fields toggle
        function toggleUniversityFields() {
            const educationLevel = document.getElementById('education_level').value;
            const universityFields = document.getElementById('universityFields');
            if (educationLevel === 'university') {
                universityFields.style.display = 'block';
                document.getElementById('university_id').setAttribute('required', 'required');
                document.getElementById('course_id').setAttribute('required', 'required');
            } else {
                universityFields.style.display = 'none';
                document.getElementById('university_id').removeAttribute('required');
                document.getElementById('course_id').removeAttribute('required');
            }
        }

        function toggleCustomUniversity() {
            const universitySelect = document.getElementById('university_id');
            const customDiv = document.getElementById('customUniversityDiv');
            if (universitySelect.value === 'other') {
                customDiv.style.display = 'block';
            } else {
                customDiv.style.display = 'none';
            }
        }

        function toggleCustomCourse() {
            const courseSelect = document.getElementById('course_id');
            const customDiv = document.getElementById('customCourseDiv');
            if (courseSelect.value === 'other') {
                customDiv.style.display = 'block';
            } else {
                customDiv.style.display = 'none';
            }
        }

        // Form validation
        document.getElementById('teacherRegistrationForm')?.addEventListener('submit', function(e) {
            const password = document.getElementById('teacher_password').value;
            const confirmPassword = document.getElementById('teacher_confirm_password').value;
            const subjects = document.querySelectorAll('#teacherRegistrationForm .subject-checkbox:checked').length;
            
            if (subjects === 0) {
                document.getElementById('teacherSubjectsError').style.display = 'block';
                e.preventDefault();
                return false;
            } else {
                document.getElementById('teacherSubjectsError').style.display = 'none';
            }
            
            if (password !== confirmPassword) {
                alert('Passwords do not match');
                e.preventDefault();
                return false;
            }
            return true;
        });

        // Close on escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeStudentRegistrationModal();
                closeTeacherRegistrationModal();
            }
        });

        // Close on outside click
        document.getElementById('studentRegistrationModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeStudentRegistrationModal();
        });
        document.getElementById('teacherRegistrationModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeTeacherRegistrationModal();
        });

        // Initialize
        toggleUniversityFields();
    </script>
</body>
</html>