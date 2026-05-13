<?php
// 部署脚本 - 一次性使用，用完删除

$files = [
    'config.php' => '<?php
// 数据库配置 - 请修改为你自己的数据库信息
define(\'DB_HOST\', \'sql200.infinityfree.com\');
define(\'DB_NAME\', \'if0_41878069_usrl_chen\');
define(\'DB_USER\', \'if0_41878069\');
define(\'DB_PASS\', \'chen54407565\');
define(\'DB_CHARSET\', \'utf8mb4\');

// 会话配置
session_start();

// 数据库连接
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
            ]);
        } catch (PDOException $e) {
            die(\'数据库连接失败: \' . $e->getMessage());
        }
    }
    return $pdo;
}

// 获取当前登录用户
function getCurrentUser() {
    if (!isset($_SESSION[\'user_id\'])) return null;
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION[\'user_id\']]);
    return $stmt->fetch();
}

// 检查是否登录（返回布尔值）
function isLoggedIn() {
    return isset($_SESSION[\'user_id\']);
}

// 要求登录（跳转用）
function requireLogin() {
    if (!isset($_SESSION[\'user_id\'])) {
        header(\'Location: login.php\');
        exit;
    }
}

// JSON响应
function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header(\'Content-Type: application/json; charset=utf-8\');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}',
];

echo "<h2>部署更新</h2>";
echo "<pre>";

foreach ($files as $name => $content) {
    $result = file_put_contents(__DIR__ . '/' . $name, $content);
    if ($result) {
        echo "✅ $name 更新成功 ($result bytes)\n";
    } else {
        echo "❌ $name 更新失败\n";
    }
}

echo "\n完成！请删除此文件。</pre>";
echo '<p><a href="/">访问首页</a> | <a href="deploy.php?delete=1">删除部署脚本</a></p>';

// 自毁功能
if (isset($_GET['delete']) && $_GET['delete'] == '1') {
    unlink(__FILE__);
    echo "<p>✅ 部署脚本已删除</p>";
}
