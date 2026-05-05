<?php
require 'db.php';
header('Content-Type: application/json');

if (!isset($_GET['id'])) {
    echo json_encode(['error' => 'Missing session ID']);
    die();
}

$sessionId = $_GET['id'];
$conn = getDbConnection();

$stmt = $conn->prepare("SELECT id, video_url, fps, status FROM sessions WHERE id = ?");
$stmt->bind_param("s", $sessionId);
$stmt->execute();
$sessionResult = $stmt->get_result();

if ($sessionResult->num_rows === 0) {
    echo json_encode(['error' => 'Session not found']);
    die();
}

$session = $sessionResult->fetch_assoc();

$stmt = $conn->prepare("SELECT track_data FROM session_tracks WHERE session_id = ? ORDER BY id DESC LIMIT 1");
$stmt->bind_param("s", $sessionId);
$stmt->execute();
$trackResult = $stmt->get_result();

if ($trackResult->num_rows > 0) {
    $trackRow = $trackResult->fetch_assoc();
    $session['track_data'] = json_decode($trackRow['track_data'], true);
} else {
    $session['track_data'] = null;
}

echo json_encode($session);
?>
