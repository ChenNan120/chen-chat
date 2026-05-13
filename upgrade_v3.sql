-- v3.0 升级 SQL - 星河万里聊天系统

-- 消息表情回应表
CREATE TABLE IF NOT EXISTS message_reactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    emoji VARCHAR(10) NOT NULL,
    msg_type ENUM('private', 'group') NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_reaction (message_id, user_id, msg_type),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 置顶消息表
CREATE TABLE IF NOT EXISTS pinned_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    chat_type ENUM('private', 'group') NOT NULL,
    chat_id INT NOT NULL,
    pinned_by INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_pinned (chat_type, chat_id),
    FOREIGN KEY (pinned_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 免打扰设置表
CREATE TABLE IF NOT EXISTS mute_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    target_type ENUM('friend', 'group') NOT NULL,
    target_id INT NOT NULL,
    muted TINYINT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_mute (user_id, target_type, target_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 好友分组表
CREATE TABLE IF NOT EXISTS friend_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    friend_id INT NOT NULL,
    group_name VARCHAR(50) DEFAULT '默认分组',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_friend_group (user_id, friend_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (friend_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 正在输入状态表
CREATE TABLE IF NOT EXISTS typing_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    chat_type ENUM('private', 'group') NOT NULL,
    chat_id INT NOT NULL,
    is_typing TINYINT DEFAULT 0,
    last_update DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_typing (user_id, chat_type, chat_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 消息表添加@提及字段
ALTER TABLE messages ADD COLUMN mentions TEXT DEFAULT NULL AFTER reply_id;
ALTER TABLE group_messages ADD COLUMN mentions TEXT DEFAULT NULL AFTER reply_id;
