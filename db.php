<?php

$host = "localhost";
$username = "root";
$password = "";
$database = "smart_hospital";

$conn = new mysqli($host, $username, $password);

if ($conn->connect_error) {

    die(
        "Database Connection Failed: "
        . $conn->connect_error
    );

}

$conn->query("CREATE DATABASE IF NOT EXISTS `" . $conn->real_escape_string($database) . "`");
$conn->select_db($database);
$conn->set_charset("utf8mb4");

// Create users table
$conn->query(
    "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        dob DATE NOT NULL,
        gender VARCHAR(20) NOT NULL,
        phone VARCHAR(30) NOT NULL,
        email VARCHAR(255) NOT NULL UNIQUE,
        address TEXT,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(30) NOT NULL DEFAULT 'patient',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create doctors table
$conn->query(
    "CREATE TABLE IF NOT EXISTS doctors (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED,
        specialist VARCHAR(100) NOT NULL,
        qualification VARCHAR(255),
        experience INT DEFAULT 0,
        license_number VARCHAR(100) UNIQUE,
        available_from TIME,
        available_to TIME,
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create appointments table with token system
$conn->query(
    "CREATE TABLE IF NOT EXISTS appointments (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        patient_id INT UNSIGNED NOT NULL,
        doctor_id INT UNSIGNED NOT NULL,
        appointment_date DATE NOT NULL,
        appointment_time TIME NOT NULL,
        token_number INT NOT NULL,
        appointment_status ENUM('pending', 'active', 'confirmed', 'completed', 'cancelled') DEFAULT 'pending',
        appointment_type ENUM('general', 'professional') DEFAULT 'general',
        appointment_fee DECIMAL(10, 2) NOT NULL DEFAULT 0,
        payment_status ENUM('pending', 'paid') DEFAULT 'pending',
        payment_method VARCHAR(50),
        payment_date DATETIME,
        reason_for_visit TEXT,
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
        UNIQUE KEY unique_appointment (doctor_id, appointment_date, appointment_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Add appointment tier/payment fields to databases created by older versions.
$appointment_columns = [
    'appointment_type' => "ADD COLUMN appointment_type ENUM('general', 'professional') DEFAULT 'general'",
    'appointment_fee' => "ADD COLUMN appointment_fee DECIMAL(10, 2) NOT NULL DEFAULT 0",
    'payment_status' => "ADD COLUMN payment_status ENUM('pending', 'paid') DEFAULT 'pending'",
    'payment_method' => "ADD COLUMN payment_method VARCHAR(50)",
    'payment_date' => "ADD COLUMN payment_date DATETIME",
];
foreach ($appointment_columns as $column_name => $alter_sql) {
    $column_result = $conn->query("SHOW COLUMNS FROM appointments LIKE '" . $conn->real_escape_string($column_name) . "'");
    if ($column_result && $column_result->num_rows === 0) {
        $conn->query("ALTER TABLE appointments " . $alter_sql);
    }
}

// Track appointment email attempts so notifications can be retried safely.
$conn->query(
    "CREATE TABLE IF NOT EXISTS appointment_email_log (
        appointment_id INT UNSIGNED NOT NULL,
        notification_type VARCHAR(30) NOT NULL,
        recipient VARCHAR(255) NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'sending',
        last_attempt_at DATETIME NOT NULL,
        last_sent_at DATETIME NULL,
        PRIMARY KEY (appointment_id, notification_type),
        CONSTRAINT fk_appointment_email_log_appointment
            FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create beds table
$conn->query(
    "CREATE TABLE IF NOT EXISTS beds (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        bed_number VARCHAR(50) NOT NULL UNIQUE,
        ward_type VARCHAR(50) NOT NULL,
        bed_status ENUM('available', 'occupied', 'reserved', 'maintenance') DEFAULT 'available',
        patient_id INT UNSIGNED,
        admission_date DATETIME,
        discharge_date DATETIME,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create laboratory tests table
$conn->query(
    "CREATE TABLE IF NOT EXISTS lab_tests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        patient_id INT UNSIGNED NOT NULL,
        test_name VARCHAR(150) NOT NULL,
        test_type VARCHAR(100),
        test_date DATE NOT NULL,
        result TEXT,
        status ENUM('pending', 'completed', 'reported') DEFAULT 'pending',
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create medicines table
$conn->query(
    "CREATE TABLE IF NOT EXISTS medicines (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        medicine_name VARCHAR(150) NOT NULL UNIQUE,
        generic_name VARCHAR(150),
        dosage VARCHAR(50),
        quantity_available INT DEFAULT 0,
        unit_price DECIMAL(10, 2),
        expiry_date DATE,
        manufacturer VARCHAR(150),
        status ENUM('available', 'out_of_stock') DEFAULT 'available',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create prescriptions table
$conn->query(
    "CREATE TABLE IF NOT EXISTS prescriptions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        patient_id INT UNSIGNED NOT NULL,
        doctor_id INT UNSIGNED NOT NULL,
        medicine_id INT UNSIGNED NOT NULL,
        dosage VARCHAR(50),
        frequency VARCHAR(100),
        duration VARCHAR(50),
        date_prescribed DATE NOT NULL,
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
        FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create billing table
$conn->query(
    "CREATE TABLE IF NOT EXISTS billing (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        patient_id INT UNSIGNED NOT NULL,
        service_type VARCHAR(100),
        service_description TEXT,
        amount DECIMAL(10, 2),
        bill_date DATE NOT NULL,
        due_date DATE,
        payment_status ENUM('pending', 'paid', 'partially_paid') DEFAULT 'pending',
        payment_date DATE,
        payment_method VARCHAR(50),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Insert sample doctors if they don't exist
$check_doctors = $conn->query("SELECT COUNT(*) as count FROM doctors");
$doctor_count = $check_doctors->fetch_assoc()['count'];

if ($doctor_count == 0) {
    // Create sample doctor users first
    $doctors_data = [
        ['Ahmed', 'Hassan', '1975-05-15', 'Male', '03001234567', 'dr.ahmed@hospital.com', 'Cardiology Specialist', 'password123', 'Cardiology', 'MBBS, MD Cardiology', 15, 'DOC001'],
        ['Fatima', 'Khan', '1980-08-22', 'Female', '03009876543', 'dr.fatima@hospital.com', 'Neurology Specialist', 'password123', 'Neurology', 'MBBS, MD Neurology', 12, 'DOC002'],
        ['Muhammad', 'Ali', '1978-03-10', 'Male', '03005555555', 'dr.ali@hospital.com', 'Orthopedics Specialist', 'password123', 'Orthopedics', 'MBBS, MS Orthopedics', 18, 'DOC003'],
        ['Ayesha', 'Ahmed', '1982-12-05', 'Female', '03004444444', 'dr.ayesha@hospital.com', 'Pediatrics Specialist', 'password123', 'Pediatrics', 'MBBS, MD Pediatrics', 10, 'DOC004'],
        ['Hassan', 'Malik', '1976-07-18', 'Male', '03003333333', 'dr.malik@hospital.com', 'General Surgery', 'password123', 'General Surgery', 'MBBS, MS Surgery', 20, 'DOC005'],
    ];
    
    foreach ($doctors_data as $doc) {
        $first_name = $doc[0];
        $last_name = $doc[1];
        $dob = $doc[2];
        $gender = $doc[3];
        $phone = $doc[4];
        $email = $doc[5];
        $address = $doc[6];
        $password = password_hash($doc[7], PASSWORD_DEFAULT);
        $specialist = $doc[8];
        $qualification = $doc[9];
        $experience = $doc[10];
        $license = $doc[11];
        
        $stmt = $conn->prepare("INSERT IGNORE INTO users (first_name, last_name, dob, gender, phone, email, address, password, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'doctor')");
        $stmt->bind_param('ssssssss', $first_name, $last_name, $dob, $gender, $phone, $email, $address, $password);
        $stmt->execute();
        
        $user_id = $conn->insert_id;
        if ($user_id > 0) {
            $from_time = '09:00:00';
            $to_time = '17:00:00';
            $status = 'active';
            $stmt2 = $conn->prepare("INSERT IGNORE INTO doctors (user_id, specialist, qualification, experience, license_number, available_from, available_to, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt2->bind_param('isisssss', $user_id, $specialist, $qualification, $experience, $license, $from_time, $to_time, $status);
            $stmt2->execute();
        }
    }
}

// Insert sample beds if they don't exist
$check_beds = $conn->query("SELECT COUNT(*) as count FROM beds");
$bed_count = $check_beds->fetch_assoc()['count'];

if ($bed_count == 0) {
    $beds_data = [
        ['A-101', 'General Ward', 'available'],
        ['A-102', 'General Ward', 'available'],
        ['A-103', 'General Ward', 'occupied'],
        ['A-104', 'General Ward', 'reserved'],
        ['B-201', 'ICU', 'occupied'],
        ['B-202', 'ICU', 'occupied'],
        ['B-203', 'ICU', 'available'],
        ['C-301', 'Private Room', 'available'],
        ['C-302', 'Private Room', 'occupied'],
        ['D-401', 'Emergency', 'available'],
        ['D-402', 'Emergency', 'available'],
        ['D-403', 'Emergency', 'maintenance'],
    ];
    
    foreach ($beds_data as $bed) {
        $bed_number = $bed[0];
        $ward_type = $bed[1];
        $bed_status = $bed[2];
        
        $stmt = $conn->prepare("INSERT IGNORE INTO beds (bed_number, ward_type, bed_status) VALUES (?, ?, ?)");
        $stmt->bind_param('sss', $bed_number, $ward_type, $bed_status);
        $stmt->execute();
    }
}

// Insert sample medicines if they don't exist
$check_medicines = $conn->query("SELECT COUNT(*) as count FROM medicines");
$medicine_count = $check_medicines->fetch_assoc()['count'];

if ($medicine_count == 0) {
    $medicines_data = [
        ['Paracetamol', 'Paracetamol', '500mg', 500, 50, date('Y-m-d', strtotime('+1 year')), 'PharmaCorp', 'available'],
        ['Ibuprofen', 'Ibuprofen', '400mg', 300, 80, date('Y-m-d', strtotime('+1 year')), 'PharmaCorp', 'available'],
        ['Amoxicillin', 'Amoxicillin', '250mg', 200, 120, date('Y-m-d', strtotime('+1 year')), 'MediLabs', 'available'],
        ['Aspirin', 'Acetylsalicylic Acid', '300mg', 400, 40, date('Y-m-d', strtotime('+1 year')), 'PharmaCorp', 'available'],
        ['Metformin', 'Metformin', '500mg', 150, 200, date('Y-m-d', strtotime('+1 year')), 'Diabetes Inc', 'available'],
        ['Enalapril', 'Enalapril', '5mg', 100, 250, date('Y-m-d', strtotime('+1 year')), 'CardioPharm', 'available'],
        ['Simvastatin', 'Simvastatin', '20mg', 80, 300, date('Y-m-d', strtotime('+1 year')), 'LipidCare', 'available'],
    ];
    
    foreach ($medicines_data as $med) {
        $medicine_name = $med[0];
        $generic_name = $med[1];
        $dosage = $med[2];
        $quantity = $med[3];
        $price = $med[4];
        $expiry = $med[5];
        $manufacturer = $med[6];
        $status = $med[7];
        
        $stmt = $conn->prepare("INSERT IGNORE INTO medicines (medicine_name, generic_name, dosage, quantity_available, unit_price, expiry_date, manufacturer, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('sssidsss', $medicine_name, $generic_name, $dosage, $quantity, $price, $expiry, $manufacturer, $status);
        $stmt->execute();
    }
}

?>