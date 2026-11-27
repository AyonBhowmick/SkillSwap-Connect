<?php
require_once "auth.php";

$successMsg = "";
$errorMsg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email       = post_str('email');
    $phone       = post_str('phone');
    $newPass     = post_str('new_password', false);
    $confirmPass = post_str('confirm_password', false);

    if ($email === '' || $phone === '' || $newPass === '' || $confirmPass === '') {
        $errorMsg = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = "Invalid email format.";
    } elseif (strlen($newPass) < 8) {
        $errorMsg = "Password must be at least 8 characters.";
    } elseif ($newPass !== $confirmPass) {
        $errorMsg = "Passwords do not match.";
    } else {
        // Identity check: email AND the phone number saved at signup must match.
        // (Without e-mail sending this is the safest check available on a local setup.)
        $user = find_one('users', ['email' => $email, 'is_active' => 1]);

        if ($user && !empty($user['phone']) && hash_equals((string)$user['phone'], $phone)) {
            col('users')->updateOne(['_id' => $user['_id']], ['$set' => ['password' => password_hash($newPass, PASSWORD_DEFAULT)]]);
            $successMsg = "Password updated successfully. You can now login.";
        } else {
            // Same message for every failure so emails cannot be probed.
            $errorMsg = "Email and phone number do not match an active account. If you did not save a phone number, contact the admin.";
        }
    }
}
?>
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Forgot Password - SkillSwap</title>
<style>
    body{background:#f5f5f5;font-family:Arial;}
    .box{
        width:360px;
        margin:80px auto;
        background:white;
        padding:20px;
        border-radius:8px;
        border:1px solid #ddd;
        box-shadow:0 2px 5px rgba(0,0,0,0.1);
    }
    h2{text-align:center;color:#4a6cf7;margin-bottom:15px;}
    input{
        width:100%;
        padding:10px;
        margin:8px 0;
        border:1px solid #ccc;
        border-radius:4px;
        box-sizing:border-box;
    }
    input:focus{outline:none;border-color:#4a6cf7;}
    button{
        width:100%;
        background:#4a6cf7;
        color:white;
        border:none;
        padding:10px;
        border-radius:4px;
        font-weight:bold;
        cursor:pointer;
    }
    button:hover{background:#3a5ce5;}
    .msg{
        padding:10px;
        border-radius:6px;
        margin-bottom:10px;
        font-size:14px;
    }
    .success{background:#e6f4ea;color:#1b5e20;}
    .error{background:#f8d7da;color:#721c24;}
    .back{
        text-align:center;
        margin-top:10px;
    }
</style>
</head>
<body>

<div class="box">
    <h2>Forgot Password</h2>

    <?php if($successMsg): ?>
        <div class="msg success"><?php echo e($successMsg); ?></div>
    <?php endif; ?>

    <?php if($errorMsg): ?>
        <div class="msg error"><?php echo e($errorMsg); ?></div>
    <?php endif; ?>

    <form method="POST">
        <?php echo csrf_field(); ?>
        <input type="email" name="email" placeholder="Registered Email" required>
        <input type="tel" name="phone" placeholder="Registered Phone Number" required>
        <input type="password" name="new_password" placeholder="New Password (min 8 characters)" minlength="8" required>
        <input type="password" name="confirm_password" placeholder="Confirm Password" minlength="8" required>
        <button type="submit">Reset Password</button>
    </form>

    <div class="back">
        <a href="login.php">← Back to Login</a>
    </div>
</div>

</body>
</html>
