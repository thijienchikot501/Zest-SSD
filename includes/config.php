<?php
// includes/config.php
// This file now includes the MAIN config from config folder

// Include the main configuration
require_once dirname(__DIR__) . '/config/config.php';

// The $conn variable is already available from config.php
// No need to redefine anything here

// Note: Your AI lesson planner code that uses $conn will continue to work
// because $conn is now the MySQLi connection to InfinityFree database
?>