<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "lending_system";
// Create connection to the lending system database.
$conn = new mysqli($servername, $username, $password);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
if (!$conn->select_db($dbname)) {
    die("Database connection failed.");
}
?>
