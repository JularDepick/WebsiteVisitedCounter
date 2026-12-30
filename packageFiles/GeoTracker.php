<?php
/**
 * 地理位置追踪器
 */
class GeoTracker
{
    private static $instance = null;
    private $config;
    private $logger;
    private $cache;
    private $apiUrl = 'http://ip-api.com/json/{ip}?fields=status,country,countryCode,region,regionName,city,lat,lon,timezone,isp';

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
     * 获取IP地理位置信息
     */
    public function getLocation($ip)
    {
        // 本地IP返回默认值
        if ($this->isLocalIp($ip)) {
            return $this->getDefaultLocation();
        }

        // 检查缓存
        $cacheKey = 'geo_' . md5($ip);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        // 调用API
        $location = $this->fetchLocation($ip);

        // 缓存结果（24小时）
        if ($location) {
            $this->cache->set($cacheKey, $location, 86400);
        }

        return $location;
    }

    /**
     * 从API获取位置信息
     */
    private function fetchLocation($ip)
    {
        $url = str_replace('{ip}', $ip, $this->apiUrl);

        $context = stream_context_create([
            'http' => [
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            $this->logger->warning('Geo API request failed', ['ip' => $ip]);
            return $this->getDefaultLocation();
        }

        $data = json_decode($response, true);

        if (!$data || $data['status'] !== 'success') {
            $this->logger->warning('Geo API returned error', ['ip' => $ip, 'response' => $response]);
            return $this->getDefaultLocation();
        }

        return [
            'country' => $data['country'] ?? 'Unknown',
            'country_code' => $data['countryCode'] ?? 'XX',
            'region' => $data['regionName'] ?? '',
            'city' => $data['city'] ?? '',
            'latitude' => $data['lat'] ?? 0,
            'longitude' => $data['lon'] ?? 0,
            'timezone' => $data['timezone'] ?? '',
            'isp' => $data['isp'] ?? '',
        ];
    }

    /**
     * 检查是否为本地IP
     */
    private function isLocalIp($ip)
    {
        return in_array($ip, ['127.0.0.1', '::1', '0.0.0.0']) ||
               filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * 获取默认位置信息
     */
    private function getDefaultLocation()
    {
        return [
            'country' => 'Unknown',
            'country_code' => 'XX',
            'region' => '',
            'city' => '',
            'latitude' => 0,
            'longitude' => 0,
            'timezone' => '',
            'isp' => '',
        ];
    }

    /**
     * 获取国家统计
     */
    public function getCountryStats($storagePath)
    {
        $countryFile = $storagePath . '/stats/country.json';
        if (!file_exists($countryFile)) {
            return [];
        }

        $data = json_decode(file_get_contents($countryFile), true);
        arsort($data);
        return $data;
    }

    /**
     * 记录国家访问
     */
    public function recordCountryVisit($storagePath, $countryCode)
    {
        $statsDir = $storagePath . '/stats';
        if (!is_dir($statsDir)) {
            mkdir($statsDir, 0755, true);
        }

        $countryFile = $statsDir . '/country.json';
        $data = [];

        if (file_exists($countryFile)) {
            $data = json_decode(file_get_contents($countryFile), true) ?: [];
        }

        if (!isset($data[$countryCode])) {
            $data[$countryCode] = 0;
        }
        $data[$countryCode]++;

        file_put_contents($countryFile, json_encode($data), LOCK_EX);
    }
}
