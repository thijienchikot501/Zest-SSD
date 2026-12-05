<?php
// gemini_presentation_api.php - REAL GEMINI INTEGRATION
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized - Please login']);
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

// Get and decode JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
    exit();
}

$topic = trim($input['topic'] ?? '');
$presentationType = trim($input['presentationType'] ?? 'academic');
$numSlides = intval($input['slides'] ?? 10);
$instructions = trim($input['instructions'] ?? '');

if (empty($topic)) {
    echo json_encode(['success' => false, 'message' => 'Please enter a presentation topic']);
    exit();
}

// Build the prompt
$prompt = buildPresentationPrompt($topic, $presentationType, $numSlides, $instructions);

// Call Gemini API
$result = callGeminiAPI($prompt);

if ($result['success']) {
    echo json_encode([
        'success' => true,
        'presentation' => $result['content'],
        'message' => '✨ Presentation generated with Gemini AI!'
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => $result['message']
    ]);
}

/**
 * Builds a detailed structured prompt for Gemini
 */
function buildPresentationPrompt($topic, $type, $numSlides, $instructions) {
    $typeDescriptions = [
        'academic' => 'Academic lecture for students. Use educational tone with clear explanations, definitions, and examples.',
        'research' => 'Research presentation for academic conference. Include hypothesis, methodology, results, discussion, conclusions.',
        'project' => 'Project defense. Include problem statement, objectives, methodology, results, future work.',
        'seminar' => 'Seminar for professional audience. Engaging with real-world examples and case studies.',
        'business' => 'Business presentation. Include market analysis, strategy, financial projections, action items.'
    ];
    
    $typeDesc = $typeDescriptions[$type] ?? $typeDescriptions['academic'];
    
    $prompt = <<<PROMPT
You are an expert presentation designer. Create a high-quality, professional presentation about "{$topic}".

**PRESENTATION DETAILS:**
- Type: {$typeDesc}
- Number of slides: {$numSlides}
- Additional instructions: {$instructions}

**IMPORTANT FORMATTING RULES:**
Return ONLY valid JSON. No markdown formatting, no explanation text outside the JSON.

**JSON STRUCTURE (MUST FOLLOW EXACTLY):**
{
  "title": "Main presentation title here",
  "slides": [
    {
      "slide_number": 1,
      "title": "Title of first slide",
      "content": "A substantive paragraph explaining the key concept of this slide (50-100 words)",
      "bullet_points": [
        "Key point 1",
        "Key point 2",
        "Key point 3"
      ],
      "speaker_notes": "Brief speaking notes",
      "image_prompt": "Detailed description of an image suitable for this slide"
    }
  ]
}

**IMAGE REQUIREMENTS:**

For EVERY slide include an image_prompt.

The image_prompt should:
- Describe a realistic professional image
- Be between 15 and 30 words
- Match the slide topic
- Be suitable for PowerPoint presentations

Examples:
- "Students using AI-powered educational software in a modern classroom"
- "Business team analyzing mobile application analytics dashboard"
- "Smartphone displaying mobile banking application interface"

**CONTENT REQUIREMENTS:**
1. Slide 1: Title/Overview slide introducing the topic
2. Slide 2: Table of contents or outline
3. Slides 3-{$numSlides}: Well-structured content that flows logically
4. Each slide's content paragraph should be informative (50-100 words)
5. Each slide should have 3-5 meaningful bullet points
6. Content must be factual, educational, and well-researched
7. Use appropriate terminology for the presentation type
8. Make the content engaging and valuable for the audience

**QUALITY GUIDELINES:**
- Be specific, not generic
- Include concrete examples and data where appropriate
- Ensure logical flow from slide to slide
- Make each slide self-contained but connected to the overall narrative

Generate the JSON now:
PROMPT;

    return $prompt;
}

/**
 * Generate image using AI API (Placeholder)
 */
function generateSlideImage($prompt)
{
    /*
    ===================================================
    TEMPORARY PLACEHOLDER
    ===================================================

    Replace with your preferred image API.

    Examples:
    - Gemini Image
    - OpenAI Images
    - Stability AI
    - Leonardo AI
    - Pixabay
    - Unsplash

    */

    $images = [
        "https://images.unsplash.com/photo-1516321318423-f06f85e504b3",
        "https://images.unsplash.com/photo-1522202176988-66273c2fd55f",
        "https://images.unsplash.com/photo-1498050108023-c5249f4df085",
        "https://images.unsplash.com/photo-1552664730-d307ca884978",
        "https://images.unsplash.com/photo-1504384308090-c894fdcc538d"
    ];

    return $images[array_rand($images)];
}

/**
 * Calls Gemini API with proper error handling
 */
function callGeminiAPI($prompt) {
    $apiKey = GEMINI_API_KEY;
    $model = defined('GEMINI_MODEL') ? GEMINI_MODEL : 'gemini-1.5-flash';
    
    // Try with the more stable model
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . $apiKey;
    
    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature' => 0.7,
            'maxOutputTokens' => 8192,
            'topP' => 0.95,
            'topK' => 40
        ],
        'safetySettings' => [
            [
                'category' => 'HARM_CATEGORY_HARASSMENT',
                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
            ],
            [
                'category' => 'HARM_CATEGORY_HATE_SPEECH',
                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
            ]
        ]
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 90);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
    
    // Add user agent to avoid being blocked
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; ZEST-SSD/1.0)');
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    $curlInfo = curl_getinfo($ch);
    curl_close($ch);
    
    // Log detailed info for debugging
    error_log("Gemini API - HTTP Code: $httpCode");
    error_log("Gemini API - URL: " . str_replace($apiKey, 'HIDDEN', $url));
    if ($curlError) {
        error_log("Gemini API - cURL Error: $curlError");
    }
    error_log("Gemini API - Response length: " . strlen($response));
    
    if ($httpCode !== 200) {
        $errorMessage = "Gemini API Error (HTTP $httpCode): ";
        
        // Try to parse error response
        $errorData = json_decode($response, true);
        if (isset($errorData['error']['message'])) {
            $errorMessage .= $errorData['error']['message'];
        } elseif ($curlError) {
            $errorMessage .= $curlError;
        } else {
            $errorMessage .= "Unknown error occurred";
        }
        
        return ['success' => false, 'message' => $errorMessage];
    }
    
    $data = json_decode($response, true);
    
    if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
        $content = $data['candidates'][0]['content']['parts'][0]['text'];
        
        // Clean up the response - remove markdown code blocks
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*/', '', $content);
        $content = trim($content);
        
        // Validate JSON
        $jsonData = json_decode($content, true);
        
        // Validate the new slide structure
        if (
            $jsonData &&
            isset($jsonData['slides'])
        ) {
            foreach ($jsonData['slides'] as $slide) {
                if (
                    !isset($slide['title']) ||
                    !isset($slide['content']) ||
                    !isset($slide['bullet_points']) ||
                    !isset($slide['speaker_notes']) ||
                    !isset($slide['image_prompt'])
                ) {
                    return [
                        'success' => false,
                        'message' => 'Invalid slide structure'
                    ];
                }
            }
        }
        
        // Generate images for each slide
        if ($jsonData && isset($jsonData['slides'])) {
            foreach ($jsonData['slides'] as &$slide) {
                if (!empty($slide['image_prompt'])) {
                    $slide['image_url'] = generateSlideImage($slide['image_prompt']);
                }
            }
            
            return [
                'success' => true,
                'content' => json_encode($jsonData)
            ];
        } else {
            // Try to repair broken JSON
            $repaired = repairJSON($content);
            if ($repaired && isset($repaired['slides'])) {
                return ['success' => true, 'content' => json_encode($repaired)];
            }
            
            error_log("Invalid JSON response: " . substr($content, 0, 500));
            return ['success' => false, 'message' => 'AI returned invalid JSON format'];
        }
    }
    
    return ['success' => false, 'message' => 'No content received from Gemini API'];
}

/**
 * Attempt to repair broken JSON
 */
function repairJSON($brokenJSON) {
    // Try to extract just the JSON part
    if (preg_match('/\{[\s\S]*\}/', $brokenJSON, $matches)) {
        $potential = $matches[0];
        $decoded = json_decode($potential, true);
        if ($decoded) {
            return $decoded;
        }
    }
    return null;
}
?>