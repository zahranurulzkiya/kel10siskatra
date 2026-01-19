<?php
session_start();
include 'koneksi.php';

// Handle POST request to mark story as viewed
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['story_id']) && isset($_POST['viewer_id'])) {
        $story_id = intval($_POST['story_id']);
        $viewer_id = intval($_POST['viewer_id']);
        
        // Check if already viewed
        $check_stmt = $conn->prepare("SELECT view_id FROM story_views WHERE story_id = ? AND viewer_id = ?");
        $check_stmt->bind_param("ii", $story_id, $viewer_id);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows === 0) {
            // Insert view
            $insert_stmt = $conn->prepare("INSERT INTO story_views (story_id, viewer_id) VALUES (?, ?)");
            $insert_stmt->bind_param("ii", $story_id, $viewer_id);
            $insert_stmt->execute();
            
            // Update view count in stories table
            $update_stmt = $conn->prepare("UPDATE stories SET views_count = views_count + 1 WHERE story_id = ?");
            $update_stmt->bind_param("i", $story_id);
            $update_stmt->execute();
        }
        
        echo json_encode(['success' => true]);
        exit;
    }
}

// Handle GET request to view individual story
if (isset($_GET['id'])) {
    $story_id = intval($_GET['id']);
    
    $stmt = $conn->prepare("
        SELECT s.*, u.username, u.full_name, u.phone
        FROM stories s
        INNER JOIN users u ON s.seller_id = u.id
        WHERE s.story_id = ? AND s.expires_at > NOW()
    ");
    $stmt->bind_param("i", $story_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($story = $result->fetch_assoc()) {
        // If user is logged in, mark as viewed
        if (isset($_SESSION['user_id'])) {
            $viewer_id = $_SESSION['user_id'];
            $check_stmt = $conn->prepare("SELECT view_id FROM story_views WHERE story_id = ? AND viewer_id = ?");
            $check_stmt->bind_param("ii", $story_id, $viewer_id);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows === 0) {
                $insert_stmt = $conn->prepare("INSERT INTO story_views (story_id, viewer_id) VALUES (?, ?)");
                $insert_stmt->bind_param("ii", $story_id, $viewer_id);
                $insert_stmt->execute();
                
                $update_stmt = $conn->prepare("UPDATE stories SET views_count = views_count + 1 WHERE story_id = ?");
                $update_stmt->bind_param("i", $story_id);
                $update_stmt->execute();
            }
        }
        
        // Display story
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Story - <?= htmlspecialchars($story['username']) ?> - SISKATRA</title>
            <style>
                body {
                    margin: 0;
                    padding: 0;
                    background: #000;
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    min-height: 100vh;
                }
                
                .story-container {
                    max-width: 400px;
                    width: 100%;
                    height: 100vh;
                    position: relative;
                    background: #000;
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
                    width: 100%;
                    height: 100%;
                    object-fit: contain;
                }
                
                .story-info {
                    position: absolute;
                    bottom: 0;
                    left: 0;
                    right: 0;
                    background: linear-gradient(transparent, rgba(0,0,0,0.8));
                    color: white;
                    padding: 20px;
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
                }
                
                .back-btn {
                    position: absolute;
                    top: 20px;
                    left: 20px;
                    background: rgba(255,255,255,0.2);
                    color: white;
                    border: none;
                    padding: 10px 15px;
                    border-radius: 50%;
                    cursor: pointer;
                    font-size: 18px;
                }
                
                .expiry {
                    position: absolute;
                    top: 20px;
                    right: 20px;
                    color: white;
                    font-size: 12px;
                    background: rgba(0,0,0,0.5);
                    padding: 5px 10px;
                    border-radius: 10px;
                }
            </style>
        </head>
        <body>
            <div class="story-container">
                <button class="back-btn" onclick="window.history.back()">←</button>
                <div class="expiry">
                    <?php 
                    $expiry = new DateTime($story['expires_at']);
                    $now = new DateTime();
                    $diff = $now->diff($expiry);
                    echo "Hilang dalam " . $diff->h . "j " . $diff->i . "m";
                    ?>
                </div>
                
                <div class="story-media">
                    <?php if ($story['media_type'] === 'image'): ?>
                        <img src="story_uploads/<?= htmlspecialchars($story['media_url']) ?>" alt="Story">
                    <?php else: ?>
                        <video src="story_uploads/<?= htmlspecialchars($story['media_url']) ?>" controls autoplay></video>
                    <?php endif; ?>
                </div>
                
                <div class="story-info">
                    <div class="story-user">
                        <img src="assets/story1.png" alt="<?= htmlspecialchars($story['username']) ?>">
                        <div>
                            <strong><?= htmlspecialchars($story['username']) ?></strong>
                            <div style="font-size: 12px;"><?= $story['views_count'] ?> dilihat</div>
                        </div>
                    </div>
                    <?php if ($story['caption']): ?>
                        <div style="margin-bottom: 10px;"><?= htmlspecialchars($story['caption']) ?></div>
                    <?php endif; ?>
                    <a href="https://wa.me/<?= preg_replace('/\D/', '', $story['phone']) ?>?text=Halo%20<?= urlencode($story['username']) ?>%2C%20saya%20tertarik%20dengan%20story%20Anda%20di%20SISKATRA" 
                       target="_blank" 
                       style="background: #25D366; color: white; padding: 10px 15px; border-radius: 20px; text-decoration: none; display: inline-block;">
                       Chat Seller
                    </a>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// If no valid story ID or story expired
header("Location: dashboard.php");
exit;
?>