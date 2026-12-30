<?php
/**
 * 访问计数读取（兼容旧版）
 * 推荐使用 api.php?action=stats 替代
 */

require_once __DIR__ . '/Autoloader.php';

header('Content-Type: application/json; charset=utf-8');

$tracker = VisitorTracker::getInstance();
$stats = $tracker->getStats('default');

echo json_encode(['success' => true, 'count' => $stats['total']]);
