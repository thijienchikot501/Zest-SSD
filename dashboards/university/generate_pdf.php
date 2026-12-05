<?php
session_start();

// Check authentication
if(!isset($_SESSION['user_id'])) {
    header('HTTP/1.0 403 Forbidden');
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Get POST data
$rawData = file_get_contents('php://input');
$input = json_decode($rawData, true);

// If no JSON data, try form data
if (!$input && isset($_POST['data'])) {
    $input = json_decode($_POST['data'], true);
}

if (!$input || !isset($input['summary'])) {
    header('HTTP/1.0 400 Bad Request');
    echo json_encode(['error' => 'No summary provided']);
    exit();
}

// Get user info
$userId = $_SESSION['user_id'];
$userName = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'User';
$userCourse = 'General Studies';
$userUniversity = 'University';

// Try to get user details from database
try {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
    
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT course_name, custom_university FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $userCourse = $user['course_name'] ?? 'General Studies';
            $userUniversity = $user['custom_university'] ?? 'University';
        }
    }
} catch (Exception $e) {
    error_log("Error fetching user: " . $e->getMessage());
}

$title = $input['title'] ?? 'Untitled Document';
$summary = $input['summary'];

// Clean summary
$summary = strip_tags($summary);
$summary = htmlspecialchars($summary, ENT_QUOTES, 'UTF-8');

// Format summary with markdown support
$summary = preg_replace('/^## (.*?)$/m', '<h2>$1</h2>', $summary);
$summary = preg_replace('/^### (.*?)$/m', '<h3>$1</h3>', $summary);
$summary = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $summary);
$summary = nl2br($summary);

// Generate a unique filename
$filename = 'academic_summary_' . date('Y-m-d_H-i-s') . '.html';

// Create the HTML content
$html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Academic Summary Report</title>
    <style>
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
        }
        body {
            font-family: "Times New Roman", Times, serif;
            padding: 40px;
            max-width: 900px;
            margin: 0 auto;
            background: white;
            color: #1e293b;
            line-height: 1.6;
        }
        .header {
            border-bottom: 3px solid #0F47AF;
            padding-bottom: 15px;
            margin-bottom: 25px;
            overflow: hidden;
        }
        .logo-section {
            float: left;
        }
        .logo {
            color: #0F47AF;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }
        .logo-sub {
            color: #475569;
            font-size: 12px;
            display: block;
            margin-top: 2px;
        }
        .report-title {
            float: right;
            margin-top: 10px;
            font-size: 18px;
            font-weight: 700;
            color: #0F47AF;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .info-box {
            background: #f8fafc;
            padding: 18px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            border-left: 4px solid #0F47AF;
            font-size: 13px;
            overflow: hidden;
        }
        .info-box p {
            margin: 3px 0;
            float: left;
            width: 50%;
        }
        .info-box p:nth-child(odd) {
            clear: left;
        }
        .info-box strong {
            color: #0F47AF;
            font-weight: 600;
        }
        
        .summary-title {
            text-align: center;
            color: #0F47AF;
            font-size: 20px;
            font-weight: 700;
            margin: 30px 0 20px 0;
            letter-spacing: 0.5px;
            border-top: 2px solid #e2e8f0;
            padding-top: 20px;
        }
        
        .content {
            line-height: 1.8;
            font-size: 14px;
            margin: 20px 0;
            text-align: justify;
        }
        .content h2 {
            color: #0F47AF;
            margin: 20px 0 10px 0;
            font-size: 18px;
            border-left: 4px solid #0F47AF;
            padding-left: 12px;
        }
        .content h3 {
            color: #078930;
            margin: 15px 0 8px 0;
            font-size: 16px;
        }
        .content p {
            margin-bottom: 10px;
        }
        .content ul, .content ol {
            margin-left: 25px;
            margin-bottom: 10px;
        }
        
        .footer {
            border-top: 2px solid #e2e8f0;
            padding-top: 15px;
            margin-top: 30px;
            text-align: center;
            font-size: 10px;
            color: #64748b;
        }
        .footer p {
            margin: 3px 0;
        }
        
        .disclaimer {
            font-style: italic;
            color: #94a3b8;
            margin-top: 10px;
            font-size: 10px;
        }
        
        .print-btn {
            display: inline-block;
            padding: 12px 30px;
            background: #0F47AF;
            color: white;
            border: none;
            border-radius: 30px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            margin: 20px 0;
            text-decoration: none;
        }
        .print-btn:hover {
            background: #0a3578;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(15, 71, 175, 0.3);
        }
        
        @media print {
            body { 
                padding: 20px; 
            }
            .no-print { 
                display: none !important; 
            }
            .info-box { 
                background: #f8fafc !important; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            .header { 
                border-color: #0F47AF !important; 
            }
            .print-btn { 
                display: none !important; 
            }
            .info-box p {
                float: none;
                width: 100%;
            }
        }
        
        @media (max-width: 600px) {
            body { 
                padding: 20px; 
            }
            .logo-section {
                float: none;
                text-align: center;
            }
            .report-title {
                float: none;
                text-align: center;
                margin-top: 10px;
                display: block;
            }
            .logo {
                font-size: 22px;
            }
            .info-box p {
                float: none;
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo-section">
            <div class="logo">ZEST SSD</div>
            <span class="logo-sub">Academic Summarizer</span>
        </div>
        <div class="report-title">Generated Summary Report</div>
    </div>
    
    <div class="info-box">
        <p><strong>Original Document:</strong> ' . $title . '</p>
        <p><strong>Generated:</strong> ' . date('l, F d, Y \a\t H:i:s') . '</p>
        <p><strong>Prepared for:</strong> ' . $userName . '</p>
        <p><strong>Course:</strong> ' . $userCourse . '</p>
        <p><strong>University:</strong> ' . $userUniversity . '</p>
    </div>
    
    <div class="summary-title">Academic Summary</div>
    
    <div class="content">
        ' . $summary . '
    </div>
    
    <div class="footer">
        <p><strong>ZEST SSD Academic Summarizer</strong></p>
        <p>Generated: ' . date('Y-m-d H:i:s') . ' | Page 1 of 1</p>
        <p>© ' . date('Y') . ' ZEST SSD. All rights reserved.</p>
        <p class="disclaimer">This summary was generated automatically. Please verify the accuracy against the original document.</p>
    </div>
    
    <div style="text-align: center; margin-top: 30px;" class="no-print">
        <button onclick="window.print()" class="print-btn">
            📄 Save as PDF
        </button>
        <br>
        <span style="font-size: 12px; color: #64748b;">
            Click the button above, then select "Save as PDF" in the print dialog
        </span>
        <br>
        <button onclick="window.close()" style="margin-top: 10px; padding: 8px 20px; background: #e2e8f0; border: none; border-radius: 20px; cursor: pointer; font-size: 12px;">
            Close Window
        </button>
    </div>
</body>
</html>';

// Output the HTML
echo $html;
?>