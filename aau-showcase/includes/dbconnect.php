<?php
$servername = "localhost:3308";
$username   = "root";
$password   = "";
$dbname     = "aau_showcase";

$conn = mysqli_connect($servername, $username, $password, $dbname);
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}
