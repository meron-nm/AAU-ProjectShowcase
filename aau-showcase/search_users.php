<?php
include('includes/dbconnect.php');
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit();
}

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode([]);
    exit();
}

$like = '%' . mysqli_real_escape_string($conn, $q) . '%';

$stmt = mysqli_prepare($conn,
    "SELECT users.id, users.username, departments.name AS dept
     FROM users
     LEFT JOIN departments ON users.department_id = departments.id
     WHERE users.role = 'student'
       AND (users.username LIKE ? OR users.email LIKE ?)
     LIMIT 8");
mysqli_stmt_bind_param($stmt, "ss", $like, $like);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$out = [];
while ($row = mysqli_fetch_assoc($res)) {
    $out[] = [
        'id'       => (int)$row['id'],
        'username' => $row['username'],
        'dept'     => $row['dept'] ?? '',
    ];
}
mysqli_stmt_close($stmt);

echo json_encode($out);