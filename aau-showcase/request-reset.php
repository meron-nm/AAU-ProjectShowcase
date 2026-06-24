<?php
include('includes/dbconnect.php');
include('includes/mailer.php');
session_start();

if (isset($_SESSION['user_id'])) {
    header("Location: profile.php"); exit();
}

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS reset_requests (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    message       TEXT NULL,
    temp_password VARCHAR(255) NULL,
    status        ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
    require_change TINYINT(1) NOT NULL DEFAULT 0,
    reset_token   VARCHAR(64) NULL,
    token_expires DATETIME NULL,
    token_used    TINYINT(1) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at   TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)");
foreach (['reset_token VARCHAR(64) NULL', 'token_expires DATETIME NULL', 'token_used TINYINT(1) NOT NULL DEFAULT 0'] as $col) {
    $cn = explode(' ', $col)[0];
    $cc = mysqli_query($conn, "SHOW COLUMNS FROM reset_requests LIKE '$cn'");
    if (mysqli_num_rows($cc) == 0)
        mysqli_query($conn, "ALTER TABLE reset_requests ADD COLUMN $col");
}

function generate_temp_password($length = 10) {
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // no I/O — avoids visual confusion in email
    $lower = 'abcdefghijkmnpqrstuvwxyz';
    $digit = '23456789';
    $all   = $upper . $lower . $digit;

    $pw = $upper[random_int(0, strlen($upper) - 1)]
        . $lower[random_int(0, strlen($lower) - 1)]
        . $digit[random_int(0, strlen($digit) - 1)];
    for ($i = strlen($pw); $i < $length; $i++) {
        $pw .= $all[random_int(0, strlen($all) - 1)];
    }
    return str_shuffle($pw);
}

$error = '';
$sent  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uname = trim($_POST['username'] ?? '');

    if ($uname === '') {
        $error = "Please enter your username.";
    } else {
        $fu = mysqli_prepare($conn, "SELECT id, username, email FROM users WHERE username=? AND role='student'");
        mysqli_stmt_bind_param($fu, "s", $uname);
        mysqli_stmt_execute($fu);
        $found = mysqli_fetch_assoc(mysqli_stmt_get_result($fu));
        mysqli_stmt_close($fu);

        if ($found) {
            $temp_pw = generate_temp_password();
            $hash    = password_hash($temp_pw, PASSWORD_BCRYPT);
            $token   = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+48 hours'));

            $upd = mysqli_prepare($conn, "UPDATE users SET password=? WHERE id=?");
            mysqli_stmt_bind_param($upd, "si", $hash, $found['id']);
            mysqli_stmt_execute($upd); mysqli_stmt_close($upd);

            $ins = mysqli_prepare($conn,
                "INSERT INTO reset_requests
                    (user_id, status, require_change, temp_password, reset_token, token_expires, resolved_at)
                 VALUES (?, 'resolved', 1, ?, ?, ?, NOW())");
            mysqli_stmt_bind_param($ins, "isss", $found['id'], $temp_pw, $token, $expires);
            mysqli_stmt_execute($ins); mysqli_stmt_close($ins);

            $scheme   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
            $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
            $link = $scheme . '://' . $host . $base_path . '/change-password.php?token=' . urlencode($token);

            $subject = "AAU Showcase – Password Reset Requested";
            $body    = "Hello {$found['username']},\r\n\r\n"
                     . "We received a request to reset the password for your AAU Showcase account.\r\n\r\n"
                     . "Temporary password: {$temp_pw}\r\n\r\n"
                     . "You can sign in with this temporary password right away, or set a new permanent\r\n"
                     . "password using the secure link below. This link expires in 48 hours:\r\n\r\n"
                     . "{$link}\r\n\r\n"
                     . "If you did not request this, please contact your department administrator immediately.\r\n\r\n"
                     . "— AAU Digital Project Showcase";
            $mail_sent = send_email($found['email'], $found['username'], $subject, $body);
            if (!$mail_sent) {
                error_log("Password reset email failed to send to user_id={$found['id']} ({$found['email']})");
            }
        }

        
        $sent = true;
    }
}

include('includes/header.php');
?>

<div class="form-box fade-up" style="max-width:480px;">
    <div class="form-box-header">
        <h2>Forgot Password?</h2>
        <p>Enter your username and we'll email you a temporary password and a reset link</p>
    </div>
    <div class="form-box-body">

        <?php if ($sent): ?>
        <div class="alert alert-success">
            <span class="alert-icon">✓</span>
            <span>
                If an account with that username exists, we've emailed a temporary password and a
                secure password-reset link to the address on file. Check your inbox (and spam folder) —
                the link expires in 48 hours.
            </span>
        </div>
        <p style="text-align:center;margin-top:16px;">
            <a href="login.php" style="color:var(--navy-light);font-weight:600;text-decoration:none;">← Back to Login</a>
        </p>

        <?php else: ?>
        <?php if ($error): ?>
        <div class="alert alert-danger"><span class="alert-icon">⚠</span><span><?php echo htmlspecialchars($error); ?></span></div>
        <?php endif; ?>

        <form method="POST" action="request-reset.php">
            <div class="form-row">
                <label for="username">Your Username *</label>
                <input type="text" id="username" name="username" required autofocus
                       placeholder="Enter your account username"
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            </div>
            <input type="submit" class="btn-full" value="Send Reset Email →">
        </form>
        <div class="divider"></div>
        <p style="text-align:center;font-size:14px;color:var(--muted);">
            Remember your password? <a href="login.php" style="color:var(--navy-light);font-weight:600;text-decoration:none;">Sign in</a>
        </p>
        <?php endif; ?>

    </div>
</div>

<?php include('includes/footer.php'); ?>