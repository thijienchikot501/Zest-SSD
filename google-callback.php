<?php

session_start();

require_once 'google-config.php';
require_once 'includes/config.php';

if(isset($_GET['code'])){

    $token =
    $client->fetchAccessTokenWithAuthCode(
        $_GET['code']
    );

    $client->setAccessToken($token);

    $googleService =
    new Google_Service_Oauth2($client);

    $googleUser =
    $googleService->userinfo->get();

    $googleId = $googleUser->id;
    $email = $googleUser->email;
    $name = $googleUser->name;
    $picture = $googleUser->picture;

    $stmt = $conn->prepare(
    "SELECT * FROM users WHERE email=?"
    );

    $stmt->bind_param("s",$email);
    $stmt->execute();

    $result = $stmt->get_result();

    if($result->num_rows == 0){

        $role = "student";

        $insert = $conn->prepare(
        "INSERT INTO users
        (full_name,email,google_id,profile_picture,role)
        VALUES(?,?,?,?,?)"
        );

        $insert->bind_param(
        "sssss",
        $name,
        $email,
        $googleId,
        $picture,
        $role
        );

        $insert->execute();

        $userId = $insert->insert_id;

    }else{

        $user = $result->fetch_assoc();

        $userId = $user['id'];
    }

    $_SESSION['user_id'] = $userId;
    $_SESSION['email'] = $email;

    header(
    "Location: student/dashboard.php"
    );

    exit();
}