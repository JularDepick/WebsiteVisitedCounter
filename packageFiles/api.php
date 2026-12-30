<?php
/**
 * 统一API入口
 */

require_once __DIR__ . '/Autoloader.php';
require_once __DIR__ . '/common.php';

$config = Config::getInstance();
$logger = Logger::getInstance();
$security = Security::getInstance();
$tracker = VisitorTracker::getInstance();
$cache = Cache::getInstance();
$geo = GeoTracker::getInstance();
$uaParser = UserAgentParser::getInstance();
$backup = BackupManager::getInstance();

header('Content-Type: application/json; charset=utf-8');
$security->setCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$clientIp = $security->getClientIp();

if (!$security->checkRateLimit($clientIp)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => '请求过于频繁，请稍后再试', 'code' => 429]);
    exit;
}

// API密钥验证（空密钥时拒绝所有需要认证的操作）
$apiKey = '';
if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $auth = $_SERVER['HTTP_AUTHORIZATION'];
    if (strpos($auth, 'Bearer ') === 0) {
        $apiKey = substr($auth, 7);
    } else {
        $apiKey = $auth;
    }
}
if (empty($apiKey)) {
    $apiKey = $_GET['api_key'] ?? '';
}

$configApiKey = $config->get('security.api_key');
$hasApiKey = !empty($configApiKey);
$apiKeyValid = $hasApiKey && hash_equals($configApiKey, $apiKey);

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$pageId = sanitizePageId($_GET['page'] ?? $_POST['page'] ?? 'default');

// 需要认证的操作
$authRequiredActions = ['reset', 'batch', 'cache_clear', 'cache_cleanup', 'backup', 'backup_restore', 'backup_delete', 'backup_cleanup'];
if (in_array($action, $authRequiredActions)) {
    if ($hasApiKey && !$apiKeyValid) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => '无效的API密钥', 'code' => 401]);
        exit;
    }
    if (!$hasApiKey) {
        // 无API密钥配置时，要求Session认证
        $auth = Auth::getInstance();
        if (!$auth->isLoggedIn()) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => '需要认证', 'code' => 401]);
            exit;
        }
    }
} elseif ($hasApiKey && !$apiKeyValid) {
    // 非认证操作也需要有效密钥（如果配置了密钥）
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => '无效的API密钥', 'code' => 401]);
    exit;
}

$logger->info('API request', ['action' => $action, 'page' => $pageId, 'ip' => $clientIp, 'method' => $_SERVER['REQUEST_METHOD']]);

try {
    switch ($action) {
        // === 旧版兼容 ===
        case 'read':
            $stats = $tracker->getStats($pageId);
            echo json_encode(['success' => true, 'count' => $stats['total']]);
            break;

        case 'increase':
            $result = $tracker->track($pageId);
            if ($result === null) {
                $stats = $tracker->getStats($pageId);
                echo json_encode(['success' => true, 'count' => $stats['total']]);
            } else {
                echo json_encode(['success' => true, 'count' => $result['total']]);
            }
            break;

        case 'reset':
            $value = (int)($_GET['value'] ?? $_POST['value'] ?? 0);
            $count = $tracker->reset($pageId, $value);
            echo json_encode(['success' => true, 'count' => $count]);
            break;

        // === 新版功能 ===
        case 'track':
            $result = $tracker->track($pageId);
            if ($result === null) {
                $stats = $tracker->getStats($pageId);
                echo json_encode(['success' => true, 'count' => $stats['total'], 'unique' => $stats['unique'], 'cooldown' => true]);
            } else {
                echo json_encode(['success' => true, 'count' => $result['total'], 'unique' => $result['unique']]);
            }
            break;

        case 'stats':
            $stats = $tracker->getStats($pageId);
            echo json_encode(['success' => true, 'stats' => $stats]);
            break;

        case 'daily':
            $days = (int)($_GET['days'] ?? 7);
            $dailyStats = $tracker->getDailyStats($pageId, $days);
            echo json_encode(['success' => true, 'daily' => $dailyStats]);
            break;

        case 'pages':
            $allPages = $tracker->getAllPages();
            echo json_encode(['success' => true, 'pages' => $allPages]);
            break;

        case 'export':
            $format = $_GET['format'] ?? 'json';
            $type = $_GET['type'] ?? 'stats';

            if ($type === 'daily') {
                $days = (int)($_GET['days'] ?? 30);
                $data = $tracker->getDailyStats($pageId, $days);
            } else {
                $data = $tracker->getStats($pageId);
            }

            if ($format === 'csv') {
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment; filename="visited_export_' . date('Ymd') . '.csv"');
                $output = fopen('php://output', 'w');
                if ($type === 'daily') {
                    fputcsv($output, ['date', 'total', 'unique']);
                    foreach ($data as $row) {
                        fputcsv($output, [$row['date'], $row['total'], $row['unique']]);
                    }
                } else {
                    fputcsv($output, ['page', 'total', 'unique']);
                    fputcsv($output, [$data['page'], $data['total'], $data['unique']]);
                }
                fclose($output);
            } else {
                echo json_encode(['success' => true, 'data' => $data]);
            }
            break;

        case 'batch':
            $operations = json_decode($_POST['operations'] ?? $_GET['operations'] ?? '[]', true);
            if (!is_array($operations)) {
                throw new Exception('无效的操作数据');
            }
            $stats = $tracker->getStats($pageId);
            $count = $stats['total'];
            $results = [];
            foreach ($operations as $op) {
                switch ($op['type'] ?? '') {
                    case 'increment': $count++; $results[] = ['type' => 'increment', 'count' => $count]; break;
                    case 'decrement': $count = max(0, $count - 1); $results[] = ['type' => 'decrement', 'count' => $count]; break;
                    case 'set': $count = max(0, (int)($op['value'] ?? 0)); $results[] = ['type' => 'set', 'count' => $count]; break;
                }
            }
            $tracker->reset($pageId, $count);
            echo json_encode(['success' => true, 'count' => $count, 'operations' => $results]);
            break;

        case 'logs':
            $date = $_GET['date'] ?? null;
            $lines = (int)($_GET['lines'] ?? 100);
            $logs = $logger->getLogs($date, $lines);
            echo json_encode(['success' => true, 'logs' => $logs]);
            break;

        case 'version':
            $version = trim(@file_get_contents(__DIR__ . '/VERSION') ?: 'unknown');
            echo json_encode(['success' => true, 'version' => $version]);
            break;

        case 'cache_stats':
            $stats = $cache->getStats();
            echo json_encode(['success' => true, 'cache' => $stats]);
            break;

        case 'cache_clear':
            $result = $cache->clear();
            echo json_encode(['success' => $result, 'message' => $result ? '缓存已清除' : '清除失败']);
            break;

        case 'cache_cleanup':
            $removed = $cache->cleanup();
            echo json_encode(['success' => true, 'removed' => $removed]);
            break;

        case 'geo_stats':
            $storagePath = $config->get('storage.path', __DIR__);
            $countryStats = $geo->getCountryStats($storagePath);
            echo json_encode(['success' => true, 'countries' => $countryStats]);
            break;

        case 'geo_lookup':
            $ip = $clientIp; // 仅允许查询自身IP
            $location = $geo->getLocation($ip);
            echo json_encode(['success' => true, 'location' => $location]);
            break;

        case 'browser_stats':
            $storagePath = $config->get('storage.path', __DIR__);
            $stats = $uaParser->getBrowserStats($storagePath);
            echo json_encode(['success' => true, 'browsers' => $stats]);
            break;

        case 'os_stats':
            $storagePath = $config->get('storage.path', __DIR__);
            $stats = $uaParser->getOSStats($storagePath);
            echo json_encode(['success' => true, 'os' => $stats]);
            break;

        case 'device_stats':
            $storagePath = $config->get('storage.path', __DIR__);
            $stats = $uaParser->getDeviceStats($storagePath);
            echo json_encode(['success' => true, 'devices' => $stats]);
            break;

        case 'ua_parse':
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $result = $uaParser->parse($ua);
            echo json_encode(['success' => true, 'ua' => $result]);
            break;

        case 'backup':
            $result = $backup->backup();
            if ($result) {
                echo json_encode(['success' => true, 'file' => basename($result), 'message' => '备份创建成功']);
            } else {
                echo json_encode(['success' => false, 'error' => '备份创建失败']);
            }
            break;

        case 'backup_list':
            $backups = $backup->getBackups();
            echo json_encode(['success' => true, 'backups' => $backups]);
            break;

        case 'backup_restore':
            $file = $_POST['file'] ?? '';
            if (empty($file)) {
                throw new Exception('未指定备份文件');
            }
            $result = $backup->restore($file);
            echo json_encode(['success' => $result, 'message' => $result ? '恢复成功' : '恢复失败']);
            break;

        case 'backup_delete':
            $file = $_POST['file'] ?? '';
            if (empty($file)) {
                throw new Exception('未指定备份文件');
            }
            $result = $backup->delete($file);
            echo json_encode(['success' => $result, 'message' => $result ? '删除成功' : '删除失败']);
            break;

        case 'backup_cleanup':
            $removed = $backup->cleanup();
            echo json_encode(['success' => true, 'removed' => $removed]);
            break;

        case 'backup_stats':
            $stats = $backup->getStats();
            echo json_encode(['success' => true, 'stats' => $stats]);
            break;

        case 'referer_domains':
            $domains = $tracker->getRefererDomainStats();
            echo json_encode(['success' => true, 'domains' => $domains]);
            break;

        case 'referer_urls':
            $urls = $tracker->getRefererUrlStats();
            echo json_encode(['success' => true, 'urls' => $urls]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => '未知的操作类型', 'code' => 400]);
    }
} catch (Exception $e) {
    $logger->error('API error', ['action' => $action, 'error' => $e->getMessage()]);
    http_response_code(500);
    // 不泄露内部错误细节
    echo json_encode(['success' => false, 'error' => '服务器内部错误', 'code' => 500]);
}
