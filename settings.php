<?php
require_once 'includes/config.php';

$conn = getConnection();
$message = '';
$error = '';

// Handle logo upload
if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] == 0) {
    $upload_dir = 'uploads/';
    
    // Create uploads folder if not exists
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_ext = pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION);
    $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    if (in_array(strtolower($file_ext), $allowed_ext)) {
        $filename = 'company_logo_' . time() . '.' . $file_ext;
        $filepath = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $filepath)) {
            // Save logo path to database - UPDATE or INSERT
            $check = $conn->query("SELECT id FROM settings WHERE setting_key = 'company_logo'");
            if ($check->num_rows > 0) {
                $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'company_logo'");
                $stmt->bind_param("s", $filepath);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, setting_type, description) VALUES ('company_logo', ?, 'image', 'Company logo path')");
                $stmt->bind_param("s", $filepath);
                $stmt->execute();
            }
            $message = "Logo uploaded successfully!";
            // Refresh the page to show new logo
            header("Location: settings.php?upload=success");
            exit;
        } else {
            $error = "Failed to upload logo. Check folder permissions.";
        }
    } else {
        $error = "Invalid file type. Please upload JPG, PNG, GIF, or WEBP";
    }
}

// Handle signature upload
if (isset($_FILES['signature_image']) && $_FILES['signature_image']['error'] == 0) {
    $upload_dir = 'uploads/';
    
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_ext = pathinfo($_FILES['signature_image']['name'], PATHINFO_EXTENSION);
    $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    if (in_array(strtolower($file_ext), $allowed_ext)) {
        $filename = 'signature_' . time() . '.' . $file_ext;
        $filepath = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['signature_image']['tmp_name'], $filepath)) {
            $check = $conn->query("SELECT id FROM settings WHERE setting_key = 'signature_image'");
            if ($check->num_rows > 0) {
                $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'signature_image'");
                $stmt->bind_param("s", $filepath);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, setting_type, description) VALUES ('signature_image', ?, 'image', 'Authorized signature image')");
                $stmt->bind_param("s", $filepath);
                $stmt->execute();
            }
            $message = "Signature uploaded successfully!";
            header("Location: settings.php?upload=success");
            exit;
        } else {
            $error = "Failed to upload signature";
        }
    } else {
        $error = "Invalid file type. Please upload JPG, PNG, GIF, or WEBP";
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_settings'])) {
        foreach ($_POST as $key => $value) {
            if (strpos($key, 'setting_') === 0) {
                $setting_key = substr($key, 8);
                $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                                        ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->bind_param("sss", $setting_key, $value, $value);
                $stmt->execute();
            }
        }
        $message = "Settings saved successfully!";
    }
    
    // Handle salesperson add/edit/delete
    if (isset($_POST['add_salesperson'])) {
        $name = $_POST['salesperson_name'];
        $email = $_POST['salesperson_email'];
        $phone = $_POST['salesperson_phone'];
        $stmt = $conn->prepare("INSERT INTO salespersons (name, email, phone) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $email, $phone);
        if ($stmt->execute()) {
            $message = "Salesperson added successfully!";
        } else {
            $error = "Error adding salesperson";
        }
    }
    
    if (isset($_POST['delete_salesperson'])) {
        $id = $_POST['salesperson_id'];
        $stmt = $conn->prepare("DELETE FROM salespersons WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $message = "Salesperson deleted successfully!";
        }
    }
    
    if (isset($_POST['toggle_salesperson'])) {
        $id = $_POST['salesperson_id'];
        $is_active = $_POST['is_active'] == 1 ? 0 : 1;
        $stmt = $conn->prepare("UPDATE salespersons SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $is_active, $id);
        $stmt->execute();
    }
}

// Get all settings
$settings = [];
$result = $conn->query("SELECT * FROM settings");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get salespersons
$salespersons = [];
$result = $conn->query("SELECT * FROM salespersons ORDER BY is_active DESC, name");
while ($row = $result->fetch_assoc()) {
    $salespersons[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - SCNN Business Workflow</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .settings-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 25px;
            padding: 20px;
        }
        .settings-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .settings-card h3 {
            color: #667eea;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #555;
        }
        .form-group input, .form-group textarea, .form-group select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        .form-group textarea {
            resize: vertical;
            min-height: 60px;
        }
        .btn-save {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 10px;
        }
        .btn-add {
            background: #4caf50;
            color: white;
            border: none;
            padding: 5px 15px;
            border-radius: 5px;
            cursor: pointer;
        }
        .btn-delete {
            background: #f44336;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
        }
        .salesperson-table {
            width: 100%;
            border-collapse: collapse;
        }
        .salesperson-table th, .salesperson-table td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .badge-active {
            background: #4caf50;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
        }
        .badge-inactive {
            background: #999;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
        }
        .message {
            background: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 20px;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div class="logo">
                <i class="fas fa-cog"></i>
                <h1>System Settings</h1>
            </div>
        </header>

        <nav class="main-nav">
            <a href="index.html" class="active"><i class="fas fa-home"></i> Dashboard</a>
            <a href="inquiries.html"><i class="fas fa-envelope"></i> Inquiries</a>
            <a href="quotation-generate.html"><i class="fas fa-file-invoice"></i> Quotation</a>
            <a href="quotations-list.html"><i class="fas fa-list"></i> Quotations</a>
            <a href="po-received.html"><i class="fas fa-file-upload"></i> PO Received</a>
            <a href="invoice-create.html"><i class="fas fa-receipt"></i> Invoice</a>
            <a href="customers.html"><i class="fas fa-users"></i> Customers</a>
            <a href="suppliers.html"><i class="fas fa-truck"></i> Suppliers</a>
            <a href="template-editor.php"><i class="fas fa-palette"></i> Invoice Design</a>
            <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
        </nav>

        <?php if ($message): ?>
        <div class="message"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Quotation Number Format Card -->
        <div class="settings-card">
            <h3><i class="fas fa-hashtag"></i> Quotation Number Format</h3>
            <p>Define how quotation numbers are generated. Use these placeholders:</p>
            
            <table style="width: 100%; margin-bottom: 15px;">
                <tr><td><code>{P}</code></td><td>Prefix</td><td>e.g., Q</td></tr>
                <tr><td><code>{S}</code></td><td>Sales Person Initial</td><td>e.g., S (Mr Sale)</td></tr>
                <tr><td><code>{YY}</code></td><td>Year (2 digits)</td><td>e.g., 26</td></tr>
                <tr><td><code>{YYYY}</code></td><td>Year (4 digits)</td><td>e.g., 2026</td></tr>
                <tr><td><code>{MM}</code></td><td>Month (2 digits)</td><td>e.g., 03</td></tr>
                <tr><td><code>{DD}</code></td><td>Day (2 digits)</td><td>e.g., 28</td></tr>
                <tr><td><code>{SEQ}</code></td><td>Sequence Number</td><td>e.g., 001, 002</td></tr>
                <tr><td><code>{C}</code></td><td>Customer Initial</td><td>e.g., A (ABC Corp)</td></tr>
            </table>
            
            <form method="POST" action="save-quotation-format.php">
                <div class="form-group">
                    <label>Format Pattern</label>
                    <input type="text" name="quotation_format" value="<?php echo htmlspecialchars($settings['quotation_format'] ?? 'Q{S}{YY}{MM}{SEQ}{C}'); ?>" 
                        placeholder="e.g., Q{S}{YY}{MM}{SEQ}{C}" style="font-family: monospace;">
                    <small>Use the placeholders above to create your custom format</small>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Sequence Digits</label>
                        <select name="sequence_digits">
                            <option value="2" <?php echo ($settings['sequence_digits'] ?? '4') == '2' ? 'selected' : ''; ?>>2 digits (01, 02)</option>
                            <option value="3" <?php echo ($settings['sequence_digits'] ?? '4') == '3' ? 'selected' : ''; ?>>3 digits (001, 002)</option>
                            <option value="4" <?php echo ($settings['sequence_digits'] ?? '4') == '4' ? 'selected' : ''; ?>>4 digits (0001, 0002)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Preview</label>
                        <input type="text" id="quotation_preview" readonly style="background: #f5f5f5; font-family: monospace;">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Example Output</label>
                    <div id="example_output" style="background: #e8f5e9; padding: 10px; border-radius: 5px; font-family: monospace; font-size: 16px; font-weight: bold;">
                        <?php
                        // Generate preview example
                        $format = $settings['quotation_format'] ?? 'Q{S}{YY}{MM}{SEQ}{C}';
                        $example = str_replace(
                            ['{P}', '{S}', '{YY}', '{YYYY}', '{MM}', '{DD}', '{SEQ}', '{C}'],
                            ['Q', 'S', '26', '2026', '03', '28', '001', 'A'],
                            $format
                        );
                        echo htmlspecialchars($example);
                        ?>
                    </div>
                </div>
                
                <button type="submit" class="btn-save">
                    <i class="fas fa-save"></i> Save Format
                </button>
                <button type="button" class="btn-save" style="background: #6c757d;" onclick="previewFormat()">
                    <i class="fas fa-eye"></i> Preview
                </button>
            </form>
        </div>

        <script>
        function previewFormat() {
            const format = document.querySelector('input[name="quotation_format"]').value;
            const seqDigits = document.querySelector('select[name="sequence_digits"]').value;
            const sequence = '1'.padStart(parseInt(seqDigits), '0');
            
            let preview = format
                .replace('{P}', 'Q')
                .replace('{S}', 'S')
                .replace('{YY}', '26')
                .replace('{YYYY}', '2026')
                .replace('{MM}', '03')
                .replace('{DD}', '28')
                .replace('{SEQ}', sequence)
                .replace('{C}', 'A');
            
            document.getElementById('example_output').innerHTML = preview;
            document.getElementById('quotation_preview').value = preview;
        }
        </script>
        <div class="settings-container">
            <!-- Company Information Card -->
            <div class="settings-card">
                <h3><i class="fas fa-building"></i> Company Information</h3>
                <form method="POST">
                    <div class="form-group">
                        <label>Company Name</label>
                        <input type="text" name="setting_company_name" value="<?php echo htmlspecialchars($settings['company_name'] ?? 'SCCo.,ltd'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Company Address</label>
                        <textarea name="setting_company_address"><?php echo htmlspecialchars($settings['company_address'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Phone Numbers</label>
                        <input type="text" name="setting_company_phone" value="<?php echo htmlspecialchars($settings['company_phone'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Tax ID</label>
                        <input type="text" name="setting_company_tax_id" value="<?php echo htmlspecialchars($settings['company_tax_id'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Company Email</label>
                        <input type="email" name="setting_company_email" value="<?php echo htmlspecialchars($settings['company_email'] ?? ''); ?>">
                    </div>
                    <button type="submit" name="save_settings" class="btn-save">Save Company Info</button>
                </form>
            </div>

            <!-- Quotation Defaults Card -->
            <div class="settings-card">
                <h3><i class="fas fa-file-invoice"></i> Quotation Defaults</h3>
                <form method="POST">
                    <div class="form-group">
                        <label>Default Currency</label>
                        <select name="setting_default_currency">
                            <option value="THB" <?php echo ($settings['default_currency'] ?? 'THB') == 'THB' ? 'selected' : ''; ?>>THB - Thai Baht</option>
                            <option value="USD" <?php echo ($settings['default_currency'] ?? '') == 'USD' ? 'selected' : ''; ?>>USD - US Dollar</option>
                            <option value="EUR" <?php echo ($settings['default_currency'] ?? '') == 'EUR' ? 'selected' : ''; ?>>EUR - Euro</option>
                            <option value="CNY" <?php echo ($settings['default_currency'] ?? '') == 'CNY' ? 'selected' : ''; ?>>CNY - Chinese Yuan</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Valid Days (Default)</label>
                        <input type="number" name="setting_default_valid_days" value="<?php echo htmlspecialchars($settings['default_valid_days'] ?? '30'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Default Lead Time</label>
                        <input type="text" name="setting_default_lead_time" value="<?php echo htmlspecialchars($settings['default_lead_time'] ?? '10 weeks after receipt of purchase order'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Default Payment Terms</label>
                        <textarea name="setting_default_payment_terms"><?php echo htmlspecialchars($settings['default_payment_terms'] ?? '50% down payment and 50% before delivery'); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Default Credit Term</label>
                        <input type="text" name="setting_default_credit_term" value="<?php echo htmlspecialchars($settings['default_credit_term'] ?? '60 days'); ?>">
                    </div>
                    <button type="submit" name="save_settings" class="btn-save">Save Defaults</button>
                </form>
            </div>

            <!-- Salespersons Management Card -->
            <div class="settings-card">
                <h3><i class="fas fa-user-tie"></i> Salespersons</h3>
                <table class="salesperson-table">
                    <thead>
                        <tr><th>Name</th><th>Email</th><th>Status</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salespersons as $sp): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($sp['name']); ?></td>
                            <td><?php echo htmlspecialchars($sp['email']); ?></td>
                            <td><span class="badge-<?php echo $sp['is_active'] ? 'active' : 'inactive'; ?>"><?php echo $sp['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="salesperson_id" value="<?php echo $sp['id']; ?>">
                                    <input type="hidden" name="is_active" value="<?php echo $sp['is_active']; ?>">
                                    <button type="submit" name="toggle_salesperson" class="btn-delete" style="background:#ff9800;"><?php echo $sp['is_active'] ? 'Deactivate' : 'Activate'; ?></button>
                                    <button type="submit" name="delete_salesperson" class="btn-delete" onclick="return confirm('Delete this salesperson?')">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <form method="POST" style="margin-top: 15px;">
                    <div class="form-group">
                        <input type="text" name="salesperson_name" placeholder="Salesperson Name" required style="width: 100%; margin-bottom: 5px;">
                        <input type="email" name="salesperson_email" placeholder="Email" style="width: 100%; margin-bottom: 5px;">
                        <input type="text" name="salesperson_phone" placeholder="Phone" style="width: 100%; margin-bottom: 5px;">
                    </div>
                    <button type="submit" name="add_salesperson" class="btn-add">+ Add Salesperson</button>
                </form>
            </div>

            <!-- Signature Settings Card -->
            <div class="settings-card">
                <h3><i class="fas fa-signature"></i> Signature Settings</h3>
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label>Authorized Signatory Name</label>
                        <input type="text" name="setting_signature_authorized_name" value="<?php echo htmlspecialchars($settings['signature_authorized_name'] ?? 'Managing Director'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Authorized Signatory Title</label>
                        <input type="text" name="setting_signature_authorized_title" value="<?php echo htmlspecialchars($settings['signature_authorized_title'] ?? 'Authorized Director'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Email Signature</label>
                        <textarea name="setting_email_signature" rows="3"><?php echo htmlspecialchars($settings['email_signature'] ?? 'Thank you for your business!'); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Company Logo</label>
                        <?php if (!empty($settings['company_logo']) && file_exists($settings['company_logo'])): ?>
                            <div style="margin-bottom: 10px;">
                                <img src="<?php echo htmlspecialchars($settings['company_logo']); ?>" style="max-height: 60px;">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="company_logo" accept="image/*">
                        <small>Upload logo (PNG, JPG) - will appear on quotations</small>
                    </div>
                    
                    <!-- ADD SIGNATURE IMAGE UPLOAD HERE -->
                    <div class="form-group">
                        <label>Authorized Signature Image</label>
                        <?php if (!empty($settings['signature_image']) && file_exists($settings['signature_image'])): ?>
                            <div style="margin-bottom: 10px;">
                                <img src="<?php echo htmlspecialchars($settings['signature_image']); ?>" style="max-height: 80px; border: 1px solid #ddd; padding: 5px;">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="signature_image" accept="image/*">
                        <small>Upload signature image (PNG, JPG) - will appear on quotations</small>
                    </div>
                    
                    <button type="submit" name="save_settings" class="btn-save">Save Signature Settings</button>
                </form>
            </div>

                        <!-- Aging Color Settings Card -->
            <div class="settings-card">
                <h3><i class="fas fa-palette"></i> Aging Color Configuration</h3>
                <p>Configure colors for inquiry aging days. These colors will appear on the dashboard.</p>
                
                <table class="aging-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: #f0f0f0;">
                            <th style="padding: 8px; text-align: left;">Days Range</th>
                            <th style="padding: 8px; text-align: left;">Color</th>
                            <th style="padding: 8px; text-align: left;">Preview</th>
                            <th style="padding: 8px; text-align: left;">Action</th>
                         </tr>
                    </thead>
                    <tbody id="agingSettingsList">
                        <?php
                        $result = $conn->query("SELECT * FROM aging_settings ORDER BY days_from");
                        while ($row = $result->fetch_assoc()):
                            $range = $row['days_to'] == 999 ? $row['days_from'] . '+' : $row['days_from'] . '-' . $row['days_to'];
                        ?>
                        <tr>
                            <td style="padding: 8px;">
                                <input type="number" id="days_from_<?php echo $row['id']; ?>" value="<?php echo $row['days_from']; ?>" style="width: 60px;">
                                to
                                <input type="number" id="days_to_<?php echo $row['id']; ?>" value="<?php echo $row['days_to'] == 999 ? '' : $row['days_to']; ?>" style="width: 60px;" placeholder="+">
                            </td>
                            <td style="padding: 8px;">
                                <input type="color" id="color_<?php echo $row['id']; ?>" value="<?php echo $row['color_code']; ?>">
                            </td>
                            <td style="padding: 8px;">
                                <span style="display: inline-block; width: 50px; height: 25px; background-color: <?php echo $row['color_code']; ?>; border: 1px solid #ddd;"></span>
                                <span id="color_name_<?php echo $row['id']; ?>"><?php echo $row['color_name']; ?></span>
                            </td>
                            <td style="padding: 8px;">
                                <button onclick="updateAgingSetting(<?php echo $row['id']; ?>)" class="btn-save" style="background: #28a745; padding: 5px 10px;">Save</button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
                
                <div style="margin-top: 15px;">
                    <button onclick="addAgingRule()" class="btn-primary" style="background: #4caf50;">
                        <i class="fas fa-plus"></i> Add New Rule
                    </button>
                    <button onclick="resetAgingDefaults()" class="btn-secondary">
                        <i class="fas fa-undo"></i> Reset to Default
                    </button>
                </div>
            </div>
            <!-- PO Upload Settings Card -->
            <div class="settings-card">
                <h3><i class="fas fa-folder-open"></i> PO Upload Settings</h3>
                <form method="POST" action="save-po-settings.php">
                    <div class="form-group">
                        <label>PO Upload Directory</label>
                        <input type="text" name="po_upload_path" value="<?php echo htmlspecialchars($settings['po_upload_path'] ?? 'uploads/po_files/'); ?>" 
                            placeholder="e.g., D:/scnn_po_files/ or uploads/po_files/">
                        <small>Enter the full path where PO files should be stored. Examples:<br>
                        - Relative: <code>uploads/po_files/</code> (inside project folder)<br>
                        - Absolute: <code>D:/scnn_po_files/</code> (on D: drive)<br>
                        - Network: <code>//server/shared/po_files/</code> (network drive)
                        </small>
                    </div>
                    <div class="form-group">
                        <label>Current PO Files Location</label>
                        <div id="currentPathDisplay" style="background: #f5f5f5; padding: 8px; border-radius: 5px;">
                            <?php 
                            $current_path = $settings['po_upload_path'] ?? 'uploads/po_files/';
                            echo '<code>' . htmlspecialchars($current_path) . '</code>';
                            if (file_exists($current_path)) {
                                echo ' <span style="color:green;">✓ Directory exists</span>';
                            } else {
                                echo ' <span style="color:red;">✗ Directory does not exist</span>';
                            }
                            ?>
                        </div>
                    </div>
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save"></i> Save PO Settings
                    </button>
                    <button type="button" class="btn-save" style="background: #28a745;" onclick="testPath()">
                        <i class="fas fa-check"></i> Test Path
                    </button>
                </form>
            </div>

            <script>
            function testPath() {
                const path = document.querySelector('input[name="po_upload_path"]').value;
                fetch('test-upload-path.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ path: path })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        alert('✓ Path is valid and writable!');
                    } else {
                        alert('✗ Error: ' + data.message);
                    }
                });
            }
            </script>

        </div>
    </div>

    <script>
        async function updateAgingSetting(id) {
            const days_from = document.getElementById(`days_from_${id}`).value;
            const days_to = document.getElementById(`days_to_${id}`).value || 999;
            const color_code = document.getElementById(`color_${id}`).value;
            
            console.log('Updating:', { id, days_from, days_to, color_code });
            
            try {
                const response = await fetch('update-aging-settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id: id,
                        days_from: days_from,
                        days_to: days_to,
                        color_code: color_code
                    })
                });
                const result = await response.json();
                console.log('Response:', result);
                if (result.success) {
                    alert('Aging setting updated!');
                    location.reload();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Error updating setting: ' + error.message);
            }
        }
        
        async function addAgingRule() {
            const days_from = prompt('Enter start days (e.g., 61):');
            if (!days_from) return;
            
            const color_code = prompt('Enter color code (e.g., #ff0000 for red):', '#ff0000');
            if (!color_code) return;
            
            try {
                const response = await fetch('update-aging-settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'add',
                        days_from: days_from,
                        color_code: color_code
                    })
                });
                const result = await response.json();
                if (result.success) {
                    alert('New aging rule added!');
                    location.reload();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                console.error('Error:', error);
            }
        }
        
        async function resetAgingDefaults() {
            if (confirm('Reset all aging colors to default?')) {
                try {
                    const response = await fetch('update-aging-settings.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'reset' })
                    });
                    const result = await response.json();
                    if (result.success) {
                        alert('Aging colors reset to default!');
                        location.reload();
                    } else {
                        alert('Error: ' + result.message);
                    }
                } catch (error) {
                    console.error('Error:', error);
                }
            }
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>