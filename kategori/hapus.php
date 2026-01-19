<?php
/**
 * SISKATRA - Hapus Kategori
 * FIXED: Using PDO instead of mysqli for consistency
 */
session_start();

if (!isset($_SESSION['username'])) {
    header('Location: ../login.php');
    exit();
}

if (!in_array($_SESSION['role'], ['admin', 'seller'])) {
    header('Location: ../dashboard.php');
    exit();
}

include '../koneksi.php';

$category_id = (int)($_GET['id'] ?? 0);
$token = $_GET['token'] ?? '';

// Validasi token CSRF
if (!$token || $token !== ($_SESSION['csrf_token'] ?? '')) {
    header('Location: index.php?error=' . urlencode('Token keamanan tidak valid!'));
    exit();
}

if ($category_id <= 0) {
    header('Location: index.php?error=' . urlencode('ID kategori tidak valid!'));
    exit();
}

try {
    // Cek apakah kategori digunakan oleh produk
    $check_stmt = $pdo->prepare("SELECT COUNT(*) as total FROM products WHERE category_id = ?");
    $check_stmt->execute([$category_id]);
    $result = $check_stmt->fetch();
    
    if ($result['total'] > 0) {
        header('Location: index.php?error=' . urlencode('Kategori tidak bisa dihapus karena masih digunakan oleh ' . $result['total'] . ' produk!'));
        exit();
    }
    
    // Ambil info kategori untuk hapus icon
    $cat_stmt = $pdo->prepare("SELECT category_icon FROM categories WHERE category_id = ?");
    $cat_stmt->execute([$category_id]);
    $category = $cat_stmt->fetch();
    
    // Hapus kategori
    $delete_stmt = $pdo->prepare("DELETE FROM categories WHERE category_id = ?");
    $delete_stmt->execute([$category_id]);
    
    // Hapus icon file jika ada
    if ($category && $category['category_icon'] && file_exists('../assets/' . $category['category_icon'])) {
        unlink('../assets/' . $category['category_icon']);
    }
    
    header('Location: index.php?success=' . urlencode('Kategori berhasil dihapus!'));
} catch (PDOException $e) {
    header('Location: index.php?error=' . urlencode('Gagal menghapus kategori!'));
}
exit();
?>