<?php
require_once 'includes/config.php';

$conn = getConnection();

// Save all settings
foreach ($_POST as $key => $value) {
    if (strpos($key, 'quotation') === 0 || $key === 'sequence_digits') {
        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, setting_type) VALUES (?, ?, 'text') 
                                ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->bind_param("sss", $key, $value, $value);
        $stmt->execute();
    }
}

header('Location: settings.php?format_saved=1');
exit;
?>