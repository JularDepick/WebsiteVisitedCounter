<?php
/**
 * 缓存管理器
 */
class Cache
{
    private static $instance = null;
    private $config;
    private $cacheDir;
    private $enabled;
    private $ttl;
    private $type;
    private $stats = [
        'hits' => 0,
        'misses' => 0,
        'writes' => 0,
        'deletes' => 0,
    ];

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->cacheDir = $this->config->get('storage.path', __DIR__) . '/cache';
        $this->enabled = $this->config->get('cache.enabled', true); // 默认开启
        $this->ttl = $this->config->get('cache.ttl', 300);
        $this->type = $this->config->get('cache.type', 'file');

        if ($this->enabled && $this->type === 'file') {
            $this->ensureCacheDirectory();
        }
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function ensureCacheDirectory()
    {
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }

    /**
     * 获取缓存
     */
    public function get($key)
    {
        if (!$this->enabled) {
            return null;
        }

        $value = null;

        if ($this->type === 'apcu' && function_exists('apcu_fetch')) {
            $success = false;
            $value = apcu_fetch($key, $success);
            if (!$success) {
                $value = null;
            }
        } else {
            $value = $this->getFileCache($key);
        }

        // 统计
        if ($value !== null) {
            $this->stats['hits']++;
        } else {
            $this->stats['misses']++;
        }

        return $value;
    }

    /**
     * 设置缓存
     */
    public function set($key, $value, $ttl = null)
    {
        if (!$this->enabled) {
            return false;
        }

        if ($ttl === null) {
            $ttl = $this->ttl;
        }

        $result = false;

        if ($this->type === 'apcu' && function_exists('apcu_store')) {
            $result = apcu_store($key, $value, $ttl);
        } else {
            $result = $this->setFileCache($key, $value, $ttl);
        }

        if ($result) {
            $this->stats['writes']++;
        }

        return $result;
    }

    /**
     * 删除缓存
     */
    public function delete($key)
    {
        if (!$this->enabled) {
            return false;
        }

        $result = false;

        if ($this->type === 'apcu' && function_exists('apcu_delete')) {
            $result = apcu_delete($key);
        } else {
            $result = $this->deleteFileCache($key);
        }

        if ($result) {
            $this->stats['deletes']++;
        }

        return $result;
    }

    /**
     * 清空所有缓存
     */
    public function clear()
    {
        if (!$this->enabled) {
            return false;
        }

        if ($this->type === 'apcu' && function_exists('apcu_clear_cache')) {
            return apcu_clear_cache();
        }

        return $this->clearFileCache();
    }

    /**
     * 获取文件缓存
     */
    private function getFileCache($key)
    {
        $cacheFile = $this->getCacheFile($key);
        
        if (!file_exists($cacheFile)) {
            return null;
        }

        $data = json_decode(file_get_contents($cacheFile), true);
        
        if ($data === null || time() > $data['expires_at']) {
            $this->deleteFileCache($key);
            return null;
        }

        return $data['value'];
    }

    /**
     * 设置文件缓存
     */
    private function setFileCache($key, $value, $ttl)
    {
        $cacheFile = $this->getCacheFile($key);
        
        $data = [
            'value' => $value,
            'expires_at' => time() + $ttl,
            'created_at' => time(),
        ];

        return file_put_contents($cacheFile, json_encode($data)) !== false;
    }

    /**
     * 删除文件缓存
     */
    private function deleteFileCache($key)
    {
        $cacheFile = $this->getCacheFile($key);
        
        if (file_exists($cacheFile)) {
            return unlink($cacheFile);
        }

        return true;
    }

    /**
     * 清空文件缓存
     */
    private function clearFileCache()
    {
        if (!is_dir($this->cacheDir)) {
            return true;
        }

        $files = glob($this->cacheDir . '/*.cache');
        foreach ($files as $file) {
            unlink($file);
        }

        return true;
    }

    /**
     * 获取缓存文件路径
     */
    private function getCacheFile($key)
    {
        return $this->cacheDir . '/' . md5($key) . '.cache';
    }

    /**
     * 检查缓存是否启用
     */
    public function isEnabled()
    {
        return $this->enabled;
    }

    /**
     * 获取缓存统计
     */
    public function getStats()
    {
        $total = $this->stats['hits'] + $this->stats['misses'];
        $hitRate = $total > 0 ? round(($this->stats['hits'] / $total) * 100, 2) : 0;

        return [
            'enabled' => $this->enabled,
            'type' => $this->type,
            'ttl' => $this->ttl,
            'hits' => $this->stats['hits'],
            'misses' => $this->stats['misses'],
            'writes' => $this->stats['writes'],
            'deletes' => $this->stats['deletes'],
            'hit_rate' => $hitRate,
        ];
    }

    /**
     * 重置统计
     */
    public function resetStats()
    {
        $this->stats = [
            'hits' => 0,
            'misses' => 0,
            'writes' => 0,
            'deletes' => 0,
        ];
    }

    /**
     * 预热缓存
     */
    public function warmUp($keys)
    {
        if (!$this->enabled) {
            return 0;
        }

        $warmed = 0;
        foreach ($keys as $key => $loader) {
            if ($this->get($key) === null) {
                $value = $loader();
                if ($value !== null) {
                    $this->set($key, $value);
                    $warmed++;
                }
            }
        }

        return $warmed;
    }

    /**
     * 获取缓存大小
     */
    public function getSize()
    {
        if (!$this->enabled || $this->type !== 'file') {
            return 0;
        }

        if (!is_dir($this->cacheDir)) {
            return 0;
        }

        $size = 0;
        $files = glob($this->cacheDir . '/*.cache');
        foreach ($files as $file) {
            $size += filesize($file);
        }

        return $size;
    }

    /**
     * 清理过期缓存
     */
    public function cleanup()
    {
        if (!$this->enabled || $this->type !== 'file') {
            return 0;
        }

        if (!is_dir($this->cacheDir)) {
            return 0;
        }

        $removed = 0;
        $files = glob($this->cacheDir . '/*.cache');
        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true);
            if ($data && time() > $data['expires_at']) {
                unlink($file);
                $removed++;
            }
        }

        return $removed;
    }
}
