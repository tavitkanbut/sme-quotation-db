<?php
require_once 'includes/config.php';

$data = json_decode(file_get_contents('php://input'), true);
$conn = getConnection();

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

if (isset($data['action'])) {
    if ($data['action'] === 'reset') {
        // Delete all existing rules
        $conn->query("DELETE FROM aging_settings");
        
        // Insert default rules
        $defaults = [
            [0, 6, '#ffffff', 'White (Normal)'],
            [7, 13, '#fff3cd', 'Light Yellow (7+ Days)'],
            [14, 20, '#ffe6b3', 'Light Orange (14+ Days)'],
            [21, 29, '#ffd966', 'Orange (21+ Days)'],
            [30, 44, '#ffc107', 'Dark Orange (30+ Days)'],
            [45, 59, '#ff9800', 'Orange-Red (45+ Days)'],
            [60, 999, '#f44336', 'Red (60+ Days)']
        ];
        
        $stmt = $conn->prepare("INSERT INTO aging_settings (days_from, days_to, color_code, color_name) VALUES (?, ?, ?, ?)");
        foreach ($defaults as $default) {
            $stmt->bind_param("iiss", $default[0], $default[1], $default[2], $default[3]);
            $stmt->execute();
        }
        echo json_encode(['success' => true]);
        exit;
    }
    
    if ($data['action'] === 'add') {
        $days_from = $data['days_from'];
        $color_code = $data['color_code'];
        $stmt = $conn->prepare("INSERT INTO aging_settings (days_from, days_to, color_code, color_name) VALUES (?, 999, ?, ?)");
        $color_name = $days_from . '+ Days';
        $stmt->bind_param("iss", $days_from, $color_code, $color_name);
        $stmt->execute();
        echo json_encode(['success' => true]);
        exit;
    }
}

// Update existing rule
if (isset($data['id'])) {
    $id = $data['id'];
    $days_from = $data['days_from'];
    $days_to = $data['days_to'];
    $color_code = $data['color_code'];
    
    $stmt = $conn->prepare("UPDATE aging_settings SET days_from = ?, days_to = ?, color_code = ? WHERE id = ?");
    $stmt->bind_param("iisi", $days_from, $days_to, $color_code, $id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $stmt->error]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'No action specified']);
$conn->close();
?>