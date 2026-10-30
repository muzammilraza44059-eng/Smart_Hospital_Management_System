<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?module=telemedicine');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telemedicine - Smart Hospital</title>
    <link rel="stylesheet" href="/Smart_Hospital_Management_System/HMS/smart-hospital/assets/css/style.css">
    <style>
        .module-container { max-width: 1000px; margin: 0 auto; padding: 40px 20px; }
        .module-section { background: white; border-radius: 8px; padding: 30px; margin-bottom: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .section-title { font-size: 20px; font-weight: 600; margin-bottom: 20px; color: #102a43; }
        .feature-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; }
        .feature-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 25px; border-radius: 8px; text-align: center; }
        .feature-icon { font-size: 48px; margin-bottom: 15px; }
        .feature-title { font-size: 18px; font-weight: 600; margin-bottom: 10px; }
        .feature-desc { font-size: 14px; opacity: 0.9; }
        .consultation-section { background: #e3f2fd; border-left: 4px solid #1e88e5; padding: 20px; border-radius: 4px; }
        .btn-start { background: #1e88e5; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 500; }
        .btn-start:hover { background: #1565c0; }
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
        <h1>Telemedicine Services</h1>
        <p style="color: #666; margin-bottom: 20px;">Provide and manage online consultations with healthcare professionals</p>

        <div class="module-section">
            <h2 class="section-title">Telemedicine Features</h2>
            
            <div class="feature-grid">
                <div class="feature-card">
                    <div class="feature-icon">📹</div>
                    <div class="feature-title">Video Consultations</div>
                    <div class="feature-desc">Face-to-face consultations with doctors from home</div>
                </div>
                <div class="feature-card" style="background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);">
                    <div class="feature-icon">💬</div>
                    <div class="feature-title">Chat Support</div>
                    <div class="feature-desc">Real-time messaging with healthcare professionals</div>
                </div>
                <div class="feature-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);">
                    <div class="feature-icon">📋</div>
                    <div class="feature-title">Digital Prescriptions</div>
                    <div class="feature-desc">E-prescriptions delivered directly to your email</div>
                </div>
                <div class="feature-card" style="background: linear-gradient(135deg, #30cfd0 0%, #330867 100%);">
                    <div class="feature-icon">⏰</div>
                    <div class="feature-title">24/7 Availability</div>
                    <div class="feature-desc">Healthcare services available round the clock</div>
                </div>
            </div>
        </div>

        <div class="module-section">
            <h2 class="section-title">Start a Consultation</h2>
            
            <div class="consultation-section">
                <h3 style="margin-top: 0; color: #1e88e5;">Online Doctor Consultation</h3>
                <p>Connect with our qualified doctors for online medical consultations. Get professional medical advice from the comfort of your home.</p>
                
                <?php if ($user_role === 'patient'): ?>
                    <button class="btn-start">Schedule Video Consultation</button>
                    <p style="font-size: 12px; color: #666; margin-top: 15px;">* Video consultations are available Monday to Friday, 9:00 AM to 6:00 PM</p>
                <?php else: ?>
                    <p><strong>Note:</strong> This feature is available for patients. <a href="../portal.php">Go back to portal</a>.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="module-section">
            <h2 class="section-title">How It Works</h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 20px;">
                <div style="padding: 20px; background: #f8f9fa; border-radius: 8px; text-align: center;">
                    <div style="font-size: 28px; color: #1e88e5; font-weight: bold; margin-bottom: 10px;">1</div>
                    <strong>Book Appointment</strong>
                    <p style="color: #666; margin-top: 8px; font-size: 14px;">Select a doctor and book your consultation slot</p>
                </div>
                <div style="padding: 20px; background: #f8f9fa; border-radius: 8px; text-align: center;">
                    <div style="font-size: 28px; color: #1e88e5; font-weight: bold; margin-bottom: 10px;">2</div>
                    <strong>Receive Confirmation</strong>
                    <p style="color: #666; margin-top: 8px; font-size: 14px;">Get appointment confirmation and access details</p>
                </div>
                <div style="padding: 20px; background: #f8f9fa; border-radius: 8px; text-align: center;">
                    <div style="font-size: 28px; color: #1e88e5; font-weight: bold; margin-bottom: 10px;">3</div>
                    <strong>Join Consultation</strong>
                    <p style="color: #666; margin-top: 8px; font-size: 14px;">Connect via video at the scheduled time</p>
                </div>
                <div style="padding: 20px; background: #f8f9fa; border-radius: 8px; text-align: center;">
                    <div style="font-size: 28px; color: #1e88e5; font-weight: bold; margin-bottom: 10px;">4</div>
                    <strong>Get E-Prescription</strong>
                    <p style="color: #666; margin-top: 8px; font-size: 14px;">Receive digital prescription and health records</p>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
