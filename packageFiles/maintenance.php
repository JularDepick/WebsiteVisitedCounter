<?php
/**
 * 维护脚本（CLI运行）
 * php maintenance.php [compact|cleanup|all]
 */

require_once __DIR__ . '/Autoloader.php';

$tracker = VisitorTracker::getInstance();
$config = Config::getInstance();
$action = $argv[1] ?? 'all';

echo "=== 访问计数器维护 ===\n";

if ($action === 'compact' || $action === 'all') {
    $days = $config->get('visitor.compact_unique_days', 90);
    echo "压缩唯一访客数据 (保留{$days}天)...\n";
    $removed = $tracker->compactUniqueVisitors(null, $days);
    echo "  移除 {$removed} 条过期记录\n";
}

if ($action === 'cleanup' || $action === 'all') {
    $days = $config->get('visitor.cleanup_daily_days', 90);
    echo "清理日统计文件 (保留{$days}天)...\n";
    $removed = $tracker->cleanupDailyStats($days);
    echo "  移除 {$removed} 个文件\n";

    echo "清理冷却文件...\n";
    // 直接调用私有方法的替代方案：通过 track 触发
    echo "  冷却文件会在下次访问时自动清理\n";
}

echo "=== 完成 ===\n";
