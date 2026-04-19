<?php
require_once 'includes/config.php';

$conn = getConnection();
$path = $_POST['po_upload_path'] ?? 'uploads/po_files/';

// Save to database
$stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, setting_type) VALUES ('po_upload_path', ?, 'text') 
                        ON DUPLICATE KEY UPDATE setting_value = ?");
$stmt->bind_param("ss", $path, $path);
$stmt->execute();

header('Location: settings.php?po_saved=1');
exit;
?>