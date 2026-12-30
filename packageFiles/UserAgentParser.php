<?php
/**
 * User-Agent 解析器
 */
class UserAgentParser
{
    private static $instance = null;
    private $config;
    private $logger;
    private $cache;

    // 浏览器正则表达式
    private $browsers = [
        'Chrome' => '/Chrome\/([0-9.]+)/',
        'Firefox' => '/Firefox\/([0-9.]+)/',
        'Safari' => '/Version\/([0-9.]+).*Safari/',
        'Edge' => '/Edg(?:e|A|iOS)?\/([0-9.]+)/',
        'Opera' => '/(?:OPR|Opera)\/([0-9.]+)/',
        'IE' => '/MSIE ([0-9.]+)|Trident.*rv:([0-9.]+)/',
        'Brave' => '/Brave\/([0-9.]+)/',
        'Vivaldi' => '/Vivaldi\/([0-9.]+)/',
    ];

    // 操作系统正则表达式
    private $os = [
        'Windows' => '/Windows NT ([0-9.]+)/',
        'macOS' => '/Mac OS X ([0-9_.]+)/',
        'Linux' => '/Linux/',
        'Android' => '/Android ([0-9.]+)/',
        'iOS' => '/iPhone OS ([0-9_.]+)/|/iPad.*OS ([0-9_.]+)/',
        'Chrome OS' => '/CrOS/',
    ];

    // 设备类型正则表达式
    private $devices = [
        'Mobile' => '/Mobile|Android.*Mobile|iPhone|iPod/',
        'Tablet' => '/Tablet|iPad|Android(?!.*Mobile)/',
        'Desktop' => '/Windows|Macintosh|Linux(?!.*Android)/',
    ];

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->cache = Cache::getInstance();
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 解析User-Agent
     */
    public function parse($userAgent)
    {
        if (empty($userAgent)) {
            return $this->getUnknownResult();
        }

        // 检查缓存
        $cacheKey = 'ua_' . md5($userAgent);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $result = [
            'browser' => $this->detectBrowser($userAgent),
            'os' => $this->detectOS($userAgent),
            'device' => $this->detectDevice($userAgent),
        ];

        // 缓存结果（24小时）
        $this->cache->set($cacheKey, $result, 86400);

        return $result;
    }

    /**
     * 检测浏览器
     */
    private function detectBrowser($userAgent)
    {
        foreach ($this->browsers as $name => $pattern) {
            if (preg_match($pattern, $userAgent, $matches)) {
                return [
                    'name' => $name,
                    'version' => $matches[1] ?? $matches[2] ?? '',
                ];
            }
        }

        return ['name' => 'Unknown', 'version' => ''];
    }

    /**
     * 检测操作系统
     */
    private function detectOS($userAgent)
    {
        foreach ($this->os as $name => $pattern) {
            if (preg_match($pattern, $userAgent, $matches)) {
                $version = $matches[1] ?? '';
                // 清理版本号
                $version = str_replace('_', '.', $version);
                return [
                    'name' => $name,
                    'version' => $version,
                ];
            }
        }

        return ['name' => 'Unknown', 'version' => ''];
    }

    /**
     * 检测设备类型
     */
    private function detectDevice($userAgent)
    {
        foreach ($this->devices as $type => $pattern) {
            if (preg_match($pattern, $userAgent)) {
                return $type;
            }
        }

        return 'Desktop';
    }

    /**
     * 获取未知结果
     */
    private function getUnknownResult()
    {
        return [
            'browser' => ['name' => 'Unknown', 'version' => ''],
            'os' => ['name' => 'Unknown', 'version' => ''],
            'device' => 'Unknown',
        ];
    }

    /**
     * 记录浏览器统计
     */
    public function recordBrowserStats($storagePath, $browser, $os, $device)
    {
        $statsDir = $storagePath . '/stats';
        if (!is_dir($statsDir)) {
            mkdir($statsDir, 0755, true);
        }

        // 浏览器统计
        $this->incrementStat($statsDir . '/browser.json', $browser);

        // 操作系统统计
        $this->incrementStat($statsDir . '/os.json', $os);

        // 设备统计
        $this->incrementStat($statsDir . '/device.json', $device);
    }

    /**
     * 增加统计计数
     */
    private function incrementStat($file, $key)
    {
        $data = [];
        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true) ?: [];
        }

        if (!isset($data[$key])) {
            $data[$key] = 0;
        }
        $data[$key]++;

        file_put_contents($file, json_encode($data), LOCK_EX);
    }

    /**
     * 获取浏览器统计
     */
    public function getBrowserStats($storagePath)
    {
        return $this->getStats($storagePath . '/stats/browser.json');
    }

    /**
     * 获取操作系统统计
     */
    public function getOSStats($storagePath)
    {
        return $this->getStats($storagePath . '/stats/os.json');
    }

    /**
     * 获取设备统计
     */
    public function getDeviceStats($storagePath)
    {
        return $this->getStats($storagePath . '/stats/device.json');
    }

    /**
     * 获取统计数据
     */
    private function getStats($file)
    {
        if (!file_exists($file)) {
            return [];
        }

        $data = json_decode(file_get_contents($file), true) ?: [];
        arsort($data);
        return $data;
    }
}
