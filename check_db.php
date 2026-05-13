<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
echo "开始检查...\n";

try {
    echo "连接数据库...\n";
    $pdo = new PDO(
        "mysql:host=sql200.infinityfree.com;if0_41878069_usrl_chen;charset=utf8mb4",
        "if0_41878069",
        "chen54407565",
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 10
        ]
    );
    echo "连接成功!\n";
    
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "表: " . implode(', ', $tables) . "\n";
    
} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "其他错误: " . $e->getMessage() . "\n";
}

echo "检查完成";
