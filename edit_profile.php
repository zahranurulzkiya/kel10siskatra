<?php
/**
 * SISKATRA - Edit Profile
 * Halaman untuk mengedit profil user (buyer/seller)
 */
session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

include 'koneksi.php';

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Ambil data user saat ini
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validasi input
    $errors = [];

    if (empty($username)) {
        $errors[] = "Username tidak boleh kosong";
    } elseif (strlen($username) < 3) {
        $errors[] = "Username minimal 3 karakter";
    }

    // Cek username unik (kecuali username sendiri)
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $check_stmt->bind_param("si", $username, $user_id);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $errors[] = "Username sudah digunakan";
    }

    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid";
    }

    // Jika ada password baru
    if (!empty($new_password)) {
        if (empty($current_password)) {
            $errors[] = "Password saat ini diperlukan untuk mengubah password";
        } elseif (!password_verify($current_password, $user['password'])) {
            $errors[] = "Password saat ini salah";
        } elseif (strlen($new_password) < 6) {
            $errors[] = "Password baru minimal 6 karakter";
        } elseif ($new_password !== $confirm_password) {
            $errors[] = "Konfirmasi password tidak cocok";
        }
    }

    // Handle avatar upload
    $avatar_path = $user['avatar'];
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        $max_size = 2 * 1024 * 1024; // 2MB

        if (!in_array($_FILES['avatar']['type'], $allowed_types)) {
            $errors[] = "Tipe file avatar harus JPG, JPEG, atau PNG";
        } elseif ($_FILES['avatar']['size'] > $max_size) {
            $errors[] = "Ukuran file avatar maksimal 2MB";
        } else {
            $upload_dir = 'uploads/avatars/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            $file_extension = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
            $new_filename = 'avatar_' . $user_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;

            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $upload_path)) {
                // Hapus avatar lama jika ada
                if ($user['avatar'] && file_exists('uploads/' . $user['avatar'])) {
                    unlink('uploads/' . $user['avatar']);
                }
                $avatar_path = 'avatars/' . $new_filename;
            } else {
                $errors[] = "Gagal mengupload avatar";
            }
        }
    }

    if (empty($errors)) {
        // Update data
        $update_fields = [];
        $update_values = [];
        $update_types = "";

        $update_fields[] = "username = ?";
        $update_values[] = $username;
        $update_types .= "s";

        $update_fields[] = "phone = ?";
        $update_values[] = $phone;
        $update_types .= "s";

        $update_fields[] = "email = ?";
        $update_values[] = $email;
        $update_types .= "s";

        $update_fields[] = "avatar = ?";
        $update_values[] = $avatar_path;
        $update_types .= "s";

        if (!empty($new_password)) {
            $update_fields[] = "password = ?";
            $update_values[] = password_hash($new_password, PASSWORD_DEFAULT);
            $update_types .= "s";
        }

        $update_values[] = $user_id;
        $update_types .= "i";

        $update_sql = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param($update_types, ...$update_values);

        if ($update_stmt->execute()) {
            // Update session
            $_SESSION['username'] = $username;

            $message = "Profil berhasil diperbarui!";
            $message_type = "success";

            // Refresh user data
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
        } else {
            $message = "Gagal memperbarui profil!";
            $message_type = "error";
        }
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
    <title>Edit Profil - SISKATRA</title>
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
        .form-group input[type="email"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            transition: border-color 0.3s;
        }

        .form-group input:focus {
            outline: none;
            border-color: #0046ad;
        }

        .avatar-section {
            text-align: center;
            margin-bottom: 30px;
        }

        .avatar-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: #FFD43B;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            color: white;
            margin: 0 auto 15px;
            overflow: hidden;
            border: 3px solid #e1e5e9;
        }

        .avatar-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .avatar-upload {
            position: relative;
            display: inline-block;
        }

        .avatar-upload input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .avatar-upload-btn {
            background: #0046ad;
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13px;
            cursor: pointer;
            border: none;
            display: inline-block;
        }

        .password-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
        }

        .password-section h3 {
            color: #0046ad;
            font-size: 16px;
            margin-bottom: 15px;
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
                <h2>Edit Profil</h2>
                <p>Perbarui informasi akun Anda</p>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <div class="avatar-section">
                    <div class="avatar-preview" id="avatarPreview">
                        <?php if ($user['avatar'] && file_exists('uploads/' . $user['avatar'])): ?>
                            <img src="uploads/<?php echo htmlspecialchars($user['avatar']); ?>" alt="Avatar">
                        <?php else: ?>
                            <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                        <?php endif; ?>
                    </div>
                    <div class="avatar-upload">
                        <input type="file" name="avatar" id="avatarInput" accept="image/*">
                        <button type="button" class="avatar-upload-btn">Pilih Foto</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="phone">Nomor HP</label>
                    <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="Contoh: 081234567890">
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" placeholder="Contoh: nama@email.com">
                </div>

                <div class="password-section">
                    <h3>Ubah Password (Opsional)</h3>

                    <div class="form-group">
                        <label for="current_password">Password Saat Ini</label>
                        <input type="password" id="current_password" name="current_password" placeholder="Masukkan password saat ini">
                    </div>

                    <div class="form-group">
                        <label for="new_password">Password Baru</label>
                        <input type="password" id="new_password" name="new_password" placeholder="Minimal 6 karakter">
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Konfirmasi Password Baru</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password baru">
                    </div>
                </div>

                <div class="btn-group">
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    <a href="<?php echo $role === 'seller' ? 'profile_seller.php' : 'profile_buyer.php'; ?>" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Preview avatar
        document.getElementById('avatarInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('avatarPreview').innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
                };
                reader.readAsDataURL(file);
            }
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;

            if (newPassword && newPassword !== confirmPassword) {
                alert('Konfirmasi password tidak cocok!');
                e.preventDefault();
                return false;
            }

            if (newPassword && newPassword.length < 6) {
                alert('Password baru minimal 6 karakter!');
                e.preventDefault();
                return false;
            }
        });
    </script>
</body>
</html>
