<?php
include('includes/dbconnect.php');
session_start();

foreach (['reset_token VARCHAR(64) NULL', 'token_expires DATETIME NULL', 'token_used TINYINT(1) NOT NULL DEFAULT 0'] as $col) {
    $cn = explode(' ', $col)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM reset_requests LIKE '$cn'");
    if (mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE reset_requests ADD COLUMN $col");
}

$error   = '';
$success = false;
$valid   = false;
$req_row = null;

$token = trim($_GET['token'] ?? '');

if ($token !== '') {
    $q = mysqli_prepare($conn,
        "SELECT rr.*, u.username, u.email
         FROM reset_requests rr
         JOIN users u ON rr.user_id = u.id
         WHERE rr.reset_token = ?
           AND rr.token_used   = 0
           AND rr.status       = 'resolved'
           AND rr.token_expires > NOW()
         LIMIT 1");
    mysqli_stmt_bind_param($q, "s", $token);
    mysqli_stmt_execute($q);
    $req_row = mysqli_fetch_assoc(mysqli_stmt_get_result($q));
    mysqli_stmt_close($q);
    $valid = (bool)$req_row;
}

if ($valid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_pw  = $_POST['new_password']     ?? '';
    $conf_pw = $_POST['confirm_password'] ?? '';

    if (strlen($new_pw) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/', $new_pw) || !preg_match('/[a-z]/', $new_pw) || !preg_match('/[0-9]/', $new_pw)) {
        $error = "Password needs at least one uppercase letter, one lowercase letter, and one digit.";
    } elseif ($new_pw !== $conf_pw) {
        $error = "Passwords do not match.";
    } else {
        $hash = password_hash($new_pw, PASSWORD_BCRYPT);
        $uid  = $req_row['user_id'];

        $upd = mysqli_prepare($conn, "UPDATE users SET password=? WHERE id=?");
        mysqli_stmt_bind_param($upd, "si", $hash, $uid);
        mysqli_stmt_execute($upd); mysqli_stmt_close($upd);

        $tok = mysqli_prepare($conn, "UPDATE reset_requests SET token_used=1 WHERE id=?");
        mysqli_stmt_bind_param($tok, "i", $req_row['id']);
        mysqli_stmt_execute($tok); mysqli_stmt_close($tok);

        mysqli_query($conn, "UPDATE reset_requests SET require_change=0 WHERE user_id=".intval($uid));

        $success = true;
    }
}

include('includes/header.php');
?>

<div class="form-box fade-up" style="max-width:480px;">
    <div class="form-box-header">
        <h2>Set New Password</h2>
        <p>Choose a strong permanent password for your account</p>
    </div>
    <div class="form-box-body">

    <?php if (!$token || (!$valid && !$success)): ?>

        <div class="alert alert-danger">
            <span class="alert-icon">⚠</span>
            <span>
                This password-reset link is <strong>invalid or has expired</strong>.
                Links are valid for 48 hours and can only be used once.<br><br>
                Please <a href="request-reset.php" style="color:var(--danger);font-weight:700;">submit a new reset request</a>
                or contact your department administrator.
            </span>
        </div>

    <?php elseif ($success): ?>

        <div class="alert alert-success">
            <span class="alert-icon">✓</span>
            <span>
                Your password has been updated successfully.
                <a href="login.php" style="color:var(--success);font-weight:700;">Sign in now →</a>
            </span>
        </div>

    <?php else: ?>

        <div style="background:var(--sky);border:1px solid #c2d3ed;border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:14px;color:var(--navy);">
            Setting password for: <strong><?php echo htmlspecialchars($req_row['username']); ?></strong>
        </div>

        <?php if ($error): ?>
        <div class="alert alert-danger">
            <span class="alert-icon">⚠</span>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
        <?php endif; ?>

        <form method="POST" action="change-password.php?token=<?php echo urlencode($token); ?>" novalidate>
            <div class="form-row">
                <label for="new_password">New Password *</label>
                <input type="password" id="new_password" name="new_password"
                       required autocomplete="new-password"
                       placeholder="Min 8 chars — uppercase, lowercase, digit">
                <div id="strengthWrap" style="display:none;margin-top:6px;">
                    <div style="height:4px;border-radius:2px;background:#e5e7eb;overflow:hidden;">
                        <div id="strengthFill" style="height:100%;border-radius:2px;width:0;transition:width .3s,background .3s;"></div>
                    </div>
                    <p id="strengthLabel" style="font-size:12px;margin:3px 0 0;"></p>
                </div>
            </div>

            <div class="form-row">
                <label for="confirm_password">Confirm Password *</label>
                <input type="password" id="confirm_password" name="confirm_password"
                       required autocomplete="new-password"
                       placeholder="Repeat your new password">
                <span id="conf_err" style="display:block;font-size:12px;color:var(--danger);margin-top:4px;"></span>
            </div>

            <input type="submit" class="btn-full" value="Set New Password →">
        </form>

    <?php endif; ?>

    </div>
</div>

<script>
(function(){
    const pw=document.getElementById('new_password'),
          cf=document.getElementById('confirm_password'),
          fill=document.getElementById('strengthFill'),
          lbl=document.getElementById('strengthLabel'),
          wrap=document.getElementById('strengthWrap');
    if(!pw) return;

    pw.addEventListener('input',function(){
        wrap.style.display=this.value?'block':'none';
        let s=0;
        if(this.value.length>=8)s++;
        if(/[A-Z]/.test(this.value))s++;
        if(/[a-z]/.test(this.value))s++;
        if(/[0-9]/.test(this.value))s++;
        if(/[^A-Za-z0-9]/.test(this.value))s++;

        const lvl=[{w:'0%',bg:'#e5e7eb',t:''},{w:'25%',bg:'#dc2626',t:'Weak'},
                   {w:'50%',bg:'#d97706',t:'Fair'},{w:'75%',bg:'#2563eb',t:'Good'},
                   {w:'100%',bg:'#16a34a',t:'Strong'}][Math.min(s,4)];

        fill.style.width=lvl.w;
        fill.style.background=lvl.bg;
        lbl.textContent=lvl.t?'Strength: '+lvl.t:'';
        lbl.style.color=lvl.bg;
    });

    if(cf) cf.addEventListener('input',function(){
        document.getElementById('conf_err').textContent=
            this.value&&this.value!==pw.value?'Passwords do not match.':'';
    });
})();
</script>

<?php include('includes/footer.php'); ?>