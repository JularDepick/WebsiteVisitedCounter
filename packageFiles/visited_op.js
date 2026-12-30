/**
 * 访问计数器 JavaScript API
 * 版本：3.2.0
 */

class VisitedCounter {
    constructor(options = {}) {
        this.baseUrl = options.baseUrl || '';
        this.apiKey = options.apiKey || '';
        this.timeout = options.timeout || 10000;
        this.eventSource = null;
        this.listeners = {};
    }

    async fetchApi(action, params = {}, method = 'GET') {
        const url = new URL(`${this.baseUrl}/api.php`, window.location.origin);
        url.searchParams.append('action', action);

        if (this.apiKey) {
            url.searchParams.append('api_key', this.apiKey);
        }

        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), this.timeout);

        try {
            let fetchOptions = {
                signal: controller.signal,
                headers: { 'Accept': 'application/json' },
            };

            if (method === 'POST') {
                fetchOptions.method = 'POST';
                fetchOptions.headers['Content-Type'] = 'application/x-www-form-urlencoded';
                const formData = new URLSearchParams();
                Object.entries(params).forEach(([key, value]) => {
                    if (value !== undefined && value !== null) {
                        formData.append(key, value);
                    }
                });
                fetchOptions.body = formData.toString();
            } else {
                Object.entries(params).forEach(([key, value]) => {
                    if (value !== undefined && value !== null) {
                        url.searchParams.append(key, value);
                    }
                });
            }

            const response = await fetch(url.toString(), fetchOptions);

            clearTimeout(timeoutId);

            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));
                throw new Error(errorData.error || `HTTP错误: ${response.status}`);
            }

            const data = await response.json();
            if (!data.success) {
                throw new Error(data.error || '操作失败');
            }

            return data;
        } catch (error) {
            clearTimeout(timeoutId);
            if (error.name === 'AbortError') throw new Error('请求超时');
            throw error;
        }
    }

    // === 兼容旧版 ===

    async read(page = 'default') {
        const data = await this.fetchApi('read', { page });
        return data.count;
    }

    async increase(page = 'default') {
        const data = await this.fetchApi('increase', { page });
        return data.count;
    }

    async reset(value = 0, page = 'default') {
        const data = await this.fetchApi('reset', { value, page });
        return data.count;
    }

    async batch(operations, page = 'default') {
        const data = await this.fetchApi('batch', {
            operations: JSON.stringify(operations),
            page,
        });
        return { count: data.count, operations: data.operations };
    }

    // === 新版功能 ===

    /**
     * 追踪访问（带独立访客识别和冷却）
     */
    async track(page = 'default') {
        const data = await this.fetchApi('track', { page });
        return { count: data.count, unique: data.unique, cooldown: data.cooldown || false };
    }

    /**
     * 获取统计信息（总访问数 + 独立访客数）
     */
    async stats(page = 'default') {
        const data = await this.fetchApi('stats', { page });
        return data.stats;
    }

    /**
     * 获取日统计数据
     */
    async daily(page = 'default', days = 7) {
        const data = await this.fetchApi('daily', { page, days });
        return data.daily;
    }

    /**
     * 获取所有页面排名
     */
    async pages() {
        const data = await this.fetchApi('pages');
        return data.pages;
    }

    /**
     * 导出数据
     */
    async exportData(options = {}) {
        const { page = 'default', type = 'stats', format = 'json', days = 30 } = options;

        if (format === 'csv') {
            const url = new URL(`${this.baseUrl}/api.php`, window.location.origin);
            url.searchParams.append('action', 'export');
            url.searchParams.append('page', page);
            url.searchParams.append('type', type);
            url.searchParams.append('format', 'csv');
            url.searchParams.append('days', days);
            if (this.apiKey) url.searchParams.append('api_key', this.apiKey);
            window.open(url.toString(), '_blank');
            return;
        }

        const data = await this.fetchApi('export', { page, type, format, days });
        return data.data;
    }

    /**
     * 获取日志
     */
    async logs(date = null, lines = 100) {
        const params = { lines };
        if (date) params.date = date;
        const data = await this.fetchApi('logs', params);
        return data.logs;
    }

    /**
     * 获取追踪像素 URL
     */
    getPixelUrl(page = 'default') {
        return `${this.baseUrl}/pixel.php?p=${encodeURIComponent(page)}`;
    }

    /**
     * 获取 SVG 徽章 URL
     */
    getBadgeUrl(options = {}) {
        const { page = 'default', type = 'total', label, label_color, count_color, format } = options;
        const url = new URL(`${this.baseUrl}/badge.php`, window.location.origin);
        url.searchParams.append('p', page);
        url.searchParams.append('type', type);
        if (label) url.searchParams.append('label', label);
        if (label_color) url.searchParams.append('label_color', label_color);
        if (count_color) url.searchParams.append('count_color', count_color);
        if (format) url.searchParams.append('format', format);
        return url.toString();
    }

    /**
     * 获取缓存统计
     */
    async cacheStats() {
        const data = await this.fetchApi('cache_stats');
        return data.cache;
    }

    /**
     * 清除缓存
     */
    async cacheClear() {
        const data = await this.fetchApi('cache_clear');
        return data;
    }

    /**
     * 清理过期缓存
     */
    async cacheCleanup() {
        const data = await this.fetchApi('cache_cleanup');
        return data.removed;
    }

    /**
     * 获取地理位置统计
     */
    async geoStats() {
        const data = await this.fetchApi('geo_stats');
        return data.countries;
    }

    /**
     * 查询IP地理位置
     */
    async geoLookup(ip = null) {
        const params = ip ? { ip } : {};
        const data = await this.fetchApi('geo_lookup', params);
        return data.location;
    }

    /**
     * 获取浏览器统计
     */
    async browserStats() {
        const data = await this.fetchApi('browser_stats');
        return data.browsers;
    }

    /**
     * 获取操作系统统计
     */
    async osStats() {
        const data = await this.fetchApi('os_stats');
        return data.os;
    }

    /**
     * 获取设备统计
     */
    async deviceStats() {
        const data = await this.fetchApi('device_stats');
        return data.devices;
    }

    /**
     * 解析User-Agent
     */
    async uaParse(ua = null) {
        const params = ua ? { ua } : {};
        const data = await this.fetchApi('ua_parse', params);
        return data.ua;
    }

    /**
     * 连接实时统计流
     */
    connectRealtime(callbacks = {}) {
        if (this.eventSource) {
            this.disconnectRealtime();
        }

        const url = `${this.baseUrl}/realtime.php`;
        this.eventSource = new EventSource(url);

        // 默认事件处理
        const defaultEvents = ['connected', 'stats_update', 'online', 'heartbeat', 'error'];

        defaultEvents.forEach(event => {
            this.eventSource.addEventListener(event, (e) => {
                const data = JSON.parse(e.data);

                // 调用用户回调
                if (callbacks[event]) {
                    callbacks[event](data);
                }

                // 触发自定义事件
                this.emit(event, data);
            });
        });

        this.eventSource.onerror = (error) => {
            if (callbacks.error) {
                callbacks.error(error);
            }
            this.emit('error', error);
        };

        return this.eventSource;
    }

    /**
     * 断开实时统计流
     */
    disconnectRealtime() {
        if (this.eventSource) {
            this.eventSource.close();
            this.eventSource = null;
        }
    }

    /**
     * 添加事件监听器
     */
    on(event, callback) {
        if (!this.listeners[event]) {
            this.listeners[event] = [];
        }
        this.listeners[event].push(callback);
        return this;
    }

    /**
     * 移除事件监听器
     */
    off(event, callback) {
        if (this.listeners[event]) {
            this.listeners[event] = this.listeners[event].filter(cb => cb !== callback);
        }
        return this;
    }

    /**
     * 触发事件
     */
    emit(event, data) {
        if (this.listeners[event]) {
            this.listeners[event].forEach(callback => callback(data));
        }
    }

    /**
     * 检查是否已连接实时流
     */
    isRealtimeConnected() {
        return this.eventSource && this.eventSource.readyState === EventSource.OPEN;
    }

    /**
     * 创建备份
     */
    async backup() {
        const data = await this.fetchApi('backup');
        return data;
    }

    /**
     * 获取备份列表
     */
    async backupList() {
        const data = await this.fetchApi('backup_list');
        return data.backups;
    }

    /**
     * 恢复备份
     */
    async backupRestore(file) {
        const data = await this.fetchApi('backup_restore', { file }, 'POST');
        return data;
    }

    /**
     * 删除备份
     */
    async backupDelete(file) {
        const data = await this.fetchApi('backup_delete', { file }, 'POST');
        return data;
    }

    /**
     * 清理过期备份
     */
    async backupCleanup() {
        const data = await this.fetchApi('backup_cleanup');
        return data.removed;
    }

    /**
     * 获取备份统计
     */
    async backupStats() {
        const data = await this.fetchApi('backup_stats');
        return data.stats;
    }

    /**
     * 获取Referer域名统计
     */
    async refererDomains() {
        const data = await this.fetchApi('referer_domains');
        return data.domains;
    }

    /**
     * 获取Referer URL统计
     */
    async refererUrls() {
        const data = await this.fetchApi('referer_urls');
        return data.urls;
    }
}

// 默认实例
const visited = new VisitedCounter();

// 兼容旧版API
async function visited_read() { return visited.read(); }
async function visited_increase() { return visited.increase(); }

// 导出
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { VisitedCounter, visited, visited_read, visited_increase };
}
