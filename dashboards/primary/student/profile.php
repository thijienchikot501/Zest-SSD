<?php
include "../includes/config.php";

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../login.php");
    exit();
}

$name = $_SESSION['fullname'];
?>

<!DOCTYPE html>
<html>
<head>
<title>Profile | EduAI</title>

<style>
body{
    margin:0;
    font-family:Arial;
    background:#0f172a;
    color:white;
}

.container{
    padding:30px;
    text-align:center;
}

.card{
    background:rgba(255,255,255,0.05);
    padding:30px;
    border-radius:20px;
    width:300px;
    margin:auto;
}

.avatar{
    width:80px;
    height:80px;
    border-radius:50%;
    background:#2563eb;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:30px;
    margin:auto;
}

button{
    margin-top:15px;
    padding:10px 15px;
    border:none;
    border-radius:10px;
    background:#2563eb;
    color:white;
    cursor:pointer;
}
</style>
</head>

<body>

<div class="container">

<h2>👤 My Profile</h2>

<div class="card">

    <div class="avatar">
        <?php echo strtoupper(substr($name,0,1)); ?>
    </div>

    <h3><?php echo $name; ?></h3>
    <p>Role: Student</p>

    <p>📚 EduAI Learner</p>

    <button onclick="editProfile()">Edit Profile</button>

</div>

</div>

<script>
function editProfile(){
    alert("Profile editing will connect to database update system.");
}
</script>

</body>
</html>