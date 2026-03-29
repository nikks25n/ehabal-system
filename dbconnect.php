<?php
$host = "sql100.infinityfree.com";           // ✅ Your InfinityFree MySQL hostname
$user = "if0_40965665";                     // ✅ Your InfinityFree DB username
$password = "2nicanica5";          // 🔐 Replace with your real password
$database = "if0_40965665_habal";          // ✅ Your full database name

$conn = new mysqli($host, $user, $password, $database); if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); } ?>

