<?php
session_start();

// Paths to CSV files
$results_csv_path = __DIR__ . '/Result.csv';
$passwords_csv_path = __DIR__ . '/passwords.csv';

// Function to load passwords array: [INDEX_NUMBER => PASSWORD]
function loadPasswords($filepath) {
    $passwords = [];
    if (($handle = fopen($filepath, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (isset($data[1]) && isset($data[3])) {
                $index = strtoupper(trim($data[1]));
                $passwords[$index] = trim($data[3]);
            }
        }
        fclose($handle);
    }
    return $passwords;
}

// Function to load all password records for admin lookup/display
function loadAllPasswordRecords($filepath) {
    $records = [];
    if (($handle = fopen($filepath, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) >= 4) {
                $records[] = [
                    'sn' => trim($data[0]),
                    'index' => strtoupper(trim($data[1])),
                    'name' => trim($data[2]),
                    'password' => trim($data[3])
                ];
            }
        }
        fclose($handle);
    }
    return $records;
}

// Function to get student result from Result.csv by index
function getStudentResult($filepath, $searchIndex) {
    if (($handle = fopen($filepath, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (isset($data[1]) && strtoupper(trim($data[1])) === $searchIndex) {
                fclose($handle);
                return [
                    'sn'             => trim($data[0] ?? ''),
                    'index'          => strtoupper(trim($data[1] ?? '')),
                    'name'           => trim($data[2] ?? ''),
                    'program'        => trim($data[3] ?? 'Pharmacy Technician'),
                    'eng'            => trim($data[4] ?? 'PASS'),
                    'aum'            => trim($data[5] ?? 'PASS'),
                    'ptp'            => trim($data[6] ?? 'PASS'),
                    'ana'            => trim($data[7] ?? 'PASS'),
                    'bdt'            => trim($data[8] ?? 'PASS'),
                    'phc'            => trim($data[9] ?? 'PASS'),
                    'remark'         => trim($data[10] ?? 'PASS'),
                    'resit_subjects' => trim($data[11] ?? 'None')
                ];
            }
        }
        fclose($handle);
    }
    return null;
}

// Handle Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    unset($_SESSION['logged_student_index']);
    session_destroy();
    header("Location: index.php");
    exit();
}

$error_msg = "";
$logged_student = null;

// Handle Login POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    $entered_index = strtoupper(trim($_POST['index_number'] ?? ''));
    $entered_pass = trim($_POST['password'] ?? '');

    $passwords_map = loadPasswords($passwords_csv_path);

    if (empty($entered_index) || empty($entered_pass)) {
        $error_msg = "Please enter both Index Number and Password.";
    } elseif (array_key_exists($entered_index, $passwords_map) && $passwords_map[$entered_index] === $entered_pass) {
        $_SESSION['logged_student_index'] = $entered_index;
    } else {
        $error_msg = "Invalid Index Number or Password. Please check your credentials.";
    }
}

// Check active session
if (isset($_SESSION['logged_student_index'])) {
    $logged_student = getStudentResult($results_csv_path, $_SESSION['logged_student_index']);
    if (!$logged_student) {
        unset($_SESSION['logged_student_index']);
        $error_msg = "Student record not found in system.";
    }
}

// Subject Catalog Definition for PCN
$subjects = [
    ['code' => 'ENG', 'title' => 'Use of English', 'key' => 'eng'],
    ['code' => 'AUM', 'title' => 'Action and Use of Medicines', 'key' => 'aum'],
    ['code' => 'PTP', 'title' => 'Principles of Pharmacy Technician Practice', 'key' => 'ptp'],
    ['code' => 'ANA', 'title' => 'Anatomy and Physiology', 'key' => 'ana'],
    ['code' => 'BDT', 'title' => 'Basic Dispensing Theory', 'key' => 'bdt'],
    ['code' => 'PHC', 'title' => 'Primary Health Care', 'key' => 'phc']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community School of Health Technology, Gusau - Pharmacy Technician Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d3b66;
            --primary-gradient: linear-gradient(135deg, #0d3b66 0%, #1e5f74 100%);
            --accent-color: #c0392b;
            --accent-gold: #d4af37;
            --dark-color: #1a252c;
            --light-bg: #f4f7f6;
            --card-shadow: 0 10px 25px rgba(0,0,0,0.08);
            --border-color: #d0d9cd;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', 'Segoe UI', Tahoma, sans-serif;
        }

        body {
            background-color: var(--light-bg);
            color: var(--dark-color);
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* Header / Branding Bar */
        header {
            background: var(--primary-gradient);
            color: white;
            padding: 15px 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            border-bottom: 4px solid var(--accent-gold);
        }

        .header-content {
            max-width: 1000px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
        }

        .header-logo {
            width: 70px;
            height: 70px;
            object-fit: contain;
            background: white;
            border-radius: 50%;
            padding: 4px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        .header-text {
            text-align: left;
        }

        .header-text h1 {
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .header-text p {
            font-size: 0.9rem;
            opacity: 0.9;
            font-weight: 300;
            margin-top: 2px;
        }

        .container {
            width: 100%;
            max-width: 920px;
            margin: 18px auto;
            padding: 0 20px;
            flex-grow: 1;
        }

        /* Login Box Card */
        .login-card {
            background: white;
            padding: 30px 32px;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            max-width: 460px;
            margin: 30px auto;
            border: 1px solid var(--border-color);
        }

        .login-card-header {
            text-align: center;
            margin-bottom: 20px;
        }

        .login-card-header img {
            width: 85px;
            height: 85px;
            object-fit: contain;
            margin-bottom: 10px;
        }

        .login-card-header h2 {
            color: var(--primary-color);
            font-size: 1.35rem;
            font-weight: 700;
        }

        .login-card-header p {
            font-size: 0.85rem;
            color: #666;
            margin-top: 4px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            font-size: 0.9rem;
            color: #333;
        }

        .input-wrapper {
            position: relative;
        }

        .form-group input {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid var(--border-color);
            border-radius: 6px;
            font-size: 0.95rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            outline: none;
        }

        .form-group input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(13, 59, 102, 0.12);
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #666;
            font-size: 0.85rem;
            font-weight: 600;
            user-select: none;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 11px 18px;
            background: var(--primary-gradient);
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 0.98rem;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.1s ease, box-shadow 0.2s ease;
            box-shadow: 0 4px 10px rgba(13, 59, 102, 0.2);
            text-decoration: none;
        }

        .btn:hover {
            box-shadow: 0 6px 14px rgba(13, 59, 102, 0.3);
            transform: translateY(-1px);
        }

        .error-msg {
            color: #b71c1c;
            background-color: #fde8e8;
            border-left: 4px solid #d32f2f;
            padding: 10px 12px;
            border-radius: 4px;
            margin-bottom: 16px;
            font-size: 0.88rem;
            text-align: left;
        }

        /* Helper Box / Admin Password Lookup Trigger */
        .admin-helper-bar {
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px dashed var(--border-color);
            font-size: 0.85rem;
            color: #555;
        }

        .admin-helper-bar button {
            background: none;
            border: none;
            color: var(--primary-color);
            font-weight: 600;
            cursor: pointer;
            text-decoration: underline;
            padding: 2px 5px;
        }

        /* Result View Container */
        .result-container {
            background: white;
            padding: 28px 32px;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-color);
        }

        .letterhead {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px double var(--primary-color);
            padding-bottom: 12px;
            margin-bottom: 16px;
        }

        .letterhead .logo-box {
            width: 90px;
            height: 90px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .letterhead img.school-logo {
            max-width: 85px;
            max-height: 85px;
            object-fit: contain;
        }

        .institution-details {
            text-align: center;
            flex-grow: 1;
            padding: 0 12px;
        }

        .institution-details h2 {
            color: var(--primary-color);
            font-size: 1.3rem;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .institution-details p {
            font-size: 0.85rem;
            color: #444;
            margin-top: 2px;
        }

        .doc-title {
            text-align: center;
            font-size: 1.2rem;
            font-weight: 700;
            text-transform: uppercase;
            margin: 12px 0 6px 0;
            letter-spacing: 1px;
            color: var(--dark-color);
        }

        .doc-subtitle {
            text-align: center;
            font-size: 0.9rem;
            color: #444;
            font-weight: 600;
            margin-bottom: 16px;
        }

        .doc-subtitle::after {
            content: '';
            display: block;
            width: 140px;
            height: 2px;
            background: var(--accent-gold);
            margin: 6px auto 0 auto;
        }

        /* Alert Banners */
        .alert-banner {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 16px;
            text-align: center;
            font-size: 0.92rem;
            line-height: 1.4;
        }

        .alert-pass {
            background-color: #e8f5e9;
            color: #1b5e20;
            border: 1px solid #a5d6a7;
        }

        .alert-resit {
            background-color: #fff8e1;
            color: #b78103;
            border: 1px solid #ffe082;
        }

        .alert-repeat {
            background-color: #ffebee;
            color: #b71c1c;
            border: 1px solid #ef9a9a;
        }

        /* Bio Grid */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 18px;
            margin-bottom: 16px;
            background: #f8fafc;
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }

        .info-item span.label {
            font-weight: 600;
            color: #555;
            font-size: 0.88rem;
            display: inline-block;
            width: 130px;
        }

        .info-item span.value {
            font-weight: 700;
            color: #111;
            font-size: 0.95rem;
        }

        /* Result Table */
        .results-table {
            width: 100%;
            border-collapse: collapse;
        }

        .results-table th, .results-table td {
            border: 1px solid var(--border-color);
            padding: 10px 14px;
            text-align: center;
            font-size: 0.88rem;
        }

        .results-table th {
            background-color: #ebf2f7;
            color: var(--primary-color);
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.82rem;
            letter-spacing: 0.5px;
        }

        .results-table td.left-align {
            text-align: left;
        }

        .badge-pass {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 4px 12px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.85rem;
        }

        .badge-resit {
            background: #fff8e1;
            color: #b78103;
            padding: 4px 12px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.85rem;
        }

        .badge-repeat {
            background: #ffebee;
            color: #c62828;
            padding: 4px 12px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.85rem;
        }

        /* Summary Box */
        .summary-box {
            background: #fafafa;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 18px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        /* Signatures Section */
        .signatures-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: 25px;
            padding-top: 8px;
        }

        .sig-box {
            text-align: center;
            width: 220px;
            position: relative;
            padding-top: 30px;
        }

        .sig-overlay-img {
            position: absolute;
            bottom: -5px;
            left: 50%;
            transform: translateX(-50%);
            max-height: 70px;
            max-width: 190px;
            object-fit: contain;
            z-index: 1;
            pointer-events: none;
            opacity: 0.95;
        }

        .sig-placeholder {
            border-bottom: 1px dashed #777;
            width: 100%;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
            color: #888;
            margin-bottom: 4px;
        }

        .sig-title {
            font-size: 0.85rem;
            font-weight: 700;
            border-top: 1.5px solid #333;
            padding-top: 5px;
            color: #222;
            position: relative;
            z-index: 2;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 16px;
        }

        /* Mobile Responsive Media Queries */
        @media screen and (max-width: 768px) {
            header {
                padding: 12px 15px;
            }

            .header-content {
                flex-direction: column;
                text-align: center;
                gap: 10px;
            }

            .header-text {
                text-align: center;
            }

            .header-text h1 {
                font-size: 1.2rem;
            }

            .header-text p {
                font-size: 0.82rem;
            }

            .header-logo {
                width: 60px;
                height: 60px;
            }

            .container {
                padding: 0 12px;
                margin: 15px auto;
            }

            .login-card {
                padding: 25px 18px;
                margin: 20px auto;
                max-width: 100%;
            }

            .result-container {
                padding: 22px 15px;
            }

            .letterhead {
                flex-direction: column;
                text-align: center;
                gap: 14px;
            }

            .letterhead .logo-box {
                width: 85px;
                height: 85px;
                margin: 0 auto;
            }

            .letterhead img.school-logo {
                max-width: 85px;
                max-height: 85px;
            }

            .institution-details {
                padding: 0;
            }

            .institution-details h2 {
                font-size: 1.15rem;
            }

            .info-grid {
                grid-template-columns: 1fr;
                gap: 10px;
                padding: 14px;
            }

            .info-item span.label {
                width: 110px;
                font-size: 0.85rem;
            }

            .info-item span.value {
                font-size: 0.9rem;
            }

            .summary-box {
                grid-template-columns: 1fr;
                gap: 10px;
                padding: 14px;
            }

            .signatures-section {
                flex-direction: column;
                align-items: center;
                gap: 25px;
                margin-top: 35px;
            }

            .sig-box {
                width: 100%;
                max-width: 220px;
            }

            .actions-bar {
                flex-direction: column;
                gap: 10px;
            }
        }

        /* Actions Bar */
        .actions-bar {
            display: flex;
            gap: 15px;
            margin-top: 35px;
        }

        .btn-print {
            background: linear-gradient(135deg, #0d3b66 0%, #1e5f74 100%);
            box-shadow: 0 4px 10px rgba(13, 59, 102, 0.2);
        }

        .btn-print:hover {
            box-shadow: 0 6px 14px rgba(13, 59, 102, 0.3);
        }

        .btn-logout {
            background: linear-gradient(135deg, #424242 0%, #616161 100%);
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }

        footer {
            text-align: center;
            padding: 18px;
            background-color: #e5ebe7;
            font-size: 0.85rem;
            color: #555;
            margin-top: auto;
            border-top: 1px solid var(--border-color);
        }

        /* Admin Modal overlay */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            z-index: 999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-box {
            background: white;
            width: 100%;
            max-width: 680px;
            max-height: 85vh;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .modal-header {
            background: var(--primary-color);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            font-size: 1.1rem;
        }

        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 1.4rem;
            cursor: pointer;
        }

        .modal-body {
            padding: 20px;
            overflow-y: auto;
            flex-grow: 1;
        }

        .modal-search {
            width: 100%;
            padding: 9px 12px;
            margin-bottom: 14px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 0.9rem;
        }

        .modal-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }

        .modal-table th, .modal-table td {
            border: 1px solid #ddd;
            padding: 8px 10px;
            text-align: left;
        }

        .modal-table th {
            background: #f4f4f4;
        }

        /* PRINT STYLES */
        @media print {
            body {
                background: white;
                color: black;
            }

            header, footer, .actions-bar, .admin-helper-bar, .modal-overlay {
                display: none !important;
            }

            .container {
                max-width: 100%;
                margin: 0;
                padding: 0;
            }

            .result-container {
                box-shadow: none;
                padding: 0;
                border: none;
            }

            .alert-banner {
                border: 1px solid #000;
            }
        }
    </style>
</head>
<body>

    <!-- Header Banner with Logo -->
    <header>
        <div class="header-content">
            <img src="logo.png" alt="School Logo" class="header-logo" onerror="this.style.display='none';">
            <div class="header-text">
                <h1>Community School of Health Technology, Gusau</h1>
                <p>Department of Pharmacy Technician — Official Student Result Portal</p>
            </div>
        </div>
    </header>

    <div class="container">

        <?php if (!$logged_student): ?>
            <!-- LOGIN CARD -->
            <div class="login-card">
                <div class="login-card-header">
                    <img src="logo.png" alt="CSHT Logo" onerror="this.style.display='none';">
                    <h2>Pharmacy Technician Portal</h2>
                    <p>Enter your examination credentials to view result</p>
                </div>

                <?php if (!empty($error_msg)): ?>
                    <div class="error-msg"><?php echo htmlspecialchars($error_msg); ?></div>
                <?php endif; ?>

                <form method="POST" action="index.php">
                    <div class="form-group">
                        <label for="index_number">Index Number / Exam Number:</label>
                        <input type="text" id="index_number" name="index_number" placeholder="e.g. PCN/PT/025/COM/22" required autocomplete="off" value="<?php echo isset($_POST['index_number']) ? htmlspecialchars($_POST['index_number']) : ''; ?>">
                    </div>

                    <div class="form-group">
                        <label for="password">Password (5-Digit PIN):</label>
                        <div class="input-wrapper">
                            <input type="password" id="password" name="password" placeholder="e.g. 86172" maxlength="10" required>
                            <button type="button" class="toggle-password" onclick="togglePasswordVisibility()">SHOW</button>
                        </div>
                    </div>

                    <button type="submit" name="login_submit" class="btn">Check Result Statement</button>
                </form>
            </div>

        <?php else: ?>

            <!-- RESULT STATEMENT DISPLAY -->
            <div class="result-container">
                
                <!-- Official Letterhead Template -->
                <div class="letterhead">
                    <div class="logo-box">
                        <img src="logo.png" alt="School Logo" class="school-logo" onerror="this.style.display='none';">
                    </div>
                    <div class="institution-details">
                        <h2>Community School of Health Technology, Gusau</h2>
                        <p>No. 004 Along Gidan Dawa Road, Janyau Tagabas, Gusau, Zamfara State</p>
                        <p><strong>Department of Pharmacy Technician</strong></p>
                    </div>
                    <div class="logo-box">
                        <img src="pcn_logo.jpeg" alt="PCN Board Seal" class="school-logo" onerror="this.style.display='none';">
                    </div>
                </div>

                <div class="doc-title">Statement of Examination Result</div>
                <div class="doc-subtitle">Pharmacy Council of Nigeria (PCN) — National Pre-Certification Examination for Pharmacy Technician</div>

                <?php 
                    $remark = strtoupper($logged_student['remark']);
                    $resit_subjects = $logged_student['resit_subjects'];
                    $status_class = 'alert-pass';
                    $badge_class = 'badge-pass';

                    if ($remark === 'PASS') {
                        $status_class = 'alert-pass';
                        $badge_class = 'badge-pass';
                    } elseif (strpos($remark, 'RESIT') !== false) {
                        $status_class = 'alert-resit';
                        $badge_class = 'badge-resit';
                    } else {
                        $status_class = 'alert-repeat';
                        $badge_class = 'badge-repeat';
                    }
                ?>

                <!-- Status Banner -->
                <div class="alert-banner <?php echo $status_class; ?>">
                    <?php if ($remark === 'PASS'): ?>
                        <strong>🎉 Congratulations, <?php echo htmlspecialchars($logged_student['name']); ?>!</strong><br>
                        You have successfully passed the National Pre-Certification Examination for Pharmacy Technician.
                    <?php elseif (strpos($remark, 'RESIT') !== false): ?>
                        <strong>Notice:</strong> You are required to resit the following subject(s): <strong><?php echo htmlspecialchars($resit_subjects); ?></strong>. Please consult your Head of Department.
                    <?php else: ?>
                        <strong>Notice:</strong> Result Status: <strong>REPEAT (All Subjects)</strong>. Please consult your Head of Department regarding repeat examination registration.
                    <?php endif; ?>
                </div>

                <!-- Student Bio Information -->
                <div class="info-grid">
                    <div class="info-item">
                        <span class="label">Candidate Name:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Index Number:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['index']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Programme:</span> 
                        <span class="value">Pharmacy Technician</span>
                    </div>
                    <div class="info-item">
                        <span class="label">Examination:</span> 
                        <span class="value">2026 NPCE Board Examination</span>
                    </div>
                    <div class="info-item">
                        <span class="label">Licensing Body:</span> 
                        <span class="value">Pharmacy Council of Nigeria (PCN)</span>
                    </div>
                    <div class="info-item">
                        <span class="label">Institution:</span> 
                        <span class="value">CSHT Gusau</span>
                    </div>
                </div>

                <!-- Detailed Subject Status Table -->
                <div class="table-responsive">
                    <table class="results-table">
                        <thead>
                            <tr>
                                <th>Subject Code</th>
                                <th class="left-align">Subject Description</th>
                                <th>Subject Result / Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $sub): ?>
                                <?php 
                                    $sub_status = strtoupper($logged_student[$sub['key']] ?? 'PASS');
                                    if ($sub_status === 'PASS') {
                                        $sub_badge = 'badge-pass';
                                    } elseif ($sub_status === 'RESIT') {
                                        $sub_badge = 'badge-resit';
                                    } else {
                                        $sub_badge = 'badge-repeat';
                                    }
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($sub['code']); ?></strong></td>
                                    <td class="left-align"><?php echo htmlspecialchars($sub['title']); ?></td>
                                    <td>
                                        <span class="<?php echo $sub_badge; ?>">
                                            <?php echo htmlspecialchars($sub_status); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Summary Box -->
                <div class="summary-box">
                    <div>
                        <span style="font-weight: 600; color: #555; font-size: 0.88rem;">Overall Board Remark:</span><br>
                        <span class="<?php echo $badge_class; ?>" style="margin-top: 4px; display: inline-block;">
                            <?php echo htmlspecialchars($remark); ?>
                        </span>
                    </div>
                    <div>
                        <span style="font-weight: 600; color: #555; font-size: 0.88rem;">Outstanding Resit Subject(s):</span><br>
                        <strong style="font-size: 0.95rem; color: #111; display: inline-block; margin-top: 4px;">
                            <?php echo htmlspecialchars($resit_subjects); ?>
                        </strong>
                    </div>
                </div>

                <!-- Official Signatures Section -->
                <div class="signatures-section">
                    <div class="sig-box">
                        <div class="sig-placeholder">[ HOD Signature & Stamp ]</div>
                        <div class="sig-title">Head of Department (Pharmacy Technician)</div>
                    </div>

                    <div class="sig-box">
                        <img src="provost.png" alt="Provost Signature" class="sig-overlay-img" onerror="this.style.display='none';">
                        <div class="sig-title">Provost / Registrar</div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="actions-bar">
                    <button class="btn btn-print" onclick="window.print()">Print Official Result Statement</button>
                    <a href="index.php?action=logout" class="btn btn-logout">Logout</a>
                </div>

            </div>

        <?php endif; ?>

    </div>

    <footer>
        &copy; 2026 Community School of Health Technology, Gusau. All Rights Reserved.
    </footer>

    <script>
        function togglePasswordVisibility() {
            const pwdInput = document.getElementById('password');
            const toggleBtn = document.querySelector('.toggle-password');
            if (pwdInput.type === 'password') {
                pwdInput.type = 'text';
                toggleBtn.innerText = 'HIDE';
            } else {
                pwdInput.type = 'password';
                toggleBtn.innerText = 'SHOW';
            }
        }
    </script>
</body>
</html>
