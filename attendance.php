<?php
session_start();
require_once '../includes/functions.php';
checkRole('member');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

// --- 1. DATE LOGIC ---
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year  = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Validate
if ($month < 1 || $month > 12) { $month = (int)date('m'); }
if ($year < 2000 || $year > 2100) { $year = (int)date('Y'); }

// Navigation
$prevMonth = $month - 1; $prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }

$nextMonth = $month + 1; $nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

// --- 2. DATABASE QUERIES ---

// A. Calendar Data
$stmt = $db->prepare("
    SELECT DATE(check_in) as date, DATE_FORMAT(check_in, '%h:%i %p') as time_in 
    FROM attendance 
    WHERE user_id = :id AND MONTH(check_in) = :m AND YEAR(check_in) = :y
");
$stmt->execute(['id' => $userId, 'm' => $month, 'y' => $year]);
$calendarData = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $calendarData[$row['date']] = $row['time_in'];
}

// B. Summary Stats
$statStmt = $db->prepare("SELECT COUNT(DISTINCT DATE(check_in)) FROM attendance WHERE user_id = :id");
$statStmt->execute(['id' => $userId]);
$totalLifetime = $statStmt->fetchColumn();

// C. Sidebar Log (Last 10 entries)
$logStmt = $db->prepare("
    SELECT DATE_FORMAT(check_in, '%M %d, %Y') as date_fmt, DATE_FORMAT(check_in, '%h:%i %p') as time_fmt 
    FROM attendance 
    WHERE user_id = :id 
    ORDER BY check_in DESC LIMIT 10
");
$logStmt->execute(['id' => $userId]);
$recentLogs = $logStmt->fetchAll(PDO::FETCH_ASSOC);

// D. Full History (For Modal)
$historyStmt = $db->prepare("
    SELECT DATE_FORMAT(check_in, '%Y-%m-%d') as raw_date,
           DATE_FORMAT(check_in, '%M %d, %Y') as date_fmt, 
           DATE_FORMAT(check_in, '%h:%i %p') as time_fmt 
    FROM attendance 
    WHERE user_id = :id 
    ORDER BY check_in DESC
");
$historyStmt->execute(['id' => $userId]);
$fullHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

// Helpers
$monthName = date('F', mktime(0, 0, 0, $month, 10));
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$firstDayOfWeek = (int)date('w', strtotime("$year-$month-01"));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance | Gymbura</title>
    
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    
    <style>
        :root {
            --bg-page: #F9F9F7;        /* Light Beige */
            --bg-surface: #FFFFFF;     /* White */
            --brand-maroon: #6A3336;   /* Logo Maroon */
            --brand-dark: #2C2C2C;     /* Dark Grey Text */
            --border-subtle: #EAEaea;
        }

        body {
            background-color: var(--bg-page);
            color: var(--brand-dark);
            font-family: 'Segoe UI', sans-serif;
            min-height: 100vh;
        }

        /* --- NAVBAR STYLING --- */
        .navbar {
            background-color: var(--bg-surface);
            border-bottom: 1px solid var(--border-subtle);
            padding: 0.8rem 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        }
        
        .navbar-brand {
            font-weight: 700;
            color: var(--brand-dark);
            letter-spacing: 0.5px;
        }
        
        .nav-link {
            color: #666 !important;
            font-weight: 500;
            margin: 0 5px;
            transition: 0.2s;
            position: relative;
        }
        
        .nav-link:hover {
            color: var(--brand-maroon) !important;
        }
        
        /* Active Link Style */
        .nav-link.active {
            color: var(--brand-maroon) !important;
            font-weight: 700;
        }
        .nav-link.active::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0; right: 0;
            height: 2px;
            background-color: var(--brand-maroon);
        }

        .btn-logout {
            border: 1px solid var(--border-subtle);
            padding: 5px 15px;
            border-radius: 4px;
            color: var(--brand-dark);
            text-decoration: none;
            font-size: 0.9rem;
            transition: 0.2s;
        }
        .btn-logout:hover {
            background-color: var(--brand-dark);
            color: white;
        }

        /* --- CALENDAR STYLING --- */
        .calendar-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            overflow: hidden;
        }
        
        .calendar-controls {
            padding: 20px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-calendar {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }
        .table-calendar th {
            text-align: center;
            font-size: 0.8rem;
            text-transform: uppercase;
            color: var(--brand-maroon);
            padding: 15px 0;
            background: #fafafa;
            border-bottom: 1px solid var(--border-subtle);
        }
        .table-calendar td {
            height: 100px;
            border-right: 1px solid var(--border-subtle);
            border-bottom: 1px solid var(--border-subtle);
            vertical-align: top;
            padding: 8px;
        }
        .table-calendar td:hover { background-color: #fdfdfd; }

        .day-num { font-size: 0.9rem; font-weight: 600; color: #999; }
        
        .is-today { background-color: rgba(106, 51, 54, 0.03) !important; }
        .is-today .day-num { color: var(--brand-maroon); font-weight: 800; }

        .check-in-badge {
            display: block;
            margin-top: 8px;
            background-color: var(--brand-maroon);
            color: white;
            font-size: 0.7rem;
            padding: 3px 6px;
            border-radius: 4px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(106, 51, 54, 0.2);
        }

        /* --- SIDEBAR HISTORY --- */
        .history-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 8px;
            padding: 20px;
        }
        
        .history-feed {
            border-left: 2px solid #eee;
            margin-left: 10px;
            padding-left: 20px;
        }
        .feed-item {
            position: relative;
            margin-bottom: 25px;
        }
        .feed-item::before {
            content: '';
            position: absolute;
            left: -26px;
            top: 5px;
            width: 10px;
            height: 10px;
            background: var(--brand-maroon);
            border-radius: 50%;
            border: 2px solid white;
            box-shadow: 0 0 0 1px #eee;
        }
        .feed-date { font-weight: 700; font-size: 0.95rem; display: block; }
        .feed-time { color: #666; font-size: 0.85rem; }

        /* --- BUTTONS --- */
        .btn-nav {
            border: 1px solid var(--border-subtle);
            background: white;
            color: var(--brand-dark);
            width: 30px; height: 30px;
            border-radius: 4px;
            display: flex; align-items: center; justify-content: center;
            text-decoration: none;
        }
        .btn-nav:hover { border-color: var(--brand-maroon); color: var(--brand-maroon); }
        
        .btn-jump {
            font-size: 0.85rem;
            color: var(--brand-maroon);
            text-decoration: none;
            border: 1px solid var(--brand-maroon);
            padding: 5px 12px;
            border-radius: 4px;
            transition: 0.2s;
        }
        .btn-jump:hover { background: var(--brand-maroon); color: white; }
    </style>
</head>
<body>

    <!-- NAVIGATION BAR -->
    <nav class="navbar navbar-expand-lg sticky-top">
        <div class="container">
            <!-- Logo -->
            <a class="navbar-brand d-flex align-items-center gap-2" href="dashboard.php">
                <img src="../assets/img/logo.jpg" alt="Logo" style="height: 65px;">
                <span style="color: var(--brand-maroon);">GYMBURA</span>
            </a>

            <!-- Mobile Toggle -->
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#gymburaNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- Links -->
            <div class="collapse navbar-collapse" id="gymburaNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item">
                        <a class="nav-link" href="goals.php">Goals</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="attendance.php">Attendance</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="notifications.php">Notifications</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="home.php">Dashboard</a>
                    </li>
                    <li class="nav-item ms-lg-3 mt-2 mt-lg-0">
                        <a href="logout.php" class="btn-logout">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- PAGE CONTENT -->
    <div class="container py-5">
        
        <!-- Header Section -->
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <h2 class="fw-bold mb-1">Attendance Record</h2>
                <p class="text-muted mb-0">Track your progress and consistency.</p>
            </div>
        </div>

        <div class="row g-4">
            
            <!-- Left: Calendar (Main View) -->
            <div class="col-lg-8">
                <div class="calendar-card">
                    <div class="calendar-controls">
                        <a href="?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" class="btn-nav"><i class="bi bi-chevron-left"></i></a>
                        <h5 class="mb-0 fw-bold"><?php echo $monthName; ?> <span class="fw-normal text-muted"><?php echo $year; ?></span></h5>
                        <a href="?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" class="btn-nav"><i class="bi bi-chevron-right"></i></a>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table-calendar">
                            <thead>
                                <tr><th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <?php
                                    for ($i = 0; $i < $firstDayOfWeek; $i++) echo '<td></td>';

                                    for ($day = 1; $day <= $daysInMonth; $day++) {
                                        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                        $isToday = ($dateStr == date('Y-m-d')) ? 'is-today' : '';
                                        $isPresent = array_key_exists($dateStr, $calendarData);
                                        
                                        echo "<td class='$isToday'>";
                                        echo "<span class='day-num'>$day</span>";
                                        
                                        if ($isPresent) {
                                            echo "<span class='check-in-badge' data-bs-toggle='tooltip' title='In: ".$calendarData[$dateStr]."'>Present</span>";
                                        }
                                        echo "</td>";

                                        if (($day + $firstDayOfWeek) % 7 == 0) echo '</tr><tr>';
                                    }

                                    $remaining = 7 - (($daysInMonth + $firstDayOfWeek) % 7);
                                    if ($remaining < 7) {
                                        for ($i = 0; $i < $remaining; $i++) echo '<td></td>';
                                    }
                                    ?>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right: Activity History -->
            <div class="col-lg-4">
                <div class="history-card h-100">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0">Activity Log</h5>
                        <span class="badge bg-light text-dark border"><?php echo $totalLifetime; ?> Total Visits</span>
                    </div>

                    <div class="history-feed">
                        <?php if (count($recentLogs) > 0): ?>
                            <?php foreach ($recentLogs as $log): ?>
                                <div class="feed-item">
                                    <span class="feed-date"><?php echo $log['date_fmt']; ?></span>
                                    <span class="feed-time">Checked in at <?php echo $log['time_fmt']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small">No recent activity.</p>
                        <?php endif; ?>
                    </div>

                    <div class="mt-4 pt-3 border-top text-center">
                        <button class="btn btn-sm btn-outline-secondary w-100" data-bs-toggle="modal" data-bs-target="#historyModal">
                            View Full History
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Full History Modal -->
    <div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">All Check-ins</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <table class="table table-striped mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-3">Date</th>
                                <th class="text-end pe-3">Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fullHistory as $history): ?>
                            <tr>
                                <td class="ps-3"><?php echo $history['date_fmt']; ?></td>
                                <td class="text-end pe-3 text-muted"><?php echo $history['time_fmt']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]')
        const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl))
    </script>
</body>
</html>