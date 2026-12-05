<?php
$host = "sql309.infinityfree.com";
$user = "if0_41432984";
$password = "qMN0c84AU9pc";
$database = "if0_41432984_school";

$conn = mysqli_connect($host, $user, $password, $database);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}
?>