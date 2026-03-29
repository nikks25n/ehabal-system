<?php
session_start();
require 'dbconnect.php';

// Function to fetch current ride information
function getCurrentRideInfo($conn, $passenger_id) {
    $sql = "SELECT rr.id, rr.pickup_location, rr.destination, rr.fare, rr.status, d.full_name AS driver_name
            FROM ride_requests rr
            LEFT JOIN drivers d ON rr.driver_id = d.driver_id
            WHERE rr.passenger_id = ? AND rr.status IN ('accepted', 'in progress', 'completed')";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $passenger_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        return $result->fetch_assoc();
    } else {
        return null;
    }
}

// Get passenger ID from session
$passenger_id = $_SESSION['passenger_id'] ?? null;

if (!$passenger_id) {
    http_response_code(400); // Bad Request
    echo "Error: Passenger not logged in.";
    exit;
}

// Fetch current ride information
$currentRide = getCurrentRideInfo($conn, $passenger_id);

if ($currentRide) {
    $pickup = htmlspecialchars($currentRide['pickup_location']);
    $destination = htmlspecialchars($currentRide['destination']);
    $fare = number_format((float)$currentRide['fare'], 2, '.', '');
    $status = htmlspecialchars($currentRide['status']);
    $driver_name = htmlspecialchars($currentRide['driver_name'] ?? 'Not assigned yet');

    echo "<div class='ride-info'>";
    echo "Driver: " . $driver_name . "<br>";
    echo "From: " . $pickup . "<br>";
    echo "To: " . $destination . "<br>";
    echo "Fare: ₱" . $fare . "<br>";
    echo "Status: " . $status . "<br>";
    echo "</div>";
} else {
    echo "<p>No current ride found.</p>";
}

$conn->close();
?>
