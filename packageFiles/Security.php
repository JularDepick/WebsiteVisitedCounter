<?php
/**
 * 安全防护类
 */
class Security
{
    private static $instance = null;
    private $config;
    private $logger;

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 验证API密钥（时序安全）
     */
    public function validateApiKey($apiKey)
    {
        $configApiKey = $this->config->get('security.api_key');

        // 空密钥时拒绝
        if (empty($configApiKey)) {
            return false;
        }

        return hash_equals($configApiKey, $apiKey);
    }

    /**
     * 检查请求频率限制（原子操作）
     */
    public function checkRateLimit($ip)
    {
        if (!$this->config->get('security.rate_limit.enabled', true)) {
            return true;
        }

        $maxRequests = $this->config->get('security.rate_limit.max_requests', 60);
        $timeWindow = $this->config->get('security.rate_limit.time_window', 60);

        $rateLimitFile = $this->getRateLimitFile($ip);

        // 使用文件锁保证原子性
        $fp = @fopen($rateLimitFile, 'c');
        if ($fp === false) {
            return true; // 无法创建锁文件，放行
        }

        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            return true;
        }

        $data = null;
        if (file_exists($rateLimitFile)) {
            $content = file_get_contents($rateLimitFile);
            $data = $content ? json_decode($content, true) : null;
        }

        if (!$data || (time() - $data['first_request']) > $timeWindow) {
            $data = ['requests' => 1, 'first_request' => time()];
            file_put_contents($rateLimitFile, json_encode($data), LOCK_EX);
            flock($fp, LOCK_UN);
            fclose($fp);
            return true;
        }

        if ($data['requests'] >= $maxRequests) {
            flock($fp, LOCK_UN);
            fclose($fp);
            $this->logger->warning('Rate limit exceeded', [
                'ip' => $ip,
                'requests' => $data['requests'],
                'max_requests' => $maxRequests,
            ]);
            return false;
        }

        $data['requests']++;
        file_put_contents($rateLimitFile, json_encode($data), LOCK_EX);
        flock($fp, LOCK_UN);
        fclose($fp);

        return true;
    }

    /**
     * 获取频率限制文件路径
     */
    private function getRateLimitFile($ip)
    {
        $rateLimitDir = $this->config->get('storage.path', __DIR__) . '/rate_limit';
        if (!is_dir($rateLimitDir)) {
            @mkdir($rateLimitDir, 0755, true);
        }
        return $rateLimitDir . '/' . hash('sha256', $ip) . '.json';
    }

    /**
     * 验证CORS源
     */
    public function validateOrigin($origin)
    {
        $allowedOrigins = $this->config->get('security.allowed_origins', []);

        if (empty($allowedOrigins)) {
            return false;
        }

        if (in_array('*', $allowedOrigins)) {
            return true;
        }

        return in_array($origin, $allowedOrigins);
    }

    /**
     * 设置CORS头
     */
    public function setCorsHeaders($origin = null)
    {
        if ($origin === null) {
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        }

        if (empty($origin)) {
            return;
        }

        if ($this->validateOrigin($origin)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
            header("Access-Control-Allow-Headers: Content-Type, Authorization");
            header("Access-Control-Max-Age: 86400");
            header("Access-Control-Allow-Credentials: true");
        } else {
            $this->logger->warning('CORS origin rejected', ['origin' => $origin]);
        }
    }

    /**
     * 获取客户端IP（仅信任REMOTE_ADDR）
     */
    public function getClientIp()
    {
        // 仅信任REMOTE_ADDR，防止IP伪造
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        // 处理IPv6映射的IPv4
        if (strpos($ip, '::ffff:') === 0) {
            $ip = substr($ip, 7);
        }

        // 验证IP格式
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }

        return '0.0.0.0';
    }
}
