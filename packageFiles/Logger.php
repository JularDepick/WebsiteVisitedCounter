<?php
/**
 * 日志记录器
 */
class Logger
{
    private static $instance = null;
    private $logPath;
    private $maxSize;
    private $level;

    private function __construct()
    {
        $config = Config::getInstance();
        $this->logPath = $config->get('logging.path', __DIR__ . '/logs');
        $this->maxSize = $config->get('logging.max_size', 1024 * 1024);
        $this->level = $config->get('logging.level', 'info');
        $this->ensureLogDirectory();
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function ensureLogDirectory()
    {
        if (!is_dir($this->logPath)) {
            mkdir($this->logPath, 0755, true);
        }
    }

    public function log($level, $message, $context = [])
    {
        if (!$this->shouldLog($level)) {
            return;
        }

        $timestamp = date('Y-m-d H:i:s');
        $levelStr = strtoupper($level);
        $contextStr = !empty($context) ? ' ' . json_encode($context) : '';
        $logEntry = "[{$timestamp}] [{$levelStr}] {$message}{$contextStr}" . PHP_EOL;

        $logFile = $this->getLogFile();
        file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }

    public function debug($message, $context = [])
    {
        $this->log('debug', $message, $context);
    }

    public function info($message, $context = [])
    {
        $this->log('info', $message, $context);
    }

    public function warning($message, $context = [])
    {
        $this->log('warning', $message, $context);
    }

    public function error($message, $context = [])
    {
        $this->log('error', $message, $context);
    }

    private function shouldLog($level)
    {
        $levels = ['debug', 'info', 'warning', 'error'];
        $currentLevelIndex = array_search($this->level, $levels);
        $messageLevelIndex = array_search($level, $levels);
        return $messageLevelIndex >= $currentLevelIndex;
    }

    private function getLogFile()
    {
        $date = date('Y-m-d');
        $logFile = $this->logPath . "/visited_{$date}.log";
        
        // 检查文件大小，如果超过最大大小则创建新文件
        if (file_exists($logFile) && filesize($logFile) > $this->maxSize) {
            $counter = 1;
            while (file_exists($this->logPath . "/visited_{$date}_{$counter}.log")) {
                $counter++;
            }
            $logFile = $this->logPath . "/visited_{$date}_{$counter}.log";
        }

        return $logFile;
    }

    public function getLogs($date = null, $lines = 100)
    {
        if ($date === null) {
            $date = date('Y-m-d');
        }

        $logFile = $this->logPath . "/visited_{$date}.log";
        if (!file_exists($logFile)) {
            return [];
        }

        $content = file_get_contents($logFile);
        $logLines = explode(PHP_EOL, $content);
        $logLines = array_filter($logLines);
        
        return array_slice($logLines, -$lines);
    }
}
