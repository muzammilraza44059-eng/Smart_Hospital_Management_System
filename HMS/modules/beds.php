<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=beds');
    exit;
}

$user_id = $_SESSION['user_id'];

// Get all beds with occupancy status
$beds = [];
$result = $conn->query("SELECT b.*, u.first_name, u.last_name FROM beds b LEFT JOIN users u ON b.patient_id = u.id ORDER BY b.bed_number");
while ($row = $result->fetch_assoc()) {
    $beds[] = $row;
}

// Get bed statistics
$stats = [];
$stat_result = $conn->query("SELECT bed_status, COUNT(*) as count FROM beds GROUP BY bed_status");
while ($row = $stat_result->fetch_assoc()) {
    $stats[$row['bed_status']] = $row['count'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bed Management - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1200px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 25px; border-radius: 8px; text-align: center; }
        .stat-card.available { background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%); }
        .stat-card.occupied { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); }
        .stat-card.reserved { background: linear-gradient(135deg, #30cfd0 0%, #330867 100%); }
        .stat-card.maintenance { background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%); }
        .stat-number { font-size: 32px; font-weight: bold; margin-bottom: 5px; }
        .stat-label { font-size: 14px; opacity: 0.9; }
        .bed-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 15px; }
        .bed-card { padding: 15px; border-radius: 8px; text-align: center; border: 2px solid #ddd; }
        .bed-card.available { background: #d4edda; border-color: #28a745; }
        .bed-card.occupied { background: #f8d7da; border-color: #dc3545; }
        .bed-card.reserved { background: #fff3cd; border-color: #ffc107; }
        .bed-card.maintenance { background: #e2e3e5; border-color: #6c757d; }
        .bed-number { font-size: 18px; font-weight: bold; margin-bottom: 8px; }
        .bed-status { font-size: 12px; font-weight: 600; text-transform: uppercase; margin-bottom: 8px; }
        .bed-patient { font-size: 12px; color: #555; }
        .bed-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .bed-table th { background: #f0f2f5; padding: 12px; text-align: left; font-weight: 600; color: #333; border-bottom: 2px solid #667eea; }
        .bed-table td { padding: 12px; border-bottom: 1px solid #eee; }
        .bed-table tr:hover { background: #f8f9fa; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-available { background: #d4edda; color: #155724; }
        .badge-occupied { background: #f8d7da; color: #721c24; }
        .badge-reserved { background: #fff3cd; color: #856404; }
        .badge-maintenance { background: #e2e3e5; color: #383d41; }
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
        <h1>Bed Management</h1>
        <p style="color: #666; margin-bottom: 20px;">Monitor available, occupied and reserved hospital beds</p>

        <div class="module-section">
            <h2 class="section-title">Bed Occupancy Statistics</h2>
            
            <div class="stats-grid">
                <div class="stat-card available">
                    <div class="stat-number"><?php echo $stats['available'] ?? 0; ?></div>
                    <div class="stat-label">Available Beds</div>
                </div>
                <div class="stat-card occupied">
                    <div class="stat-number"><?php echo $stats['occupied'] ?? 0; ?></div>
                    <div class="stat-label">Occupied Beds</div>
                </div>
                <div class="stat-card reserved">
                    <div class="stat-number"><?php echo $stats['reserved'] ?? 0; ?></div>
                    <div class="stat-label">Reserved Beds</div>
                </div>
                <div class="stat-card maintenance">
                    <div class="stat-number"><?php echo $stats['maintenance'] ?? 0; ?></div>
                    <div class="stat-label">Under Maintenance</div>
                </div>
            </div>
        </div>

        <div class="module-section">
            <h2 class="section-title">Bed Grid View</h2>
            
            <?php if (count($beds) > 0): ?>
                <div class="bed-grid">
                    <?php foreach ($beds as $bed): ?>
                        <div class="bed-card <?php echo $bed['bed_status']; ?>">
                            <div class="bed-number"><?php echo htmlspecialchars($bed['bed_number']); ?></div>
                            <div class="bed-status"><?php echo ucfirst(str_replace('_', ' ', $bed['bed_status'])); ?></div>
                            <div class="bed-patient">
                                <?php echo ($bed['patient_id'] && $bed['first_name']) 
                                    ? htmlspecialchars($bed['first_name'] . ' ' . $bed['last_name']) 
                                    : '---'; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 30px;">No beds configured yet.</p>
            <?php endif; ?>
        </div>

        <div class="module-section">
            <h2 class="section-title">Bed Details - Table View</h2>
            
            <?php if (count($beds) > 0): ?>
                <div style="overflow-x: auto;">
                    <table class="bed-table">
                        <thead>
                            <tr>
                                <th>Bed Number</th>
                                <th>Ward Type</th>
                                <th>Status</th>
                                <th>Patient</th>
                                <th>Admission Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($beds as $bed): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($bed['bed_number']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($bed['ward_type']); ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $bed['bed_status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $bed['bed_status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo ($bed['patient_id'] && $bed['first_name']) 
                                        ? htmlspecialchars($bed['first_name'] . ' ' . $bed['last_name']) 
                                        : 'N/A'; ?></td>
                                    <td><?php echo ($bed['admission_date']) 
                                        ? date('M d, Y', strtotime($bed['admission_date'])) 
                                        : 'N/A'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 30px;">No beds configured yet.</p>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
