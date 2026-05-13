<?php
require_once 'config.php';
echo "<h2>登录调试</h2>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    echo "<p>用户名: <b>$username</b></p>";
    echo "<p>密码: <b>$password</b></p>";
    echo "<p>密码长度: " . strlen($password) . "</p>";
    
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user) {
        echo "<p style='color:green'>✅ 用户找到了！ID={$user['id']}, 昵称={$user['nickname']}</p>";
        echo "<p>存储的哈希: <code>{$user['password']}</code></p>";
        echo "<p>哈希长度: " . strlen($user['password']) . "</p>";
        
        $match = password_verify($password, $user['password']);
        echo "<p>password_verify 结果: <b>" . ($match ? '✅ 匹配' : '❌ 不匹配') . "</b></p>";
        
        // 测试重新生成哈希
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        echo "<p>新生成的哈希: <code>$newHash</code></p>";
        echo "<p>新哈希验证: <b>" . (password_verify($password, $newHash) ? '✅ 匹配' : '❌ 不匹配') . "</b></p>";
    } else {
        echo "<p style='color:red'>❌ 用户不存在！</p>";
        
        // 列出所有用户
        $all = $db->query("SELECT id, username, nickname FROM users")->fetchAll();
        echo "<p>数据库中的用户:</p><ul>";
        foreach ($all as $u) {
            echo "<li>ID={$u['id']} | {$u['username']} | {$u['nickname']}</li>";
        }
        echo "</ul>";
    }
}
?>
<form method="POST">
    <input name="username" placeholder="用户名" required>
    <input name="password" placeholder="密码" required>
    <button type="submit">测试登录</button>
</form>
