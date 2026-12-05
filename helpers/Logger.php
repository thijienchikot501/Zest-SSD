<?php
class Logger {
    
    private static $logFile = __DIR__ . '/../logs/app.log';
    
    public static function log($message, $level = 'INFO', $context = []) {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] $message";
        
        if (!empty($context)) {
            $logMessage .= " " . json_encode($context);
        }
        
        $logMessage .= PHP_EOL;
        
        // Ensure log directory exists
        $logDir = dirname(self::$logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }
        
        // Write to file
        file_put_contents(self::$logFile, $logMessage, FILE_APPEND);
        
        // Also output to console in development
        if (defined('DEV_MODE') && DEV_MODE) {
            error_log($logMessage);
        }
    }
    
    public static function info($message, $context = []) {
        self::log($message, 'INFO', $context);
    }
    
    public static function warning($message, $context = []) {
        self::log($message, 'WARNING', $context);
    }
    
    public static function error($message, $context = []) {
        self::log($message, 'ERROR', $context);
    }
    
    public static function debug($message, $context = []) {
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            self::log($message, 'DEBUG', $context);
        }
    }
    
    public static function getUserLog($userId, $action, $details = []) {
        $context = array_merge(['user_id' => $userId, 'action' => $action], $details);
        self::info("User action: $action", $context);
    }
    
    public static function getSystemLog($component, $action, $details = []) {
        $context = array_merge(['component' => $component, 'action' => $action], $details);
        self::info("System $component: $action", $context);
    }
    
    public static function getErrorLog($error, $details = []) {
        self::error($error, $details);
    }
    
    public static function getAccessLog($ip, $endpoint, $method, $statusCode) {
        $context = [
            'ip' => $ip,
            'endpoint' => $endpoint,
            'method' => $method,
            'status' => $statusCode
        ];
        self::info("HTTP $method $endpoint - $statusCode", $context);
    }
}
?>