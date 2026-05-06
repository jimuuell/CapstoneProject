<?php
session_start();
include('../includes/connection.php');

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit(json_encode(['error' => 'Unauthorized']));
}

$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $query = "SELECT a.*, 
              u.first_name, u.last_name,
              o.office_name,
              at.is_public
              FROM announcements a
              LEFT JOIN users u ON a.consultant_id = u.user_id
              LEFT JOIN consultants c ON a.consultant_id = c.consultant_id
              LEFT JOIN offices o ON c.office_id = o.office_id
              LEFT JOIN announcement_targets at ON a.announcement_id = at.announcement_id
              WHERE a.announcement_id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $consultant_name = $row['consultant_id'] === NULL 
            ? 'System Admin' 
            : $row['first_name'] . ' ' . $row['last_name'] . ($row['office_name'] ? ' (' . $row['office_name'] . ')' : '');
        
        // Fetch targeting information
        $target_query = "SELECT DISTINCT year_level, course, section FROM announcement_targets WHERE announcement_id = ? AND is_public = 0";
        $target_stmt = $conn->prepare($target_query);
        $target_stmt->bind_param('i', $id);
        $target_stmt->execute();
        $target_result = $target_stmt->get_result();
        
        $targets = [];
        while ($target_row = $target_result->fetch_assoc()) {
            $targets[] = $target_row;
        }
        
        echo json_encode([
            'announcement_id' => $row['announcement_id'],
            'subject' => $row['subject'],
            'content' => $row['content'],
            'expiration_date' => $row['expiration_date'],
            'status' => $row['status'],
            'created_at' => date('F d, Y h:i A', strtotime($row['created_at'])),
            'consultant_name' => $consultant_name,
            'is_public' => $row['is_public'],
            'targets' => $targets
        ]);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Announcement not found']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid ID']);
}
?>
