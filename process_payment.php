<?php
session_start();
require 'dbconnect.php';

header('Content-Type: application/json');

// 1. Verify user is logged in
if (!isset($_SESSION['passenger_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized access. Please login.']);
    exit;
}

// 2. Sanitize and validate input
$ride_id = filter_var($_POST['ride_id'] ?? null, FILTER_VALIDATE_INT);
$amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);

if (!$ride_id || !$amount) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid ride ID or amount.']);
    exit;
}
 $response = [
        'success' => true,
        'transaction_id' => uniqid('txn_') // Generate a unique transaction ID
    ];
    echo json_encode($response);



// 3. Verify ride exists and has pending status
$stmt = $conn->prepare("SELECT id, status FROM ride_requests WHERE id = ? AND passenger_id = ?");
$stmt->bind_param("ii", $ride_id, $_SESSION['passenger_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Ride not found.']);
    exit;
}

$ride = $result->fetch_assoc();
if ($ride['status'] !== 'pending') {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'Ride already processed.']);
    exit;
}

// 4. Simulate GCash API call (replace with actual implementation)
try {
    $payment_successful = true; // Set to false to simulate failed payment
    
    if ($payment_successful) {
        // 5. Update ride status and record payment
        $conn->begin_transaction();
        
        // Update ride status
        $update_ride = $conn->prepare("UPDATE ride_requests SET status = 'paid' WHERE id = ?");
        $update_ride->bind_param("i", $ride_id);
        $update_ride->execute();
        
        // Record payment
        $record_payment = $conn->prepare("INSERT INTO payments (ride_id, amount, payment_method, transaction_id) VALUES (?, ?, 'GCash', ?)");
        $transaction_id = 'GC-' . uniqid() . '-' . time();
        $record_payment->bind_param("ids", $ride_id, $amount, $transaction_id);
        $record_payment->execute();
        
        $conn->commit();
        
        // 6. Generate receipt
        $receipt = [
            'transaction_id' => $transaction_id,
            'amount' => number_format($amount, 2),
            'date' => date('Y-m-d H:i:s'),
            'passenger_id' => $_SESSION['passenger_id'],
            'ride_id' => $ride_id
        ];
        
        // 7. Send success response
        echo json_encode([
            'success' => true,
            'message' => 'Payment processed successfully',
            'receipt' => $receipt,
            'transaction_id' => $transaction_id
        ]);
    } else {
        // Simulate failed payment
        throw new Exception("Payment processing failed. Please try again.");
    }
    
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'transaction_id' => $transaction_id ?? null
    ]);
} finally {
    $stmt->close();
    $conn->close();
}


?>
u