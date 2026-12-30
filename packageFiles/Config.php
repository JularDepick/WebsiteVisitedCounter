<?php
/**
 * 配置加载器
 */
class Config
{
    private static $instance = null;
    private $config = [];
    private $configFile;

    private function __construct()
    {
        $this->configFile = __DIR__ . '/settings.php';
        $this->load();
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function load()
    {
        if (file_exists($this->configFile)) {
            $this->config = require $this->configFile;
        }
    }

    public function get($key, $default = null)
    {
        $keys = explode('.', $key);
        $value = $this->config;

        foreach ($keys as $k) {
            if (isset($value[$k])) {
                $value = $value[$k];
            } else {
                return $default;
            }
        }

        return $value;
    }

    public function set($key, $value)
    {
        $keys = explode('.', $key);
        $config = &$this->config;

        foreach ($keys as $k) {
            if (!isset($config[$k])) {
                $config[$k] = [];
            }
            $config = &$config[$k];
        }

        $config = $value;
    }

    public function all()
    {
        return $this->config;
    }

    public function reload()
    {
        $this->load();
    }
}
