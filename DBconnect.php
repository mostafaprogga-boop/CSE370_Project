<?php
$dbHost = "localhost";
$dbUsername = "root";
$dbPassword = "";
$dbName = "lending_system";
// Create connection to the lending system database.
$conn = new mysqli($dbHost, $dbUsername, $dbPassword);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
if (!$conn->select_db($dbName)) {
    die("Database connection failed.");
}
?>
