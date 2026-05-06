<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

// Security check: ensure user is a logged-in consultant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'consultant') {
    header('Location: ../auth/login.php');
    exit;
}

$availability_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$availability_id) { die("Invalid schedule ID."); }

// Fetch schedule details and current serving number
$stmt = $conn->prepare("SELECT available_date, time_start, currently_serving_queue_number FROM availability WHERE availability_id = ? AND consultant_id = ?");
$stmt->bind_param("ii", $availability_id, $_SESSION['user_id']);
$stmt->execute();
$schedule_details = $stmt->get_result()->fetch_assoc();
if (!$schedule_details) { die("Schedule not found or you do not own it."); }

// Fetch all appointments for this timeslot, ordered by queue number
$stmt = $conn->prepare("
    SELECT a.appointment_id, u.first_name, u.last_name,
           ROW_NUMBER() OVER(PARTITION BY a.availability_id ORDER BY a.appointment_id ASC) AS queue_number
    FROM appointments a
    JOIN users u ON a.consultee_id = u.user_id
    WHERE a.availability_id = ? AND a.status = 'confirmed'
    ORDER BY queue_number ASC
");
$stmt->bind_param("i", $availability_id);
$stmt->execute();
$appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="/CapstoneProject/assets/icon.png" />
    <title>Queue Manager</title>
    <style>
        /* Basic styling for clarity */
        body { font-family: sans-serif; padding: 20px; }
        .queue-list { list-style: none; padding: 0; }
        .queue-item { display: flex; align-items: center; gap: 15px; padding: 10px; border: 1px solid #ccc; margin-bottom: 5px; border-radius: 5px; }
        .queue-item.serving { background-color: #d4edda; border-color: #155724; }
        .queue-item.waiting { background-color: #fff3cd; }
        .controls { margin-top: 20px; }
        .btn { padding: 10px 15px; cursor: pointer; }
    </style>
</head>
<body>
    <h1>Queue Manager</h1>
    <p><strong>Date:</strong> <?= htmlspecialchars($schedule_details['available_date']) ?></p>
    <p><strong>Time:</strong> <?= htmlspecialchars(date('g:i A', strtotime($schedule_details['time_start']))) ?></p>

    <h3>Appointment Queue</h3>
    <ul class="queue-list">
        <?php foreach ($appointments as $appt):
            $class = '';
            if ($appt['queue_number'] == $schedule_details['currently_serving_queue_number']) {
                $class = 'serving';
            } elseif ($appt['queue_number'] > $schedule_details['currently_serving_queue_number']) {
                $class = 'waiting';
            }
        ?>
            <li class="queue-item <?= $class ?>">
                <strong>#<?= htmlspecialchars($appt['queue_number']) ?></strong>
                <span><?= htmlspecialchars($appt['first_name'] . ' ' . $appt['last_name']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="controls">
        <button class="btn" onclick="updateQueue(<?= $availability_id ?>, <?= $schedule_details['currently_serving_queue_number'] + 1 ?>)">Serve Next Person</button>
    </div>

    <script>
        function updateQueue(availabilityId, nextQueueNumber) {
            if (confirm('Are you sure you want to call the next person in the queue?')) {
                fetch('update_queue_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        availability_id: availabilityId,
                        next_queue_number: nextQueueNumber
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        window.location.reload(); // Reload to show updated status
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }
    </script>
</body>
</html>
