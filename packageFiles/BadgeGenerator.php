<?php
/**
 * SVG 徽章生成器
 */
class BadgeGenerator
{
    /**
     * 生成 SVG 计数徽章
     */
    public static function generate($count, $options = [])
    {
        $label = self::sanitizeText($options['label'] ?? 'Visits');
        $style = $options['style'] ?? 'flat';
        $labelColor = self::sanitizeColor($options['label_color'] ?? '#555');
        $countColor = self::sanitizeColor($options['count_color'] ?? '#4c1');
        $format = $options['format'] ?? 'svg';

        $countStr = self::formatCount($count);
        $labelWidth = self::calculateWidth($label);
        $countWidth = self::calculateWidth($countStr);
        $totalWidth = $labelWidth + $countWidth;

        if ($format === 'json') {
            header('Content-Type: application/json');
            echo json_encode([
                'schemaVersion' => 1,
                'label' => $label,
                'message' => $countStr,
                'color' => $countColor,
                'namedLogo' => 'Eye',
            ]);
            return;
        }

        header('Content-Type: image/svg+xml');
        header('Cache-Control: public, max-age=300');

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$totalWidth}" height="20">
  <linearGradient id="b" x2="0" y2="100%">
    <stop offset="0" stop-color="#bbb" stop-opacity=".1"/>
    <stop offset="1" stop-opacity=".1"/>
  </linearGradient>
  <clipPath id="a">
    <rect width="{$totalWidth}" height="20" rx="3" fill="#fff"/>
  </clipPath>
  <g clip-path="url(#a)">
    <rect width="{$labelWidth}" height="20" fill="{$labelColor}"/>
    <rect x="{$labelWidth}" width="{$countWidth}" height="20" fill="{$countColor}"/>
    <rect width="{$totalWidth}" height="20" fill="url(#b)"/>
  </g>
  <g fill="#fff" text-anchor="middle" font-family="DejaVu Sans,Verdana,Geneva,sans-serif" font-size="11">
    <text x="{$labelWidth}" y="15" fill="#010101" fill-opacity=".3" text-anchor="end" transform="translate(-{$countWidth},0)">{$label}</text>
    <text x="{$labelWidth}" y="14" text-anchor="end" transform="translate(-{$countWidth},0)">{$label}</text>
    <text x="{$labelWidth}" y="15" fill="#010101" fill-opacity=".3" transform="translate(0,0)">{$countStr}</text>
    <text x="{$labelWidth}" y="14" transform="translate(0,0)">{$countStr}</text>
  </g>
</svg>
SVG;

        echo $svg;
    }

    /**
     * 格式化计数
     */
    private static function formatCount($count)
    {
        if ($count >= 1000000) {
            return round($count / 1000000, 1) . 'M';
        }
        if ($count >= 1000) {
            return round($count / 1000, 1) . 'K';
        }
        return (string)$count;
    }

    /**
     * 计算文本宽度（近似）
     */
    private static function calculateWidth($text)
    {
        return max(strlen($text) * 7 + 10, 30);
    }

    /**
     * 清理文本（防XSS）
     */
    private static function sanitizeText($text)
    {
        $text = strip_tags($text);
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return substr($text, 0, 32);
    }

    /**
     * 验证颜色值
     */
    private static function sanitizeColor($color)
    {
        // 只允许 #RGB, #RRGGBB, 或命名颜色
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color)) {
            return $color;
        }
        // 允许一些命名颜色
        $named = [
            'red', 'green', 'blue', 'yellow', 'orange', 'purple',
            'black', 'white', 'gray', 'grey', 'brightgreen',
            'yellowgreen', 'lightgray', 'lightgrey',
        ];
        if (in_array(strtolower($color), $named)) {
            return $color;
        }
        return '#555'; // 默认
    }
}
