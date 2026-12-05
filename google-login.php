<?php

require_once 'google-config.php';

header(
'Location: ' . filter_var(
    $client->createAuthUrl(),
    FILTER_SANITIZE_URL
)
);
exit();