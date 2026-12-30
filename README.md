# WebsiteVisitedCounter

一个功能完善的网站访问计数器系统，提供完整的API接口和前端管理面板。

## 功能特性

### 核心功能
- 访问计数（读取/增加/重置）
- 独立访客追踪（IP+UA指纹，15分钟冷却）
- 页面级统计（多页面独立计数）
- 批量操作支持

### 统计分析
- 日统计趋势图表
- 页面访问排名
- 地理位置统计（国家/城市）
- 浏览器/设备统计
- 实时在线访客

### 安全特性
- API密钥认证
- 请求频率限制
- CORS跨域支持（默认同源）
- 管理面板认证
- 输入数据验证

### 性能优化
- 文件缓存支持（默认开启）
- APCu内存缓存支持
- 读写分离文件锁
- PSR-4自动加载
- 缓存统计和预热
- SSE连接限制（默认50）

### 数据管理
- 自动数据备份（ZIP压缩）
- 备份恢复功能
- 过期备份自动清理
- 备份统计

### 可视化
- SVG计数徽章（支持自定义）
- 追踪像素（绕过广告拦截）
- Chart.js趋势图表
- 暗色主题支持

## 快速开始

### 1. 部署文件

将 `packageFiles` 目录上传到Web服务器。

### 2. 配置权限

确保以下目录可写：
- `pages/`、`daily/`、`cooldown/`、`stats/`
- `cache/`、`logs/`、`rate_limit/`

### 3. 配置（可选）

编辑 `settings.php` 设置：
- API密钥
- 管理面板认证
- 缓存策略
- 频率限制

### 4. 访问管理面板

打开 `index.html` 即可使用。

## API 使用

### 基础API

```bash
# 读取计数
curl "http://yourdomain/api.php?action=read"

# 增加计数
curl "http://yourdomain/api.php?action=increase"

# 追踪访问（推荐，带独立访客识别）
curl "http://yourdomain/api.php?action=track"

# 重置计数
curl "http://yourdomain/api.php?action=reset&value=0"

# 统计信息
curl "http://yourdomain/api.php?action=stats"

# 日统计
curl "http://yourdomain/api.php?action=daily&days=7"

# 页面排名
curl "http://yourdomain/api.php?action=pages"
```

### JavaScript API

```javascript
// 引入JS文件
<script src="visited_op.js"></script>

// 使用默认实例
const r = await visited.track();
console.log(r.count, r.unique);

// 获取统计
const stats = await visited.stats();

// 获取日统计
const daily = await visited.daily('default', 7);

// 获取页面排名
const pages = await visited.pages();

// 获取地理位置统计
const geo = await visited.geoStats();

// 获取浏览器统计
const browsers = await visited.browserStats();

// 连接实时统计
visited.connectRealtime({
    stats_update: (data) => console.log('Stats:', data),
    online: (data) => console.log('Online:', data.count),
});
```

### 嵌入徽章

```html
<!-- SVG徽章 -->
<img src="badge.php?p=default" alt="visits">

<!-- 追踪像素（绕过广告拦截） -->
<img src="pixel.php?p=default" width="1" height="1" style="display:none">
```

## 配置说明

编辑 `settings.php` 文件：

```php
return [
    'storage' => [
        'type' => 'file',
        'path' => __DIR__,
        'filename' => 'visited_count.num',
    ],
    'security' => [
        'api_key' => '', // 设置API密钥
        'rate_limit' => [
            'enabled' => true,
            'max_requests' => 60,
            'time_window' => 60,
        ],
        'allowed_origins' => ['*'],
    ],
    'cache' => [
        'enabled' => true,
        'ttl' => 300,
        'type' => 'file',
    ],
    'auth' => [
        'username' => '', // 设置用户名启用认证
        'password' => '', // 设置密码
        'session_timeout' => 3600,
    ],
    'visitor' => [
        'cooldown_minutes' => 15,
    ],
];
```

## 文件结构

```
packageFiles/
├── Config.php              # 配置加载器
├── Logger.php              # 日志记录器
├── Security.php            # 安全防护
├── Cache.php               # 缓存管理器
├── Storage.php             # 存储管理器
├── VisitorTracker.php      # 独立访客追踪
├── GeoTracker.php          # 地理位置追踪
├── UserAgentParser.php     # UA解析器
├── BadgeGenerator.php      # SVG徽章生成
├── BackupManager.php       # 备份管理器
├── Auth.php                # 认证管理器
├── Autoloader.php          # 自动加载器
├── api.php                 # 统一API入口
├── badge.php               # SVG徽章
├── pixel.php               # 追踪像素
├── health.php              # 健康检查
├── realtime.php            # SSE实时推送
├── maintenance.php         # 维护脚本
├── index.html              # 管理面板
├── visited_op.js           # JavaScript API
├── settings.php            # 配置文件
├── common.php              # 公共函数
├── .htaccess               # Apache配置
└── VERSION                 # 版本号
```

## 系统要求

- PHP 7.4+
- 文件写入权限
- 现代浏览器（管理面板）

## 部署指南

### Apache

确保 `mod_rewrite` 已启用，`.htaccess` 文件生效。

### Nginx

参考 `docs/devByClaude/nginx.conf.example` 配置。

### 权限设置

```bash
chmod -R 755 packageFiles/
chmod -R 777 packageFiles/pages/
chmod -R 777 packageFiles/daily/
chmod -R 777 packageFiles/cooldown/
chmod -R 777 packageFiles/stats/
chmod -R 777 packageFiles/cache/
chmod -R 777 packageFiles/logs/
chmod -R 777 packageFiles/rate_limit/
```

## 文档

- [API文档](packageFiles/visited_JS_API.md)
- [部署指南](docs/devByClaude/deployment-guide.md)
- [更新日志](docs/devByClaude/changelog.md)
- [项目总结](docs/devByClaude/project-summary.md)

## 版本历史

- **v3.4.0** - 数据备份、SSE优化、CORS安全
- **v3.3.0** - 地理位置、浏览器统计、实时推送、暗色主题
- **v3.2.0** - 自动加载、缓存优化、认证系统
- **v3.1.0** - 安全修复、维护脚本
- **v3.0.0** - 独立访客、页面统计、SVG徽章
- **v2.0.0** - OOP架构、安全防护、缓存系统
- **v1.0.0** - 基础计数功能

## 许可证

MIT License

## 贡献

欢迎提交Issue和Pull Request。
