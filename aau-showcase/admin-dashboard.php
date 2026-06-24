<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php"); exit();
}

$message = $message_type = "";

$cols = mysqli_fetch_assoc(mysqli_query($conn, "SHOW COLUMNS FROM projects LIKE 'status'"));
if ($cols && strpos($cols['Type'], 'draft') === false)
    mysqli_query($conn, "ALTER TABLE projects MODIFY COLUMN status ENUM('draft','pending','approved','rejected') DEFAULT 'pending'");

$cc = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'avatar_path'");
if (mysqli_num_rows($cc) == 0)
    mysqli_query($conn, "ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL");

if (isset($_GET['action']) && $_GET['action']==='approve' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = mysqli_prepare($conn,"UPDATE projects SET status='approved', rejection_reason=NULL WHERE id=?");
    mysqli_stmt_bind_param($stmt,"i",$id);

    if (mysqli_stmt_execute($stmt)) {
        $message="Project approved and published.";
        $message_type="success";
    }

    mysqli_stmt_close($stmt);
}

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['reject_id'])) {
    $id = intval($_POST['reject_id']);
    $reason = trim($_POST['rejection_reason'] ?? '');

    $cc = mysqli_query($conn,"SHOW COLUMNS FROM projects LIKE 'rejection_reason'");

    if (mysqli_num_rows($cc)==0)
        mysqli_query($conn,"ALTER TABLE projects ADD COLUMN rejection_reason TEXT NULL AFTER status");

    $stmt = mysqli_prepare($conn,"UPDATE projects SET status='rejected', rejection_reason=? WHERE id=?");
    mysqli_stmt_bind_param($stmt,"si",$reason,$id);

    if (mysqli_stmt_execute($stmt)) {
        $message="Project rejected.";
        $message_type="success";
    } else {
        $message="Error updating project.";
        $message_type="danger";
    }

    mysqli_stmt_close($stmt);
}

$pending = mysqli_query($conn,
    "SELECT projects.*, users.username AS student_name, departments.name AS dept_name
     FROM projects
     JOIN users ON projects.student_id = users.id
     JOIN departments ON projects.department_id = departments.id
     WHERE projects.status='pending'
     ORDER BY projects.id DESC");

$all_students = mysqli_query($conn,
    "SELECT u.id, u.username, u.full_name, u.email, u.bio,
            d.name AS dept_name,
            u.avatar_path,
            (SELECT COUNT(*) FROM projects p WHERE p.student_id=u.id AND p.status='approved') AS approved_count,
            (SELECT COUNT(*) FROM projects p WHERE p.student_id=u.id AND p.status='pending') AS pending_count,
            (SELECT COUNT(*) FROM projects p WHERE p.student_id=u.id) AS total_count
     FROM users u
     LEFT JOIN departments d ON u.department_id=d.id
     WHERE u.role='student'
     ORDER BY u.id DESC");

$student_count_all = mysqli_num_rows($all_students);

$stats = mysqli_query($conn,
    "SELECT
        (SELECT COUNT(*) FROM projects WHERE status='pending') AS pending_count,
        (SELECT COUNT(*) FROM projects WHERE status='approved') AS approved_count,
        (SELECT COUNT(*) FROM projects WHERE status='rejected') AS rejected_count,
        (SELECT COUNT(*) FROM users WHERE role='student') AS student_count");

$s = mysqli_fetch_assoc($stats);

include('includes/header.php');
?>

<div class="page-hero">
    <div class="page-hero-inner fade-up">
        <div class="hero-accent-line"></div>
        <h2>Moderation Console</h2>
        <p>Review project submissions and manage student accounts.</p>
    </div>
</div>

<?php include('includes/footer.php'); ?>