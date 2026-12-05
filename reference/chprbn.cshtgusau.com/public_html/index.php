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
                    'gender'         => trim($data[3] ?? ''),
                    'cadre'          => trim($data[4] ?? ''),
                    'year'           => trim($data[5] ?? ''),
                    'p1'             => trim($data[6] ?? ''),
                    'p2'             => trim($data[7] ?? ''),
                    'p3'             => trim($data[8] ?? ''),
                    'sub_total'      => trim($data[9] ?? ''),
                    'sub_total_pct'  => trim($data[10] ?? ''),
                    'pe'             => trim($data[11] ?? ''),
                    'pe_pct'         => trim($data[12] ?? ''),
                    'pa'             => trim($data[13] ?? ''),
                    'pa_pct'         => trim($data[14] ?? ''),
                    'total_pct'      => trim($data[15] ?? ''),
                    'refer'          => trim($data[16] ?? ''),
                    'remark'         => trim($data[17] ?? ''),
                    'attempt'        => trim($data[18] ?? '')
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community School of Health Technology, Gusau - Student Result Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0b5030;
            --primary-gradient: linear-gradient(135deg, #0b5030 0%, #15794a 100%);
            --accent-color: #d4af37;
            --accent-light: #fff8e1;
            --dark-color: #1a231e;
            --light-bg: #f3f6f4;
            --card-shadow: 0 10px 25px rgba(0,0,0,0.08);
            --border-color: #dbe4df;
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
            border-bottom: 4px solid var(--accent-color);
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
            box-shadow: 0 0 0 3px rgba(11, 80, 48, 0.12);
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
            box-shadow: 0 4px 10px rgba(11, 80, 48, 0.2);
            text-decoration: none;
        }

        .btn:hover {
            box-shadow: 0 6px 14px rgba(11, 80, 48, 0.3);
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
            background: var(--accent-color);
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

        .alert-repeat {
            background-color: #ffebee;
            color: #b71c1c;
            border: 1px solid #ef9a9a;
        }

        .alert-carryover {
            background-color: #fff8e1;
            color: #b78103;
            border: 1px solid #ffe082;
        }

        /* Bio Grid */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 18px;
            margin-bottom: 16px;
            background: #fbfdfc;
            padding: 14px 16px;
            border: 1px solid #e2ece7;
            border-radius: 8px;
        }

        .info-item span.label {
            font-weight: 600;
            color: #555;
            font-size: 0.88rem;
            display: inline-block;
            width: 125px;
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
            padding: 9px 12px;
            text-align: center;
            font-size: 0.88rem;
        }

        .results-table th {
            background-color: #edf3f0;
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
            padding: 4px 10px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.85rem;
        }

        .badge-refer {
            background: #fff8e1;
            color: #b78103;
            padding: 4px 10px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.85rem;
        }

        .badge-fail {
            background: #ffebee;
            color: #c62828;
            padding: 4px 10px;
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
            grid-template-columns: 1fr 1fr 1fr;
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

        @media screen and (max-width: 480px) {
            .results-table th, .results-table td {
                padding: 8px 6px;
                font-size: 0.8rem;
            }
        }

        /* Actions Bar */
        .actions-bar {
            display: flex;
            gap: 15px;
            margin-top: 35px;
        }

        .btn-print {
            background: linear-gradient(135deg, #1565c0 0%, #1e88e5 100%);
            box-shadow: 0 4px 10px rgba(21, 101, 192, 0.2);
        }

        .btn-print:hover {
            box-shadow: 0 6px 14px rgba(21, 101, 192, 0.3);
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
                <p>Department of Community Health — Official Student Result Portal</p>
            </div>
        </div>
    </header>

    <div class="container">

        <?php if (!$logged_student): ?>
            <!-- LOGIN CARD -->
            <div class="login-card">
                <div class="login-card-header">
                    <img src="logo.png" alt="CSHT Logo" onerror="this.style.display='none';">
                    <h2>Student Result Portal</h2>
                    <p>Enter your examination credentials to view result</p>
                </div>

                <?php if (!empty($error_msg)): ?>
                    <div class="error-msg"><?php echo htmlspecialchars($error_msg); ?></div>
                <?php endif; ?>

                <form method="POST" action="index.php">
                    <div class="form-group">
                        <label for="index_number">Index Number / Exam Number:</label>
                        <input type="text" id="index_number" name="index_number" placeholder="e.g. B/130/074/24" required autocomplete="off" value="<?php echo isset($_POST['index_number']) ? htmlspecialchars($_POST['index_number']) : ''; ?>">
                    </div>

                    <div class="form-group">
                        <label for="password">Password (5-Digit PIN):</label>
                        <div class="input-wrapper">
                            <input type="password" id="password" name="password" placeholder="e.g. 93810" maxlength="10" required>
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
                        <p><strong>Department of Community Health</strong></p>
                    </div>
                    <div class="logo-box">
                        <img src="chprbn_logo.png" alt="CHPRBN Board Seal" class="school-logo" onerror="this.style.display='none';">
                    </div>
                </div>

                <div class="doc-title">Statement of Examination Result</div>
                <div class="doc-subtitle">Community Health Practitioners Registration Board of Nigeria (CHPRBN)</div>

                <?php 
                    $remark = $logged_student['remark'];
                    $refer = $logged_student['refer'];
                    $status_class = 'alert-pass';
                    $badge_class = 'badge-pass';
                    $is_pass = false;

                    if (in_array(strtoupper($remark), ['PASS', 'CREDIT', 'DISTINCTION'])) {
                        $status_class = 'alert-pass';
                        $badge_class = 'badge-pass';
                        $is_pass = true;
                    } elseif (strcasecmp($remark, 'Refer') === 0) {
                        $status_class = 'alert-carryover';
                        $badge_class = 'badge-refer';
                    } else {
                        $status_class = 'alert-repeat';
                        $badge_class = 'badge-fail';
                    }
                ?>

                <!-- Status Banner -->
                <div class="alert-banner <?php echo $status_class; ?>">
                    <?php if ($is_pass): ?>
                        <strong>🎉 Congratulations, <?php echo htmlspecialchars($logged_student['name']); ?>!</strong><br>
                        You have successfully passed the Community Health Extension Worker (CHEW) Board Examination with <strong><?php echo htmlspecialchars($remark); ?></strong>.
                    <?php elseif (strcasecmp($remark, 'Refer') === 0): ?>
                        <strong>Notice:</strong> You have refer requirements in paper(s): <strong><?php echo htmlspecialchars($refer); ?></strong>. Please consult your Head of Department.
                    <?php else: ?>
                        <strong>Notice:</strong> Result Status: <strong>FAIL (All Papers)</strong>. Please consult the Head of Department regarding repeat requirements.
                    <?php endif; ?>
                </div>

                <!-- Student Bio Information -->
                <div class="info-grid">
                    <div class="info-item">
                        <span class="label">Student Name:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Exam Number:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['index']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Gender:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['gender']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Cadre / Program:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['cadre']); ?> (Community Health Extension Worker)</span>
                    </div>
                    <div class="info-item">
                        <span class="label">Exam Year:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['year']); ?> Board Examination</span>
                    </div>
                    <div class="info-item">
                        <span class="label">No. of Attempt:</span> 
                        <span class="value"><?php echo htmlspecialchars($logged_student['attempt']); ?></span>
                    </div>
                </div>

                <!-- Detailed Subject Scores Table -->
                <div class="table-responsive">
                    <table class="results-table">
                        <thead>
                            <tr>
                                <th class="left-align">Paper / Assessment Component</th>
                                <th>Score / Marks Obtained</th>
                                <th>Percentage / Weight</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="left-align"><strong>P1 — Theory Paper 1</strong></td>
                                <td><?php echo htmlspecialchars($logged_student['p1']); ?> / 100</td>
                                <td>-</td>
                            </tr>
                            <tr>
                                <td class="left-align"><strong>P2 — Theory Paper 2</strong></td>
                                <td><?php echo htmlspecialchars($logged_student['p2']); ?> / 100</td>
                                <td>-</td>
                            </tr>
                            <tr>
                                <td class="left-align"><strong>P3 — Theory Paper 3</strong></td>
                                <td><?php echo htmlspecialchars($logged_student['p3']); ?> / 100</td>
                                <td>-</td>
                            </tr>
                            <tr style="background-color: #f7faf8; font-weight: 600;">
                                <td class="left-align"><strong>Sub Total (Theory Papers 1-3)</strong></td>
                                <td><strong><?php echo htmlspecialchars($logged_student['sub_total']); ?> / 300</strong></td>
                                <td><strong><?php echo htmlspecialchars($logged_student['sub_total_pct']); ?>%</strong></td>
                            </tr>
                            <tr>
                                <td class="left-align"><strong>PE — Practical Examination</strong></td>
                                <td><?php echo htmlspecialchars($logged_student['pe']); ?> / 100</td>
                                <td><?php echo htmlspecialchars($logged_student['pe_pct']); ?>%</td>
                            </tr>
                            <tr>
                                <td class="left-align"><strong>PA — Continuous Assessment</strong></td>
                                <td><?php echo htmlspecialchars($logged_student['pa']); ?> / 10</td>
                                <td><?php echo htmlspecialchars($logged_student['pa_pct']); ?>%</td>
                            </tr>
                            <tr style="background-color: #edf3f0; font-size: 0.95rem;">
                                <td class="left-align"><strong>TOTAL FINAL PERCENTAGE</strong></td>
                                <td>-</td>
                                <td><strong style="color: var(--primary-color); font-size: 1.05rem;"><?php echo htmlspecialchars($logged_student['total_pct']); ?>%</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Summary Box -->
                <div class="summary-box">
                    <div>
                        <span style="font-weight: 600; color: #555; font-size: 0.88rem;">Overall Status / Grade:</span><br>
                        <span class="<?php echo $badge_class; ?>" style="margin-top: 4px; display: inline-block;">
                            <?php echo htmlspecialchars(strtoupper($remark)); ?>
                        </span>
                    </div>
                    <div>
                        <span style="font-weight: 600; color: #555; font-size: 0.88rem;">Refer Paper(s):</span><br>
                        <strong style="font-size: 0.95rem; color: #111; display: inline-block; margin-top: 4px;">
                            <?php echo !empty($refer) ? htmlspecialchars($refer) : 'None'; ?>
                        </strong>
                    </div>
                    <div>
                        <span style="font-weight: 600; color: #555; font-size: 0.88rem;">Total Score %:</span><br>
                        <strong style="font-size: 1.05rem; color: var(--primary-color); display: inline-block; margin-top: 4px;">
                            <?php echo htmlspecialchars($logged_student['total_pct']); ?>%
                        </strong>
                    </div>
                </div>

                <!-- Official Signatures Section -->
                <div class="signatures-section">
                    <div class="sig-box">
                        <div class="sig-placeholder">[ HOD Signature & Stamp ]</div>
                        <div class="sig-title">Head of Department (Community Health)</div>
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

    <!-- Admin Password Lookup Modal -->
    <div id="adminModal" class="modal-overlay">
        <div class="modal-box">
            <div class="modal-header">
                <h3>Student Password / PIN Lookup (Admin)</h3>
                <button class="modal-close" onclick="closeAdminModal()">&times;</button>
            </div>
            <div class="modal-body">
                <input type="text" id="modalSearchInput" class="modal-search" placeholder="Search by Exam Number or Name..." onkeyup="filterAdminTable()">
                <table class="modal-table">
                    <thead>
                        <tr>
                            <th>S/N</th>
                            <th>Exam Number</th>
                            <th>Student Name</th>
                            <th>Password (PIN)</th>
                        </tr>
                    </thead>
                    <tbody id="adminTableBody">
                        <?php 
                            $all_passwords = loadAllPasswordRecords($passwords_csv_path);
                            foreach ($all_passwords as $rec):
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($rec['sn']); ?></td>
                                <td><strong><?php echo htmlspecialchars($rec['index']); ?></strong></td>
                                <td><?php echo htmlspecialchars($rec['name']); ?></td>
                                <td><code style="background: #eee; padding: 2px 6px; border-radius: 4px; font-weight: 700; color: #b71c1c;"><?php echo htmlspecialchars($rec['password']); ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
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

        function openAdminModal() {
            document.getElementById('adminModal').style.display = 'flex';
        }

        function closeAdminModal() {
            document.getElementById('adminModal').style.display = 'none';
        }

        function filterAdminTable() {
            const query = document.getElementById('modalSearchInput').value.toLowerCase();
            const rows = document.querySelectorAll('#adminTableBody tr');
            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        }
    </script>
</body>
</html>
