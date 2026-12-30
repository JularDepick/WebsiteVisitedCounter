<?php
/**
 * 备份管理器
 */
class BackupManager
{
    private static $instance = null;
    private $config;
    private $logger;
    private $storagePath;
    private $backupPath;

    private function __construct()
    {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->storagePath = $this->config->get('storage.path', __DIR__);
        $this->backupPath = $this->storagePath . '/backups';
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 创建备份
     */
    public function backup()
    {
        $this->ensureBackupDirectory();

        $timestamp = date('Y-m-d_H-i-s');
        $backupFile = $this->backupPath . "/backup_{$timestamp}.zip";

        $items = ['pages', 'daily', 'stats', 'settings.php', 'VERSION'];

        $zip = new ZipArchive();
        if ($zip->open($backupFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->logger->error('Failed to create backup file', ['file' => $backupFile]);
            return false;
        }

        foreach ($items as $item) {
            $fullPath = $this->storagePath . '/' . $item;
            if (is_dir($fullPath)) {
                $this->addDirectoryToZip($zip, $fullPath, $item);
            } elseif (file_exists($fullPath)) {
                $zip->addFile($fullPath, $item);
            }
        }

        $zip->close();

        $this->recordBackup($backupFile);
        $this->logger->info('Backup created', ['file' => $backupFile, 'size' => filesize($backupFile)]);

        return $backupFile;
    }

    /**
     * 添加目录到ZIP
     */
    private function addDirectoryToZip($zip, $dir, $basePath)
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = $basePath . '/' . substr($filePath, strlen($dir) + 1);
                $zip->addFile($filePath, $relativePath);
            }
        }
    }

    /**
     * 记录备份信息
     */
    private function recordBackup($backupFile)
    {
        $indexFile = $this->backupPath . '/index.json';
        $backups = [];

        if (file_exists($indexFile)) {
            $backups = json_decode(@file_get_contents($indexFile), true) ?: [];
        }

        $backups[] = [
            'file' => basename($backupFile),
            'size' => filesize($backupFile),
            'created_at' => time(),
        ];

        $maxRecords = $this->config->get('backup.max_records', 30);
        if (count($backups) > $maxRecords) {
            $backups = array_slice($backups, -$maxRecords);
        }

        file_put_contents($indexFile, json_encode($backups, JSON_PRETTY_PRINT), LOCK_EX);
    }

    /**
     * 获取备份列表
     */
    public function getBackups()
    {
        $indexFile = $this->backupPath . '/index.json';
        if (!file_exists($indexFile)) {
            return [];
        }

        $backups = json_decode(@file_get_contents($indexFile), true) ?: [];

        usort($backups, function($a, $b) {
            return $b['created_at'] - $a['created_at'];
        });

        return $backups;
    }

    /**
     * 验证备份文件名（防止路径遍历）
     */
    private function sanitizeBackupFile($file)
    {
        // 只保留文件名部分
        $file = basename($file);
        // 只允许backup_开头的.zip文件
        if (!preg_match('/^backup_[0-9\-_]+\.zip$/', $file)) {
            return false;
        }
        return $file;
    }

    /**
     * 恢复备份
     */
    public function restore($backupFile)
    {
        $sanitized = $this->sanitizeBackupFile($backupFile);
        if ($sanitized === false) {
            $this->logger->error('Invalid backup filename', ['file' => $backupFile]);
            return false;
        }

        $fullPath = $this->backupPath . '/' . $sanitized;

        if (!file_exists($fullPath)) {
            $this->logger->error('Backup file not found', ['file' => $sanitized]);
            return false;
        }

        $zip = new ZipArchive();
        if ($zip->open($fullPath) !== true) {
            $this->logger->error('Failed to open backup file', ['file' => $sanitized]);
            return false;
        }

        // 解压到临时目录（安全临时目录名）
        $tempDir = $this->storagePath . '/.restore_temp_' . bin2hex(random_bytes(8));
        @mkdir($tempDir, 0755, true);

        // 安全解压：检查每个条目防止Zip Slip
        $allowedItems = ['pages', 'daily', 'stats', 'settings.php', 'VERSION'];
        $safe = true;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            // 检查路径遍历
            if (strpos($name, '..') !== false || strpos($name, '/') === 0) {
                $this->logger->warning('Zip Slip detected in backup', ['entry' => $name]);
                $safe = false;
                break;
            }
            // 检查是否在允许的项目内
            $topLevel = explode('/', $name)[0];
            if (!in_array($topLevel, $allowedItems) && !empty($name)) {
                $this->logger->warning('Unexpected entry in backup', ['entry' => $name]);
                $safe = false;
                break;
            }
        }

        if (!$safe) {
            $zip->close();
            $this->removeDirectory($tempDir);
            return false;
        }

        $zip->extractTo($tempDir);
        $zip->close();

        // 恢复文件
        foreach ($allowedItems as $item) {
            $source = $tempDir . '/' . $item;
            $destination = $this->storagePath . '/' . $item;

            if (is_dir($source)) {
                $this->copyDirectory($source, $destination);
            } elseif (file_exists($source)) {
                copy($source, $destination);
            }
        }

        $this->removeDirectory($tempDir);
        $this->logger->info('Backup restored', ['file' => $sanitized]);

        return true;
    }

    /**
     * 复制目录
     */
    private function copyDirectory($source, $destination)
    {
        if (!is_dir($destination)) {
            @mkdir($destination, 0755, true);
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            $target = $destination . '/' . $file->getSubPathName();
            if ($file->isDir()) {
                @mkdir($target, 0755, true);
            } else {
                copy($file->getRealPath(), $target);
            }
        }
    }

    /**
     * 删除目录
     */
    private function removeDirectory($dir)
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }

        rmdir($dir);
    }

    /**
     * 删除备份
     */
    public function delete($backupFile)
    {
        $sanitized = $this->sanitizeBackupFile($backupFile);
        if ($sanitized === false) {
            $this->logger->error('Invalid backup filename for delete', ['file' => $backupFile]);
            return false;
        }

        $fullPath = $this->backupPath . '/' . $sanitized;

        if (!file_exists($fullPath)) {
            return false;
        }

        // 确认是备份目录内的文件
        $realPath = realpath($fullPath);
        $backupReal = realpath($this->backupPath);
        if ($realPath === false || $backupReal === false || strpos($realPath, $backupReal) !== 0) {
            $this->logger->error('Path traversal attempt in delete', ['file' => $backupFile]);
            return false;
        }

        unlink($realPath);

        // 更新索引
        $indexFile = $this->backupPath . '/index.json';
        if (file_exists($indexFile)) {
            $backups = json_decode(@file_get_contents($indexFile), true) ?: [];
            $backups = array_filter($backups, function($b) use ($sanitized) {
                return $b['file'] !== $sanitized;
            });
            file_put_contents($indexFile, json_encode(array_values($backups), JSON_PRETTY_PRINT), LOCK_EX);
        }

        $this->logger->info('Backup deleted', ['file' => $sanitized]);
        return true;
    }

    /**
     * 清理过期备份
     */
    public function cleanup()
    {
        $retentionDays = $this->config->get('backup.retention_days', 30);
        $cutoff = time() - ($retentionDays * 86400);
        $removed = 0;

        $backups = $this->getBackups();
        foreach ($backups as $backup) {
            if ($backup['created_at'] < $cutoff) {
                $this->delete($backup['file']);
                $removed++;
            }
        }

        $this->logger->info('Backup cleanup completed', ['removed' => $removed, 'retention_days' => $retentionDays]);

        return $removed;
    }

    /**
     * 确保备份目录存在
     */
    private function ensureBackupDirectory()
    {
        if (!is_dir($this->backupPath)) {
            @mkdir($this->backupPath, 0755, true);
        }
    }

    /**
     * 获取备份统计
     */
    public function getStats()
    {
        $backups = $this->getBackups();
        $totalSize = 0;

        foreach ($backups as $backup) {
            $totalSize += $backup['size'];
        }

        return [
            'count' => count($backups),
            'total_size' => $totalSize,
            'total_size_formatted' => $this->formatSize($totalSize),
            'retention_days' => $this->config->get('backup.retention_days', 30),
        ];
    }

    /**
     * 格式化文件大小
     */
    private function formatSize($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }
}
