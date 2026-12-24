<?php
session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once __DIR__ . "/../config/database.php";

/* Check login (Customer only) */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "customer") {
    header("Location: ../login.php");
    exit;
}

$customer_name = $_SESSION["name"] ?? "Customer";

/* Fetch all active verified creative professionals */
$search = trim($_GET["search"] ?? "");

$p_query = "
    SELECT 
        u.id AS user_id,
        u.name,
        p.id AS profile_id,
        p.profession,
        p.profile_image,
        p.location,
        p.experience,
        (SELECT COUNT(*) FROM services WHERE provider_id = p.id AND status = 'active') AS service_count,
        (SELECT MIN(CASE WHEN min_price IS NOT NULL AND min_price > 0 THEN min_price ELSE price END) FROM services WHERE provider_id = p.id AND status = 'active') AS min_start_price,
        (SELECT AVG(rating) FROM reviews WHERE provider_id = p.id) AS avg_rating,
        (SELECT COUNT(*) FROM reviews WHERE provider_id = p.id) AS review_count
    FROM users u
    INNER JOIN provider_profiles p ON u.id = p.user_id
    WHERE u.role = 'provider' AND u.status = 'active'
";

$params = [];
$types = "";

if ($search !== "") {
    $p_query .= " AND (u.name LIKE ? OR p.profession LIKE ? OR p.location LIKE ?)";
    $like = "%" . $search . "%";
    $params = [$like, $like, $like];
    $types = "sss";
}

$p_query .= " ORDER BY (CASE WHEN p.profile_image IS NOT NULL AND p.profile_image != '' THEN 0 ELSE 1 END), p.id DESC";

if (!empty($params)) {
    $stmt = mysqli_prepare($conn, $p_query);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $providers_res = mysqli_stmt_get_result($stmt);
} else {
    $providers_res = mysqli_query($conn, $p_query);
}

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_pros = [];
$pro_sugg_res = mysqli_query($conn, "
    SELECT DISTINCT u.name, p.profession, p.location 
    FROM users u 
    INNER JOIN provider_profiles p ON u.id = p.user_id 
    WHERE u.role = 'provider' AND u.status = 'active'
    LIMIT 250
");
if ($pro_sugg_res) {
    while ($row = mysqli_fetch_assoc($pro_sugg_res)) {
        if (!empty($row['name'])) $sugg_pros[] = ['label' => $row['name'], 'type' => 'Provider'];
        if (!empty($row['profession'])) $sugg_pros[] = ['label' => $row['profession'], 'type' => 'Profession'];
        if (!empty($row['location'])) $sugg_pros[] = ['label' => $row['location'], 'type' => 'City'];
    }
}

$active_nav = 'professionals';
$root_prefix = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Creative Professionals | CaptureHub Customer Portal</title>

    <!-- Google Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">
    <link rel="stylesheet" href="../assets/theme.css?v=2.4.0">
    <script src="../assets/theme.js"></script>

    <style>
        .material-symbols-outlined {
            font-family: 'Material Symbols Outlined' !important;
            font-weight: normal !important;
            font-style: normal !important;
            line-height: 1 !important;
            letter-spacing: normal !important;
            text-transform: none !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            vertical-align: middle;
            white-space: nowrap !important;
            word-wrap: normal !important;
            direction: ltr !important;
            -webkit-font-feature-settings: 'liga' !important;
            font-feature-settings: 'liga' !important;
            -webkit-font-smoothing: antialiased !important;
            text-rendering: optimizeLegibility !important;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #fafafa;
            color: #111111;
            line-height: 1.5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        img {
            display: block;
            max-width: 100%;
        }

        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 24px;
            box-sizing: border-box;
        }

        .hero {
            padding: 40px 0 20px;
            text-align: center;
        }

        .hero h1 {
            font-size: clamp(28px, 3.5vw, 40px);
            font-weight: 800;
            letter-spacing: -1px;
            color: #111111;
            margin-bottom: 8px;
        }

        .hero p {
            font-size: 15px;
            color: #64748b;
            max-width: 560px;
            margin: 0 auto;
        }

        /* NORMAL SEARCH BAR */
        .search-box {
            margin: 20px 0 35px;
        }

        .normal-search-form {
            display: flex;
            align-items: center;
            max-width: 680px;
            margin: 0 auto;
            gap: 10px;
        }

        .search-input-wrap {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            min-width: 0;
        }

        .search-icon-symbol {
            position: absolute;
            left: 16px;
            font-size: 16px;
            color: #94a3b8;
            pointer-events: none;
        }

        .normal-search-input {
            width: 100%;
            height: 48px;
            padding: 0 42px 0 46px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 14px;
            background: #ffffff;
            color: #111111;
            outline: none;
            box-sizing: border-box;
            transition: 0.2s ease;
        }

        .normal-search-input:focus {
            border-color: #111111;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.05);
        }

        .search-clear-cross {
            position: absolute;
            right: 14px;
            font-size: 14px;
            color: #94a3b8;
            text-decoration: none;
            padding: 4px;
            font-weight: 700;
        }

        .search-clear-cross:hover {
            color: #111111;
        }

        .normal-search-btn {
            height: 48px;
            padding: 0 28px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease, transform 0.15s;
            white-space: nowrap;
        }

        .normal-search-btn:hover {
            background: #333333;
            transform: translateY(-1px);
        }

        .search-active-pill {
            text-align: center;
            margin-top: 12px;
            font-size: 13px;
            color: #64748b;
        }

        .search-active-pill a {
            color: #dc2626;
            font-weight: 700;
            margin-left: 6px;
            text-decoration: underline;
        }

        /* 3X3 SQUARE PROVIDERS GRID */
        .results-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 22px;
        }

        .result-title {
            font-size: 22px;
            font-weight: 800;
            color: #111111;
            letter-spacing: -0.5px;
        }

        .result-count {
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
        }

        .providers-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 60px;
        }

        .provider-square-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            height: 100%;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        }

        .provider-square-card:hover {
            transform: translateY(-4px);
            border-color: #111111;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        .provider-cover-box {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            position: relative;
            background: #f1f5f9;
        }

        .provider-cover-box img {
            width: 100%;
            height: 100%;
            aspect-ratio: 1 / 1;
            object-fit: cover;
            display: block;
            transition: transform 0.35s ease;
        }

        .provider-square-card:hover .provider-cover-box img {
            transform: scale(1.04);
        }

        .provider-avatar-fallback {
            width: 100%;
            height: 100%;
            aspect-ratio: 1 / 1;
            background: #1e293b;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            font-weight: 800;
        }

        .provider-badge-verified {
            position: absolute;
            top: 12px;
            left: 12px;
            background: rgba(17, 17, 17, 0.85);
            color: #ffffff;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            backdrop-filter: blur(4px);
        }

        .provider-card-body {
            padding: 20px;
            display: flex;
            flex-direction: column;
            flex: 1;
            justify-content: space-between;
        }

        .provider-main-info h4 {
            font-size: 17px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .provider-profession {
            font-size: 12px;
            font-weight: 700;
            color: #2563eb;
            text-transform: capitalize;
            margin-bottom: 8px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .provider-chips-row {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #64748b;
            margin-bottom: 8px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .provider-rating-stars {
            font-size: 12px;
            font-weight: 700;
            color: #d97706;
            margin-bottom: 14px;
        }

        .provider-pricing-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 14px;
            border-top: 1px solid #f1f5f9;
            margin-top: auto;
            gap: 10px;
        }

        .provider-price-label {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            display: block;
            margin-bottom: 2px;
        }

        .provider-price-val {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
        }

        .btn-provider-hire {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 16px;
            background: #111111;
            color: #ffffff;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            transition: 0.2s ease;
            white-space: nowrap;
        }

        .btn-provider-hire:hover {
            background: #333333;
        }

        .empty-providers {
            grid-column: 1 / -1;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 60px 20px;
            text-align: center;
            color: #64748b;
            margin-bottom: 60px;
        }

        .empty-providers h3 {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 6px;
        }

        footer {
            margin-top: auto;
            border-top: 1px solid #eeeeee;
            padding: 24px 0;
            text-align: center;
            font-size: 12px;
            color: #888888;
            background: #ffffff;
        }

        @media (max-width: 980px) {
            .providers-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 640px) {
            .container {
                padding: 0 16px !important;
            }
            .results-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
            .providers-grid {
                grid-template-columns: 1fr;
                gap: 16px;
                margin-bottom: 40px;
            }
            .normal-search-form {
                flex-direction: column;
            }
            .normal-search-btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php require_once __DIR__ . "/../includes/header_customer.php"; ?>

<main class="container">
    <div class="hero">
        <h1>Creative Professionals</h1>
        <p>Explore verified photographers, cinematographers, and creative talent for weddings, corporate, fashion, and commercial shoots.</p>
    </div>

    <!-- NORMAL SEARCH BAR -->
    <section class="search-box">
        <form method="GET" class="normal-search-form">
            <div class="search-input-wrap">
                <span class="material-symbols-outlined search-icon-symbol">search</span>
                <input
                    type="text"
                    name="search"
                    class="normal-search-input"
                    placeholder="Search by name, profession, or city..."
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
                <?php if ($search !== ""): ?>
                    <a href="professionals.php" class="search-clear-cross" title="Clear search"><span class="material-symbols-outlined icon-xs">close</span></a>
                <?php endif; ?>
            </div>

            <button type="submit" class="normal-search-btn">
                Search
            </button>
        </form>

        <?php if ($search !== ""): ?>
            <div class="search-active-pill">
                Showing creative professionals matching "<strong><?php echo htmlspecialchars($search); ?></strong>"
                <a href="professionals.php">Clear</a>
            </div>
        <?php endif; ?>
    </section>

    <!-- RESULTS HEADER -->
    <div class="results-header">
        <h2 class="result-title">Verified Talent</h2>
        <span class="result-count"><?php echo mysqli_num_rows($providers_res); ?> professional<?php echo mysqli_num_rows($providers_res) == 1 ? '' : 's'; ?> available</span>
    </div>

    <!-- 3X3 PROVIDERS GRID -->
    <?php if (mysqli_num_rows($providers_res) > 0): ?>
        <div class="providers-grid">
            <?php while ($p = mysqli_fetch_assoc($providers_res)): ?>
                <?php
                $pImg = trim($p['profile_image'] ?? '');
                $pImgPath = "../uploads/profiles/" . $pImg;
                $hasPhoto = (!empty($pImg) && file_exists(dirname(__DIR__) . "/uploads/profiles/" . $pImg));
                $svcCount = (int)$p['service_count'];
                $rating = !empty($p['avg_rating']) ? number_format((float)$p['avg_rating'], 1) : null;
                $revCount = (int)$p['review_count'];
                $initials = strtoupper(substr($p['name'] ?? 'P', 0, 1));
                ?>
                <div class="provider-square-card">
                    <div class="provider-cover-box">
                        <?php if ($hasPhoto): ?>
                            <img src="<?php echo htmlspecialchars($pImgPath); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" loading="lazy">
                        <?php else: ?>
                            <div class="provider-avatar-fallback">
                                <span><?php echo htmlspecialchars($initials); ?></span>
                            </div>
                        <?php endif; ?>
                        <span class="provider-badge-verified">Verified</span>
                    </div>

                    <div class="provider-card-body">
                        <div class="provider-main-info">
                            <h4><?php echo htmlspecialchars($p['name']); ?></h4>
                            <div class="provider-profession">
                                <?php echo htmlspecialchars(!empty($p['profession']) ? $p['profession'] : 'Creative Specialist'); ?>
                            </div>

                            <div class="provider-chips-row">
                                <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">location_on</span> <?php echo htmlspecialchars(!empty($p['location']) ? $p['location'] : 'India'); ?></span>
                                <?php if (!empty($p['experience']) && (int)$p['experience'] > 0): ?>
                                    <span>•</span>
                                    <span><?php echo (int)$p['experience']; ?>+ Yrs Exp</span>
                                <?php endif; ?>
                            </div>

                            <?php if ($rating): ?>
                                <div class="provider-rating-stars">
                                    <span class="material-symbols-outlined star-icon icon-xs" style="vertical-align:-2px;">star</span> <?php echo $rating; ?> (<?php echo $revCount; ?> review<?php echo $revCount == 1 ? '' : 's'; ?>)
                                </div>
                            <?php else: ?>
                                <div style="font-size: 11px; color: #888888; margin-bottom: 14px;">
                                    <span class="material-symbols-outlined star-icon icon-xs" style="vertical-align:-2px;">star</span> Top Rated Talent • <?php echo $svcCount; ?> active service<?php echo $svcCount == 1 ? '' : 's'; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="provider-pricing-row">
                            <div>
                                <span class="provider-price-label">Starting From</span>
                                <div class="provider-price-val">
                                    <?php if (!empty($p['min_start_price']) && (float)$p['min_start_price'] > 0): ?>
                                        ₹<?php echo number_format((float)$p['min_start_price'], 0); ?>
                                    <?php else: ?>
                                        Custom Quote
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a href="../view_professional.php?id=<?php echo (int)$p['profile_id']; ?>" class="btn-provider-hire">
                                View Profile →
                            </a>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="empty-providers">
            <h3>No creative professionals found</h3>
            <p>Try searching with a different name or discipline keyword.</p>
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>

<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Lenis !== 'undefined') {
            const lenis = new Lenis({
                duration: 1.2,
                easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
                smoothWheel: true,
                smoothTouch: false
            });
            function raf(time) {
                lenis.raf(time);
                requestAnimationFrame(raf);
            }
            requestAnimationFrame(raf);
        }
    });
</script>

<script src="../assets/search_autocomplete.js?v=2.2.3"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.normal-search-input',
            suggestions: <?php echo json_encode($sugg_pros, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.provider-square-card'
        });
    });
</script>

</body>
</html>