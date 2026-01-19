<?php
/**
 * SISKATRA - Add Product
 * Halaman untuk menambah produk baru (khusus seller)
 */
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'seller') {
    header("Location: login.php");
    exit;
}

include 'koneksi.php';

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// Ambil data kategori
$categories_stmt = $conn->prepare("SELECT * FROM categories ORDER BY category_name");
$categories_stmt->execute();
$result = $categories_stmt->get_result();
$categories = $result->fetch_all(MYSQLI_ASSOC);
$categories_stmt->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_name = trim($_POST['product_name'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);

    // Validasi input
    $errors = [];

    if (empty($product_name)) {
        $errors[] = "Nama produk tidak boleh kosong";
    } elseif (strlen($product_name) < 3) {
        $errors[] = "Nama produk minimal 3 karakter";
    }

    if ($price <= 0) {
        $errors[] = "Harga produk harus lebih dari 0";
    }

    if ($stock < 0) {
        $errors[] = "Stok tidak boleh negatif";
    }

    if ($category_id <= 0) {
        $errors[] = "Kategori produk harus dipilih";
    }

    // Handle image upload
    $image_path = null;
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        $max_size = 5 * 1024 * 1024; // 5MB

        if (!in_array($_FILES['product_image']['type'], $allowed_types)) {
            $errors[] = "Tipe file gambar harus JPG, JPEG, atau PNG";
        } elseif ($_FILES['product_image']['size'] > $max_size) {
            $errors[] = "Ukuran file gambar maksimal 5MB";
        } else {
            $upload_dir = 'uploads/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            $file_extension = pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION);
            $new_filename = 'produk_' . $user_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;

            if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                $image_path = $new_filename;
            } else {
                $errors[] = "Gagal mengupload gambar produk";
            }
        }
    }

    // Jika tidak ada error, insert ke database
    if (empty($errors)) {
        $insert_stmt = $conn->prepare("
            INSERT INTO products (product_name, price, stock, description, category_id, seller_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $insert_stmt->bind_param("sdisii", $product_name, $price, $stock, $description, $category_id, $user_id);

        if ($insert_stmt->execute()) {
            $product_id = $conn->insert_id;

            // Insert product image jika ada - PERBAIKAN: Tambah kolom seller_id
            if ($image_path) {
                $image_stmt = $conn->prepare("
                    INSERT INTO product_images (product_id, image_url, is_main, seller_id)
                    VALUES (?, ?, 1, ?)
                ");
                $image_stmt->bind_param("isi", $product_id, $image_path, $user_id);
                $image_stmt->execute();
                $image_stmt->close();
            }

            $message = "Produk berhasil ditambahkan!";
            $message_type = "success";

            // Reset form
            $_POST = [];
        } else {
            $message = "Gagal menambahkan produk: " . $conn->error;
            $message_type = "error";
        }
        $insert_stmt->close();
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Produk - SISKATRA</title>
    <link rel="icon" type="image/png" href="assets/logo_siskatrabaru.png">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Montserrat', sans-serif;
            background-color: #f5f7fa;
            min-height: 100vh;
        }

        .header {
            width: 100%;
            height: 180px;
            background: linear-gradient(135deg, #0046ad);
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
        }

        /* Gambar header */
        .header-image {
            width: 1200px;
            height: 180px;
            object-fit: cover;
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

        .header-content { text-align: center; }
        .header-content h1 { font-size: 28px; color: #FFD43B; margin-bottom: 5px; }
        .header-content p { font-size: 12px; opacity: 0.8; }

        .container {
            max-width: 600px;
            margin: -30px auto 30px;
            padding: 0 20px;
            position: relative;
            z-index: 10;
        }

        .form-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 30px;
        }

        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .form-header h2 {
            color: #0046ad;
            font-size: 24px;
            margin-bottom: 5px;
        }

        .form-header p {
            color: #666;
            font-size: 14px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #0046ad;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .image-upload-section {
            text-align: center;
            margin-bottom: 30px;
            padding: 20px;
            border: 2px dashed #e1e5e9;
            border-radius: 10px;
            background: #f8f9fa;
        }

        .image-preview {
            width: 120px;
            height: 120px;
            border-radius: 10px;
            background: #e1e5e9;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            color: #666;
            margin: 0 auto 15px;
            overflow: hidden;
        }

        .image-preview {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .camera-icon {
            width: 60px;   
            height: auto;
            opacity: 0.8;
        }

        .image-upload {
            position: relative;
            display: inline-block;
        }

        .image-upload input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .image-upload-btn {
            background: #0046ad;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            cursor: pointer;
            border: none;
            display: inline-block;
        }

        .price-stock-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .btn-group {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }

        .btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            font-family: inherit;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #0046ad;
            color: white;
        }

        .btn-primary:hover {
            background: #003d99;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #545b62;
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        @media (max-width: 480px) {
            .container {
                margin-top: -20px;
            }

            .form-card {
                padding: 20px;
            }

            .price-stock-row {
                grid-template-columns: 1fr;
            }

            .btn-group {
                flex-direction: column;
            }
        }
        
    </style>
</head>
<body>
    <div class="header">
        <a href="dashboard.php" class="back-btn">←</a>
        <img src="assets/banner_profile.png" alt="Profile Seller" class="header-image">
    </div>

    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="form-card">
            <div class="form-header">
                <h2>Tambah Produk Baru</h2>
                <p>Jual produk Anda di platform SISKATRA</p>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <div class="image-upload-section">
                        <div class="image-preview" id="imagePreview">
                            <img src="assets/kamera.gif" alt="Kamera" class="camera-icon">
                        </div>
                    <div class="image-upload">
                        <input type="file" name="product_image" id="productImage" accept="image/*">
                        <button type="button" class="image-upload-btn">Pilih Gambar Produk</button>
                    </div>
                    <p style="color: #666; font-size: 12px; margin-top: 10px;">Format: JPG, PNG. Maksimal 5MB</p>
                </div>

                <div class="form-group">
                    <label for="product_name">Nama Produk *</label>
                    <input type="text" id="product_name" name="product_name" value="<?php echo htmlspecialchars($_POST['product_name'] ?? ''); ?>" required>
                </div>

                <div class="price-stock-row">
                    <div class="form-group">
                        <label for="price">Harga (Rp) *</label>
                        <input type="number" id="price" name="price" value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>" min="0" step="100" required>
                    </div>

                    <div class="form-group">
                        <label for="stock">Stok *</label>
                        <input type="number" id="stock" name="stock" value="<?php echo htmlspecialchars($_POST['stock'] ?? ''); ?>" min="0" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="category_id">Kategori *</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Pilih Kategori</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo $category['category_id']; ?>" <?php echo (($_POST['category_id'] ?? '') == $category['category_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($category['category_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="description">Deskripsi Produk</label>
                    <textarea id="description" name="description" placeholder="Jelaskan detail produk Anda..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div class="btn-group">
                    <button type="submit" class="btn btn-primary">Tambah Produk</button>
                    <a href="dashboard.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Preview image
        document.getElementById('productImage').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('imagePreview').innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
                };
                reader.readAsDataURL(file);
            }
        });

        // Format harga
        document.getElementById('price').addEventListener('input', function(e) {
            // Remove non-numeric characters except decimal point
            let value = e.target.value.replace(/[^\d.]/g, '');
            e.target.value = value;
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const productName = document.getElementById('product_name').value.trim();
            const price = parseFloat(document.getElementById('price').value);
            const stock = parseInt(document.getElementById('stock').value);
            const categoryId = document.getElementById('category_id').value;

            if (productName.length < 3) {
                alert('Nama produk minimal 3 karakter!');
                e.preventDefault();
                return false;
            }

            if (price <= 0) {
                alert('Harga produk harus lebih dari 0!');
                e.preventDefault();
                return false;
            }

            if (stock < 0) {
                alert('Stok tidak boleh negatif!');
                e.preventDefault();
                return false;
            }

            if (!categoryId) {
                alert('Kategori produk harus dipilih!');
                e.preventDefault();
                return false;
            }
        });
    </script>
</body>
</html>