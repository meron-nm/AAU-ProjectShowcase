<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$error   = "";
$success = "";

// ── Self-healing columns ─────────────────────────────────────────────────────
$self_heal = [
    'github_link VARCHAR(255) NULL',
    "project_type ENUM('individual','team') NOT NULL DEFAULT 'individual'",
    "status ENUM('draft','pending','approved','rejected') DEFAULT 'pending'",
    'download_count INT NOT NULL DEFAULT 0',
];
foreach ($self_heal as $col_def) {
    $col_name = explode(' ', $col_def)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM projects LIKE '$col_name'");
    if (mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE projects ADD COLUMN $col_def");
}

// Ensure project_members table exists
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS project_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    user_id INT NULL,
    name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE SET NULL
)");

$base_dir = dirname(__FILE__)."/";
$doc_dir  = $base_dir."uploads/documents/";
$img_dir  = $base_dir."uploads/screenshots/";
if (!is_dir($doc_dir)) mkdir($doc_dir, 0755, true);
if (!is_dir($img_dir)) mkdir($img_dir, 0755, true);

// Disable PHP execution in uploads directory
$htaccess = $base_dir."uploads/.htaccess";
if (!file_exists($htaccess)) {
    file_put_contents($htaccess,
        "php_flag engine off\nOptions -ExecCGI\nAddType text/plain .php .php3 .php4 .php5 .phtml .pht\n");
}

$currentYear = (int)date('Y');

$prev = [
    'title'        => '',
    'description'  => '',
    'academic_year'=> $currentYear,
    'technologies' => '',
    'github_link'  => '',
    'project_type' => 'individual',
    'members'      => [],
];

// ── Editing a draft? ─────────────────────────────────────────────────────────
$edit_id    = 0;
$edit_draft = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $es = mysqli_prepare($conn,
        "SELECT * FROM projects WHERE id=? AND student_id=? AND status='draft'");
    mysqli_stmt_bind_param($es, "ii", $edit_id, $_SESSION['user_id']);
    mysqli_stmt_execute($es);
    $edit_draft = mysqli_fetch_assoc(mysqli_stmt_get_result($es));
    mysqli_stmt_close($es);
    if ($edit_draft) {
        $prev = [
            'title'        => $edit_draft['title'],
            'description'  => $edit_draft['description'],
            'academic_year'=> $edit_draft['academic_year'],
            'technologies' => $edit_draft['technologies_used'],
            'github_link'  => $edit_draft['github_link'] ?? '',
            'project_type' => $edit_draft['project_type'] ?? 'individual',
            'members'      => [],
        ];
        // Load existing members
        $ms = mysqli_query($conn,
            "SELECT name, user_id FROM project_members WHERE project_id=$edit_id ORDER BY id");
        while ($m = mysqli_fetch_assoc($ms)) $prev['members'][] = $m;
    } else {
        $edit_id = 0; // not found / not owner
    }
}

// ── POST handler ─────────────────────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title        = trim($_POST['title']);
    $description  = trim($_POST['description']);
    $year         = intval($_POST['academic_year']);
    $tech         = trim($_POST['technologies']);
    $github_raw   = trim($_POST['github_link']);
    $project_type = ($_POST['project_type'] ?? 'individual') === 'team' ? 'team' : 'individual';
    $is_draft     = isset($_POST['save_draft']);
    $user_id      = $_SESSION['user_id'];
    $editing      = intval($_POST['edit_id'] ?? 0);

    $prev = [
        'title'        => $title,
        'description'  => $description,
        'academic_year'=> $year,
        'technologies' => $tech,
        'github_link'  => $github_raw,
        'project_type' => $project_type,
        'members'      => [],
    ];

    // Parse & validate team members
    $member_names    = array_filter(array_map('trim', $_POST['member_names']    ?? []), 'strlen');
    $member_userids  = $_POST['member_user_ids'] ?? [];
    $members_payload = [];
    $seen_userids    = [];  // prevent duplicate tagging of the same registered account
    $unresolved      = [];  // names that didn't match a real, registered student account
    foreach ($member_names as $i => $mname) {
        $raw_uid = isset($member_userids[$i]) ? trim($member_userids[$i]) : '';
        $mid     = null;

        if ($raw_uid !== '' && is_numeric($raw_uid) && intval($raw_uid) > 0) {
            $candidate_uid = intval($raw_uid);
            // Verify this user_id actually corresponds to a registered student
            $vfy = mysqli_prepare($conn, "SELECT id, username FROM users WHERE id=? AND role='student'");
            mysqli_stmt_bind_param($vfy, "i", $candidate_uid);
            mysqli_stmt_execute($vfy);
            $vfy_row = mysqli_fetch_assoc(mysqli_stmt_get_result($vfy));
            mysqli_stmt_close($vfy);

            if ($vfy_row && !in_array($candidate_uid, $seen_userids)) {
                $mid              = $candidate_uid;
                $seen_userids[]   = $candidate_uid;
                // Use the registered username as the canonical name
                $mname = $vfy_row['username'];
            }
            // else: not found, or a duplicate tag of an already-used account → unresolved below
        }

        // Fallback: no (valid) hidden id was submitted — e.g. the person typed a
        // real username but moved on without clicking the autocomplete suggestion.
        // Try an exact, case-insensitive username match before giving up on them.
        if ($mid === null) {
            $lookup_name = ltrim($mname, '@');
            if ($lookup_name !== '') {
                $vfy2 = mysqli_prepare($conn, "SELECT id, username FROM users WHERE username = ? AND role='student'");
                mysqli_stmt_bind_param($vfy2, "s", $lookup_name);
                mysqli_stmt_execute($vfy2);
                $vfy2_row = mysqli_fetch_assoc(mysqli_stmt_get_result($vfy2));
                mysqli_stmt_close($vfy2);

                if ($vfy2_row && !in_array((int)$vfy2_row['id'], $seen_userids)) {
                    $mid            = (int)$vfy2_row['id'];
                    $seen_userids[] = $mid;
                    $mname          = $vfy2_row['username'];
                }
            }
        }

        if ($mid === null) {
            // No valid, unique, registered account behind this entry.
            // Still kept in the payload so a *draft* can retain it for editing later,
            // but flagged in $unresolved so final submission gets blocked below.
            $unresolved[] = $mname;
        }
        $members_payload[] = ['name' => $mname, 'user_id' => $mid];
        $prev['members'][] = ['name' => $mname, 'user_id' => $mid];
    }

    if ($project_type === 'team' && !$is_draft && !empty($unresolved)) {
        $error = "These team members aren't linked to a registered account: "
               . implode(', ', $unresolved)
               . ". Search and select them from the suggestions (type @ then their username), or remove them.";
    }

    // Validate GitHub URL
    $github = '';
    if (empty($error) && $github_raw !== '') {
        $validated = filter_var($github_raw, FILTER_VALIDATE_URL);
        if (!$validated || stripos(parse_url($validated, PHP_URL_HOST), 'github.com') === false) {
            $error = "The GitHub URL is not valid. Enter a full https://github.com/... URL or leave it blank.";
        } else {
            $github = $validated;
        }
    } elseif ($github_raw !== '') {
        $validated = filter_var($github_raw, FILTER_VALIDATE_URL);
        if ($validated && stripos(parse_url($validated, PHP_URL_HOST), 'github.com') !== false) {
            $github = $validated;
        }
    }

    // For drafts only text fields are required; for submission all files required too
    if (empty($error) && !$is_draft) {
        if ($year < 2000 || $year > $currentYear)
            $error = "Academic year must be between 2000 and {$currentYear}.";
    }

    if (empty($error)) {
        $u       = mysqli_query($conn, "SELECT department_id FROM users WHERE id=".intval($user_id));
        $u_data  = mysqli_fetch_assoc($u);
        $dept_id = $u_data['department_id'];

        $doc_file = $_FILES['document']  ?? null;
        $img_file = $_FILES['screenshot'] ?? null;

        $has_doc = $doc_file && !empty($doc_file['name']) && $doc_file['error'] === UPLOAD_ERR_OK;
        $has_img = $img_file && !empty($img_file['name']) && $img_file['error'] === UPLOAD_ERR_OK;

        // For full submission, files are required (unless editing a draft that already has files)
        if (!$is_draft) {
            if (empty($title) || empty($description) || empty($tech)) {
                $error = "Please fill in all required text fields.";
            } elseif (!$has_doc && !($editing && !empty($edit_draft['document_path']))) {
                $error = "Please attach the PDF technical report.";
            } elseif (!$has_img && !($editing && !empty($edit_draft['screenshot_path']))) {
                $error = "Please attach the project screenshot.";
            }
        }

        if (empty($error)) {
            $doc_db = $editing && !$has_doc ? ($edit_draft['document_path'] ?? '') : '';
            $img_db = $editing && !$has_img ? ($edit_draft['screenshot_path'] ?? '') : '';

            // ── Validate & move document ─────────────────────────────
            if ($has_doc) {
                // MIME validation
                $finfo   = new finfo(FILEINFO_MIME_TYPE);
                $doc_mime= $finfo->file($doc_file['tmp_name']);
                $doc_ext = strtolower(pathinfo($doc_file['name'], PATHINFO_EXTENSION));
                if ($doc_ext !== 'pdf' || $doc_mime !== 'application/pdf') {
                    $error = "Documentation must be a valid PDF file.";
                } elseif ($doc_file['size'] > 2*1024*1024) {
                    $error = "PDF exceeds 2MB limit (".round($doc_file['size']/1048576, 1)."MB). Please compress it.";
                } else {
                    $doc_name = uniqid("doc_").".pdf";
                    if (move_uploaded_file($doc_file['tmp_name'], $doc_dir.$doc_name))
                        $doc_db = "uploads/documents/".$doc_name;
                    else
                        $error = "Failed to save PDF. Check uploads directory permissions.";
                }
            }

            // ── Validate & move screenshot ───────────────────────────
            if (empty($error) && $has_img) {
                $finfo    = new finfo(FILEINFO_MIME_TYPE);
                $img_mime = $finfo->file($img_file['tmp_name']);
                $img_ext  = strtolower(pathinfo($img_file['name'], PATHINFO_EXTENSION));
                $allowed_img_mimes = ['image/jpeg', 'image/png'];
                $allowed_img_exts  = ['jpg','jpeg','png'];
                if (!in_array($img_ext, $allowed_img_exts) || !in_array($img_mime, $allowed_img_mimes)) {
                    $error = "Screenshot must be a valid JPG or PNG image.";
                } elseif ($img_file['size'] > 2*1024*1024) {
                    $error = "Screenshot exceeds 2MB limit (".round($img_file['size']/1048576, 1)."MB).";
                } else {
                    $img_name = uniqid("img_").".".$img_ext;
                    if (move_uploaded_file($img_file['tmp_name'], $img_dir.$img_name))
                        $img_db = "uploads/screenshots/".$img_name;
                    else
                        $error = "Failed to save screenshot. Check uploads directory permissions.";
                }
            }

            if (empty($error) && ($is_draft || (!empty($doc_db) && !empty($img_db)))) {
                $new_status = $is_draft ? 'draft' : 'pending';

                if ($editing) {
                    // Update existing draft
                    $stmt = mysqli_prepare($conn,
                        "UPDATE projects SET title=?,description=?,academic_year=?,technologies_used=?,
                         document_path=?,screenshot_path=?,github_link=?,project_type=?,status=?
                         WHERE id=? AND student_id=? AND status='draft'");
                    mysqli_stmt_bind_param($stmt, "ssisssssiii",
                        $title, $description, $year, $tech,
                        $doc_db, $img_db, $github, $project_type, $new_status,
                        $editing, $user_id);
                    $ok = mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    $inserted_id = $ok ? $editing : 0;
                } else {
                    $stmt = mysqli_prepare($conn,
                        "INSERT INTO projects
                            (title,description,academic_year,technologies_used,document_path,
                             screenshot_path,github_link,project_type,status,student_id,department_id)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                    mysqli_stmt_bind_param($stmt, "ssissssssii",
                        $title, $description, $year, $tech,
                        $doc_db, $img_db, $github, $project_type, $new_status,
                        $user_id, $dept_id);
                    $ok = mysqli_stmt_execute($stmt);
                    $inserted_id = $ok ? mysqli_insert_id($conn) : 0;
                    mysqli_stmt_close($stmt);
                }

                if ($inserted_id) {
                    // Sync team members
                    $del = mysqli_prepare($conn, "DELETE FROM project_members WHERE project_id=?");
                    mysqli_stmt_bind_param($del, "i", $inserted_id);
                    mysqli_stmt_execute($del); mysqli_stmt_close($del);

                    foreach ($members_payload as $m) {
                        $ins = mysqli_prepare($conn,
                            "INSERT INTO project_members (project_id,user_id,name) VALUES (?,?,?)");
                        mysqli_stmt_bind_param($ins, "iis", $inserted_id, $m['user_id'], $m['name']);
                        mysqli_stmt_execute($ins); mysqli_stmt_close($ins);
                    }

                    if ($is_draft) {
                        $success = "Draft saved! You can continue editing and submit when ready.";
                        // Reload page in edit mode
                        header("Location: submit-project.php?edit=$inserted_id&saved=1");
                        exit();
                    } else {
                        $success = "Project submitted successfully! It is now pending administrator approval.";
                        $prev = ['title'=>'','description'=>'','academic_year'=>$currentYear,
                                 'technologies'=>'','github_link'=>'','project_type'=>'individual','members'=>[]];
                        $edit_id = 0;
                    }
                } else {
                    $error = "A database error occurred. Please try again.";
                }
            }
        }
    }
}

$draft_saved = isset($_GET['saved']);

include('includes/header.php');
?>

<div class="form-box fade-up" style="max-width:700px;">
    <div class="form-box-header">
        <h2><?php echo $edit_id ? 'Edit Draft' : 'Submit Your Project'; ?></h2>
        <p>Fill in your project details — <?php echo $edit_id ? 'save as draft or submit for review' : 'save as draft anytime, or submit directly for review'; ?></p>
    </div>
    <div class="form-box-body">

        <?php if ($error): ?>
        <div class="alert alert-danger"><span class="alert-icon">⚠</span>
            <span><?php echo htmlspecialchars($error); ?></span></div>
        <?php endif; ?>
        <?php if ($success): ?>
        <div class="alert alert-success"><span class="alert-icon">✓</span>
            <span><?php echo htmlspecialchars($success); ?>
                <a href="profile.php" style="color:var(--success);font-weight:700;">View your profile →</a>
            </span></div>
        <?php endif; ?>
        <?php if ($draft_saved && !$success): ?>
        <div class="alert alert-info"><span class="alert-icon">💾</span>
            <span>Draft saved. Keep editing or submit when ready.</span></div>
        <?php endif; ?>

        <form id="submitForm" method="POST" action="submit-project.php" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="edit_id" value="<?php echo $edit_id; ?>">

            <div class="form-row">
                <label for="title">Project Title *</label>
                <input type="text" id="title" name="title" required
                       value="<?php echo htmlspecialchars($prev['title']); ?>"
                       placeholder="Give your project a clear, descriptive title">
                <span class="field-error" id="err-title"></span>
            </div>

            <!-- Project Type -->
            <div class="form-row">
                <label>Project Type *</label>
                <div class="project-type-toggle">
                    <label class="type-option <?php echo $prev['project_type']==='individual'?'selected':''; ?>">
                        <input type="radio" name="project_type" value="individual"
                               <?php echo $prev['project_type']==='individual'?'checked':''; ?>>
                        <span class="type-icon">👤</span>
                        <span class="type-label">Individual</span>
                        <span class="type-desc">Solo project by one student</span>
                    </label>
                    <label class="type-option <?php echo $prev['project_type']==='team'?'selected':''; ?>">
                        <input type="radio" name="project_type" value="team"
                               <?php echo $prev['project_type']==='team'?'checked':''; ?>>
                        <span class="type-icon">👥</span>
                        <span class="type-label">Team Project</span>
                        <span class="type-desc">Collaborative group project</span>
                    </label>
                </div>
            </div>

            <!-- Team Members section (shown only for team type) -->
            <div id="teamMembersSection" style="<?php echo $prev['project_type']==='team'?'':'display:none;'; ?>">
                <div class="form-row">
                    <label>Team Members
                        <span style="font-weight:400;color:var(--muted);">(enter names; tag registered users)</span>
                    </label>
                    <div id="membersList" style="display:flex;flex-direction:column;gap:10px;margin-bottom:10px;">
                        <?php
                        $members_to_show = $prev['members'];
                        if (empty($members_to_show)) $members_to_show = [['name'=>'','user_id'=>null]];
                        foreach ($members_to_show as $idx => $m): ?>
                        <div class="member-row" data-idx="<?php echo $idx; ?>">
                            <div style="display:flex;gap:8px;align-items:center;">
                                <div style="flex:1;position:relative;">
                                    <input type="text"
                                           class="member-name-input"
                                           name="member_names[]"
                                           value="<?php echo htmlspecialchars($m['name']); ?>"
                                           placeholder="Member name (type @ to search registered users)"
                                           autocomplete="off"
                                           style="width:100%;padding-right:36px;">
                                    <input type="hidden" name="member_user_ids[]"
                                           class="member-uid"
                                           value="<?php echo $m['user_id'] ? intval($m['user_id']) : ''; ?>">
                                    <?php if ($m['user_id']): ?>
                                    <span class="member-tagged" title="Registered user tagged">✓</span>
                                    <?php endif; ?>
                                    <div class="member-suggestions" style="display:none;"></div>
                                </div>
                                <button type="button" class="btn-remove-member"
                                        onclick="removeMember(this)"
                                        style="width:34px;height:34px;min-width:34px;background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger);border-radius:7px;cursor:pointer;font-size:16px;padding:0;display:flex;align-items:center;justify-content:center;">✕</button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" id="addMemberBtn"
                            onclick="addMemberRow()"
                            style="background:var(--sky);color:var(--navy);border:1.5px dashed var(--navy-light);border-radius:7px;padding:8px 16px;font-size:13px;font-weight:600;cursor:pointer;width:100%;margin-top:2px;">
                        + Add Another Member
                    </button>
                    <p style="font-size:12px;color:var(--muted);margin-top:6px;">Type <strong>@username</strong> to search and tag a registered student. Otherwise, just type their name.</p>
                </div>
            </div>

            <div class="form-row">
                <label for="description">Project Description &amp; Objectives *</label>
                <textarea id="description" name="description" rows="5" required
                          placeholder="Describe what your project does, the problem it solves, and your objectives…"><?php echo htmlspecialchars($prev['description']); ?></textarea>
                <span class="field-error" id="err-description"></span>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px;">
                <div class="form-row">
                    <label for="academic_year">Academic Year *</label>
                    <input type="number" id="academic_year" name="academic_year"
                           min="2000" max="<?php echo $currentYear; ?>"
                           value="<?php echo htmlspecialchars($prev['academic_year']); ?>" required>
                    <span class="field-error" id="err-year"></span>
                </div>
                <div class="form-row">
                    <label for="technologies">Technologies Used *</label>
                    <input type="text" id="technologies" name="technologies" required
                           value="<?php echo htmlspecialchars($prev['technologies']); ?>"
                           placeholder="PHP, MySQL, JavaScript, …">
                    <span class="field-error" id="err-tech"></span>
                </div>
            </div>

            <div class="form-row">
                <label for="github_link">GitHub Repository
                    <span style="font-weight:400;color:var(--muted);">(optional)</span>
                </label>
                <input type="url" id="github_link" name="github_link"
                       value="<?php echo htmlspecialchars($prev['github_link']); ?>"
                       placeholder="https://github.com/username/repository">
                <span class="field-error" id="err-github"></span>
            </div>

            <div class="divider"></div>

            <div class="form-row">
                <label for="document">Technical Report *
                    <span style="font-weight:400;color:var(--muted);">PDF only · max 2MB</span>
                    <?php if ($edit_id && !empty($edit_draft['document_path'])): ?>
                    <span style="color:var(--success);font-size:12px;"> — current file kept if none selected</span>
                    <?php endif; ?>
                </label>
                <div class="file-drop-zone" id="docZone">
                    <input type="file" id="document" name="document" accept=".pdf"
                           <?php echo (!$edit_id) ? 'required' : ''; ?> class="file-hidden">
                    <div class="fdc" id="docContent">
                        <span style="font-size:26px;">📄</span>
                        <span class="fdc-text">Click to select PDF <span style="font-weight:400;color:var(--muted);">or drag &amp; drop</span></span>
                        <span class="fdc-hint">PDF format · Maximum 2MB</span>
                    </div>
                </div>
                <span class="field-error" id="err-doc"></span>
            </div>

            <div class="form-row">
                <label for="screenshot">Project Screenshot *
                    <span style="font-weight:400;color:var(--muted);">JPG or PNG · max 2MB</span>
                    <?php if ($edit_id && !empty($edit_draft['screenshot_path'])): ?>
                    <span style="color:var(--success);font-size:12px;"> — current file kept if none selected</span>
                    <?php endif; ?>
                </label>
                <div class="file-drop-zone" id="imgZone">
                    <input type="file" id="screenshot" name="screenshot" accept=".jpg,.jpeg,.png"
                           <?php echo (!$edit_id) ? 'required' : ''; ?> class="file-hidden">
                    <div class="fdc" id="imgContent">
                        <span style="font-size:26px;">🖼</span>
                        <span class="fdc-text">Click to select image <span style="font-weight:400;color:var(--muted);">or drag &amp; drop</span></span>
                        <span class="fdc-hint">JPG or PNG format · Maximum 2MB</span>
                    </div>
                </div>
                <span class="field-error" id="err-img"></span>
                <div id="imgPreviewWrap" style="display:none;margin-top:10px;">
                    <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);margin-bottom:6px;">Preview</p>
                    <img id="imgPreview" src="" alt="Preview"
                         style="max-width:100%;max-height:220px;border-radius:8px;border:1px solid var(--border);box-shadow:var(--shadow-sm);">
                </div>
            </div>

            <div style="display:flex;gap:12px;margin-top:12px;flex-wrap:wrap;">
                <button type="submit" name="save_draft" value="1"
                        style="flex:1;min-width:140px;background:transparent;color:var(--navy);border:2px solid var(--navy);padding:13px 20px;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;transition:.2s;"
                        onmouseover="this.style.background='var(--sky)'" onmouseout="this.style.background='transparent'">
                    💾 Save as Draft
                </button>
                <button type="submit" class="btn-full" style="flex:2;min-width:200px;margin-top:0;">
                    Submit for Review →
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.field-error{display:block;font-size:12px;color:var(--danger);margin-top:5px;min-height:16px;font-weight:500;}
.file-drop-zone{position:relative;border:2px dashed var(--border);border-radius:10px;background:var(--sky);padding:22px 16px;text-align:center;cursor:pointer;transition:border-color .2s,background .2s;}
.file-drop-zone:hover,.file-drop-zone.drag-over{border-color:var(--navy-light);background:#dde8f8;}
.file-drop-zone.has-file{border-color:var(--success);background:var(--success-bg);border-style:solid;}
.file-drop-zone.has-error{border-color:var(--danger);background:var(--danger-bg);}
.file-hidden{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer;border:none!important;padding:0!important;margin:0!important;background:none!important;}
.fdc{display:flex;flex-direction:column;align-items:center;gap:4px;pointer-events:none;}
.fdc-text{font-size:14px;font-weight:600;color:var(--navy);}
.fdc-hint{font-size:12px;color:var(--muted);}
.project-type-toggle{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:4px;}
.type-option{display:flex;flex-direction:column;align-items:center;gap:4px;padding:16px 12px;border:2px solid var(--border);border-radius:10px;cursor:pointer;transition:border-color .2s,background .2s;text-align:center;background:var(--white);position:relative;}
.type-option input[type="radio"]{position:absolute;opacity:0;width:0;height:0;}
.type-option:hover{border-color:var(--navy-light);background:var(--sky);}
.type-option.selected{border-color:var(--navy);background:var(--sky);}
.type-option.selected::after{content:'✓';position:absolute;top:8px;right:10px;font-size:12px;font-weight:700;color:var(--navy);}
.type-icon{font-size:24px;}.type-label{font-size:14px;font-weight:700;color:var(--navy);}.type-desc{font-size:11px;color:var(--muted);line-height:1.4;}
/* Member row styles */
.member-tagged{position:absolute;right:10px;top:50%;transform:translateY(-50%);color:var(--success);font-size:14px;font-weight:700;}
.input-error{border-color:var(--danger)!important;}
.member-suggestions{position:absolute;top:calc(100% + 4px);left:0;right:0;background:#fff;border:1px solid var(--border);border-radius:8px;box-shadow:var(--shadow-md);z-index:200;max-height:180px;overflow-y:auto;}
.member-suggestion-item{padding:9px 14px;cursor:pointer;font-size:13px;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--border);}
.member-suggestion-item:last-child{border-bottom:none;}
.member-suggestion-item:hover{background:var(--sky);}
.member-suggestion-avatar{width:26px;height:26px;background:linear-gradient(135deg,var(--navy),var(--navy-light));border-radius:6px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:12px;font-weight:700;flex-shrink:0;}
</style>

<script>
(function(){
    // ── Project type toggle + show/hide team members ─────────────────────────
    function syncTeamSection(){
        const selected = document.querySelector('.type-option.selected input[type="radio"]');
        const show = selected && selected.value === 'team';
        document.getElementById('teamMembersSection').style.display = show ? '' : 'none';
    }
    document.querySelectorAll('.type-option').forEach(function(opt){
        opt.addEventListener('click', function(){
            document.querySelectorAll('.type-option').forEach(o => o.classList.remove('selected'));
            this.classList.add('selected');
            this.querySelector('input[type="radio"]').checked = true;
            syncTeamSection();
        });
    });
    syncTeamSection();

    // ── Member rows ──────────────────────────────────────────────────────────
    function attachMemberEvents(row){
        const input  = row.querySelector('.member-name-input');
        const uidInp = row.querySelector('.member-uid');
        const sugg   = row.querySelector('.member-suggestions');

        let debounce;
        input.addEventListener('input', function(){
            uidInp.value = '';
            this.classList.remove('input-error');
            const warn = document.getElementById('err-members');
            if (warn) warn.textContent = '';
            const tagged = row.querySelector('.member-tagged');
            if (tagged) tagged.remove();
            const noAcct = row.querySelector('.member-no-account');
            if (noAcct) noAcct.remove();

            clearTimeout(debounce);
            const q = this.value.replace(/^@/, '').trim();
            if (q.length < 2){ sugg.style.display='none'; return; }

            debounce = setTimeout(function(){
                fetch('search_users.php?q='+encodeURIComponent(q))
                    .then(r=>r.json())
                    .then(data=>{
                        if (!data.length){ sugg.style.display='none'; return; }
                        sugg.innerHTML = data.map(u=>
                            `<div class="member-suggestion-item" data-id="${u.id}" data-name="${u.username}">
                                <div class="member-suggestion-avatar">${u.username[0].toUpperCase()}</div>
                                <div><strong>${u.username}</strong><span style="color:var(--muted);font-size:11px;margin-left:6px;">${u.dept||''}</span></div>
                             </div>`
                        ).join('');
                        sugg.style.display='block';
                        sugg.querySelectorAll('.member-suggestion-item').forEach(function(item){
                            item.addEventListener('mousedown', function(e){
                                e.preventDefault();
                                input.value  = this.dataset.name;
                                uidInp.value = this.dataset.id;
                                sugg.style.display='none';
                                // add checkmark
                                let sp = row.querySelector('.member-tagged');
                                if (!sp){ sp=document.createElement('span'); sp.className='member-tagged'; sp.title='Registered user tagged'; sp.textContent='✓'; input.parentNode.appendChild(sp); }
                            });
                        });
                    }).catch(()=>{sugg.style.display='none';});
            }, 280);
        });
        input.addEventListener('blur', function(){
            setTimeout(()=>{
                sugg.style.display='none';
                // If the field has a name but no user_id linked, show "No Account" indicator
                const uid = uidInp.value.trim();
                const val = input.value.trim();
                const tagged = row.querySelector('.member-tagged');
                const noAcct = row.querySelector('.member-no-account');
                if (val && !uid) {
                    if (tagged) tagged.remove();
                    if (!noAcct) {
                        const sp = document.createElement('span');
                        sp.className = 'member-no-account';
                        sp.title = 'Not linked to a registered account';
                        sp.textContent = '⚠';
                        sp.style.cssText = 'position:absolute;right:10px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:13px;';
                        input.parentNode.appendChild(sp);
                    }
                } else if (uid) {
                    if (noAcct) noAcct.remove();
                }
            }, 200);
        });
    }

    document.querySelectorAll('.member-row').forEach(attachMemberEvents);

    window.addMemberRow = function(){
        const list = document.getElementById('membersList');
        const idx  = list.querySelectorAll('.member-row').length;
        const div  = document.createElement('div');
        div.className = 'member-row';
        div.dataset.idx = idx;
        div.innerHTML = `<div style="display:flex;gap:8px;align-items:center;">
            <div style="flex:1;position:relative;">
                <input type="text" class="member-name-input" name="member_names[]"
                       value="" placeholder="Member name (type @ to search registered users)"
                       autocomplete="off" style="width:100%;padding-right:36px;">
                <input type="hidden" name="member_user_ids[]" class="member-uid" value="">
                <div class="member-suggestions" style="display:none;"></div>
            </div>
            <button type="button" class="btn-remove-member" onclick="removeMember(this)"
                    style="width:34px;height:34px;min-width:34px;background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger);border-radius:7px;cursor:pointer;font-size:16px;padding:0;display:flex;align-items:center;justify-content:center;">✕</button>
        </div>`;
        list.appendChild(div);
        attachMemberEvents(div);
        div.querySelector('.member-name-input').focus();
    };

    window.removeMember = function(btn){
        const row = btn.closest('.member-row');
        const list = document.getElementById('membersList');
        if (list.querySelectorAll('.member-row').length > 1) row.remove();
        else { row.querySelector('.member-name-input').value=''; row.querySelector('.member-uid').value=''; }
    };

    // ── File drop zones ──────────────────────────────────────────────────────
    const MAX = 2*1024*1024;
    const CY  = <?php echo $currentYear; ?>;

    function setupZone(zoneId, inputId, contentId, errId, exts, extMsg, hasPreview){
        const zone=document.getElementById(zoneId),inp=document.getElementById(inputId),
              cnt=document.getElementById(contentId),err=document.getElementById(errId);
        function check(file){ if(!file) return null;
            const ext=file.name.split('.').pop().toLowerCase();
            if(!exts.includes(ext)) return extMsg;
            if(file.size>MAX) return 'File is '+(file.size/1048576).toFixed(1)+'MB — must be under 2MB.';
            return null; }
        function render(file){ const msg=check(file); err.textContent=msg||'';
            if(msg){ zone.classList.remove('has-file');zone.classList.add('has-error');
                cnt.innerHTML='<span style="font-size:24px;">⚠️</span><span class="fdc-text" style="color:var(--danger);">'+file.name+'</span><span class="fdc-hint" style="color:var(--danger);">'+msg+'</span>';
            } else { zone.classList.remove('has-error');zone.classList.add('has-file');
                cnt.innerHTML='<span style="font-size:24px;">✅</span><span class="fdc-text" style="color:var(--success);">'+file.name+'</span><span class="fdc-hint">'+Math.round(file.size/1024)+' KB · Click to change</span>';
                if(hasPreview&&file.type.startsWith('image/')){ const r=new FileReader();r.onload=function(e){document.getElementById('imgPreview').src=e.target.result;document.getElementById('imgPreviewWrap').style.display='block';};r.readAsDataURL(file); }
            } }
        inp.addEventListener('change',function(){if(this.files[0])render(this.files[0]);});
        zone.addEventListener('dragover',function(e){e.preventDefault();zone.classList.add('drag-over');});
        zone.addEventListener('dragleave',function(){zone.classList.remove('drag-over');});
        zone.addEventListener('drop',function(e){e.preventDefault();zone.classList.remove('drag-over');const f=e.dataTransfer.files[0];if(f){const dt=new DataTransfer();dt.items.add(f);inp.files=dt.files;render(f);}});
    }
    setupZone('docZone','document','docContent','err-doc',['pdf'],'Only PDF files are accepted for the report.',false);
    setupZone('imgZone','screenshot','imgContent','err-img',['jpg','jpeg','png'],'Only JPG and PNG images are accepted.',true);

    // ── Year validation ──────────────────────────────────────────────────────
    const yrEl=document.getElementById('academic_year');
    yrEl.addEventListener('input',function(){ const v=parseInt(this.value),errEl=document.getElementById('err-year');
        if(v>CY){errEl.textContent='Academic year cannot be in the future (max '+CY+').';this.classList.add('input-error');}
        else{errEl.textContent='';this.classList.remove('input-error');} });
    yrEl.addEventListener('blur',function(){if(parseInt(this.value)>CY)this.value=CY;});

    // ── Submit gate (skip for draft) ─────────────────────────────────────────
    document.getElementById('submitForm').addEventListener('submit',function(e){
        if(e.submitter&&e.submitter.name==='save_draft') return; // skip validation for drafts
        let ok=true;
        function fe(id,msg){const el=document.getElementById(id);if(el)el.textContent=msg;if(msg)ok=false;}
        fe('err-title',       document.getElementById('title').value.trim()===''?'Project title is required.':'');
        fe('err-description', document.getElementById('description').value.trim()===''?'Description is required.':'');
        fe('err-tech',        document.getElementById('technologies').value.trim()===''?'List at least one technology.':'');
        const yr=parseInt(yrEl.value);
        fe('err-year',(isNaN(yr)||yr<2000||yr>CY)?'Year must be between 2000 and '+CY+'.':'');
        const gh=document.getElementById('github_link').value.trim();
        fe('err-github',(gh!==''&&!/^https:\/\/(www\.)?github\.com\/.+/.test(gh))?'Must be a https://github.com/... URL.':'');
        const editId = parseInt(document.querySelector('[name="edit_id"]').value)||0;
        if(!document.getElementById('document').files?.length && !editId){
            document.getElementById('err-doc').textContent='Please attach your PDF report.';
            document.getElementById('docZone').classList.add('has-error');ok=false; }
        if(!document.getElementById('screenshot').files?.length && !editId){
            document.getElementById('err-img').textContent='Please attach your screenshot.';
            document.getElementById('imgZone').classList.add('has-error');ok=false; }


        if(!ok){e.preventDefault();const f=document.querySelector('.field-error:not(:empty),.has-error,.input-error');if(f)f.scrollIntoView({behavior:'smooth',block:'center'});}
    });
})();
</script>

<?php include('includes/footer.php'); ?>