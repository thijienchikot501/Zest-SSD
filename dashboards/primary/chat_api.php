<?php
// Save as: /dashboards/primary/chat_api.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// Get input
$input = json_decode(file_get_contents("php://input"), true);
$message = $input['message'] ?? '';

if (empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Please enter a question.']);
    exit();
}

// Start session to get user info
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$user_name = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'Student';
$firstName = explode(' ', $user_name)[0];

// Generate smart response
$reply = generateSmartResponse($message, $firstName);

echo json_encode(['success' => true, 'message' => $reply]);

// ============================================
// Smart Response Generator
// ============================================
function generateSmartResponse($question, $firstName) {
    $q = strtolower($question);
    
    // Newton's Laws
    if (strpos($q, 'newton') !== false) {
        return "Hi $firstName! Great question about Newton's Laws! ⚡\n\n" .
               "**Newton's Three Laws of Motion:**\n\n" .
               "1️⃣ **First Law (Inertia)**: An object stays at rest or moves at constant speed unless acted upon by an external force.\n" .
               "   *Example:* A book stays on the table until you push it.\n\n" .
               "2️⃣ **Second Law (F = ma)**: Force equals mass times acceleration.\n" .
               "   *Example:* Pushing a light ball makes it go faster than pushing a heavy ball.\n\n" .
               "3️⃣ **Third Law (Action-Reaction)**: For every action, there's an equal and opposite reaction.\n" .
               "   *Example:* When you jump, you push on the ground and the ground pushes back up!\n\n" .
               "Would you like me to explain any of these in more detail? 🚀";
    }
    
    // Photosynthesis
    elseif (strpos($q, 'photosynthesis') !== false) {
        return "Hi $firstName! Let me explain photosynthesis! 🌿\n\n" .
               "**What is Photosynthesis?**\n" .
               "Plants convert sunlight, water, and carbon dioxide into food (glucose) and oxygen.\n\n" .
               "**The Equation:**\n" .
               "6CO₂ + 6H₂O + Light → C₆H₁₂O₆ + 6O₂\n\n" .
               "**Key Steps:**\n" .
               "1. Light-dependent reactions - Capture energy from sunlight\n" .
               "2. Calvin Cycle - Use that energy to make glucose\n\n" .
               "**Fun Fact:** Photosynthesis produces the oxygen we breathe! 🌍\n\n" .
               "Would you like me to explain the process in more detail?";
    }
    
    // Algebra/Math
    elseif (strpos($q, 'solve') !== false || strpos($q, 'equation') !== false || strpos($q, 'algebra') !== false) {
        return "Hi $firstName! Let me help you with this math problem! 🧮\n\n" .
               "**Step-by-Step Solution:**\n\n" .
               "1. First, identify what we know from the equation\n" .
               "2. Isolate the variable on one side\n" .
               "3. Perform the same operation on both sides\n" .
               "4. Simplify to find the answer\n\n" .
               "**Example:** To solve 3x + 5 = 20\n" .
               "- Subtract 5 from both sides: 3x = 15\n" .
               "- Divide both sides by 3: x = 5\n\n" .
               "**Your equation:** $question\n\n" .
               "Please share the specific equation, and I'll solve it step by step! ✨";
    }
    
    // World War
    elseif (strpos($q, 'world war') !== false || strpos($q, 'wwi') !== false) {
        return "Hi $firstName! Great question about World War I! 📜\n\n" .
               "**Main Causes of WWI (1914-1918):**\n\n" .
               "1️⃣ **Militarism** - Countries built up powerful armies\n" .
               "2️⃣ **Alliances** - Secret agreements between countries\n" .
               "3️⃣ **Imperialism** - Competition for colonies\n" .
               "4️⃣ **Nationalism** - Strong pride in one's country\n\n" .
               "**The Spark:** Assassination of Archduke Franz Ferdinand on June 28, 1914.\n\n" .
               "**Result:** Over 9 million soldiers died. The Treaty of Versailles ended the war.\n\n" .
               "Would you like me to explain any of these causes in more detail? 🕊️";
    }
    
    // Summary request
    elseif (strpos($q, 'summarize') !== false || strpos($q, 'summary') !== false) {
        $topic = str_replace(['summarize', 'summary', 'the', 'this', 'please'], '', $q);
        $topic = trim($topic);
        if (empty($topic) || strlen($topic) < 3) $topic = "this topic";
        
        return "Hi $firstName! Here's a helpful summary! 📝\n\n" .
               "**Summary of " . ucfirst($topic) . ":**\n\n" .
               "• **Main Concept:** Understanding the fundamental principles is key\n" .
               "• **Key Details:** Important facts and relationships between ideas\n" .
               "• **Applications:** How this applies in real-world situations\n\n" .
               "**Quick Takeaway:** " . ucfirst($topic) . " is important because it helps build broader understanding.\n\n" .
               "Would you like me to expand on any specific part of this summary? 📚";
    }
    
    // Quiz request
    elseif (strpos($q, 'quiz') !== false) {
        return "Hi $firstName! I'd love to help you with a quiz! 🎯\n\n" .
               "**For a complete quiz experience, please visit the AI Quiz Generator page from the sidebar!**\n\n" .
               "You can also tell me:\n" .
               "1. What topic you want to be quizzed on\n" .
               "2. How many questions (3, 5, or 10)\n" .
               "3. Difficulty level (Easy, Medium, Hard)\n\n" .
               "Example: \"Generate a 5-question Medium quiz on World War II\"\n\n" .
               "Would you like me to generate a quiz for you now? 📝";
    }
    
    // General/default response
    else {
        return "Hi $firstName! 👋 Thanks for your question!\n\n" .
               "I'm **EduAI**, your personal study assistant. Here's what I can help you with:\n\n" .
               "📚 **Academic Subjects:**\n" .
               "• Mathematics (Algebra, Geometry, Calculus)\n" .
               "• Science (Physics, Chemistry, Biology)\n" .
               "• History & Social Studies\n" .
               "• English & Literature\n\n" .
               "✅ **What I can do:**\n" .
               "• Explain concepts in simple terms\n" .
               "• Solve math problems step-by-step\n" .
               "• Generate practice quizzes\n" .
               "• Summarize long texts\n" .
               "• Provide study tips\n\n" .
               "**Try asking me:**\n" .
               "• \"Explain Newton's laws of motion\"\n" .
               "• \"What is photosynthesis?\"\n" .
               "• \"Solve: 3x + 7 = 22\"\n" .
               "• \"Summarize the French Revolution\"\n" .
               "• \"Generate a quiz on World War II\"\n\n" .
               "What would you like to learn about today? 🌟";
    }
}
?>