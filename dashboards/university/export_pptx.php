<?php

session_start();

if (!isset($_SESSION['user_id'])) {
    die("Access denied");
}

$content = $_POST['content'] ?? '';
$title   = $_POST['title'] ?? 'Presentation';

$presentation = json_decode($content, true);

if (!$presentation) {
    die("Invalid presentation data received.");
}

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
    background:#f5f7fb;
}

.presentation-title{
    text-align:center;
    color:#2563eb;
    margin-bottom:50px;
}

.presentation-subtitle{
    text-align:center;
    color:#666;
    margin-bottom:60px;
}

.slide{
    page-break-after:always;
    background:#fff;
    padding:30px;
    margin-bottom:40px;
    border-radius:12px;
    box-shadow:0 2px 8px rgba(0,0,0,.08);
}

.slide:last-child{
    page-break-after:auto;
}

.slide-number{
    color:#888;
    font-size:14px;
    margin-bottom:10px;
}

.slide-title{
    color:#2563eb;
    font-size:30px;
    font-weight:bold;
    margin-bottom:20px;
}

.slide-content{
    font-size:18px;
    line-height:1.8;
    margin-bottom:20px;
}

.slide-bullets{
    margin-top:20px;
}

.slide-bullets li{
    margin-bottom:10px;
    font-size:17px;
}

.speaker-notes{
    margin-top:25px;
    background:#eef5ff;
    border-left:5px solid #2563eb;
    padding:15px;
    border-radius:6px;
}

.speaker-title{
    font-weight:bold;
    margin-bottom:8px;
}

.image-prompt{
    margin-top:20px;
    padding:12px;
    background:#f8fafc;
    border:1px dashed #ccc;
    border-radius:6px;
}

.print-btn{
    position:fixed;
    top:20px;
    right:20px;
    padding:12px 20px;
    background:#2563eb;
    color:white;
    border:none;
    border-radius:6px;
    cursor:pointer;
}

@media print{
    .print-btn{
        display:none;
    }
}

</style>
</head>

<body>

<button class="print-btn" onclick="window.print()">
Print / Save PDF
</button>

<h1 class="presentation-title">
<?php echo htmlspecialchars($presentation['presentation_title'] ?? $title); ?>
</h1>

<?php if(!empty($presentation['presentation_subtitle'])): ?>
<div class="presentation-subtitle">
    <?php echo htmlspecialchars($presentation['presentation_subtitle']); ?>
</div>
<?php endif; ?>

<?php foreach($presentation['slides'] as $slide): ?>

<div class="slide">

    <div class="slide-number">
        Slide <?php echo $slide['slide_number']; ?>
    </div>

    <div class="slide-title">
        <?php echo htmlspecialchars($slide['title']); ?>
    </div>

    <?php if(!empty($slide['content'])): ?>
    <div class="slide-content">
        <?php echo nl2br(htmlspecialchars($slide['content'])); ?>
    </div>
    <?php endif; ?>

    <?php if(!empty($slide['bullet_points'])): ?>
    <ul class="slide-bullets">

        <?php foreach($slide['bullet_points'] as $point): ?>

            <li>
                <?php echo htmlspecialchars($point); ?>
            </li>

        <?php endforeach; ?>

    </ul>
    <?php endif; ?>

    <?php if(!empty($slide['image_url'])): ?>

        <div style="margin-top:20px;">

            <img
                src="<?php echo htmlspecialchars($slide['image_url']); ?>"
                style="
                    max-width:100%;
                    border-radius:10px;
                    box-shadow:0 2px 8px rgba(0,0,0,.15);
                "
            >

        </div>

    <?php elseif(!empty($slide['image_prompt'])): ?>

        <div class="image-prompt">

            <strong>Suggested Image:</strong><br>

            <?php echo htmlspecialchars($slide['image_prompt']); ?>

        </div>

    <?php endif; ?>

    <?php if(!empty($slide['speaker_notes'])): ?>

    <div class="speaker-notes">

        <div class="speaker-title">
            Speaker Notes
        </div>

        <?php echo nl2br(htmlspecialchars($slide['speaker_notes'])); ?>

    </div>

    <?php endif; ?>

</div>

<?php endforeach; ?>

</body>
</html>