<?php

session_start();

if (!isset($_SESSION['user_id'])) {
    die("Access denied");
}

$content = $_POST['content'] ?? '';
$title   = $_POST['title'] ?? 'Presentation';

?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">

<title><?php echo htmlspecialchars($title); ?></title>

<style>

body{
    font-family:Arial,sans-serif;
    margin:40px;
    line-height:1.7;
}

.slide{
    page-break-after:always;
    padding:20px;
}

.slide:last-child{
    page-break-after:auto;
}

.slide-title{
    color:#2563eb;
    font-size:28px;
    font-weight:bold;
    margin-bottom:20px;
}

.slide-content{
    font-size:18px;
}

</style>
</head>

<body onload="window.print()">

<?php

$slides =
preg_split(
'/Slide\s+\d+:/i',
$content
);

foreach($slides as $slide){

    $slide = trim($slide);

    if(empty($slide)){
        continue;
    }

    $lines =
    explode(
        "\n",
        $slide
    );

    $titleLine =
    array_shift(
        $lines
    );

    echo '<div class="slide">';

    echo '<div class="slide-title">'
        . htmlspecialchars($titleLine)
        . '</div>';

    echo '<div class="slide-content">';

    echo nl2br(
        htmlspecialchars(
            implode(
                "\n",
                $lines
            )
        )
    );

    echo '</div>';

    echo '</div>';
}

?>

</body>
</html>