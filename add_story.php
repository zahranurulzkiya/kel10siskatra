<?php
session_start();
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'seller') {
    header("Location: login.php");
    exit;
}

include 'koneksi.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $seller_id = $_SESSION['user_id'];
    $caption = $_POST['caption'] ?? '';

    if (isset($_FILES['media']) && $_FILES['media']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'video/mp4', 'video/quicktime'];
        $file_type = $_FILES['media']['type'];
        $file_size = $_FILES['media']['size'];

        if (!in_array($file_type, $allowed_types)) {
            $error = 'Format file tidak didukung.';
        } elseif ($file_size > 50 * 1024 * 1024) {
            $error = 'Ukuran file maksimal 50MB.';
        } else {
            $upload_dir = 'story_uploads/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            $ext = pathinfo($_FILES['media']['name'], PATHINFO_EXTENSION);
            $filename = 'story_' . time() . '_' . uniqid() . '.' . $ext;

            if (move_uploaded_file($_FILES['media']['tmp_name'], $upload_dir . $filename)) {
                $media_type = strpos($file_type, 'video') !== false ? 'video' : 'image';

                $stmt = $conn->prepare("
                    INSERT INTO stories (seller_id, media_url, media_type, caption, expires_at)
                    VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))
                ");
                $stmt->bind_param("isss", $seller_id, $filename, $media_type, $caption);

                if ($stmt->execute()) {
                    $message = 'Story berhasil ditambahkan!';
                    header("refresh:2;url=dashboard.php");
                } else {
                    $error = 'Gagal menyimpan story.';
                }
            } else {
                $error = 'Upload gagal.';
            }
        }
    } else {
        $error = 'Silakan pilih file.';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tambah Story - SISKATRA</title>
<link rel="icon" href="assets/logo_siskatrabaru.png">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
*{margin:0;padding:0;box-sizing:border-box}
body{
    font-family:'Montserrat',sans-serif;
    background:#f5f7fa;
}

/* HEADER */
.header{
    width:100%;
    height:180px;
    position:relative;
}
.header img{
    width:100%;
    height:100%;
    object-fit:cover;
}
.back-btn{
    position:absolute;
    top:20px;
    left:20px;
    background:rgba(255,255,255,.9);
    padding:10px 14px;
    border-radius:10px;
    text-decoration:none;
    color:#333;
    font-weight:600;
}

/* CONTAINER */
.container{
    max-width:520px;
    margin:-70px auto 40px;
    padding:0 20px;
}
.card{
    background:#fff;
    border-radius:20px;
    padding:30px;
    box-shadow:0 15px 35px rgba(0,0,0,.15);
}

/* HEADER CONTENT */
.header-content{
    text-align:center;
    margin-bottom:25px;
}
.header-content h1{
    font-size:22px;
    color:#0046ad;
}
.header-content p{
    font-size:13px;
    color:#666;
}

/* FORM */
.form-group{margin-bottom:20px}
label{
    font-weight:600;
    font-size:14px;
    margin-bottom:6px;
    display:block;
}
.form-control{
    width:100%;
    padding:12px 14px;
    border-radius:10px;
    border:2px solid #e1e5e9;
}
textarea{min-height:100px}

/* UPLOAD */
.file-upload-input{
    width:100%;
    padding:14px;
    border:2px dashed #cfd6dc;
    border-radius:12px;
    background:#f9fafb;
    cursor:pointer;
}
.preview-container{
    text-align:center;
    margin-top:15px;
}
.preview-image,.preview-video{
    max-width:100%;
    max-height:260px;
    border-radius:12px;
    display:none;
}

/* INFO */
.info-box{
    background:#eef4ff;
    border-left:4px solid #0046ad;
    padding:14px;
    border-radius:12px;
    margin-bottom:20px;
}

/* BUTTON */
.btn-submit{
    width:100%;
    padding:14px;
    background:#0046ad;
    color:#fff;
    border:none;
    border-radius:12px;
    font-weight:600;
    cursor:pointer;
}

/* MESSAGE */
.message{
    padding:14px;
    border-radius:10px;
    margin-bottom:20px;
    text-align:center;
}
.success{background:#d4edda;color:#155724}
.error{background:#f8d7da;color:#721c24}
</style>
</head>

<body>

<div class="header">
    <img src="assets/profileseller.png" alt="Profile Seller">
    <a href="dashboard.php" class="back-btn"><i class="fas fa-arrow-left"></i></a>
</div>

<div class="container">
<div class="card">

<div class="header-content">
    <h1><i class="fas fa-camera"></i> Tambah Story</h1>
    <p>Story akan hilang otomatis dalam 24 jam</p>
</div>

<?php if($message): ?>
<div class="message success"><?= $message ?></div>
<?php endif; ?>

<?php if($error): ?>
<div class="message error"><?= $error ?></div>
<?php endif; ?>

<div class="info-box">
    <ul>
        <li>Format: JPG, PNG, GIF, MP4</li>
        <li>Maksimal ukuran 50MB</li>
        <li>Story aktif 24 jam</li>
    </ul>
</div>

<form method="POST" enctype="multipart/form-data" id="storyForm">
    <div class="form-group">
        <label>Caption (opsional)</label>
        <textarea name="caption" class="form-control"><?= htmlspecialchars($_POST['caption'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label>Foto / Video</label>
        <input type="file" name="media" id="media" class="file-upload-input" accept="image/*,video/*" required>
    </div>

    <div class="preview-container">
        <img id="imagePreview" class="preview-image">
        <video id="videoPreview" class="preview-video" controls></video>
    </div>

    <button class="btn-submit"><i class="fas fa-upload"></i> Upload Story</button>
</form>

</div>
</div>

<script>
const media=document.getElementById('media');
const img=document.getElementById('imagePreview');
const vid=document.getElementById('videoPreview');

media.addEventListener('change',()=>{
    const f=media.files[0];
    if(!f)return;
    if(f.type.startsWith('image')){
        img.src=URL.createObjectURL(f);
        img.style.display='block';
        vid.style.display='none';
    }else{
        vid.src=URL.createObjectURL(f);
        vid.style.display='block';
        img.style.display='none';
    }
});
</script>

</body>
</html>
