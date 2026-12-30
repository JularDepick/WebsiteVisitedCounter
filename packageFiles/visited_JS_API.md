# 访问计数器 JS API 文档 v3.0

## 概述

前端 JavaScript API，支持独立访客追踪、页面级计数、SVG徽章等。

## VisitedCounter 类

### 构造函数

```javascript
new VisitedCounter(options)
```

参数：
- `baseUrl` (string): API基础路径，默认空
- `apiKey` (string): API密钥，为空则不认证
- `timeout` (number): 请求超时(ms)，默认10000

### 方法

#### track(page) - 记录访问（推荐）

带独立访客识别和冷却机制，同一访客15分钟内不重复计数。

```javascript
const r = await visited.track(); // {count, unique, cooldown}
const r = await visited.track('about'); // 指定页面
```

#### read(page) - 读取总访问数

```javascript
const count = await visited.read();
```

#### increase(page) - 增加计数（无冷却）

```javascript
const count = await visited.increase();
```

#### reset(value, page) - 重置计数

```javascript
await visited.reset(0);
```

#### stats(page) - 获取统计

```javascript
const stats = await visited.stats(); // {page, total, unique}
```

#### daily(page, days) - 日统计

```javascript
const data = await visited.daily('default', 7); // [{date, total, unique}, ...]
```

#### pages() - 所有页面排名

```javascript
const pages = await visited.pages(); // [{page, total, unique}, ...]
```

#### batch(operations, page) - 批量操作

```javascript
const r = await visited.batch([
    { type: 'increment' },
    { type: 'set', value: 100 }
]);
```

#### exportData(options) - 导出数据

```javascript
await visited.exportData({ type: 'daily', format: 'csv' }); // 下载CSV
const data = await visited.exportData({ type: 'stats', format: 'json' });
```

#### logs(date, lines) - 查看日志

```javascript
const logs = await visited.logs(null, 30);
```

#### getPixelUrl(page) - 追踪像素URL

```javascript
const url = visited.getPixelUrl(); // pixel.php?p=default
```

#### getBadgeUrl(options) - SVG徽章URL

```javascript
const url = visited.getBadgeUrl({ page: 'home', type: 'total' });
```

## 兼容API

```javascript
visited_read()    // = visited.read()
visited_increase() // = visited.increase()
```

## 默认实例

```javascript
<script src="visited_op.js"></script>
<script>
  const r = await visited.track();
  console.log(r.count, r.unique);
</script>
```

## 嵌入徽章

```html
<img src="badge.php?p=default" alt="visits">
```

## 追踪像素（绕过广告拦截）

```html
<img src="pixel.php?p=default" width="1" height="1" style="display:none">
```
