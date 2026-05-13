<?php
require_once 'config.php';
if (isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username && $password) {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $db->prepare("UPDATE users SET status = 1, last_login = NOW() WHERE id = ?")->execute([$user['id']]);
            header('Location: index.php');
            exit;
        } else {
            $error = '用户名或密码错误';
        }
    } else {
        $error = '请填写完整信息';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>星河万里 - 登录</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #12b7f5 0%, #0d8bd9 50%, #0a6abf 100%); font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        .login-box { background: #fff; border-radius: 16px; padding: 48px 40px; width: 380px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        .logo { text-align: center; margin-bottom: 32px; }
        .logo-icon { width: 72px; height: 72px; background: linear-gradient(135deg, #12b7f5, #0d8bd9); border-radius: 18px; display: inline-flex; align-items: center; justify-content: center; font-size: 36px; color: #fff; margin-bottom: 12px; }
        .logo h1 { font-size: 22px; color: #333; font-weight: 600; }
        .form-group { margin-bottom: 20px; }
        .form-group input { width: 100%; padding: 14px 16px; border: 2px solid #e8e8e8; border-radius: 10px; font-size: 15px; outline: none; transition: border-color 0.3s; }
        .form-group input:focus { border-color: #12b7f5; }
        .btn { width: 100%; padding: 14px; background: linear-gradient(135deg, #12b7f5, #0d8bd9); color: #fff; border: none; border-radius: 10px; font-size: 16px; font-weight: 600; cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(18,183,245,0.4); }
        .btn:active { transform: translateY(0); }
        .error { background: #fff2f0; border: 1px solid #ffccc7; color: #ff4d4f; padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; text-align: center; }
        .links { text-align: center; margin-top: 20px; }
        .links a { color: #12b7f5; text-decoration: none; font-size: 14px; }
        .links a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="login-box">
        <div class="logo">
            <div class="logo-icon">💬</div>
            <h1>星河万里</h1>
        </div>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST">
            <div class="form-group"><input type="text" name="username" placeholder="用户名" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required></div>
            <div class="form-group"><input type="password" name="password" placeholder="密码" required></div>
            <button type="submit" class="btn">登 录</button>
        </form>
        <div class="links"><a href="register.php">没有账号？立即注册</a></div>
    </div>
</body>
</html>
