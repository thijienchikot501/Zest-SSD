<?php
// test-files.php - Check file existence and permissions
echo "<!DOCTYPE html>
<html>
<head>
    <title>File Checker - ZEST SSD</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #f5f5f5; }
        .success { color: green; background: #d4edda; padding: 10px; margin: 5px 0; border-radius: 5px; }
        .error { color: red; background: #f8d7da; padding: 10px; margin: 5px 0; border-radius: 5px; }
        .warning { color: orange; background: #fff3cd; padding: 10px; margin: 5px 0; border-radius: 5px; }
        h2 { color: #333; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background: #4CAF50; color: white; }
    </style>
</head>
<body>
    <h1>🔍 ZEST SSD - File Existence Test</h1>
    <p><strong>Current folder:</strong> " . __DIR__ . "</p>
    <p><strong>Server:</strong> " . $_SERVER['SERVER_SOFTWARE'] . "</p>
    <p><strong>PHP Version:</strong> " . phpversion() . "</p>";

// List all files in current directory
echo "<h2>📁 Files in this folder (" . __DIR__ . "):</h2>";
$files = scandir(__DIR__);
echo "<table>";
echo "<tr><th>Filename</th><th>Size</th><th>Permissions</th><th>Readable?</th><th>Writable?</th><th>Executable?</th></tr>";
foreach ($files as $file) {
    if ($file != "." && $file != "..") {
        $filepath = __DIR__ . "/" . $file;
        $perms = fileperms($filepath);
        $perms_string = substr(sprintf('%o', $perms), -4);
        $is_readable = is_readable($filepath) ? "✅ Yes" : "❌ No";
        $is_writable = is_writable($filepath) ? "✅ Yes" : "❌ No";
        $is_executable = is_executable($filepath) ? "✅ Yes" : "❌ No";
        $size = file_exists($filepath) ? round(filesize($filepath) / 1024, 2) . " KB" : "N/A";
        
        $color = "";
        if (strpos($file, 'ai-chat') !== false || strpos($file, 'helper') !== false || strpos($file, 'sofia') !== false) {
            $color = "style='background: #e8f5e9;'";
        }
        
        echo "<tr $color>";
        echo "<td><strong>$file</strong></td>";
        echo "<td>$size</td>";
        echo "<td>$perms_string</td>";
        echo "<td>$is_readable</td>";
        echo "<td>$is_writable</td>";
        echo "<td>$is_executable</td>";
        echo "</tr>";
    }
}
echo "</table>";

// Check specific AI chat files
echo "<h2>🤖 AI Chat File Status:</h2>";

$ai_files = ['ai-chat.php', 'ai-chat.html', 'helper.php', 'sofia.php', 'chat.php', 'ai-assistant.php', 'index-ai.php'];

foreach ($ai_files as $ai_file) {
    $fullpath = __DIR__ . "/" . $ai_file;
    echo "<div class='" . (file_exists($fullpath) ? "success" : "error") . "'>";
    echo "<strong>$ai_file</strong>: ";
    if (file_exists($fullpath)) {
        echo "✅ EXISTS - ";
        echo "Size: " . round(filesize($fullpath) / 1024, 2) . " KB, ";
        echo "Perms: " . substr(sprintf('%o', fileperms($fullpath)), -4) . ", ";
        echo "Readable: " . (is_readable($fullpath) ? "Yes" : "NO!");
    } else {
        echo "❌ DOES NOT EXIST";
    }
    echo "</div>";
}

// Test if we can create a file
echo "<h2>✍️ Write Test:</h2>";
$test_file = __DIR__ . "/test_write.txt";
if (file_put_contents($test_file, "Test write at " . date('Y-m-d H:i:s'))) {
    echo "<div class='success'>✅ Successfully created test file: test_write.txt</div>";
    unlink($test_file);
    echo "<div class='success'>✅ Successfully deleted test file</div>";
} else {
    echo "<div class='error'>❌ Cannot write to this folder! Check permissions.</div>";
}

// Test URL access
echo "<h2>🌐 URL Access Test:</h2>";
echo "<p>Try accessing these URLs directly:</p>";
$urls = [
    'dashboard.php' => 'dashboard.php',
    'ai-chat.html' => 'ai-chat.html',
    'ai-chat.php' => 'ai-chat.php',
    'helper.php' => 'helper.php'
];

foreach ($urls as $name => $file) {
    $full_url = "https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'] . "/../" . $file;
    $full_url = str_replace('/test-files.php', '/' . $file, $full_url);
    echo "<div class='warning'>🔗 <a href='$full_url' target='_blank'>Try accessing: $file</a></div>";
}

// Recommendations
echo "<h2>📋 Recommendations:</h2>";
echo "<ul>";
if (!file_exists(__DIR__ . "/ai-chat.php") && !file_exists(__DIR__ . "/ai-chat.html")) {
    echo "<li class='error'>❌ No AI chat file found! Create one using the code I provided.</li>";
} else {
    echo "<li class='success'>✅ AI chat file exists!</li>";
}

// Check if we can access via include
echo "<h2>🧪 Include Test:</h2>";
if (file_exists(__DIR__ . "/ai-chat.html")) {
    echo "<div class='success'>✅ ai-chat.html exists - try accessing it directly</div>";
}
if (file_exists(__DIR__ . "/ai-chat.php")) {
    echo "<div class='success'>✅ ai-chat.php exists - but may be blocked by server settings</div>";
}

echo "</ul>";

// Server info
echo "<h2>🖥️ Server Information:</h2>";
echo "<pre>";
echo "Document Root: " . $_SERVER['DOCUMENT_ROOT'] . "\n";
echo "Script Filename: " . $_SERVER['SCRIPT_FILENAME'] . "\n";
echo "Request URI: " . $_SERVER['REQUEST_URI'] . "\n";
echo "</pre>";

echo "</body></html>";
?>