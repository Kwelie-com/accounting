<?php
require_once('components/auth.php');

if (isset($_GET['action'])) {
    if ($_GET['action'] === 'dismiss_quickstart') {
        if (isset($_SESSION['user_id'])) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET has_seen_quickstart = 1 WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);

                unset($_SESSION['show_quickstart']);

                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
            } catch (PDOException $e) {
                header('Content-Type: application/json');
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Database error.']);
            }
        } else {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Not logged in.']);
        }
        exit;
    }
}

http_response_code(400);
echo "Invalid request.";
