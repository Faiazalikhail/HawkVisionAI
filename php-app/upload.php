<?php
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['video'])) {
    $targetDir = "uploads/";
    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $sessionId = gen_uuid();
    $videoFileType = strtolower(pathinfo($_FILES["video"]["name"], PATHINFO_EXTENSION));

    // Security Fix: Strict allowlist for file extensions
    $allowedExtensions = ['mp4', 'mov', 'avi', 'mkv'];
    if (!in_array($videoFileType, $allowedExtensions)) {
        die("Invalid file type. Only MP4, MOV, AVI, and MKV files are allowed.");
    }

    // Security Fix: Validate MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $_FILES["video"]["tmp_name"]);
    finfo_close($finfo);
    if (strpos($mime, 'video/') !== 0) {
        die("Invalid file content. Not a valid video.");
    }

    $fileName = $sessionId . "." . $videoFileType;
    $targetFile = $targetDir . $fileName;

    if (move_uploaded_file($_FILES["video"]["tmp_name"], $targetFile)) {
        // Fix permissions so Python Docker container can access it later if needed
        chmod($targetFile, 0644);

        $conn = getDbConnection();
        $stmt = $conn->prepare("INSERT INTO sessions (id, video_url) VALUES (?, ?)");
        $stmt->bind_param("ss", $sessionId, $targetFile);
        $stmt->execute();
        $stmt->close();
        $conn->close();

        $redisHost = getenv('REDIS_HOST') ?: 'redis';
        $redis = new Redis();
        try {
            $redis->connect($redisHost, 6379);
            $payload = json_encode([
                'session_id' => $sessionId,
                'video_path' => "/var/www/html/$targetFile"
            ]);
            $redis->lPush('raw_video_jobs', $payload);

            header("Location: player.php?id=" . $sessionId);
            exit();
        } catch (Exception $e) {
            die("Redis connection failed: " . $e->getMessage());
        }
    } else {
        die("Sorry, there was an error uploading your file.");
    }
} else {
    header("Location: index.php");
}
?>
