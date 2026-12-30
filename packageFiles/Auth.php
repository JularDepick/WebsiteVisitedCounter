<?php
/**
 * 认证管理器
 */
class Auth
{
    private static $instance = null;
    private $config;
    private $logger;
    private $sessionStarted = false;
    private $attemptsDir;

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->attemptsDir = $this->config->get('storage.path', __DIR__) . '/login_attempts';
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 启动会话
     */
    private function startSession()
    {
        if (!$this->sessionStarted && session_status() === PHP_SESSION_NONE) {
            $params = [
                'httponly' => true,
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'samesite' => 'Strict',
            ];
            session_set_cookie_params($params);
            session_start();
            $this->sessionStarted = true;
        }
    }

    /**
     * 检查是否需要认证
     */
    public function isAuthRequired()
    {
        return !empty($this->config->get('auth.username')) && !empty($this->config->get('auth.password'));
    }

    /**
     * 检查是否已登录
     */
    public function isLoggedIn()
    {
        if (!$this->isAuthRequired()) {
            return true;
        }

        $this->startSession();
        if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return false;
        }

        // 检查会话是否过期
        if ($this->isSessionExpired()) {
            $this->logout();
            return false;
        }

        return true;
    }

    /**
     * 验证登录凭据
     */
    public function login($username, $password)
    {
        if (!$this->isAuthRequired()) {
            return true;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        // 检查是否被锁定（基于文件，防绕过）
        if ($this->isLocked($ip)) {
            $this->logger->warning('Login attempt blocked (locked)', ['username' => $username, 'ip' => $ip]);
            return 'locked';
        }

        $configUsername = $this->config->get('auth.username');
        $configPassword = $this->config->get('auth.password');

        // 使用password_verify验证（安全，防止hash-as-password绕过）
        if ($username === $configUsername && password_verify($password, $configPassword)) {
            $this->startSession();
            session_regenerate_id(true); // 防止会话固定
            $_SESSION['logged_in'] = true;
            $_SESSION['login_time'] = time();
            $_SESSION['ip'] = $ip;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // 登录后轮换CSRF
            $this->clearLoginAttempts($ip);

            $this->logger->info('User logged in', ['username' => $username, 'ip' => $ip]);
            return true;
        }

        // 兼容明文密码（向后兼容）
        if ($username === $configUsername && $password === $configPassword) {
            $this->startSession();
            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            $_SESSION['login_time'] = time();
            $_SESSION['ip'] = $ip;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $this->clearLoginAttempts($ip);

            $this->logger->info('User logged in (plaintext)', ['username' => $username, 'ip' => $ip]);
            return true;
        }

        // 记录失败尝试（基于文件）
        $this->recordLoginAttempt($ip);
        $this->logger->warning('Login failed', ['username' => $username, 'ip' => $ip]);
        return false;
    }

    /**
     * 登出
     */
    public function logout()
    {
        $this->startSession();
        $this->logger->info('User logged out', ['username' => $_SESSION['username'] ?? 'unknown']);
        session_destroy();
        $this->sessionStarted = false;
    }

    /**
     * 检查会话是否过期
     */
    public function isSessionExpired()
    {
        $timeout = $this->config->get('auth.session_timeout', 3600);
        $this->startSession();

        if (empty($_SESSION['login_time'])) {
            return true;
        }

        return (time() - $_SESSION['login_time']) > $timeout;
    }

    /**
     * 验证请求（用于API）
     */
    public function validateRequest()
    {
        if (!$this->isAuthRequired()) {
            return true;
        }

        // 检查Basic Auth
        if (isset($_SERVER['PHP_AUTH_USER']) && isset($_SERVER['PHP_AUTH_PW'])) {
            return $this->login($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']) === true;
        }

        // 检查API密钥（优先从Authorization头读取）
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
        if (!empty($apiKey)) {
            return $this->validateApiKey($apiKey);
        }

        return false;
    }

    /**
     * 验证API密钥（时序安全）
     */
    private function validateApiKey($apiKey)
    {
        $configApiKey = $this->config->get('security.api_key');
        if (empty($configApiKey)) {
            return false; // 空密钥时拒绝（不再默认通过）
        }
        return hash_equals($configApiKey, $apiKey);
    }

    /**
     * 生成密码哈希
     */
    public static function hashPassword($password)
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * 检查IP是否被锁定（基于文件，防session绕过）
     */
    private function isLocked($ip)
    {
        $this->ensureAttemptsDirectory();
        $file = $this->getAttemptFile($ip);

        if (!file_exists($file)) {
            return false;
        }

        $data = json_decode(@file_get_contents($file), true);
        if (!$data) {
            return false;
        }

        $maxAttempts = $this->config->get('auth.max_login_attempts', 5);
        $lockoutTime = $this->config->get('auth.lockout_time', 900);

        if ($data['count'] >= $maxAttempts) {
            if ((time() - $data['first_attempt']) < $lockoutTime) {
                return true;
            }
            // 锁定时间已过，清除
            @unlink($file);
        }

        return false;
    }

    /**
     * 记录登录失败尝试（基于文件）
     */
    private function recordLoginAttempt($ip)
    {
        $this->ensureAttemptsDirectory();
        $file = $this->getAttemptFile($ip);

        $data = ['count' => 0, 'first_attempt' => time()];
        if (file_exists($file)) {
            $existing = json_decode(@file_get_contents($file), true);
            if ($existing && (time() - $existing['first_attempt']) < 900) {
                $data = $existing;
            }
        }

        $data['count']++;
        file_put_contents($file, json_encode($data), LOCK_EX);
    }

    /**
     * 清除登录尝试记录
     */
    private function clearLoginAttempts($ip)
    {
        $file = $this->getAttemptFile($ip);
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    /**
     * 获取尝试记录文件路径
     */
    private function getAttemptFile($ip)
    {
        return $this->attemptsDir . '/' . hash('sha256', $ip) . '.json';
    }

    /**
     * 确保尝试目录存在
     */
    private function ensureAttemptsDirectory()
    {
        if (!is_dir($this->attemptsDir)) {
            @mkdir($this->attemptsDir, 0755, true);
        }
    }

    /**
     * 生成CSRF Token
     */
    public function generateCsrfToken()
    {
        $this->startSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * 验证CSRF Token
     */
    public function validateCsrfToken($token)
    {
        $this->startSession();
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * 获取CSRF隐藏字段HTML
     */
    public function getCsrfField()
    {
        $token = $this->generateCsrfToken();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    /**
     * 显示登录页面
     */
    public function showLoginPage($error = '')
    {
        $csrfField = $this->getCsrfField();
        ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - 访问计数器</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center">
    <div class="bg-white p-8 rounded-lg shadow-md w-full max-w-md">
        <h1 class="text-2xl font-bold text-center text-gray-800 mb-6">
            <i class="fa fa-lock mr-2"></i>访问计数器
        </h1>

        <?php if ($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="">
            <?php echo $csrfField; ?>
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-bold mb-2" for="username">
                    用户名
                </label>
                <input class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                       id="username" name="username" type="text" required autofocus>
            </div>
            <div class="mb-6">
                <label class="block text-gray-700 text-sm font-bold mb-2" for="password">
                    密码
                </label>
                <input class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                       id="password" name="password" type="password" required>
            </div>
            <div class="flex items-center justify-between">
                <button class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline w-full"
                        type="submit">
                    登录
                </button>
            </div>
        </form>
    </div>
</body>
</html>
        <?php
        exit;
    }
}
