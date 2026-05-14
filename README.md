# 星河万里聊天系统 v2.0

## 功能

### 基础功能
- ✅ 用户注册/登录（密码加密存储）
- ✅ QQ风格界面（蓝色主题、消息气泡、头像选择）
- ✅ 添加好友（搜索用户名、发送/处理好友请求）
- ✅ 实时聊天（2秒轮询刷新消息）
- ✅ 在线/离线状态显示
- ✅ 未读消息计数
- ✅ Ctrl+Enter 快捷发送

### v2.0 新增功能
- ✅ **群聊** — 创建群、群聊消息、群成员管理、群公告
- ✅ **消息撤回** — 2分钟内可撤回（右键菜单）
- ✅ **已读回执** — 单勾✓已发送、双勾✓✓已读
- ✅ **Emoji表情面板** — 常用表情九宫格快速选择
- ✅ **图片发送** — 选择图片上传发送
- ✅ **引用回复** — 点击消息引用回复
- ✅ **深色模式** — 一键切换暗色主题
- ✅ **个人资料编辑** — 修改昵称、签名、头像
- ✅ **搜索聊天记录** — 按关键词搜索历史消息
- ✅ **好友备注** — 给好友设置备注名
- ✅ **右键菜单** — 撤回/复制/引用/删除好友
- ✅ **移动端适配** — 手机完美适配，触屏友好

### v4.0 新增功能
- ✅ **搜索加入群聊** — 搜索公开群聊并申请加入（需群主审核）
- ✅ **群聊已读标记** — 查看群消息后未读标记正确清除，群消息显示已读人数
- ✅ **群主权限管理** — 设置/取消管理员、踢出成员、邀请成员、查看成员资料
- ✅ **群主审核** — 加入群聊需群主同意

## 文件说明
```
database.sql   - 数据库结构（导入MySQL）
config.php     - 数据库配置（修改连接信息）
login.php      - 登录页面
register.php   - 注册页面
index.php      - 主聊天界面
api.php        - 后端API接口
logout.php     - 退出登录
uploads/       - 上传文件目录（自动创建）
```

## 部署步骤

### 1. 准备环境
需要：PHP 7.0+ + MySQL 5.6+

### 2. 创建数据库
```bash
mysql -u用户名 -p密码 < database.sql
```
或在 phpMyAdmin 中导入 `database.sql`

**升级用户**：如果是从 v1.0 升级，导入以下 SQL：
```sql
ALTER TABLE users ADD COLUMN signature VARCHAR(200) DEFAULT '' AFTER avatar;
ALTER TABLE users ADD COLUMN dark_mode TINYINT DEFAULT 0 AFTER signature;
ALTER TABLE friends ADD COLUMN remark VARCHAR(50) DEFAULT '' AFTER friend_id;
ALTER TABLE messages ADD COLUMN reply_id INT DEFAULT NULL AFTER msg_type;
ALTER TABLE messages ADD COLUMN is_recalled TINYINT DEFAULT 0 AFTER is_read;

CREATE TABLE IF NOT EXISTS `groups` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    avatar VARCHAR(10) DEFAULT '👥',
    owner_id INT NOT NULL,
    notice TEXT DEFAULT NULL,
    max_members INT DEFAULT 50,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS group_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_id INT NOT NULL,
    user_id INT NOT NULL,
    role TINYINT DEFAULT 0,
    remark VARCHAR(50) DEFAULT '',
    muted TINYINT DEFAULT 0,
    joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_member (group_id, user_id),
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS group_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_id INT NOT NULL,
    sender_id INT NOT NULL,
    content TEXT NOT NULL,
    msg_type TINYINT DEFAULT 0,
    reply_id INT DEFAULT NULL,
    is_recalled TINYINT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_group (group_id, created_at),
    FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS group_read (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    user_id INT NOT NULL,
    read_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_read (message_id, user_id),
    FOREIGN KEY (message_id) REFERENCES group_messages(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 3. 修改配置
编辑 `config.php`，修改数据库连接信息

### 4. 上传文件
通过 FTP 将所有文件上传到网站根目录，确保 `uploads/` 目录可写

### 5. 访问网站
打开浏览器访问你的域名，注册账号即可开始聊天

## 使用说明
1. 注册两个以上账号
2. 用一个账号搜索另一个用户名并添加好友
3. 另一个账号同意好友请求
4. 开始聊天！
5. 点击左侧 + 按钮可以创建群聊
6. 点击头像可以编辑个人资料
7. 点击🌙图标切换深色模式
