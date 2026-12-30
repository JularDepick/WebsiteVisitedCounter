<?php
/**
 * 轻量追踪像素
 * 1x1 透明 GIF，绕过广告拦截器
 */

require_once __DIR__ . '/Autoloader.php';
require_once __DIR__ . '/common.php';

$pageId = sanitizePageId($_GET['p'] ?? 'default');

$tracker = VisitorTracker::getInstance();
$tracker->track($pageId);

// 返回 1x1 透明 GIF
header('Content-Type: image/gif');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// 最小 GIF89a
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
