<?php
define('DB_HOST', 'sql200.infinityfree.com');
define('DB_NAME', 'if0_41878069_usrl_chen');
define('DB_USER', 'if0_41878069');
define('DB_PASS', 'chen54407565');
header('Content-Type: text/plain; charset=utf-8');
try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4", DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $sqls = [
        "ALTER TABLE `groups` ADD COLUMN is_public TINYINT DEFAULT 1 AFTER notice",
        "ALTER TABLE `groups` ADD COLUMN description VARCHAR(200) DEFAULT '' AFTER is_public",
        "ALTER TABLE group_members ADD COLUMN last_read_msg_id INT DEFAULT 0 AFTER muted"
    ];
    foreach ($sqls as $sql) {
        try { $pdo->exec($sql); echo "OK: $sql\n"; }
        catch(PDOException $e) { echo (strpos($e->getMessage(),'Duplicate')!==false?"SKIP":"ERR").": $sql\n"; }
    }
    echo "\nDone. Delete this file.";
} catch(PDOException $e) { echo "DB Error: ".$e->getMessage(); }
