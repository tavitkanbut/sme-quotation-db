<?php
require_once 'includes/config.php';
$conn = getConnection();

// Get all templates
$result = $conn->query("SELECT * FROM invoice_templates ORDER BY created_at DESC");
$templates = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice Design - SCNN Business Workflow</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .design-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .design-card:hover {
            transform: translateY(-3px);
        }
        .design-preview {
            width: 100%;
            height: 150px;
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 15px;
            position: relative;
            overflow: hidden;
        }
        .preview-box {
            position: absolute;
            background: rgba(102, 126, 234, 0.2);
            border: 1px dashed #667eea;
            font-size: 8px;
            padding: 2px;
            overflow: hidden;
        }
        .btn-edit {
            background: #667eea;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .btn-duplicate {
            background: #6c757d;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .template-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .badge-active {
            background: #4caf50;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div class="logo">
                <i class="fas fa-palette"></i>
                <h1>Invoice Design Manager</h1>
            </div>
        </header>

        <nav class="main-nav">
            <a href="index.html"><i class="fas fa-home"></i> Dashboard</a>
            <a href="inquiries.html"><i class="fas fa-envelope"></i> Inquiries</a>
            <a href="quotation-generate.html"><i class="fas fa-file-invoice"></i> Quotation</a>
            <a href="invoice-create.html"><i class="fas fa-receipt"></i> Invoice</a>
            <a href="customers.html"><i class="fas fa-users"></i> Customers</a>
            <a href="suppliers.html"><i class="fas fa-truck"></i> Suppliers</a>
            <a href="template-editor.php" class="active"><i class="fas fa-palette"></i> Invoice Design</a>
            <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
        </nav>

        <div class="quick-actions" style="margin-bottom: 20px;">
            <a href="template-editor.php" class="btn-primary">
                <i class="fas fa-plus"></i> Create New Design
            </a>
            <a href="template-editor.php?id=1" class="btn-success">
                <i class="fas fa-edit"></i> Edit Default Template
            </a>
        </div>

        <div class="template-list">
            <?php foreach ($templates as $template): ?>
            <div class="design-card">
                <div class="design-preview" id="preview-<?php echo $template['id']; ?>">
                    <canvas width="280" height="150" style="width:100%; height:100%;"></canvas>
                </div>
                <h3><?php echo htmlspecialchars($template['template_name']); ?></h3>
                <p>Size: <?php echo $template['page_width']; ?>mm x <?php echo $template['page_height']; ?>mm</p>
                <p>Created: <?php echo date('M d, Y', strtotime($template['created_at'])); ?></p>
                <?php if ($template['is_active']): ?>
                    <span class="badge-active">Active</span>
                <?php endif; ?>
                <div style="margin-top: 15px;">
                    <a href="template-editor.php?id=<?php echo $template['id']; ?>" class="btn-edit">
                        <i class="fas fa-edit"></i> Edit Design
                    </a>
                    <button class="btn-duplicate" onclick="duplicateTemplate(<?php echo $template['id']; ?>)">
                        <i class="fas fa-copy"></i> Duplicate
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
        function duplicateTemplate(id) {
            if (confirm('Duplicate this template?')) {
                fetch('duplicate-template.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Template duplicated successfully!');
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>