<?php
require_once 'config.php';
if (isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
$error = '';
$success = '';
$avatars = ['😀','😎','🧑','👩','🦊','🐱','🐶','🐼','🐨','🦁','🐯','🐸','🐙','🦋','🌸','⭐','🔥','💎','🎮','🎵'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    $nickname = trim($_POST['nickname'] ?? '');
    $avatar   = $_POST['avatar'] ?? '😀';
    if (!$username || !$password || !$nickname) {
        $error = '请填写完整信息';
    } elseif (strlen($username) < 3 || strlen($username) > 20) {
        $error = '用户名长度3-20个字符';
    } elseif (strlen($password) < 6) {
        $error = '密码至少6个字符';
    } elseif ($password !== $confirm) {
        $error = '两次密码不一致';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $error = '用户名只能包含字母、数字和下划线';
    } else {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $error = '用户名已被注册';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (username, password, nickname, avatar) VALUES (?, ?, ?, ?)");
            $stmt->execute([$username, $hash, $nickname, $avatar]);
            $success = '注册成功！即将跳转登录...';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>星河万里 - 注册</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #12b7f5 0%, #0d8bd9 50%, #0a6abf 100%); font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        .reg-box { background: #fff; border-radius: 16px; padding: 40px; width: 420px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        .logo { text-align: center; margin-bottom: 28px; }
        .logo-icon { width: 72px; height: 72px; background: linear-gradient(135deg, #12b7f5, #0d8bd9); border-radius: 18px; display: inline-flex; align-items: center; justify-content: center; font-size: 36px; color: #fff; margin-bottom: 12px; }
        .logo h1 { font-size: 22px; color: #333; font-weight: 600; }
        .form-group { margin-bottom: 16px; }
        .form-group input { width: 100%; padding: 13px 16px; border: 2px solid #e8e8e8; border-radius: 10px; font-size: 15px; outline: none; transition: border-color 0.3s; }
        .form-group input:focus { border-color: #12b7f5; }
        .avatar-picker { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
        .avatar-picker label { cursor: pointer; }
        .avatar-picker input { display: none; }
        .avatar-picker span { display: inline-flex; width: 40px; height: 40px; align-items: center; justify-content: center; font-size: 22px; border: 2px solid #e8e8e8; border-radius: 10px; transition: all 0.2s; }
        .avatar-picker input:checked + span { border-color: #12b7f5; background: #e6f7ff; transform: scale(1.15); }
        .btn { width: 100%; padding: 14px; background: linear-gradient(135deg, #12b7f5, #0d8bd9); color: #fff; border: none; border-radius: 10px; font-size: 16px; font-weight: 600; cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(18,183,245,0.4); }
        .error { background: #fff2f0; border: 1px solid #ffccc7; color: #ff4d4f; padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; text-align: center; }
        .success { background: #f6ffed; border: 1px solid #b7eb8f; color: #52c41a; padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; text-align: center; }
        .links { text-align: center; margin-top: 16px; }
        .links a { color: #12b7f5; text-decoration: none; font-size: 14px; }
        .links a:hover { text-decoration: underline; }
        label.text { font-size: 14px; color: #666; margin-bottom: 6px; display: block; }
    </style>
</head>
<body>
    <div class="reg-box">
        <div class="logo">
            <div class="logo-icon">💬</div>
            <h1>注册账号</h1>
        </div>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><script>setTimeout(()=>location.href='login.php',1500);</script><?php endif; ?>
        <form method="POST">
            <div class="form-group"><input type="text" name="username" placeholder="用户名 (3-20位字母数字下划线)" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required></div>
            <div class="form-group"><input type="text" name="nickname" placeholder="昵称" value="<?= htmlspecialchars($_POST['nickname'] ?? '') ?>" required></div>
            <div class="form-group"><input type="password" name="password" placeholder="密码 (至少6位)" required></div>
            <div class="form-group"><input type="password" name="confirm" placeholder="确认密码" required></div>
            <label class="text">选择头像</label>
            <div class="avatar-picker">
                <?php foreach ($avatars as $i => $a): ?>
                <label><input type="radio" name="avatar" value="<?= $a ?>" <?= $i === 0 ? 'checked' : '' ?>><span><?= $a ?></span></label>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="btn">注 册</button>
        </form>
        <div class="links"><a href="login.php">已有账号？去登录</a></div>
    </div>
</body>
</html>
