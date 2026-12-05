<?php
include "../includes/config.php";
?>

<!DOCTYPE html>
<html>
<head>
<title>Grading System</title>
<style>
body{
    background:#0f172a;
    color:white;
    font-family:Arial;
    padding:30px;
}

.table{
    width:100%;
    border-collapse:collapse;
    margin-top:30px;
}

.table th,
.table td{
    border:1px solid rgba(255,255,255,0.1);
    padding:15px;
}

.table th{
    background:#2563eb;
}

input{
    padding:10px;
    border:none;
    border-radius:8px;
    width:80px;
}
</style>
</head>
<body>

<h1>📊 Student Grading</h1>

<table class="table">

<tr>
    <th>Student</th>
    <th>Subject</th>
    <th>Marks</th>
    <th>Grade</th>
</tr>

<tr>
    <td>John Doe</td>
    <td>Mathematics</td>
    <td><input type="number"></td>
    <td>A</td>
</html>