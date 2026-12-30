<?php
require_once __DIR__ . '/Autoloader.php';

header('Content-Type: application/json; charset=utf-8');

$config = Config::getInstance();
$cache = Cache::getInstance();
$storagePath = $config->get('storage.path', __DIR__);

$checks = [
    'status' => 'ok',
    'timestamp' => time(),
    'version' => trim(file_get_contents(__DIR__ . '/VERSION') ?: 'unknown'),
    'checks' => [],
];

// 检查存储目录可写
$checks['checks']['storage_writable'] = is_writable($storagePath);

// 检查计数文件
$countFile = $storagePath . '/' . $config->get('storage.filename', 'visited_count.num');
$checks['checks']['count_file_exists'] = file_exists($countFile);
$checks['checks']['count_file_writable'] = file_exists($countFile) ? is_writable($countFile) : is_writable($storagePath);

// 检查PHP版本
$checks['checks']['php_version'] = PHP_VERSION;
$checks['checks']['php_version_ok'] = version_compare(PHP_VERSION, '7.4', '>=');

// 检查必要扩展
$requiredExts = ['json', 'mbstring'];
foreach ($requiredExts as $ext) {
    $checks['checks']['ext_' . $ext] = extension_loaded($ext);
}

// 缓存统计
$checks['cache'] = $cache->getStats();

// 总体状态
$allOk = true;
foreach ($checks['checks'] as $key => $value) {
    if ($value === false) {
        $allOk = false;
        break;
    }
}
$checks['status'] = $allOk ? 'ok' : 'degraded';

http_response_code($allOk ? 200 : 503);
echo json_encode($checks, JSON_PRETTY_PRINT);
