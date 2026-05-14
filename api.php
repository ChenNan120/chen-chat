<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => '未登录']);
    exit;
}

$action = $_GET['action'] ?? '';
$user = getCurrentUser();
$db = getDB();

switch ($action) {
    // ============ 私聊相关 ============
    case 'messages':
        $friendId = intval($_GET['friend_id'] ?? 0);
        $after = intval($_GET['after'] ?? 0);
        $limit = 100;
        
        // 标记已读
        $db->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0")
           ->execute([$friendId, $user['id']]);
        
        if ($after > 0) {
            $stmt = $db->prepare("SELECT * FROM messages WHERE id > ? AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) ORDER BY created_at ASC LIMIT ?")
            ;
            $stmt->execute([$after, $user['id'], $friendId, $friendId, $user['id'], $limit]);
        } else {
            $stmt = $db->prepare("SELECT * FROM messages WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) ORDER BY created_at DESC LIMIT ?");
            $stmt->execute([$user['id'], $friendId, $friendId, $user['id'], $limit]);
            $messages = array_reverse($stmt->fetchAll());
            // 添加 image_url 字段和表情回应
            foreach ($messages as &$m) {
                if ($m['msg_type'] == 1) $m['image_url'] = $m['content'];
                if ($m['msg_type'] == 2) {
                    $fileInfo = json_decode($m['content'], true);
                    $m['file_url'] = $fileInfo['url'] ?? '';
                    $m['file_name'] = $fileInfo['name'] ?? '';
                    $m['file_size'] = $fileInfo['size'] ?? 0;
                }
                // 获取表情回应
                $reactStmt = $db->prepare("SELECT emoji, user_id FROM message_reactions WHERE message_id = ? AND msg_type = 'private'");
                $reactStmt->execute([$m['id']]);
                $reactions = [];
                while ($r = $reactStmt->fetch()) {
                    $reactions[$r['emoji']][] = $r['user_id'];
                }
                $m['reactions'] = $reactions;
            }
            echo json_encode(['success' => true, 'messages' => $messages]);
            exit;
        }
        $messages = $stmt->fetchAll();
        // 添加 image_url 字段和表情回应
        foreach ($messages as &$m) {
            if ($m['msg_type'] == 1) $m['image_url'] = $m['content'];
            if ($m['msg_type'] == 2) {
                $fileInfo = json_decode($m['content'], true);
                $m['file_url'] = $fileInfo['url'] ?? '';
                $m['file_name'] = $fileInfo['name'] ?? '';
                $m['file_size'] = $fileInfo['size'] ?? 0;
            }
            // 获取表情回应
            $reactStmt = $db->prepare("SELECT emoji, user_id FROM message_reactions WHERE message_id = ? AND msg_type = 'private'");
            $reactStmt->execute([$m['id']]);
            $reactions = [];
            while ($r = $reactStmt->fetch()) {
                $reactions[$r['emoji']][] = $r['user_id'];
            }
            $m['reactions'] = $reactions;
        }
        echo json_encode(['success' => true, 'messages' => $messages]);
        break;

    case 'send':
        $data = json_decode(file_get_contents('php://input'), true);
        $receiverId = intval($data['receiver_id'] ?? 0);
        $content = trim($data['content'] ?? '');
        $replyId = intval($data['reply_id'] ?? 0) ?: null;
        $mentions = $data['mentions'] ?? [];
        
        if (!$receiverId || !$content) {
            echo json_encode(['success' => false, 'message' => '参数错误']);
            exit;
        }
        
        // 检查是否是好友
        $stmt = $db->prepare("SELECT id FROM friends WHERE user_id = ? AND friend_id = ?");
        $stmt->execute([$user['id'], $receiverId]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => '对方不是你的好友']);
            exit;
        }
        
        $mentionsJson = !empty($mentions) ? json_encode($mentions) : null;
        $stmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, content, msg_type, reply_id, mentions) VALUES (?, ?, ?, 0, ?, ?)");
        $stmt->execute([$user['id'], $receiverId, $content, $replyId, $mentionsJson]);
        echo json_encode(['success' => true, 'msg_id' => $db->lastInsertId()]);
        break;

    case 'send_image':
        if (!isset($_FILES['image'])) {
            echo json_encode(['success' => false, 'message' => '没有文件']);
            exit;
        }
        $receiverId = intval($_POST['receiver_id'] ?? 0);
        $file = $_FILES['image'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif','webp'];
        
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'message' => '不支持的格式']);
            exit;
        }
        
        $dir = 'uploads/images/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $filename = uniqid() . '.' . $ext;
        move_uploaded_file($file['tmp_name'], $dir . $filename);
        
        $stmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, content, msg_type) VALUES (?, ?, ?, 1)");
        $stmt->execute([$user['id'], $receiverId, $dir . $filename]);
        echo json_encode(['success' => true, 'url' => $dir . $filename]);
        break;
        
    case 'send_file':
        if (!isset($_FILES['file'])) {
            echo json_encode(['success' => false, 'message' => '没有文件']);
            exit;
        }
        $receiverId = intval($_POST['receiver_id'] ?? 0);
        $groupId = intval($_POST['group_id'] ?? 0);
        $file = $_FILES['file'];
        
        if ($file['size'] > 20 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => '文件大小不能超过20MB']);
            exit;
        }
        
        $dir = 'uploads/files/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = uniqid() . '.' . $ext;
        move_uploaded_file($file['tmp_name'], $dir . $filename);
        
        $fileUrl = $dir . $filename;
        $fileName = $file['name'];
        $fileSize = $file['size'];
        
        // 存储文件信息为JSON
        $content = json_encode(['url' => $fileUrl, 'name' => $fileName, 'size' => $fileSize]);
        
        if ($groupId) {
            $stmt = $db->prepare("INSERT INTO group_messages (group_id, sender_id, content, msg_type) VALUES (?, ?, ?, 2)");
            $stmt->execute([$groupId, $user['id'], $content]);
        } else {
            $stmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, content, msg_type) VALUES (?, ?, ?, 2)");
            $stmt->execute([$user['id'], $receiverId, $content]);
        }
        echo json_encode(['success' => true, 'url' => $fileUrl, 'name' => $fileName, 'size' => $fileSize]);
        break;

    case 'recall':
        $data = json_decode(file_get_contents('php://input'), true);
        $msgId = intval($data['msg_id'] ?? 0);
        $stmt = $db->prepare("UPDATE messages SET is_recalled = 1, content = '[消息已撤回]' WHERE id = ? AND sender_id = ? AND TIMESTAMPDIFF(MINUTE, created_at, NOW()) <= 2");
        $stmt->execute([$msgId, $user['id']]);
        echo json_encode(['success' => $stmt->rowCount() > 0]);
        break;
        
    case 'add_reaction':
        $data = json_decode(file_get_contents('php://input'), true);
        $msgId = intval($data['msg_id'] ?? 0);
        $emoji = $data['emoji'] ?? '';
        
        // 检查是否已经反应过
        $stmt = $db->prepare("SELECT id FROM message_reactions WHERE message_id = ? AND user_id = ? AND msg_type = 'private'");
        $stmt->execute([$msgId, $user['id']]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // 删除反应
            $stmt = $db->prepare("DELETE FROM message_reactions WHERE id = ?");
            $stmt->execute([$existing['id']]);
        } else {
            // 添加反应
            $stmt = $db->prepare("INSERT INTO message_reactions (message_id, user_id, emoji, msg_type) VALUES (?, ?, ?, 'private')");
            $stmt->execute([$msgId, $user['id'], $emoji]);
        }
        echo json_encode(['success' => true]);
        break;
        
    case 'add_group_reaction':
        $data = json_decode(file_get_contents('php://input'), true);
        $msgId = intval($data['msg_id'] ?? 0);
        $emoji = $data['emoji'] ?? '';
        
        // 检查是否已经反应过
        $stmt = $db->prepare("SELECT id FROM message_reactions WHERE message_id = ? AND user_id = ? AND msg_type = 'group'");
        $stmt->execute([$msgId, $user['id']]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // 删除反应
            $stmt = $db->prepare("DELETE FROM message_reactions WHERE id = ?");
            $stmt->execute([$existing['id']]);
        } else {
            // 添加反应
            $stmt = $db->prepare("INSERT INTO message_reactions (message_id, user_id, emoji, msg_type) VALUES (?, ?, ?, 'group')");
            $stmt->execute([$msgId, $user['id'], $emoji]);
        }
        echo json_encode(['success' => true]);
        break;

    case 'unread':
        $stmt = $db->prepare("
            SELECT u.id, u.nickname, u.avatar, u.status,
                (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) as unread
            FROM friends f JOIN users u ON f.friend_id = u.id WHERE f.user_id = ?
            ORDER BY u.status DESC, unread DESC, u.nickname
        ");
        $stmt->execute([$user['id'], $user['id']]);
        // 群未读
        $gstmt = $db->prepare("
            SELECT g.id, g.name, g.avatar,
                (SELECT COUNT(*) FROM group_messages msg WHERE msg.group_id = g.id AND msg.sender_id != ? AND msg.id > COALESCE((SELECT gm2.last_read_msg_id FROM group_members gm2 WHERE gm2.group_id = g.id AND gm2.user_id = ?), 0)) as unread
            FROM `groups` g JOIN group_members gm3 ON g.id = gm3.group_id WHERE gm3.user_id = ?
        ");
        $gstmt->execute([$user['id'], $user['id'], $user['id']]);
        echo json_encode(['success' => true, 'friends' => $stmt->fetchAll(), 'groups' => $gstmt->fetchAll()]);
        break;

    // ============ 好友相关 ============
    case 'search':
        $q = trim($_GET['q'] ?? '');
        if (!$q) { echo json_encode(['users' => []]); exit; }
        $stmt = $db->prepare("SELECT id, username, nickname, avatar FROM users WHERE (username LIKE ? OR nickname LIKE ?) AND id != ? LIMIT 20");
        $stmt->execute(["%$q%", "%$q%", $user['id']]);
        echo json_encode(['success' => true, 'users' => $stmt->fetchAll()]);
        break;

    case 'add_friend':
        $data = json_decode(file_get_contents('php://input'), true);
        $friendId = intval($data['friend_id'] ?? 0);
        $msg = trim($data['message'] ?? '请求加你为好友');
        
        if ($friendId == $user['id']) {
            echo json_encode(['success' => false, 'message' => '不能添加自己']); exit;
        }
        // 检查已是好友
        $stmt = $db->prepare("SELECT id FROM friends WHERE user_id = ? AND friend_id = ?");
        $stmt->execute([$user['id'], $friendId]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => '已经是好友']); exit;
        }
        // 检查重复请求
        $stmt = $db->prepare("SELECT id FROM friend_requests WHERE from_user = ? AND to_user = ? AND status = 0");
        $stmt->execute([$user['id'], $friendId]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => '已发送过请求']); exit;
        }
        
        $db->prepare("INSERT INTO friend_requests (from_user, to_user, message) VALUES (?, ?, ?)")
           ->execute([$user['id'], $friendId, $msg]);
        echo json_encode(['success' => true, 'message' => '请求已发送']);
        break;

    case 'handle_request':
        $data = json_decode(file_get_contents('php://input'), true);
        $reqId = intval($data['request_id'] ?? 0);
        $act = intval($data['action'] ?? 0);
        
        $stmt = $db->prepare("SELECT * FROM friend_requests WHERE id = ? AND to_user = ? AND status = 0");
        $stmt->execute([$reqId, $user['id']]);
        $req = $stmt->fetch();
        if (!$req) { echo json_encode(['success' => false]); exit; }
        
        $db->prepare("UPDATE friend_requests SET status = ? WHERE id = ?")->execute([$act, $reqId]);
        
        if ($act == 1) {
            // 双向添加好友
            $db->prepare("INSERT IGNORE INTO friends (user_id, friend_id) VALUES (?, ?)")->execute([$req['from_user'], $req['to_user']]);
            $db->prepare("INSERT IGNORE INTO friends (user_id, friend_id) VALUES (?, ?)")->execute([$req['to_user'], $req['from_user']]);
        }
        echo json_encode(['success' => true]);
        break;

    case 'delete_friend':
        $data = json_decode(file_get_contents('php://input'), true);
        $friendId = intval($data['friend_id'] ?? 0);
        $db->prepare("DELETE FROM friends WHERE (user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)")
           ->execute([$user['id'], $friendId, $friendId, $user['id']]);
        echo json_encode(['success' => true]);
        break;

    case 'set_remark':
        $data = json_decode(file_get_contents('php://input'), true);
        $friendId = intval($data['friend_id'] ?? 0);
        $remark = trim($data['remark'] ?? '');
        $db->prepare("UPDATE friends SET remark = ? WHERE user_id = ? AND friend_id = ?")
           ->execute([$remark, $user['id'], $friendId]);
        echo json_encode(['success' => true]);
        break;

    // ============ 群聊相关 ============
    case 'create_group':
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $members = $data['members'] ?? [];
        if (!$name || empty($members)) {
            echo json_encode(['success' => false, 'message' => '群名和成员不能为空']); exit;
        }
        $db->prepare("INSERT INTO `groups` (name, owner_id) VALUES (?, ?)")->execute([$name, $user['id']]);
        $groupId = $db->lastInsertId();
        // 群主加入（last_read_msg_id=0，创建时无消息）
        $db->prepare("INSERT INTO group_members (group_id, user_id, role, last_read_msg_id) VALUES (?, ?, 2, 0)")->execute([$groupId, $user['id']]);
        // 其他成员
        foreach ($members as $mid) {
            $mid = intval($mid);
            if ($mid > 0 && $mid != $user['id']) {
                $db->prepare("INSERT IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)")->execute([$groupId, $mid]);
            }
        }
        echo json_encode(['success' => true, 'group_id' => $groupId]);
        break;

    case 'group_messages':
        $groupId = intval($_GET['group_id'] ?? 0);
        $after = intval($_GET['after'] ?? 0);
        
        // 获取当前最大消息ID用于标记已读
        $maxStmt = $db->prepare("SELECT MAX(id) as max_id FROM group_messages WHERE group_id = ?");
        $maxStmt->execute([$groupId]);
        $maxRow = $maxStmt->fetch();
        $maxMsgId = $maxRow['max_id'] ?: 0;
        
        // 更新最后已读消息ID
        if ($maxMsgId > 0) {
            $db->prepare("UPDATE group_members SET last_read_msg_id = ? WHERE group_id = ? AND user_id = ? AND last_read_msg_id < ?")
               ->execute([$maxMsgId, $groupId, $user['id'], $maxMsgId]);
            // 同时写入group_read表（兼容）
            $stmt = $db->prepare("SELECT id FROM group_messages WHERE group_id = ? AND sender_id != ? AND id > COALESCE((SELECT last_read_msg_id FROM group_members WHERE group_id = ? AND user_id = ?), 0)");
            $stmt->execute([$groupId, $user['id'], $groupId, $user['id']]);
            $unreadIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($unreadIds as $mid) {
                $db->prepare("INSERT IGNORE INTO group_read (message_id, user_id) VALUES (?, ?)")->execute([$mid, $user['id']]);
            }
        }
        
        // 获取群成员数（用于计算已读比例）
        $memberCountStmt = $db->prepare("SELECT COUNT(*) FROM group_members WHERE group_id = ?");
        $memberCountStmt->execute([$groupId]);
        $totalMembers = $memberCountStmt->fetchColumn();
        
        if ($after > 0) {
            $stmt = $db->prepare("SELECT gm.*, u.nickname, u.avatar FROM group_messages gm JOIN users u ON gm.sender_id = u.id WHERE gm.group_id = ? AND gm.id > ? ORDER BY gm.created_at ASC LIMIT 100");
            $stmt->execute([$groupId, $after]);
        } else {
            $stmt = $db->prepare("SELECT gm.*, u.nickname, u.avatar FROM group_messages gm JOIN users u ON gm.sender_id = u.id WHERE gm.group_id = ? ORDER BY gm.created_at DESC LIMIT 100");
            $stmt->execute([$groupId]);
        }
        $messages = $stmt->fetchAll();
        $messages = $after > 0 ? $messages : array_reverse($messages);
        
        // 获取所有成员的最后已读消息ID（用于计算已读人数）
        $readStmt = $db->prepare("SELECT user_id, last_read_msg_id FROM group_members WHERE group_id = ? AND user_id != ?");
        $readStmt->execute([$groupId, $user['id']]);
        $readPositions = $readStmt->fetchAll();
        
        // 添加 image_url、file、read_count 字段
        foreach ($messages as &$m) {
            if ($m['msg_type'] == 1) $m['image_url'] = $m['content'];
            if ($m['msg_type'] == 2) {
                $fileInfo = json_decode($m['content'], true);
                $m['file_url'] = $fileInfo['url'] ?? '';
                $m['file_name'] = $fileInfo['name'] ?? '';
                $m['file_size'] = $fileInfo['size'] ?? 0;
            }
            // 计算已读人数
            $readCount = 0;
            foreach ($readPositions as $rp) {
                if ($rp['last_read_msg_id'] >= $m['id']) $readCount++;
            }
            $m['read_count'] = $readCount;
            $m['total_members'] = $totalMembers;
        }
        echo json_encode(['success' => true, 'messages' => $messages]);
        break;

    case 'send_group_msg':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $content = trim($data['content'] ?? '');
        $replyId = intval($data['reply_id'] ?? 0) ?: null;
        $mentions = $data['mentions'] ?? [];
        
        if (!$groupId || !$content) {
            echo json_encode(['success' => false, 'message' => '参数错误']); exit;
        }
        // 检查是否群成员
        $stmt = $db->prepare("SELECT id FROM group_members WHERE group_id = ? AND user_id = ? AND muted = 0");
        $stmt->execute([$groupId, $user['id']]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => '无权限或已被禁言']); exit;
        }
        $mentionsJson = !empty($mentions) ? json_encode($mentions) : null;
        $stmt = $db->prepare("INSERT INTO group_messages (group_id, sender_id, content, msg_type, reply_id, mentions) VALUES (?, ?, ?, 0, ?, ?)");
        $stmt->execute([$groupId, $user['id'], $content, $replyId, $mentionsJson]);
        echo json_encode(['success' => true, 'msg_id' => $db->lastInsertId()]);
        break;

    case 'recall_group':
        $data = json_decode(file_get_contents('php://input'), true);
        $msgId = intval($data['msg_id'] ?? 0);
        $stmt = $db->prepare("UPDATE group_messages SET is_recalled = 1, content = '[消息已撤回]' WHERE id = ? AND sender_id = ? AND TIMESTAMPDIFF(MINUTE, created_at, NOW()) <= 2");
        $stmt->execute([$msgId, $user['id']]);
        echo json_encode(['success' => $stmt->rowCount() > 0]);
        break;

    case 'group_info':
        $groupId = intval($_GET['group_id'] ?? 0);
        $stmt = $db->prepare("SELECT g.*, u.nickname as owner_name FROM `groups` g JOIN users u ON g.owner_id = u.id WHERE g.id = ?");
        $stmt->execute([$groupId]);
        $group = $stmt->fetch();
        $stmt = $db->prepare("SELECT gm.*, u.nickname, u.avatar FROM group_members gm JOIN users u ON gm.user_id = u.id WHERE gm.group_id = ? ORDER BY gm.role DESC");
        $stmt->execute([$groupId]);
        $members = $stmt->fetchAll();
        echo json_encode(['success' => true, 'group' => $group, 'members' => $members]);
        break;

    case 'my_groups':
        $stmt = $db->prepare("SELECT g.* FROM `groups` g JOIN group_members gm ON g.id = gm.group_id WHERE gm.user_id = ?");
        $stmt->execute([$user['id']]);
        echo json_encode(['success' => true, 'groups' => $stmt->fetchAll()]);
        break;

    // 搜索公开群聊
    case 'search_groups':
        $q = trim($_GET['q'] ?? '');
        if (!$q) { echo json_encode(['success' => true, 'groups' => []]); exit; }
        $stmt = $db->prepare("
            SELECT g.id, g.name, g.avatar, g.description,
                (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) as member_count,
                (SELECT COUNT(*) FROM group_members WHERE group_id = g.id AND user_id = ?) as is_member
            FROM `groups` g
            WHERE g.name LIKE ?
            ORDER BY member_count DESC
            LIMIT 20
        ");
        $stmt->execute([$user['id'], "%$q%"]);
        echo json_encode(['success' => true, 'groups' => $stmt->fetchAll()]);
        break;

    // 申请加入群聊（需群主同意）
    case 'join_group':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $msg = trim($data['message'] ?? '请求加入群聊');
        if (!$groupId) { echo json_encode(['success' => false, 'message' => '参数错误']); exit; }
        // 检查群是否存在
        $stmt = $db->prepare("SELECT id, name, owner_id FROM `groups` WHERE id = ?");
        $stmt->execute([$groupId]);
        $group = $stmt->fetch();
        if (!$group) { echo json_encode(['success' => false, 'message' => '群聊不存在']); exit; }
        // 检查是否已在群中
        $stmt = $db->prepare("SELECT id FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $user['id']]);
        if ($stmt->fetch()) { echo json_encode(['success' => false, 'message' => '你已在群中']); exit; }
        // 检查是否已有待处理请求
        $stmt = $db->prepare("SELECT id FROM group_join_requests WHERE group_id = ? AND user_id = ? AND status = 0");
        $stmt->execute([$groupId, $user['id']]);
        if ($stmt->fetch()) { echo json_encode(['success' => false, 'message' => '已发送过申请，请等待审核']); exit; }
        // 创建申请
        $db->prepare("INSERT INTO group_join_requests (group_id, user_id, message) VALUES (?, ?, ?)")->execute([$groupId, $user['id'], $msg]);
        echo json_encode(['success' => true, 'message' => '申请已发送，请等待群主审核']);
        break;

    // 获取群聊加入申请列表（群主/管理员）
    case 'group_join_requests':
        $groupId = intval($_GET['group_id'] ?? 0);
        // 检查是否是群主或管理员
        $stmt = $db->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $user['id']]);
        $member = $stmt->fetch();
        if (!$member || $member['role'] < 1) { echo json_encode(['success' => false, 'message' => '无权限']); exit; }
        $stmt = $db->prepare("
            SELECT r.id, r.message, r.created_at, u.id as user_id, u.nickname, u.avatar
            FROM group_join_requests r JOIN users u ON r.user_id = u.id
            WHERE r.group_id = ? AND r.status = 0 ORDER BY r.created_at DESC
        ");
        $stmt->execute([$groupId]);
        echo json_encode(['success' => true, 'requests' => $stmt->fetchAll()]);
        break;

    // 处理群聊加入申请
    case 'handle_group_join':
        $data = json_decode(file_get_contents('php://input'), true);
        $requestId = intval($data['request_id'] ?? 0);
        $action = intval($data['action'] ?? 0); // 1=同意 2=拒绝
        // 获取申请信息
        $stmt = $db->prepare("SELECT r.*, g.owner_id FROM group_join_requests r JOIN `groups` g ON r.group_id = g.id WHERE r.id = ? AND r.status = 0");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();
        if (!$req) { echo json_encode(['success' => false, 'message' => '申请不存在']); exit; }
        // 检查权限（群主或管理员）
        $stmt = $db->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$req['group_id'], $user['id']]);
        $member = $stmt->fetch();
        if (!$member || $member['role'] < 1) { echo json_encode(['success' => false, 'message' => '无权限']); exit; }
        if ($action == 1) {
            // 同意 - 检查人数上限
            $stmt = $db->prepare("SELECT max_members FROM `groups` WHERE id = ?");
            $stmt->execute([$req['group_id']]);
            $group = $stmt->fetch();
            $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM group_members WHERE group_id = ?");
            $stmt->execute([$req['group_id']]);
            $cnt = $stmt->fetch()['cnt'];
            if ($cnt >= $group['max_members']) {
                $db->prepare("UPDATE group_join_requests SET status = 2 WHERE id = ?")->execute([$requestId]);
                echo json_encode(['success' => false, 'message' => '群人数已满']); exit;
            }
            $db->prepare("UPDATE group_join_requests SET status = 1 WHERE id = ?")->execute([$requestId]);
            $db->prepare("INSERT INTO group_members (group_id, user_id) VALUES (?, ?)")->execute([$req['group_id'], $req['user_id']]);
            // 系统消息
            $stmt2 = $db->prepare("SELECT nickname FROM users WHERE id = ?");
            $stmt2->execute([$req['user_id']]);
            $nickname = $stmt2->fetch()['nickname'];
            $db->prepare("INSERT INTO group_messages (group_id, sender_id, content, msg_type) VALUES (?, 0, ?, 3)")->execute([$req['group_id'], "{$nickname} 加入了群聊"]);
            echo json_encode(['success' => true, 'message' => '已同意']);
        } else {
            $db->prepare("UPDATE group_join_requests SET status = 2 WHERE id = ?")->execute([$requestId]);
            echo json_encode(['success' => true, 'message' => '已拒绝']);
        }
        break;

    case 'add_group_member':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $userId = intval($data['user_id'] ?? 0);
        $db->prepare("INSERT IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)")->execute([$groupId, $userId]);
        echo json_encode(['success' => true]);
        break;

    case 'leave_group':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $db->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ? AND role != 2")->execute([$groupId, $user['id']]);
        echo json_encode(['success' => true]);
        break;

    case 'set_notice':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $notice = trim($data['notice'] ?? '');
        // 群主或管理员可设置公告
        $stmt = $db->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $user['id']]);
        $me = $stmt->fetch();
        if (!$me || $me['role'] < 1) { echo json_encode(['success' => false, 'message' => '无权限']); exit; }
        $db->prepare("UPDATE `groups` SET notice = ? WHERE id = ?")->execute([$notice, $groupId]);
        echo json_encode(['success' => true]);
        break;

    // 设置/取消管理员（群主操作）
    case 'set_admin':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $targetId = intval($data['user_id'] ?? 0);
        $isAdmin = intval($data['is_admin'] ?? 0); // 1=设为管理 0=取消管理
        // 只有群主能操作
        $stmt = $db->prepare("SELECT owner_id FROM `groups` WHERE id = ?");
        $stmt->execute([$groupId]);
        $group = $stmt->fetch();
        if (!$group || $group['owner_id'] != $user['id']) { echo json_encode(['success' => false, 'message' => '只有群主可操作']); exit; }
        if ($targetId == $user['id']) { echo json_encode(['success' => false, 'message' => '不能设置自己']); exit; }
        $newRole = $isAdmin ? 1 : 0;
        $db->prepare("UPDATE group_members SET role = ? WHERE group_id = ? AND user_id = ?")->execute([$newRole, $groupId, $targetId]);
        echo json_encode(['success' => true, 'message' => $isAdmin ? '已设为管理员' : '已取消管理员']);
        break;

    // 踢出群成员（群主/管理员操作）
    case 'kick_member':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $targetId = intval($data['user_id'] ?? 0);
        if ($targetId == $user['id']) { echo json_encode(['success' => false, 'message' => '不能踢出自己']); exit; }
        // 检查权限
        $stmt = $db->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $user['id']]);
        $me = $stmt->fetch();
        if (!$me || $me['role'] < 1) { echo json_encode(['success' => false, 'message' => '无权限']); exit; }
        // 检查目标角色（管理员不能踢管理员，只能踢普通成员）
        $stmt = $db->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $targetId]);
        $target = $stmt->fetch();
        if (!$target) { echo json_encode(['success' => false, 'message' => '成员不存在']); exit; }
        if ($me['role'] == 1 && $target['role'] >= 1) { echo json_encode(['success' => false, 'message' => '权限不足']); exit; }
        $db->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?")->execute([$groupId, $targetId]);
        // 系统消息
        $stmt2 = $db->prepare("SELECT nickname FROM users WHERE id = ?");
        $stmt2->execute([$targetId]);
        $nickname = $stmt2->fetch()['nickname'];
        $db->prepare("INSERT INTO group_messages (group_id, sender_id, content, msg_type) VALUES (?, 0, ?, 3)")->execute([$groupId, "{$nickname} 被移出了群聊"]);
        echo json_encode(['success' => true, 'message' => '已踢出']);
        break;

    // 拉人进群（群主/管理员操作）
    case 'invite_member':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $targetId = intval($data['user_id'] ?? 0);
        // 检查权限
        $stmt = $db->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $user['id']]);
        $me = $stmt->fetch();
        if (!$me || $me['role'] < 1) { echo json_encode(['success' => false, 'message' => '无权限']); exit; }
        // 检查是否已在群中
        $stmt = $db->prepare("SELECT id FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $targetId]);
        if ($stmt->fetch()) { echo json_encode(['success' => false, 'message' => '对方已在群中']); exit; }
        // 检查人数上限
        $stmt = $db->prepare("SELECT max_members FROM `groups` WHERE id = ?");
        $stmt->execute([$groupId]);
        $group = $stmt->fetch();
        $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM group_members WHERE group_id = ?");
        $stmt->execute([$groupId]);
        $cnt = $stmt->fetch()['cnt'];
        if ($cnt >= $group['max_members']) { echo json_encode(['success' => false, 'message' => '群人数已满']); exit; }
        $db->prepare("INSERT INTO group_members (group_id, user_id) VALUES (?, ?)")->execute([$groupId, $targetId]);
        // 系统消息
        $stmt2 = $db->prepare("SELECT nickname FROM users WHERE id = ?");
        $stmt2->execute([$targetId]);
        $nickname = $stmt2->fetch()['nickname'];
        $db->prepare("INSERT INTO group_messages (group_id, sender_id, content, msg_type) VALUES (?, 0, ?, 3)")->execute([$groupId, "{$nickname} 被邀请加入了群聊"]);
        echo json_encode(['success' => true, 'message' => '已邀请']);
        break;

    // 查看群成员资料
    case 'member_profile':
        $groupId = intval($_GET['group_id'] ?? 0);
        $targetId = intval($_GET['user_id'] ?? 0);
        // 检查是否同在群中
        $stmt = $db->prepare("SELECT id FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$groupId, $user['id']]);
        if (!$stmt->fetch()) { echo json_encode(['success' => false, 'message' => '无权限']); exit; }
        $stmt = $db->prepare("
            SELECT u.id, u.nickname, u.avatar, u.signature, u.status, u.last_login, gm.role, gm.joined_at, gm.remark
            FROM users u JOIN group_members gm ON u.id = gm.user_id
            WHERE gm.group_id = ? AND gm.user_id = ?
        ");
        $stmt->execute([$groupId, $targetId]);
        $member = $stmt->fetch();
        if (!$member) { echo json_encode(['success' => false, 'message' => '成员不存在']); exit; }
        // 检查是否是好友
        $stmt = $db->prepare("SELECT id FROM friends WHERE user_id = ? AND friend_id = ?");
        $stmt->execute([$user['id'], $targetId]);
        $member['is_friend'] = $stmt->fetch() ? 1 : 0;
        echo json_encode(['success' => true, 'member' => $member]);
        break;

    // ============ 用户设置 ============
    case 'update_profile':
        $data = json_decode(file_get_contents('php://input'), true);
        $nickname = trim($data['nickname'] ?? '');
        $signature = trim($data['signature'] ?? '');
        $avatar = trim($data['avatar'] ?? '');
        
        if ($nickname) {
            $db->prepare("UPDATE users SET nickname = ? WHERE id = ?")->execute([$nickname, $user['id']]);
        }
        if ($signature !== '') {
            $db->prepare("UPDATE users SET signature = ? WHERE id = ?")->execute([$signature, $user['id']]);
        }
        if ($avatar) {
            $db->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$avatar, $user['id']]);
        }
        echo json_encode(['success' => true]);
        break;

    case 'toggle_dark':
        $db->prepare("UPDATE users SET dark_mode = NOT dark_mode WHERE id = ?")->execute([$user['id']]);
        echo json_encode(['success' => true]);
        break;

    case 'set_status':
        $data = json_decode(file_get_contents('php://input'), true);
        $status = intval($data['status'] ?? 1);
        $db->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$status, $user['id']]);
        echo json_encode(['success' => true]);
        break;

    case 'change_password':
        $data = json_decode(file_get_contents('php://input'), true);
        $old = $data['old_password'] ?? '';
        $new = $data['new_password'] ?? '';
        $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();
        if (!password_verify($old, $row['password'])) {
            echo json_encode(['success' => false, 'message' => '原密码错误']); exit;
        }
        $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        echo json_encode(['success' => true, 'message' => '密码修改成功']);
        break;

    // ============ 搜索消息 ============
    case 'search_messages':
        $q = trim($_GET['q'] ?? '');
        $friendId = intval($_GET['friend_id'] ?? 0);
        if (!$q) { echo json_encode(['messages' => []]); exit; }
        $stmt = $db->prepare("SELECT * FROM messages WHERE content LIKE ? AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) ORDER BY created_at DESC LIMIT 50");
        $stmt->execute(["%$q%", $user['id'], $friendId, $friendId, $user['id']]);
        echo json_encode(['success' => true, 'messages' => $stmt->fetchAll()]);
        break;

    // ============ 置顶消息 ============
    case 'pin_message':
        $data = json_decode(file_get_contents('php://input'), true);
        $msgId = intval($data['msg_id'] ?? 0);
        
        // 检查消息是否存在
        $stmt = $db->prepare("SELECT id FROM messages WHERE id = ? AND (sender_id = ? OR receiver_id = ?)");
        $stmt->execute([$msgId, $user['id'], $user['id']]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => '消息不存在']); exit;
        }
        
        // 获取对方ID
        $stmt = $db->prepare("SELECT sender_id, receiver_id FROM messages WHERE id = ?");
        $stmt->execute([$msgId]);
        $msg = $stmt->fetch();
        $friendId = $msg['sender_id'] == $user['id'] ? $msg['receiver_id'] : $msg['sender_id'];
        
        // 插入或更新置顶
        $db->prepare("INSERT INTO pinned_messages (message_id, chat_type, chat_id, pinned_by) VALUES (?, 'private', ?, ?) ON DUPLICATE KEY UPDATE message_id = ?, pinned_by = ?")
           ->execute([$msgId, $friendId, $user['id'], $msgId, $user['id']]);
        echo json_encode(['success' => true]);
        break;
        
    case 'pin_group_message':
        $data = json_decode(file_get_contents('php://input'), true);
        $msgId = intval($data['msg_id'] ?? 0);
        
        // 检查消息是否存在
        $stmt = $db->prepare("SELECT id FROM group_messages WHERE id = ? AND group_id IN (SELECT group_id FROM group_members WHERE user_id = ?)");
        $stmt->execute([$msgId, $user['id']]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => '消息不存在']); exit;
        }
        
        $stmt = $db->prepare("SELECT group_id FROM group_messages WHERE id = ?");
        $stmt->execute([$msgId]);
        $msg = $stmt->fetch();
        
        $db->prepare("INSERT INTO pinned_messages (message_id, chat_type, chat_id, pinned_by) VALUES (?, 'group', ?, ?) ON DUPLICATE KEY UPDATE message_id = ?, pinned_by = ?")
           ->execute([$msgId, $msg['group_id'], $user['id'], $msgId, $user['id']]);
        echo json_encode(['success' => true]);
        break;
        
    case 'get_pinned':
        $friendId = intval($_GET['friend_id'] ?? 0);
        $stmt = $db->prepare("SELECT m.* FROM pinned_messages p JOIN messages m ON p.message_id = m.id WHERE p.chat_type = 'private' AND p.chat_id = ? AND (m.sender_id = ? OR m.receiver_id = ?)");
        $stmt->execute([$friendId, $user['id'], $user['id']]);
        $pinned = $stmt->fetch();
        echo json_encode(['success' => true, 'pinned' => $pinned]);
        break;
        
    case 'get_pinned_group':
        $groupId = intval($_GET['group_id'] ?? 0);
        $stmt = $db->prepare("SELECT m.* FROM pinned_messages p JOIN group_messages m ON p.message_id = m.id WHERE p.chat_type = 'group' AND p.chat_id = ?");
        $stmt->execute([$groupId]);
        $pinned = $stmt->fetch();
        echo json_encode(['success' => true, 'pinned' => $pinned]);
        break;
        
    case 'unpin_message':
        $data = json_decode(file_get_contents('php://input'), true);
        $friendId = intval($data['friend_id'] ?? 0);
        $db->prepare("DELETE FROM pinned_messages WHERE chat_type = 'private' AND chat_id = ? AND pinned_by = ?")
           ->execute([$friendId, $user['id']]);
        echo json_encode(['success' => true]);
        break;
        
    case 'unpin_group_message':
        $data = json_decode(file_get_contents('php://input'), true);
        $groupId = intval($data['group_id'] ?? 0);
        $db->prepare("DELETE FROM pinned_messages WHERE chat_type = 'group' AND chat_id = ? AND pinned_by = ?")
           ->execute([$groupId, $user['id']]);
        echo json_encode(['success' => true]);
        break;

    // ============ 免打扰 ============
    case 'toggle_mute':
        $data = json_decode(file_get_contents('php://input'), true);
        $targetType = $data['type'] ?? '';
        $targetId = intval($data['id'] ?? 0);
        
        if (!in_array($targetType, ['friend', 'group']) || !$targetId) {
            echo json_encode(['success' => false, 'message' => '参数错误']); exit;
        }
        
        $stmt = $db->prepare("SELECT id, muted FROM mute_settings WHERE user_id = ? AND target_type = ? AND target_id = ?");
        $stmt->execute([$user['id'], $targetType, $targetId]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            $newMuted = $existing['muted'] ? 0 : 1;
            $db->prepare("UPDATE mute_settings SET muted = ? WHERE id = ?")->execute([$newMuted, $existing['id']]);
        } else {
            $db->prepare("INSERT INTO mute_settings (user_id, target_type, target_id, muted) VALUES (?, ?, ?, 1)")
               ->execute([$user['id'], $targetType, $targetId]);
        }
        echo json_encode(['success' => true]);
        break;

    // ============ 好友分组 ============
    case 'set_friend_group':
        $data = json_decode(file_get_contents('php://input'), true);
        $friendId = intval($data['friend_id'] ?? 0);
        $groupName = trim($data['group'] ?? '默认分组');
        
        $db->prepare("INSERT INTO friend_groups (user_id, friend_id, group_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE group_name = ?")
           ->execute([$user['id'], $friendId, $groupName, $groupName]);
        echo json_encode(['success' => true]);
        break;

    // ============ 正在输入 ============
    case 'typing':
        $data = json_decode(file_get_contents('php://input'), true);
        $chatType = $data['chat_type'] ?? '';
        $chatId = intval($data['chat_id'] ?? 0);
        $isTyping = intval($data['is_typing'] ?? 0);
        
        $db->prepare("INSERT INTO typing_status (user_id, chat_type, chat_id, is_typing, last_update) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE is_typing = ?, last_update = NOW()")
           ->execute([$user['id'], $chatType, $chatId, $isTyping, $isTyping]);
        echo json_encode(['success' => true]);
        break;
        
    case 'check_typing':
        $chatType = $_GET['chat_type'] ?? '';
        $chatId = intval($_GET['chat_id'] ?? 0);
        
        $stmt = $db->prepare("SELECT u.nickname FROM typing_status t JOIN users u ON t.user_id = u.id WHERE t.chat_type = ? AND t.chat_id = ? AND t.is_typing = 1 AND t.user_id != ? AND t.last_update > DATE_SUB(NOW(), INTERVAL 5 SECOND)");
        $stmt->execute([$chatType, $chatId, $user['id']]);
        $typingUsers = $stmt->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode(['success' => true, 'typing' => $typingUsers]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => '未知操作']);
}
