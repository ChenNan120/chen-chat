<?php
require_once 'config.php';
requireLogin();
$user = getCurrentUser();
if (!$user) { session_destroy(); header('Location: login.php'); exit; }
$db = getDB();

// 标记在线
$db->prepare("UPDATE users SET status = 1, last_login = NOW() WHERE id = ?")->execute([$user['id']]);
$db->prepare("UPDATE users SET status = 0 WHERE last_login < DATE_SUB(NOW(), INTERVAL 5 MINUTE) AND status = 1")->execute();

// 好友列表
$stmt = $db->prepare("
    SELECT u.id, u.nickname, u.avatar, u.status, u.last_login, u.signature,
        (SELECT content FROM messages WHERE (sender_id = u.id AND receiver_id = ?) OR (sender_id = ? AND receiver_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_msg,
        (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) as unread
    FROM friends f JOIN users u ON f.friend_id = u.id WHERE f.user_id = ?
    ORDER BY u.status DESC, unread DESC, u.nickname
");
$stmt->execute([$user['id'], $user['id'], $user['id'], $user['id']]);
$friends = $stmt->fetchAll();

// 群列表
$stmt = $db->prepare("
    SELECT g.id, g.name, g.avatar, g.notice,
        (SELECT COUNT(*) FROM group_messages msg WHERE msg.group_id = g.id AND msg.id > COALESCE((SELECT gm2.last_read_msg_id FROM group_members gm2 WHERE gm2.group_id = g.id AND gm2.user_id = ?), 0)) as unread
    FROM `groups` g JOIN group_members gm ON g.id = gm.group_id WHERE gm.user_id = ?
    ORDER BY g.id DESC
");
$stmt->execute([$user['id'], $user['id']]);
$groups = $stmt->fetchAll();

// 好友请求
$stmt = $db->prepare("
    SELECT fr.*, u.nickname, u.avatar FROM friend_requests fr
    JOIN users u ON fr.from_user = u.id
    WHERE fr.to_user = ? AND fr.status = 0 ORDER BY fr.created_at DESC
");
$stmt->execute([$user['id']]);
$requests = $stmt->fetchAll();

$darkMode = $user['dark_mode'] ?? 0;
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= $darkMode ? 'dark' : 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>星河万里</title>
    <style>
        :root {
            --bg-primary: #f0f2f5;
            --bg-secondary: #f7f8fa;
            --bg-sidebar: #2e3238;
            --bg-card: #fff;
            --bg-input: #edeef0;
            --bg-hover: #eef0f3;
            --bg-active: #e6f7ff;
            --text-primary: #333;
            --text-secondary: #666;
            --text-muted: #999;
            --text-faint: #bbb;
            --border: #e8e8e8;
            --accent: #12b7f5;
            --accent-hover: #0d8bd9;
            --danger: #ff4d4f;
            --success: #52c41a;
            --bubble-self: #12b7f5;
            --bubble-self-text: #fff;
            --bubble-other: #fff;
            --bubble-other-text: #333;
            --shadow: rgba(0,0,0,0.08);
            --context-bg: #fff;
            --context-hover: #f5f5f5;
            --modal-bg: #fff;
            --overlay: rgba(0,0,0,0.5);
        }
        [data-theme="dark"] {
            --bg-primary: #1a1a1a;
            --bg-secondary: #242424;
            --bg-sidebar: #111;
            --bg-card: #2a2a2a;
            --bg-input: #333;
            --bg-hover: #333;
            --bg-active: #1a3a4a;
            --text-primary: #e0e0e0;
            --text-secondary: #aaa;
            --text-muted: #888;
            --text-faint: #666;
            --border: #3a3a3a;
            --accent: #12b7f5;
            --accent-hover: #0d8bd9;
            --bubble-self: #12b7f5;
            --bubble-self-text: #fff;
            --bubble-other: #333;
            --bubble-other-text: #e0e0e0;
            --shadow: rgba(0,0,0,0.3);
            --context-bg: #2a2a2a;
            --context-hover: #3a3a3a;
            --modal-bg: #2a2a2a;
            --overlay: rgba(0,0,0,0.7);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { height: 100vh; height: 100dvh; overflow: hidden; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Microsoft YaHei', sans-serif; background: var(--bg-primary); color: var(--text-primary); }

        .app { display: flex; height: 100vh; height: 100dvh; position: relative; }

        /* 左侧导航栏 */
        .sidebar { width: 64px; background: var(--bg-sidebar); display: flex; flex-direction: column; align-items: center; padding: 16px 0; z-index: 30; flex-shrink: 0; }
        .sidebar .my-avatar { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 26px; background: #3a3f45; margin-bottom: 20px; cursor: pointer; }
        .sidebar .nav-btn { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #999; cursor: pointer; margin-bottom: 4px; transition: all 0.2s; position: relative; border: none; background: none; }
        .sidebar .nav-btn:hover { background: #3a3f45; color: #fff; }
        .sidebar .nav-btn.active { background: var(--accent); color: #fff; }
        .sidebar .nav-btn .badge { position: absolute; top: 2px; right: 2px; background: var(--danger); color: #fff; font-size: 10px; min-width: 15px; height: 15px; border-radius: 8px; display: flex; align-items: center; justify-content: center; padding: 0 3px; pointer-events: none; }
        .sidebar .spacer { flex: 1; }
        .sidebar .nav-btn.logout { color: var(--danger); }

        /* 联系人列表 */
        .contact-panel { width: 280px; background: var(--bg-secondary); border-right: 1px solid var(--border); display: flex; flex-direction: column; flex-shrink: 0; transition: transform 0.3s; }
        .contact-header { padding: 12px; display: flex; align-items: center; gap: 8px; }
        .contact-header input { flex: 1; padding: 10px 14px; border: none; border-radius: 8px; background: var(--bg-input); font-size: 14px; outline: none; color: var(--text-primary); }
        .contact-header input:focus { background: var(--bg-active); }
        .contact-header .add-btn { width: 36px; height: 36px; border-radius: 8px; background: var(--accent); color: #fff; border: none; font-size: 20px; cursor: pointer; display: flex; align-items: center; justify-content: center; }

        /* Tab 切换 */
        .contact-tabs { display: flex; padding: 0 12px; gap: 4px; margin-bottom: 8px; }
        .contact-tabs button { flex: 1; padding: 8px; border: none; background: none; color: var(--text-muted); font-size: 13px; cursor: pointer; border-radius: 8px; transition: all 0.2s; font-weight: 500; }
        .contact-tabs button.active { background: var(--accent); color: #fff; }

        .contact-list { flex: 1; overflow-y: auto; }
        .contact-item { display: flex; align-items: center; padding: 12px 14px; cursor: pointer; transition: background 0.15s; gap: 10px; }
        .contact-item:hover { background: var(--bg-hover); }
        .contact-item.active { background: var(--bg-active); }
        .contact-item .avatar { width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 22px; background: var(--bg-active); flex-shrink: 0; position: relative; }
        .contact-item .avatar .status-dot { position: absolute; bottom: -1px; right: -1px; width: 10px; height: 10px; border-radius: 50%; border: 2px solid var(--bg-secondary); }
        .contact-item .avatar .status-dot.online { background: var(--success); }
        .contact-item .avatar .status-dot.offline { background: var(--text-muted); }
        .contact-item .info { flex: 1; min-width: 0; }
        .contact-item .info .name { font-size: 14px; color: var(--text-primary); font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .contact-item .info .last-msg { font-size: 12px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
        .contact-item .unread { background: var(--danger); color: #fff; font-size: 11px; min-width: 18px; height: 18px; border-radius: 9px; display: flex; align-items: center; justify-content: center; padding: 0 5px; flex-shrink: 0; }

        /* 聊天区域 */
        .chat-area { flex: 1; display: flex; flex-direction: column; background: var(--bg-primary); min-width: 0; }
        .chat-header { height: 56px; background: var(--bg-secondary); border-bottom: 1px solid var(--border); display: flex; align-items: center; padding: 0 16px; gap: 10px; flex-shrink: 0; }
        .chat-header .back-btn { display: none; width: 36px; height: 36px; border: none; background: none; font-size: 20px; cursor: pointer; border-radius: 8px; color: var(--text-primary); }
        .chat-header .back-btn:hover { background: var(--bg-hover); }
        .chat-header .chat-title { font-size: 16px; font-weight: 600; color: var(--text-primary); }
        .chat-header .chat-subtitle { font-size: 12px; color: var(--text-muted); margin-left: 6px; }
        .chat-header .header-actions { margin-left: auto; display: flex; gap: 6px; }
        .chat-header .header-actions button { width: 32px; height: 32px; border: none; background: none; font-size: 16px; cursor: pointer; border-radius: 6px; color: var(--text-muted); }
        .chat-header .header-actions button:hover { background: var(--bg-hover); color: var(--text-primary); }

        .chat-messages { flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 12px; overscroll-behavior: contain; }

        /* 消息气泡 */
        .msg-row { display: flex; gap: 8px; max-width: 75%; animation: msgSlideIn 0.3s ease; }
        .msg-row.mine { align-self: flex-end; flex-direction: row-reverse; }
        .msg-row .msg-avatar { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); flex-shrink: 0; color: #fff; box-shadow: 0 2px 8px rgba(102,126,234,0.3); }
        .msg-row.mine .msg-avatar { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); box-shadow: 0 2px 8px rgba(245,87,108,0.3); }
        .msg-row .bubble-wrap { display: flex; flex-direction: column; }
        .msg-row.mine .bubble-wrap { align-items: flex-end; }
        .msg-row .bubble { padding: 12px 16px; border-radius: 18px; font-size: 14px; line-height: 1.6; word-break: break-all; position: relative; background: var(--bubble-other); color: var(--bubble-other-text); border-top-left-radius: 4px; max-width: 100%; box-shadow: 0 2px 8px rgba(0,0,0,0.06); transition: transform 0.2s; }
        .msg-row .bubble:hover { transform: scale(1.02); }
        .msg-row.mine .bubble { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; border-top-left-radius: 18px; border-top-right-radius: 4px; box-shadow: 0 2px 12px rgba(102,126,234,0.3); }
        .msg-row .msg-time { font-size: 11px; color: var(--text-faint); margin-top: 4px; display: flex; align-items: center; gap: 4px; }
        .msg-row.mine .msg-time { justify-content: flex-end; }
        .msg-row .msg-read-status { font-size: 12px; }
        .msg-row .msg-read-status.read { color: var(--accent); }
        .msg-row .msg-read-status.unread { color: var(--text-faint); }
        .msg-row .reply-quote { font-size: 12px; padding: 8px 12px; margin-bottom: 6px; border-radius: 12px; background: rgba(102,126,234,0.08); border-left: 3px solid var(--accent); cursor: pointer; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .msg-row.mine .reply-quote { background: rgba(255,255,255,0.15); }
        .msg-row .msg-image { max-width: 240px; border-radius: 12px; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.1); transition: transform 0.3s; }
        .msg-row .msg-image:hover { transform: scale(1.05); }
        .msg-row .file-msg { transition: transform 0.2s; }
        .msg-row .file-msg:hover { transform: scale(1.02); }
        .msg-row .recall-text { font-size: 13px; color: var(--text-muted); font-style: italic; }
        
        /* 消息表情回应 */
        .msg-reactions { display: flex; gap: 4px; margin-top: 4px; flex-wrap: wrap; }
        .msg-reactions .reaction { display: flex; align-items: center; gap: 2px; padding: 2px 8px; border-radius: 12px; background: var(--bg-hover); font-size: 12px; cursor: pointer; transition: all 0.2s; border: 1px solid transparent; }
        .msg-reactions .reaction:hover { background: var(--bg-active); border-color: var(--accent); }
        .msg-reactions .reaction.mine { background: var(--bg-active); border-color: var(--accent); }
        .msg-reactions .reaction .emoji { font-size: 14px; }
        .msg-reactions .reaction .count { font-size: 11px; color: var(--text-muted); }
        .reaction-btn { display: none; position: absolute; top: -8px; right: -8px; width: 24px; height: 24px; border-radius: 50%; background: var(--bg-card); border: 1px solid var(--border); font-size: 12px; cursor: pointer; align-items: center; justify-content: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1); z-index: 10; }
        .msg-row:hover .reaction-btn { display: flex; }
        .reaction-picker { display: none; position: absolute; top: -40px; right: 0; background: var(--bg-card); border: 1px solid var(--border); border-radius: 24px; padding: 4px 8px; box-shadow: 0 4px 16px rgba(0,0,0,0.15); z-index: 20; gap: 4px; }
        .reaction-picker.show { display: flex; }
        .reaction-picker button { width: 32px; height: 32px; border: none; background: none; font-size: 18px; cursor: pointer; border-radius: 50%; transition: all 0.2s; }
        .reaction-picker button:hover { background: var(--bg-hover); transform: scale(1.2); }
        
        @keyframes msgSlideIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* 系统消息 */
        .msg-system { text-align: center; font-size: 12px; color: var(--text-faint); padding: 4px 0; }
        .msg-system span { background: var(--bg-hover); padding: 3px 12px; border-radius: 10px; }

        /* 输入区域 */
        .chat-input { background: var(--bg-secondary); border-top: 1px solid var(--border); padding: 10px 16px; flex-shrink: 0; }
        .reply-preview { display: none; padding: 8px 12px; margin-bottom: 8px; background: var(--bg-hover); border-radius: 8px; font-size: 13px; color: var(--text-secondary); border-left: 3px solid var(--accent); position: relative; }
        .reply-preview .reply-close { position: absolute; top: 6px; right: 8px; background: none; border: none; font-size: 16px; cursor: pointer; color: var(--text-muted); }
        .input-toolbar { display: flex; gap: 6px; margin-bottom: 8px; }
        .input-toolbar button { background: none; border: none; font-size: 20px; cursor: pointer; padding: 6px; border-radius: 6px; transition: background 0.2s; color: var(--text-secondary); min-width: 44px; min-height: 44px; display: flex; align-items: center; justify-content: center; }
        .input-toolbar button:hover { background: var(--bg-hover); }
        
        /* @提及面板 */
        .mention-panel { display: none; position: absolute; bottom: 100%; left: 0; background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 8px; box-shadow: 0 4px 20px var(--shadow); z-index: 50; width: 280px; max-height: 200px; overflow-y: auto; }
        .mention-panel.show { display: block; }
        .mention-item { display: flex; align-items: center; gap: 10px; padding: 8px 12px; cursor: pointer; border-radius: 8px; transition: background 0.15s; }
        .mention-item:hover { background: var(--bg-active); }
        .mention-item .mention-avatar { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 16px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; }
        .mention-item .mention-name { font-size: 14px; color: var(--text-primary); }
        
        /* @提及高亮 */
        .msg-row .bubble .mention { color: var(--accent); font-weight: 500; cursor: pointer; background: rgba(18,183,245,0.1); padding: 0 2px; border-radius: 3px; }
        .msg-row.mine .bubble .mention { color: #fff; background: rgba(255,255,255,0.2); }
        
        /* 置顶消息 */
        .pinned-msg { background: var(--bg-active); border-left: 3px solid var(--accent); padding: 10px 14px; margin-bottom: 12px; border-radius: 8px; cursor: pointer; font-size: 13px; color: var(--text-secondary); }
        .pinned-msg:hover { background: var(--bg-hover); }
        .pinned-msg .pin-label { font-size: 11px; color: var(--accent); margin-bottom: 4px; }
        
        /* 消息免打扰 */
        .muted-badge { font-size: 10px; color: var(--text-muted); margin-left: 4px; }
        
        /* 好友分组 */
        .group-label { font-size: 12px; color: var(--text-muted); padding: 8px 14px 4px; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }
        
        /* 正在输入提示 */
        .typing-indicator { font-size: 12px; color: var(--accent); margin-left: 8px; animation: typingPulse 1.5s infinite; }
        @keyframes typingPulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
        .input-box { display: flex; gap: 10px; align-items: flex-end; }
        .input-box textarea { flex: 1; padding: 10px 14px; border: 2px solid var(--border); border-radius: 10px; font-size: 14px; resize: none; outline: none; font-family: inherit; height: 44px; max-height: 120px; transition: border-color 0.3s; background: var(--bg-card); color: var(--text-primary); }
        .input-box textarea:focus { border-color: var(--accent); }
        .input-box .send-btn { padding: 0 24px; background: var(--accent); color: #fff; border: none; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s; height: 44px; min-width: 44px; }
        .input-box .send-btn:hover { background: var(--accent-hover); }
        .input-box .send-btn:disabled { background: #ccc; cursor: not-allowed; }

        /* Emoji面板 */
        .emoji-panel { display: none; position: absolute; bottom: 100%; left: 0; background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; padding: 12px; box-shadow: 0 4px 20px var(--shadow); z-index: 50; width: 320px; }
        .emoji-panel.show { display: block; }
        .emoji-grid { display: grid; grid-template-columns: repeat(8, 1fr); gap: 4px; }
        .emoji-grid button { width: 36px; height: 36px; border: none; background: none; font-size: 22px; cursor: pointer; border-radius: 6px; transition: background 0.15s; display: flex; align-items: center; justify-content: center; }
        .emoji-grid button:hover { background: var(--bg-hover); }

        /* 右键菜单 */
        .context-menu { display: none; position: fixed; background: var(--context-bg); border: 1px solid var(--border); border-radius: 10px; padding: 6px; box-shadow: 0 4px 20px var(--shadow); z-index: 200; min-width: 140px; }
        .context-menu.show { display: block; }
        .context-menu button { display: flex; align-items: center; gap: 8px; width: 100%; padding: 10px 14px; border: none; background: none; font-size: 14px; color: var(--text-primary); cursor: pointer; border-radius: 6px; text-align: left; min-height: 44px; }
        .context-menu button:hover { background: var(--context-hover); }
        .context-menu button.danger { color: var(--danger); }
        .context-menu .sep { height: 1px; background: var(--border); margin: 4px 0; }

        /* 空状态 */
        .empty-state { flex: 1; display: flex; align-items: center; justify-content: center; color: var(--text-faint); font-size: 16px; flex-direction: column; gap: 12px; }
        .empty-state .icon { font-size: 64px; opacity: 0.5; }

        /* 弹窗 */
        .modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: var(--overlay); display: none; align-items: center; justify-content: center; z-index: 100; }
        .modal-overlay.show { display: flex; }
        .modal { background: var(--modal-bg); border-radius: 16px; padding: 24px; width: 400px; max-width: 90vw; max-height: 80vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        .modal h2 { font-size: 18px; margin-bottom: 16px; color: var(--text-primary); }
        .modal input, .modal textarea { width: 100%; padding: 12px 14px; border: 2px solid var(--border); border-radius: 10px; font-size: 14px; outline: none; margin-bottom: 10px; background: var(--bg-card); color: var(--text-primary); font-family: inherit; }
        .modal input:focus, .modal textarea:focus { border-color: var(--accent); }
        .modal .modal-btns { display: flex; gap: 10px; margin-top: 16px; }
        .modal .modal-btns button { flex: 1; padding: 12px; border-radius: 8px; border: none; font-size: 14px; cursor: pointer; font-weight: 500; min-height: 44px; }
        .modal .btn-primary { background: var(--accent); color: #fff; }
        .modal .btn-cancel { background: var(--bg-hover); color: var(--text-secondary); }
        .modal .search-result { padding: 10px; border: 1px solid var(--border); border-radius: 10px; margin-bottom: 10px; display: flex; align-items: center; gap: 12px; }
        .modal .search-result .btn-add { padding: 8px 14px; background: var(--accent); color: #fff; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; min-height: 36px; }

        /* 好友请求 */
        .request-item { display: flex; align-items: center; gap: 12px; padding: 10px; border: 1px solid var(--border); border-radius: 10px; margin-bottom: 10px; }
        .request-item .req-btns { display: flex; gap: 6px; margin-left: auto; }
        .request-item .req-btns button { padding: 8px 14px; border: none; border-radius: 6px; font-size: 13px; cursor: pointer; min-height: 36px; }
        .request-item .btn-accept { background: var(--success); color: #fff; }
        .request-item .btn-reject { background: var(--danger); color: #fff; }

        /* 群成员列表 */
        .member-list { max-height: 300px; overflow-y: auto; }
        .member-item { display: flex; align-items: center; gap: 10px; padding: 8px; border-radius: 8px; }
        .member-item:hover { background: var(--bg-hover); }
        .member-item .member-avatar { width: 32px; height: 32px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 16px; background: var(--bg-active); }

        /* 个人资料编辑 */
        .avatar-picker { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
        .avatar-picker button { width: 44px; height: 44px; border: 2px solid var(--border); border-radius: 10px; background: var(--bg-card); font-size: 24px; cursor: pointer; display: flex; align-items: center; justify-content: center; }
        .avatar-picker button.selected { border-color: var(--accent); background: var(--bg-active); }

        /* 图片预览 */
        .image-preview-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.9); display: none; align-items: center; justify-content: center; z-index: 300; cursor: zoom-out; }
        .image-preview-overlay.show { display: flex; }
        .image-preview-overlay img { max-width: 90vw; max-height: 90vh; object-fit: contain; }

        /* 滚动条 */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-thumb { background: #ccc; border-radius: 3px; }
        [data-theme="dark"] ::-webkit-scrollbar-thumb { background: #555; }

        /* 移动端适配 */
        @media (max-width: 768px) {
            .sidebar { width: 56px; }
            .contact-panel { position: absolute; left: 56px; right: 0; top: 0; bottom: 0; width: auto; z-index: 20; transform: translateX(0); transition: transform 0.3s ease; }
            .contact-panel.hidden { transform: translateX(-100%); pointer-events: none; }
            .chat-area { position: absolute; left: 56px; right: 0; top: 0; bottom: 0; }
            .chat-header .back-btn { display: flex; align-items: center; justify-content: center; }
            .chat-messages { padding: 12px; }
            .msg-row { max-width: 85%; }
            .emoji-panel { width: 280px; left: -10px; }
            .input-toolbar button { min-width: 44px; min-height: 44px; font-size: 22px; }
            .input-box .send-btn { min-width: 60px; }
            .modal { width: 90vw; margin: 10px; }
        }
        @media (max-width: 480px) {
            .sidebar { width: 48px; }
            .contact-panel { left: 48px; }
            .chat-area { left: 48px; }
        }

        /* 图片上传隐藏input */
        #imageInput { display: none; }
    </style>
</head>
<body>
    <div class="app">
        <!-- 左侧导航栏 -->
        <div class="sidebar">
            <div class="my-avatar" title="<?= htmlspecialchars($user['nickname']) ?>" onclick="showEditProfile()"><?= htmlspecialchars($user['avatar']) ?></div>
            <button class="nav-btn active" id="navChat" onclick="showPanel('chat')" title="聊天">
                💬
                <?php $totalUnread = array_sum(array_column($friends, 'unread')) + array_sum(array_column($groups, 'unread')); if ($totalUnread > 0): ?>
                <span class="badge"><?= $totalUnread ?></span>
                <?php endif; ?>
            </button>
            <button class="nav-btn" id="navContacts" onclick="showPanel('contacts')" title="通讯录">
                👥
                <?php if (count($requests) > 0): ?>
                <span class="badge"><?= count($requests) ?></span>
                <?php endif; ?>
            </button>
            <button class="nav-btn" onclick="toggleDark()" title="深色模式" id="darkBtn"><?= $darkMode ? '☀️' : '🌙' ?></button>
            <div class="spacer"></div>
            <button class="nav-btn logout" onclick="location.href='logout.php'" title="退出">🚪</button>
        </div>

        <!-- 联系人列表 -->
        <div class="contact-panel" id="contactPanel">
            <div class="contact-header">
                <input type="text" id="searchInput" placeholder="搜索..." oninput="filterContacts()">
                <button class="add-btn" onclick="showAddFriend()" title="添加好友/创建群聊">+</button>
            </div>
            <div class="contact-tabs">
                <button class="active" onclick="switchTab('chats')">消息</button>
                <button onclick="switchTab('friends')">好友</button>
                <button onclick="switchTab('groups')">群聊</button>
            </div>
            <div class="contact-list" id="contactList">
                <!-- 好友列表 -->
                <?php foreach ($friends as $f): ?>
                <div class="contact-item friend-item" data-type="friend" data-id="<?= $f['id'] ?>" data-name="<?= htmlspecialchars($f['nickname']) ?>" onclick="selectChat('friend', <?= $f['id'] ?>, '<?= htmlspecialchars(addslashes($f['nickname'])) ?>', '<?= htmlspecialchars(addslashes($f['avatar'])) ?>', <?= $f['status'] ?>)">
                    <div class="avatar">
                        <?= htmlspecialchars($f['avatar']) ?>
                        <div class="status-dot <?= $f['status'] ? 'online' : 'offline' ?>"></div>
                    </div>
                    <div class="info">
                        <div class="name"><?= htmlspecialchars($f['nickname']) ?></div>
                        <div class="last-msg"><?= $f['last_msg'] ? htmlspecialchars(mb_strimwidth($f['last_msg'], 0, 20, '...')) : ($f['status'] ? '在线' : '离线') ?></div>
                    </div>
                    <?php if ($f['unread'] > 0): ?>
                    <div class="unread"><?= $f['unread'] ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <!-- 群列表 -->
                <?php foreach ($groups as $g): ?>
                <div class="contact-item group-item" data-type="group" data-id="<?= $g['id'] ?>" data-name="<?= htmlspecialchars($g['name']) ?>" style="display:none;" onclick="selectChat('group', <?= $g['id'] ?>, '<?= htmlspecialchars(addslashes($g['name'])) ?>', '<?= htmlspecialchars(addslashes($g['avatar'] ?? '👥')) ?>')">
                    <div class="avatar"><?= htmlspecialchars($g['avatar'] ?? '👥') ?></div>
                    <div class="info">
                        <div class="name"><?= htmlspecialchars($g['name']) ?></div>
                        <div class="last-msg"><?= $g['notice'] ? htmlspecialchars(mb_strimwidth($g['notice'], 0, 20, '...')) : '群聊' ?></div>
                    </div>
                    <?php if ($g['unread'] > 0): ?>
                    <div class="unread"><?= $g['unread'] ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <?php if (empty($friends) && empty($groups)): ?>
                <div style="text-align:center; padding:40px 20px; color:var(--text-faint);">
                    <div style="font-size:40px; margin-bottom:12px;">👋</div>
                    <div>还没有聊天</div>
                    <div style="font-size:13px; margin-top:6px;">点击右上角 + 添加</div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 聊天区域 -->
        <div class="chat-area" id="chatArea">
            <div class="empty-state" id="emptyState">
                <div class="icon">💬</div>
                <div>选择一个聊天开始吧</div>
            </div>
            <div class="chat-header" id="chatHeader" style="display:none;">
                <button class="back-btn" onclick="goBack()">←</button>
                <span class="chat-title" id="chatTitle"></span>
                <span class="chat-subtitle" id="chatSubtitle"></span>
                <span class="typing-indicator" id="typingIndicator" style="display:none;"></span>
                <div class="header-actions">
                    <button id="headerSearchBtn" onclick="showSearchMsg()" title="搜索记录">🔍</button>
                    <button id="headerInfoBtn" onclick="showChatInfo()" title="详情">ℹ️</button>
                </div>
            </div>
            <div id="pinnedArea" class="pinned-msg" style="display:none;" onclick="unpinMessage()"></div>
            <div class="chat-messages" id="chatMessages" style="display:none;"></div>
            <div class="chat-input" id="chatInput" style="display:none;">
                <div class="reply-preview" id="replyPreview">
                    <span id="replyText"></span>
                    <button class="reply-close" onclick="cancelReply()">×</button>
                </div>
                <div class="input-toolbar" style="position:relative;">
                    <button title="表情" onclick="toggleEmoji()">😊</button>
                    <button title="图片" onclick="document.getElementById('imageInput').click()">🖼️</button>
                    <button title="文件" onclick="document.getElementById('fileInput').click()">📎</button>
                    <button title="@提及" id="mentionBtn" onclick="toggleMention()" style="display:none;">@</button>
                    <div class="emoji-panel" id="emojiPanel">
                        <div class="emoji-grid" id="emojiGrid"></div>
                    </div>
                    <div class="mention-panel" id="mentionPanel"></div>
                </div>
                <div class="input-box">
                    <textarea id="msgText" placeholder="输入消息..." onkeydown="handleKey(event)" oninput="autoResize(this)"></textarea>
                    <button class="send-btn" id="sendBtn" onclick="sendMessage()">发送</button>
                </div>
            </div>
        </div>
    </div>

    <input type="file" id="imageInput" accept="image/*" onchange="sendImage(this)">
    <input type="file" id="fileInput" onchange="sendFile(this)">

    <!-- 右键菜单 -->
    <div class="context-menu" id="contextMenu">
        <button onclick="contextAction('copy')">📋 复制</button>
        <button onclick="contextAction('reply')">↩️ 引用回复</button>
        <button onclick="contextAction('pin')">📌 置顶</button>
        <div class="sep" id="contextSep"></div>
        <button class="danger" onclick="contextAction('recall')" id="contextRecall">🗑️ 撤回</button>
    </div>

    <!-- 图片预览 -->
    <div class="image-preview-overlay" id="imagePreview" onclick="this.classList.remove('show')">
        <img id="previewImg" src="">
    </div>

    <!-- 个人信息弹窗 -->
    <div class="modal-overlay" id="profileModal">
        <div class="modal">
            <h2>👤 我的信息</h2>
            <div style="text-align:center; margin-bottom:16px;">
                <div style="font-size:56px; margin-bottom:8px;" id="profileAvatarDisplay"><?= htmlspecialchars($user['avatar']) ?></div>
                <div style="font-size:20px; font-weight:600;" id="profileNicknameDisplay"><?= htmlspecialchars($user['nickname']) ?></div>
                <div style="font-size:13px; color:var(--text-muted); margin-top:4px;" id="profileSigDisplay"><?= htmlspecialchars($user['signature'] ?? '') ?></div>
            </div>
            <div style="background:var(--bg-secondary); border-radius:10px; padding:14px; margin-bottom:12px;">
                <div style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid var(--border);">
                    <span style="color:var(--text-muted);">用户ID</span>
                    <span><?= $user['id'] ?></span>
                </div>
                <div style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid var(--border);">
                    <span style="color:var(--text-muted);">用户名</span>
                    <span><?= htmlspecialchars($user['username']) ?></span>
                </div>
                <div style="display:flex; justify-content:space-between; padding:8px 0;">
                    <span style="color:var(--text-muted);">注册时间</span>
                    <span><?= $user['created_at'] ?></span>
                </div>
            </div>
            <div class="modal-btns">
                <button class="btn-primary" onclick="showEditProfile()">✏️ 编辑资料</button>
                <button class="btn-cancel" onclick="closeModal('profileModal')">关闭</button>
            </div>
        </div>
    </div>

    <!-- 编辑资料弹窗 -->
    <div class="modal-overlay" id="editProfileModal">
        <div class="modal">
            <h2>✏️ 编辑资料</h2>
            <label style="font-size:13px;color:var(--text-muted);margin-bottom:6px;display:block;">选择头像</label>
            <div class="avatar-picker" id="avatarPicker"></div>
            <label style="font-size:13px;color:var(--text-muted);margin-bottom:6px;display:block;">昵称</label>
            <input type="text" id="editNickname" value="<?= htmlspecialchars($user['nickname']) ?>" maxlength="20">
            <label style="font-size:13px;color:var(--text-muted);margin-bottom:6px;display:block;">签名</label>
            <input type="text" id="editSignature" value="<?= htmlspecialchars($user['signature'] ?? '') ?>" maxlength="50" placeholder="写点什么...">
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('editProfileModal')">取消</button>
                <button class="btn-primary" onclick="saveProfile()">保存</button>
            </div>
        </div>
    </div>

    <!-- 添加好友弹窗 -->
    <div class="modal-overlay" id="addFriendModal">
        <div class="modal">
            <h2>🔍 添加好友</h2>
            <input type="text" id="searchUser" placeholder="输入用户名搜索" onkeydown="if(event.key==='Enter')searchUsers()">
            <div id="searchResults"></div>
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('addFriendModal')">关闭</button>
                <button class="btn-primary" onclick="searchUsers()">搜索</button>
            </div>
            <hr style="margin:16px 0;border:none;border-top:1px solid var(--border);">
            <h2>🔎 搜索加入群聊</h2>
            <input type="text" id="searchGroupInput" placeholder="输入群名称搜索" onkeydown="if(event.key==='Enter')searchGroups()">
            <div id="searchGroupResults"></div>
            <div class="modal-btns" style="margin-bottom:0;">
                <button class="btn-primary" onclick="searchGroups()">搜索群聊</button>
            </div>
            <hr style="margin:16px 0;border:none;border-top:1px solid var(--border);">
            <h2>👥 创建群聊</h2>
            <input type="text" id="groupName" placeholder="群名称" maxlength="20">
            <div id="groupMemberSelect" style="max-height:200px;overflow-y:auto;margin-bottom:10px;">
                <?php foreach ($friends as $f): ?>
                <label style="display:flex;align-items:center;gap:8px;padding:8px;border-radius:8px;cursor:pointer;" onmouseover="this.style.background='var(--bg-hover)'" onmouseout="this.style.background=''">
                    <input type="checkbox" name="groupMembers" value="<?= $f['id'] ?>" style="width:18px;height:18px;">
                    <span style="font-size:18px;"><?= htmlspecialchars($f['avatar']) ?></span>
                    <span><?= htmlspecialchars($f['nickname']) ?></span>
                </label>
                <?php endforeach; ?>
                <?php if (empty($friends)): ?>
                <div style="text-align:center;padding:12px;color:var(--text-muted);">请先添加好友</div>
                <?php endif; ?>
            </div>
            <button class="btn-primary" style="width:100%;padding:12px;border:none;border-radius:8px;font-size:14px;cursor:pointer;" onclick="createGroup()">创建群聊</button>
        </div>
    </div>

    <!-- 好友请求弹窗 -->
    <div class="modal-overlay" id="requestModal">
        <div class="modal">
            <h2>📋 新好友请求</h2>
            <div id="requestList">
                <?php foreach ($requests as $r): ?>
                <div class="request-item" id="req-<?= $r['id'] ?>">
                    <div style="width:40px;height:40px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:20px;background:var(--bg-active);"><?= htmlspecialchars($r['avatar']) ?></div>
                    <div style="flex:1;min-width:0;">
                        <div style="font-weight:500;"><?= htmlspecialchars($r['nickname']) ?></div>
                        <div style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars($r['message'] ?: '请求加你为好友') ?></div>
                    </div>
                    <div class="req-btns">
                        <button class="btn-accept" onclick="handleRequest(<?= $r['id'] ?>, 1)">同意</button>
                        <button class="btn-reject" onclick="handleRequest(<?= $r['id'] ?>, 2)">拒绝</button>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($requests)): ?>
                <div style="text-align:center; padding:20px; color:var(--text-faint);">暂无新请求</div>
                <?php endif; ?>
            </div>
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('requestModal')">关闭</button>
            </div>
        </div>
    </div>

    <!-- 群信息弹窗 -->
    <div class="modal-overlay" id="groupInfoModal">
        <div class="modal">
            <h2 id="groupInfoTitle">👥 群信息</h2>
            <div id="groupNotice" style="background:var(--bg-secondary);border-radius:8px;padding:10px;margin-bottom:12px;font-size:13px;color:var(--text-secondary);display:none;"></div>
            <div style="margin-bottom:12px;">
                <div style="font-size:13px;color:var(--text-muted);margin-bottom:8px;">群公告</div>
                <textarea id="groupNoticeInput" rows="2" placeholder="设置群公告..." style="margin-bottom:8px;"></textarea>
                <button class="btn-primary" style="padding:8px 16px;border:none;border-radius:6px;font-size:13px;cursor:pointer;" onclick="setGroupNotice()">设置公告</button>
            </div>
            <div style="font-size:13px;color:var(--text-muted);margin-bottom:8px;">成员列表</div>
            <div class="member-list" id="memberList"></div>
            <div class="modal-btns" id="groupInfoActions"></div>
        </div>
    </div>

    <!-- 群聊加入申请弹窗 -->
    <div class="modal-overlay" id="joinRequestModal">
        <div class="modal">
            <h2>📋 加入申请</h2>
            <div id="joinRequestList"></div>
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('joinRequestModal')">关闭</button>
            </div>
        </div>
    </div>

    <!-- 成员资料弹窗 -->
    <div class="modal-overlay" id="memberProfileModal">
        <div class="modal" style="text-align:center;">
            <div id="memberProfileAvatar" style="font-size:48px;margin:10px 0;"></div>
            <div id="memberProfileName" style="font-size:18px;font-weight:600;margin-bottom:4px;"></div>
            <div id="memberProfileRole" style="font-size:12px;margin-bottom:8px;"></div>
            <div id="memberProfileSignature" style="font-size:13px;color:var(--text-secondary);margin-bottom:12px;"></div>
            <div id="memberProfileInfo" style="font-size:12px;color:var(--text-muted);margin-bottom:16px;"></div>
            <div id="memberProfileActions" style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;"></div>
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('memberProfileModal')">关闭</button>
            </div>
        </div>
    </div>

    <!-- 邀请成员弹窗 -->
    <div class="modal-overlay" id="inviteMemberModal">
        <div class="modal">
            <h2>➕ 邀请成员</h2>
            <div id="inviteFriendsList" style="max-height:300px;overflow-y:auto;"></div>
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('inviteMemberModal')">关闭</button>
            </div>
        </div>
    </div>

    <!-- 搜索聊天记录弹窗 -->
    <div class="modal-overlay" id="searchMsgModal">
        <div class="modal">
            <h2>🔍 搜索聊天记录</h2>
            <input type="text" id="searchMsgInput" placeholder="输入关键词..." onkeydown="if(event.key==='Enter')searchMessages()">
            <div id="searchMsgResults" style="max-height:300px;overflow-y:auto;"></div>
            <div class="modal-btns">
                <button class="btn-cancel" onclick="closeModal('searchMsgModal')">关闭</button>
                <button class="btn-primary" onclick="searchMessages()">搜索</button>
            </div>
        </div>
    </div>

    <script>
    const myId = <?= $user['id'] ?>;
    const myAvatar = <?= json_encode($user['avatar']) ?>;
    let currentChat = null; // {type:'friend'|'group', id, name, avatar, status}
    let pollTimer = null;
    let lastMsgCount = 0;
    let blinkTimer = null;
    let originalTitle = document.title;
    let isBlinking = false;
    let replyTo = null; // {id, content, sender_name}
    let contextMsg = null; // 当前右键的消息数据
    let longPressTimer = null;
    const myAvatarOptions = ['😀','😎','🤠','👻','🦊','🐱','🐶','🦁','🐼','🐸','🦋','🌸','⭐','🔥','💎','🎮','🎯','🚀','🎸','🏀'];

    // ========== 初始化 ==========
    document.addEventListener('DOMContentLoaded', () => {
        initEmoji();
        initAvatarPicker();
        initTabs();
    });

    // ========== Emoji ==========
    const emojis = ['😀','😃','😄','😁','😆','😅','🤣','😂','🙂','😊','😇','🥰','😍','🤩','😘','😗','😚','😙','🥲','😋','😛','😜','🤪','😝','🤑','🤗','🤭','🤫','🤔','🫡','🤐','🤨','😐','😑','😶','🫥','😏','😒','🙄','😬','🤥','😌','😔','😪','🤤','😴','😷','🤒','🤕','🤢','🤮','🥵','🥶','🥴','😵','🤯','🤠','🥳','🥸','😎','🤓','🧐','😕','🫤','😟','🙁','😮','😯','😲','😳','🥺','🥹','😦','😧','😨','😰','😥','😢','😭','😱','😖','😣','😞','😓','😩','😫','🥱','😤','😡','😠','🤬','😈','👿','💀','☠️','💩','🤡','👹','👺','👻','👽','👾','🤖','🎃','😺','😸','😹','😻','😼','😽','🙀','😿','😾','❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔','❤️‍🔥','❤️‍🩹','❣️','💕','💞','💓','💗','💖','💘','💝','💟','☮️','✝️','☪️','🕉️','☸️','✡️','🔯','🕎','☯️','☦️','🛐','⛎','♈','♉','♊','♋','♌','♍','♎','♏','♐','♑','♒','♓','🆔','⚛️','🉑','☢️','☣️','📴','📳','🈶','🈚','🈸','🈺','🈷️','✴️','🆚','💮','🉐','㊙️','㊗️','🈴','🈵','🈹','🈲','🅰️','🅱️','🆎','🆑','🅾️','🆘','❌','⭕','🛑','⛔','📛','🚫','💯','💢','♨️','🚷','🚯','🚳','🚱','🔞','📵','🚭','❗','❕','❓','❔','‼️','⁉️','🔅','🔆','〽️','⚠️','🚸','🔱','⚜️','🔰','♻️','✅','🈯','💹','❇️','✳️','❎','🌐','💠','Ⓜ️','🌀','💤','🏧','🚾','♿','🅿️','🛗','🈳','🈂️','🛂','🛃','🛄','🛅','🚹','🚺','🚼','⚧️','🚻','🚮','🎦','📶','🈁','🔣','ℹ️','🔤','🔡','🔠','🆖','🆗','🆙','🆒','🆕','🆓','0️⃣','1️⃣','2️⃣','3️⃣','4️⃣','5️⃣','6️⃣','7️⃣','8️⃣','9️⃣','🔟','🔢','#️⃣','*️⃣','⏏️','▶️','⏸️','⏯️','⏹️','⏺️','⏭️','⏮️','⏩','⏪','⏫','⏬','◀️','🔼','🔽','➡️','⬅️','⬆️','⬇️','↗️','↘️','↙️','↖️','↕️','↔️','↪️','↩️','⤴️','⤵️','🔀','🔁','🔂','🔄','🔃','🎵','🎶','➕','➖','➗','✖️','🟰','♾️','💲','💱','™️','©️','®️','〰️','➰','➿','🔚','🔙','🔛','🔝','🔜','✔️','☑️','🔘','🔴','🟠','🟡','🟢','🔵','🟣','⚫','⚪','🟤','🔺','🔻','🔸','🔹','🔶','🔷','🔳','🔲','▪️','▫️','◾','◽','◼️','◻️','🟥','🟧','🟨','🟩','🟦','🟪','⬛','⬜','🟫','🔈','🔇','🔉','🔊','🔔','🔕','📣','📢','💬','💭','🗯️','♠️','♣️','♥️','♦️','🃏','🎴','🀄','🕐','🕑','🕒','🕓','🕔','🕕','🕖','🕗','🕘','🕙','🕚','🕛','🕜','🕝','🕞','🕟','🕠','🕡','🕢','🕣','🕤','🕥','🕦','🕧'];

    function initEmoji() {
        const grid = document.getElementById('emojiGrid');
        grid.innerHTML = emojis.map(e => `<button onclick="insertEmoji('${e}')">${e}</button>`).join('');
    }

    function toggleEmoji() {
        document.getElementById('emojiPanel').classList.toggle('show');
        document.getElementById('mentionPanel').classList.remove('show');
    }

    function insertEmoji(emoji) {
        const ta = document.getElementById('msgText');
        const start = ta.selectionStart;
        ta.value = ta.value.slice(0, start) + emoji + ta.value.slice(ta.selectionEnd);
        ta.selectionStart = ta.selectionEnd = start + emoji.length;
        ta.focus();
        document.getElementById('emojiPanel').classList.remove('show');
    }
    
    // ========== @提及功能 ==========
    let groupMembers = [];
    
    function toggleMention() {
        const panel = document.getElementById('mentionPanel');
        if (panel.classList.contains('show')) {
            panel.classList.remove('show');
        } else {
            loadGroupMembers();
            panel.classList.add('show');
        }
    }
    
    function loadGroupMembers() {
        if (!currentChat || currentChat.type !== 'group') return;
        fetch(`api.php?action=group_info&group_id=${currentChat.id}`)
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    groupMembers = data.members || [];
                    renderMentionList(groupMembers);
                }
            });
    }
    
    function renderMentionList(members) {
        const panel = document.getElementById('mentionPanel');
        panel.innerHTML = members.map(m => `
            <div class="mention-item" onclick="insertMention('${escapeHtml(m.nickname)}', ${m.id})">
                <div class="mention-avatar">${escapeHtml(m.avatar || '👤')}</div>
                <div class="mention-name">${escapeHtml(m.nickname)}</div>
            </div>
        `).join('');
    }
    
    function insertMention(name, userId) {
        const ta = document.getElementById('msgText');
        const start = ta.selectionStart;
        const before = ta.value.slice(0, start);
        const after = ta.value.slice(ta.selectionEnd);
        
        // 查找是否有@符号
        const atIndex = before.lastIndexOf('@');
        if (atIndex >= 0) {
            ta.value = before.slice(0, atIndex) + `@${name} ` + after;
        } else {
            ta.value = before + `@${name} ` + after;
        }
        
        ta.focus();
        document.getElementById('mentionPanel').classList.remove('show');
        
        // 保存@的用户ID用于发送
        if (!ta.dataset.mentions) ta.dataset.mentions = '{}';
        const mentions = JSON.parse(ta.dataset.mentions);
        mentions[name] = userId;
        ta.dataset.mentions = JSON.stringify(mentions);
    }
    
    // 检测输入@时自动弹出面板
    document.getElementById('msgText').addEventListener('input', function(e) {
        if (currentChat && currentChat.type === 'group') {
            const val = this.value;
            const cursorPos = this.selectionStart;
            const textBefore = val.slice(0, cursorPos);
            const atIndex = textBefore.lastIndexOf('@');
            
            if (atIndex >= 0 && atIndex === cursorPos - 1) {
                // 刚输入@，显示面板
                loadGroupMembers();
                document.getElementById('mentionPanel').classList.add('show');
            } else if (atIndex >= 0) {
                // 输入@后面有文字，过滤成员
                const query = textBefore.slice(atIndex + 1).toLowerCase();
                const filtered = groupMembers.filter(m => 
                    m.nickname.toLowerCase().includes(query)
                );
                renderMentionList(filtered);
            }
        }
    });

    // ========== 头像选择器 ==========
    function initAvatarPicker() {
        const picker = document.getElementById('avatarPicker');
        picker.innerHTML = myAvatarOptions.map(a =>
            `<button onclick="selectAvatar(this,'${a}')" class="${a === <?= json_encode($user['avatar']) ?> ? 'selected' : ''}">${a}</button>`
        ).join('');
    }

    let selectedAvatar = <?= json_encode($user['avatar']) ?>;
    function selectAvatar(el, avatar) {
        document.querySelectorAll('.avatar-picker button').forEach(b => b.classList.remove('selected'));
        el.classList.add('selected');
        selectedAvatar = avatar;
    }

    // ========== Tab切换 ==========
    let currentTab = 'chats';
    function switchTab(tab) {
        currentTab = tab;
        document.querySelectorAll('.contact-tabs button').forEach((b, i) => {
            b.classList.toggle('active', ['chats','friends','groups'][i] === tab);
        });
        document.querySelectorAll('.contact-item').forEach(item => {
            if (tab === 'chats') {
                // 显示所有有聊天的（好友+群）
                item.style.display = '';
            } else if (tab === 'friends') {
                item.style.display = item.classList.contains('friend-item') ? '' : 'none';
            } else if (tab === 'groups') {
                item.style.display = item.classList.contains('group-item') ? '' : 'none';
            }
        });
    }

    function initTabs() { switchTab('chats'); }

    // ========== 移动端返回 ==========
    function goBack() {
        document.getElementById('contactPanel').classList.remove('hidden');
        document.getElementById('chatHeader').style.display = 'none';
        document.getElementById('chatMessages').style.display = 'none';
        document.getElementById('chatInput').style.display = 'none';
        document.getElementById('emptyState').style.display = 'flex';
        currentChat = null;
        if (pollTimer) clearInterval(pollTimer);
        document.querySelectorAll('.contact-item').forEach(i => i.classList.remove('active'));
    }

    // ========== 通知 ==========
    function playNotifySound() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            [800, 1000].forEach((freq, i) => {
                setTimeout(() => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.connect(gain); gain.connect(ctx.destination);
                    osc.frequency.value = freq; osc.type = 'sine';
                    gain.gain.setValueAtTime(0.3, ctx.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.3);
                    osc.start(ctx.currentTime); osc.stop(ctx.currentTime + 0.3);
                }, i * 200);
            });
        } catch(e) {}
    }

    function startBlink() {
        if (isBlinking) return;
        isBlinking = true;
        blinkTimer = setInterval(() => {
            document.title = document.title === originalTitle ? '🔔 新消息！' : originalTitle;
        }, 800);
    }

    function stopBlink() {
        isBlinking = false;
        if (blinkTimer) clearInterval(blinkTimer);
        document.title = originalTitle;
    }
    window.addEventListener('focus', stopBlink);

    // ========== 未读检查 ==========
    function checkUnread() {
        fetch('api.php?action=unread')
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                let hasUnread = false;
                // 好友未读
                (data.friends || []).forEach(f => {
                    const item = document.querySelector(`.contact-item[data-type="friend"][data-id="${f.id}"]`);
                    if (!item) return;
                    let badge = item.querySelector('.unread');
                    if (f.unread > 0) {
                        hasUnread = true;
                        if (!badge) { badge = document.createElement('div'); badge.className = 'unread'; item.appendChild(badge); }
                        badge.textContent = f.unread;
                    } else if (badge) { badge.remove(); }
                });
                // 群未读
                (data.groups || []).forEach(g => {
                    const item = document.querySelector(`.contact-item[data-type="group"][data-id="${g.id}"]`);
                    if (!item) return;
                    let badge = item.querySelector('.unread');
                    if (g.unread > 0) {
                        hasUnread = true;
                        if (!badge) { badge = document.createElement('div'); badge.className = 'unread'; item.appendChild(badge); }
                        badge.textContent = g.unread;
                    } else if (badge) { badge.remove(); }
                });
                if (hasUnread && !document.hasFocus()) { playNotifySound(); startBlink(); }
            }).catch(()=>{});
    }
    setInterval(checkUnread, 3000);
    
    // ========== 正在输入提示 ==========
    let typingTimer = null;
    
    function sendTypingStatus(isTyping) {
        if (!currentChat) return;
        fetch('api.php?action=typing', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                chat_type: currentChat.type,
                chat_id: currentChat.id,
                is_typing: isTyping ? 1 : 0
            })
        });
    }
    
    function checkTypingStatus() {
        if (!currentChat) return;
        fetch(`api.php?action=check_typing&chat_type=${currentChat.type}&chat_id=${currentChat.id}`)
            .then(r => r.json())
            .then(data => {
                const indicator = document.getElementById('typingIndicator');
                if (data.success && data.typing && data.typing.length > 0) {
                    indicator.textContent = `${data.typing.join(', ')} 正在输入...`;
                    indicator.style.display = 'inline';
                } else {
                    indicator.style.display = 'none';
                }
            });
    }
    setInterval(checkTypingStatus, 2000);
    
    // 监听输入事件
    document.getElementById('msgText').addEventListener('input', function() {
        sendTypingStatus(true);
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => sendTypingStatus(false), 3000);
    });

    // ========== 面板切换 ==========
    function showPanel(panel) {
        document.querySelectorAll('.sidebar .nav-btn').forEach(b => b.classList.remove('active'));
        if (panel === 'chat') {
            document.getElementById('navChat').classList.add('active');
        } else if (panel === 'contacts') {
            document.getElementById('navContacts').classList.add('active');
            document.getElementById('requestModal').classList.add('show');
        }
    }

    // ========== 搜索联系人 ==========
    function filterContacts() {
        const q = document.getElementById('searchInput').value.toLowerCase();
        document.querySelectorAll('.contact-item').forEach(item => {
            if (currentTab === 'friends' && !item.classList.contains('friend-item')) return;
            if (currentTab === 'groups' && !item.classList.contains('group-item')) return;
            const name = (item.dataset.name || '').toLowerCase();
            item.style.display = name.includes(q) ? '' : 'none';
        });
    }

    // ========== 选择聊天 ==========
    function selectChat(type, id, name, avatar, status) {
        currentChat = { type, id, name, avatar, status: status || 0 };
        document.querySelectorAll('.contact-item').forEach(i => i.classList.remove('active'));
        const item = document.querySelector(`.contact-item[data-type="${type}"][data-id="${id}"]`);
        if (item) item.classList.add('active');

        document.getElementById('emptyState').style.display = 'none';
        document.getElementById('chatHeader').style.display = 'flex';
        document.getElementById('chatMessages').style.display = 'flex';
        document.getElementById('chatInput').style.display = 'block';
        document.getElementById('chatTitle').textContent = name;
        document.getElementById('chatSubtitle').textContent = type === 'friend' ? (status ? '🟢 在线' : '⚫ 离线') : '群聊';
        
        // 显示/隐藏@提及按钮
        document.getElementById('mentionBtn').style.display = type === 'group' ? '' : 'none';
        
        // 清空@提及数据
        const textarea = document.getElementById('msgText');
        textarea.dataset.mentions = '{}';

        // 移动端隐藏列表
        if (window.innerWidth <= 768) {
            document.getElementById('contactPanel').classList.add('hidden');
        }

        // 移除未读
        const badge = item?.querySelector('.unread');
        if (badge) badge.remove();

        cancelReply();
        loadMessages();
        loadPinnedMessage();
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(loadMessages, 2000);
        document.getElementById('msgText').focus();
    }

    // ========== 加载消息 ==========
    let lastMsgIds = '';
    
    function loadMessages() {
        if (!currentChat) return;
        const url = currentChat.type === 'friend'
            ? `api.php?action=messages&friend_id=${currentChat.id}`
            : `api.php?action=group_messages&group_id=${currentChat.id}`;

        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                const msgs = data.messages || [];
                const container = document.getElementById('chatMessages');
                
                // 检查消息是否有变化
                const currentIds = msgs.map(m => `${m.id}_${m.is_recalled}_${m.is_read}`).join(',');
                if (currentIds === lastMsgIds) return; // 没变化不更新
                lastMsgIds = currentIds;
                
                const wasAtBottom = container.scrollHeight - container.scrollTop <= container.clientHeight + 80;

                if (lastMsgCount > 0 && msgs.length > lastMsgCount && !document.hasFocus()) {
                    playNotifySound();
                    startBlink();
                }
                lastMsgCount = msgs.length;

                container.innerHTML = msgs.map(m => renderMessage(m)).join('');

                if (wasAtBottom) container.scrollTop = container.scrollHeight;
                // 绑定右键和长按
                bindMsgEvents();
            }).catch(()=>{});
    }

    function renderMessage(m) {
        const isMine = m.sender_id == myId;
        const time = new Date(m.created_at).toLocaleTimeString('zh-CN', {hour:'2-digit', minute:'2-digit'});
        const avatar = isMine ? myAvatar : (currentChat.type === 'group' ? (m.sender_avatar || '👤') : currentChat.avatar);
        const senderName = currentChat.type === 'group' && !isMine ? `<div style="font-size:12px;color:var(--text-muted);margin-bottom:2px;">${escapeHtml(m.sender_name || '用户')}</div>` : '';

        // 撤回的消息
        if (m.is_recalled) {
            return `<div class="msg-system"><span>${isMine ? '你' : escapeHtml(m.sender_name || '对方')}撤回了一条消息</span></div>`;
        }

        let content = '';
        if (m.image_url) {
            content = `<img class="msg-image" src="${escapeHtml(m.image_url)}" onclick="previewImage('${escapeHtml(m.image_url)}')" loading="lazy">`;
        } else if (m.msg_type == 2 && m.file_url) {
            // 文件消息
            const fileSize = m.file_size ? formatFileSize(m.file_size) : '';
            const fileName = m.file_name || '文件';
            content = `<div class="file-msg" onclick="window.open('${escapeHtml(m.file_url)}')" style="display:flex;align-items:center;gap:10px;padding:8px;background:rgba(0,0,0,0.05);border-radius:8px;cursor:pointer;">
                <span style="font-size:32px;">📄</span>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:14px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(fileName)}</div>
                    <div style="font-size:12px;color:var(--text-muted);">${fileSize}</div>
                </div>
                <span style="font-size:20px;">⬇️</span>
            </div>`;
        } else {
            // 处理@提及高亮
            let text = escapeHtml(m.content);
            if (m.mentions) {
                const mentions = typeof m.mentions === 'string' ? JSON.parse(m.mentions) : m.mentions;
                if (Array.isArray(mentions)) {
                    mentions.forEach(userId => {
                        text = text.replace(/@([\u4e00-\u9fa5a-zA-Z0-9_]+)/g, '<span class="mention">@$1</span>');
                    });
                }
            }
            content = text;
        }
        
        function formatFileSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        // 引用回复
        let replyHtml = '';
        if (m.reply_id && m.reply_content) {
            replyHtml = `<div class="reply-quote" title="${escapeHtml(m.reply_content)}">${escapeHtml(m.reply_name || '消息')}: ${escapeHtml(m.reply_content.substring(0, 40))}</div>`;
        }

        // 已读状态
        let readHtml = '';
        if (isMine && currentChat.type === 'friend') {
            const readClass = m.is_read ? 'read' : 'unread';
            const readIcon = m.is_read ? '✓✓' : '✓';
            readHtml = `<span class="msg-read-status ${readClass}">${readIcon}</span>`;
        } else if (isMine && currentChat.type === 'group') {
            const readCount = m.read_count || 0;
            const totalMembers = m.total_members || 1;
            if (readCount > 0) {
                readHtml = `<span class="msg-read-status read">✓✓ ${readCount}人已读</span>`;
            } else {
                readHtml = `<span class="msg-read-status unread">✓ 已发送</span>`;
            }
        }

        // 表情回应
        let reactionsHtml = '';
        if (m.reactions && Object.keys(m.reactions).length > 0) {
            reactionsHtml = `<div class="msg-reactions">`;
            for (const [emoji, users] of Object.entries(m.reactions)) {
                const isMyReaction = users.includes(myId);
                reactionsHtml += `<div class="reaction ${isMyReaction ? 'mine' : ''}" onclick="toggleReaction(${m.id}, '${emoji}')">
                    <span class="emoji">${emoji}</span>
                    <span class="count">${users.length}</span>
                </div>`;
            }
            reactionsHtml += `</div>`;
        }

        return `
            <div class="msg-row ${isMine ? 'mine' : ''}" data-msg-id="${m.id}" data-sender-id="${m.sender_id}" data-content="${escapeAttr(m.content || '')}" data-sender-name="${escapeAttr(m.sender_name || '')}" data-created="${m.created_at}">
                <div class="msg-avatar">${escapeHtml(avatar)}</div>
                <div class="bubble-wrap">
                    ${senderName}
                    ${replyHtml}
                    <div class="bubble" style="position:relative;">
                        ${content}
                        <div class="reaction-btn" onclick="event.stopPropagation();showReactionPicker(this)">😊</div>
                        <div class="reaction-picker" onclick="event.stopPropagation()">
                            <button onclick="addReaction(${m.id},'👍')">👍</button>
                            <button onclick="addReaction(${m.id},'❤️')">❤️</button>
                            <button onclick="addReaction(${m.id},'😂')">😂</button>
                            <button onclick="addReaction(${m.id},'😮')">😮</button>
                            <button onclick="addReaction(${m.id},'😢')">😢</button>
                            <button onclick="addReaction(${m.id},'😡')">😡</button>
                        </div>
                    </div>
                    ${reactionsHtml}
                    <div class="msg-time">${time} ${readHtml}</div>
                </div>
            </div>`;
    }
    
    // 显示反应选择器
    function showReactionPicker(btn) {
        document.querySelectorAll('.reaction-picker').forEach(p => p.classList.remove('show'));
        btn.nextElementSibling.classList.add('show');
    }
    
    // 添加反应
    function addReaction(msgId, emoji) {
        const url = currentChat.type === 'friend' ? 'api.php?action=add_reaction' : 'api.php?action=add_group_reaction';
        fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ msg_id: msgId, emoji })
        }).then(r => r.json()).then(data => {
            if (data.success) loadMessages();
        });
        document.querySelectorAll('.reaction-picker').forEach(p => p.classList.remove('show'));
    }
    
    // 切换反应
    function toggleReaction(msgId, emoji) {
        addReaction(msgId, emoji);
    }

    // ========== 消息事件绑定 ==========
    function bindMsgEvents() {
        document.querySelectorAll('.msg-row').forEach(row => {
            // 右键菜单
            row.addEventListener('contextmenu', e => {
                e.preventDefault();
                showContextMenu(e.clientX, e.clientY, row);
            });
            // 移动端长按
            row.addEventListener('touchstart', e => {
                longPressTimer = setTimeout(() => {
                    const touch = e.touches[0];
                    showContextMenu(touch.clientX, touch.clientY, row);
                }, 600);
            });
            row.addEventListener('touchend', () => { clearTimeout(longPressTimer); });
            row.addEventListener('touchmove', () => { clearTimeout(longPressTimer); });
        });
    }
    
    // ========== 置顶消息 ==========
    let pinnedMsg = null;
    
    function loadPinnedMessage() {
        if (!currentChat) return;
        const url = currentChat.type === 'friend' 
            ? `api.php?action=get_pinned&friend_id=${currentChat.id}`
            : `api.php?action=get_pinned_group&group_id=${currentChat.id}`;
        
        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (data.success && data.pinned) {
                    pinnedMsg = data.pinned;
                    renderPinnedMessage();
                } else {
                    pinnedMsg = null;
                    document.getElementById('pinnedArea').style.display = 'none';
                }
            });
    }
    
    function renderPinnedMessage() {
        const area = document.getElementById('pinnedArea');
        if (!pinnedMsg) {
            area.style.display = 'none';
            return;
        }
        area.style.display = 'block';
        area.innerHTML = `
            <div class="pin-label">📌 置顶消息</div>
            <div>${escapeHtml(pinnedMsg.content).substring(0, 100)}</div>
        `;
    }
    
    function pinMessage(msgId) {
        const url = currentChat.type === 'friend' ? 'api.php?action=pin_message' : 'api.php?action=pin_group_message';
        fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ msg_id: msgId })
        }).then(r => r.json()).then(data => {
            if (data.success) loadPinnedMessage();
        });
    }
    
    function unpinMessage() {
        const url = currentChat.type === 'friend' ? 'api.php?action=unpin_message' : 'api.php?action=unpin_group_message';
        const payload = currentChat.type === 'friend' 
            ? { friend_id: currentChat.id }
            : { group_id: currentChat.id };
        fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        }).then(r => r.json()).then(data => {
            if (data.success) {
                pinnedMsg = null;
                renderPinnedMessage();
            }
        });
    }
    
    // ========== 免打扰功能 ==========
    function toggleMute(chatType, chatId) {
        fetch('api.php?action=toggle_mute', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ type: chatType, id: chatId })
        }).then(r => r.json()).then(data => {
            if (data.success) location.reload();
        });
    }
    
    // ========== 好友分组 ==========
    function setFriendGroup(friendId, group) {
        fetch('api.php?action=set_friend_group', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ friend_id: friendId, group })
        }).then(r => r.json()).then(data => {
            if (data.success) location.reload();
        });
    }

    // ========== 右键菜单 ==========
    function showContextMenu(x, y, row) {
        contextMsg = {
            id: row.dataset.msgId,
            sender_id: row.dataset.senderId,
            content: row.dataset.content,
            sender_name: row.dataset.senderName,
            created: row.dataset.created
        };
        const menu = document.getElementById('contextMenu');
        const isMine = contextMsg.sender_id == myId;
        document.getElementById('contextRecall').style.display = isMine ? '' : 'none';
        document.getElementById('contextSep').style.display = isMine ? '' : 'none';

        // 2分钟内可撤回
        if (isMine) {
            const msgTime = new Date(contextMsg.created).getTime();
            const canRecall = (Date.now() - msgTime) < 2 * 60 * 1000;
            document.getElementById('contextRecall').disabled = !canRecall;
            document.getElementById('contextRecall').style.opacity = canRecall ? '1' : '0.4';
        }

        menu.style.left = Math.min(x, window.innerWidth - 160) + 'px';
        menu.style.top = Math.min(y, window.innerHeight - 180) + 'px';
        menu.classList.add('show');
    }

    function hideContextMenu() { document.getElementById('contextMenu').classList.remove('show'); }
    document.addEventListener('click', hideContextMenu);
    document.addEventListener('touchstart', e => { if (!e.target.closest('.context-menu')) hideContextMenu(); });

    function contextAction(action) {
        if (!contextMsg) return;
        hideContextMenu();
        if (action === 'copy') {
            navigator.clipboard?.writeText(contextMsg.content).then(() => {
                // 简单提示
            });
        } else if (action === 'reply') {
            startReply(contextMsg.id, contextMsg.content, contextMsg.sender_name);
        } else if (action === 'pin') {
            pinMessage(contextMsg.id);
        } else if (action === 'recall') {
            if (contextMsg.sender_id != myId) return;
            const msgTime = new Date(contextMsg.created).getTime();
            if (Date.now() - msgTime >= 2 * 60 * 1000) { alert('超过2分钟无法撤回'); return; }
            const url = currentChat.type === 'friend' ? 'api.php?action=recall' : 'api.php?action=recall_group';
            fetch(url, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ msg_id: contextMsg.id })
            }).then(r => r.json()).then(data => {
                if (data.success) loadMessages();
                else alert(data.message || '撤回失败');
            });
        }
    }

    // ========== 引用回复 ==========
    function startReply(msgId, content, senderName) {
        replyTo = { id: msgId, content, sender_name: senderName };
        const preview = document.getElementById('replyPreview');
        document.getElementById('replyText').textContent = `↩ ${senderName}: ${content.substring(0, 50)}`;
        preview.style.display = 'block';
        document.getElementById('msgText').focus();
    }

    function cancelReply() {
        replyTo = null;
        document.getElementById('replyPreview').style.display = 'none';
    }

    // ========== 发送消息 ==========
    function sendMessage() {
        if (!currentChat) return;
        const textarea = document.getElementById('msgText');
        const content = textarea.value.trim();
        if (!content) return;

        document.getElementById('sendBtn').disabled = true;
        const payload = { content };
        
        // 解析@提及
        const mentions = textarea.dataset.mentions ? JSON.parse(textarea.dataset.mentions) : {};
        const mentionIds = Object.values(mentions);
        if (mentionIds.length > 0) {
            payload.mentions = mentionIds;
        }
        
        if (currentChat.type === 'friend') {
            payload.receiver_id = currentChat.id;
            if (replyTo) payload.reply_id = replyTo.id;
        } else {
            payload.group_id = currentChat.id;
            if (replyTo) payload.reply_id = replyTo.id;
        }
        const url = currentChat.type === 'friend' ? 'api.php?action=send' : 'api.php?action=send_group_msg';

        fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        })
        .then(r => r.json())
        .then(data => {
            document.getElementById('sendBtn').disabled = false;
            if (data.success) {
                textarea.value = '';
                textarea.style.height = '44px';
                textarea.dataset.mentions = '{}';
                cancelReply();
                loadMessages();
            }
        }).catch(() => { document.getElementById('sendBtn').disabled = false; });
    }

    // ========== 发送图片 ==========
    function sendImage(input) {
        if (!currentChat || !input.files[0]) return;
        const formData = new FormData();
        formData.append('image', input.files[0]);
        if (currentChat.type === 'friend') {
            formData.append('receiver_id', currentChat.id);
        } else {
            formData.append('receiver_id', currentChat.id);
            formData.append('group_id', currentChat.id);
        }
        fetch('api.php?action=send_image', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) loadMessages();
                else alert(data.message || '发送失败');
            }).catch(() => alert('发送失败'));
        input.value = '';
    }
    
    // ========== 发送文件 ==========
    function sendFile(input) {
        if (!currentChat || !input.files[0]) return;
        const file = input.files[0];
        if (file.size > 20 * 1024 * 1024) {
            alert('文件大小不能超过20MB');
            input.value = '';
            return;
        }
        const formData = new FormData();
        formData.append('file', file);
        if (currentChat.type === 'friend') {
            formData.append('receiver_id', currentChat.id);
        } else {
            formData.append('receiver_id', currentChat.id);
            formData.append('group_id', currentChat.id);
        }
        fetch('api.php?action=send_file', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) loadMessages();
                else alert(data.message || '发送失败');
            }).catch(() => alert('发送失败'));
        input.value = '';
    }

    function previewImage(src) {
        document.getElementById('previewImg').src = src;
        document.getElementById('imagePreview').classList.add('show');
    }

    // ========== 键盘 ==========
    function handleKey(e) {
        if (e.ctrlKey && e.key === 'Enter') { e.preventDefault(); sendMessage(); }
    }

    function autoResize(el) {
        el.style.height = '44px';
        el.style.height = Math.min(el.scrollHeight, 120) + 'px';
    }

    // ========== 搜索用户 ==========
    function searchUsers() {
        const q = document.getElementById('searchUser').value.trim();
        if (!q) return;
        fetch(`api.php?action=search&q=${encodeURIComponent(q)}`)
            .then(r => r.json())
            .then(data => {
                const div = document.getElementById('searchResults');
                if (!data.users || data.users.length === 0) {
                    div.innerHTML = '<div style="text-align:center;padding:16px;color:var(--text-muted);">未找到用户</div>';
                    return;
                }
                div.innerHTML = data.users.map(u => `
                    <div class="search-result">
                        <div style="font-size:24px;">${escapeHtml(u.avatar)}</div>
                        <div style="flex:1;">
                            <div style="font-weight:500;">${escapeHtml(u.nickname)}</div>
                            <div style="font-size:12px;color:var(--text-muted);">${escapeHtml(u.username)}</div>
                        </div>
                        <button class="btn-add" onclick="sendFriendRequest(${u.id})">添加</button>
                    </div>
                `).join('');
            });
    }

    function sendFriendRequest(userId) {
        fetch('api.php?action=add_friend', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ friend_id: userId })
        })
        .then(r => r.json())
        .then(data => alert(data.message || (data.success ? '请求已发送' : '操作失败')));
    }

    // ========== 搜索群聊 ==========
    function searchGroups() {
        const q = document.getElementById('searchGroupInput').value.trim();
        if (!q) { alert('请输入群名称'); return; }
        const div = document.getElementById('searchGroupResults');
        div.innerHTML = '<div style="text-align:center;padding:16px;color:var(--text-muted);">搜索中...</div>';
        fetch(`api.php?action=search_groups&q=${encodeURIComponent(q)}`)
            .then(r => { if (!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
            .then(data => {
                if (!data.groups || data.groups.length === 0) {
                    div.innerHTML = '<div style="text-align:center;padding:16px;color:var(--text-muted);">未找到群聊</div>';
                    return;
                }
                div.innerHTML = data.groups.map(g => `
                    <div class="search-result">
                        <div style="font-size:24px;">${escapeHtml(g.avatar || '👥')}</div>
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:500;">${escapeHtml(g.name)}</div>
                            <div style="font-size:12px;color:var(--text-muted);">
                                ${g.description ? escapeHtml(g.description).substring(0, 30) + ' · ' : ''}${g.member_count}人
                            </div>
                        </div>
                        ${g.is_member > 0
                            ? '<span style="padding:8px 14px;font-size:13px;color:var(--text-muted);">已加入</span>'
                            : `<button class="btn-add" onclick="joinGroup(${g.id}, this)">申请加入</button>`}
                    </div>
                `).join('');
            })
            .catch(err => {
                div.innerHTML = `<div style="text-align:center;padding:16px;color:var(--danger);">搜索失败: ${err.message}</div>`;
            });
    }

    function joinGroup(groupId, btn) {
        const msg = prompt('请输入验证信息（可选）：', '请求加入群聊');
        if (msg === null) return;
        btn.disabled = true;
        btn.textContent = '发送中...';
        fetch('api.php?action=join_group', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ group_id: groupId, message: msg || '请求加入群聊' })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                btn.textContent = '已申请';
                btn.style.background = 'var(--success)';
            } else {
                alert(data.message || '申请失败');
                btn.disabled = false;
                btn.textContent = '申请加入';
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.textContent = '申请加入';
        });
    }

    // ========== 群聊加入申请审核 ==========
    function showGroupJoinRequests() {
        if (!currentChat || currentChat.type !== 'group') return;
        fetch(`api.php?action=group_join_requests&group_id=${currentChat.id}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) { alert(data.message || '无权限'); return; }
                const list = document.getElementById('joinRequestList');
                if (!data.requests || data.requests.length === 0) {
                    list.innerHTML = '<div style="text-align:center;padding:20px;color:var(--text-faint);">暂无申请</div>';
                } else {
                    list.innerHTML = data.requests.map(r => `
                        <div class="request-item" id="joinreq-${r.id}">
                            <div style="width:40px;height:40px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:20px;background:var(--bg-active);">${escapeHtml(r.avatar)}</div>
                            <div style="flex:1;min-width:0;">
                                <div style="font-weight:500;">${escapeHtml(r.nickname)}</div>
                                <div style="font-size:12px;color:var(--text-muted);">${escapeHtml(r.message || '请求加入群聊')}</div>
                            </div>
                            <div class="req-btns">
                                <button class="btn-accept" onclick="handleGroupJoin(${r.id}, 1)">同意</button>
                                <button class="btn-reject" onclick="handleGroupJoin(${r.id}, 2)">拒绝</button>
                            </div>
                        </div>
                    `).join('');
                }
                document.getElementById('joinRequestModal').classList.add('show');
            });
    }

    function handleGroupJoin(reqId, action) {
        fetch('api.php?action=handle_group_join', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ request_id: reqId, action })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById(`joinreq-${reqId}`)?.remove();
                const list = document.getElementById('joinRequestList');
                if (!list.children.length) {
                    list.innerHTML = '<div style="text-align:center;padding:20px;color:var(--text-faint);">暂无申请</div>';
                }
                if (action === 1) loadMessages();
            } else {
                alert(data.message || '操作失败');
            }
        });
    }

    // ========== 好友请求 ==========
    function handleRequest(reqId, action) {
        fetch('api.php?action=handle_request', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ request_id: reqId, action })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById(`req-${reqId}`)?.remove();
                if (action === 1) location.reload();
            }
        });
    }

    // ========== 创建群聊 ==========
    function createGroup() {
        const name = document.getElementById('groupName').value.trim();
        if (!name) { alert('请输入群名称'); return; }
        const members = Array.from(document.querySelectorAll('input[name="groupMembers"]:checked')).map(c => parseInt(c.value));
        if (members.length === 0) { alert('请选择至少一个成员'); return; }
        fetch('api.php?action=create_group', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ name, members })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) { location.reload(); }
            else alert(data.message || '创建失败');
        });
    }

    // ========== 群信息 ==========
    function showChatInfo() {
        if (!currentChat) return;
        if (currentChat.type === 'friend') {
            showProfile();
            return;
        }
        fetch(`api.php?action=group_info&group_id=${currentChat.id}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                document.getElementById('groupInfoTitle').textContent = `👥 ${currentChat.name}`;
                const noticeDiv = document.getElementById('groupNotice');
                if (data.group?.notice) {
                    noticeDiv.textContent = data.group.notice;
                    noticeDiv.style.display = 'block';
                } else {
                    noticeDiv.style.display = 'none';
                }
                document.getElementById('groupNoticeInput').value = data.group?.notice || '';
                window._groupData = data.group;
                window._groupMembers = data.members || [];
                const isOwner = data.group?.owner_id == myId;
                const myRole = (data.members || []).find(m => m.user_id == myId)?.role || 0;
                const list = document.getElementById('memberList');
                list.innerHTML = (data.members || []).map(m => `
                    <div class="member-item" style="cursor:pointer;" onclick="showMemberProfile(${m.user_id})">
                        <div class="member-avatar">${escapeHtml(m.avatar || '👤')}</div>
                        <div style="flex:1;">
                            <span style="font-size:14px;">${escapeHtml(m.nickname)}</span>
                            ${m.user_id == data.group?.owner_id ? '<span style="font-size:11px;color:var(--danger);margin-left:6px;">群主</span>' : m.role == 1 ? '<span style="font-size:11px;color:var(--accent);margin-left:6px;">管理员</span>' : ''}
                        </div>
                        ${myRole >= 1 && m.user_id != myId && m.role < myRole ? `<div style="display:flex;gap:4px;">${isOwner && m.role != 2 ? `<button onclick="event.stopPropagation();toggleAdmin(${m.user_id},${m.role})" style="padding:4px 10px;border:1px solid var(--accent);background:none;color:var(--accent);border-radius:4px;font-size:11px;cursor:pointer;">${m.role == 1 ? '取消管理' : '设管理'}</button>` : ''}<button onclick="event.stopPropagation();kickMember(${m.user_id},'${escapeHtml(m.nickname)}')" style="padding:4px 10px;border:1px solid var(--danger);background:none;color:var(--danger);border-radius:4px;font-size:11px;cursor:pointer;">踢出</button></div>` : ''}
                    </div>
                `).join('');
                // 底部按钮根据权限显示
                const actionsDiv = document.getElementById('groupInfoActions');
                let actionsHtml = '<button class="btn-cancel" onclick="closeModal(\'groupInfoModal\')">关闭</button>';
                if (myRole >= 1) {
                    actionsHtml += '<button style="flex:1;padding:12px;border:none;border-radius:8px;font-size:14px;cursor:pointer;background:var(--accent);color:#fff;" onclick="closeModal(\'groupInfoModal\');showInviteMember();">邀请成员</button>';
                    actionsHtml += '<button style="flex:1;padding:12px;border:none;border-radius:8px;font-size:14px;cursor:pointer;background:var(--accent);color:#fff;" onclick="closeModal(\'groupInfoModal\');showGroupJoinRequests();">加入申请</button>';
                }
                if (!isOwner) {
                    actionsHtml += '<button style="flex:1;padding:12px;border:none;border-radius:8px;font-size:14px;cursor:pointer;background:var(--danger);color:#fff;" onclick="leaveGroup()">退出群聊</button>';
                }
                actionsDiv.innerHTML = actionsHtml;
                document.getElementById('groupInfoModal').classList.add('show');
            });
    }

    function setGroupNotice() {
        if (!currentChat || currentChat.type !== 'group') return;
        const notice = document.getElementById('groupNoticeInput').value.trim();
        fetch('api.php?action=set_notice', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ group_id: currentChat.id, notice })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) alert('设置成功');
            else alert(data.message || '设置失败');
        });
    }

    function leaveGroup() {
        if (!currentChat || currentChat.type !== 'group') return;
        if (!confirm('确定退出群聊？')) return;
        fetch('api.php?action=leave_group', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ group_id: currentChat.id })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) location.reload();
            else alert(data.message || '操作失败');
        });
    }

    // ========== 成员资料 ==========
    function showMemberProfile(userId) {
        if (!currentChat || currentChat.type !== 'group') return;
        fetch(`api.php?action=member_profile&group_id=${currentChat.id}&user_id=${userId}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) { alert(data.message || '加载失败'); return; }
                const m = data.member;
                document.getElementById('memberProfileAvatar').textContent = m.avatar || '👤';
                document.getElementById('memberProfileName').textContent = m.nickname;
                const roleText = m.role == 2 ? '🔴 群主' : m.role == 1 ? '🔵 管理员' : '';
                document.getElementById('memberProfileRole').textContent = roleText;
                document.getElementById('memberProfileRole').style.color = m.role == 2 ? 'var(--danger)' : 'var(--accent)';
                document.getElementById('memberProfileSignature').textContent = m.signature || '';
                const statusText = m.status == 1 ? '🟢 在线' : '⚪ 离线';
                const joinedText = m.joined_at ? '加入: ' + m.joined_at : '';
                document.getElementById('memberProfileInfo').innerHTML = `${statusText}<br>${joinedText}`;
                // 操作按钮
                let actionsHtml = '';
                if (m.is_friend) {
                    actionsHtml += `<button class="btn-primary" style="padding:8px 16px;border:none;border-radius:6px;font-size:13px;cursor:pointer;" onclick="closeModal('memberProfileModal');startChat('friend',${m.id},'${escapeHtml(m.nickname)}','${escapeHtml(m.avatar || '👤')}')">发消息</button>`;
                }
                document.getElementById('memberProfileActions').innerHTML = actionsHtml;
                document.getElementById('memberProfileModal').classList.add('show');
            });
    }

    // ========== 踢出成员 ==========
    function kickMember(userId, nickname) {
        if (!confirm(`确定将 ${nickname} 踢出群聊？`)) return;
        fetch('api.php?action=kick_member', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ group_id: currentChat.id, user_id: userId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) { alert(data.message); showChatInfo(); }
            else alert(data.message || '操作失败');
        });
    }

    // ========== 设置/取消管理员 ==========
    function toggleAdmin(userId, isAdmin) {
        const action = isAdmin ? '取消管理员' : '设为管理员';
        if (!confirm(`确定${action}？`)) return;
        fetch('api.php?action=set_admin', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ group_id: currentChat.id, user_id: userId, is_admin: isAdmin ? 0 : 1 })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) { alert(data.message); showChatInfo(); }
            else alert(data.message || '操作失败');
        });
    }

    // ========== 邀请成员 ==========
    function showInviteMember() {
        if (!currentChat || currentChat.type !== 'group') return;
        // 获取好友列表（排除已在群中的）
        fetch(`api.php?action=group_info&group_id=${currentChat.id}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                const memberIds = (data.members || []).map(m => m.user_id);
                // 用左侧好友列表数据
                const friendItems = document.querySelectorAll('.friend-item');
                let html = '';
                friendItems.forEach(item => {
                    const fid = parseInt(item.dataset.id);
                    const fname = item.querySelector('.name')?.textContent || '';
                    const favatar = item.querySelector('.avatar')?.textContent || '👤';
                    if (memberIds.includes(fid)) {
                        html += `<div style="display:flex;align-items:center;gap:10px;padding:10px;border-radius:8px;opacity:0.5;">
                            <div style="font-size:20px;">${favatar}</div>
                            <div style="flex:1;font-size:14px;">${escapeHtml(fname)}</div>
                            <span style="font-size:12px;color:var(--text-muted);">已在群中</span>
                        </div>`;
                    } else {
                        html += `<div style="display:flex;align-items:center;gap:10px;padding:10px;border-radius:8px;cursor:pointer;" onmouseover="this.style.background='var(--bg-hover)'" onmouseout="this.style.background=''" onclick="inviteMember(${fid},'${escapeHtml(fname)}')">
                            <div style="font-size:20px;">${favatar}</div>
                            <div style="flex:1;font-size:14px;">${escapeHtml(fname)}</div>
                            <button style="padding:6px 12px;background:var(--accent);color:#fff;border:none;border-radius:6px;font-size:12px;cursor:pointer;">邀请</button>
                        </div>`;
                    }
                });
                if (!html) html = '<div style="text-align:center;padding:20px;color:var(--text-muted);">暂无好友可邀请</div>';
                document.getElementById('inviteFriendsList').innerHTML = html;
                document.getElementById('inviteMemberModal').classList.add('show');
            });
    }

    function inviteMember(userId, nickname) {
        if (!confirm(`确定邀请 ${nickname} 加入群聊？`)) return;
        fetch('api.php?action=invite_member', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ group_id: currentChat.id, user_id: userId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) { alert(data.message); closeModal('inviteMemberModal'); }
            else alert(data.message || '操作失败');
        });
    }

    // ========== 搜索聊天记录 ==========
    function showSearchMsg() {
        document.getElementById('searchMsgResults').innerHTML = '';
        document.getElementById('searchMsgInput').value = '';
        document.getElementById('searchMsgModal').classList.add('show');
    }

    function searchMessages() {
        if (!currentChat) return;
        const q = document.getElementById('searchMsgInput').value.trim();
        if (!q) return;
        let url = `api.php?action=search_messages&q=${encodeURIComponent(q)}`;
        if (currentChat.type === 'friend') url += `&friend_id=${currentChat.id}`;
        else url += `&group_id=${currentChat.id}`;

        fetch(url)
            .then(r => r.json())
            .then(data => {
                const div = document.getElementById('searchMsgResults');
                if (!data.messages || data.messages.length === 0) {
                    div.innerHTML = '<div style="text-align:center;padding:16px;color:var(--text-muted);">无结果</div>';
                    return;
                }
                div.innerHTML = data.messages.map(m => `
                    <div style="padding:10px;border-bottom:1px solid var(--border);cursor:pointer;" onclick="closeModal('searchMsgModal')">
                        <div style="font-size:13px;color:var(--text-muted);">${new Date(m.created_at).toLocaleString('zh-CN')}</div>
                        <div style="font-size:14px;margin-top:4px;">${escapeHtml(m.content).substring(0, 100)}</div>
                    </div>
                `).join('');
            });
    }

    // ========== 个人资料 ==========
    function showProfile() { document.getElementById('profileModal').classList.add('show'); }
    function showEditProfile() {
        closeModal('profileModal');
        document.getElementById('editNickname').value = <?= json_encode($user['nickname']) ?>;
        document.getElementById('editSignature').value = <?= json_encode($user['signature'] ?? '') ?>;
        selectedAvatar = <?= json_encode($user['avatar']) ?>;
        initAvatarPicker();
        document.getElementById('editProfileModal').classList.add('show');
    }

    function saveProfile() {
        const nickname = document.getElementById('editNickname').value.trim();
        const signature = document.getElementById('editSignature').value.trim();
        if (!nickname) { alert('昵称不能为空'); return; }
        fetch('api.php?action=update_profile', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ nickname, signature, avatar: selectedAvatar })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) location.reload();
            else alert(data.message || '保存失败');
        });
    }

    // ========== 深色模式 ==========
    function toggleDark() {
        fetch('api.php?action=toggle_dark', { method: 'POST', headers: {'Content-Type': 'application/json'} })
            .then(r => r.json())
            .then(() => {
                const html = document.documentElement;
                const isDark = html.getAttribute('data-theme') === 'dark';
                html.setAttribute('data-theme', isDark ? 'light' : 'dark');
                document.getElementById('darkBtn').textContent = isDark ? '🌙' : '☀️';
            });
    }

    // ========== 弹窗 ==========
    function showAddFriend() { document.getElementById('addFriendModal').classList.add('show'); }
    function closeModal(id) { document.getElementById(id).classList.remove('show'); }
    document.querySelectorAll('.modal-overlay').forEach(el => {
        el.addEventListener('click', e => { if (e.target === el) el.classList.remove('show'); });
    });

    // ========== 工具函数 ==========
    function escapeHtml(text) {
        if (!text) return '';
        const d = document.createElement('div');
        d.textContent = text;
        return d.innerHTML;
    }

    function escapeAttr(text) {
        if (!text) return '';
        return text.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    // 关闭emoji面板点击外部
    document.addEventListener('click', e => {
        if (!e.target.closest('.input-toolbar') && !e.target.closest('.emoji-panel')) {
            document.getElementById('emojiPanel').classList.remove('show');
        }
    });
    </script>
</body>
</html>
