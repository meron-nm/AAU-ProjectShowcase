<?php
include('includes/dbconnect.php');

$remembered_user = isset($_COOKIE['remember_user']) ? htmlspecialchars($_COOKIE['remember_user']) : '';
$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    $stmt = mysqli_prepare($conn, "SELECT id, username, role, password FROM users WHERE username = ?");
    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);
    $res  = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    $authenticated = false;
    if ($user) {
        if (password_verify($password, $user['password'])) {
            $authenticated = true;
        } elseif ($user['password'] === sha1($password)) {
            $new_hash = password_hash($password, PASSWORD_BCRYPT);
            $upd = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, "si", $new_hash, $user['id']);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            $authenticated = true;
        }
    }

    if ($authenticated) {
        session_start();
        $_SESSION['user_id']  = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role']     = $user['role'];

        if (isset($_POST['remember_me'])) {
            setcookie("remember_user", $username, time() + (30 * 24 * 3600), "/", "", false, true);
        } else {
            setcookie("remember_user", "", time() - 3600, "/");
        }

        
$cols_to_add = [
    'reset_token VARCHAR(64) NULL',
    'token_expires DATETIME NULL',
    'token_used TINYINT(1) NOT NULL DEFAULT 0',
];
foreach ($cols_to_add as $col) {
    $cn = explode(' ', $col)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM reset_requests LIKE '$cn'");
    if ($cc && mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE reset_requests ADD COLUMN $col");
}

$rchk_row = null;
$rchk = mysqli_prepare($conn,
    "SELECT rr.reset_token
     FROM reset_requests rr
     WHERE rr.user_id = ? AND rr.require_change = 1 AND rr.token_used = 0
       AND rr.status = 'resolved' AND rr.token_expires > NOW()
     ORDER BY rr.created_at DESC LIMIT 1");
if ($rchk) {
    mysqli_stmt_bind_param($rchk, "i", $user['id']);
    mysqli_stmt_execute($rchk);
    $rchk_row = mysqli_fetch_assoc(mysqli_stmt_get_result($rchk));
    mysqli_stmt_close($rchk);
}

        if ($rchk_row && !empty($rchk_row['reset_token'])) {
            header("Location: change-password.php?token=" . urlencode($rchk_row['reset_token']));
        } elseif ($user['role'] === 'admin') {
            header("Location: admin-dashboard.php");
        } else {
            header("Location: index.php");
        }
        exit();
    } else {
        $error = "Invalid username or password.";
    }
}

include('includes/header.php');
?>

<div class="form-box fade-up">
    <div class="form-box-header">
        <h2>Welcome Back</h2>
        <p>Sign in to your AAU Showcase account</p>
    </div>
    <div class="form-box-body">
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <span class="alert-icon">⚠</span>
                <span><?php echo $error; ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="form-row">
                <label for="username">Username</label>
                <input type="text" id="username" name="username"
                       value="<?php echo $remembered_user; ?>"
                       placeholder="Enter your username" required autocomplete="username">
            </div>
            <div class="form-row">
                <label for="password">Password</label>
                <input type="password" id="password" name="password"
                       placeholder="Enter your password" required autocomplete="current-password">
                <div style="text-align:right;margin-top:6px;">
                    <a href="request-reset.php" style="font-size:12px;color:var(--navy-light);font-weight:600;text-decoration:none;">Forgot password?</a>
                </div>
            </div>

            <div class="checkbox-row">
                <input type="checkbox" id="remember_me" name="remember_me"
                       <?php echo !empty($remembered_user) ? 'checked' : ''; ?>>
                <label for="remember_me">Remember my username</label>
            </div>

            <input type="submit" class="btn-full" value="Sign In →">
        </form>

        <div class="divider"></div>
        <p style="text-align:center; font-size:14px; color:var(--muted);">
            Don't have an account?
            <a href="register.php" style="color:var(--navy-light); font-weight:600; text-decoration:none;">Register here</a>
        </p>
    </div>
</div>

<?php include('includes/footer.php'); ?>