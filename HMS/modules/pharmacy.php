<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=pharmacy');
    exit;
}

// Get all medicines
$medicines = [];
$result = $conn->query("SELECT * FROM medicines ORDER BY medicine_name");
while ($row = $result->fetch_assoc()) {
    $medicines[] = $row;
}

// Get medicine statistics
$total_medicines = count($medicines);
$available_count = 0;
$out_of_stock = 0;
foreach ($medicines as $med) {
    if ($med['status'] === 'available') $available_count++;
    else $out_of_stock++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacy Management - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 25px; border-radius: 8px; text-align: center; }
        .stat-card.available { background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%); }
        .stat-card.out { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); }
        .stat-number { font-size: 32px; font-weight: bold; margin-bottom: 5px; }
        .stat-label { font-size: 14px; opacity: 0.9; }
        .medicine-table { width: 100%; border-collapse: collapse; }
        .medicine-table th { background: #f0f2f5; padding: 12px; text-align: left; font-weight: 600; color: #333; border-bottom: 2px solid #667eea; }
        .medicine-table td { padding: 12px; border-bottom: 1px solid #eee; }
        .medicine-table tr:hover { background: #f8f9fa; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-available { background: #d4edda; color: #155724; }
        .badge-out { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="logo"><span class="logo-icon">+</span><span>Smart Hospital Management System</span></div>
        <div class="nav-buttons">
            <a href="../portal.php" class="btn btn-outline">Back to Portal</a>
            <a href="../logout.php" class="btn btn-primary">Logout</a>
        </div>
    </header>

    <main class="module-container">
        <h1>Pharmacy Management</h1>
        <p style="color: #666; margin-bottom: 20px;">Track medicines and prescription availability</p>

        <div class="module-section">
            <h2 class="section-title">Medicine Statistics</h2>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_medicines; ?></div>
                    <div class="stat-label">Total Medicines</div>
                </div>
                <div class="stat-card available">
                    <div class="stat-number"><?php echo $available_count; ?></div>
                    <div class="stat-label">In Stock</div>
                </div>
                <div class="stat-card out">
                    <div class="stat-number"><?php echo $out_of_stock; ?></div>
                    <div class="stat-label">Out of Stock</div>
                </div>
            </div>
        </div>

        <div class="module-section">
            <h2 class="section-title">Medicine Inventory</h2>
            
            <?php if (count($medicines) > 0): ?>
                <div style="overflow-x: auto;">
                    <table class="medicine-table">
                        <thead>
                            <tr>
                                <th>Medicine Name</th>
                                <th>Generic Name</th>
                                <th>Dosage</th>
                                <th>Quantity</th>
                                <th>Price</th>
                                <th>Expiry Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($medicines as $medicine): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($medicine['medicine_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($medicine['generic_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($medicine['dosage'] ?? 'N/A'); ?></td>
                                    <td><?php echo $medicine['quantity_available']; ?></td>
                                    <td>Rs. <?php echo number_format($medicine['unit_price'], 2); ?></td>
                                    <td><?php echo ($medicine['expiry_date']) ? date('M d, Y', strtotime($medicine['expiry_date'])) : 'N/A'; ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $medicine['status'] === 'available' ? 'available' : 'out'; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $medicine['status'])); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 30px;">No medicines in inventory yet.</p>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
