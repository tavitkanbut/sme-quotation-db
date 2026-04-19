<?php
$file = isset($_GET['file']) ? $_GET['file'] : '';

// Security: only allow files from allowed directories
$allowed_paths = [
    'uploads/po_files/',
    'D:/scnn_po_files/',
    // Add other allowed paths as configured
];

$safe = false;
foreach ($allowed_paths as $allowed) {
    if (strpos($file, $allowed) === 0) {
        $safe = true;
        break;
    }
}

if ($safe && file_exists($file)) {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    readfile($file);
} else {
    echo 'File not found or access denied';
}
?>