-- v4.0 升级 SQL - 星河万里聊天系统
-- 功能：群聊搜索加入 + 已读标记修复

-- 群聊表添加公开/私有属性
ALTER TABLE `groups` ADD COLUMN is_public TINYINT DEFAULT 1 COMMENT '是否公开可搜索' AFTER notice;
ALTER TABLE `groups` ADD COLUMN description VARCHAR(200) DEFAULT '' COMMENT '群描述' AFTER is_public;

-- 群成员表添加最后已读消息ID（修复已读标记）
ALTER TABLE group_members ADD COLUMN last_read_msg_id INT DEFAULT 0 COMMENT '最后已读消息ID' AFTER muted;
