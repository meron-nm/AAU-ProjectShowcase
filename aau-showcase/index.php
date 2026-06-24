<?php
include('includes/dbconnect.php');
session_start();

if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'admin') {
    header("Location: admin-dashboard.php"); exit();
}

$logged_in = isset($_SESSION['user_id']);

$stats = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT
        (SELECT COUNT(*) FROM projects WHERE status='approved') AS total,
        (SELECT COUNT(*) FROM users    WHERE role='student')    AS students,
        (SELECT COUNT(*) FROM departments)                      AS depts"));

if (!$logged_in) {
    include('includes/header.php');
    ?>

    <div class="home-hero">
        <div class="home-hero-bg"></div>
        <div class="home-hero-inner">
            <div class="home-hero-text fade-up">
                <div class="home-hero-tag">AAU Digital Portfolio</div>
                <h1 class="home-hero-title">
                    Where Student Innovation <span class="home-hero-title-accent">Gets Recognised</span>
                </h1>
                <p class="home-hero-sub">
                    A showcase of academic projects from Addis Ababa University. Sign in or create a free
                    account to browse projects by department, year, or technology - and to publish your own work.
                </p>
                <div class="home-hero-actions">
                    <a href="register.php" class="hero-btn-primary">Get Started →</a>
                    <a href="login.php"    class="hero-btn-ghost">Sign In</a>
                </div>
            </div>
            <div class="home-hero-stats fade-up-2">
                <div class="hero-stat-chip">
                    <span class="hero-stat-num"><?php echo number_format($stats['total']); ?></span>
                    <span class="hero-stat-lbl">Projects</span>
                </div>
                <div class="hero-stat-chip">
                    <span class="hero-stat-num"><?php echo number_format($stats['students']); ?></span>
                    <span class="hero-stat-lbl">Students</span>
                </div>
                <div class="hero-stat-chip">
                    <span class="hero-stat-num"><?php echo number_format($stats['depts']); ?></span>
                    <span class="hero-stat-lbl">Depts</span>
                </div>
            </div>
        </div>
    </div>

    <div class="fade-up-3" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin:36px 0;">
        <div class="panel" style="text-align:center;padding:28px 20px;">
            <div style="font-size:30px;margin-bottom:10px;"></div>
            <h3 style="font-family:'DM Serif Display',serif;font-weight:400;color:var(--navy);margin-bottom:8px;">Showcase Your Work</h3>
            <p style="font-size:13.5px;color:var(--muted);line-height:1.6;">Submit your projects - reports, screenshots, and source links - and build a personal portfolio.</p>
        </div>
        <div class="panel" style="text-align:center;padding:28px 20px;">
            <div style="font-size:30px;margin-bottom:10px;"></div>
            <h3 style="font-family:'DM Serif Display',serif;font-weight:400;color:var(--navy);margin-bottom:8px;">Discover Projects</h3>
            <p style="font-size:13.5px;color:var(--muted);line-height:1.6;">Browse approved projects from across AAU's tech departments, filterable by year, technology, and more.</p>
        </div>
        <div class="panel" style="text-align:center;padding:28px 20px;">
            <div style="font-size:30px;margin-bottom:10px;"></div>
            <h3 style="font-family:'DM Serif Display',serif;font-weight:400;color:var(--navy);margin-bottom:8px;">Build Your Portfolio</h3>
            <p style="font-size:13.5px;color:var(--muted);line-height:1.6;">Every approved submission becomes part of your portfolio page, visible to the AAU community.</p>
        </div>
    </div>

    <div class="panel fade-up-3" style="text-align:center;padding:48px 24px;margin-bottom:24px;">
        <h2 style="font-family:'DM Serif Display',serif;font-size:1.3rem;font-weight:400;color:var(--navy);margin-bottom:10px;">Sign in to browse the showcase</h2>
        <p style="color:var(--muted);max-width:480px;margin:0 auto 24px;">Project listings, portfolios, and downloads are available to registered AAU students and staff.</p>
        <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
            <a href="register.php" style="display:inline-flex;align-items:center;gap:6px;text-decoration:none;padding:13px 26px;border-radius:8px;font-weight:700;font-size:14px;background:var(--accent);color:var(--navy);">Create an Account →</a>
            <a href="login.php" style="display:inline-flex;align-items:center;gap:6px;text-decoration:none;padding:13px 26px;border-radius:8px;font-weight:600;font-size:14px;background:#fff;color:var(--navy);border:1.5px solid var(--border);">Sign In</a>
        </div>
    </div>

    <?php
    include('includes/footer.php');
    exit();
}

$dept_filter = (isset($_GET['dept']) && $_GET['dept'] !== '') ? intval($_GET['dept']) : 0;
$year_filter = (isset($_GET['year']) && $_GET['year'] !== '') ? intval($_GET['year']) : 0;
$search      = isset($_GET['search']) ? trim($_GET['search'])  : '';
$sort        = isset($_GET['sort'])   ? $_GET['sort']          : 'newest';

if (array_key_exists('dept', $_GET)) {
    if ($dept_filter > 0) {
        setcookie("preferred_department", $dept_filter, time()+(7*24*3600), "/");
    } else {
        setcookie("preferred_department", "", time()-3600, "/");
    }
} elseif (empty($dept_filter) && isset($_COOKIE['preferred_department'])) {
    $dept_filter = intval($_COOKIE['preferred_department']);
}

$sort_options = [
    'newest' => 'projects.id DESC',
    'views'  => 'projects.view_count DESC',
    'likes'  => 'like_count DESC',
    'title'  => 'projects.title ASC',
];
$order_by = $sort_options[array_key_exists($sort, $sort_options) ? $sort : 'newest'];

$conditions = ["projects.status = 'approved'"];
$params = []; $types = '';

if (!empty($dept_filter)) {
    $conditions[] = "projects.department_id = ?";
    $params[] = $dept_filter; $types .= 'i';
}
if (!empty($year_filter)) {
    $conditions[] = "projects.academic_year = ?";
    $params[] = $year_filter; $types .= 'i';
}
if ($search !== '') {
    $conditions[] = "(projects.title LIKE ? OR projects.technologies_used LIKE ?)";
    $like = '%'.$search.'%';
    $params[] = $like; $params[] = $like; $types .= 'ss';
}

$where = implode(' AND ', $conditions);
$sql   = "SELECT projects.*, users.username AS student_name, departments.name AS dept_name,
          (SELECT COUNT(*) FROM project_likes WHERE project_id=projects.id) AS like_count
          FROM projects
          JOIN users       ON projects.student_id    = users.id
          JOIN departments ON projects.department_id = departments.id
          WHERE $where ORDER BY $order_by";

$stmt = @mysqli_prepare($conn, $sql);
if (!$stmt) {
    $order_by_fallback = ($sort === 'likes') ? 'projects.id DESC' : $order_by;
    $sql = "SELECT projects.*, users.username AS student_name, departments.name AS dept_name,
            0 AS like_count
            FROM projects
            JOIN users       ON projects.student_id    = users.id
            JOIN departments ON projects.department_id = departments.id
            WHERE $where ORDER BY $order_by_fallback";
    $stmt = mysqli_prepare($conn, $sql);
}
if (!empty($params)) mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$dept_query = mysqli_query($conn, "SELECT * FROM departments ORDER BY name ASC");
$year_query = mysqli_query($conn, "SELECT DISTINCT academic_year FROM projects WHERE status='approved' ORDER BY academic_year DESC");

$result_count = mysqli_num_rows($result);
$is_filtered  = $dept_filter || $year_filter || $search !== '';

include('includes/header.php');
?>

<div class="home-hero">
    <div class="home-hero-bg"></div>
    <div class="home-hero-inner">
        <div class="home-hero-text fade-up">
            <div class="home-hero-tag">AAU Digital Portfolio</div>
            <h1 class="home-hero-title">
                Where Student Innovation <span class="home-hero-title-accent">Gets Recognised</span>
            </h1>
            <p class="home-hero-sub">
                Browse academic projects from Addis Ababa University — filtered by department, year, or technology.
            </p>
            <div class="home-hero-actions">
                <a href="submit-project.php" class="hero-btn-primary">+ Submit Your Project</a>
                <a href="profile.php"        class="hero-btn-ghost">My Profile</a>
            </div>
        </div>
        <div class="home-hero-stats fade-up-2">
            <div class="hero-stat-chip">
                <span class="hero-stat-num"><?php echo number_format($stats['total']); ?></span>
                <span class="hero-stat-lbl">Projects</span>
            </div>
            <div class="hero-stat-chip">
                <span class="hero-stat-num"><?php echo number_format($stats['students']); ?></span>
                <span class="hero-stat-lbl">Students</span>
            </div>
            <div class="hero-stat-chip">
                <span class="hero-stat-num"><?php echo number_format($stats['depts']); ?></span>
                <span class="hero-stat-lbl">Depts</span>
            </div>
        </div>
    </div>
</div>

<div class="filter-bar fade-up-2" style="margin-top:28px;">
    <form method="GET" action="index.php" style="display:contents;" id="filterForm">
        <div class="filter-group" style="flex:2.5;min-width:220px;">
            <label for="search">Search</label>
            <input type="text" id="search" name="search"
                   value="<?php echo htmlspecialchars($search); ?>"
                   placeholder="Project title or technology…">
        </div>
        <div class="filter-group" style="flex:1;min-width:160px;">
            <label for="dept">Department</label>
            <select id="dept" name="dept">
                <option value="" <?php echo $dept_filter===0?'selected':''; ?>>All Departments</option>
                <?php while($d=mysqli_fetch_assoc($dept_query)): ?>
                <option value="<?php echo $d['id']; ?>" <?php echo $dept_filter==$d['id']?'selected':''; ?>>
                    <?php echo htmlspecialchars($d['name']); ?>
                </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="filter-group" style="flex:1;min-width:140px;">
            <label for="year">Year</label>
            <select id="year" name="year">
                <option value="" <?php echo $year_filter===0?'selected':''; ?>>All Years</option>
                <?php while($y=mysqli_fetch_assoc($year_query)): ?>
                <option value="<?php echo $y['academic_year']; ?>" <?php echo $year_filter==$y['academic_year']?'selected':''; ?>>
                    <?php echo htmlspecialchars($y['academic_year']); ?>
                </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="filter-group" style="flex:1;min-width:140px;">
            <label for="sort">Sort By</label>
            <select id="sort" name="sort">
                <option value="newest" <?php echo $sort==='newest'?'selected':''; ?>>Most Recent</option>
                <option value="views"  <?php echo $sort==='views' ?'selected':''; ?>>Most Viewed</option>
                <option value="likes"  <?php echo $sort==='likes' ?'selected':''; ?>>Most Liked</option>
                <option value="title"  <?php echo $sort==='title' ?'selected':''; ?>>Title A–Z</option>
            </select>
        </div>
        <div class="filter-group" style="align-self:flex-end;flex:0 0 auto;">
            <button type="submit">Apply</button>
        </div>
        <?php if ($is_filtered): ?>
        <div class="filter-group" style="align-self:flex-end;flex:0 0 auto;">
            
            <a href="index.php?dept=&year=&search=&sort=newest"
               style="display:inline-flex;align-items:center;gap:6px;text-decoration:none;
                      padding:10px 16px;border-radius:8px;border:1.5px solid var(--border);
                      font-size:14px;color:var(--navy);font-weight:600;background:#fff;">
                ✕ Clear
            </a>
        </div>
        <?php endif; ?>
    </form>
</div>

<div style="display:flex;align-items:center;justify-content:space-between;margin:20px 0 16px;flex-wrap:wrap;gap:8px;" class="fade-up-3">
    <h2 style="font-family:'DM Serif Display',serif;font-size:1.2rem;font-weight:400;color:var(--navy);">
        <?php if ($is_filtered): ?>
            Results
            <span style="font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--muted);margin-left:8px;">
                <?php echo $result_count; ?> project<?php echo $result_count!==1?'s':''; ?> found
            </span>
        <?php else: ?>
            All Projects
            <span style="font-size:14px;font-family:'DM Sans',sans-serif;font-weight:400;color:var(--muted);margin-left:8px;">
                <?php echo $result_count; ?> total
            </span>
        <?php endif; ?>
    </h2>
    <span style="font-size:13px;color:var(--muted);">
        <?php
        $sort_labels = ['newest'=>'Most Recent','views'=>'Most Viewed','likes'=>'Most Liked','title'=>'Title A–Z'];
        echo 'Sorted by: <strong style="color:var(--navy);">'
           . htmlspecialchars($sort_labels[$sort] ?? 'Most Recent')
           . '</strong>';
        ?>
    </span>
</div>

<?php if ($result_count == 0): ?>
<div class="empty-state fade-up-3">
    <div class="empty-state-icon">📂</div>
    <p>No projects match your current filters.</p>
    <a href="index.php?dept=&year=&search=&sort=newest"
       style="color:var(--navy-light);font-weight:600;text-decoration:none;">Clear all filters</a>
</div>
<?php else: ?>
<div class="project-grid fade-up-3">
    <?php while($row=mysqli_fetch_assoc($result)):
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
            <p class="project-card-meta">
                <?php echo htmlspecialchars($row['student_name']); ?>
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