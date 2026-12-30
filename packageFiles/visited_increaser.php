<?php
/**
 * 访问计数增加（兼容旧版）
 * 推荐使用 api.php?action=track 替代
 */

require_once __DIR__ . '/Autoloader.php';

header('Content-Type: application/json; charset=utf-8');

$tracker = VisitorTracker::getInstance();
$result = $tracker->track('default');

if ($result === null) {
    // 冷却期内，返回当前计数
    $stats = $tracker->getStats('default');
    echo json_encode(['success' => true, 'count' => $stats['total']]);
} else {
    echo json_encode(['success' => true, 'count' => $result['total']]);
}
