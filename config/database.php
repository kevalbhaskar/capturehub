<?php

$host     = getenv('DB_HOST') ?: "localhost";
$username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: "root");
$password = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD')
          : (getenv('DB_PASS') !== false ? getenv('DB_PASS') : "");
$database = getenv('DB_NAME') ?: "capturehub";
$port     = getenv('DB_PORT') ? (int)getenv('DB_PORT') : 3306;

$conn = null;
try {
    $conn = mysqli_connect($host, $username, $password, $database, $port);
} catch (Throwable $e) {
    $conn = null;
}
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

// Auto-patch schema for quotation workflow if missing
$chk_q = @mysqli_query($conn, "SHOW COLUMNS FROM bookings LIKE 'customer_budget'");
if ($chk_q && mysqli_num_rows($chk_q) === 0) {
    @mysqli_query($conn, "ALTER TABLE bookings ADD COLUMN customer_budget DECIMAL(10,2) DEFAULT NULL AFTER message, ADD COLUMN work_description TEXT DEFAULT NULL AFTER customer_budget, ADD COLUMN final_price DECIMAL(10,2) DEFAULT NULL AFTER work_description");
    @mysqli_query($conn, "ALTER TABLE bookings MODIFY COLUMN status ENUM('pending', 'quote_sent', 'accepted', 'rejected', 'completed', 'cancelled') NOT NULL DEFAULT 'pending'");
}

// Auto-patch foreign key constraint on bookings.service_id to ON DELETE CASCADE
$chk_fk_rule = @mysqli_query($conn, "
    SELECT DELETE_RULE 
    FROM information_schema.REFERENTIAL_CONSTRAINTS 
    WHERE TABLE_NAME = 'bookings' AND CONSTRAINT_NAME = 'bookings_ibfk_3' AND CONSTRAINT_SCHEMA = DATABASE()
");
if ($chk_fk_rule && $fk_row = mysqli_fetch_assoc($chk_fk_rule)) {
    if ($fk_row['DELETE_RULE'] !== 'CASCADE') {
        @mysqli_query($conn, "ALTER TABLE bookings DROP FOREIGN KEY bookings_ibfk_3");
        @mysqli_query($conn, "ALTER TABLE bookings ADD CONSTRAINT bookings_ibfk_3 FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE");
    }
}

// Auto-patch schema for password_resets table if missing
$chk_pr = @mysqli_query($conn, "SHOW TABLES LIKE 'password_resets'");
if ($chk_pr && mysqli_num_rows($chk_pr) === 0) {
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `password_resets` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `email` VARCHAR(150) NOT NULL,
      `token` VARCHAR(64) NOT NULL,
      `expires_at` DATETIME NOT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX (`email`),
      INDEX (`token`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// Ensure upload directory tree exists and seed baseline assets if volume is empty
$base_uploads_root = dirname(__DIR__) . '/uploads';
$seed_uploads_root = dirname(__DIR__) . '/seed_uploads';

$upload_subdirs = [
    '',
    '/categories',
    '/profiles',
    '/services',
    '/services/videos',
    '/services/portfolio',
    '/qr',
    '/mail_logs'
];
foreach ($upload_subdirs as $sdir) {
    $dir_path = $base_uploads_root . $sdir;
    if (!is_dir($dir_path)) {
        @mkdir($dir_path, 0777, true);
    }
}

if (is_dir($seed_uploads_root)) {
    $seed_targets = [
        'categories',
        'profiles',
        'services'
    ];
    foreach ($seed_targets as $st) {
        $dest = $base_uploads_root . '/' . $st;
        $src = $seed_uploads_root . '/' . $st;
        if (is_dir($src) && is_dir($dest)) {
            $files_src = @scandir($src);
            if ($files_src) {
                foreach ($files_src as $sf) {
                    if ($sf !== '.' && $sf !== '..' && is_file($src . '/' . $sf)) {
                        if (!file_exists($dest . '/' . $sf)) {
                            @copy($src . '/' . $sf, $dest . '/' . $sf);
                        }
                    }
                }
            }
        }
    }

    // Seed videos if missing
    $videos_dest = $base_uploads_root . '/services/videos';
    $sample_vid = $seed_uploads_root . '/sample_video.mp4';
    if (is_file($sample_vid) && is_dir($videos_dest)) {
        $vq = @mysqli_query($conn, "SELECT video_path FROM service_videos");
        if ($vq) {
            while ($v_row = mysqli_fetch_assoc($vq)) {
                $vp = trim($v_row['video_path'] ?? '');
                if (!empty($vp) && !file_exists($videos_dest . '/' . $vp)) {
                    @copy($sample_vid, $videos_dest . '/' . $vp);
                }
            }
        }
    }
}
?>