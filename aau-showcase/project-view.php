<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php"); exit();
}

if (!isset($_GET['id'])) { header("Location: index.php"); exit(); }

$id         = intval($_GET['id']);
$is_preview = isset($_GET['preview']);
$user_id    = $_SESSION['user_id'] ?? 0;
$user_role  = $_SESSION['role']    ?? '';

mysqli_query($conn,"CREATE TABLE IF NOT EXISTS project_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL, user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY ul (project_id,user_id),
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
)");
mysqli_query($conn,"CREATE TABLE IF NOT EXISTS project_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL, user_id INT NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
)");
mysqli_query($conn,"CREATE TABLE IF NOT EXISTS project_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL, user_id INT NULL,
    name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE SET NULL
)");

foreach (['rejection_reason TEXT NULL', 'download_count INT NOT NULL DEFAULT 0'] as $col_def) {
    $cn = explode(' ', $col_def)[0];
    $cc = mysqli_query($conn,"SHOW COLUMNS FROM projects LIKE '$cn'");
    if (mysqli_num_rows($cc)==0)
        mysqli_query($conn,"ALTER TABLE projects ADD COLUMN $col_def");
}

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action']) && $_POST['action']==='toggle_like') {
    header('Content-Type: application/json');
    if (!$user_id) { echo json_encode(['error'=>'login_required']); exit(); }
    $chk = mysqli_prepare($conn,"SELECT id FROM project_likes WHERE project_id=? AND user_id=?");
    mysqli_stmt_bind_param($chk,"ii",$id,$user_id); mysqli_stmt_execute($chk); mysqli_stmt_store_result($chk);
    $already = mysqli_stmt_num_rows($chk)>0; mysqli_stmt_close($chk);
    if ($already) {
        $d=mysqli_prepare($conn,"DELETE FROM project_likes WHERE project_id=? AND user_id=?");
        mysqli_stmt_bind_param($d,"ii",$id,$user_id); mysqli_stmt_execute($d); mysqli_stmt_close($d); $liked=false;
    } else {
        $i2=mysqli_prepare($conn,"INSERT INTO project_likes (project_id,user_id) VALUES (?,?)");
        mysqli_stmt_bind_param($i2,"ii",$id,$user_id); mysqli_stmt_execute($i2); mysqli_stmt_close($i2); $liked=true;
    }
    $cnt=mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) AS c FROM project_likes WHERE project_id=$id"))['c'];
    echo json_encode(['liked'=>$liked,'count'=>(int)$cnt]); exit();
}

$comment_error = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action']) && $_POST['action']==='add_comment') {
    if (!$user_id) { $comment_error = 'You must be logged in to comment.'; }
    else {
        $text = trim($_POST['comment_text'] ?? '');
        if (empty($text)) $comment_error = 'Comment cannot be empty.';
        elseif (mb_strlen($text)>1000) $comment_error = 'Comment is too long (max 1000 characters).';
        else {
            $ins=mysqli_prepare($conn,"INSERT INTO project_comments (project_id,user_id,comment) VALUES (?,?,?)");
            mysqli_stmt_bind_param($ins,"iis",$id,$user_id,$text); mysqli_stmt_execute($ins); mysqli_stmt_close($ins);
        }
    }
}

if (!$is_preview) {
    if (!isset($_SESSION['viewed_projects'])) $_SESSION['viewed_projects'] = [];
    if (!in_array($id, $_SESSION['viewed_projects'])) {
        $upd=mysqli_prepare($conn,"UPDATE projects SET view_count=view_count+1 WHERE id=?");
        mysqli_stmt_bind_param($upd,"i",$id); mysqli_stmt_execute($upd); mysqli_stmt_close($upd);
        $_SESSION['viewed_projects'][] = $id;
    }
}

$stmt=mysqli_prepare($conn,
    "SELECT projects.*, users.username AS student_name, departments.name AS dept_name,
            users.email AS student_email, users.id AS student_uid
     FROM projects
     JOIN users       ON projects.student_id    = users.id
     JOIN departments ON projects.department_id = departments.id
     WHERE projects.id=?");
mysqli_stmt_bind_param($stmt,"i",$id); mysqli_stmt_execute($stmt);
$project=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)); mysqli_stmt_close($stmt);
if (!$project) die("Project not found.");

if ($project['status'] !== 'approved') {
    $is_owner = ($user_id === (int)$project['student_id']);
    $is_admin = ($user_role === 'admin');
    if (!$is_owner && !$is_admin) { header("Location: index.php"); exit(); }
}

$members_result = mysqli_query($conn,
    "SELECT pm.name, pm.user_id, u.username
     FROM project_members pm
     LEFT JOIN users u ON pm.user_id = u.id
     WHERE pm.project_id = $id
     ORDER BY pm.id");
$members = [];
while ($m = mysqli_fetch_assoc($members_result)) $members[] = $m;

$like_count = (int)mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) AS c FROM project_likes WHERE project_id=$id"))['c'];
$user_liked = false;
if ($user_id) {
    $lc=mysqli_prepare($conn,"SELECT id FROM project_likes WHERE project_id=? AND user_id=?");
    mysqli_stmt_bind_param($lc,"ii",$id,$user_id); mysqli_stmt_execute($lc); mysqli_stmt_store_result($lc);
    $user_liked = mysqli_stmt_num_rows($lc)>0; mysqli_stmt_close($lc);
}

$comments_result = mysqli_query($conn,
    "SELECT project_comments.*, users.username
     FROM project_comments
     JOIN users ON project_comments.user_id=users.id
     WHERE project_comments.project_id=$id
     ORDER BY project_comments.created_at ASC");

$tech_list = array_map('trim', explode(',', $project['technologies_used']));
$safe_github = '';
if (!empty($project['github_link'])) {
    $gh=filter_var($project['github_link'],FILTER_VALIDATE_URL);
    if ($gh && stripos(parse_url($gh,PHP_URL_HOST),'github.com')!==false) $safe_github=$gh;
}

if (!$is_preview) include('includes/header.php');
?>

<?php if (!$is_preview): ?>
<div style="margin-bottom:18px;" class="fade-up">
    <a href="index.php" style="color:var(--muted);font-size:14px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;">← Back to Showcase</a>
</div>
<?php endif; ?>

<?php if ($project['status'] !== 'approved' && $user_id && $user_id === (int)$project['student_id']): ?>
<div class="alert alert-<?php echo $project['status']==='rejected'?'danger':'info'; ?>" style="margin-bottom:16px;">
    <span class="alert-icon"><?php echo $project['status']==='rejected'?'✕':'⏳'; ?></span>
    <div>
        <?php if ($project['status']==='rejected'): ?>
            <strong>Your project was rejected.</strong>
            <?php if (!empty($project['rejection_reason'])): ?>
                <div style="margin-top:4px;font-size:13px;"><strong>Reason:</strong> <?php echo htmlspecialchars($project['rejection_reason']); ?></div>
            <?php else: ?>
                <div style="margin-top:4px;font-size:13px;">No specific reason provided. Contact your department administrator.</div>
            <?php endif; ?>
        <?php elseif ($project['status']==='draft'): ?>
            <strong>This is a saved draft.</strong> <a href="submit-project.php?edit=<?php echo $id; ?>" style="color:var(--navy);font-weight:700;">Continue editing →</a>
        <?php else: ?>
            <strong>Your project is pending review.</strong> It will appear publicly once approved.
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="panel <?php echo $is_preview?'':'fade-up'; ?>" style="margin-bottom:24px;overflow:hidden;">

    <div style="background:linear-gradient(135deg,var(--navy),var(--navy-mid));padding:28px 32px;color:#fff;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <div>
                <p style="font-size:12px;font-weight:600;letter-spacing:.8px;text-transform:uppercase;color:rgba(255,255,255,.55);margin-bottom:8px;">
                    <?php echo htmlspecialchars($project['dept_name']); ?> · <?php echo htmlspecialchars($project['academic_year']); ?>
                </p>
                <h2 style="font-family:'DM Serif Display',serif;font-size:1.75rem;font-weight:400;margin-bottom:10px;line-height:1.25;">
                    <?php echo htmlspecialchars($project['title']); ?>
                </h2>
                <p style="color:rgba(255,255,255,.7);font-size:14px;">
                    By <a href="portfolio.php?user=<?php echo htmlspecialchars($project['student_uid']); ?>"
                          style="color:#fff;font-weight:700;text-decoration:none;">
                        <?php echo htmlspecialchars($project['student_name']); ?>
                    </a>
                    &mdash; <a href="mailto:<?php echo htmlspecialchars($project['student_email']); ?>"
                               style="color:var(--accent);text-decoration:none;"><?php echo htmlspecialchars($project['student_email']); ?></a>
                </p>
                <?php if (!empty($members)): ?>
                <div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:7px;align-items:center;">
                    <span style="font-size:12px;color:rgba(255,255,255,.55);font-weight:600;">👥 Team:</span>
                    <?php foreach ($members as $m): ?>
                    <?php if ($m['user_id']): ?>
                        <a href="portfolio.php?user=<?php echo (int)$m['user_id']; ?>"
                           style="background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25);color:#fff;text-decoration:none;font-size:12px;font-weight:600;padding:3px 10px;border-radius:20px;display:inline-flex;align-items:center;gap:4px;transition:.15s;"
                           onmouseover="this.style.background='rgba(255,255,255,.22)'" onmouseout="this.style.background='rgba(255,255,255,.12)'">
                            <?php echo htmlspecialchars($m['username'] ?? $m['name']); ?>
                        </a>
                    <?php else: ?>
                        <span style="background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:rgba(255,255,255,.75);font-size:12px;font-weight:500;padding:3px 10px;border-radius:20px;">
                            <?php echo htmlspecialchars($m['name']); ?>
                        </span>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end;">
                <span class="badge badge-views" style="font-size:13px;padding:8px 14px;">👁 <?php echo number_format($project['view_count']); ?> views</span>
                <span class="badge badge-views" style="font-size:13px;padding:8px 14px;">⬇ <?php echo number_format($project['download_count']); ?> downloads</span>
                <button id="likeBtn" onclick="toggleLike()"
                        style="display:inline-flex;align-items:center;gap:7px;padding:8px 16px;border-radius:20px;border:2px solid <?php echo $user_liked?'var(--accent)':'rgba(255,255,255,.4)'; ?>;background:<?php echo $user_liked?'var(--accent)':'transparent'; ?>;color:<?php echo $user_liked?'var(--navy)':'#fff'; ?>;font-size:13px;font-weight:600;cursor:pointer;transition:.2s;">
                    <span id="likeHeart"><?php echo $user_liked?'':''; ?></span>
                    <span id="likeCount"><?php echo $like_count; ?></span>
                    <span><?php echo $like_count===1?'Like':'Likes'; ?></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Content -->
    <div class="panel-body">
        <div class="project-view-grid">
            <div>
                <p class="section-label">Project Screenshot</p>
                <img src="<?php echo htmlspecialchars($project['screenshot_path']); ?>"
                     alt="Screenshot" class="project-view-img"
                     onerror="this.src='https://placehold.co/800x500/e8f0fb/002855?text=No+Screenshot'">
            </div>
            <div style="display:flex;flex-direction:column;gap:22px;">
                <div>
                    <p class="section-label">Description &amp; Objectives</p>
                    <p style="font-size:14px;line-height:1.75;color:#374151;white-space:pre-wrap;"><?php echo htmlspecialchars($project['description']); ?></p>
                </div>
                <div>
                    <p class="section-label">Technologies Used</p>
                    <div style="display:flex;flex-wrap:wrap;gap:7px;margin-top:4px;">
                        <?php foreach($tech_list as $tech): ?>
                        <span class="badge" style="font-size:13px;padding:6px 12px;"><?php echo htmlspecialchars($tech); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
                    <div style="background:var(--sky);border:1px solid var(--border);border-radius:8px;padding:14px 16px;">
                        <p class="section-label" style="margin-bottom:4px;">Department</p>
                        <p style="font-size:14px;font-weight:600;color:var(--navy);"><?php echo htmlspecialchars($project['dept_name']); ?></p>
                    </div>
                    <div style="background:var(--sky);border:1px solid var(--border);border-radius:8px;padding:14px 16px;">
                        <p class="section-label" style="margin-bottom:4px;">Academic Year</p>
                        <p style="font-size:14px;font-weight:600;color:var(--navy);"><?php echo htmlspecialchars($project['academic_year']); ?></p>
                    </div>
                    <div style="background:var(--sky);border:1px solid var(--border);border-radius:8px;padding:14px 16px;">
                        <p class="section-label" style="margin-bottom:4px;">Project Type</p>
                        <p style="font-size:14px;font-weight:600;color:var(--navy);">
                            <?php $pt=$project['project_type']??'individual'; echo $pt==='team'?'👥 Team':'👤 Individual'; ?>
                        </p>
                    </div>
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--border);">
                    <a href="download.php?id=<?php echo $id; ?>" target="_blank"
                       style="flex:1;min-width:180px;display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--navy);color:#fff;text-decoration:none;padding:13px 20px;font-weight:600;border-radius:8px;font-size:14px;">
                        📄 Download Technical Report
                    </a>
                    <?php if($safe_github): ?>
                    <a href="<?php echo htmlspecialchars($safe_github); ?>" target="_blank" rel="noopener noreferrer"
                       style="flex:1;min-width:180px;display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#24292e;color:#fff;text-decoration:none;padding:13px 20px;font-weight:600;border-radius:8px;font-size:14px;">
                        ⌥ View on GitHub
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!$is_preview): ?>
<!-- Comments Section -->
<div class="panel fade-up" style="margin-bottom:40px;">
    <div class="panel-body">
        <div class="section-title">Comments <span style="font-size:14px;font-weight:400;color:var(--muted);">(<?php echo mysqli_num_rows($comments_result); ?>)</span></div>

        <?php if ($comment_error): ?>
        <div class="alert alert-danger" style="margin-bottom:16px;"><span class="alert-icon">⚠</span><span><?php echo htmlspecialchars($comment_error); ?></span></div>
        <?php endif; ?>

        <?php if ($user_id): ?>
        <form method="POST" action="project-view.php?id=<?php echo $id; ?>" style="margin-bottom:28px;">
            <input type="hidden" name="action" value="add_comment">
            <div style="display:flex;gap:12px;align-items:flex-start;">
                <div style="width:38px;height:38px;background:linear-gradient(135deg,var(--navy),var(--navy-light));border-radius:10px;display:flex;align-items:center;justify-content:center;font-family:'DM Serif Display',serif;color:#fff;font-size:16px;flex-shrink:0;">
                    <?php echo strtoupper(mb_substr($_SESSION['username'],0,1)); ?>
                </div>
                <div style="flex:1;">
                    <textarea name="comment_text" rows="3" required maxlength="1000"
                              placeholder="Write a comment…"
                              style="width:100%;resize:vertical;"></textarea>
                    <div style="display:flex;justify-content:flex-end;margin-top:8px;">
                        <button type="submit" style="width:auto;padding:9px 20px;">Post Comment</button>
                    </div>
                </div>
            </div>
        </form>
        <?php else: ?>
        <div class="alert alert-info" style="margin-bottom:20px;">
            <span class="alert-icon"></span>
            <span><a href="login.php" style="color:var(--navy);font-weight:600;">Sign in</a> to leave a comment.</span>
        </div>
        <?php endif; ?>

        <?php if (mysqli_num_rows($comments_result)==0): ?>
        <div class="empty-state" style="padding:28px 0;">
            <div class="empty-state-icon" style="font-size:30px;"></div>
            <p style="font-size:14px;">No comments yet. Be the first!</p>
        </div>
        <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:18px;">
            <?php while($c=mysqli_fetch_assoc($comments_result)): ?>
            <div style="display:flex;gap:12px;">
                <div style="width:36px;height:36px;background:linear-gradient(135deg,var(--navy),var(--navy-light));border-radius:9px;display:flex;align-items:center;justify-content:center;font-family:'DM Serif Display',serif;color:#fff;font-size:15px;flex-shrink:0;">
                    <?php echo strtoupper(mb_substr($c['username'],0,1)); ?>
                </div>
                <div style="flex:1;background:var(--off-white);border:1px solid var(--border);border-radius:10px;padding:12px 16px;">
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                        <strong style="font-size:13px;color:var(--navy);"><?php echo htmlspecialchars($c['username']); ?></strong>
                        <span style="font-size:11px;color:var(--muted);"><?php echo date('M j, Y · g:i A', strtotime($c['created_at'])); ?></span>
                    </div>
                    <p style="font-size:14px;color:#374151;line-height:1.6;white-space:pre-wrap;"><?php echo htmlspecialchars($c['comment']); ?></p>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
function toggleLike(){
    <?php if(!$user_id): ?>window.location.href='login.php'; return;<?php endif; ?>
    fetch('project-view.php?id=<?php echo $id; ?>',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'action=toggle_like'})
    .then(r=>r.json()).then(data=>{
        document.getElementById('likeHeart').textContent=data.liked?'❤️':'🤍';
        document.getElementById('likeCount').textContent=data.count;
        const btn=document.getElementById('likeBtn');
        btn.style.borderColor=data.liked?'var(--accent)':'rgba(255,255,255,.4)';
        btn.style.background=data.liked?'var(--accent)':'transparent';
        btn.style.color=data.liked?'var(--navy)':'#fff';
    });
}
</script>

<?php if (!$is_preview) include('includes/footer.php'); ?>