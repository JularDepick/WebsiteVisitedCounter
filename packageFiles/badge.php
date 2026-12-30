<?php
/**
 * SVG 徽章端点
 */

require_once __DIR__ . '/Autoloader.php';
require_once __DIR__ . '/common.php';

$pageId = sanitizePageId($_GET['p'] ?? 'default');
$type = $_GET['type'] ?? 'total'; // total, unique
$style = $_GET['style'] ?? 'flat';
$label = $_GET['label'] ?? ($type === 'unique' ? 'Unique' : 'Visits');
$labelColor = $_GET['label_color'] ?? '#555';
$countColor = $_GET['count_color'] ?? '#4c1';
$format = $_GET['format'] ?? 'svg';

$tracker = VisitorTracker::getInstance();
$stats = $tracker->getStats($pageId);

$count = $type === 'unique' ? $stats['unique'] : $stats['total'];

BadgeGenerator::generate($count, [
    'label' => $label,
    'style' => $style,
    'label_color' => $labelColor,
    'count_color' => $countColor,
    'format' => $format,
]);
