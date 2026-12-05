<?php

/**
 * DeepSeek API Caller Function
 * Replace OpenAI with DeepSeek API
 */

function callDeepSeek($messages){
    // ============================================
    // CONFIGURATION - METHOD 1: Direct Key (Not Recommended for Production)
    // ============================================
    // $apiKey = "sk-your-actual-deepseek-api-key-here";
    
    // ============================================
    // CONFIGURATION - METHOD 2: From config.php (Recommended)
    // ============================================
    // Uncomment the line below if you have config.php
    // require_once __DIR__ . "/../includes/config.php";
    
    // Check if API key is defined in config
    if(defined('DEEPSEEK_API_KEY') && !empty(DEEPSEEK_API_KEY)){
        $apiKey = DEEPSEEK_API_KEY;
    } else {
        // Fallback - REPLACE THIS with your actual key for testing
        $apiKey = "sk-your-actual-deepseek-api-key-here";
        
        // For production, use this instead:
        // return "Error: DeepSeek API key not configured in config.php";
    }
    
    // ============================================
    // API REQUEST DATA
    // ============================================
    $data = [
        "model" => "deepseek-chat",  // DeepSeek's main chat model
        "messages" => $messages,
        "temperature" => 0.7,         // Controls randomness (0-1)
        "max_tokens" => 4000,         // Maximum response length
        "top_p" => 0.95,
        "frequency_penalty" => 0,
        "presence_penalty" => 0
    ];

    // ============================================
    // INITIALIZE CURL
    // ============================================
    $ch = curl_init();

    // Set DeepSeek API endpoint
    curl_setopt($ch, CURLOPT_URL, "https://api.deepseek.com/chat/completions");
    
    // Set CURL options
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    
    // Set HTTP headers
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "Authorization: Bearer " . $apiKey
    ]);
    
    // Set POST fields
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    
    // SSL settings (for testing on localhost/infinityfree)
    // curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    // curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    // ============================================
    // EXECUTE REQUEST
    // ============================================
    $response = curl_exec($ch);
    
    // Check for CURL errors
    if(curl_error($ch)){
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return json_encode([
            'success' => false,
            'error' => 'cURL Error',
            'message' => $error,
            'http_code' => $httpCode
        ]);
    }
    
    // Get HTTP response code
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // ============================================
    // HANDLE RESPONSE
    // ============================================
    $result = json_decode($response, true);
    
    // Check for API errors
    if($httpCode !== 200){
        $errorMsg = isset($result['error']['message']) 
            ? $result['error']['message'] 
            : 'Unknown API error';
        
        return json_encode([
            'success' => false,
            'error' => 'API Error',
            'message' => $errorMsg,
            'http_code' => $httpCode,
            'raw_response' => $response
        ]);
    }
    
    // Extract the generated content
    $content = $result['choices'][0]['message']['content'] ?? null;
    
    if(empty($content)){
        return json_encode([
            'success' => false,
            'error' => 'No Content',
            'message' => 'API returned empty response'
        ]);
    }
    
    // Return successful response
    return json_encode([
        'success' => true,
        'content' => $content,
        'usage' => $result['usage'] ?? null  // Token usage info
    ]);
}

// ============================================
// EXAMPLE USAGE
// ============================================

// Example 1: Simple chat
function example1(){
    $messages = [
        ["role" => "system", "content" => "You are a helpful teaching assistant."],
        ["role" => "user", "content" => "Explain what is photosynthesis in simple terms."]
    ];
    
    $response = callDeepSeek($messages);
    $decoded = json_decode($response, true);
    
    if($decoded['success']){
        echo "Response: " . $decoded['content'] . "\n";
    } else {
        echo "Error: " . $decoded['message'] . "\n";
    }
}

// Example 2: Lesson plan generation
function example2(){
    $messages = [
        ["role" => "system", "content" => "You are an expert curriculum designer."],
        ["role" => "user", "content" => "Create a 45-minute lesson plan for Grade 7 students on the topic of fractions."]
    ];
    
    $response = callDeepSeek($messages);
    return json_decode($response, true);
}

// Example 3: Exam questions
function example3(){
    $messages = [
        ["role" => "system", "content" => "You are an experienced exam setter."],
        ["role" => "user", "content" => "Generate 5 multiple choice questions about the water cycle for Grade 6 students."]
    ];
    
    $response = callDeepSeek($messages);
    return json_decode($response, true);
}

// ============================================
// IF YOU NEED TO KEEP THE SAME FUNCTION NAME
// ============================================

// Rename this function if you want to keep 'callOpenAI' name
function callOpenAI($messages){
    // Just redirect to DeepSeek
    return callDeepSeek($messages);
}

?>