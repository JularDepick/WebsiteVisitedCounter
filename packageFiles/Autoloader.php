<?php
/**
 * PSR-4 自动加载器
 */

class Autoloader
{
    private static $instance = null;
    private $namespaceMap = [];
    private $classMap = [];

    private function __construct()
    {
        $this->register();
        $this->registerClassMap();
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 注册自动加载函数
     */
    private function register()
    {
        spl_autoload_register([$this, 'loadClass']);
    }

    /**
     * 注册类映射（性能优化）
     */
    private function registerClassMap()
    {
        $this->classMap = [
            'Config' => __DIR__ . '/Config.php',
            'Logger' => __DIR__ . '/Logger.php',
            'Security' => __DIR__ . '/Security.php',
            'Cache' => __DIR__ . '/Cache.php',
            'Storage' => __DIR__ . '/Storage.php',
            'VisitorTracker' => __DIR__ . '/VisitorTracker.php',
            'BadgeGenerator' => __DIR__ . '/BadgeGenerator.php',
            'GeoTracker' => __DIR__ . '/GeoTracker.php',
            'UserAgentParser' => __DIR__ . '/UserAgentParser.php',
            'BackupManager' => __DIR__ . '/BackupManager.php',
            'Auth' => __DIR__ . '/Auth.php',
            'Autoloader' => __DIR__ . '/Autoloader.php',
        ];
    }

    /**
     * 加载类
     */
    public function loadClass($className)
    {
        // 优先使用类映射
        if (isset($this->classMap[$className])) {
            $file = $this->classMap[$className];
            if (file_exists($file)) {
                require_once $file;
                return true;
            }
        }

        // 尝试命名空间映射
        foreach ($this->namespaceMap as $prefix => $baseDir) {
            $len = strlen($prefix);
            if (strncmp($prefix, $className, $len) !== 0) {
                continue;
            }

            $relativeClass = substr($className, $len);
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

            if (file_exists($file)) {
                require_once $file;
                return true;
            }
        }

        // 尝试直接加载（兼容旧代码）
        $file = __DIR__ . '/' . $className . '.php';
        if (file_exists($file)) {
            require_once $file;
            return true;
        }

        return false;
    }

    /**
     * 添加命名空间映射
     */
    public function addNamespace($prefix, $baseDir)
    {
        $prefix = trim($prefix, '\\') . '\\';
        $baseDir = rtrim($baseDir, '/') . '/';
        $this->namespaceMap[$prefix] = $baseDir;
    }

    /**
     * 添加类映射
     */
    public function addClassMap($className, $filePath)
    {
        $this->classMap[$className] = $filePath;
    }

    /**
     * 获取所有已注册的类
     */
    public function getRegisteredClasses()
    {
        return array_keys($this->classMap);
    }
}

// 自动初始化
Autoloader::getInstance();
