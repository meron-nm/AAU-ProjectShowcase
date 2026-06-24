<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php"); exit();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php"); exit();
}

$id = intval($_GET['id']);

$stmt = mysqli_prepare($conn,
    "SELECT id, title, document_path, status, student_id FROM projects WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$project = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$project) {
    header("Location: index.php"); exit();
}

$user_id   = $_SESSION['user_id'] ?? 0;
$user_role = $_SESSION['role']    ?? '';
$is_owner  = ($user_id === (int)$project['student_id']);
$is_admin  = ($user_role === 'admin');

if ($project['status'] !== 'approved' && !$is_owner && !$is_admin) {
    header("Location: login.php"); exit();
}

$base_dir = dirname(__FILE__)."/";
$filepath = $base_dir . $project['document_path'];

if (!file_exists($filepath)) {
    die("File not found. It may have been removed.");
}

if (!isset($_SESSION['downloaded_projects'])) $_SESSION['downloaded_projects'] = [];
if (!in_array($id, $_SESSION['downloaded_projects'])) {
    $upd = mysqli_prepare($conn, "UPDATE projects SET download_count = download_count + 1 WHERE id = ?");
    mysqli_stmt_bind_param($upd, "i", $id);
    mysqli_stmt_execute($upd);
    mysqli_stmt_close($upd);
    $_SESSION['downloaded_projects'][] = $id;
}

$safe_title = preg_replace('/[^A-Za-z0-9_\- ]/', '', $project['title']);
$filename   = ($safe_title ?: 'report') . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($filepath));
header('Cache-Control: no-cache, must-revalidate');
readfile($filepath);
exit();