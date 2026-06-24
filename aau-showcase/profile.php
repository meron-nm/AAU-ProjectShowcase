<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

foreach (['rejection_reason TEXT NULL', 'download_count INT NOT NULL DEFAULT 0'] as $col_def) {
    $col_name = explode(' ', $col_def)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM projects LIKE '$col_name'");
    if (mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE projects ADD COLUMN $col_def");
}
$cols = mysqli_fetch_assoc(mysqli_query($conn, "SHOW COLUMNS FROM projects LIKE 'status'"));
if ($cols && strpos($cols['Type'], 'draft') === false)
    mysqli_query($conn, "ALTER TABLE projects MODIFY COLUMN status ENUM('draft','pending','approved','rejected') DEFAULT 'pending'");

foreach (['full_name VARCHAR(120) NULL AFTER username', 'avatar_path VARCHAR(255) NULL'] as $col_def) {
    $col_name = explode(' ', $col_def)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE '$col_name'");
    if (mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE users ADD COLUMN $col_def");
}

$avatar_dir = dirname(__FILE__) . "/uploads/avatars/";
if (!is_dir($avatar_dir)) mkdir($avatar_dir, 0755, true);

$htaccess = dirname(__FILE__) . "/uploads/.htaccess";
if (!file_exists($htaccess))
    file_put_contents($htaccess, "php_flag engine off\nOptions -ExecCGI\nAddType text/plain .php .php3 .php4 .php5 .phtml .pht\n");

$message      = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_avatar') {
    $file = $_FILES['avatar'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $message = "No file received or upload error. Please try again.";
        $message_type = "danger";
    } else {
        $finfo    = new finfo(FILEINFO_MIME_TYPE);
        $mime     = $finfo->file($file['tmp_name']);
        $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $allowed_exts  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (!in_array($ext, $allowed_exts) || !in_array($mime, $allowed_mimes)) {
            $message = "Avatar must be a JPG, PNG, GIF, or WebP image.";
            $message_type = "danger";
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $message = "Avatar exceeds 2MB limit (" . round($file['size']/1048576, 1) . "MB).";
            $message_type = "danger";
        } else {
            $old_stmt = mysqli_prepare($conn, "SELECT avatar_path FROM users WHERE id=?");
            mysqli_stmt_bind_param($old_stmt, "i", $user_id);
            mysqli_stmt_execute($old_stmt);
            $old_row = mysqli_fetch_assoc(mysqli_stmt_get_result($old_stmt));
            mysqli_stmt_close($old_stmt);
            if (!empty($old_row['avatar_path'])) {
                $old_path = dirname(__FILE__) . "/" . $old_row['avatar_path'];
                if (file_exists($old_path)) @unlink($old_path);
            }

            $filename     = "avatar_" . $user_id . "_" . time() . "." . $ext;
            $dest         = $avatar_dir . $filename;
            $db_path      = "uploads/avatars/" . $filename;

            if (move_uploaded_file($file['tmp_name'], $dest)) {
                $upd = mysqli_prepare($conn, "UPDATE users SET avatar_path=? WHERE id=?");
                mysqli_stmt_bind_param($upd, "si", $db_path, $user_id);
                mysqli_stmt_execute($upd); mysqli_stmt_close($upd);
                $message = "Profile picture updated successfully.";
                $message_type = "success";
            } else {
                $message = "Failed to save avatar. Check uploads directory permissions.";
                $message_type = "danger";
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $full_name = trim($_POST['full_name'] ?? '');
    $bio       = trim($_POST['bio']       ?? '');
    $email     = trim($_POST['email']     ?? '');
    $dept_id   = isset($_POST['department_id']) && is_numeric($_POST['department_id'])
                     ? intval($_POST['department_id']) : null;

    if ($email === '') {
        $message = "Email cannot be empty."; $message_type = "danger";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address."; $message_type = "danger";
    } else {
        $ec = mysqli_prepare($conn, "SELECT id FROM users WHERE email=? AND id != ?");
        mysqli_stmt_bind_param($ec, "si", $email, $user_id);
        mysqli_stmt_execute($ec);
        $email_taken = mysqli_fetch_assoc(mysqli_stmt_get_result($ec));
        mysqli_stmt_close($ec);

        if ($email_taken) {
            $message = "That email address is already in use by another account.";
            $message_type = "danger";
        } else {
            $upd = mysqli_prepare($conn,
                "UPDATE users SET full_name=?, bio=?, email=?, department_id=? WHERE id=?");
            mysqli_stmt_bind_param($upd, "sssii", $full_name, $bio, $email, $dept_id, $user_id);
            if (mysqli_stmt_execute($upd)) {
                $message = "Profile updated successfully."; $message_type = "success";
            } else {
                $message = "Failed to update profile. Please try again."; $message_type = "danger";
            }
            mysqli_stmt_close($upd);
        }
    }
}

$delete_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_project_id'])) {
    $del_id = intval($_POST['delete_project_id']);
    $chk = mysqli_prepare($conn, "SELECT id, document_path, screenshot_path FROM projects WHERE id=? AND student_id=?");
    mysqli_stmt_bind_param($chk, "ii", $del_id, $user_id);
    mysqli_stmt_execute($chk);
    $del_row = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));
    mysqli_stmt_close($chk);

    if ($del_row) {
        $base = dirname(__FILE__)."/";
        if (!empty($del_row['document_path'])   && file_exists($base.$del_row['document_path']))   @unlink($base.$del_row['document_path']);
        if (!empty($del_row['screenshot_path']) && file_exists($base.$del_row['screenshot_path'])) @unlink($base.$del_row['screenshot_path']);
        $stmt = mysqli_prepare($conn, "DELETE FROM projects WHERE id=? AND student_id=?");
        mysqli_stmt_bind_param($stmt, "ii", $del_id, $user_id);
        if (mysqli_stmt_execute($stmt)) $delete_msg = "Project deleted successfully.";
        else                            $delete_msg = "Error deleting project. Please try again.";
        mysqli_stmt_close($stmt);
    } else {
        $delete_msg = "Project not found or you do not have permission to delete it.";
    }
}

$info_stmt = mysqli_prepare($conn,
    "SELECT users.*, departments.name AS d_name
     FROM users LEFT JOIN departments ON users.department_id = departments.id
     WHERE users.id = ?");
mysqli_stmt_bind_param($info_stmt, "i", $user_id);
mysqli_stmt_execute($info_stmt);
$user_info = mysqli_fetch_assoc(mysqli_stmt_get_result($info_stmt));
mysqli_stmt_close($info_stmt);

$proj_stmt = mysqli_prepare($conn,
    "SELECT id, title, status, view_count, download_count, academic_year, technologies_used, rejection_reason
     FROM projects WHERE student_id=? AND status != 'draft' ORDER BY id DESC");
mysqli_stmt_bind_param($proj_stmt, "i", $user_id);
mysqli_stmt_execute($proj_stmt);
$projects = mysqli_stmt_get_result($proj_stmt);
mysqli_stmt_close($proj_stmt);

$draft_stmt = mysqli_prepare($conn,
    "SELECT id, title, academic_year, technologies_used FROM projects WHERE student_id=? AND status='draft' ORDER BY id DESC");
mysqli_stmt_bind_param($draft_stmt, "i", $user_id);
mysqli_stmt_execute($draft_stmt);
$drafts      = mysqli_stmt_get_result($draft_stmt);
mysqli_stmt_close($draft_stmt);
$draft_count = mysqli_num_rows($drafts);

$counts_stmt = mysqli_prepare($conn,
    "SELECT COUNT(*) AS total,
            SUM(status='approved') AS approved,
            SUM(status='pending')  AS pending,
            SUM(status='rejected') AS rejected,
            COALESCE(SUM(view_count),0)     AS total_views,
            COALESCE(SUM(download_count),0) AS total_downloads
     FROM projects WHERE student_id=? AND status != 'draft'");
mysqli_stmt_bind_param($counts_stmt, "i", $user_id);
mysqli_stmt_execute($counts_stmt);
$counts = mysqli_fetch_assoc(mysqli_stmt_get_result($counts_stmt));
mysqli_stmt_close($counts_stmt);

$tagged_stmt = mysqli_prepare($conn,
    "SELECT projects.id, projects.title, projects.status, projects.academic_year,
            projects.technologies_used, users.username AS owner_name
     FROM project_members
     JOIN projects ON project_members.project_id = projects.id
     JOIN users    ON projects.student_id        = users.id
     WHERE project_members.user_id = ? AND projects.status != 'draft'
     ORDER BY projects.id DESC");
mysqli_stmt_bind_param($tagged_stmt, "i", $user_id);
mysqli_stmt_execute($tagged_stmt);
$tagged_projects = mysqli_stmt_get_result($tagged_stmt);
mysqli_stmt_close($tagged_stmt);
$tagged_count    = mysqli_num_rows($tagged_projects);

$depts_res = mysqli_query($conn, "SELECT id, name FROM departments ORDER BY name");
$departments = [];
while ($dr = mysqli_fetch_assoc($depts_res)) $departments[] = $dr;

$info_stmt2 = mysqli_prepare($conn,
    "SELECT users.*, departments.name AS d_name
     FROM users LEFT JOIN departments ON users.department_id = departments.id
     WHERE users.id = ?");
mysqli_stmt_bind_param($info_stmt2, "i", $user_id);
mysqli_stmt_execute($info_stmt2);
$user_info = mysqli_fetch_assoc(mysqli_stmt_get_result($info_stmt2));
mysqli_stmt_close($info_stmt2);

$avatar_letter  = strtoupper(mb_substr($user_info['username'], 0, 1));
$has_avatar     = !empty($user_info['avatar_path']) && file_exists(dirname(__FILE__).'/'.$user_info['avatar_path']);
$display_name   = !empty($user_info['full_name']) ? $user_info['full_name'] : $user_info['username'];

include('includes/header.php');
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> fade-up" style="margin-bottom:16px;">
    <span class="alert-icon"><?php echo $message_type==='success'?'✓':'⚠'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>
<?php if ($delete_msg): ?>
<div class="alert alert-<?php echo strpos($delete_msg,'successfully')!==false?'success':'danger'; ?> fade-up" style="margin-bottom:16px;">
    <span class="alert-icon"><?php echo strpos($delete_msg,'successfully')!==false?'✓':'⚠'; ?></span>
    <span><?php echo htmlspecialchars($delete_msg); ?></span>
</div>
<?php endif; ?>

<div class="panel fade-up" style="margin-bottom:24px;">
    <div class="profile-header">
        <div style="position:relative;flex-shrink:0;">
            <?php if ($has_avatar): ?>
            <img src="<?php echo htmlspecialchars($user_info['avatar_path']); ?>"
                 alt="<?php echo htmlspecialchars($user_info['username']); ?>"
                 style="width:80px;height:80px;border-radius:16px;object-fit:cover;display:block;border:2px solid var(--border);box-shadow:var(--shadow-sm);">
            <?php else: ?>
            <div class="profile-avatar" style="width:80px;height:80px;font-size:2rem;border-radius:16px;">
                <?php echo htmlspecialchars($avatar_letter); ?>
            </div>
            <?php endif; ?>
            <form method="POST" action="profile.php" enctype="multipart/form-data" id="avatarForm">
                <input type="hidden" name="action" value="upload_avatar">
                <input type="file" name="avatar" id="avatarInput" accept="image/jpeg,image/png,image/gif,image/webp"
                       style="display:none;" onchange="document.getElementById('avatarForm').submit();">
            </form>
            <button type="button" onclick="document.getElementById('avatarInput').click()"
                    title="Change profile picture"
                    style="position:absolute;bottom:-6px;right:-6px;width:26px;height:26px;background:var(--navy);border:2px solid #fff;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:12px;color:#fff;padding:0;">
                ✎
            </button>
        </div>

        <div class="profile-info">
            <?php if (!empty($user_info['full_name'])): ?>
            <h2 style="font-weight:700;margin-bottom:2px;"><?php echo htmlspecialchars($user_info['full_name']); ?></h2>
            <p style="font-size:14px;color:var(--muted);margin-bottom:6px;font-weight:500;">@<?php echo htmlspecialchars($user_info['username']); ?></p>
            <?php else: ?>
            <h2 style="font-weight:700;margin-bottom:6px;"><?php echo htmlspecialchars($user_info['username']); ?></h2>
            <?php endif; ?>

            <div class="profile-meta">
                <?php if (!empty($user_info['d_name'])): ?>
                    <span class="profile-meta-item">🎓 <?php echo htmlspecialchars($user_info['d_name']); ?></span>
                <?php endif; ?>
                <span class="profile-meta-item">✉ <?php echo htmlspecialchars($user_info['email']); ?></span>
            </div>
            <?php if (!empty($user_info['bio'])): ?>
                <p style="margin-top:10px;font-size:14px;color:var(--muted);max-width:560px;">
                    <?php echo htmlspecialchars($user_info['bio']); ?>
                </p>
            <?php endif; ?>
            <div style="margin-top:10px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                <a href="portfolio.php?user=<?php echo $user_id; ?>" target="_blank"
                   style="font-size:13px;color:var(--navy-light);font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:5px;">
                    🌐 View Public Portfolio ↗
                </a>
                <button type="button" id="shareProfileBtn"
                        data-url="portfolio.php?user=<?php echo $user_id; ?>"
                        style="font-size:13px;color:var(--navy-light);font-weight:600;background:none;border:none;padding:0;cursor:pointer;display:inline-flex;align-items:center;gap:5px;">
                    🔗 Share Profile
                </button>
                <span id="shareCopiedMsg" style="display:none;font-size:12px;color:var(--success);font-weight:600;">✓ Link copied!</span>
            </div>
        </div>

        <div style="margin-left:auto;flex-shrink:0;display:flex;flex-direction:column;gap:8px;align-items:stretch;">
            <a href="submit-project.php"
               style="box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:6px;text-decoration:none;padding:10px 20px;border-radius:8px;font-size:14px;font-weight:600;background:var(--accent);color:var(--navy);border:1.5px solid transparent;white-space:nowrap;">
                + Submit Project
            </a>
            <button type="button" onclick="document.getElementById('editProfileModal').style.display='flex'"
                    style="box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 20px;border-radius:8px;font-size:14px;font-weight:600;background:var(--surface);border:1.5px solid var(--border);color:var(--navy);cursor:pointer;white-space:nowrap;">
                ✎ Edit Profile
            </button>
        </div>
    </div>
</div>

<!-- Stats Row -->
<div class="stats-row fade-up-2">
    <div class="stat-card">
        <div class="stat-icon blue">📁</div>
        <div class="stat-info"><div class="stat-value"><?php echo (int)$counts['total']; ?></div><div class="stat-label">Total Submitted</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">✓</div>
        <div class="stat-info"><div class="stat-value"><?php echo (int)$counts['approved']; ?></div><div class="stat-label">Approved</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold">⏳</div>
        <div class="stat-info"><div class="stat-value"><?php echo (int)$counts['pending']; ?></div><div class="stat-label">Pending Review</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">👁</div>
        <div class="stat-info"><div class="stat-value"><?php echo number_format((int)$counts['total_views']); ?></div><div class="stat-label">Total Views</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">⬇</div>
        <div class="stat-info"><div class="stat-value"><?php echo number_format((int)$counts['total_downloads']); ?></div><div class="stat-label">Downloads</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold">👥</div>
        <div class="stat-info"><div class="stat-value"><?php echo (int)$tagged_count; ?></div><div class="stat-label">Team Contributions</div></div>
    </div>
</div>

<?php if ($draft_count > 0): ?>
<div class="panel fade-up-2" style="margin-bottom:24px;">
    <div class="panel-body">
        <div class="section-title" style="display:flex;align-items:center;gap:10px;">
            💾 Saved Drafts
            <span style="font-size:13px;font-weight:400;color:var(--muted);"><?php echo $draft_count; ?> draft<?php echo $draft_count!==1?'s':''; ?></span>
        </div>
        <div style="display:flex;flex-direction:column;gap:10px;margin-top:14px;">
        <?php mysqli_data_seek($drafts, 0); while ($d = mysqli_fetch_assoc($drafts)): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;background:var(--warn-bg);border:1px solid #fde68a;border-radius:8px;padding:12px 16px;gap:12px;flex-wrap:wrap;">
                <div style="flex:1;">
                    <strong style="color:var(--navy);font-size:14px;">
                        <?php echo htmlspecialchars($d['title'] ?: '(untitled draft)'); ?>
                    </strong>
                    <div style="font-size:12px;color:var(--muted);margin-top:2px;">
                        <?php if ($d['academic_year']): ?><?php echo htmlspecialchars($d['academic_year']); ?><?php endif; ?>
                        <?php if ($d['technologies_used']): ?> · <?php echo htmlspecialchars(implode(', ', array_slice(explode(',', $d['technologies_used']), 0, 3))); ?><?php endif; ?>
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <a href="submit-project.php?edit=<?php echo $d['id']; ?>"
                       style="background:var(--navy);color:#fff;text-decoration:none;padding:7px 14px;border-radius:6px;font-size:13px;font-weight:600;">
                        ✎ Continue Editing
                    </a>
                    <form method="POST" action="profile.php" onsubmit="return confirm('Delete this draft permanently?');" style="display:inline;">
                        <input type="hidden" name="delete_project_id" value="<?php echo $d['id']; ?>">
                        <button type="submit" style="background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger);padding:7px 12px;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;">✕</button>
                    </form>
                </div>
            </div>
        <?php endwhile; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($tagged_count > 0): ?>
<div class="panel fade-up-3" style="margin-bottom:24px;">
    <div class="panel-body">
        <div class="section-title" style="display:flex;align-items:center;gap:10px;">
            🎖️ Projects You're Tagged In
            <span style="font-size:13px;font-weight:400;color:var(--muted);"><?php echo $tagged_count; ?> project<?php echo $tagged_count!==1?'s':''; ?></span>
        </div>
        <p style="font-size:13px;color:var(--muted);margin:6px 0 14px;">
            Submitted by someone else, but you were tagged as a team member.
        </p>
        <table class="data-table">
            <thead>
                <tr><th>Project Title</th><th>Submitted By</th><th>Year</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php while ($tp = mysqli_fetch_assoc($tagged_projects)): ?>
                <tr>
                    <td>
                        <a href="project-view.php?id=<?php echo $tp['id']; ?>"
                           style="color:var(--navy);font-weight:600;text-decoration:none;">
                            <?php echo htmlspecialchars($tp['title']); ?>
                        </a>
                    </td>
                    <td class="text-muted"><?php echo htmlspecialchars($tp['owner_name']); ?></td>
                    <td class="text-muted"><?php echo htmlspecialchars($tp['academic_year']); ?></td>
                    <td>
                        <span class="badge badge-<?php echo htmlspecialchars($tp['status']); ?>">
                            <?php echo ucfirst($tp['status']); ?>
                        </span>
                    </td>
                    <td>
                        <a href="project-view.php?id=<?php echo $tp['id']; ?>"
                           style="color:var(--navy-light);font-weight:600;font-size:13px;text-decoration:none;white-space:nowrap;">
                            View →
                        </a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Projects Table -->
<div class="panel fade-up-3">
    <div class="panel-body">
        <div class="section-title">My Submitted Projects</div>
        <?php if (mysqli_num_rows($projects) == 0): ?>
            <div class="empty-state">
                <div class="empty-state-icon">📭</div>
                <p>You haven't submitted any projects yet.</p>
                <a href="submit-project.php" class="view-link" style="display:inline-flex;">Submit your first project →</a>
            </div>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Project Title</th><th>Year</th><th>Technologies</th>
                        <th>Views</th><th>Downloads</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($p = mysqli_fetch_assoc($projects)): ?>
                        <tr>
                            <td>
                                <a href="project-view.php?id=<?php echo $p['id']; ?>"
                                   style="color:var(--navy);font-weight:600;text-decoration:none;">
                                    <?php echo htmlspecialchars($p['title']); ?>
                                </a>
                            </td>
                            <td class="text-muted"><?php echo htmlspecialchars($p['academic_year']); ?></td>
                            <td>
                                <?php foreach (array_slice(explode(',', $p['technologies_used']), 0, 2) as $t): ?>
                                    <span class="badge"><?php echo htmlspecialchars(trim($t)); ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td><span class="badge badge-views">👁 <?php echo number_format($p['view_count']); ?></span></td>
                            <td><span class="badge badge-views">⬇ <?php echo number_format($p['download_count']); ?></span></td>
                            <td>
                                <span class="badge badge-<?php echo htmlspecialchars($p['status']); ?>">
                                    <?php echo ucfirst($p['status']); ?>
                                </span>
                                <?php if ($p['status']==='rejected' && !empty($p['rejection_reason'])): ?>
                                <div style="margin-top:5px;font-size:12px;color:var(--danger);max-width:220px;line-height:1.4;">
                                    <strong>Reason:</strong> <?php echo htmlspecialchars($p['rejection_reason']); ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <a href="project-view.php?id=<?php echo $p['id']; ?>"
                                       style="color:var(--navy-light);font-weight:600;font-size:13px;text-decoration:none;white-space:nowrap;">
                                        View →
                                    </a>
                                    <form method="POST" action="profile.php"
                                          onsubmit="return confirm('Are you sure you want to permanently delete this project?');"
                                          style="display:inline;">
                                        <input type="hidden" name="delete_project_id" value="<?php echo $p['id']; ?>">
                                        <button type="submit"
                                                style="background:none;border:none;color:var(--danger);font-size:13px;font-weight:600;cursor:pointer;padding:0;white-space:nowrap;">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div id="editProfileModal"
     style="display:none;position:fixed;inset:0;z-index:1000;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;">
    <div style="background:#ffffff;border-radius:16px;box-shadow:0 8px 40px rgba(0,0,0,0.22);width:100%;max-width:520px;max-height:90vh;overflow-y:auto;">

        <div style="display:flex;align-items:center;justify-content:space-between;padding:22px 24px 0;">
            <h3 style="font-size:1.1rem;font-weight:700;color:var(--navy);margin:0;">Edit Profile</h3>
            <button type="button" onclick="document.getElementById('editProfileModal').style.display='none'"
                    style="background:none;border:none;font-size:22px;color:var(--muted);cursor:pointer;line-height:1;padding:0;">×</button>
        </div>

        <form method="POST" action="profile.php" style="padding:20px 24px 24px;">
            <input type="hidden" name="action" value="update_profile">

            <div class="form-row">
                <label for="ep_fullname">Full Name</label>
                <input type="text" id="ep_fullname" name="full_name" maxlength="120"
                       placeholder="Your full name"
                       value="<?php echo htmlspecialchars($user_info['full_name'] ?? ''); ?>"
                       style="background:#ffffff;color:var(--text);">
            </div>

            <div class="form-row">
                <label for="ep_email">Email *</label>
                <input type="email" id="ep_email" name="email" required maxlength="100"
                       placeholder="your@email.com"
                       value="<?php echo htmlspecialchars($user_info['email'] ?? ''); ?>"
                       style="background:#ffffff;color:var(--text);">
            </div>

            <div class="form-row">
                <label for="ep_dept">Department</label>
                <select id="ep_dept" name="department_id"
                        style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:14px;background:#ffffff;color:var(--text);">
                    <option value="">— No department —</option>
                    <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo $dept['id']; ?>"
                        <?php echo ((int)($user_info['department_id'] ?? 0) === (int)$dept['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($dept['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <label>Username</label>
                <input type="text" value="<?php echo htmlspecialchars($user_info['username']); ?>"
                       disabled style="background:#f0f4fb;color:var(--muted);cursor:not-allowed;">
                <small style="color:var(--muted);font-size:12px;">Username cannot be changed.</small>
            </div>

            <div class="form-row">
                <label for="ep_bio">Bio</label>
                <textarea id="ep_bio" name="bio" rows="3" maxlength="500"
                          placeholder="A short bio shown on your public portfolio…"
                          style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:14px;resize:vertical;font-family:inherit;background:#ffffff;color:var(--text);box-sizing:border-box;"><?php echo htmlspecialchars($user_info['bio'] ?? ''); ?></textarea>
                <small style="color:var(--muted);font-size:12px;">Max 500 characters.</small>
            </div>

            <div style="display:flex;gap:10px;margin-top:8px;">
                <input type="submit" value="Save Changes" class="btn-full" style="margin:0;flex:1;">
                <button type="button"
                        onclick="document.getElementById('editProfileModal').style.display='none'"
                        style="flex:1;padding:11px;border-radius:8px;border:1.5px solid var(--border);background:#f5f7fc;color:var(--navy);font-size:14px;font-weight:600;cursor:pointer;">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('editProfileModal').addEventListener('click', function(e){
    if (e.target === this) this.style.display = 'none';
});
<?php if ($message_type === 'danger' && isset($_POST['action']) && $_POST['action'] === 'update_profile'): ?>
document.getElementById('editProfileModal').style.display = 'flex';
<?php endif; ?>

(function(){
    const btn = document.getElementById('shareProfileBtn');
    if (!btn) return;
    const fullUrl = new URL(btn.dataset.url, window.location.href).href;

    btn.addEventListener('click', async function(){
        if (navigator.share) {
            try {
                await navigator.share({
                    title: 'AAU Showcase Portfolio',
                    text: 'Check out my project portfolio on AAU Showcase',
                    url: fullUrl
                });
                return;
            } catch (err) {
                if (err.name === 'AbortError') return;
            }
        }

        try {
            await navigator.clipboard.writeText(fullUrl);
        } catch (err) {
            const tmp = document.createElement('input');
            tmp.value = fullUrl;
            document.body.appendChild(tmp);
            tmp.select();
            document.execCommand('copy');
            document.body.removeChild(tmp);
        }

        const msg = document.getElementById('shareCopiedMsg');
        msg.style.display = 'inline';
        clearTimeout(window._shareMsgTimeout);
        window._shareMsgTimeout = setTimeout(function(){ msg.style.display = 'none'; }, 2200);
    });
})();
</script>

<?php include('includes/footer.php'); ?>