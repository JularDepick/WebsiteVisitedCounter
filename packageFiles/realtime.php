<?php
/**
 * Server-Sent Events 实时统计推送
 * 优化版本：减少资源消耗，支持连接限制
 */

require_once __DIR__ . '/Autoloader.php';

$config = Config::getInstance();
$security = Security::getInstance();
$logger = Logger::getInstance();

// 连接限制
$maxConnections = $config->get('realtime.max_connections', 50);
$connectionFile = sys_get_temp_dir() . '/visited_sse_connections.json';

// 检查连接数
if (getConnectionCount() >= $maxConnections) {
    http_response_code(429);
    echo json_encode(['error' => 'Too many connections']);
    exit;
}

// 注册连接
registerConnection();

// 设置CORS头
$security->setCorsHeaders();

// 设置SSE头
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

// 禁用输出缓冲
while (ob_get_level()) {
    ob_end_clean();
}

// 获取客户端ID
$clientId = $_GET['client_id'] ?? uniqid('client_', true);

// 发送初始连接消息
sendEvent('connected', [
    'client_id' => $clientId,
    'timestamp' => time(),
    'message' => 'Connected to realtime stream',
]);

// 主循环
$lastStats = [];
$lastOnline = 0;
$interval = 10; // 推送间隔（秒）- 增加到10秒减少资源消耗
$heartbeatInterval = 30; // 心跳间隔（秒）
$lastHeartbeat = time();

// 记录连接
$logger->info('SSE connection opened', ['client_id' => $clientId]);

try {
    while (true) {
        // 检查连接是否关闭
        if (connection_aborted()) {
            break;
        }

        $now = time();

        // 获取当前统计（使用缓存减少IO）
        $tracker = VisitorTracker::getInstance();
        $stats = $tracker->getStats('default');

        // 只在数据变化时发送更新
        if ($stats !== $lastStats) {
            sendEvent('stats_update', [
                'total' => $stats['total'],
                'unique' => $stats['unique'],
                'timestamp' => $now,
            ]);
            $lastStats = $stats;
        }

        // 获取在线访客数（减少频率）
        $onlineCount = getOnlineVisitors();
        if ($onlineCount !== $lastOnline) {
            sendEvent('online', [
                'count' => $onlineCount,
                'timestamp' => $now,
            ]);
            $lastOnline = $onlineCount;
        }

        // 心跳（减少频率）
        if ($now - $lastHeartbeat >= $heartbeatInterval) {
            sendEvent('heartbeat', [
                'timestamp' => $now,
            ]);
            $lastHeartbeat = $now;
        }

        sleep($interval);
    }
} finally {
    // 注销连接
    unregisterConnection();
    $logger->info('SSE connection closed', ['client_id' => $clientId]);
}

/**
 * 发送SSE事件
 */
function sendEvent($eventType, $data)
{
    echo "event: {$eventType}\n";
    echo "data: " . json_encode($data) . "\n\n";

    if (ob_get_level() > 0) {
        ob_flush();
    }
    flush();
}

/**
 * 获取在线访客数
 */
function getOnlineVisitors()
{
    $config = Config::getInstance();
    $storagePath = $config->get('storage.path', __DIR__);
    $uniqueFile = $storagePath . '/pages/default_unique.json';

    if (!file_exists($uniqueFile)) {
        return 0;
    }

    $data = json_decode(file_get_contents($uniqueFile), true) ?: [];
    $fiveMinutesAgo = time() - 300;

    $online = 0;
    foreach ($data as $timestamp) {
        if ($timestamp > $fiveMinutesAgo) {
            $online++;
        }
    }

    return $online;
}

/**
 * 获取当前连接数
 */
function getConnectionCount()
{
    global $connectionFile;

    if (!file_exists($connectionFile)) {
        return 0;
    }

    $connections = json_decode(file_get_contents($connectionFile), true) ?: [];
    $now = time();

    // 清理超过60秒的连接
    $connections = array_filter($connections, function($time) use ($now) {
        return ($now - $time) < 60;
    });

    file_put_contents($connectionFile, json_encode($connections), LOCK_EX);
    return count($connections);
}

/**
 * 注册连接
 */
function registerConnection()
{
    global $connectionFile;

    $connections = [];
    if (file_exists($connectionFile)) {
        $connections = json_decode(file_get_contents($connectionFile), true) ?: [];
    }

    $connections[uniqid()] = time();
    file_put_contents($connectionFile, json_encode($connections), LOCK_EX);
}

/**
 * 注销连接
 */
function unregisterConnection()
{
    global $connectionFile;

    if (!file_exists($connectionFile)) {
        return;
    }

    $connections = json_decode(file_get_contents($connectionFile), true) ?: [];
    $now = time();

    // 移除最旧的连接
    if (!empty($connections)) {
        asort($connections);
        array_shift($connections);
    }

    file_put_contents($connectionFile, json_encode($connections), LOCK_EX);
}
