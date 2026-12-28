<?php
/**
 * Standalone preview for the IBN Technologies homepage wireframe.
 * Compiles the small, standard Blade subset used by these templates.
 *
 * php -S localhost:8088 index.php
 * php index.php --export   (writes a static index.html)
 */

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($path !== '/' && $path !== '/index.php') {
        $allowed = preg_match('#^/(css|js|fonts|images)/[A-Za-z0-9._-]+$#', (string) $path);
        if ($allowed && is_file(__DIR__ . $path)) {
            return false;
        }
        http_response_code(404);
        echo 'Not found';
        return true;
    }
}

function wfCompile(string $template): string
{
    $template = preg_replace('/\{\{--.*?--\}\}/s', '', $template);
    $protected = [];

    $template = preg_replace_callback('/@php\b(.*?)@endphp/s', function ($m) use (&$protected) {
        $key = '@@WF_BLOCK_' . count($protected) . '@@';
        $protected[$key] = '<?php ' . $m[1] . ' ?>';
        return $key;
    }, $template);

    $template = preg_replace_callback('/\{!!(.*?)!!\}/s', function ($m) use (&$protected) {
        $key = '@@WF_BLOCK_' . count($protected) . '@@';
        $protected[$key] = '<?php echo ' . trim($m[1]) . '; ?>';
        return $key;
    }, $template);

    $template = preg_replace_callback('/\{\{(.*?)\}\}/s', function ($m) use (&$protected) {
        $key = '@@WF_BLOCK_' . count($protected) . '@@';
        $protected[$key] = '<?php echo htmlspecialchars((string) (' . trim($m[1]) . '), ENT_QUOTES, \'UTF-8\'); ?>';
        return $key;
    }, $template);

    $output = '';
    $offset = 0;
    $pattern = '/(?<![\w@])@(foreach|endforeach|elseif|if|else|endif|include)\b/';

    while (preg_match($pattern, $template, $m, PREG_OFFSET_CAPTURE, $offset)) {
        $start = $m[0][1];
        $directive = $m[1][0];
        $end = $start + strlen($m[0][0]);
        $output .= substr($template, $offset, $start - $offset);
        $args = '';

        if (in_array($directive, ['foreach', 'if', 'elseif', 'include'], true)) {
            $open = $end;
            while ($open < strlen($template) && ctype_space($template[$open])) {
                $open++;
            }
            if (($template[$open] ?? '') !== '(') {
                throw new RuntimeException("Missing arguments for @$directive");
            }
            $depth = 0;
            $quote = null;
            for ($i = $open; $i < strlen($template); $i++) {
                $ch = $template[$i];
                if ($quote !== null) {
                    if ($ch === '\\') {
                        $i++;
                    } elseif ($ch === $quote) {
                        $quote = null;
                    }
                    continue;
                }
                if ($ch === '\'' || $ch === '"') {
                    $quote = $ch;
                } elseif ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
            }
            $args = substr($template, $open + 1, $i - $open - 1);
            $end = $i + 1;
        }

        $output .= match ($directive) {
            'foreach' => "<?php foreach ($args): ?>",
            'if' => "<?php if ($args): ?>",
            'elseif' => "<?php elseif ($args): ?>",
            'else' => '<?php else: ?>',
            'endforeach' => '<?php endforeach; ?>',
            'endif' => '<?php endif; ?>',
            'include' => '<?php echo wfInclude(' . $args . '); ?>',
        };
        $offset = $end;
    }

    $output .= substr($template, $offset);
    return strtr($output, $protected);
}

function wfRender(string $view, array $data): string
{
    if (!preg_match('/^[a-z0-9.-]+$/', $view)) {
        throw new RuntimeException("Invalid view: $view");
    }
    $file = __DIR__ . '/views/' . str_replace('.', '/', $view) . '.blade.php';
    if (!is_file($file)) {
        throw new RuntimeException("Missing view: $view");
    }

    $compiled = wfCompile(file_get_contents($file));
    $previous = $GLOBALS['wfContext'] ?? null;
    $GLOBALS['wfContext'] = $data;

    ob_start();
    try {
        (static function (array $__data, string $__compiled): void {
            extract($__data, EXTR_SKIP);
            eval('?>' . $__compiled);
        })($data, $compiled);
    } catch (Throwable $e) {
        ob_end_clean();
        $GLOBALS['wfContext'] = $previous;
        throw new RuntimeException("Error rendering $view: " . $e->getMessage(), 0, $e);
    }
    $html = ob_get_clean();
    $GLOBALS['wfContext'] = $previous;
    return $html;
}

function wfInclude(string $view, array $data = []): string
{
    return wfRender($view, array_merge($GLOBALS['wfContext'] ?? [], $data));
}

$content = require __DIR__ . '/data/content.php';
$html = wfRender('index', [
    'content' => $content,
    'siteUrl' => $content['siteUrl'],
]);

if (PHP_SAPI === 'cli' && in_array('--export', $argv ?? [], true)) {
    file_put_contents(__DIR__ . '/index.html', $html);
    echo "Exported index.html\n";
    exit;
}

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');
}
echo $html;
