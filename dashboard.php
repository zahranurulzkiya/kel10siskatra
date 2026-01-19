<?php
/**
 * SISKATRA - Dashboard dengan Statistik, Story, dan Filter Kategori
 */
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

include 'koneksi.php';

// Helper functions untuk WhatsApp
function generateWhatsAppLink($product_name, $seller_phone, $order_id = null) {
    $phone = preg_replace('/\D/', '', $seller_phone);
    
    if (strlen($phone) <= 10) {
        $phone = '62' . ltrim($phone, '0');
    } elseif (substr($phone, 0, 1) === '0') {
        $phone = '62' . substr($phone, 1);
    }
    
    if ($order_id) {
        $msg = "Halo, saya ingin mengonfirmasi pembelian produk \"$product_name\" dengan Order ID: $order_id. Berapa total pembayarannya dan bagaimana cara pembayarannya?";
    } else {
        $msg = "Halo, saya tertarik dengan produk \"$product_name\". Bisakah saya tahu harganya?";
    }
    
    $encoded_msg = urlencode($msg);
    return "https://wa.me/{$phone}?text={$encoded_msg}";
}

// Filter kategori
$category_filter = $_GET['category'] ?? '';
$search_query = $_GET['search'] ?? '';

// Query produk dengan filter
$stmt = $conn->prepare("
    SELECT 
        p.product_id,
        p.product_name AS name,
        p.price,
        p.stock,
        p.description,
        COALESCE(c.category_name, 'Kategori Tidak Diketahui') AS category,
        c.category_id,
        pi.image_url AS image,
        u.username AS seller_name,
        u.id AS seller_id,
        u.phone AS seller_phone
    FROM products p
    INNER JOIN users u ON p.seller_id = u.id
    LEFT JOIN categories c ON p.category_id = c.category_id
    LEFT JOIN product_images pi ON p.product_id = pi.product_id AND pi.is_main = 1
    WHERE p.stock > 0
");

if (!empty($category_filter)) {
    $like_pattern = "%" . $category_filter . "%";
    $stmt = $conn->prepare("
        SELECT 
            p.product_id,
            p.product_name AS name,
            p.price,
            p.stock,
            p.description,
            COALESCE(c.category_name, 'Kategori Tidak Diketahui') AS category,
            c.category_id,
            pi.image_url AS image,
            u.username AS seller_name,
            u.id AS seller_id,
            u.phone AS seller_phone
        FROM products p
        INNER JOIN users u ON p.seller_id = u.id
        LEFT JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN product_images pi ON p.product_id = pi.product_id AND pi.is_main = 1
        WHERE p.stock > 0 AND LOWER(c.category_name) LIKE LOWER(?)
    ");
    $stmt->bind_param("s", $like_pattern);
}

if (!empty($search_query)) {
    $like_search = "%" . $search_query . "%";
    $stmt = $conn->prepare("
        SELECT 
            p.product_id,
            p.product_name AS name,
            p.price,
            p.stock,
            p.description,
            COALESCE(c.category_name, 'Kategori Tidak Diketahui') AS category,
            c.category_id,
            pi.image_url AS image,
            u.username AS seller_name,
            u.id AS seller_id,
            u.phone AS seller_phone
        FROM products p
        INNER JOIN users u ON p.seller_id = u.id
        LEFT JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN product_images pi ON p.product_id = pi.product_id AND pi.is_main = 1
        WHERE p.stock > 0 AND (p.product_name LIKE ? OR p.description LIKE ?)
    ");
    $stmt->bind_param("ss", $like_search, $like_search);
}

$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Ambil semua kategori untuk filter
$categories_result = $conn->query("SELECT * FROM categories ORDER BY category_name");
$categories = $categories_result->fetch_all(MYSQLI_ASSOC);

// Query untuk mendapatkan story/stories
$stories = [];
$story_stmt = null;

if ($_SESSION['role'] === 'buyer') {
    // Untuk buyer: tampilkan semua story dari seller yang masih aktif (24 jam)
    $story_stmt = $conn->prepare("
        SELECT 
            s.story_id,
            s.seller_id,
            s.media_url,
            s.media_type,
            s.caption,
            s.created_at,
            s.expires_at,
            s.views_count,
            u.username AS seller_name,
            u.full_name,
            u.phone,
            COUNT(DISTINCT sv.viewer_id) as total_views,
            MAX(CASE WHEN sv.viewer_id = ? THEN 1 ELSE 0 END) as has_viewed
        FROM stories s
        INNER JOIN users u ON s.seller_id = u.id
        LEFT JOIN story_views sv ON s.story_id = sv.story_id
        WHERE s.expires_at > NOW() AND u.role = 'seller'
        GROUP BY s.story_id
        ORDER BY s.created_at DESC
    ");
    $story_stmt->bind_param("i", $_SESSION['user_id']);
} else if ($_SESSION['role'] === 'seller') {
    // Untuk seller: tampilkan story milik sendiri
    $story_stmt = $conn->prepare("
        SELECT 
            s.story_id,
            s.seller_id,
            s.media_url,
            s.media_type,
            s.caption,
            s.created_at,
            s.expires_at,
            s.views_count,
            u.username AS seller_name,
            u.full_name,
            u.phone,
            COUNT(DISTINCT sv.viewer_id) as total_views
        FROM stories s
        INNER JOIN users u ON s.seller_id = u.id
        LEFT JOIN story_views sv ON s.story_id = sv.story_id
        WHERE s.seller_id = ? AND s.expires_at > NOW()
        GROUP BY s.story_id
        ORDER BY s.created_at DESC
    ");
    $story_stmt->bind_param("i", $_SESSION['user_id']);
}

if ($story_stmt) {
    $story_stmt->execute();
    $stories = $story_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Statistik untuk dashboard (seller/admin)
$stats = null;
if ($_SESSION['role'] === 'seller' || $_SESSION['role'] === 'admin') {
    $seller_id = $_SESSION['user_id'];
    
    $stats_stmt = $conn->prepare("
        SELECT 
            (SELECT COUNT(*) FROM products WHERE seller_id = ?) as total_products,
            (SELECT COUNT(*) FROM orders WHERE seller_id = ?) as total_orders,
            (SELECT COALESCE(SUM(total_price), 0) FROM orders WHERE seller_id = ? AND status = 'completed') as total_revenue,
            (SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'pending') as pending_orders
    ");
    $stats_stmt->bind_param("iiii", $seller_id, $seller_id, $seller_id, $seller_id);
    $stats_stmt->execute();
    $stats = $stats_stmt->get_result()->fetch_assoc();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - SISKATRA</title>
    <link rel="icon" type="image/png" href="assets/logo_siskatrabaru.png">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Montserrat', sans-serif;
            background-color: #f5f7fa;
            min-height: 100vh;
        }
        
        .header {
            background: #ffffff;
            padding: 15px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header img.logo { height: 40px; }
        
        .header-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .header-right a {
            text-decoration: none;
        }
        
        .profile-btn {
            width: 38px;
            height: 38px;
            background: #FFD43B;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .profile-btn img {
            width: 24px;
            height: 24px;
        }
        
        .logout-btn {
            background: #0046ad;
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .banner {
            background: linear-gradient(135deg, #0046ad 0%, #284e7f 100%);
            border-radius: 20px;
            margin: 25px auto;
            width: 92%;
            height: 180px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .banner img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        /* Stats Cards untuk Seller */
        .stats-section {
            width: 92%;
            margin: 0 auto 25px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        
        .stat-card h4 {
            font-size: 24px;
            color: #0046ad;
            margin-bottom: 5px;
        }
        
        .stat-card p {
            font-size: 12px;
            color: #666;
        }
        
        /* Search */
        .search-section {
            width: 92%;
            margin: 0 auto 25px;
        }
        
        .search-container {
            display: flex;
            align-items: center;
            background: white;
            border-radius: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            padding: 10px 20px;
        }
        
        .search-container input {
            border: none;
            outline: none;
            flex: 1;
            font-size: 15px;
            font-family: inherit;
            padding: 8px;
        }
        
        .search-container button {
            background: #FFD43B;
            border: none;
            padding: 10px 25px;
            border-radius: 20px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
        }
        
        /* Content Layout */
        .content-wrapper {
            display: flex;
            width: 92%;
            margin: 0 auto;
            gap: 25px;
        }
        
        .main-content { flex: 3; }
        
        .sidebar { flex: 1; min-width: 250px; }
        
        /* STORY SECTION */
        .story-section {
            margin-bottom: 30px;
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        
        .story-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .story-header h3 {
            font-size: 18px;
            color: #333;
        }
        
        .add-story-btn {
            background: #FFD43B;
            color: #333;
            padding: 10px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .add-story-btn:hover {
            background: #f0c324;
        }
        
        .stories-container {
            display: flex;
            gap: 15px;
            overflow-x: auto;
            padding-bottom: 10px;
        }
        
        .stories-container::-webkit-scrollbar {
            height: 6px;
        }
        
        .stories-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .stories-container::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 10px;
        }
        
        .story-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            min-width: 80px;
            cursor: pointer;
            text-decoration: none;
            color: #333;
        }
        
        .story-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            border: 3px solid transparent;
            padding: 2px;
            margin-bottom: 8px;
            position: relative;
            background: linear-gradient(45deg, #f09433, #e6683c, #dc2743, #cc2366, #bc1888);
        }
        
        .story-avatar.viewed {
            background: #ccc;
        }
        
        .story-avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid white;
        }
        
        .story-avatar .badge {
            position: absolute;
            bottom: -5px;
            right: -5px;
            background: #25D366;
            color: white;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            border: 2px solid white;
        }
        
        .story-username {
            font-size: 12px;
            font-weight: 500;
            text-align: center;
            max-width: 80px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .story-time {
            font-size: 10px;
            color: #666;
            margin-top: 2px;
        }
        
        .no-stories {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .no-stories i {
            font-size: 40px;
            color: #ddd;
            margin-bottom: 10px;
        }
        
        /* Story Modal */
        .story-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.95);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 2000;
        }
        
        .story-content {
            width: 90%;
            max-width: 400px;
            height: 80%;
            background: #000;
            border-radius: 15px;
            overflow: hidden;
            position: relative;
        }
        
        .story-media {
            width: 100%;
            height: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        
        .story-media img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .story-media video {
            max-width: 100%;
            max-height: 100%;
        }
        
        .story-controls {
            position: absolute;
            top: 20px;
            width: 100%;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
        }
        
        .story-progress {
            display: flex;
            gap: 5px;
            flex: 1;
            margin: 0 15px;
        }
        
        .progress-bar {
            height: 3px;
            background: rgba(255, 255, 255, 0.3);
            flex: 1;
            border-radius: 3px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: white;
            width: 0%;
            transition: width 0.1s linear;
        }
        
        .story-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            font-size: 18px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .story-info {
            position: absolute;
            bottom: 0;
            width: 100%;
            padding: 20px;
            background: linear-gradient(transparent, rgba(0, 0, 0, 0.7));
            color: white;
        }
        
        .story-user {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }
        
        .story-user img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid white;
        }
        
        .story-caption {
            margin-bottom: 15px;
            font-size: 14px;
        }
        
        .story-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .story-actions button {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .story-actions .btn-wa-story {
            background: #25D366;
        }
        
        /* Kategori Sidebar */
        .kategori-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            position: sticky;
            top: 90px;
        }
        
        .kategori-card h3 {
            font-size: 16px;
            margin-bottom: 15px;
            color: #333;
        }
        
        .kategori-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .kategori-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            color: #333;
            font-size: 14px;
        }
        
        .kategori-item:hover,
        .kategori-item.active {
            background: #FFD43B;
        }
        
        .kategori-item img {
            width: 28px;
            height: 28px;
            object-fit: contain;
        }
        
        /* Welcome */
        .welcome-section {
            margin-bottom: 20px;
        }
        
        .welcome-section h2 {
            color: #284e7f;
            font-size: 22px;
        }
        
        /* Produk */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .section-header h3 {
            font-size: 18px;
            color: #333;
        }
        
        .add-product-btn {
            background: #FFD43B;
            color: #333;
            padding: 10px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }
        
        .produk-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .produk-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            overflow: hidden;
            transition: transform 0.2s;
        }
        
        .produk-card:hover {
            transform: translateY(-5px);
        }
        
        .produk-img {
            width: 100%;
            height: 150px;
            background: #f0f0f0;
            background-size: cover;
            background-position: center;
        }
        
        .produk-info {
            padding: 15px;
        }
        
        .produk-info h4 {
            font-size: 14px;
            margin-bottom: 5px;
            color: #333;
        }
        
        .produk-info .category {
            font-size: 12px;
            color: #666;
            margin-bottom: 8px;
        }
        
        .produk-info .price {
            font-size: 15px;
            font-weight: 700;
            color: #0046ad;
            margin-bottom: 12px;
        }
        
        .produk-actions {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .btn-produk {
            padding: 8px 12px;
            border-radius: 8px;
            border: none;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            font-family: inherit;
        }
        
        .btn-view {
            background: #FFD43B;
            color: #333;
        }
        
        .btn-edit {
            background: #0046ad;
            color: white;
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
        }
        
        .empty-state p {
            color: #666;
            margin-bottom: 15px;
        }
        
        /* Quick Actions */
        .quick-actions {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-top: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        
        .quick-actions h3 {
            font-size: 14px;
            margin-bottom: 15px;
            color: #333;
        }
        
        .quick-links {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .quick-links a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            background: #f8f9fa;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            font-size: 13px;
            transition: background 0.2s;
        }
        
        .quick-links a:hover {
            background: #e9ecef;
        }
        
        /* Popup */
        .popup {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        
        .popup-content {
            background: white;
            border-radius: 20px;
            width: 380px;
            max-width: 90%;
            padding: 25px;
            position: relative;
        }
        
        .popup-close {
            position: absolute;
            top: 15px;
            left: 20px;
            font-size: 20px;
            cursor: pointer;
            color: #666;
        }
        
        .popup-content img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 12px;
            margin-bottom: 15px;
        }
        
        .popup-content h4 {
            font-size: 18px;
            margin-bottom: 8px;
        }
        
        .popup-content .popup-cat {
            font-size: 13px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .popup-content .popup-price {
            font-size: 18px;
            font-weight: 700;
            color: #0046ad;
            margin-bottom: 15px;
        }
        
        .popup-content textarea {
            width: 100%;
            height: 80px;
            border: 1px solid #ddd;
            border-radius: 10px;
            padding: 12px;
            font-family: inherit;
            resize: none;
            margin-bottom: 15px;
        }
        
        .btn-wa {
            display: block;
            width: 100%;
            background: #25D366;
            color: white;
            text-align: center;
            padding: 12px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
        }
        
        .btn-wa:hover {
            background: #1dbf4b;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            font-weight: bold;
            margin-bottom: 5px;
            color: #0046ad;
        }
        
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-family: Arial, sans-serif;
            font-size: 14px;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #0046ad;
        }
        
        .btn-pesan {
            width: 100%;
            padding: 12px;
            background: #0046ad;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            font-size: 16px;
            cursor: pointer;
            margin-top: 10px;
        }
        
        .btn-pesan:hover {
            background: #003080;
        }
        
        .notif {
            position: fixed;
            top: 80px;
            right: 20px;
            padding: 15px 25px;
            background: #4caf50;
            color: white;
            border-radius: 10px;
            font-size: 14px;
            z-index: 1000;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @media (max-width: 900px) {
            .content-wrapper {
                flex-direction: column;
            }
            
            .sidebar {
                order: -1;
            }
            
            .kategori-card {
                position: static;
            }
            
            .kategori-list {
                flex-direction: row;
                flex-wrap: wrap;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .story-avatar {
                width: 60px;
                height: 60px;
            }
            
            .story-item {
                min-width: 70px;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <img src="assets/logo_siskatra_text.gif" alt="SISKATRA" class="logo">
        <div class="header-right">
            <?php if ($_SESSION['role'] === 'seller'): ?>
                <a href="profile_sellerr.php" class="profile-btn">
                    <img src="assets/profile.png" alt="Profile">
                </a>
            <?php else: ?>
                <a href="profile_buyer.php" class="profile-btn">
                    <img src="assets/profile.png" alt="Profile">
                </a>
            <?php endif; ?>
            <a href="logout.php" class="logout-btn">Keluar</a>
        </div>
    </div>
    
    <!-- Notifikasi -->
    <?php if (isset($_GET['status']) && $_GET['status'] === 'product_deleted'): ?>
        <div class="notif">Produk berhasil dihapus!</div>
        <script>setTimeout(() => document.querySelector('.notif').remove(), 3000);</script>
    <?php endif; ?>
    
    <!-- Banner -->
    <div class="banner">
        <img src="assets/Banner_Iklan.gif" alt="Banner">
    </div>
    
    <!-- Stats untuk Seller -->
    <?php if ($stats): ?>
        <div class="stats-section">
            <div class="stats-grid">
                <div class="stat-card">
                    <h4><?= $stats['total_products'] ?></h4>
                    <p>Total Produk</p>
                </div>
                <div class="stat-card">
                    <h4><?= $stats['total_orders'] ?></h4>
                    <p>Total Pesanan</p>
                </div>
                <div class="stat-card">
                    <h4><?= $stats['pending_orders'] ?></h4>
                    <p>Pesanan Pending</p>
                </div>
                <div class="stat-card">
                    <h4><?= number_format($stats['total_revenue'], 0, ',', '.') ?></h4>
                    <p>Total Pendapatan</p>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Search -->
    <div class="search-section">
        <form class="search-container" method="GET">
            <?php if ($category_filter): ?>
                <input type="hidden" name="category" value="<?= htmlspecialchars($category_filter) ?>">
            <?php endif; ?>
            <input type="text" name="search" placeholder="Cari produk..." 
                   value="<?= htmlspecialchars($search_query) ?>">
            <button type="submit">CARI</button>
        </form>
    </div>
    
    <!-- Content -->
    <div class="content-wrapper">
        <div class="main-content">
            <div class="welcome-section">
                <h2>Selamat datang, <?= htmlspecialchars($_SESSION['username']) ?>!</h2>
            </div>
            
            <!-- STORY SECTION -->
            <div class="story-section">
                <div class="story-header">
                    <h3>Story Promosi</h3>
                    <?php if ($_SESSION['role'] === 'seller'): ?>
                        <a href="add_story.php" class="add-story-btn">
                            <i class="fas fa-plus"></i> Tambah Story
                        </a>
                    <?php endif; ?>
                </div>
                
                <?php if (empty($stories)): ?>
                    <div class="no-stories">
                        <i class="fas fa-images"></i>
                        <p>Tidak ada story untuk ditampilkan</p>
                        <?php if ($_SESSION['role'] === 'seller'): ?>
                            <a href="add_story.php" class="add-story-btn" style="margin-top: 15px; display: inline-block;">
                                Buat Story Pertama
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="stories-container">
                        <?php 
                        $grouped_stories = [];
                        foreach ($stories as $story) {
                            $seller_id = $story['seller_id'];
                            if (!isset($grouped_stories[$seller_id])) {
                                $grouped_stories[$seller_id] = [
                                    'seller_info' => $story,
                                    'stories' => []
                                ];
                            }
                            $grouped_stories[$seller_id]['stories'][] = $story;
                        }
                        
                        foreach ($grouped_stories as $seller_id => $seller_data): 
                            $seller = $seller_data['seller_info'];
                            $seller_stories = $seller_data['stories'];
                            $new_stories = 0;
                            
                            if ($_SESSION['role'] === 'buyer') {
                                foreach ($seller_stories as $s) {
                                    if (!$s['has_viewed']) $new_stories++;
                                }
                            }
                        ?>
                            <a href="#" class="story-item" onclick="openStory(<?= $seller_id ?>)">
                                <div class="story-avatar <?= ($_SESSION['role'] === 'buyer' && $new_stories == 0) ? 'viewed' : '' ?>">
                                    <img src="assets/story1.png" alt="<?= htmlspecialchars($seller['seller_name']) ?>">
                                    <?php if ($new_stories > 0): ?>
                                        <div class="badge"><?= $new_stories ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="story-username">
                                    <?= htmlspecialchars($seller['seller_name']) ?>
                                </div>
                                <?php if (count($seller_stories) > 1): ?>
                                    <div class="story-time"><?= count($seller_stories) ?> story</div>
                                <?php else: ?>
                                    <div class="story-time">
                                        <?php 
                                        $time_diff = time() - strtotime($seller_stories[0]['created_at']);
                                        if ($time_diff < 3600) {
                                            echo ceil($time_diff / 60) . 'm';
                                        } elseif ($time_diff < 86400) {
                                            echo floor($time_diff / 3600) . 'j';
                                        } else {
                                            echo '>1h';
                                        }
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- PRODUCT SECTION -->
            <div class="section-header">
                <h3>
                    <?php if ($category_filter): ?>
                        Produk: <?= htmlspecialchars(ucfirst($category_filter)) ?>
                        <a href="dashboard.php" style="font-size:12px;color:#666;margin-left:10px;">(Reset)</a>
                    <?php else: ?>
                        Produk Terbaru
                    <?php endif; ?>
                </h3>
                
                <?php if ($_SESSION['role'] === 'seller'): ?>
                    <a href="add_product.php" class="add-product-btn">+ Tambah Produk</a>
                <?php endif; ?>
            </div>
            
            <?php if (empty($products)): ?>
                <div class="empty-state">
                    <p>Tidak ada produk ditemukan.</p>
                    <?php if ($_SESSION['role'] === 'seller'): ?>
                        <a href="add_product.php" class="add-product-btn">+ Tambah Produk Pertama</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="produk-grid">
                    <?php foreach ($products as $p): ?>
                        <div class="produk-card">
                            <div class="produk-img" style="background-image: url('<?= $p['image'] ? 'uploads/' . htmlspecialchars($p['image']) : 'assets/story1.png' ?>')"></div>
                            <div class="produk-info">
                                <h4><?= htmlspecialchars($p['name']) ?></h4>
                                <p class="category"><?= htmlspecialchars($p['category']) ?></p>
                                <p class="price"><?= number_format($p['price'], 0, ',', '.') ?></p>
                                
                                <?php $is_owner = ($_SESSION['role'] === 'seller' && $p['seller_name'] === $_SESSION['username']); ?>
                                
                                <div class="produk-actions">
                                    <?php if ($is_owner): ?>
                                        <a href="edit_product.php?id=<?= $p['product_id'] ?>" class="btn-produk btn-edit">Edit</a>
                                        <button class="btn-produk btn-delete" 
                                                onclick="confirmDelete(<?= $p['product_id'] ?>, '<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>')">
                                            Hapus
                                        </button>
                                    <?php else: ?>
                                        <button class="btn-produk btn-view" 
                                                onclick='showPopup(<?= json_encode([
                                                    "id" => $p["product_id"],
                                                    "name" => $p["name"],
                                                    "category" => $p["category"],
                                                    "price" => $p["price"],
                                                    "description" => $p["description"] ?? "",
                                                    "image" => $p["image"] ? "uploads/" . $p["image"] : "assets/story1.png",
                                                    "seller" => $p["seller_name"],
                                                    "phone" => $p["seller_phone"] ?? ""
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            Lihat Detail
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="sidebar">
            <div class="kategori-card">
                <h3>Kategori Produk</h3>
                <div class="kategori-list">
                    <a href="dashboard.php" class="kategori-item <?= empty($category_filter) ? 'active' : '' ?>">
                        Semua Produk
                    </a>
                    <?php foreach ($categories as $cat): ?>
                        <a href="?category=<?= urlencode(strtolower($cat['category_name'])) ?>" 
                           class="kategori-item <?= strtolower($category_filter) === strtolower($cat['category_name']) ? 'active' : '' ?>">
                            <?php if ($cat['category_icon']): ?>
                                <img src="assets/<?= htmlspecialchars($cat['category_icon']) ?>" alt="">
                            <?php endif; ?>
                            <?= htmlspecialchars($cat['category_name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <?php if ($_SESSION['role'] === 'seller' || $_SESSION['role'] === 'admin'): ?>
                <div class="quick-actions">
                    <h3>Menu Cepat</h3>
                    <div class="quick-links">
                        <a href="kategori/"><i class="fas fa-tags"></i> Kelola Kategori</a>
                        <a href="laporan.php"><i class="fas fa-chart-bar"></i> Lihat Laporan</a>
                        <a href="add_product.php"><i class="fas fa-plus-circle"></i> Tambah Produk</a>
                        <a href="add_story.php"><i class="fas fa-camera"></i> Tambah Story</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- STORY MODAL -->
    <div class="story-modal" id="storyModal">
        <div class="story-content">
            <div class="story-controls">
                <div class="story-progress" id="storyProgress"></div>
                <button class="story-close" onclick="closeStory()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="story-media" id="storyMedia"></div>
            <div class="story-info" id="storyInfo"></div>
        </div>
    </div>
    
    <!-- Popup Detail -->
    <div class="popup" id="popup">
        <div class="popup-content">
            <span class="popup-close" onclick="closePopup()">&#8592;</span>
            <img id="popupImage" src="/placeholder.svg" alt="">
            <h4 id="popupName"></h4>
            <p class="popup-cat" id="popupCategory"></p>
            <p class="popup-price" id="popupPrice"></p>
            <textarea id="popupDesc" readonly></textarea>
            
            <!-- Form pesanan dengan quantity dan notes -->
            <div id="orderForm" style="display: none;">
                <form id="pesan-form" method="POST" action="buat_pesanan.php">
                    <input type="hidden" id="product_id" name="product_id">
                    <div class="form-group">
                        <label>Jumlah</label>
                        <input type="number" name="quantity" value="1" min="1" max="999">
                    </div>
                    <div class="form-group">
                        <label>Catatan (Opsional)</label>
                        <textarea name="notes" placeholder="Tambahkan catatan untuk penjual..." rows="3"></textarea>
                    </div>
                    <button type="submit" class="btn-pesan">Pesan Sekarang</button>
                </form>
            </div>
            
            <div id="waButton">
                <a id="popupWA" href="#" target="_blank" class="btn-wa">Chat WhatsApp Seller</a>
            </div>
        </div>
    </div>
    
    <div id="orderModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <h2>Buat Pesanan</h2>
            <form method="POST" action="buat_pesanan.php" class="modal-form">
                <input type="hidden" id="product_id" name="product_id">
                <label>Produk: <span id="product_name"></span></label>
                <label for="quantity">Jumlah:</label>
                <input type="number" id="quantity" name="quantity" min="1" value="1" required>
                <label for="notes">Catatan (opsional):</label>
                <textarea id="notes" name="notes" rows="3" placeholder="Tulis catatan tambahan untuk penjual..."></textarea>
                <button type="submit">Lanjut ke WhatsApp</button>
            </form>
        </div>
    </div>
    
    <script>
        // Data stories dari PHP
        const storiesData = <?= json_encode($stories) ?>;
        const groupedStories = <?= json_encode($grouped_stories ?? []) ?>;
        const currentUserId = <?= $_SESSION['user_id'] ?>;
        const currentUserRole = '<?= $_SESSION['role'] ?>';
        
        let currentStoryIndex = 0;
        let currentStories = [];
        let progressInterval;
        let storyStartTime;
        const STORY_DURATION = 5000; // 5 detik per story
        
        function openStory(sellerId) {
            if (!groupedStories[sellerId]) return;
            
            currentStories = groupedStories[sellerId].stories;
            currentStoryIndex = 0;
            
            document.getElementById('storyModal').style.display = 'flex';
            loadStory(currentStoryIndex);
            startProgressTimer();
            
            // Tandai sebagai dilihat jika buyer
            if (currentUserRole === 'buyer') {
                markStoryAsViewed(currentStories[currentStoryIndex].story_id);
            }
        }
        
        function loadStory(index) {
            if (index < 0 || index >= currentStories.length) {
                closeStory();
                return;
            }
            
            const story = currentStories[index];
            const mediaContainer = document.getElementById('storyMedia');
            const infoContainer = document.getElementById('storyInfo');
            const progressContainer = document.getElementById('storyProgress');
            
            // Clear previous content
            mediaContainer.innerHTML = '';
            infoContainer.innerHTML = '';
            progressContainer.innerHTML = '';
            
            // Create progress bars
            for (let i = 0; i < currentStories.length; i++) {
                const progressBar = document.createElement('div');
                progressBar.className = 'progress-bar';
                const progressFill = document.createElement('div');
                progressFill.className = 'progress-fill';
                progressFill.id = `progressFill_${i}`;
                if (i < index) {
                    progressFill.style.width = '100%';
                } else if (i === index) {
                    progressFill.style.width = '0%';
                }
                progressBar.appendChild(progressFill);
                progressContainer.appendChild(progressBar);
            }
            
            // Load media
            if (story.media_type === 'image') {
                const img = document.createElement('img');
                img.src = 'story_uploads/' + story.media_url;
                img.alt = story.caption || 'Story';
                mediaContainer.appendChild(img);
            } else if (story.media_type === 'video') {
                const video = document.createElement('video');
                video.src = 'story_uploads/' + story.media_url;
                video.controls = false;
                video.autoplay = true;
                video.muted = false;
                video.playsInline = true;
                video.style.width = '100%';
                video.style.height = '100%';
                mediaContainer.appendChild(video);
                
                // Reset progress timer for video
                clearInterval(progressInterval);
                video.onended = function() {
                    nextStory();
                };
            }
            
            // Load info
            const timeAgo = getTimeAgo(story.created_at);
            const viewsText = story.total_views ? `${story.total_views} dilihat` : 'Belum dilihat';
            
            infoContainer.innerHTML = `
                <div class="story-user">
                    <img src="assets/story1.png" alt="${story.seller_name}">
                    <div>
                        <strong>${story.seller_name}</strong>
                        <div style="font-size: 12px;">${timeAgo} • ${viewsText}</div>
                    </div>
                </div>
                ${story.caption ? `<div class="story-caption">${story.caption}</div>` : ''}
                <div class="story-actions">
                    <button onclick="shareStory(${story.story_id})">
                        <i class="fas fa-share-alt"></i> Bagikan
                    </button>
                    <button class="btn-wa-story" onclick="chatSeller('${story.seller_name}', '${story.phone}')">
                        <i class="fab fa-whatsapp"></i> Chat Seller
                    </button>
                </div>
            `;
            
            // Update current story index
            currentStoryIndex = index;
            storyStartTime = Date.now();
        }
        
        function startProgressTimer() {
            clearInterval(progressInterval);
            
            progressInterval = setInterval(() => {
                const elapsed = Date.now() - storyStartTime;
                const progress = (elapsed / STORY_DURATION) * 100;
                
                const progressFill = document.getElementById(`progressFill_${currentStoryIndex}`);
                if (progressFill) {
                    progressFill.style.width = Math.min(progress, 100) + '%';
                }
                
                if (progress >= 100) {
                    nextStory();
                }
            }, 100);
        }
        
        function nextStory() {
            if (currentStoryIndex < currentStories.length - 1) {
                currentStoryIndex++;
                loadStory(currentStoryIndex);
                startProgressTimer();
                
                // Tandai sebagai dilihat jika buyer
                if (currentUserRole === 'buyer') {
                    markStoryAsViewed(currentStories[currentStoryIndex].story_id);
                }
            } else {
                closeStory();
            }
        }
        
        function prevStory() {
            if (currentStoryIndex > 0) {
                currentStoryIndex--;
                loadStory(currentStoryIndex);
                startProgressTimer();
            }
        }
        
        function closeStory() {
            clearInterval(progressInterval);
            document.getElementById('storyModal').style.display = 'none';
        }
        
        function getTimeAgo(timestamp) {
            const now = new Date();
            const storyTime = new Date(timestamp);
            const diffMs = now - storyTime;
            const diffMins = Math.floor(diffMs / 60000);
            const diffHours = Math.floor(diffMs / 3600000);
            
            if (diffMins < 1) return 'Baru saja';
            if (diffMins < 60) return `${diffMins} menit lalu`;
            if (diffHours < 24) return `${diffHours} jam lalu`;
            return '>1 hari';
        }
        
        function markStoryAsViewed(storyId) {
            // Kirim request AJAX untuk menandai story sebagai dilihat
            fetch('view_story.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `story_id=${storyId}&viewer_id=${currentUserId}`
            }).catch(error => console.error('Error marking story as viewed:', error));
        }
        
        function shareStory(storyId) {
            const storyUrl = window.location.origin + '/view_story.php?id=' + storyId;
            
            if (navigator.share) {
                navigator.share({
                    title: 'Lihat story di SISKATRA',
                    text: 'Lihat story promosi produk ini!',
                    url: storyUrl
                });
            } else {
                // Fallback untuk browser yang tidak support Web Share API
                navigator.clipboard.writeText(storyUrl).then(() => {
                    alert('Link story telah disalin ke clipboard!');
                });
            }
        }
        
        function chatSeller(sellerName, phone) {
            const message = encodeURIComponent(`Halo ${sellerName}, saya tertarik dengan produk yang ada di story Anda di SISKATRA.`);
            const whatsappUrl = `https://wa.me/${phone}?text=${message}`;
            window.open(whatsappUrl, '_blank');
        }
        
        // Navigasi story dengan keyboard/swipe
        document.addEventListener('keydown', (e) => {
            if (document.getElementById('storyModal').style.display === 'flex') {
                if (e.key === 'ArrowRight' || e.key === ' ') {
                    nextStory();
                } else if (e.key === 'ArrowLeft') {
                    prevStory();
                } else if (e.key === 'Escape') {
                    closeStory();
                }
            }
        });
        
        // Touch/swipe untuk mobile
        let touchStartX = 0;
        document.getElementById('storyModal').addEventListener('touchstart', (e) => {
            touchStartX = e.touches[0].clientX;
        });
        
        document.getElementById('storyModal').addEventListener('touchend', (e) => {
            const touchEndX = e.changedTouches[0].clientX;
            const diffX = touchStartX - touchEndX;
            
            if (Math.abs(diffX) > 50) { // Threshold minimal swipe
                if (diffX > 0) {
                    // Swipe kiri -> next story
                    nextStory();
                } else {
                    // Swipe kanan -> previous story
                    prevStory();
                }
            }
        });
        
        // Fungsi-fungsi lama untuk produk
        function showPopup(data) {
            document.getElementById('popupImage').src = data.image;
            document.getElementById('popupName').textContent = data.name;
            document.getElementById('popupCategory').textContent = data.category;
            document.getElementById('popupPrice').textContent = 'Rp ' + Number(data.price).toLocaleString('id-ID');
            document.getElementById('popupDesc').value = data.description || 'Tidak ada deskripsi';
            
            const role = '<?= $_SESSION['role'] ?>';
            const orderFormDiv = document.getElementById('orderForm');
            const waButtonDiv = document.getElementById('waButton');
            
            if (role === 'buyer') {
                document.getElementById('product_id').value = data.id;
                orderFormDiv.style.display = 'block';
                waButtonDiv.style.display = 'none';
            } else {
                orderFormDiv.style.display = 'none';
                waButtonDiv.style.display = 'block';
                const phone = data.phone ? data.phone.replace(/\D/g, '') : '';
                const msg = encodeURIComponent(`Halo, saya tertarik dengan produk "${data.name}" di SISKATRA.`);
                document.getElementById('popupWA').href = phone ? `https://wa.me/${phone}?text=${msg}` : '#';
            }
            
            document.getElementById('popup').style.display = 'flex';
        }
        
        function closePopup() {
            document.getElementById('popup').style.display = 'none';
        }
        
        function confirmDelete(id, name) {
            if (confirm(`Yakin ingin menghapus produk "${name}"?`)) {
                const token = CryptoJS.SHA256(document.cookie.match(/PHPSESSID=([^;]+)/)?.[1] + id).toString();
                window.location.href = `hapus_product.php?id=${id}&token=${token}`;
            }
        }
        
        function openModal(productId, productName, sellerId, sellerPhone) {
            document.getElementById('product_id').value = productId;
            document.getElementById('product_name').textContent = productName;
            document.getElementById('orderModal').style.display = 'block';
        }

        function closeModal() {
            document.getElementById('orderModal').style.display = 'none';
        }

        function filterCategory(category) {
            if (category) {
                window.location.href = '?category=' + category;
            } else {
                window.location.href = '?';
            }
        }

        window.onclick = function(event) {
            const modal = document.getElementById('orderModal');
            const storyModal = document.getElementById('storyModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
            if (event.target == storyModal) {
                closeStory();
            }
        }
        
        // Close popup on outside click
        document.getElementById('popup').addEventListener('click', function(e) {
            if (e.target === this) closePopup();
        });
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/crypto-js/4.1.1/crypto-js.min.js"></script>
</body>
</html>