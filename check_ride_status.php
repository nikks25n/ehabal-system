<?php
session_start();
include 'dbconnect.php'; // Your database connection

$passenger_id = $_SESSION['passenger_id'] ?? 0;

$query = "SELECT * FROM rides WHERE passenger_id = ? ORDER BY id DESC LIMIT 1";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $passenger_id);
$stmt->execute();
$result = $stmt->get_result();

if ($ride = $result->fetch_assoc()) {
    echo "<p><strong>Status:</strong> " . htmlspecialchars($ride['status']) . "</p>";
    echo "<p><strong>From:</strong> " . htmlspecialchars($ride['pickup']) . "</p>";
    echo "<p><strong>To:</strong> " . htmlspecialchars($ride['destination']) . "</p>";
    echo "<p><strong>Fare:</strong> ₱" . htmlspecialchars($ride['fare']) . "</p>";

    if ($ride['status'] === 'accepted') {
        // ✅ Insert your code here:
        $driverQuery = "SELECT fullname FROM drivers WHERE id = ?";
        $stmt = $conn->prepare($driverQuery);
        $stmt->bind_param("i", $ride['driver_id']);
        $stmt->execute();
        $driverResult = $stmt->get_result();
        $driver = $driverResult->fetch_assoc();
        echo "<p><strong>Driver:</strong> " . htmlspecialchars($driver['fullname']) . "</p>";
    }
} else {
    echo "No ride found.";
}
?>
