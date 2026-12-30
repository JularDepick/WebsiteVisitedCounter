<?php
/**
 * 存储管理器
 */
class Storage
{
    private static $instance = null;
    private $config;
    private $logger;
    private $cache;
    private $filePath;
    private $lockFile;

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->cache = Cache::getInstance();
        
        $storagePath = $this->config->get('storage.path', __DIR__);
        $filename = $this->config->get('storage.filename', 'visited_count.num');
        $lockFilename = $this->config->get('storage.lock_file', 'visited_count.lock');
        
        $this->filePath = $storagePath . '/' . $filename;
        $this->lockFile = $storagePath . '/' . $lockFilename;
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 读取计数
     */
    public function read()
    {
        // 尝试从缓存获取
        $cached = $this->cache->get('visited_count');
        if ($cached !== null) {
            $this->logger->debug('Count retrieved from cache', ['count' => $cached]);
            return $cached;
        }

        // 从文件读取（使用共享锁）
        if (!file_exists($this->filePath)) {
            $this->logger->info('Count file not found, returning 0');
            return 0;
        }

        $lock = $this->acquireLock(false); // 共享锁
        if (!$lock) {
            $this->logger->warning('Failed to acquire read lock, reading without lock');
            $content = file_get_contents($this->filePath);
        } else {
            $content = file_get_contents($this->filePath);
            $this->releaseLock($lock);
        }

        if ($content === false) {
            $this->logger->error('Failed to read count file');
            return 0;
        }

        $count = trim($content);
        $count = is_numeric($count) ? (int)$count : 0;

        // 缓存结果
        $this->cache->set('visited_count', $count);

        $this->logger->debug('Count read from file', ['count' => $count]);
        return $count;
    }

    /**
     * 增加计数
     */
    public function increment()
    {
        $lock = $this->acquireLock();
        if (!$lock) {
            $this->logger->error('Failed to acquire lock');
            return false;
        }

        try {
            // 直接读取文件，不使用缓存（避免竞态条件）
            if (!file_exists($this->filePath)) {
                $count = 0;
            } else {
                $content = file_get_contents($this->filePath);
                $count = $content !== false ? (int)trim($content) : 0;
            }

            $count++;

            $result = file_put_contents($this->filePath, $count, LOCK_EX);

            if ($result === false) {
                $this->logger->error('Failed to write count file');
                return false;
            }

            // 更新缓存
            $this->cache->set('visited_count', $count);

            $this->logger->info('Count incremented', ['new_count' => $count]);
            return $count;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * 重置计数
     */
    public function reset($value = 0)
    {
        $lock = $this->acquireLock();
        if (!$lock) {
            $this->logger->error('Failed to acquire lock');
            return false;
        }

        try {
            $result = file_put_contents($this->filePath, $value, LOCK_EX);

            if ($result === false) {
                $this->logger->error('Failed to write count file');
                return false;
            }

            // 更新缓存
            $this->cache->set('visited_count', $value);

            $this->logger->info('Count reset', ['new_count' => $value]);
            return $value;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * 批量操作
     */
    public function batch($operations)
    {
        $lock = $this->acquireLock();
        if (!$lock) {
            $this->logger->error('Failed to acquire lock');
            return false;
        }

        try {
            // 直接读取文件，不使用缓存
            if (!file_exists($this->filePath)) {
                $count = 0;
            } else {
                $content = file_get_contents($this->filePath);
                $count = $content !== false ? (int)trim($content) : 0;
            }

            $results = [];

            foreach ($operations as $operation) {
                switch ($operation['type']) {
                    case 'increment':
                        $count++;
                        $results[] = ['type' => 'increment', 'count' => $count];
                        break;
                    case 'decrement':
                        $count = max(0, $count - 1);
                        $results[] = ['type' => 'decrement', 'count' => $count];
                        break;
                    case 'set':
                        $count = max(0, (int)$operation['value']);
                        $results[] = ['type' => 'set', 'count' => $count];
                        break;
                    default:
                        $this->logger->warning('Unknown operation type', ['type' => $operation['type']]);
                }
            }

            $result = file_put_contents($this->filePath, $count, LOCK_EX);

            if ($result === false) {
                $this->logger->error('Failed to write count file');
                return false;
            }

            // 更新缓存
            $this->cache->set('visited_count', $count);

            $this->logger->info('Batch operations completed', ['final_count' => $count]);
            return ['count' => $count, 'operations' => $results];
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * 获取统计信息
     */
    public function getStats()
    {
        $count = $this->read();
        $fileExists = file_exists($this->filePath);
        $fileSize = $fileExists ? filesize($this->filePath) : 0;
        $lastModified = $fileExists ? filemtime($this->filePath) : null;

        return [
            'count' => $count,
            'file_exists' => $fileExists,
            'file_size' => $fileSize,
            'last_modified' => $lastModified,
            'cache_enabled' => $this->cache->isEnabled(),
        ];
    }

    /**
     * 获取文件锁
     */
    private function acquireLock($exclusive = true)
    {
        $lock = fopen($this->lockFile, 'c');
        if ($lock === false) {
            return false;
        }

        $operation = $exclusive ? LOCK_EX : LOCK_SH;

        // 非阻塞模式，避免死锁
        if (!flock($lock, $operation | LOCK_NB)) {
            fclose($lock);
            return false;
        }

        return $lock;
    }

    /**
     * 释放文件锁
     */
    private function releaseLock($lock)
    {
        if ($lock !== false) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * 检查存储是否可用
     */
    public function isAvailable()
    {
        $dir = dirname($this->filePath);
        return is_dir($dir) && is_writable($dir);
    }
}
