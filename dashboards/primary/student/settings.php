<?php
include "../includes/config.php";

// Session protection
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Student';
$email = $_SESSION['email'] ?? 'student@example.com';

// Handle profile update
$success_message = '';
$error_message = '';

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    if(isset($_POST['update_profile'])){
        $new_fullname = mysqli_real_escape_string($conn, $_POST['fullname']);
        $new_email = mysqli_real_escape_string($conn, $_POST['email']);
        
        $update_query = "UPDATE users SET fullname = '$new_fullname', email = '$new_email' WHERE id = '{$_SESSION['user_id']}'";
        
        if(mysqli_query($conn, $update_query)){
            $_SESSION['fullname'] = $new_fullname;
            $_SESSION['email'] = $new_email;
            $fullname = $new_fullname;
            $email = $new_email;
            $success_message = "Profile updated successfully!";
        } else {
            $error_message = "Failed to update profile. Please try again.";
        }
    }
    
    if(isset($_POST['change_password'])){
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Verify current password
        $user_query = mysqli_query($conn, "SELECT password FROM users WHERE id = '{$_SESSION['user_id']}'");
        
        if($user_query && mysqli_num_rows($user_query) > 0){
            $user_data = mysqli_fetch_assoc($user_query);
            
            if(password_verify($current_password, $user_data['password'])){
                if($new_password === $confirm_password){
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $update_pass = "UPDATE users SET password = '$hashed_password' WHERE id = '{$_SESSION['user_id']}'";
                    if(mysqli_query($conn, $update_pass)){
                        $success_message = "Password changed successfully!";
                    } else {
                        $error_message = "Failed to change password.";
                    }
                } else {
                    $error_message = "New passwords do not match!";
                }
            } else {
                $error_message = "Current password is incorrect!";
            }
        } else {
            $error_message = "User not found!";
        }
    }
    
    if(isset($_POST['save_preferences'])){
        $theme = mysqli_real_escape_string($conn, $_POST['theme']);
        $notifications = isset($_POST['notifications']) ? 1 : 0;
        $study_reminder = mysqli_real_escape_string($conn, $_POST['study_reminder']);
        
        // Create table if not exists with better error handling
        $create_table = "CREATE TABLE IF NOT EXISTS user_preferences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            theme VARCHAR(50) DEFAULT 'dark',
            notifications TINYINT DEFAULT 1,
            study_reminder VARCHAR(20) DEFAULT '20:00',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user (user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        
        mysqli_query($conn, $create_table);
        
        // Insert or update preferences using INSERT ... ON DUPLICATE KEY UPDATE
        $insert_pref = "INSERT INTO user_preferences (user_id, theme, notifications, study_reminder) 
                        VALUES ('{$_SESSION['user_id']}', '$theme', '$notifications', '$study_reminder')
                        ON DUPLICATE KEY UPDATE 
                        theme = VALUES(theme), 
                        notifications = VALUES(notifications), 
                        study_reminder = VALUES(study_reminder)";
        
        if(mysqli_query($conn, $insert_pref)){
            $success_message = "Preferences saved successfully!";
        } else {
            $error_message = "Failed to save preferences: " . mysqli_error($conn);
        }
    }
}

// Load user preferences with error handling
$theme = 'dark';
$notifications = 1;
$study_reminder = '20:00';

$pref_query = mysqli_query($conn, "SELECT * FROM user_preferences WHERE user_id = '{$_SESSION['user_id']}'");
if($pref_query && mysqli_num_rows($pref_query) > 0){
    $prefs = mysqli_fetch_assoc($pref_query);
    $theme = $prefs['theme'];
    $notifications = $prefs['notifications'];
    $study_reminder = $prefs['study_reminder'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings | EduAI Student Portal</title>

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

/* Animated background */
body::before {
    content: '';
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: radial-gradient(circle at 10% 20%, rgba(37, 99, 235, 0.12) 0%, transparent 70%);
    pointer-events: none;
    z-index: 0;
}

/* Header */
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
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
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

.header h2::before {
    content: '⚙';
    background: none;
    -webkit-background-clip: unset;
    color: #60a5fa;
}

/* Profile section */
.profile-badge {
    display: flex;
    align-items: center;
    gap: 12px;
    background: rgba(255, 255, 255, 0.05);
    padding: 6px 16px 6px 20px;
    border-radius: 50px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    transition: 0.3s;
}

.profile-badge:hover {
    background: rgba(37, 99, 235, 0.15);
    border-color: rgba(37, 99, 235, 0.3);
}

.profile-badge span {
    font-weight: 500;
    font-size: 14px;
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
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}

/* Container */
.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 40px 24px;
    position: relative;
    z-index: 1;
}

/* Hero Section */
.hero-section {
    text-align: center;
    margin-bottom: 40px;
}

.hero-section h1 {
    font-size: 36px;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    margin-bottom: 12px;
}

.hero-section p {
    color: #94a3b8;
    font-size: 16px;
    max-width: 600px;
    margin: 0 auto;
}

/* Toast Notifications */
.toast {
    position: fixed;
    top: 90px;
    right: 30px;
    background: #1e293b;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    padding: 14px 24px;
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

/* Settings Grid */
.settings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
    gap: 24px;
}

/* Settings Card */
.settings-card {
    background: rgba(255, 255, 255, 0.04);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 24px;
    overflow: hidden;
    transition: all 0.3s ease;
}

.settings-card:hover {
    transform: translateY(-5px);
    border-color: rgba(37, 99, 235, 0.3);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
}

.card-header {
    padding: 20px 24px;
    background: rgba(0, 0, 0, 0.2);
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    align-items: center;
    gap: 12px;
}

.card-header span {
    font-size: 28px;
}

.card-header h3 {
    font-size: 18px;
    font-weight: 600;
}

.card-body {
    padding: 24px;
}

/* Form Groups */
.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    font-size: 14px;
    color: #cbd5e1;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px 16px;
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    color: white;
    font-size: 14px;
    transition: all 0.3s ease;
}

.form-group input:focus,
.form-group select:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
}

.form-group input::placeholder {
    color: #64748b;
}

/* Checkbox Toggle */
.checkbox-group {
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
}

.checkbox-group input {
    width: 18px;
    height: 18px;
    cursor: pointer;
    accent-color: #2563eb;
}

.checkbox-group label {
    margin-bottom: 0;
    cursor: pointer;
}

/* Button Styles */
.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 40px;
    cursor: pointer;
    font-weight: 600;
    font-size: 14px;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-primary {
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
    color: white;
    width: 100%;
    justify-content: center;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(37, 99, 235, 0.4);
}

.btn-danger {
    background: linear-gradient(135deg, #dc2626, #b91c1c);
    color: white;
    width: 100%;
    justify-content: center;
}

.btn-danger:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(220, 38, 38, 0.4);
}

.btn-outline {
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.15);
    color: #cbd5e1;
}

.btn-outline:hover {
    background: rgba(255, 255, 255, 0.15);
}

/* Danger Zone */
.danger-zone {
    margin-top: 24px;
    padding-top: 24px;
    border-top: 1px solid rgba(239, 68, 68, 0.3);
}

.danger-zone h4 {
    color: #ef4444;
    margin-bottom: 12px;
    font-size: 14px;
}

.danger-text {
    font-size: 13px;
    color: #94a3b8;
    margin-bottom: 16px;
}

/* Modal */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.9);
    backdrop-filter: blur(12px);
    z-index: 1000;
    justify-content: center;
    align-items: center;
}

.modal.show {
    display: flex;
    animation: fadeIn 0.2s ease;
}

.modal-content {
    background: #1e293b;
    border-radius: 24px;
    width: 90%;
    max-width: 450px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    animation: slideUp 0.3s ease;
}

.modal-header {
    padding: 20px 24px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-header h3 {
    font-size: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.modal-close {
    background: none;
    border: none;
    color: white;
    font-size: 28px;
    cursor: pointer;
    opacity: 0.7;
    transition: 0.2s;
}

.modal-close:hover {
    opacity: 1;
}

.modal-body {
    padding: 24px;
}

.modal-footer {
    padding: 20px 24px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    display: flex;
    gap: 12px;
    justify-content: flex-end;
}

/* Animations */
@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes slideUp {
    from { transform: translateY(30px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

/* Responsive */
@media (max-width: 768px) {
    .header { padding: 16px 20px; }
    .container { padding: 24px 20px; }
    .hero-section h1 { font-size: 28px; }
    .settings-grid { grid-template-columns: 1fr; }
    .card-body { padding: 20px; }
}

/* Scrollbar */
::-webkit-scrollbar { width: 6px; }
::-webkit-scrollbar-track { background: #0f172a; }
::-webkit-scrollbar-thumb { background: #2563eb; border-radius: 10px; }
</style>
</head>
<body>

<div class="header">
    <h2>Settings</h2>
    <div class="profile-badge">
        <span><?php echo htmlspecialchars($fullname); ?></span>
        <div class="profile-circle"><?php echo strtoupper(substr($fullname, 0, 1)); ?></div>
    </div>
</div>

<div class="container">
    <!-- Hero Section -->
    <div class="hero-section">
        <h1>⚙ Customize Your Experience</h1>
        <p>Manage your account settings, preferences, and security options</p>
    </div>

    <?php if($success_message): ?>
    <script>
        setTimeout(function() {
            const toast = document.createElement('div');
            toast.className = 'toast success';
            toast.innerHTML = '<span>✅</span><span><?php echo addslashes($success_message); ?></span>';
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }, 100);
    </script>
    <?php endif; ?>

    <?php if($error_message): ?>
    <script>
        setTimeout(function() {
            const toast = document.createElement('div');
            toast.className = 'toast error';
            toast.innerHTML = '<span>❌</span><span><?php echo addslashes($error_message); ?></span>';
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }, 100);
    </script>
    <?php endif; ?>

    <div class="settings-grid">
        <!-- Profile Settings Card -->
        <div class="settings-card">
            <div class="card-header">
                <span>👤</span>
                <h3>Profile Information</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="fullname" value="<?php echo htmlspecialchars($fullname); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                    </div>
                    <button type="submit" name="update_profile" class="btn btn-primary">💾 Save Changes</button>
                </form>
            </div>
        </div>

        <!-- Security Card -->
        <div class="settings-card">
            <div class="card-header">
                <span>🔒</span>
                <h3>Security</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="" id="passwordForm">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" id="current_password" required>
                    </div>
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" id="new_password" required>
                    </div>
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" required>
                    </div>
                    <button type="submit" name="change_password" class="btn btn-primary">🔄 Change Password</button>
                </form>
            </div>
        </div>

        <!-- Preferences Card -->
        <div class="settings-card">
            <div class="card-header">
                <span>🎨</span>
                <h3>Appearance & Preferences</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <div class="form-group">
                        <label>Theme</label>
                        <select name="theme">
                            <option value="dark" <?php echo $theme == 'dark' ? 'selected' : ''; ?>>🌙 Dark Mode</option>
                            <option value="light" <?php echo $theme == 'light' ? 'selected' : ''; ?>>☀️ Light Mode</option>
                            <option value="auto" <?php echo $theme == 'auto' ? 'selected' : ''; ?>>🔄 Auto (System)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <div class="checkbox-group">
                            <input type="checkbox" name="notifications" value="1" id="notifications" <?php echo $notifications ? 'checked' : ''; ?>>
                            <label for="notifications">🔔 Enable Email Notifications</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>📅 Study Reminder Time</label>
                        <input type="time" name="study_reminder" value="<?php echo $study_reminder; ?>">
                    </div>
                    <button type="submit" name="save_preferences" class="btn btn-primary">💾 Save Preferences</button>
                </form>
            </div>
        </div>

        <!-- Danger Zone Card -->
        <div class="settings-card">
            <div class="card-header">
                <span>⚠️</span>
                <h3>Danger Zone</h3>
            </div>
            <div class="card-body">
                <div class="danger-zone">
                    <h4>Delete Account</h4>
                    <p class="danger-text">Once you delete your account, there is no going back. All your data will be permanently removed.</p>
                    <button class="btn btn-danger" onclick="openDeleteModal()">🗑️ Delete Account</button>
                </div>
                <div class="danger-zone">
                    <h4>Clear Data</h4>
                    <p class="danger-text">Clear all your local app data, including saved preferences and cached content.</p>
                    <button class="btn btn-outline" onclick="clearLocalData()">🧹 Clear Local Data</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Account Modal -->
<div class="modal" id="deleteModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>⚠️ Delete Account</h3>
            <button class="modal-close" onclick="closeDeleteModal()">×</button>
        </div>
        <div class="modal-body">
            <p>Are you absolutely sure you want to delete your account?</p>
            <p style="color: #ef4444; margin-top: 12px;">This action cannot be undone. All your data will be permanently removed.</p>
            <div class="form-group" style="margin-top: 20px;">
                <label>Type "DELETE" to confirm</label>
                <input type="text" id="confirmDelete" placeholder="DELETE">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="closeDeleteModal()">Cancel</button>
            <button class="btn btn-danger" onclick="confirmDelete()">Yes, Delete My Account</button>
        </div>
    </div>
</div>

<script>
// Password validation
document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
    const newPass = document.getElementById('new_password').value;
    const confirmPass = document.getElementById('confirm_password').value;
    
    if(newPass !== confirmPass) {
        e.preventDefault();
        showToast('New passwords do not match!', 'error');
        return false;
    }
    
    if(newPass.length < 6) {
        e.preventDefault();
        showToast('Password must be at least 6 characters long!', 'error');
        return false;
    }
});

// Modal functions
function openDeleteModal() {
    document.getElementById('deleteModal').classList.add('show');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('show');
    document.getElementById('confirmDelete').value = '';
}

function confirmDelete() {
    const confirmText = document.getElementById('confirmDelete').value;
    if(confirmText === 'DELETE') {
        showToast('Redirecting to account deletion...', 'info');
        setTimeout(() => {
            window.location.href = '../delete_account.php';
        }, 1500);
    } else {
        showToast('Please type "DELETE" to confirm', 'error');
    }
}

function clearLocalData() {
    if(confirm('Are you sure you want to clear all local data? This will reset your preferences and cached content.')) {
        localStorage.clear();
        sessionStorage.clear();
        showToast('Local data cleared successfully! Page will reload.', 'success');
        setTimeout(() => {
            location.reload();
        }, 1500);
    }
}

function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `<span>${type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️'}</span><span>${message}</span>`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// Close modal on outside click
window.onclick = (e) => {
    const modal = document.getElementById('deleteModal');
    if(e.target === modal) closeDeleteModal();
}
</script>

</body>
</html>