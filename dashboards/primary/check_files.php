<?php
// Save as: /htdocs/dashboards/primary/check_files.php
echo "<h2>Files in /dashboards/primary/</h2><ul>";
$files = scandir(__DIR__);
foreach($files as $file) {
    if($file != '.' && $file != '..') {
        echo "<li>" . $file . "</li>";
    }
}
echo "</ul>";
?>