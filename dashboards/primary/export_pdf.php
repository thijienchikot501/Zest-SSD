<?php
// ============================================================
// export_pdf.php - Export Practice Paper as PDF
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
$practice_id = intval($_GET['id'] ?? 0);

if ($practice_id <= 0) {
    die('Invalid practice ID');
}

// Get practice data
$practice = getPracticeData($practice_id, $user_id);
if (!$practice) {
    die('Practice not found or unauthorized');
}

// Set headers for PDF download
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="practice_' . $practice_id . '_' . date('Y-m-d') . '.pdf"');

// ============================================================
// GENERATE PDF USING HTML TO PDF (using simple approach)
// For production, use a library like TCPDF, FPDF, or Dompdf
// ============================================================

// Simple PDF generation using HTML + CSS
// In production, use a proper PDF library

$html = generatePracticeHTML($practice);

// For demonstration, we'll output the HTML with print styles
// In production, use a PDF library
echo '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>' . htmlspecialchars($practice['title']) . '</title>
    <style>
        /* Print styles */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; padding: 40px; color: #333; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
        .school-name { font-size: 24px; font-weight: bold; }
        .exam-title { font-size: 20px; margin: 10px 0; }
        .exam-info { display: flex; justify-content: space-between; margin: 20px 0; }
        .exam-info-item { font-size: 14px; }
        .instructions { background: #f5f5f5; padding: 15px; margin: 20px 0; border-radius: 5px; }
        .question { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
        .question-number { font-weight: bold; color: #6366f1; }
        .question-text { margin: 10px 0; }
        .question-marks { float: right; color: #666; }
        .question-parts { margin-left: 20px; }
        .question-options { margin-left: 20px; }
        .question-options li { list-style: none; margin: 5px 0; }
        .answer-space { border-bottom: 1px dashed #ddd; margin: 10px 0; padding: 20px 0; }
        .marking-scheme { margin-top: 30px; border-top: 2px solid #333; padding-top: 20px; }
        .marking-item { margin: 10px 0; padding: 10px; background: #f9f9f9; border-radius: 5px; }
        .footer { text-align: center; margin-top: 30px; font-size: 12px; color: #666; }
        .page-break { page-break-after: always; }
        @media print {
            body { padding: 20px; }
            .question { border-color: #ccc; }
        }
    </style>
</head>
<body>
' . $html . '
</body>
</html>';

// ============================================================
// HELPER FUNCTIONS
// ============================================================

function getPracticeData($practice_id, $user_id) {
    global $conn;
    
    $sql = "SELECT * FROM practice_questions WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $practice_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return null;
    }
    
    $practice = $result->fetch_assoc();
    $practice['questions_data'] = json_decode($practice['questions_data'], true);
    $practice['marking_scheme'] = json_decode($practice['marking_scheme'], true);
    
    return $practice;
}

function generatePracticeHTML($practice) {
    $html = '';
    
    // Header
    $html .= '<div class="header">';
    $html .= '<div class="school-name">ZEST SSD Academy</div>';
    $html .= '<div class="exam-title">' . htmlspecialchars($practice['title']) . '</div>';
    $html .= '<div class="exam-info">';
    $html .= '<span class="exam-info-item">Subject: ' . htmlspecialchars($practice['subject']) . '</span>';
    $html .= '<span class="exam-info-item">Class: ' . htmlspecialchars($practice['class_level']) . '</span>';
    $html .= '<span class="exam-info-item">Duration: ' . $practice['exam_duration'] . ' minutes</span>';
    $html .= '<span class="exam-info-item">Total Marks: ' . calculateTotalMarks($practice['questions_data']) . '</span>';
    $html .= '</div>';
    $html .= '</div>';
    
    // Student info
    $html .= '<div class="exam-info">';
    $html .= '<span class="exam-info-item">Student Name: ___________________________</span>';
    $html .= '<span class="exam-info-item">Date: ___________________________</span>';
    $html .= '</div>';
    
    // Instructions
    $html .= '<div class="instructions">';
    $html .= '<strong>Instructions:</strong><br>';
    $html .= '1. Answer all questions.<br>';
    $html .= '2. Write your answers clearly.<br>';
    $html .= '3. The paper has ' . count($practice['questions_data']) . ' questions.<br>';
    if (!empty($practice['special_instructions'])) {
        $html .= '4. ' . htmlspecialchars($practice['special_instructions']) . '<br>';
    }
    $html .= '</div>';
    
    // Questions
    $html .= '<h2>Questions</h2>';
    foreach ($practice['questions_data'] as $index => $question) {
        $num = $index + 1;
        $html .= '<div class="question">';
        $html .= '<div class="question-number">Question ' . $num . ' <span class="question-marks">[' . ($question['marks'] ?? 1) . ' marks]</span></div>';
        $html .= '<div class="question-text">' . htmlspecialchars($question['text']) . '</div>';
        
        // Options for multiple choice
        if (isset($question['options']) && is_array($question['options'])) {
            $html .= '<ul class="question-options">';
            foreach ($question['options'] as $option) {
                $html .= '<li>' . htmlspecialchars($option) . '</li>';
            }
            $html .= '</ul>';
        }
        
        // Parts for structured questions
        if (isset($question['parts']) && is_array($question['parts'])) {
            $html .= '<div class="question-parts">';
            foreach ($question['parts'] as $part_index => $part) {
                $html .= '<p>(' . chr(97 + $part_index) . ') ' . htmlspecialchars($part) . '</p>';
            }
            $html .= '</div>';
        }
        
        // Answer space
        $html .= '<div class="answer-space">';
        $html .= '<p><em>Answer:</em></p>';
        $html .= '<br><br><br><br><br>';
        $html .= '</div>';
        
        $html .= '</div>';
    }
    
    // Marking Scheme
    $html .= '<div class="page-break"></div>';
    $html .= '<div class="marking-scheme">';
    $html .= '<h2>Marking Scheme</h2>';
    
    if (!empty($practice['marking_scheme'])) {
        foreach ($practice['marking_scheme'] as $scheme) {
            $html .= '<div class="marking-item">';
            $html .= '<strong>Question ' . $scheme['question'] . '</strong><br>';
            $html .= '<strong>Answer:</strong> ' . htmlspecialchars($scheme['answer'] ?? 'Not provided') . '<br>';
            $html .= '<strong>Marks:</strong> ' . ($scheme['marks'] ?? 1) . '<br>';
            if (!empty($scheme['key_points'])) {
                $html .= '<strong>Key Points:</strong><br>';
                $html .= '<ul>';
                foreach ($scheme['key_points'] as $point) {
                    $html .= '<li>' . htmlspecialchars($point) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= '</div>';
        }
    }
    $html .= '</div>';
    
    // Teacher Notes
    if (!empty($practice['teacher_notes'])) {
        $notes = is_string($practice['teacher_notes']) ? 
                 json_decode($practice['teacher_notes'], true) : 
                 $practice['teacher_notes'];
        
        $html .= '<div class="teacher-notes" style="margin-top: 30px; border-top: 2px solid #333; padding-top: 20px;">';
        $html .= '<h2>Teacher Notes</h2>';
        
        if (isset($notes['competencies'])) {
            $html .= '<h4>Expected Competencies:</h4>';
            $html .= '<p>' . htmlspecialchars($notes['competencies']) . '</p>';
        }
        
        if (isset($notes['common_mistakes'])) {
            $html .= '<h4>Common Mistakes:</h4>';
            $html .= '<p>' . htmlspecialchars($notes['common_mistakes']) . '</p>';
        }
        
        if (isset($notes['teaching_tips'])) {
            $html .= '<h4>Teaching Tips:</h4>';
            $html .= '<p>' . htmlspecialchars($notes['teaching_tips']) . '</p>';
        }
        $html .= '</div>';
    }
    
    // Footer
    $html .= '<div class="footer">';
    $html .= 'Generated by ZEST SSD AI - ' . date('F d, Y H:i') . '<br>';
    $html .= '© ' . date('Y') . ' ZEST SSD. All rights reserved.';
    $html .= '</div>';
    
    return $html;
}

function calculateTotalMarks($questions) {
    $total = 0;
    foreach ($questions as $question) {
        $total += $question['marks'] ?? 1;
    }
    return $total;
}
?>