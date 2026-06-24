<?php
include('includes/dbconnect.php');

$error   = "";
$success = "";
$prev    = ['full_name'=>'','username'=>'','email'=>'','bio'=>'','department'=>''];

$_cc = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'full_name'");
if (mysqli_num_rows($_cc) == 0)
    mysqli_query($conn, "ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL AFTER username");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = trim($_POST['full_name']);
    $username  = trim($_POST['username']);
    $email     = trim($_POST['email']);
    $password  = trim($_POST['password']);
    $confirm   = trim($_POST['confirm_password']);
    $dept_id   = intval($_POST['department']);
    $bio       = trim($_POST['bio']);

    $prev = [
        'full_name'  => $full_name,
        'username'   => $username,
        'email'      => $email,
        'bio'        => $bio,
        'department' => $dept_id,
    ];

    $aau_regex = '/^[a-zA-Z]+\.ugr-\d+-\d{2}@aau\.edu\.et$/';

    if (empty($full_name) || empty($username) || empty($email) || empty($password)) {
        $error = "Please fill in all required fields.";
    } elseif (!preg_match('/^[a-zA-Z\s\'\-]{2,60}$/', $full_name)) {
        $error = "Full name must be 2–60 characters and contain only letters, spaces, hyphens, or apostrophes.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!preg_match($aau_regex, $email)) {
        $error = "Only AAU student emails are accepted. Format: name.ugr-ID-YY@aau.edu.et — e.g. naomi.ugr-1599-16@aau.edu.et";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/',$password) || !preg_match('/[a-z]/',$password) || !preg_match('/[0-9]/',$password)) {
        $error = "Password needs at least one uppercase letter, one lowercase letter, and one digit.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        $chk = mysqli_prepare($conn, "SELECT id FROM users WHERE username=? OR email=?");
        mysqli_stmt_bind_param($chk, "ss", $username, $email);
        mysqli_stmt_execute($chk);
        mysqli_stmt_store_result($chk);

        if (mysqli_stmt_num_rows($chk) > 0) {
            $error = "That username or email is already registered.";
        } else {
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $ins = mysqli_prepare($conn,
                "INSERT INTO users (full_name, username, password, email, role, department_id, bio)
                 VALUES (?, ?, ?, ?, 'student', ?, ?)");
            mysqli_stmt_bind_param($ins, "ssssis", $full_name, $username, $hashed, $email, $dept_id, $bio);

            if (mysqli_stmt_execute($ins)) {
                $success = "Registration successful!";
                $prev    = ['full_name'=>'','username'=>'','email'=>'','bio'=>'','department'=>''];
            } else {
                $error = "A server error occurred. Please try again.";
            }
            mysqli_stmt_close($ins);
        }
        mysqli_stmt_close($chk);
    }
}

$departments = [];
$dq = mysqli_query($conn, "SELECT * FROM departments ORDER BY name ASC");
if ($dq) while ($r = mysqli_fetch_assoc($dq)) $departments[] = $r;

include('includes/header.php');
?>

<div class="form-box fade-up" style="max-width:640px;">
    <div class="form-box-header">
        <h2>Create Account</h2>
        <p>Register as a student to submit your projects</p>
    </div>
    <div class="form-box-body">

        <?php if ($error): ?>
        <div class="alert alert-danger"><span class="alert-icon">⚠</span>
            <span><?php echo $error; ?></span></div>
        <?php endif; ?>
        <?php if ($success): ?>
        <div class="alert alert-success"><span class="alert-icon">✓</span>
            <span><?php echo htmlspecialchars($success); ?>
                <a href="login.php" style="color:var(--success);font-weight:700;">Sign in now →</a>
            </span></div>
        <?php endif; ?>

        <form class="registration-form" method="POST" action="register.php" novalidate>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px;">
                <div class="form-row">
                    <label for="full_name">Full Name *</label>
                    <input type="text" id="full_name" name="full_name" required
                           value="<?php echo htmlspecialchars($prev['full_name']); ?>"
                           placeholder="e.g. Naomi Tesfaye"
                           autocomplete="name">
                    <span class="field-error" id="err-fullname"></span>
                </div>
                <div class="form-row">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" required autocomplete="username"
                           value="<?php echo htmlspecialchars($prev['username']); ?>"
                           placeholder="e.g. naomi_t">
                    <span class="field-error" id="err-username"></span>
                </div>
            </div>

            <div class="form-row">
                <label for="department">Department *</label>
                <select id="department" name="department" required>
                    <option value="">Select your department</option>
                    <?php foreach ($departments as $d): ?>
                    <option value="<?php echo $d['id']; ?>"
                        <?php echo $prev['department'] == $d['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($d['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="field-error" id="err-dept"></span>
            </div>

            <div class="form-row">
                <label for="email">AAU Email Address *</label>
                <input type="email" id="email" name="email" required autocomplete="email"
                       value="<?php echo htmlspecialchars($prev['email']); ?>"
                       placeholder="e.g. naomi.ugr-1599-16@aau.edu.et">
                <div class="email-hint-box" id="emailHintBox">
                    <strong>Required format:</strong>
                    <code>name.ugr-ID-YY@aau.edu.et</code><br>
                    Examples:
                    <code>naomi.ugr-1599-16@aau.edu.et</code> &nbsp;·&nbsp;
                    <code>solyana.ugr-8946-16@aau.edu.et</code>
                </div>
                <span class="field-error" id="err-email"></span>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px;">
                <div class="form-row">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required
                           autocomplete="new-password"
                           placeholder="Min 8 chars, A-Z, a-z, 0-9">
                    <div id="strengthWrap" style="display:none;margin-top:6px;">
                        <div style="height:4px;border-radius:2px;background:#e5e7eb;overflow:hidden;">
                            <div id="strengthFill" style="height:100%;border-radius:2px;width:0;transition:width .3s,background .3s;"></div>
                        </div>
                        <p id="strengthLabel" style="font-size:12px;margin:3px 0 0;"></p>
                    </div>
                    <span class="field-error" id="err-password"></span>
                </div>
                <div class="form-row">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required
                           autocomplete="new-password"
                           placeholder="Repeat your password">
                    <span class="field-error" id="err-confirm"></span>
                </div>
            </div>

            <div class="form-row">
                <label for="bio">Short Biography
                    <span style="font-weight:400;color:var(--muted);">(optional)</span>
                </label>
                <textarea id="bio" name="bio" rows="3"
                          placeholder="Tell us about yourself and your academic interests…"><?php echo htmlspecialchars($prev['bio']); ?></textarea>
            </div>

            <button type="submit" class="btn-full">Create Account →</button>
        </form>

        <div class="divider"></div>
        <p style="text-align:center;font-size:14px;color:var(--muted);">
            Already have an account?
            <a href="login.php" style="color:var(--navy-light);font-weight:600;text-decoration:none;">Sign in here</a>
        </p>
    </div>
</div>

<style>
.field-error { display:block;font-size:12px;color:var(--danger);margin-top:5px;min-height:16px;font-weight:500; }
input.input-error, select.input-error { border-color:var(--danger)!important; }
input.input-ok { border-color:var(--success)!important; }

.email-hint-box {
    background: #f0f6ff;
    border: 1px solid #c2d3ed;
    border-radius: 7px;
    padding: 10px 14px;
    font-size: 12.5px;
    color: var(--navy);
    margin: 6px 0 4px;
    line-height: 1.7;
}
.email-hint-box code {
    background: #dce8f8;
    padding: 1px 6px;
    border-radius: 4px;
    font-size: 12px;
    font-family: monospace;
}
</style>

<script>
(function(){
    const AAU = /^[a-zA-Z]+\.ugr-\d+-\d{2}@aau\.edu\.et$/;

    const fnEl  = document.getElementById('full_name');
    const fnErr = document.getElementById('err-fullname');
    fnEl.addEventListener('blur', function(){
        const v = this.value.trim();
        if (!v) { fnErr.textContent = ''; return; }
        if (v.length < 2) { fnErr.textContent = 'Name is too short.'; this.classList.add('input-error'); }
        else if (!/^[a-zA-Z\s'\-]{2,60}$/.test(v)) { fnErr.textContent = 'Only letters, spaces, hyphens, apostrophes allowed.'; this.classList.add('input-error'); }
        else { fnErr.textContent = ''; this.classList.remove('input-error'); this.classList.add('input-ok'); }
    });

    const pwEl   = document.getElementById('password');
    const sFill  = document.getElementById('strengthFill');
    const sLabel = document.getElementById('strengthLabel');
    const sWrap  = document.getElementById('strengthWrap');
    pwEl.addEventListener('input', function(){
        const v = this.value;
        sWrap.style.display = v ? 'block' : 'none';
        let s = 0;
        if (v.length>=8) s++;
        if (/[A-Z]/.test(v)) s++;
        if (/[a-z]/.test(v)) s++;
        if (/[0-9]/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v)) s++;
        const lvl = [
            {w:'0%',  bg:'#e5e7eb',t:''},
            {w:'25%', bg:'#dc2626',t:'Weak'},
            {w:'50%', bg:'#d97706',t:'Fair'},
            {w:'75%', bg:'#2563eb',t:'Good'},
            {w:'100%',bg:'#16a34a',t:'Strong'},
        ][Math.min(s,4)];
        sFill.style.width=lvl.w; sFill.style.background=lvl.bg;
        sLabel.textContent = lvl.t ? 'Strength: '+lvl.t : '';
        sLabel.style.color = lvl.bg;
    });

    const emEl  = document.getElementById('email');
    const emErr = document.getElementById('err-email');
    emEl.addEventListener('input', function(){
        const v = this.value.trim();
        if (!v) { emErr.textContent=''; this.classList.remove('input-error','input-ok'); return; }
        if (!v.endsWith('@aau.edu.et')) {
            emErr.textContent = 'Email must end with @aau.edu.et';
            this.classList.add('input-error'); this.classList.remove('input-ok');
        } else if (!AAU.test(v)) {
            const local = v.split('@')[0];
            if (!/^[a-zA-Z]+/.test(local))        emErr.textContent = 'Must start with your name (letters only).';
            else if (!local.includes('.'))         emErr.textContent = 'Add a dot after your name — e.g. naomi.ugr-...';
            else if (!/.ugr-/.test(local))         emErr.textContent = 'After your name add .ugr- then your student ID.';
            else if (!/.ugr-\d+/.test(local))      emErr.textContent = 'Student ID after ugr- must be numbers only.';
            else if (!/.ugr-\d+-\d{2}$/.test(local)) emErr.textContent = 'Add your 2-digit enrolment year at the end — e.g. ugr-1599-16';
            else emErr.textContent = 'Format: name.ugr-ID-YY@aau.edu.et';
            this.classList.add('input-error'); this.classList.remove('input-ok');
        } else {
            emErr.textContent = '';
            this.classList.remove('input-error'); this.classList.add('input-ok');
        }
    });

    const cfEl  = document.getElementById('confirm_password');
    const cfErr = document.getElementById('err-confirm');
    cfEl.addEventListener('input', function(){
        if (this.value && this.value !== pwEl.value) {
            cfErr.textContent = 'Passwords do not match.';
            this.classList.add('input-error');
        } else {
            cfErr.textContent = '';
            this.classList.remove('input-error');
        }
    });

    document.querySelector('.registration-form').addEventListener('submit', function(e){
        let ok = true;
        function setErr(id, msg){ const el=document.getElementById(id); if(el) el.textContent=msg; if(msg) ok=false; }

        const fn = fnEl.value.trim();
        if (!fn) setErr('err-fullname','Full name is required.');
        else if (fn.length < 2) setErr('err-fullname','Name is too short.');
        else if (!/^[a-zA-Z\s'\-]{2,60}$/.test(fn)) setErr('err-fullname','Only letters, spaces, hyphens, apostrophes allowed.');
        else setErr('err-fullname','');

        setErr('err-username', document.getElementById('username').value.trim()==='' ? 'Username is required.' : '');
        setErr('err-dept',     document.getElementById('department').value==='' ? 'Please select a department.' : '');

        const em = emEl.value.trim();
        if (!em) setErr('err-email','Email is required.');
        else if (!AAU.test(em)) setErr('err-email','Email does not match AAU format — see the hint box above.');
        else setErr('err-email','');

        const pw = pwEl.value;
        if (pw.length < 8) setErr('err-password','At least 8 characters required.');
        else if (!/[A-Z]/.test(pw)||!/[a-z]/.test(pw)||!/[0-9]/.test(pw)) setErr('err-password','Needs uppercase, lowercase, and a digit.');
        else setErr('err-password','');

        setErr('err-confirm', cfEl.value !== pw ? 'Passwords do not match.' : '');

        if (!ok) {
            e.preventDefault();
            const f = document.querySelector('.field-error:not(:empty)');
            if (f) f.scrollIntoView({behavior:'smooth',block:'center'});
        }
    });
})();
</script>

<?php include('includes/footer.php'); ?>
