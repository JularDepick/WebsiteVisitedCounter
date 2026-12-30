<?php
/**
 * 独立访客追踪器
 */
class VisitorTracker
{
    private static $instance = null;
    private $config;
    private $logger;
    private $geoTracker;
    private $uaParser;
    private $storagePath;
    private $cooldownMinutes = 15;

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->geoTracker = GeoTracker::getInstance();
        $this->uaParser = UserAgentParser::getInstance();
        $this->storagePath = $this->config->get('storage.path', __DIR__);
        $this->cooldownMinutes = $this->config->get('visitor.cooldown_minutes', 15);
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 生成访客指纹（IP + User-Agent 哈希）
     */
    public function getFingerprint()
    {
        $ip = Security::getInstance()->getClientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return hash('sha256', $ip . '|' . $ua);
    }

    /**
     * 记录访问（带文件锁的原子操作）
     */
    public function track($pageId = 'default')
    {
        // 随机清理
        $cleanupProb = $this->config->get('visitor.cleanup_probability', 1);
        if ($cleanupProb > 0 && rand(1, 100) <= $cleanupProb) {
            $this->cleanupCooldown();
            $this->cleanupDailyStats();
            $this->compactUniqueVisitors();
        }

        $fingerprint = $this->getFingerprint();
        $today = date('Y-m-d');
        $now = time();

        // 检查冷却时间
        if ($this->isInCooldown($pageId, $fingerprint)) {
            $this->logger->debug('Visitor in cooldown', [
                'page' => $pageId,
                'fingerprint' => substr($fingerprint, 0, 8) . '...',
            ]);
            return null;
        }

        // 更新总访问数（带文件锁）
        $totalFile = $this->getCountFile($pageId, 'total');
        $total = $this->atomicIncrement($totalFile);

        // 更新独立访客数（带文件锁）
        $uniqueFile = $this->getCountFile($pageId, 'unique');
        $uniqueCount = $this->addToUniqueVisitors($uniqueFile, $fingerprint, $now);

        // 记录日统计（带文件锁）
        $this->recordDailyStats($pageId, $today, $fingerprint);

        // 记录地理位置统计
        $clientIp = Security::getInstance()->getClientIp();
        $location = $this->geoTracker->getLocation($clientIp);
        if ($location && $location['country_code'] !== 'XX') {
            $this->geoTracker->recordCountryVisit($this->storagePath, $location['country_code']);
        }

        // 记录浏览器/设备统计
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $uaInfo = $this->uaParser->parse($userAgent);
        $this->uaParser->recordBrowserStats(
            $this->storagePath,
            $uaInfo['browser']['name'],
            $uaInfo['os']['name'],
            $uaInfo['device']
        );

        // 记录Referer
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if (!empty($referer)) {
            $this->recordReferer($referer);
        }

        // 设置冷却
        $this->setCooldown($pageId, $fingerprint);

        $this->logger->info('Visit tracked', [
            'page' => $pageId,
            'total' => $total,
            'unique' => $uniqueCount,
            'fingerprint' => substr($fingerprint, 0, 8) . '...',
            'country' => $location['country_code'] ?? 'XX',
            'browser' => $uaInfo['browser']['name'],
            'device' => $uaInfo['device'],
        ]);

        return [
            'total' => $total,
            'unique' => $uniqueCount,
            'page' => $pageId,
            'location' => $location,
            'ua' => $uaInfo,
        ];
    }

    /**
     * 原子递增（文件锁保护）
     */
    private function atomicIncrement($file)
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $fp = @fopen($file, 'c');
        if ($fp === false) {
            return (int)@file_get_contents($file);
        }

        if (!flock($fp, LOCK_EX)) {
            $value = (int)@file_get_contents($file);
            fclose($fp);
            return $value;
        }

        $content = file_get_contents($file);
        $value = $content !== false ? (int)trim($content) : 0;
        $value++;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string)$value);
        flock($fp, LOCK_UN);
        fclose($fp);

        return $value;
    }

    /**
     * 添加独立访客（带文件锁）
     */
    private function addToUniqueVisitors($file, $fingerprint, $timestamp)
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $fp = @fopen($file, 'c');
        if ($fp === false) {
            $data = $this->loadJsonFile($file);
            return count($data);
        }

        if (!flock($fp, LOCK_EX)) {
            $data = $this->loadJsonFile($file);
            fclose($fp);
            return count($data);
        }

        $content = file_get_contents($file);
        $data = $content ? (json_decode($content, true) ?: []) : [];

        if (!isset($data[$fingerprint])) {
            $data[$fingerprint] = $timestamp;
        }

        $count = count($data);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        flock($fp, LOCK_UN);
        fclose($fp);

        return $count;
    }

    /**
     * 记录日统计（带文件锁）
     */
    private function recordDailyStats($pageId, $today, $fingerprint)
    {
        $dailyDir = $this->storagePath . '/daily/' . $pageId;
        if (!is_dir($dailyDir)) {
            @mkdir($dailyDir, 0755, true);
        }

        $dailyFile = $dailyDir . '/' . $today . '.json';

        $fp = @fopen($dailyFile, 'c');
        if ($fp === false) {
            return;
        }

        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            return;
        }

        $content = file_get_contents($dailyFile);
        $dailyData = $content ? (json_decode($content, true) ?: []) : [];

        $dailyData['total'] = ($dailyData['total'] ?? 0) + 1;
        $dailyData['unique_visitors'] = $dailyData['unique_visitors'] ?? [];
        if (!in_array($fingerprint, $dailyData['unique_visitors'])) {
            $dailyData['unique_visitors'][] = $fingerprint;
        }
        $dailyData['unique_count'] = count($dailyData['unique_visitors']);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($dailyData));
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /**
     * 记录Referer（带文件锁和域名上限）
     */
    private function recordReferer($referer)
    {
        $statsDir = $this->storagePath . '/stats';
        if (!is_dir($statsDir)) {
            @mkdir($statsDir, 0755, true);
        }

        $parsed = parse_url($referer);
        $domain = $parsed['host'] ?? 'unknown';

        // 记录域名统计（带锁，上限1000）
        $domainFile = $statsDir . '/referer_domain.json';
        $this->incrementJsonKey($domainFile, $domain, 1000);

        // 记录完整URL统计（带锁，上限1000）
        $urlFile = $statsDir . '/referer_url.json';
        $shortUrl = substr($referer, 0, 200);
        $this->incrementJsonKey($urlFile, $shortUrl, 1000);
    }

    /**
     * 原子递增JSON文件中的键（带文件锁和大小上限）
     */
    private function incrementJsonKey($file, $key, $maxEntries = 0)
    {
        $fp = @fopen($file, 'c');
        if ($fp === false) {
            return;
        }

        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            return;
        }

        $content = file_get_contents($file);
        $data = $content ? (json_decode($content, true) ?: []) : [];

        if (!isset($data[$key])) {
            $data[$key] = 0;
        }
        $data[$key]++;

        if ($maxEntries > 0 && count($data) > $maxEntries) {
            arsort($data);
            $data = array_slice($data, 0, $maxEntries, true);
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /**
     * 获取Referer域名统计
     */
    public function getRefererDomainStats()
    {
        $domainFile = $this->storagePath . '/stats/referer_domain.json';
        $data = $this->loadJsonFile($domainFile);
        arsort($data);
        return $data;
    }

    /**
     * 获取Referer URL统计
     */
    public function getRefererUrlStats()
    {
        $urlFile = $this->storagePath . '/stats/referer_url.json';
        $data = $this->loadJsonFile($urlFile);
        arsort($data);
        return array_slice($data, 0, 50, true);
    }

    /**
     * 获取页面统计数据
     */
    public function getStats($pageId = 'default')
    {
        $totalFile = $this->getCountFile($pageId, 'total');
        $uniqueFile = $this->getCountFile($pageId, 'unique');

        $total = (int)@file_get_contents($totalFile);
        $uniqueData = $this->loadJsonFile($uniqueFile);

        return [
            'page' => $pageId,
            'total' => $total,
            'unique' => count($uniqueData),
        ];
    }

    /**
     * 获取日统计数据
     */
    public function getDailyStats($pageId = 'default', $days = 7)
    {
        $dailyDir = $this->storagePath . '/daily/' . $pageId;
        $result = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $dailyFile = $dailyDir . '/' . $date . '.json';
            $data = $this->loadJsonFile($dailyFile);

            $result[] = [
                'date' => $date,
                'total' => $data['total'] ?? 0,
                'unique' => $data['unique_count'] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * 获取所有页面的统计排名
     */
    public function getAllPages()
    {
        $pagesDir = $this->storagePath . '/pages';
        $result = [];

        if (!is_dir($pagesDir)) {
            return $result;
        }

        $files = @glob($pagesDir . '/*_total.num');
        if ($files === false) {
            return $result;
        }

        foreach ($files as $file) {
            $basename = basename($file, '_total.num');
            $result[] = $this->getStats($basename);
        }

        usort($result, function ($a, $b) {
            return $b['total'] - $a['total'];
        });

        return $result;
    }

    /**
     * 重置页面计数
     */
    public function reset($pageId = 'default', $value = 0)
    {
        $value = max(0, (int)$value);

        $totalFile = $this->getCountFile($pageId, 'total');
        file_put_contents($totalFile, $value, LOCK_EX);

        $uniqueFile = $this->getCountFile($pageId, 'unique');
        file_put_contents($uniqueFile, json_encode([]), LOCK_EX);

        // 清除该页面的冷却文件
        $cooldownDir = $this->storagePath . '/cooldown/' . $pageId;
        if (is_dir($cooldownDir)) {
            $files = @glob($cooldownDir . '/*');
            if ($files) {
                foreach ($files as $file) {
                    @unlink($file);
                }
            }
        }

        $this->logger->info('Count reset', ['page' => $pageId, 'value' => $value]);

        return $value;
    }

    /**
     * 检查是否在冷却期内
     */
    private function isInCooldown($pageId, $fingerprint)
    {
        $cooldownFile = $this->getCooldownFile($pageId, $fingerprint);
        if (!file_exists($cooldownFile)) {
            return false;
        }
        $lastVisit = (int)@file_get_contents($cooldownFile);
        return (time() - $lastVisit) < ($this->cooldownMinutes * 60);
    }

    /**
     * 设置冷却时间
     */
    private function setCooldown($pageId, $fingerprint)
    {
        $cooldownDir = $this->storagePath . '/cooldown/' . $pageId;
        if (!is_dir($cooldownDir)) {
            @mkdir($cooldownDir, 0755, true);
        }
        file_put_contents($this->getCooldownFile($pageId, $fingerprint), time(), LOCK_EX);
    }

    /**
     * 获取冷却文件路径
     */
    private function getCooldownFile($pageId, $fingerprint)
    {
        $cooldownDir = $this->storagePath . '/cooldown/' . $pageId;
        if (!is_dir($cooldownDir)) {
            @mkdir($cooldownDir, 0755, true);
        }
        return $cooldownDir . '/' . $fingerprint;
    }

    /**
     * 获取计数文件路径
     */
    private function getCountFile($pageId, $type)
    {
        $pagesDir = $this->storagePath . '/pages';
        if (!is_dir($pagesDir)) {
            @mkdir($pagesDir, 0755, true);
        }
        return $pagesDir . '/' . $pageId . '_' . $type . '.num';
    }

    /**
     * 清理过期的冷却文件
     */
    private function cleanupCooldown()
    {
        $cooldownBase = $this->storagePath . '/cooldown';
        if (!is_dir($cooldownBase)) {
            return;
        }

        $hours = $this->config->get('visitor.cleanup_older_than_hours', 24);
        $cutoff = time() - ($hours * 3600);

        $dirs = @glob($cooldownBase . '/*', GLOB_ONLYDIR);
        if ($dirs === false) return;

        foreach ($dirs as $dir) {
            $files = @glob($dir . '/*');
            if ($files === false) continue;

            foreach ($files as $file) {
                if (filemtime($file) < $cutoff) {
                    @unlink($file);
                }
            }
            if (count(@glob($dir . '/*') ?: []) === 0) {
                @rmdir($dir);
            }
        }
    }

    /**
     * 压缩唯一访客数据
     */
    public function compactUniqueVisitors($pageId = null, $days = 90)
    {
        $pagesDir = $this->storagePath . '/pages';
        if (!is_dir($pagesDir)) {
            return 0;
        }

        $cutoff = time() - ($days * 86400);
        $removed = 0;

        $files = $pageId
            ? [$pagesDir . '/' . $pageId . '_unique.json']
            : @glob($pagesDir . '/*_unique.json');

        if ($files === false) return 0;

        foreach ($files as $file) {
            if (!file_exists($file)) continue;
            $data = json_decode(@file_get_contents($file), true) ?: [];
            $before = count($data);
            $data = array_filter($data, function ($ts) use ($cutoff) {
                return $ts > $cutoff;
            });
            $removed += $before - count($data);
            file_put_contents($file, json_encode($data), LOCK_EX);
        }

        $this->logger->info('Unique visitors compacted', ['removed' => $removed, 'days' => $days]);
        return $removed;
    }

    /**
     * 清理旧日统计文件
     */
    public function cleanupDailyStats($days = 90)
    {
        $dailyBase = $this->storagePath . '/daily';
        if (!is_dir($dailyBase)) {
            return 0;
        }

        $cutoff = date('Y-m-d', strtotime("-{$days} days"));
        $removed = 0;

        $dirs = @glob($dailyBase . '/*', GLOB_ONLYDIR);
        if ($dirs === false) return 0;

        foreach ($dirs as $dir) {
            $files = @glob($dir . '/*.json');
            if ($files === false) continue;

            foreach ($files as $file) {
                $date = basename($file, '.json');
                if ($date < $cutoff) {
                    @unlink($file);
                    $removed++;
                }
            }
            if (count(@glob($dir . '/*') ?: []) === 0) {
                @rmdir($dir);
            }
        }

        $this->logger->info('Daily stats cleaned', ['removed' => $removed, 'days' => $days]);
        return $removed;
    }

    /**
     * 加载 JSON 文件
     */
    private function loadJsonFile($file)
    {
        if (!file_exists($file)) {
            return [];
        }
        $content = @file_get_contents($file);
        if ($content === false) {
            return [];
        }
        $decoded = json_decode($content, true);
        return is_array($decoded) ? $decoded : [];
    }
}
