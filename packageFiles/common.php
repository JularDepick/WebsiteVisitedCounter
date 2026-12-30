<?php
/**
 * 公共工具函数
 */

/**
 * 清理页面ID，防止路径遍历
 */
function sanitizePageId($pageId)
{
    // 只允许字母、数字、下划线、短横线
    $pageId = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $pageId);
    // 去除连续下划线
    $pageId = preg_replace('/_+/', '_', $pageId);
    // 去除首尾下划线
    $pageId = trim($pageId, '_');
    // 限制长度
    $pageId = substr($pageId, 0, 64);
    // 空值默认为 default
    return empty($pageId) ? 'default' : $pageId;
}
