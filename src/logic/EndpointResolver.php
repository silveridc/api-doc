<?php
namespace zhaoyj\apidoc\logic;

use think\App;
use think\facade\Route;

/**
 * 接口地址推导：注释里写了以注释为准，否则查路由规则表（含静态扫描路由文件），都没有就算未设置
 */
class EndpointResolver
{
    /** 路由规则索引：'控制器类名::方法名' => [['url'=>..,'method'=>..], ...] */
    private array $index = [];

    /** 静态扫描路由文件得出的规则（当前请求没加载到的应用路由靠它兜底） */
    private bool $scanned = false;

    public function __construct(private App $app, private array $config = [])
    {
        $this->index = $this->buildIndex($this->liveRules());

        if ($this->config['scan_route_files'] ?? true) {
            foreach ($this->buildIndex($this->scannedRules()) as $key => $rules) {
                if (!isset($this->index[$key])) {
                    // 多应用下别的应用路由文件当前请求根本没加载，只能整个收下
                    $this->index[$key] = $rules;
                    continue;
                }
                // 已有活路由的只补请求方式：同一地址注册了 GET 又注册 POST 时，框架的规则表只留最后一条
                foreach ($rules as $rule) {
                    foreach ($this->index[$key] as $i => $live) {
                        if ($live['url'] === $rule['url']) {
                            $this->index[$key][$i]['method'] = $this->mergeMethods($live['method'], $rule['method']);
                        }
                    }
                }
            }
        }
    }

    /**
     * 推导某个方法的访问地址
     * 优先级：方法上的 @endpoint > 路由规则表 > 类上的 @endpoint（当前缀拼方法名） > 未设置
     *
     * @param string $class 控制器完整类名
     * @param string $action 方法名
     * @param array $endpoint 方法注释里的 @endpoint，形如 ['method'=>'GET','url'=>'/a/b']
     * @param array $classEndpoint 类注释里的 @endpoint，当路径前缀用
     * @return array{url:string,method:string,source:string}
     */
    public function resolve(string $class, string $action, array $endpoint = [], array $classEndpoint = []): array
    {
        $url    = trim($endpoint['url'] ?? '');
        $method = strtoupper(trim($endpoint['method'] ?? ''));
        $base   = trim($classEndpoint['url'] ?? '');

        if ($url !== '' || $method !== '') {
            // 方法里写的是绝对路径就直接用，只有相对写法才叠类上的前缀
            $absolute = $url !== '' && str_starts_with($url, '/');

            return [
                'url'    => $absolute ? $url : $this->withPrefix($url, $base),
                'method' => $method,
                'source' => 'annotation',
            ];
        }

        $rules = $this->index[$this->key($class, $action)] ?? [];

        if ($rules !== []) {
            $first   = $rules[0];
            $methods = [];
            foreach ($rules as $rule) {
                foreach (explode(',', (string) $rule['method']) as $m) {
                    $m = strtoupper(trim($m));
                    if ($m !== '' && $m !== '*') {
                        $methods[$m] = true;
                    }
                }
            }

            $verbs = array_keys($methods);
            sort($verbs);

            return [
                'url'    => $first['url'],
                'method' => implode('/', $verbs),
                'source' => 'route',
            ];
        }

        if ($base !== '') {
            return [
                'url'    => $this->withPrefix($action, $base),
                'method' => strtoupper(trim($classEndpoint['method'] ?? '')),
                'source' => 'class',
            ];
        }

        return ['url' => '', 'method' => '', 'source' => 'none'];
    }

    /**
     * 同一个方法注册过的地址，按 URL 归并请求方式，格式与 resolve() 保持一致
     * @return array<int, array{url:string,method:string}>
     */
    public function alternatives(string $class, string $action): array
    {
        $grouped = [];
        foreach ($this->index[$this->key($class, $action)] ?? [] as $rule) {
            $url = (string) $rule['url'];
            foreach (explode(',', (string) $rule['method']) as $m) {
                $m = strtoupper(trim($m));
                if ($m !== '' && $m !== '*') {
                    $grouped[$url][$m] = true;
                }
            }
            $grouped[$url] = $grouped[$url] ?? [];
        }

        $list = [];
        foreach ($grouped as $url => $methods) {
            $verbs = array_keys($methods);
            sort($verbs);
            $list[] = ['url' => $url, 'method' => implode('/', $verbs)];
        }

        return $list;
    }

    /**
     * 同一个地址上的请求方式合并成 GET,POST 形式
     */
    private function mergeMethods(string $a, string $b): string
    {
        $set = [];
        foreach (array_merge(explode(',', $a), explode(',', $b)) as $m) {
            $m = strtoupper(trim($m));
            if ($m !== '') {
                $set[$m] = true;
            }
        }

        return implode(',', array_keys($set));
    }

    /**
     * 当前请求里已经注册的路由规则
     */
    private function liveRules(): array
    {
        try {
            $rules = Route::getRuleList();
        } catch (\Throwable) {
            return [];
        }

        $prefix = $this->currentAppPrefix();
        foreach ($rules as $i => $rule) {
            // 组级 miss 规则（如本项目自己的 SPA 兜底）不是可访问地址
            if (str_ends_with((string) ($rule['rule'] ?? ''), '<MISS>')) {
                unset($rules[$i]);
                continue;
            }
            $rules[$i]['prefix'] = $prefix;
        }

        return array_values($rules);
    }

    /**
     * 多应用下当前应用名要拼进 URL：路由规则里不含 app 段，靠 http 解析出来的应用名补
     */
    private function currentAppPrefix(): string
    {
        try {
            $name = (string) $this->app->http->getName();
        } catch (\Throwable) {
            return '';
        }

        return $name === '' ? '' : '/' . $name;
    }

    /**
     * 静态扫描 route 目录得到的规则：多应用下别的应用路由文件当前请求并不会加载
     */
    private function scannedRules(): array
    {
        if ($this->scanned) {
            return [];
        }
        $this->scanned = true;

        $files = [];
        foreach ($this->routeDirs() as $dir) {
            foreach (glob($dir . '*.php') ?: [] as $file) {
                $files[] = $file;
            }
        }

        $rules = [];
        foreach ($files as $file) {
            // app/<应用>/route/*.php 里的应用名要补进 URL，多应用的地址前缀不在路由规则串里
            $app    = $this->appOfRouteFile($file);
            $prefix = $app !== '' ? '/' . $app : '';
            foreach ($this->parseRouteFile($file, $prefix) as $rule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    /**
     * @return string[]
     */
    private function routeDirs(): array
    {
        $dirs = [$this->app->getRootPath() . 'route' . DIRECTORY_SEPARATOR];

        foreach (glob($this->app->getRootPath() . 'app' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $appDir) {
            $dirs[] = $appDir . DIRECTORY_SEPARATOR . 'route' . DIRECTORY_SEPARATOR;
        }

        return $dirs;
    }

    private function appOfRouteFile(string $file): string
    {
        $root     = str_replace('\\', '/', (string) $this->app->getRootPath());
        $normalized = str_replace('\\', '/', $file);

        if (!str_starts_with($normalized, $root)) {
            return '';
        }

        // 只有 app/<应用>/route/<文件>.php 这种深度才带应用名，根目录的 route/ 不算
        $parts = array_values(array_filter(explode('/', substr($normalized, strlen($root))), fn($p) => $p !== ''));
        if (count($parts) === 4 && $parts[0] === 'app' && $parts[2] === 'route') {
            return $parts[1];
        }

        return '';
    }

    /**
     * 正则扫描路由文件，只认最常见的写法：Route::get('ip','ApiController/getIP') / Route::group('v1', function(){ ... })
     * 扫描失败不影响文档其余部分，注释里写了 @endpoint 就够用
     */
    private function parseRouteFile(string $file, string $appPrefix): array
    {
        $code = (string) file_get_contents($file);
        $code = preg_replace('#/\*.*?\*/#s', ' ', $code) ?: $code;
        // 注释里的 # 不能当正则分隔符用，这里统一用 ~
        $code = preg_replace('~(?://|\#)[^\n]*~', ' ', $code) ?: $code;

        $rules  = [];
        $groups = [];
        $lines  = preg_split('/\r\n|\n|\r/', $code) ?: [];

        foreach ($lines as $line) {
            if (preg_match('/Route\s*::\s*group\s*\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*(?:function|\[\s*[A-Za-z_])/', $line, $m)) {
                $groups[] = trim($m[1], '/');
            }

            if (preg_match('/Route\s*::\s*(get|post|put|delete|patch|head|options|any|rule|match)\s*\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]/', $line, $m)) {
                $verb = strtolower($m[1]);
                $path = trim($m[2], '/');
                $dest = trim($m[3], '/');

                $full = [];
                foreach ($groups as $g) {
                    $full[] = trim($g, '/');
                }
                if ($path !== '') {
                    $full[] = $path;
                }

                $method = match ($verb) {
                    'get', 'post', 'put', 'delete', 'patch', 'head', 'options' => strtoupper($verb),
                    default                                                    => '*',
                };

                $rules[] = [
                    'rule'    => implode('/', $full),
                    'route'   => $dest,
                    'method'  => $method,
                    'prefix'  => $appPrefix,
                ];
            }

            // 组结束：按本行的 } 数量弹层
            for ($c = substr_count($line, '}'); $c > 0; $c--) {
                array_pop($groups);
            }
        }

        return $rules;
    }

    /**
     * 把规则列表整理成 类::方法 => [url, method] 的索引
     */
    private function buildIndex(array $rules): array
    {
        $index = [];

        foreach ($rules as $rule) {
            $dest = $rule['route'] ?? null;
            if ($dest === null) {
                continue;
            }

            $pairs = $this->normalizeDestination($dest, $rule['prefix'] ?? '');
            if ($pairs === []) {
                continue;
            }

            $url = $this->normalizeUrl((string) ($rule['rule'] ?? ''), (string) ($rule['prefix'] ?? ''));

            foreach ($pairs as $key) {
                $index[$key][] = ['url' => $url, 'method' => (string) ($rule['method'] ?? '*')];
            }
        }

        return $index;
    }

    /**
     * 路由目标可能是 [类, 方法]、'\ns\C@method'、'控制器/方法'，逐个归一化成 完整类名::方法
     * @return string[]
     */
    private function normalizeDestination(mixed $dest, string $prefix): array
    {
        if (is_array($dest)) {
            $class = (string) ($dest[0] ?? '');
            $m     = (string) ($dest[1] ?? '');
            if ($class !== '' && $m !== '' && str_contains($class, '\\')) {
                return [$this->key($this->stripLeadingNs($class), $m)];
            }
            if ($class !== '' && $m !== '') {
                return [$this->key($this->controllerClass($class, $prefix), $m)];
            }
            return [];
        }

        if (!is_string($dest) || $dest === '') {
            return [];
        }

        if (str_contains($dest, '@')) {
            [$class, $m] = explode('@', $dest, 2);
            if (str_contains($class, '\\')) {
                return [$this->key($this->stripLeadingNs($class), $m)];
            }
        }

        if (str_contains($dest, '/')) {
            $seg  = explode('/', $dest);
            $m    = array_pop($seg);
            $ctrl = implode('\\', $seg);

            return [$this->key($this->controllerClass($ctrl, $prefix), $m)];
        }

        return [];
    }

    /**
     * 相对控制器名 -> 完整类名。多应用时按路由文件所属应用找命名空间，否则用当前应用
     */
    private function controllerClass(string $relative, string $prefix): string
    {
        $relative = str_replace('/', '\\', trim($this->stripLeadingNs($relative), '\\'));
        $app      = trim($prefix, '/');

        if ($app === '' && $this->app->http->getName() !== '') {
            $app = $this->app->http->getName();
        }

        $layer = (string) $this->app->config->get('route.controller_layer', 'controller');

        if ($app !== '') {
            $candidate = 'app\\' . $app . '\\' . $layer . ($relative !== '' ? '\\' . $relative : '');
            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        return 'app\\' . $layer . ($relative !== '' ? '\\' . $relative : '');
    }

    private function stripLeadingNs(string $class): string
    {
        return ltrim(str_replace('/', '\\', $class), '\\');
    }

    /**
     * 路由规则串转成 URL：去掉正则与 <参数>，补前导斜杠
     */
    private function normalizeUrl(string $rule, string $prefix): string
    {
        $rule = trim($rule, '/');
        $rule = preg_replace('/<[^>]*>/', ':param', $rule) ?? $rule;
        $rule = preg_replace('/\[[^\]]*\]\??/', '', $rule) ?? $rule;
        $rule = rtrim(str_replace(['\:\:', '\[', '\]'], ['::', '[', ']'], $rule), '/');

        $prefix = rtrim($prefix, '/');
        $url    = '/' . ($rule === '' ? ltrim($prefix, '/') : trim($prefix . '/' . $rule, '/'));

        return str_replace('::', ':', $url);
    }

    /**
     * 类上的 @endpoint 当路径前缀用
     */
    private function withPrefix(string $url, string $classEndpoint): string
    {
        $base = trim($classEndpoint, '/');

        if ($base === '' || $url === '') {
            return $url;
        }
        if (str_starts_with($url, '/')) {
            return rtrim('/' . $base, '/') . $url;
        }

        return '/' . trim($base . '/' . $url, '/');
    }

    private function key(string $class, string $action): string
    {
        return strtolower($this->stripLeadingNs($class)) . '::' . strtolower($action);
    }
}
