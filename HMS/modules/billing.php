<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=billing');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';

// Get billing records
$bills = [];
if ($user_role === 'patient') {
    $result = $conn->query("SELECT * FROM billing WHERE patient_id = $user_id ORDER BY bill_date DESC");
} else {
    $result = $conn->query("SELECT b.*, u.first_name, u.last_name FROM billing b JOIN users u ON b.patient_id = u.id ORDER BY b.bill_date DESC");
}

while ($row = $result->fetch_assoc()) {
    $bills[] = $row;
}

// Get billing statistics
$stats = [];
$total_revenue = 0;
$pending_amount = 0;

$stat_result = $conn->query("SELECT payment_status, SUM(amount) as total FROM billing GROUP BY payment_status");
while ($row = $stat_result->fetch_assoc()) {
    $stats[$row['payment_status']] = $row['total'];
    if ($row['payment_status'] !== 'paid') {
        $pending_amount += $row['total'];
    }
    $total_revenue += $row['total'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing & Payment - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 25px; border-radius: 8px; text-align: center; }
        .stat-card.revenue { background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%); }
        .stat-card.pending { background: linear-gradient(135deg, #ffc371 0%, #ff5f87 100%); }
        .stat-number { font-size: 28px; font-weight: bold; margin-bottom: 5px; }
        .stat-label { font-size: 14px; opacity: 0.9; }
        .bill-table { width: 100%; border-collapse: collapse; }
        .bill-table th { background: #f0f2f5; padding: 12px; text-align: left; font-weight: 600; color: #333; border-bottom: 2px solid #667eea; }
        .bill-table td { padding: 12px; border-bottom: 1px solid #eee; }
        .bill-table tr:hover { background: #f8f9fa; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-paid { background: #d4edda; color: #155724; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-partially { background: #d1ecf1; color: #0c5460; }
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
        <h1>Billing & Payment</h1>
        <p style="color: #666; margin-bottom: 20px;">Review hospital bills and payment records</p>

        <div class="module-section">
            <h2 class="section-title">Financial Summary</h2>
            
            <div class="stats-grid">
                <div class="stat-card revenue">
                    <div class="stat-number">Rs. <?php echo number_format($total_revenue, 2); ?></div>
                    <div class="stat-label">Total Revenue</div>
                </div>
                <div class="stat-card pending">
                    <div class="stat-number">Rs. <?php echo number_format($pending_amount, 2); ?></div>
                    <div class="stat-label">Pending Amount</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($bills); ?></div>
                    <div class="stat-label">Total Bills</div>
                </div>
            </div>
        </div>

        <div class="module-section">
            <h2 class="section-title">Billing Records</h2>
            
            <?php if (count($bills) > 0): ?>
                <div style="overflow-x: auto;">
                    <table class="bill-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Service</th>
                                <th>Amount</th>
                                <?php if ($user_role !== 'patient'): ?>
                                    <th>Patient</th>
                                <?php endif; ?>
                                <th>Status</th>
                                <th>Due Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bills as $bill): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($bill['bill_date'])); ?></td>
                                    <td><strong><?php echo htmlspecialchars($bill['service_type'] ?? 'N/A'); ?></strong></td>
                                    <td>Rs. <?php echo number_format($bill['amount'], 2); ?></td>
                                    <?php if ($user_role !== 'patient'): ?>
                                        <td><?php echo htmlspecialchars($bill['first_name'] . ' ' . $bill['last_name']); ?></td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="badge badge-<?php echo $bill['payment_status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $bill['payment_status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo ($bill['due_date']) ? date('M d, Y', strtotime($bill['due_date'])) : 'N/A'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="color: #666; text-align: center; padding: 30px;">No billing records found.</p>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
