<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <meta name="description" content="ZEST SSD - Reset Your Password">
    <title>ZEST SSD - Reset Your Password</title>
    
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

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--text-soft);
            margin-bottom: 24px;
            font-size: 14px;
            padding: 8px 16px;
            border-radius: 50px;
            border: 1px solid var(--border);
            transition: all 0.3s;
            text-decoration: none;
        }

        .back-link:hover {
            color: var(--primary);
            border-color: var(--primary);
            transform: translateX(-5px);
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

        .reset-footer {
            margin-top: 32px;
            text-align: center;
            padding-top: 24px;
            border-top: 1px solid var(--border);
        }

        .reset-footer p {
            color: var(--text-soft);
            font-size: 13px;
        }

        .reset-footer a {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            transition: color 0.3s;
        }

        .reset-footer a:hover {
            color: var(--secondary);
        }

        @media (max-width: 480px) {
            .btn {
                padding: 12px 20px;
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-wrapper">
            <div class="reset-header">
                <div class="reset-icon">
                    <i class="fas fa-key"></i>
                </div>
                <h1>Forgot Password?</h1>
                <p>Don't worry, we've got your back!</p>
            </div>
            
            <div class="reset-content">
                <a href="login.php" class="back-link">
                    <i class="fas fa-arrow-left"></i>
                    Back to Login
                </a>

                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <p>Enter your registered email address and we'll send you a link to reset your password.</p>
                </div>

                <?php if (isset($_GET['message'])): ?>
                <div class="notification-toast <?php echo isset($_GET['type']) && $_GET['type'] === 'error' ? 'error' : 'success'; ?>">
                    <i class="fas <?php echo isset($_GET['type']) && $_GET['type'] === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?>"></i>
                    <div><?php echo htmlspecialchars($_GET['message']); ?></div>
                </div>
                <?php endif; ?>

                <form action="send-reset.php" method="POST" id="resetForm">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i>
                            Email Address <span class="required"></span>
                        </label>
                        <input 
                            type="email" 
                            name="email"
                            id="email"
                            class="form-input" 
                            placeholder="your.email@example.com"
                            value="<?php echo isset($_GET['email']) ? htmlspecialchars($_GET['email']) : ''; ?>"
                            required
                            autofocus
                        >
                    </div>
                    
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <span>Send Reset Link</span>
                        <div class="loader" id="submitLoader"></div>
                    </button>
                </form>

                <div class="reset-footer">
                    <p>
                        Remember your password? 
                        <a href="login.php">Back to Login</a>
                    </p>
                    <p style="margin-top: 12px; font-size: 11px;">
                        <i class="fas fa-shield-alt"></i> Secure password recovery
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Form submission with loading state
        document.getElementById('resetForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            
            // Client-side validation
            if (!email) {
                e.preventDefault();
                showToast('Please enter your email address', true);
                return false;
            }
            
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailPattern.test(email)) {
                e.preventDefault();
                showToast('Please enter a valid email address', true);
                return false;
            }
            
            const submitBtn = document.getElementById('submitBtn');
            const loader = document.getElementById('submitLoader');
            const btnText = submitBtn.querySelector('span');
            
            submitBtn.disabled = true;
            btnText.textContent = 'Sending...';
            loader.style.display = 'block';
        });
        
        // Toast notification function
        function showToast(message, isError = false) {
            // Remove existing toasts
            const existingToasts = document.querySelectorAll('.custom-toast');
            existingToasts.forEach(toast => toast.remove());
            
            const toast = document.createElement('div');
            toast.className = 'custom-toast notification-toast ' + (isError ? 'error' : 'success');
            toast.style.position = 'fixed';
            toast.style.bottom = '20px';
            toast.style.right = '20px';
            toast.style.zIndex = '9999';
            toast.style.minWidth = '250px';
            toast.innerHTML = `
                <i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i>
                <div>${message}</div>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transition = 'opacity 0.3s';
                setTimeout(() => toast.remove(), 300);
            }, 4000);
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
            window.history.replaceState(null, null, window.location.pathname);
        }
        
        // Add touch feedback for buttons
        document.querySelectorAll('.btn, .back-link').forEach(btn => {
            btn.addEventListener('touchstart', function() {
                this.style.opacity = '0.7';
            });
            btn.addEventListener('touchend', function() {
                this.style.opacity = '1';
            });
        });
        
        // Allow Enter key submission
        document.getElementById('email').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('resetForm').submit();
            }
        });
    </script>
</body>
</html>