<?php
/**
 * SISKATRA - Profile Buyer dengan Pesanan Nyata
 * Updated to use mysqli instead of PDO to match existing codebase
 * hahayyy
 * 
 */
session_start();

// if (!isset($_SESSION['username'])) {
//     header('Location: login.php');
//     exit();
// }

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'buyer') {
    header('Location: login.php');
    exit();
}

include 'koneksi.php';

$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

$orders_stmt = $conn->prepare("
    SELECT 
        o.*,
        p.product_name,
        u.username as seller_name,
        u.phone as seller_phone,
        pi.image_url
    FROM orders o
    JOIN products p ON o.product_id = p.product_id
    JOIN users u ON o.seller_id = u.id
    LEFT JOIN product_images pi ON p.product_id = pi.product_id AND pi.is_main = 1
    WHERE o.buyer_id = ?
    ORDER BY o.order_date DESC
    LIMIT 10
");
$orders_stmt->bind_param("i", $user_id);
$orders_stmt->execute();
$orders = $orders_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_orders,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN total_price ELSE 0 END), 0) as total_spent
    FROM orders 
    WHERE buyer_id = ?
");
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

// Handle pembatalan pesanan
if (isset($_POST['cancel_order'])) {
    $order_id = (int)$_POST['order_id'];
    $cancel_stmt = $conn->prepare("
        UPDATE orders SET status = 'cancelled' 
        WHERE order_id = ? AND buyer_id = ? AND status = 'pending'
    ");
    $cancel_stmt->bind_param("ii", $order_id, $user_id);
    $cancel_stmt->execute();
    
    $restore_stmt = $conn->prepare("
        UPDATE products p 
        JOIN orders o ON p.product_id = o.product_id
        SET p.stock = p.stock + o.quantity
        WHERE o.order_id = ?
    ");
    $restore_stmt->bind_param("i", $order_id);
    $restore_stmt->execute();
    
    header('Location: profile_buyer.php?msg=cancelled');
    exit();
}

$msg = $_GET['msg'] ?? null;

if (!function_exists('formatRupiah')) {
    function formatRupiah($number) {
        return 'Rp ' . number_format($number, 0, ',', '.');
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Buyer - SISKATRA</title>
    <link rel="icon" type="image/jpg" href="assets/logo_siskatrabaru.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Montserrat', sans-serif;
            background-color: #f5f7fa;
            min-height: 100vh;
        }
        
        .header {
            background: linear-gradient(135deg, #0046ad 0%, #284e7f 100%);
            padding: 25px 30px;
            color: white;
            position: relative;
        }
        
        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .back-btn {
            width: 40px; height: 40px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: white;
            font-size: 18px;
        }
        
        .logout-btn {
            background: #FFD43B;
            color: #333;
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
        }
        
        .header-content { text-align: center; }
        .header-content h1 { font-size: 28px; color: #FFD43B; margin-bottom: 5px; }
        .header-content p { font-size: 12px; opacity: 0.8; }
        
        .container {
            max-width: 900px;
            margin: -30px auto 30px;
            padding: 0 20px;
            position: relative;
            z-index: 10;
        }
        
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 25px;
            margin-bottom: 20px;
        }
        
        .profile-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }
        
        .profile-info { display: flex; align-items: center; gap: 15px; }
        
        .avatar {
            width: 60px; height: 60px;
            background: #FFD43B;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            font-weight: bold;
        }
        
        .profile-details h3 { font-size: 18px; color: #333; margin-bottom: 4px; }
        .profile-details p { font-size: 13px; color: #666; }
        
        .edit-btn {
            background: #0046ad;
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }
        
        .stat-item {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        
        .stat-item h4 { font-size: 22px; color: #0046ad; margin-bottom: 5px; }
        .stat-item p { font-size: 11px; color: #666; text-transform: uppercase; }
        
        .section-title { font-size: 18px; color: #333; margin-bottom: 15px; }
        
        .badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
            margin-top: 8px;
        }
        
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-confirmed { background: #cce5ff; color: #004085; }
        .badge-processing { background: #d4edda; color: #155724; }
        .badge-shipped { background: #d1ecf1; color: #0c5460; }
        .badge-completed { background: #28a745; color: white; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }
        
        .orders-list { display: flex; flex-direction: column; gap: 15px; }
        
        .order-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            padding: 20px;
            display: flex;
            gap: 15px;
        }
        
        .order-image {
            width: 80px; height: 80px;
            background: #f0f0f0;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            flex-shrink: 0;
        }
        .order-image img { width: 100%; height: 100%; object-fit: cover; border-radius: 10px; }
        
        .order-content { flex: 1; }
        .order-code { font-size: 14px; font-weight: 600; color: #0046ad; margin-bottom: 5px; }
        .order-product { font-size: 16px; font-weight: 600; color: #333; margin-bottom: 5px; }
        .order-meta { font-size: 12px; color: #666; margin-bottom: 3px; }
        .order-total { font-size: 16px; font-weight: 700; color: #333; margin-top: 8px; }
        
        .order-actions { display: flex; flex-direction: column; gap: 8px; justify-content: center; }
        
        .btn-sm {
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            text-align: center;
        }
        
        .btn-wa { background: #25D366; color: white; }
        .btn-cancel { background: #dc3545; color: white; }
        .btn-detail { background: #0046ad; color: white; }
        
        .empty-state { text-align: center; padding: 40px; color: #666; }
        .empty-state p { margin-bottom: 15px; }
        
        .btn-shop {
            background: #FFD43B;
            color: #333;
            padding: 10px 25px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-block;
        }
        
        .alert {
            padding: 12px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .order-card { flex-direction: column; }
            .order-actions { flex-direction: row; flex-wrap: wrap; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-top">
            <a href="dashboard.php" class="back-btn">&#8592;</a>
            <a href="logout.php" class="logout-btn">Keluar</a>
        </div>
        <div class="header-content">
            <h1>SISKATRA</h1>
            <p>Sistem Kategori dan Transaksi</p>
        </div>
    </div>
    
    <div class="container">
        <?php if ($msg === 'cancelled'): ?>
            <div class="alert alert-success">Pesanan berhasil dibatalkan!</div>
        <?php endif; ?>
        
        <div class="profile-card">
            <div class="profile-header">
                <div class="profile-info">
                    <div class="avatar"><?= strtoupper(substr($user['username'], 0, 1)) ?></div>
                    <div class="profile-details">
                        <h3><?= htmlspecialchars($user['username']) ?></h3>
                        <p>Buyer | <?= htmlspecialchars($user['phone'] ?? 'Belum ada nomor HP') ?></p>
                    </div>
                </div>
                <a href="edit_profile.php" class="edit-btn">Edit Profil</a>
            </div>
            
            <div class="stats-grid">
                <div class="stat-item">
                    <h4><?= $stats['total_orders'] ?? 0 ?></h4>
                    <p>Total Pesanan</p>
                </div>
                <div class="stat-item">
                    <h4><?= $stats['pending_orders'] ?? 0 ?></h4>
                    <p>Menunggu</p>
                </div>
                <div class="stat-item">
                    <h4><?= $stats['completed_orders'] ?? 0 ?></h4>
                    <p>Selesai</p>
                </div>
                <div class="stat-item">
                    <h4><?= formatRupiah($stats['total_spent'] ?? 0) ?></h4>
                    <p>Total Belanja</p>
                </div>
            </div>
        </div>
        
        <h3 class="section-title">Pesanan Anda</h3>
        
        <?php if (empty($orders)): ?>
            <div class="profile-card empty-state">
                <p style="font-size: 40px; margin-bottom: 10px;">🛒</p>
                <p>Belum ada pesanan. Yuk mulai belanja!</p>
                <a href="dashboard.php" class="btn-shop">Lihat Produk</a>
            </div>
        <?php else: ?>
            <div class="orders-list">
                <?php foreach ($orders as $order): ?>
                    <div class="order-card">
                        <div class="order-image">
                            <?php if ($order['image_url'] && file_exists('uploads/' . $order['image_url'])): ?>
                                <img src="uploads/<?= htmlspecialchars($order['image_url']) ?>" alt="">
                            <?php else: ?>
                                📦
                            <?php endif; ?>
                        </div>
                        <div class="order-content">
                            <div class="order-code">#<?= $order['order_id'] ?></div>
                            <div class="order-product"><?= htmlspecialchars($order['product_name']) ?></div>
                            <div class="order-meta">Seller: <?= htmlspecialchars($order['seller_name']) ?></div>
                            <div class="order-meta">Qty: <?= $order['quantity'] ?> | <?= date('d M Y, H:i', strtotime($order['order_date'])) ?></div>
                            <span class="badge badge-<?= $order['status'] ?>"><?= ucfirst($order['status']) ?></span>
                            <div class="order-total"><?= formatRupiah($order['total_price']) ?></div>
                        </div>
                        <div class="order-actions">
                            <a href="view_order_detail.php?id=<?= $order['order_id'] ?>" class="btn-sm btn-detail">Detail</a>
                            
                            <?php if ($order['seller_phone']): ?>
                                <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $order['seller_phone']) ?>" 
                                   target="_blank" class="btn-sm btn-wa">Chat</a>
                            <?php endif; ?>
                            
                            <?php if ($order['status'] === 'pending'): ?>
                                <form method="POST" style="margin:0;" onsubmit="return confirm('Yakin batalkan pesanan ini?')">
                                    <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                    <button type="submit" name="cancel_order" class="btn-sm btn-cancel">Batal</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
