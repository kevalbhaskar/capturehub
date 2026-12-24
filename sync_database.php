<?php
/**
 * CaptureHub - Database Sync Utility
 * Keeps Online (Wasmer Cloud DB) and Offline (Local XAMPP MySQL) in perfect sync.
 * Can be run via Web Browser or CLI.
 */

set_time_limit(300);
ini_set('memory_limit', '512M');

$cloud_config = [
    'host' => getenv('DB_HOST') ?: '',
    'user' => getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: ''),
    'pass' => getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''),
    'db'   => getenv('DB_NAME') ?: 'capturehub',
    'port' => getenv('DB_PORT') ? (int)getenv('DB_PORT') : 3306
];

$local_config = [
    'host' => getenv('LOCAL_DB_HOST') ?: 'localhost',
    'user' => getenv('LOCAL_DB_USER') ?: 'root',
    'pass' => getenv('LOCAL_DB_PASS') !== false ? getenv('LOCAL_DB_PASS') : '',
    'db'   => getenv('LOCAL_DB_NAME') ?: 'capturehub',
    'port' => getenv('LOCAL_DB_PORT') ? (int)getenv('LOCAL_DB_PORT') : 3306
];

function get_db_conn($cfg) {
    try {
        $c = @mysqli_connect($cfg['host'], $cfg['user'], $cfg['pass'], '', $cfg['port']);
        if ($c) {
            mysqli_set_charset($c, "utf8mb4");
            mysqli_query($c, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
            @mysqli_query($c, "CREATE DATABASE IF NOT EXISTS `{$cfg['db']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            mysqli_select_db($c, $cfg['db']);
        }
        return $c;
    } catch (Throwable $e) {
        return null;
    }
}

function get_table_counts($conn) {
    $counts = [];
    if (!$conn) return $counts;
    $res = @mysqli_query($conn, "SHOW TABLES");
    if ($res) {
        while ($row = mysqli_fetch_row($res)) {
            $t = $row[0];
            $cr = @mysqli_query($conn, "SELECT COUNT(*) FROM `$t`");
            $counts[$t] = $cr ? (int)mysqli_fetch_row($cr)[0] : 0;
        }
    }
    ksort($counts);
    return $counts;
}

function sync_databases($src_cfg, $dst_cfg, &$logs) {
    $src = get_db_conn($src_cfg);
    if (!$src) {
        $logs[] = ["type" => "error", "msg" => "Failed to connect to source database ({$src_cfg['host']})!"];
        return false;
    }

    $dst = get_db_conn($dst_cfg);
    if (!$dst) {
        $logs[] = ["type" => "error", "msg" => "Failed to connect to destination database ({$dst_cfg['host']})!"];
        return false;
    }

    mysqli_query($dst, "SET FOREIGN_KEY_CHECKS = 0");

    $tables_res = mysqli_query($src, "SHOW TABLES");
    $tables = [];
    while ($row = mysqli_fetch_row($tables_res)) {
        $tables[] = $row[0];
    }

    if (empty($tables)) {
        $logs[] = ["type" => "error", "msg" => "Source database has no tables to copy!"];
        return false;
    }

    $full_dump = "-- CaptureHub Database Export\n-- Synced: " . date('Y-m-d H:i:s') . "\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $t) {
        $cr_res = mysqli_query($src, "SHOW CREATE TABLE `$t`");
        if (!$cr_res) continue;
        $cr_sql = mysqli_fetch_row($cr_res)[1];

        $full_dump .= "DROP TABLE IF EXISTS `$t`;\n$cr_sql;\n\n";

        mysqli_query($dst, "DROP TABLE IF EXISTS `$t`");
        if (!mysqli_query($dst, $cr_sql)) {
            $logs[] = ["type" => "error", "msg" => "Failed creating table `$t`: " . mysqli_error($dst)];
            continue;
        }

        $rows_res = mysqli_query($src, "SELECT * FROM `$t`");
        $num_rows = mysqli_num_rows($rows_res);

        if ($num_rows > 0) {
            $fields_info = mysqli_fetch_fields($rows_res);
            $field_names = [];
            foreach ($fields_info as $fi) {
                $field_names[] = "`" . $fi->name . "`";
            }
            $fields_str = implode(", ", $field_names);

            $batch = [];
            $batch_size = 50;

            while ($r = mysqli_fetch_assoc($rows_res)) {
                $vals = [];
                foreach ($r as $k => $v) {
                    $vals[] = ($v === null) ? "NULL" : "'" . mysqli_real_escape_string($dst, $v) . "'";
                }
                $batch[] = "(" . implode(", ", $vals) . ")";

                if (count($batch) >= $batch_size) {
                    $ins = "INSERT INTO `$t` ($fields_str) VALUES " . implode(", ", $batch);
                    mysqli_query($dst, $ins);
                    $full_dump .= $ins . ";\n";
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                $ins = "INSERT INTO `$t` ($fields_str) VALUES " . implode(", ", $batch);
                mysqli_query($dst, $ins);
                $full_dump .= $ins . ";\n";
            }
        }

        $full_dump .= "\n";
        $logs[] = ["type" => "success", "msg" => "Table `$t` synchronized successfully ($num_rows rows)."];
    }

    mysqli_query($dst, "SET FOREIGN_KEY_CHECKS = 1");
    $full_dump .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    @file_put_contents(__DIR__ . '/capturehub_database.sql', $full_dump);
    return true;
}

$action = $_REQUEST['action'] ?? ($argv[1] ?? 'status');
$logs = [];
$success_msg = "";
$error_msg = "";

if ($action === 'cloud_to_local') {
    if (sync_databases($cloud_config, $local_config, $logs)) {
        $success_msg = "Successfully synchronized ONLINE database to OFFLINE (Local XAMPP)!";
    } else {
        $error_msg = "Database sync failed. Check log details below.";
    }
} elseif ($action === 'local_to_cloud') {
    if (sync_databases($local_config, $cloud_config, $logs)) {
        $success_msg = "Successfully pushed LOCAL database to ONLINE (Wasmer Cloud)!";
    } else {
        $error_msg = "Database sync failed. Check log details below.";
    }
}

// Fetch current counts
$local_conn = get_db_conn($local_config);
$cloud_conn = get_db_conn($cloud_config);

$local_counts = get_table_counts($local_conn);
$cloud_counts = get_table_counts($cloud_conn);

$all_table_keys = array_unique(array_merge(array_keys($local_counts), array_keys($cloud_counts)));
sort($all_table_keys);

if (php_sapi_name() === 'cli') {
    echo "=== CAPTUREHUB DATABASE SYNC CLI ===\n\n";
    if ($success_msg) echo "[SUCCESS] $success_msg\n";
    if ($error_msg) echo "[ERROR] $error_msg\n";
    echo "\nTABLE STATUS:\n";
    printf("%-20s | %-12s | %-12s | %-8s\n", "Table", "Local XAMPP", "Online Cloud", "Status");
    echo str_repeat("-", 60) . "\n";
    foreach ($all_table_keys as $t) {
        $lc = $local_counts[$t] ?? 'N/A';
        $cc = $cloud_counts[$t] ?? 'N/A';
        $st = ($lc === $cc) ? "IN SYNC" : "DIFF";
        printf("%-20s | %-12s | %-12s | %-8s\n", $t, $lc . ' rows', $cc . ' rows', $st);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CaptureHub | Database Sync Utility</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200">
    <style>
        :root {
            --bg-page: #0a0a0c;
            --bg-card: #141419;
            --border: rgba(255, 255, 255, 0.08);
            --text-main: #f3f4f6;
            --text-muted: #9ca3af;
            --accent: #3b82f6;
            --accent-hover: #2563eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-page);
            color: var(--text-main);
            margin: 0;
            padding: 40px 20px;
            display: flex;
            justify-content: center;
        }
        .container {
            width: 100%;
            max-width: 900px;
        }
        .header {
            margin-bottom: 30px;
            text-align: center;
        }
        .header h1 {
            font-size: 28px;
            font-weight: 800;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }
        .header p {
            color: var(--text-muted);
            margin: 0;
            font-size: 15px;
        }
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
        }
        .actions-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 24px;
        }
        @media (max-width: 600px) {
            .actions-grid { grid-template-columns: 1fr; }
        }
        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 16px 20px;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s ease;
            border: none;
        }
        .btn-primary {
            background: var(--accent);
            color: #fff;
        }
        .btn-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
        }
        .btn-outline {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border);
            color: var(--text-main);
        }
        .btn-outline:hover {
            background: rgba(255, 255, 255, 0.08);
            transform: translateY(-2px);
        }
        .table-responsive {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 14px;
        }
        th, td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
        }
        th {
            color: var(--text-muted);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.5px;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }
        .badge-success { background: rgba(16, 185, 129, 0.15); color: #34d399; }
        .badge-warning { background: rgba(245, 158, 11, 0.15); color: #fbbf24; }
        .alert {
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            font-weight: 600;
        }
        .alert-success { background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; color: #6ee7b7; }
        .alert-error { background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; }
        .log-list {
            max-height: 200px;
            overflow-y: auto;
            background: #08080a;
            border-radius: 8px;
            padding: 12px 16px;
            font-family: monospace;
            font-size: 12px;
        }
        .log-item { margin-bottom: 6px; }
        .log-item.success { color: #34d399; }
        .log-item.error { color: #f87171; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><span class="material-symbols-outlined" style="font-size: 32px; color: var(--accent);">sync</span> CaptureHub Database Sync</h1>
            <p>Easily synchronize your Offline (Local XAMPP) and Online (Wasmer Cloud) databases</p>
        </div>

        <?php if ($success_msg): ?>
            <div class="alert alert-success">
                <span class="material-symbols-outlined">check_circle</span>
                <?= htmlspecialchars($success_msg) ?>
            </div>
        <?php endif; ?>

        <?php if ($error_msg): ?>
            <div class="alert alert-error">
                <span class="material-symbols-outlined">error</span>
                <?= htmlspecialchars($error_msg) ?>
            </div>
        <?php endif; ?>

        <div class="actions-grid">
            <a href="?action=cloud_to_local" class="btn btn-primary" onclick="return confirm('Copy all data from ONLINE Cloud DB to OFFLINE Local MySQL? This will update your local tables with live online data.')">
                <span class="material-symbols-outlined">cloud_download</span>
                Pull Online &rarr; Offline Local
            </a>
            <a href="?action=local_to_cloud" class="btn btn-outline" onclick="return confirm('Push all data from OFFLINE Local MySQL to ONLINE Cloud DB? WARNING: This overwrites online data with your local data.')">
                <span class="material-symbols-outlined">cloud_upload</span>
                Push Offline Local &rarr; Online
            </a>
        </div>

        <?php if (!empty($logs)): ?>
            <div class="card">
                <h3 style="margin-top: 0; margin-bottom: 12px; font-size: 16px;">Sync Operation Logs</h3>
                <div class="log-list">
                    <?php foreach ($logs as $l): ?>
                        <div class="log-item <?= $l['type'] ?>"><?= htmlspecialchars($l['msg']) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; font-size: 18px;">Comparison & Status</h3>
                <a href="sync_database.php" style="color: var(--text-muted); font-size: 13px; text-decoration: none; display: flex; align-items: center; gap: 4px;">
                    <span class="material-symbols-outlined" style="font-size: 16px;">refresh</span> Refresh
                </a>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Table Name</th>
                            <th>Offline Local (XAMPP)</th>
                            <th>Online Cloud (Wasmer)</th>
                            <th>Sync Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_table_keys as $t): ?>
                            <?php 
                                $lc = $local_counts[$t] ?? null;
                                $cc = $cloud_counts[$t] ?? null;
                                $is_synced = ($lc !== null && $cc !== null && $lc === $cc);
                            ?>
                            <tr>
                                <td style="font-weight: 600;"><code><?= htmlspecialchars($t) ?></code></td>
                                <td><?= $lc !== null ? $lc . ' rows' : '<span style="color: var(--danger)">Missing</span>' ?></td>
                                <td><?= $cc !== null ? $cc . ' rows' : '<span style="color: var(--danger)">Missing</span>' ?></td>
                                <td>
                                    <?php if ($is_synced): ?>
                                        <span class="badge badge-success"><span class="material-symbols-outlined" style="font-size: 14px;">check</span> In Sync</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning"><span class="material-symbols-outlined" style="font-size: 14px;">warning</span> Difference</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div style="text-align: center; color: var(--text-muted); font-size: 13px; margin-top: 20px;">
            CaptureHub &bull; Local URL: <code>http://localhost:8080/capturehub/</code> &bull; Online URL: <code>https://capturehub.wasmer.app</code>
        </div>
    </div>
</body>
</html>
