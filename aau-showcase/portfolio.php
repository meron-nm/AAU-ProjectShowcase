<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_GET['user']) || !is_numeric($_GET['user'])) {
    header("Location: index.php"); exit();
}

$profile_user_id = intval($_GET['user']);
$viewer_id        = $_SESSION['user_id'] ?? 0;
$is_own_portfolio = ($viewer_id && $viewer_id === $profile_user_id);

foreach (['full_name VARCHAR(120) NULL AFTER username', 'avatar_path VARCHAR(255) NULL'] as $col_def) {
    $col_name = explode(' ', $col_def)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE '$col_name'");
    if (mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE users ADD COLUMN $col_def");
}
$cc = mysqli_query($conn, "SHOW COLUMNS FROM projects LIKE 'download_count'");
if (mysqli_num_rows($cc) == 0)
    mysqli_query($conn, "ALTER TABLE projects ADD COLUMN download_count INT NOT NULL DEFAULT 0");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS project_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL, user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY ul (project_id,user_id),
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
)");

$stmt = mysqli_prepare($conn,
    "SELECT users.*, departments.name AS dept_name
     FROM users LEFT JOIN departments ON users.department_id = departments.id
     WHERE users.id = ? AND users.role = 'student'");
mysqli_stmt_bind_param($stmt, "i", $profile_user_id);
mysqli_stmt_execute($stmt);
$owner = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$owner) { header("Location: index.php"); exit(); }

$proj_stmt = mysqli_prepare($conn,
    "SELECT projects.*, departments.name AS dept_name,
            (SELECT COUNT(*) FROM project_likes WHERE project_id = projects.id) AS like_count
     FROM projects
     JOIN departments ON projects.department_id = departments.id
     WHERE projects.student_id = ? AND projects.status = 'approved'
     ORDER BY projects.id DESC");
mysqli_stmt_bind_param($proj_stmt, "i", $profile_user_id);
mysqli_stmt_execute($proj_stmt);
$projects      = mysqli_stmt_get_result($proj_stmt);
$project_count = mysqli_num_rows($projects);
mysqli_stmt_close($proj_stmt);

$stats_stmt = mysqli_prepare($conn,
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(view_count),0)     AS total_views,
            COALESCE(SUM(download_count),0) AS total_downloads,
            (SELECT COUNT(*) FROM project_likes pl
               JOIN projects p2 ON pl.project_id = p2.id
              WHERE p2.student_id = ? AND p2.status = 'approved')           AS total_likes
     FROM projects WHERE student_id = ? AND status = 'approved'");
mysqli_stmt_bind_param($stats_stmt, "ii", $profile_user_id, $profile_user_id);
mysqli_stmt_execute($stats_stmt);
$stats = mysqli_fetch_assoc(mysqli_stmt_get_result($stats_stmt));
mysqli_stmt_close($stats_stmt);

$team_stmt = mysqli_prepare($conn,
    "SELECT projects.*, departments.name AS dept_name, users.username AS owner_name,
            (SELECT COUNT(*) FROM project_likes WHERE project_id=projects.id) AS like_count
     FROM project_members
     JOIN projects    ON project_members.project_id = projects.id
     JOIN departments ON projects.department_id     = departments.id
     JOIN users       ON projects.student_id         = users.id
     WHERE project_members.user_id = ? AND projects.status = 'approved'
     ORDER BY projects.id DESC");
mysqli_stmt_bind_param($team_stmt, "i", $profile_user_id);
mysqli_stmt_execute($team_stmt);
$team_projects = mysqli_stmt_get_result($team_stmt);
$team_count    = mysqli_num_rows($team_projects);
mysqli_stmt_close($team_stmt);

$avatar_letter = strtoupper(mb_substr($owner['username'], 0, 1));
$has_avatar    = !empty($owner['avatar_path']) && file_exists(dirname(__FILE__).'/'.$owner['avatar_path']);
$display_name  = !empty($owner['full_name']) ? $owner['full_name'] : $owner['username'];

include('includes/header.php');
?>

<div style="margin-bottom:18px;" class="fade-up">
    <a href="index.php" style="color:var(--muted);font-size:14px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;">← Back to Showcase</a>
</div>

<?php if ($is_own_portfolio): ?>
<div class="alert alert-info fade-up" style="margin-bottom:16px;">
    <span class="alert-icon">👁</span>
    <span>This is how your portfolio looks to everyone else. <a href="profile.php" style="color:var(--navy);font-weight:700;">Manage your profile &amp; projects →</a></span>
</div>
<?php endif; ?>

<div class="panel fade-up" style="margin-bottom:24px;">
    <div class="profile-header">
        <?php if ($has_avatar): ?>
        <img src="<?php echo htmlspecialchars($owner['avatar_path']); ?>"
             alt="<?php echo htmlspecialchars($owner['username']); ?>"
             style="width:80px;height:80px;border-radius:16px;object-fit:cover;display:block;border:2px solid var(--border);box-shadow:var(--shadow-sm);flex-shrink:0;">
        <?php else: ?>
        <div class="profile-avatar" style="width:80px;height:80px;font-size:2rem;border-radius:16px;">
            <?php echo htmlspecialchars($avatar_letter); ?>
        </div>
        <?php endif; ?>

        <div class="profile-info">
            <?php if (!empty($owner['full_name'])): ?>
            <h2 style="font-weight:700;margin-bottom:2px;"><?php echo htmlspecialchars($owner['full_name']); ?></h2>
            <p style="font-size:14px;color:var(--muted);margin-bottom:6px;font-weight:500;">@<?php echo htmlspecialchars($owner['username']); ?></p>
            <?php else: ?>
            <h2 style="font-weight:700;margin-bottom:6px;"><?php echo htmlspecialchars($owner['username']); ?></h2>
            <?php endif; ?>

            <div class="profile-meta">
                <?php if (!empty($owner['dept_name'])): ?>
                    <span class="profile-meta-item">🎓 <?php echo htmlspecialchars($owner['dept_name']); ?></span>
                <?php endif; ?>
                <span class="profile-meta-item">✉ <a href="mailto:<?php echo htmlspecialchars($owner['email']); ?>" style="color:var(--muted);text-decoration:none;"><?php echo htmlspecialchars($owner['email']); ?></a></span>
                <span class="profile-meta-item">📁 <?php echo (int)$stats['total']; ?> published project<?php echo (int)$stats['total']!==1?'s':''; ?></span>
            </div>
            <?php if (!empty($owner['bio'])): ?>
                <p style="margin-top:10px;font-size:14px;color:var(--muted);max-width:560px;">
                    <?php echo htmlspecialchars($owner['bio']); ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Stats Row -->
<div class="stats-row fade-up-2">
    <div class="stat-card">
        <div class="stat-icon blue">📁</div>
        <div class="stat-info"><div class="stat-value"><?php echo (int)$stats['total']; ?></div><div class="stat-label">Published Projects</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">👁</div>
        <div class="stat-info"><div class="stat-value"><?php echo number_format((int)$stats['total_views']); ?></div><div class="stat-label">Total Views</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold">❤</div>
        <div class="stat-info"><div class="stat-value"><?php echo number_format((int)$stats['total_likes']); ?></div><div class="stat-label">Total Likes</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">⬇</div>
        <div class="stat-info"><div class="stat-value"><?php echo number_format((int)$stats['total_downloads']); ?></div><div class="stat-label">Downloads</div></div>
    </div>
</div>

<!-- Projects -->
<div class="fade-up-3" style="margin:28px 0 16px;">
    <h2 style="font-family:'DM Serif Display',serif;font-size:1.2rem;font-weight:400;color:var(--navy);">
        Published Projects
        <span style="font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--muted);margin-left:8px;">
            <?php echo $project_count; ?> project<?php echo $project_count!==1?'s':''; ?>
        </span>
    </h2>
</div>

<?php if ($project_count == 0): ?>
<div class="empty-state fade-up-3">
    <div class="empty-state-icon">📂</div>
    <p><?php echo htmlspecialchars($display_name); ?> hasn't published any approved projects yet.</p>
</div>
<?php else: ?>
<div class="project-grid fade-up-3">
    <?php while ($row = mysqli_fetch_assoc($projects)):
        $likes = (int)($row['like_count'] ?? 0);
        $techs = array_slice(array_map('trim', explode(',', $row['technologies_used'])), 0, 3);
        $ptype = $row['project_type'] ?? 'individual';
    ?>
    <div class="project-card">
        <div class="project-card-img-wrap">
            <img src="<?php echo htmlspecialchars($row['screenshot_path']); ?>"
                 alt="<?php echo htmlspecialchars($row['title']); ?>"
                 onerror="this.src='https://placehold.co/600x400/e8f0fb/002855?text=No+Image'">
            <span class="dept-chip"><?php echo htmlspecialchars($row['dept_name']); ?></span>
            <span class="type-chip type-chip-<?php echo $ptype; ?>">
                <?php echo $ptype==='team' ? '👥 Team' : '👤 Individual'; ?>
            </span>
        </div>
        <div class="project-card-content">
            <h3><?php echo htmlspecialchars($row['title']); ?></h3>
            <p class="project-card-meta"><?php echo htmlspecialchars($row['academic_year']); ?></p>
            <p class="project-card-desc">
                <?php echo htmlspecialchars(mb_substr($row['description'], 0, 110)); ?>…
            </p>
            <div class="project-card-tags">
                <?php foreach ($techs as $t): ?>
                <span class="badge"><?php echo htmlspecialchars($t); ?></span>
                <?php endforeach; ?>
            </div>
            <div class="project-card-footer">
                <div class="card-engagement">
                    <span class="eng-chip">👁 <?php echo number_format($row['view_count']); ?></span>
                    <span class="eng-chip">❤ <?php echo $likes; ?></span>
                </div>
                <a href="project-view.php?id=<?php echo $row['id']; ?>" class="card-cta">View →</a>
            </div>
        </div>
    </div>
    <?php endwhile; ?>
</div>
<?php endif; ?>

<?php if ($team_count > 0): ?>
<!-- Team Contributions -->
<div class="fade-up-3" style="margin:36px 0 16px;">
    <h2 style="font-family:'DM Serif Display',serif;font-size:1.2rem;font-weight:400;color:var(--navy);">
        Team Contributions
        <span style="font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--muted);margin-left:8px;">
            <?php echo $team_count; ?> project<?php echo $team_count!==1?'s':''; ?>
        </span>
    </h2>
    <p style="font-size:13px;color:var(--muted);margin-top:4px;">
        Approved projects where <?php echo htmlspecialchars($display_name); ?> was tagged as a team member.
    </p>
</div>
<div class="project-grid fade-up-3">
    <?php while ($row = mysqli_fetch_assoc($team_projects)):
        $likes = (int)($row['like_count'] ?? 0);
        $techs = array_slice(array_map('trim', explode(',', $row['technologies_used'])), 0, 3);
    ?>
    <div class="project-card">
        <div class="project-card-img-wrap">
            <img src="<?php echo htmlspecialchars($row['screenshot_path']); ?>"
                 alt="<?php echo htmlspecialchars($row['title']); ?>"
                 onerror="this.src='https://placehold.co/600x400/e8f0fb/001D3D?text=No+Image'">
            <span class="dept-chip"><?php echo htmlspecialchars($row['dept_name']); ?></span>
            <span class="type-chip type-chip-team"> Team Member</span>
        </div>
        <div class="project-card-content">
            <h3><?php echo htmlspecialchars($row['title']); ?></h3>
            <p class="project-card-meta">
                Submitted by <?php echo htmlspecialchars($row['owner_name']); ?>
                <span class="meta-dot">·</span>
                <?php echo htmlspecialchars($row['academic_year']); ?>
            </p>
            <p class="project-card-desc">
                <?php echo htmlspecialchars(mb_substr($row['description'], 0, 110)); ?>…
            </p>
            <div class="project-card-tags">
                <?php foreach ($techs as $t): ?>
                <span class="badge"><?php echo htmlspecialchars($t); ?></span>
                <?php endforeach; ?>
            </div>
            <div class="project-card-footer">
                <div class="card-engagement">
                    <span class="eng-chip">👁 <?php echo number_format($row['view_count']); ?></span>
                    <span class="eng-chip">❤ <?php echo $likes; ?></span>
                </div>
                <a href="project-view.php?id=<?php echo $row['id']; ?>" class="card-cta">View →</a>
            </div>
        </div>
    </div>
    <?php endwhile; ?>
</div>
<?php endif; ?>

<?php include('includes/footer.php'); ?>