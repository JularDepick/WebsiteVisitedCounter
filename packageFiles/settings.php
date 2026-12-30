<?php
date_default_timezone_set('Asia/Shanghai');

return [
    'storage' => [
        'type' => 'file',
        'path' => __DIR__,
        'filename' => 'visited_count.num',
        'lock_file' => 'visited_count.lock',
    ],
    'security' => [
        'api_key' => '',
        'rate_limit' => [
            'enabled' => true,
            'max_requests' => 60,
            'time_window' => 60,
        ],
        'allowed_origins' => [], // 空数组表示同源，'*'表示允许所有源，或指定域名列表
    ],
    'cache' => [
        'enabled' => true,
        'ttl' => 300,
        'type' => 'file',
    ],
    'logging' => [
        'enabled' => true,
        'path' => __DIR__ . '/logs',
        'max_size' => 1048576,
        'level' => 'info',
    ],
    'visitor' => [
        'cooldown_minutes' => 15,
        'cleanup_probability' => 1, // 每次请求清理的概率(%)，0禁用
        'cleanup_older_than_hours' => 24,
        'compact_unique_days' => 90, // 唯一访客数据保留天数
        'cleanup_daily_days' => 90,  // 日统计文件保留天数
    ],
    'auth' => [
        'username' => '', // 设置用户名以启用认证
        'password' => '', // 设置密码（支持明文或password_hash哈希）
        'session_timeout' => 3600, // 会话超时时间（秒）
        'max_login_attempts' => 5, // 最大登录失败次数
        'lockout_time' => 900, // 锁定时间（秒）
    ],
    'realtime' => [
        'max_connections' => 50, // 最大SSE连接数
        'push_interval' => 10, // 推送间隔（秒）
        'heartbeat_interval' => 30, // 心跳间隔（秒）
    ],
    'backup' => [
        'enabled' => true,
        'retention_days' => 30, // 备份保留天数
        'max_records' => 30, // 最大备份记录数
    ],
    'response' => [
        'charset' => 'utf-8',
        'pretty_print' => false,
    ],
];
