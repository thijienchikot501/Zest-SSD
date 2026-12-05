<?php
require_once 'config/config.php';

// Start session for messages
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if(!isset($_GET['token'])){
    header("Location: forgot-password.php?message=" . urlencode("Invalid password reset link") . "&type=error");
    exit();
}

$token = $_GET['token'];

$stmt = $conn->prepare("SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW()");

$stmt->bind_param("s", $token);
$stmt->execute();

$result = $stmt->get_result();

if($result->num_rows == 0){
    header("Location: forgot-password.php?message=" . urlencode("Invalid or expired reset link. Please request a new one.") . "&type=error");
    exit();
}

$resetData = $result->fetch_assoc();
$email = $resetData['email'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <meta name="description" content="ZEST SSD - Create New Password">
    <title>ZEST SSD - Create New Password</title>
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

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
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
            --radius-sm: 0.5rem;
            --radius: 0.75rem;
            --radius-lg: 1rem;
            --radius-xl: 1.5rem;
            --radius-2xl: 2rem;
            --radius-full: 9999px;
            --font-sans: 'Inter', system-ui, -apple-system, sans-serif;
            --font-serif: 'Playfair Display', Georgia, serif;
        }

        body {
            font-family: var(--font-sans);
            background: var(--gradient);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: radial-gradient(circle at 20% 40%, rgba(255,255,255,0.1) 0%, transparent 50%);
            pointer-events: none;
        }

        .reset-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 100px 16px 40px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .reset-container {
                padding: 80px 12px 32px;
            }
        }

        .reset-wrapper {
            width: 100%;
            max-width: 500px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.98);
            border-radius: 32px;
            overflow: hidden;
            box-shadow: var(--shadow-2xl);
            position: relative;
            animation: fadeInUp 0.6s ease;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .reset-wrapper::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #000000, #DA121A, #078930, #0F47AF, #FCDD09);
            z-index: 2;
        }

        .reset-header {
            background: linear-gradient(135deg, #0F47AF, #078930);
            padding: 48px 32px;
            text-align: center;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .reset-header::before {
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

        @media (max-width: 768px) {
            .reset-header {
                padding: 32px 24px;
            }
        }

        .reset-icon {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 40px;
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 1;
        }

        @media (max-width: 480px) {
            .reset-icon {
                width: 60px;
                height: 60px;
                font-size: 30px;
            }
        }

        .reset-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 480px) {
            .reset-header h1 {
                font-size: 24px;
            }
        }

        .reset-header p {
            font-size: 14px;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        .reset-content {
            padding: 48px 32px;
            background: white;
        }

        @media (max-width: 768px) {
            .reset-content {
                padding: 32px 24px;
            }
        }

        .info-box {
            background: linear-gradient(135deg, rgba(15, 71, 175, 0.05), rgba(7, 137, 48, 0.05));
            border-left: 4px solid var(--primary);
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 32px;
            display: flex;
            gap: 12px;
            align-items: flex-start;
        }

        .info-box i {
            color: var(--primary);
            font-size: 20px;
            margin-top: 2px;
        }

        .info-box p {
            color: var(--text-soft);
            font-size: 13px;
            line-height: 1.5;
            flex: 1;
        }

        .form-group {
            margin-bottom: 24px;
            position: relative;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            color: var(--dark);
            font-weight: 600;
            font-size: 14px;
        }

        .form-label i {
            color: var(--primary);
            width: 18px;
        }

        .required::after {
            content: '*';
            color: var(--accent);
            margin-left: 4px;
        }

        .password-wrapper {
            position: relative;
        }

        .form-input {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid var(--border);
            border-radius: 16px;
            background: white;
            font-size: 16px;
            font-family: var(--font-sans);
            transition: all 0.3s;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(15, 71, 175, 0.1);
        }

        .password-toggle {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-soft);
            cursor: pointer;
            font-size: 18px;
            padding: 8px;
            transition: color 0.3s;
        }

        .password-toggle:hover {
            color: var(--primary);
        }

        .password-strength {
            margin-top: 8px;
            font-size: 12px;
        }

        .strength-bar {
            height: 4px;
            background: var(--border);
            border-radius: 2px;
            margin-top: 8px;
            overflow: hidden;
        }

        .strength-fill {
            height: 100%;
            width: 0%;
            transition: width 0.3s ease;
            border-radius: 2px;
        }

        .strength-text {
            margin-top: 5px;
            font-size: 11px;
            color: var(--text-soft);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px 24px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            width: 100%;
        }

        .btn-primary {
            background: var(--gradient-primary);
            color: white;
            margin-top: 10px;
            box-shadow: var(--shadow);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .btn-primary:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .loader {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.6s linear infinite;
            display: none;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .requirements {
            background: #f8fafc;
            padding: 12px;
            border-radius: 12px;
            margin-top: 12px;
            font-size: 11px;
            color: var(--text-soft);
        }

        .requirements ul {
            list-style: none;
            margin-top: 8px;
        }

        .requirements li {
            padding: 4px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .requirements li i {
            font-size: 10px;
            width: 16px;
        }

        .requirements li.valid {
            color: var(--secondary);
        }

        .requirements li.invalid {
            color: var(--accent);
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .notification-toast {
            padding: 14px 16px;
            background: white;
            border-radius: 16px;
            box-shadow: var(--shadow-xl);
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary);
            animation: slideIn 0.3s ease;
        }

        .notification-toast.error {
            border-left-color: var(--accent);
            background: #fff5f5;
            color: var(--accent);
        }

        .notification-toast.success {
            border-left-color: var(--secondary);
            background: #f0fdf4;
            color: var(--secondary);
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-wrapper">
            <div class="reset-header">
                <div class="reset-icon">
                    <i class="fas fa-lock"></i>
                </div>
                <h1>Create New Password</h1>
                <p>Enter your new password below</p>
            </div>
            
            <div class="reset-content">
                <div class="info-box">
                    <i class="fas fa-envelope"></i>
                    <p>Resetting password for: <strong><?php echo htmlspecialchars($email); ?></strong></p>
                </div>

                <?php if (isset($_GET['message'])): ?>
                <div class="notification-toast <?php echo isset($_GET['type']) && $_GET['type'] === 'error' ? 'error' : 'success'; ?>">
                    <i class="fas <?php echo isset($_GET['type']) && $_GET['type'] === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?>"></i>
                    <div><?php echo htmlspecialchars($_GET['message']); ?></div>
                </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['reset_error'])): ?>
                <div class="notification-toast error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div><?php echo htmlspecialchars($_SESSION['reset_error']); unset($_SESSION['reset_error']); ?></div>
                </div>
                <?php endif; ?>

                <form action="update-password.php" method="POST" id="resetForm">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i>
                            New Password <span class="required"></span>
                        </label>
                        <div class="password-wrapper">
                            <input 
                                type="password" 
                                name="password"
                                id="password"
                                class="form-input" 
                                placeholder="Enter new password"
                                required
                            >
                            <button type="button" class="password-toggle" onclick="togglePassword('password')">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                        <div class="password-strength">
                            <div class="strength-bar">
                                <div class="strength-fill" id="strengthFill"></div>
                            </div>
                            <div class="strength-text" id="strengthText"></div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-check-circle"></i>
                            Confirm New Password <span class="required"></span>
                        </label>
                        <div class="password-wrapper">
                            <input 
                                type="password" 
                                name="confirm_password"
                                id="confirm_password"
                                class="form-input" 
                                placeholder="Confirm new password"
                                required
                            >
                            <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="requirements" id="requirements">
                        <small><i class="fas fa-shield-alt"></i> Password must contain:</small>
                        <ul>
                            <li id="lengthReq"><i class="fas fa-circle"></i> At least 8 characters</li>
                            <li id="upperReq"><i class="fas fa-circle"></i> At least 1 uppercase letter</li>
                            <li id="lowerReq"><i class="fas fa-circle"></i> At least 1 lowercase letter</li>
                            <li id="numberReq"><i class="fas fa-circle"></i> At least 1 number</li>
                            <li id="specialReq"><i class="fas fa-circle"></i> At least 1 special character</li>
                        </ul>
                    </div>
                    
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <span>Reset Password</span>
                        <div class="loader" id="submitLoader"></div>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function togglePassword(fieldId) {
            const passwordInput = document.getElementById(fieldId);
            const toggleBtn = passwordInput.parentElement.querySelector('.password-toggle i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleBtn.classList.remove('fa-eye');
                toggleBtn.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleBtn.classList.remove('fa-eye-slash');
                toggleBtn.classList.add('fa-eye');
            }
        }

        // Password strength checker
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirm_password');
        const strengthFill = document.getElementById('strengthFill');
        const strengthText = document.getElementById('strengthText');

        function checkPasswordStrength(password) {
            let strength = 0;
            const checks = {
                length: password.length >= 8,
                upper: /[A-Z]/.test(password),
                lower: /[a-z]/.test(password),
                number: /[0-9]/.test(password),
                special: /[!@#$%^&*(),.?":{}|<>]/.test(password)
            };
            
            // Update requirement list
            document.getElementById('lengthReq').className = checks.length ? 'valid' : 'invalid';
            document.getElementById('upperReq').className = checks.upper ? 'valid' : 'invalid';
            document.getElementById('lowerReq').className = checks.lower ? 'valid' : 'invalid';
            document.getElementById('numberReq').className = checks.number ? 'valid' : 'invalid';
            document.getElementById('specialReq').className = checks.special ? 'valid' : 'invalid';
            
            // Update requirement icons
            updateRequirementIcon('lengthReq', checks.length);
            updateRequirementIcon('upperReq', checks.upper);
            updateRequirementIcon('lowerReq', checks.lower);
            updateRequirementIcon('numberReq', checks.number);
            updateRequirementIcon('specialReq', checks.special);
            
            // Calculate strength
            if (checks.length) strength++;
            if (checks.upper) strength++;
            if (checks.lower) strength++;
            if (checks.number) strength++;
            if (checks.special) strength++;
            
            // Update strength bar
            const percentage = (strength / 5) * 100;
            strengthFill.style.width = percentage + '%';
            
            // Update strength text and color
            if (password.length === 0) {
                strengthFill.style.backgroundColor = '#e2e8f0';
                strengthText.textContent = 'Enter a password';
            } else if (strength <= 2) {
                strengthFill.style.backgroundColor = '#DA121A';
                strengthText.textContent = 'Weak password';
            } else if (strength <= 3) {
                strengthFill.style.backgroundColor = '#FCDD09';
                strengthText.textContent = 'Fair password';
            } else if (strength <= 4) {
                strengthFill.style.backgroundColor = '#078930';
                strengthText.textContent = 'Good password';
            } else {
                strengthFill.style.backgroundColor = '#0F47AF';
                strengthText.textContent = 'Strong password!';
            }
            
            return strength === 5;
        }

        function updateRequirementIcon(elementId, isValid) {
            const element = document.getElementById(elementId);
            const icon = element.querySelector('i');
            if (isValid) {
                icon.className = 'fas fa-check-circle';
                element.style.color = '#078930';
            } else {
                icon.className = 'fas fa-times-circle';
                element.style.color = '#DA121A';
            }
        }

        passwordInput.addEventListener('input', function() {
            checkPasswordStrength(this.value);
            checkPasswordsMatch();
        });

        function checkPasswordsMatch() {
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            
            if (confirm.length > 0 && password !== confirm) {
                confirmInput.style.borderColor = '#DA121A';
                return false;
            } else if (confirm.length > 0 && password === confirm) {
                confirmInput.style.borderColor = '#078930';
                return true;
            }
            return true;
        }

        confirmInput.addEventListener('input', checkPasswordsMatch);

        // Form validation
        document.getElementById('resetForm').addEventListener('submit', function(e) {
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            
            // Check if password meets requirements
            const isStrong = checkPasswordStrength(password);
            
            if (!isStrong) {
                e.preventDefault();
                showMessage('Please ensure your password meets all requirements', true);
                return false;
            }
            
            if (password !== confirm) {
                e.preventDefault();
                showMessage('Passwords do not match', true);
                return false;
            }
            
            if (password.length < 8) {
                e.preventDefault();
                showMessage('Password must be at least 8 characters long', true);
                return false;
            }
            
            const submitBtn = document.getElementById('submitBtn');
            const loader = document.getElementById('submitLoader');
            const btnText = submitBtn.querySelector('span');
            
            submitBtn.disabled = true;
            btnText.textContent = 'Resetting Password...';
            loader.style.display = 'block';
        });
        
        function showMessage(message, isError = false) {
            // Remove existing message
            const existingMsg = document.querySelector('.notification-toast');
            if (existingMsg) existingMsg.remove();
            
            const msgDiv = document.createElement('div');
            msgDiv.className = 'notification-toast ' + (isError ? 'error' : 'success');
            msgDiv.innerHTML = `
                <i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i>
                <div>${message}</div>
            `;
            
            const content = document.querySelector('.reset-content');
            const infoBox = document.querySelector('.info-box');
            content.insertBefore(msgDiv, infoBox.nextSibling);
            
            setTimeout(() => {
                msgDiv.style.opacity = '0';
                setTimeout(() => msgDiv.remove(), 300);
            }, 5000);
        }
        
        // Auto-hide notification toasts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.notification-toast').forEach(toast => {
                if (!toast.classList.contains('custom-toast')) {
                    toast.style.opacity = '0';
                    toast.style.transition = 'opacity 0.3s';
                    setTimeout(() => toast.remove(), 300);
                }
            });
        }, 5000);
        
        // Remove query params from URL without reloading
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.pathname + '?token=' + '<?php echo htmlspecialchars($token); ?>');
        }
    </script>
</body>
</html>