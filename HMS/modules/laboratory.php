<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=laboratory');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';

// Get lab tests
$tests = [];
if ($user_role === 'patient') {
    $result = $conn->query("SELECT * FROM lab_tests WHERE patient_id = $user_id ORDER BY test_date DESC");
} else {
    $result = $conn->query("SELECT l.*, u.first_name, u.last_name FROM lab_tests l JOIN users u ON l.patient_id = u.id ORDER BY l.test_date DESC");
}

while ($row = $result->fetch_assoc()) {
    $tests[] = $row;
}

// Get test statistics
$stats = [];
$stat_result = $conn->query("SELECT status, COUNT(*) as count FROM lab_tests GROUP BY status");
while ($row = $stat_result->fetch_assoc()) {
    $stats[$row['status']] = $row['count'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laboratory Services - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 25px; border-radius: 8px; text-align: center; }
        .stat-card.pending { background: linear-gradient(135deg, #ffc371 0%, #ff5f87 100%); }
        .stat-card.completed { background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%); }
        .stat-card.reported { background: linear-gradient(135deg, #30cfd0 0%, #330867 100%); }
        .stat-number { font-size: 32px; font-weight: bold; margin-bottom: 5px; }
        .stat-label { font-size: 14px; opacity: 0.9; }
        .test-card { background: #f8f9fa; border-radius: 8px; padding: 20px; margin-bottom: 20px; border-left: 4px solid #667eea; }
        .test-card h4 { margin: 0 0 12px 0; color: #102a43; }
        .test-detail { font-size: 14px; color: #555; margin: 8px 0; }
        .test-detail strong { color: #333; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-completed { background: #d1ecf1; color: #0c5460; }
        .badge-reported { background: #d4edda; color: #155724; }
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
        <h1>Laboratory Services</h1>
        <p style="color: #666; margin-bottom: 20px;">Manage tests and patient laboratory reports</p>

        <div class="module-section">
            <h2 class="section-title">Test Statistics</h2>
            
            <div class="stats-grid">
                <div class="stat-card pending">
                    <div class="stat-number"><?php echo $stats['pending'] ?? 0; ?></div>
                    <div class="stat-label">Pending Tests</div>
                </div>
                <div class="stat-card completed">
                    <div class="stat-number"><?php echo $stats['completed'] ?? 0; ?></div>
                    <div class="stat-label">Completed Tests</div>
                </div>
                <div class="stat-card reported">
                    <div class="stat-number"><?php echo $stats['reported'] ?? 0; ?></div>
                    <div class="stat-label">Reports Generated</div>
                </div>
            </div>
        </div>

        <div class="module-section">
            <h2 class="section-title">Laboratory Tests</h2>
            
            <?php if (count($tests) > 0): ?>
                <?php foreach ($tests as $test): ?>
                    <div class="test-card">
                        <h4>
                            <?php echo htmlspecialchars($test['test_name']); ?>
                            <span class="badge badge-<?php echo $test['status']; ?>">
                                <?php echo ucfirst($test['status']); ?>
                            </span>
                        </h4>
                        
                        <div class="test-detail">
                            <strong>Type:</strong> <?php echo htmlspecialchars($test['test_type'] ?? 'N/A'); ?>
                        </div>
                        <div class="test-detail">
                            <strong>Test Date:</strong> <?php echo date('M d, Y', strtotime($test['test_date'])); ?>
                        </div>
                        <?php if ($user_role !== 'patient'): ?>
                            <div class="test-detail">
                                <strong>Patient:</strong> <?php echo htmlspecialchars($test['first_name'] . ' ' . $test['last_name']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($test['result']): ?>
                            <div class="test-detail">
                                <strong>Result:</strong> <?php echo htmlspecialchars($test['result']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($test['notes']): ?>
                            <div class="test-detail">
                                <strong>Notes:</strong> <?php echo htmlspecialchars($test['notes']); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 30px;">No laboratory tests found.</p>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
