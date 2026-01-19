<?php
/**
 * SISKATRA - Hapus Produk (FIXED)
 * FIXED: Improved security with proper token validation
 * FIXED: Better error handling and image cleanup
 */
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'seller') {
    header('Location: login.php');
    exit();
}

include 'koneksi.php';

$product_id = (int)($_GET['id'] ?? 0);
$token = $_GET['token'] ?? '';

// Validasi token keamanan
if (empty($token)) {
    die("Akses ditolak: token tidak ditemukan.");
}

// Generate expected token using session ID and product ID
$session_id = session_id();
if (empty($session_id)) {
    die("Akses ditolak: session tidak valid.");
}

$expected_token = hash('sha256', $session_id . $product_id);

if (!hash_equals($expected_token, $token)) {
    die("Akses ditolak: token tidak valid.");
}

if ($product_id <= 0) {
    die("ID produk tidak valid.");
}

// Ambil data produk dengan semua gambar
$stmt = $conn->prepare("
    SELECT p.product_id, p.seller_id, GROUP_CONCAT(pi.image_url) as images
    FROM products p 
    LEFT JOIN product_images pi ON p.product_id = pi.product_id
    WHERE p.product_id = ?
    GROUP BY p.product_id
");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Produk tidak ditemukan.");
}

$product = $result->fetch_assoc();

// Pastikan produk milik seller ini
if ($product['seller_id'] != $_SESSION['user_id']) {
    die("Anda tidak berhak menghapus produk ini.");
}

// Mulai transaksi
$conn->begin_transaction();

try {
    // Hapus product_images dari database
    $delete_images_stmt = $conn->prepare("DELETE FROM product_images WHERE product_id = ?");
    $delete_images_stmt->bind_param("i", $product_id);
    $delete_images_stmt->execute();
    
    // Hapus produk dari database
    $delete_product_stmt = $conn->prepare("DELETE FROM products WHERE product_id = ? AND seller_id = ?");
    $delete_product_stmt->bind_param("ii", $product_id, $_SESSION['user_id']);
    $delete_product_stmt->execute();
    
    // Commit transaksi
    $conn->commit();
    
    // Hapus file gambar dari folder uploads/ (setelah commit berhasil)
    if (!empty($product['images'])) {
        $image_files = explode(',', $product['images']);
        foreach ($image_files as $image_file) {
            if (!empty($image_file)) {
                $file_path = __DIR__ . '/uploads/' . trim($image_file);
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
        }
    }
    
    header("Location: dashboard.php?status=product_deleted");
} catch (Exception $e) {
    // Rollback jika terjadi error
    $conn->rollback();
    die("Gagal menghapus produk: " . $e->getMessage());
}

exit();
?>