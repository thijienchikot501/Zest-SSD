<?php
// Save as: C:\xampp\htdocs\School\dashboards\Admin\users.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

$db = Database::getInstance()->getConnection();
$adminId = $_SESSION['user_id'];
$adminName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Admin';

// Get admin's profile picture
$profilePicture = '';
try {
    $stmt = $db->prepare("SELECT profile_picture, full_name, email FROM users WHERE id = ?");
    $stmt->execute([$adminId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $adminName = $userData['full_name'] ?? $adminName;
        $profilePicture = $userData['profile_picture'] ?? '';
    }
} catch (Exception $e) {
    error_log("Error fetching profile: " . $e->getMessage());
}

// Function to get profile picture URL
function getProfilePictureUrl($path) {
    if (empty($path)) {
        return '/School/assets/images/default-avatar.png';
    }
    
    $path = str_replace('/School/School/', '/School/', $path);
    
    if (strpos($path, '/School/') === 0) {
        return $path;
    }
    
    if (strpos($path, '/uploads/') === 0) {
        return '/School' . $path;
    }
    
    if (strpos($path, 'uploads/') === 0) {
        return '/School/' . $path;
    }
    
    if (strpos($path, '/') === false) {
        return '/School/uploads/profiles/' . $path;
    }
    
    return '/School/assets/images/default-avatar.png';
}

$profilePictureUrl = getProfilePictureUrl($profilePicture);

// Get initials for avatar
$nameParts = explode(' ', trim($adminName));
$initials = '';
foreach ($nameParts as $part) {
    if (!empty($part)) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
$initials = substr($initials, 0, 2);
if (empty($initials)) {
    $initials = 'A';
}

// ============== CHECK DATABASE STRUCTURE ==============
$teacherDetailsColumns = [];
try {
    $columns = $db->query("SHOW COLUMNS FROM teacher_details");
    while ($column = $columns->fetch(PDO::FETCH_ASSOC)) {
        $teacherDetailsColumns[] = $column['Field'];
    }
} catch (Exception $e) {
    error_log("Error checking teacher_details columns: " . $e->getMessage());
}

// ============== USER MANAGEMENT HANDLING ==============
$message = '';
$messageType = '';

// Handle user operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Create new user
    if ($action === 'create') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'student';
        $educationLevel = $_POST['education_level'] ?? '';
        $status = $_POST['status'] ?? 'active';
        
        if (empty($fullName) || empty($email) || empty($password)) {
            $message = 'Full name, email, and password are required';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Invalid email format';
            $messageType = 'error';
        } else {
            try {
                // Check if email already exists
                $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ?");
                $checkStmt->execute([$email]);
                if ($checkStmt->fetch()) {
                    $message = 'Email already exists';
                    $messageType = 'error';
                } else {
                    // Hash password
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Insert user
                    $stmt = $db->prepare("
                        INSERT INTO users (full_name, email, password, role, education_level, status, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                    ");
                    
                    $stmt->execute([$fullName, $email, $hashedPassword, $role, $educationLevel, $status]);
                    $userId = $db->lastInsertId();
                    
                    // If teacher, create teacher_details record
                    if ($role === 'teacher') {
                        $institution = $_POST['institution'] ?? '';
                        $teacherRole = $_POST['teacher_role'] ?? 'teacher';
                        $yearsExperience = $_POST['years_experience'] ?? 0;
                        $subjects = $_POST['subjects'] ?? '';
                        $qualifications = $_POST['qualifications'] ?? '';
                        
                        // Check which columns exist
                        $columns = $teacherDetailsColumns;
                        
                        if (in_array('qualifications', $columns)) {
                            $teacherStmt = $db->prepare("
                                INSERT INTO teacher_details 
                                (user_id, institution, role, years_experience, subjects, qualifications, created_at) 
                                VALUES (?, ?, ?, ?, ?, ?, NOW())
                            ");
                            $teacherStmt->execute([$userId, $institution, $teacherRole, $yearsExperience, $subjects, $qualifications]);
                        } else {
                            $teacherStmt = $db->prepare("
                                INSERT INTO teacher_details 
                                (user_id, institution, role, years_experience, subjects, created_at) 
                                VALUES (?, ?, ?, ?, ?, NOW())
                            ");
                            $teacherStmt->execute([$userId, $institution, $teacherRole, $yearsExperience, $subjects]);
                        }
                    }
                    
                    $message = 'User created successfully!';
                    $messageType = 'success';
                }
            } catch (Exception $e) {
                $message = 'Database error: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    // Update user
    elseif ($action === 'update') {
        $userId = $_POST['user_id'] ?? 0;
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'student';
        $educationLevel = $_POST['education_level'] ?? '';
        $status = $_POST['status'] ?? 'active';
        
        if (empty($fullName) || empty($email)) {
            $message = 'Full name and email are required';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Invalid email format';
            $messageType = 'error';
        } else {
            try {
                // Check if email already exists for another user
                $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $checkStmt->execute([$email, $userId]);
                if ($checkStmt->fetch()) {
                    $message = 'Email already exists for another user';
                    $messageType = 'error';
                } else {
                    // Update password if provided
                    if (!empty($_POST['password'])) {
                        $hashedPassword = password_hash($_POST['password'], PASSWORD_DEFAULT);
                        $stmt = $db->prepare("
                            UPDATE users 
                            SET full_name = ?, email = ?, password = ?, role = ?, education_level = ?, status = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$fullName, $email, $hashedPassword, $role, $educationLevel, $status, $userId]);
                    } else {
                        $stmt = $db->prepare("
                            UPDATE users 
                            SET full_name = ?, email = ?, role = ?, education_level = ?, status = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$fullName, $email, $role, $educationLevel, $status, $userId]);
                    }
                    
                    // Update teacher_details if teacher
                    if ($role === 'teacher') {
                        $institution = $_POST['institution'] ?? '';
                        $teacherRole = $_POST['teacher_role'] ?? 'teacher';
                        $yearsExperience = $_POST['years_experience'] ?? 0;
                        $subjects = $_POST['subjects'] ?? '';
                        $qualifications = $_POST['qualifications'] ?? '';
                        
                        // Check which columns exist
                        $columns = $teacherDetailsColumns;
                        
                        // Check if teacher_details exists
                        $checkTeacher = $db->prepare("SELECT id FROM teacher_details WHERE user_id = ?");
                        $checkTeacher->execute([$userId]);
                        
                        if ($checkTeacher->fetch()) {
                            if (in_array('qualifications', $columns)) {
                                $teacherStmt = $db->prepare("
                                    UPDATE teacher_details 
                                    SET institution = ?, role = ?, years_experience = ?, subjects = ?, qualifications = ?, updated_at = NOW()
                                    WHERE user_id = ?
                                ");
                                $teacherStmt->execute([$institution, $teacherRole, $yearsExperience, $subjects, $qualifications, $userId]);
                            } else {
                                $teacherStmt = $db->prepare("
                                    UPDATE teacher_details 
                                    SET institution = ?, role = ?, years_experience = ?, subjects = ?, updated_at = NOW()
                                    WHERE user_id = ?
                                ");
                                $teacherStmt->execute([$institution, $teacherRole, $yearsExperience, $subjects, $userId]);
                            }
                        } else {
                            if (in_array('qualifications', $columns)) {
                                $teacherStmt = $db->prepare("
                                    INSERT INTO teacher_details 
                                    (user_id, institution, role, years_experience, subjects, qualifications, created_at) 
                                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                                ");
                                $teacherStmt->execute([$userId, $institution, $teacherRole, $yearsExperience, $subjects, $qualifications]);
                            } else {
                                $teacherStmt = $db->prepare("
                                    INSERT INTO teacher_details 
                                    (user_id, institution, role, years_experience, subjects, created_at) 
                                    VALUES (?, ?, ?, ?, ?, NOW())
                                ");
                                $teacherStmt->execute([$userId, $institution, $teacherRole, $yearsExperience, $subjects]);
                            }
                        }
                    }
                    
                    $message = 'User updated successfully!';
                    $messageType = 'success';
                }
            } catch (Exception $e) {
                $message = 'Database error: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    // Delete user
    elseif ($action === 'delete') {
        $userId = $_POST['user_id'] ?? 0;
        
        if ($userId == $adminId) {
            $message = 'You cannot delete your own account';
            $messageType = 'error';
        } else {
            try {
                $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                
                $message = 'User deleted successfully!';
                $messageType = 'success';
            } catch (Exception $e) {
                $message = 'Error deleting user';
                $messageType = 'error';
            }
        }
    }
    
    // Bulk action
    elseif ($action === 'bulk') {
        $bulkAction = $_POST['bulk_action'] ?? '';
        $selectedIds = $_POST['selected_ids'] ?? [];
        
        if (empty($selectedIds)) {
            $message = 'No users selected';
            $messageType = 'error';
        } elseif (in_array($adminId, $selectedIds) && $bulkAction === 'delete') {
            $message = 'You cannot delete your own account';
            $messageType = 'error';
        } else {
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            try {
                if ($bulkAction === 'activate') {
                    $stmt = $db->prepare("UPDATE users SET status = 'active' WHERE id IN ($placeholders)");
                } elseif ($bulkAction === 'deactivate') {
                    $stmt = $db->prepare("UPDATE users SET status = 'inactive' WHERE id IN ($placeholders)");
                } elseif ($bulkAction === 'delete') {
                    $stmt = $db->prepare("DELETE FROM users WHERE id IN ($placeholders)");
                } else {
                    throw new Exception('Invalid bulk action');
                }
                
                $stmt->execute($selectedIds);
                $message = count($selectedIds) . ' users ' . $bulkAction . 'd successfully';
                $messageType = 'success';
                
            } catch (Exception $e) {
                $message = 'Error performing bulk action: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    // Toggle user status (AJAX)
    elseif ($action === 'toggle') {
        $userId = $_POST['user_id'] ?? 0;
        $status = $_POST['status'] ?? 'active';
        
        try {
            $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
            $stmt->execute([$status, $userId]);
            echo json_encode(['success' => true]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

// Get filter parameters
$filterRole = $_GET['role'] ?? '';
$filterStatus = $_GET['status'] ?? '';
$filterLevel = $_GET['level'] ?? '';
$searchQuery = $_GET['search'] ?? '';
$sortBy = $_GET['sort'] ?? 'created_at_desc';

// Check which columns exist in teacher_details
$hasQualifications = in_array('qualifications', $teacherDetailsColumns);

// Build query for users - dynamically handle columns
$sql = "
    SELECT u.*, 
           td.institution, td.role as teacher_role, td.subjects, td.years_experience
";

if ($hasQualifications) {
    $sql .= ", td.qualifications";
}

$sql .= "
    FROM users u
    LEFT JOIN teacher_details td ON u.id = td.user_id
    WHERE 1=1
";
$params = [];

if (!empty($filterRole)) {
    $sql .= " AND u.role = ?";
    $params[] = $filterRole;
}

if (!empty($filterStatus)) {
    $sql .= " AND u.status = ?";
    $params[] = $filterStatus;
}

if (!empty($filterLevel) && $filterRole === 'student') {
    $sql .= " AND u.education_level = ?";
    $params[] = $filterLevel;
}

if (!empty($searchQuery)) {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR td.institution LIKE ? OR td.subjects LIKE ?)";
    $searchTerm = "%$searchQuery%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Apply sorting
switch ($sortBy) {
    case 'name_asc':
        $sql .= " ORDER BY u.full_name ASC";
        break;
    case 'name_desc':
        $sql .= " ORDER BY u.full_name DESC";
        break;
    case 'email_asc':
        $sql .= " ORDER BY u.email ASC";
        break;
    case 'email_desc':
        $sql .= " ORDER BY u.email DESC";
        break;
    case 'created_at_asc':
        $sql .= " ORDER BY u.created_at ASC";
        break;
    case 'created_at_desc':
    default:
        $sql .= " ORDER BY u.created_at DESC";
        break;
}

// Get users
$users = [];
$totalUsers = 0;

try {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $totalUsers = count($users);
} catch (Exception $e) {
    $message = 'Error fetching users: ' . $e->getMessage();
    $messageType = 'error';
    error_log("User fetch error: " . $e->getMessage());
}

// Get statistics
$stats = [
    'total' => 0,
    'teachers' => 0,
    'students' => 0,
    'admins' => 0,
    'active' => 0,
    'inactive' => 0,
    'pending' => 0
];

try {
    $stats['total'] = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['teachers'] = $db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn();
    $stats['students'] = $db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $stats['admins'] = $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    $stats['active'] = $db->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    $stats['inactive'] = $db->query("SELECT COUNT(*) FROM users WHERE status = 'inactive'")->fetchColumn();
    $stats['pending'] = $db->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
} catch (Exception $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}

// Get user to edit (if any)
$editUser = null;
if (isset($_GET['edit'])) {
    $editId = $_GET['edit'];
    try {
        $sql = "
            SELECT u.*, td.institution, td.role as teacher_role, td.subjects, td.years_experience
        ";
        
        if ($hasQualifications) {
            $sql .= ", td.qualifications";
        }
        
        $sql .= " FROM users u LEFT JOIN teacher_details td ON u.id = td.user_id WHERE u.id = ?";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$editId]);
        $editUser = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching edit user: " . $e->getMessage());
    }
}

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 20;
$totalPages = ceil(count($users) / $perPage);
$offset = ($page - 1) * $perPage;
$paginatedUsers = array_slice($users, $offset, $perPage);

$greeting = '';
$hour = date('G');
if ($hour < 12) $greeting = "Good Morning";
elseif ($hour < 17) $greeting = "Good Afternoon";
else $greeting = "Good Evening";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD · User Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --gradient-hover: linear-gradient(135deg, #1e40af 0%, #059669 50%, #dc2626 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --radius-card: 24px;
            --radius-lg: 32px;
            --text-dark: #0f172a;
            --text-soft: #5e6f8d;
            --surface: #ffffff;
            --bg-light: #f8fafd;
            --danger: #ef4444;
            --warning: #f59e0b;
            --success: #10b981;
            --info: #3b82f6;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            min-height: 100vh;
        }

        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 50;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            text-decoration: none;
        }

        .logo-icon {
            width: 80px;
            height: 79px;
            background: transparent;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
            overflow: hidden;
        }

        .logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .logo:hover .logo-icon {
            transform: rotate(10deg) scale(1.05);
        }

        .logo-text {
            font-size: 1.75rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.5px;
        }

        .form-badge {
            display: inline-block;
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 12px;
        }

        .nav-links {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .nav-link {
            padding: 10px 20px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.2s;
            color: var(--text-soft);
            text-decoration: none;
        }

        .nav-link:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .nav-link.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 20px;
            background: var(--bg-light);
            border-radius: 40px;
            cursor: pointer;
            border: 1px solid #e2e8f0;
        }

        .profile-trigger:hover {
            background: #eef2f6;
            box-shadow: var(--shadow);
        }

        .avatar {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            overflow: hidden;
            position: relative;
            font-size: 1rem;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 0.95rem;
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--text-soft);
        }

        .profile-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 10px;
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            min-width: 240px;
            display: none;
            z-index: 1000;
            overflow: hidden;
        }

        .profile-dropdown:hover .profile-dropdown-menu {
            display: block;
            animation: slideDown 0.2s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dropdown-header {
            padding: 20px;
            background: var(--gradient);
            color: white;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            text-decoration: none;
            color: var(--text-dark);
            border-bottom: 1px solid #f0f2f5;
        }

        .dropdown-item:hover {
            background: #f8fafd;
            color: var(--primary);
        }

        .dropdown-item.text-danger {
            color: var(--danger);
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 32px 0 24px;
            flex-wrap: wrap;
            gap: 16px;
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: var(--primary);
        }

        .btn {
            padding: 12px 30px;
            border-radius: 40px;
            border: none;
            background: var(--gradient);
            color: white;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .btn:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(15,71,175,0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 0.85rem;
        }

        .btn-danger {
            background: var(--danger);
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin: 32px 0;
        }

        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .stat-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 4px;
        }

        .stat-label {
            color: var(--text-soft);
            font-size: 0.85rem;
        }

        .filter-bar {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            margin: 24px 0;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: center;
            box-shadow: var(--shadow);
        }

        .search-box {
            flex: 2;
            min-width: 300px;
            display: flex;
            align-items: center;
            background: white;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            padding: 4px 4px 4px 16px;
        }

        .search-box input {
            flex: 1;
            border: none;
            padding: 10px 0;
            font-size: 0.95rem;
            outline: none;
        }

        .search-box button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .filter-group {
            flex: 3;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-select {
            padding: 10px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            font-size: 0.9rem;
            outline: none;
            background: white;
            cursor: pointer;
            min-width: 140px;
        }

        .bulk-actions {
            background: var(--surface);
            border-radius: 20px;
            padding: 16px 20px;
            margin: 16px 0;
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            border: 1px solid #e2e8f0;
        }

        .bulk-actions select {
            padding: 8px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            font-size: 0.9rem;
        }

        .users-table-container {
            background: var(--surface);
            border-radius: 24px;
            padding: 24px;
            box-shadow: var(--shadow);
            overflow-x: auto;
            margin: 24px 0;
        }

        .users-table {
            width: 100%;
            border-collapse: collapse;
        }

        .users-table th {
            text-align: left;
            padding: 16px 12px;
            font-weight: 600;
            color: var(--text-dark);
            border-bottom: 2px solid #eef2f6;
            font-size: 0.9rem;
        }

        .users-table td {
            padding: 16px 12px;
            border-bottom: 1px solid #eef2f6;
            vertical-align: middle;
        }

        .users-table tr:hover {
            background: #f8fafd;
        }

        .user-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .user-avatar-sm {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 0.9rem;
            flex-shrink: 0;
        }

        .user-avatar-sm img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .user-info-sm {
            overflow: hidden;
        }

        .user-name-sm {
            font-weight: 600;
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .user-email-sm {
            font-size: 0.8rem;
            color: var(--text-soft);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .role-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .role-teacher { background: #e9d5ff; color: #6b21a8; }
        .role-student { background: #dbeafe; color: #1e40af; }
        .role-admin { background: #fee2e2; color: #991b1b; }

        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-active { background: #d1fae5; color: #065f46; }
        .status-inactive { background: #f3f4f6; color: #4b5563; }
        .status-pending { background: #fed7aa; color: #92400e; }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .icon-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: none;
            background: #f0f0f0;
            color: var(--text-soft);
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .icon-btn:hover {
            background: var(--gradient);
            color: white;
            transform: scale(1.1);
        }

        .icon-btn.edit:hover { background: var(--info); }
        .icon-btn.delete:hover { background: var(--danger); }
        .icon-btn.view:hover { background: var(--primary); }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin: 32px 0;
        }

        .page-item {
            min-width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            transition: all 0.2s;
            padding: 0 8px;
        }

        .page-item.active {
            background: var(--gradient);
            color: white;
            border: none;
        }

        .page-item:hover:not(.active) {
            border-color: var(--primary);
            color: var(--primary);
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(5px);
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            padding: 32px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: var(--shadow-lg);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 2px solid #eef2f6;
        }

        .modal-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--text-soft);
            transition: all 0.2s;
        }

        .modal-close:hover {
            color: var(--danger);
            transform: rotate(90deg);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            background: white;
            cursor: pointer;
            font-size: 0.95rem;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .alert-success {
            background: #d1fae5;
            border: 1px solid #10b981;
            color: #065f46;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-error {
            background: #fee2e2;
            border: 1px solid #ef4444;
            color: #b91c1c;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 40px;
            background: var(--surface);
            border-radius: 32px;
            color: var(--text-soft);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text-dark);
        }

        .toast-message {
            position: fixed;
            bottom: 40px;
            right: 40px;
            padding: 16px 24px;
            border-radius: 50px;
            background: var(--gradient);
            color: white;
            font-weight: 600;
            z-index: 9999;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            animation: slideInRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0%); opacity: 1; }
        }

        @media (max-width: 1024px) {
            .users-table th:nth-child(5),
            .users-table td:nth-child(5),
            .users-table th:nth-child(6),
            .users-table td:nth-child(6) {
                display: none;
            }
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .filter-bar {
                flex-direction: column;
            }
            .search-box {
                width: 100%;
            }
            .filter-group {
                width: 100%;
            }
            .filter-select {
                flex: 1;
            }
            .bulk-actions {
                flex-direction: column;
                align-items: stretch;
            }
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <img src="/School/assests/Images/ty.png" alt="ZEST SSD Logo">
                </div>
                <span class="logo-text"></span>
                <span class="form-badge">Admin</span>
            </a>

            <div class="nav-links">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="users.php" class="nav-link active">Users</a>
                <a href="announcements.php" class="nav-link">Announcements</a>
                <a href="settings.php" class="nav-link">Settings</a>
            </div>

            <div class="profile-dropdown">
                <div class="profile-trigger">
                    <div class="avatar">
                        <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                            <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                 alt="Profile" 
                                 onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                        <?php else: ?>
                            <?php echo htmlspecialchars($initials); ?>
                        <?php endif; ?>
                    </div>
                    <div class="user-info">
                        <span class="user-name"><?php echo htmlspecialchars($adminName); ?></span>
                        <span class="user-role">Administrator</span>
                    </div>
                    <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-soft);"></i>
                </div>
                <div class="profile-dropdown-menu">
                    <div class="dropdown-header">
                        <div style="display: flex; align-items: center; gap: 15px;">
                            <div class="avatar" style="width: 50px; height: 50px; font-size: 1.3rem;">
                                <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                                    <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                         alt="Profile"
                                         onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                                <?php else: ?>
                                    <?php echo htmlspecialchars($initials); ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4 style="font-size: 1rem;"><?php echo htmlspecialchars($adminName); ?></h4>
                                <p style="font-size: 0.8rem; opacity: 0.9;">Administrator</p>
                            </div>
                        </div>
                    </div>
                    <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                    <a href="settings.php" class="dropdown-item"><i class="fas fa-cog"></i> Settings</a>
                    <div style="height: 1px; background: #eef2f6;"></div>
                    <a href="../../logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-users-cog"></i>
                User Management
            </h1>
            <button class="btn" onclick="openCreateModal()">
                <i class="fas fa-user-plus"></i>
                Add New User
            </button>
        </div>

        <!-- Alert Messages -->
        <?php if ($message): ?>
        <div class="alert-<?php echo $messageType; ?>">
            <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card" onclick="filterByRole('')">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card" onclick="filterByRole('teacher')">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['teachers']; ?></div>
                <div class="stat-label">Teachers</div>
            </div>
            <div class="stat-card" onclick="filterByRole('student')">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-user-graduate"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['students']; ?></div>
                <div class="stat-label">Students</div>
            </div>
            <div class="stat-card" onclick="filterByRole('admin')">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-user-shield"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['admins']; ?></div>
                <div class="stat-label">Admins</div>
            </div>
            <div class="stat-card" onclick="filterByStatus('active')">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['active']; ?></div>
                <div class="stat-label">Active</div>
            </div>
            <div class="stat-card" onclick="filterByStatus('pending')">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['pending']; ?></div>
                <div class="stat-label">Pending</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="Search by name, email, institution..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                <button onclick="performSearch()"><i class="fas fa-search"></i> Search</button>
            </div>
            
            <div class="filter-group">
                <select class="filter-select" id="roleFilter" onchange="applyFilters()">
                    <option value="">All Roles</option>
                    <option value="teacher" <?php echo $filterRole === 'teacher' ? 'selected' : ''; ?>>Teachers</option>
                    <option value="student" <?php echo $filterRole === 'student' ? 'selected' : ''; ?>>Students</option>
                    <option value="admin" <?php echo $filterRole === 'admin' ? 'selected' : ''; ?>>Admins</option>
                </select>

                <select class="filter-select" id="statusFilter" onchange="applyFilters()">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $filterStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $filterStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    <option value="pending" <?php echo $filterStatus === 'pending' ? 'selected' : ''; ?>>Pending</option>
                </select>

                <select class="filter-select" id="sortFilter" onchange="applyFilters()">
                    <option value="created_at_desc" <?php echo $sortBy === 'created_at_desc' ? 'selected' : ''; ?>>Newest First</option>
                    <option value="created_at_asc" <?php echo $sortBy === 'created_at_asc' ? 'selected' : ''; ?>>Oldest First</option>
                    <option value="name_asc" <?php echo $sortBy === 'name_asc' ? 'selected' : ''; ?>>Name A-Z</option>
                    <option value="name_desc" <?php echo $sortBy === 'name_desc' ? 'selected' : ''; ?>>Name Z-A</option>
                </select>

                <button class="btn btn-outline btn-sm" onclick="clearFilters()">
                    <i class="fas fa-times"></i> Clear
                </button>
            </div>
        </div>

        <!-- Bulk Actions -->
        <div class="bulk-actions">
            <div style="display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                <label for="selectAll">Select All</label>
            </div>
            
            <select id="bulkAction">
                <option value="">Bulk Actions</option>
                <option value="activate">Activate</option>
                <option value="deactivate">Deactivate</option>
                <option value="delete">Delete</option>
            </select>
            
            <button class="btn btn-sm" onclick="applyBulkAction()">Apply</button>
            
            <span style="margin-left: auto; color: var(--text-soft);" id="selectedCount">0 selected</span>
        </div>

        <!-- Users Table -->
        <?php if (empty($users)): ?>
        <div class="empty-state">
            <i class="fas fa-users"></i>
            <h3>No Users Found</h3>
            <p>Try adjusting your filters or add a new user</p>
            <button class="btn" style="margin-top: 20px;" onclick="openCreateModal()">
                <i class="fas fa-user-plus"></i> Add New User
            </button>
        </div>
        <?php else: ?>
        <div class="users-table-container">
            <table class="users-table">
                <thead>
                    <tr>
                        <th style="width: 40px;">
                            <input type="checkbox" id="selectAllTable" onclick="toggleSelectAll()">
                        </th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Education Level</th>
                        <th>Institution/Subjects</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paginatedUsers as $user): ?>
                    <tr data-id="<?php echo $user['id']; ?>">
                        <td>
                            <?php if ($user['id'] != $adminId): ?>
                            <input type="checkbox" class="user-checkbox" value="<?php echo $user['id']; ?>" onclick="updateSelectedCount()">
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="user-cell">
                                <div class="user-avatar-sm">
                                    <?php 
                                    $userInitials = '';
                                    $nameParts = explode(' ', trim($user['full_name'] ?? 'User'));
                                    foreach ($nameParts as $part) {
                                        if (!empty($part)) {
                                            $userInitials .= strtoupper(substr($part, 0, 1));
                                        }
                                    }
                                    $userInitials = substr($userInitials, 0, 2);
                                    echo htmlspecialchars($userInitials ?: 'U');
                                    ?>
                                </div>
                                <div class="user-info-sm">
                                    <div class="user-name-sm"><?php echo htmlspecialchars($user['full_name'] ?? 'N/A'); ?></div>
                                    <div class="user-email-sm"><?php echo htmlspecialchars($user['email'] ?? ''); ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="role-badge role-<?php echo $user['role']; ?>">
                                <?php echo ucfirst($user['role']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="status-badge status-<?php echo $user['status']; ?>">
                                <?php echo ucfirst($user['status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($user['role'] === 'student'): ?>
                                <?php echo htmlspecialchars($user['education_level'] ?? 'N/A'); ?>
                            <?php elseif ($user['role'] === 'teacher'): ?>
                                <i class="fas fa-school"></i> Teacher
                            <?php else: ?>
                                <i class="fas fa-shield-alt"></i> Admin
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['role'] === 'teacher' && !empty($user['institution'])): ?>
                                <div><i class="fas fa-university"></i> <?php echo htmlspecialchars($user['institution']); ?></div>
                                <?php if (!empty($user['subjects'])): ?>
                                <small style="color: var(--text-soft);"><?php echo htmlspecialchars(substr($user['subjects'], 0, 30)) . (strlen($user['subjects'] ?? '') > 30 ? '...' : ''); ?></small>
                                <?php endif; ?>
                            <?php elseif ($user['role'] === 'student'): ?>
                                <i class="fas fa-graduation-cap"></i> Student
                            <?php else: ?>
                                <i class="fas fa-cog"></i> System Admin
                            <?php endif; ?>
                        </td>
                        <td>
                            <small style="color: var(--text-soft);">
                                <?php echo isset($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : 'N/A'; ?>
                            </small>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <button class="icon-btn view" onclick="viewUser(<?php echo $user['id']; ?>)" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button class="icon-btn edit" onclick="editUser(<?php echo $user['id']; ?>)" title="Edit User">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <?php if ($user['id'] != $adminId): ?>
                                <button class="icon-btn delete" onclick="deleteUser(<?php echo $user['id']; ?>)" title="Delete User">
                                    <i class="fas fa-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
            <div class="page-item" onclick="goToPage(<?php echo $page - 1; ?>)">
                <i class="fas fa-chevron-left"></i>
            </div>
            <?php endif; ?>
            
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <div class="page-item <?php echo $i === $page ? 'active' : ''; ?>" onclick="goToPage(<?php echo $i; ?>)">
                <?php echo $i; ?>
            </div>
            <?php endfor; ?>
            
            <?php if ($page < $totalPages): ?>
            <div class="page-item" onclick="goToPage(<?php echo $page + 1; ?>)">
                <i class="fas fa-chevron-right"></i>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Create/Edit User Modal -->
    <div class="modal" id="userModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Add New User</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <form method="POST" action="" id="userForm">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="user_id" id="userId" value="">
                
                <div class="form-group">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" id="fullName" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" id="email" class="form-control" required>
                </div>

                <div class="form-group" id="passwordGroup">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" id="password" class="form-control" 
                           <?php echo !isset($editUser) ? 'required' : ''; ?>>
                    <?php if (isset($editUser)): ?>
                    <small style="color: var(--text-soft);">Leave blank to keep current password</small>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <select name="role" id="role" class="form-select" onchange="toggleRoleFields()" required>
                            <option value="student">Student</option>
                            <option value="teacher">Teacher</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                </div>

                <!-- Student-specific fields -->
                <div id="studentFields">
                    <div class="form-group">
                        <label class="form-label">Education Level</label>
                        <select name="education_level" id="educationLevel" class="form-select">
                            <option value="">Select Level</option>
                            <option value="primary8">Primary 8</option>
                            <option value="secondary">Secondary</option>
                            <option value="university">University</option>
                            <option value="vocational">Vocational</option>
                        </select>
                    </div>
                </div>

                <!-- Teacher-specific fields -->
                <div id="teacherFields" style="display: none;">
                    <div class="form-group">
                        <label class="form-label">Institution</label>
                        <input type="text" name="institution" id="institution" class="form-control">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Teacher Role</label>
                            <select name="teacher_role" id="teacherRole" class="form-select">
                                <option value="teacher">Teacher</option>
                                <option value="headteacher">Head Teacher</option>
                                <option value="deputy">Deputy Head</option>
                                <option value="lecturer">Lecturer</option>
                                <option value="professor">Professor</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Years Experience</label>
                            <input type="number" name="years_experience" id="yearsExperience" class="form-control" min="0" max="50">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Subjects (comma separated)</label>
                        <input type="text" name="subjects" id="subjects" class="form-control" placeholder="e.g., Mathematics, Physics, Chemistry">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Qualifications</label>
                        <textarea name="qualifications" id="qualifications" class="form-control" placeholder="e.g., B.Ed, M.Sc, PhD"></textarea>
                        <small style="color: var(--text-soft);">Optional: List your degrees and certifications</small>
                    </div>
                </div>

                <div style="display: flex; gap: 16px; justify-content: flex-end; margin-top: 24px;">
                    <button type="button" class="btn btn-outline" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View User Modal -->
    <div class="modal" id="viewUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>User Details</h2>
                <button class="modal-close" onclick="closeViewModal()">&times;</button>
            </div>
            
            <div id="userDetails" style="margin: 24px 0;">
                <!-- Loaded dynamically -->
            </div>
            
            <div style="display: flex; gap: 16px; justify-content: flex-end;">
                <button class="btn btn-outline" onclick="closeViewModal()">Close</button>
                <button class="btn" id="viewEditBtn" onclick="">Edit User</button>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Selected IDs for bulk actions
        let selectedIds = new Set();

        // Modal functions
        function openCreateModal() {
            document.getElementById('formAction').value = 'create';
            document.getElementById('modalTitle').textContent = 'Add New User';
            document.getElementById('userForm').reset();
            document.getElementById('userId').value = '';
            document.getElementById('passwordGroup').style.display = 'block';
            document.getElementById('password').required = true;
            document.getElementById('teacherFields').style.display = 'none';
            document.getElementById('studentFields').style.display = 'block';
            document.getElementById('userModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('userModal').classList.remove('active');
        }

        function closeViewModal() {
            document.getElementById('viewUserModal').classList.remove('active');
        }

        function toggleRoleFields() {
            const role = document.getElementById('role').value;
            const teacherFields = document.getElementById('teacherFields');
            const studentFields = document.getElementById('studentFields');
            
            if (role === 'teacher') {
                teacherFields.style.display = 'block';
                studentFields.style.display = 'none';
            } else if (role === 'student') {
                teacherFields.style.display = 'none';
                studentFields.style.display = 'block';
            } else {
                teacherFields.style.display = 'none';
                studentFields.style.display = 'none';
            }
        }

        function editUser(id) {
            window.location.href = '?edit=' + id;
        }

        function viewUser(id) {
            // Find user data from PHP
            <?php foreach ($users as $user): ?>
            if (id === <?php echo $user['id']; ?>) {
                const user = <?php echo json_encode($user); ?>;
                let detailsHtml = `
                    <div style="display: flex; align-items: center; gap: 20px; margin-bottom: 24px;">
                        <div class="avatar" style="width: 80px; height: 80px; font-size: 2rem;">
                            ${getInitials(user.full_name)}
                        </div>
                        <div>
                            <h3 style="font-size: 1.5rem; margin-bottom: 4px;">${escapeHtml(user.full_name || 'N/A')}</h3>
                            <p style="color: var(--text-soft);">${escapeHtml(user.email || '')}</p>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div>
                            <p><strong>Role:</strong> <span class="role-badge role-${user.role}">${ucfirst(user.role)}</span></p>
                            <p><strong>Status:</strong> <span class="status-badge status-${user.status}">${ucfirst(user.status)}</span></p>
                            <p><strong>Joined:</strong> ${user.created_at ? new Date(user.created_at).toLocaleDateString() : 'N/A'}</p>
                `;
                
                if (user.role === 'student') {
                    detailsHtml += `<p><strong>Education Level:</strong> ${user.education_level || 'Not specified'}</p>`;
                }
                
                if (user.role === 'teacher') {
                    detailsHtml += `
                        <p><strong>Institution:</strong> ${user.institution || 'Not specified'}</p>
                        <p><strong>Teacher Role:</strong> ${user.teacher_role || 'Teacher'}</p>
                        <p><strong>Experience:</strong> ${user.years_experience || 0} years</p>
                    `;
                }
                
                detailsHtml += `
                        </div>
                        <div>
                `;
                
                if (user.role === 'teacher') {
                    detailsHtml += `
                        <p><strong>Subjects:</strong> ${user.subjects || 'Not specified'}</p>
                    `;
                    
                    <?php if ($hasQualifications): ?>
                    detailsHtml += `<p><strong>Qualifications:</strong> ${user.qualifications || 'Not specified'}</p>`;
                    <?php endif; ?>
                }
                
                detailsHtml += `
                        </div>
                    </div>
                `;
                
                document.getElementById('userDetails').innerHTML = detailsHtml;
                document.getElementById('viewEditBtn').onclick = function() { editUser(id); };
                document.getElementById('viewUserModal').classList.add('active');
            }
            <?php endforeach; ?>
        }

        function deleteUser(id) {
            if (!confirm('Are you sure you want to delete this user?')) return;
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="user_id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        // Filter functions
        function performSearch() {
            const search = document.getElementById('searchInput').value;
            const url = new URL(window.location.href);
            url.searchParams.set('search', search);
            window.location.href = url.toString();
        }

        function applyFilters() {
            const role = document.getElementById('roleFilter').value;
            const status = document.getElementById('statusFilter').value;
            const sort = document.getElementById('sortFilter').value;
            
            const url = new URL(window.location.href);
            
            if (role) url.searchParams.set('role', role);
            else url.searchParams.delete('role');
            
            if (status) url.searchParams.set('status', status);
            else url.searchParams.delete('status');
            
            if (sort) url.searchParams.set('sort', sort);
            else url.searchParams.delete('sort');
            
            url.searchParams.delete('page');
            window.location.href = url.toString();
        }

        function filterByRole(role) {
            document.getElementById('roleFilter').value = role;
            applyFilters();
        }

        function filterByStatus(status) {
            document.getElementById('statusFilter').value = status;
            applyFilters();
        }

        function clearFilters() {
            window.location.href = 'users.php';
        }

        function goToPage(page) {
            const url = new URL(window.location.href);
            url.searchParams.set('page', page);
            window.location.href = url.toString();
        }

        // Bulk actions
        function toggleSelectAll() {
            const checkboxes = document.querySelectorAll('.user-checkbox, #selectAllTable');
            const selectAll = document.getElementById('selectAll').checked || document.getElementById('selectAllTable').checked;
            
            checkboxes.forEach(cb => {
                if (cb.classList.contains('user-checkbox') || cb.id === 'selectAllTable') {
                    cb.checked = selectAll;
                }
            });
            
            selectedIds.clear();
            if (selectAll) {
                document.querySelectorAll('.user-checkbox:checked').forEach(cb => {
                    selectedIds.add(cb.value);
                });
            }
            
            updateSelectedCount();
        }

        function updateSelectedCount() {
            selectedIds.clear();
            document.querySelectorAll('.user-checkbox:checked').forEach(cb => {
                selectedIds.add(cb.value);
            });
            document.getElementById('selectedCount').textContent = selectedIds.size + ' selected';
            document.getElementById('selectAll').checked = selectedIds.size === document.querySelectorAll('.user-checkbox').length;
            if (document.getElementById('selectAllTable')) {
                document.getElementById('selectAllTable').checked = selectedIds.size === document.querySelectorAll('.user-checkbox').length;
            }
        }

        function applyBulkAction() {
            const action = document.getElementById('bulkAction').value;
            if (!action || selectedIds.size === 0) {
                showToast('Select an action and at least one user', 'warning');
                return;
            }
            
            if (action === 'delete' && !confirm(`Are you sure you want to delete ${selectedIds.size} user(s)?`)) {
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="bulk">
                <input type="hidden" name="bulk_action" value="${action}">
                ${Array.from(selectedIds).map(id => `<input type="hidden" name="selected_ids[]" value="${id}">`).join('')}
            `;
            document.body.appendChild(form);
            form.submit();
        }

        // Helper functions
        function getInitials(name) {
            if (!name) return 'U';
            return name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
        }

        function ucfirst(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Toast notification
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = 'toast-message';
            toast.style.background = type === 'error' ? 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' :
                                   type === 'warning' ? 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' :
                                   'var(--gradient)';
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 
                               type === 'error' ? 'fa-exclamation-circle' : 
                               'fa-exclamation-triangle'}"></i>
                <span>${message}</span>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Handle edit from URL parameter
        <?php if ($editUser): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('formAction').value = 'update';
            document.getElementById('modalTitle').textContent = 'Edit User';
            document.getElementById('userId').value = '<?php echo $editUser['id']; ?>';
            document.getElementById('fullName').value = '<?php echo addslashes($editUser['full_name']); ?>';
            document.getElementById('email').value = '<?php echo addslashes($editUser['email']); ?>';
            document.getElementById('role').value = '<?php echo $editUser['role']; ?>';
            document.getElementById('status').value = '<?php echo $editUser['status']; ?>';
            
            // Handle role-specific fields
            toggleRoleFields();
            
            <?php if ($editUser['role'] === 'student'): ?>
            document.getElementById('educationLevel').value = '<?php echo $editUser['education_level'] ?? ''; ?>';
            <?php elseif ($editUser['role'] === 'teacher'): ?>
            document.getElementById('institution').value = '<?php echo addslashes($editUser['institution'] ?? ''); ?>';
            document.getElementById('teacherRole').value = '<?php echo $editUser['teacher_role'] ?? 'teacher'; ?>';
            document.getElementById('yearsExperience').value = '<?php echo $editUser['years_experience'] ?? 0; ?>';
            document.getElementById('subjects').value = '<?php echo addslashes($editUser['subjects'] ?? ''); ?>';
            <?php if ($hasQualifications): ?>
            document.getElementById('qualifications').value = '<?php echo addslashes($editUser['qualifications'] ?? ''); ?>';
            <?php endif; ?>
            <?php endif; ?>
            
            document.getElementById('password').required = false;
            document.getElementById('userModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>