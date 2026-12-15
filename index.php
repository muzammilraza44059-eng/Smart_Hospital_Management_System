<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Smart Hospital Management System</title>

    <link rel="stylesheet" href="smart-hospital/assets/css/style.css">

</head>

<body>

<!-- ================= NAVBAR ================= -->

<header class="navbar">

    <div class="logo">
        <div class="logo-icon">+</div>
        <span>Smart Hospital Management System</span>
    </div>

    <nav class="nav-menu">

        <a href="index.php" class="active">Home</a>

        <a href="#about">About</a>

        <a href="#contact">Contact</a>

    </nav>

    <div class="nav-buttons">

        <a href="login.php" class="btn btn-outline">
            Login
        </a>

        <a href="register.php" class="btn btn-primary">
            Register
        </a>

    </div>

</header>


<!-- ================= HERO ================= -->

<section class="hero">

    <div class="hero-content">

        <span class="badge">
            SMART DIGITAL HEALTHCARE
        </span>

        <h1>
            Smart Healthcare
            <span>Management</span>
            System
        </h1>

        <p>
            A modern hospital management platform that connects
            patients, doctors, nurses and hospital administrators
            through one integrated digital healthcare system.
        </p>

        <div class="hero-buttons">

            <a href="register.php"
               class="btn btn-primary btn-large">
                Get Started
            </a>

            <a href="login.php"
               class="btn btn-outline btn-large">
                Login to Portal
            </a>

        </div>

    </div>


    <div class="hero-card">
        <div class="medical-icon">+</div>

        <h2>Digital Healthcare</h2>

        <p>
            Manage appointments, medical records,
            prescriptions, laboratory reports and
            hospital services from one platform.
        </p>

        <div class="hero-stat">
            <div>
                <strong>24/7</strong>
                <small>Healthcare Access</small>
            </div>

            <div>
                <strong>100%</strong>
                <small>Digital Records</small>
            </div>
        </div>
    </div>

</section>


<!-- ================= ABOUT ================= -->

<section id="about" class="about-section">

    <div class="about-content">

        <span class="section-label">
            ABOUT SYSTEM
        </span>

        <h2>
            One Platform for
            <span>Smart Healthcare</span>
        </h2>

        <p>
            The Smart Hospital Management System integrates
            hospital administration and digital healthcare
            services into a single platform.
        </p>

        <p>
            Patients can access healthcare services while
            doctors, nurses and administrators can efficiently
            manage hospital operations.
        </p>


        <ul class="feature-list">

            <li>âœ“ Centralized patient records</li>

            <li>âœ“ Efficient appointment management</li>

            <li>âœ“ Digital medical records</li>

            <li>âœ“ Hospital resource management</li>

            <li>âœ“ Secure healthcare information</li>

        </ul>

    </div>

</section>


<!-- ================= INTRODUCTION VIDEO ================= -->

<section id="introduction" class="video-section">

    <div class="video-section-heading">
        <span class="section-label">SHMS INTRODUCTION</span>
        <h2>
            Experience <span>Smart Healthcare</span>
            in Action
        </h2>
        <p>
            Discover how SHMS brings patients, doctors, nurses and
            administrators together in one professional digital platform.
        </p>
    </div>

    <div class="video-player-card">
        <div class="video-frame">
            <video
                id="shms-introduction-video"
                class="professional-video"
                src="smart-hospital/assets/video_SHMS.mp4"
                autoplay
                muted
                loop
                playsinline
                controls
                preload="metadata"
                aria-label="Smart Hospital Management System introduction video"
            >
                Your browser does not support HTML5 video.
            </video>

            <button
                type="button"
                class="video-sound-toggle"
                data-video-sound-toggle
                aria-label="Turn introduction video sound on"
                aria-pressed="false"
            >
                <span aria-hidden="true">ðŸ”‡</span>
                <span data-video-sound-label>Turn sound on</span>
            </button>
        </div>

        <div class="video-player-footer">
            <span>SHMS Product Introduction</span>
            <span>Sound available on request</span>
        </div>
    </div>

</section>


<!-- ================= CONTACT ================= -->

<section id="contact" class="contact-section">

    <div class="section-heading">

        <span class="section-label">
            CONTACT
        </span>

        <h2>
            Healthcare Support
        </h2>

        <p>
            Contact hospital administration for assistance
            and healthcare-related information.
        </p>

        <div class="support-details">
            <a href="mailto:supportshms@gmail.com">Email: supportshms@gmail.com</a>
            <a href="tel:9572000012">Call: 9572000012</a>
        </div>

    </div>

</section>


<!-- ================= FOOTER ================= -->

<footer>

    <div class="footer-logo">

        <div class="logo-icon">+</div>

        <span>
            Smart Hospital Management System
        </span>

    </div>

    <p>
        Â© 2026 Smart Hospital Management System.
        All Rights Reserved.
    </p>

</footer>


<script src="smart-hospital/assets/js/script.js"></script>

</body>

</html>