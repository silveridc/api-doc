<?php
namespace zhaoyj\apidoc\logic;

use ReflectionClass;
use ReflectionMethod;

/**
 * 文档数据装配：反射读控制器注释，产出目录树、接口详情、搜索结果
 *
 * 注释列格式见 DocParserLogic，接口地址推导见 EndpointResolver
 */
class DocLogic
{
    protected array $config = [
        'title'         => 'API接口文档',
        'version'       => '1.0.0',
        'copyright'     => '',
        'controller'    => [],
        'filter_method' => ['_empty'],
        'return_format' => [
            'status'  => '200/300/301/302',
            'message' => '提示信息',
        ],
        'public_header' => [],
        'public_param'  => [],
    ];

    /** @var array<string, array> 接口详情缓存，键为 类::方法 */
    private array $items = [];

    /** @var array<int, array> 目录树缓存 */
    private array $tree = [];

    private bool $built = false;

    public function __construct(array $config, private ?EndpointResolver $resolver = null)
    {
        $this->config = array_merge($this->config, $config);
    }

    /**
     * 目录树：分组 -> 控制器 -> （@module 小分组）-> 接口
     * @return array
     */
    public function tree(): array
    {
        $this->build();

        return $this->tree;
    }

    /**
     * 接口详情
     * @param string $id 类名::方法名
     * @return array|null 找不到时返回 null
     */
    public function detail(string $id): ?array
    {
        $this->build();

        if (!isset($this->items[$id])) {
            return null;
        }

        $item = $this->items[$id];
        $reflection = new ReflectionClass($item['class']);
        $classDoc   = $this->parseDoc($reflection->getDocComment());

        $item['headers'] = $this->mergeFields(
            $this->normalizeFields($this->config['public_header'], true),
            $this->normalizeFields($classDoc['header'] ?? [], true),
            $item['headers']
        );
        $item['params'] = $this->mergeFields(
            $this->normalizeFields($this->config['public_param'], false),
            $this->normalizeFields($classDoc['param'] ?? [], false),
            $item['params']
        );

        $item['returnTree']    = $this->buildReturnTree($item['returns']);
        $item['returnExample'] = $this->buildExample($item['returnTree']);
        // 当前选中的地址不算“其他路由”，只提示真正不同的地址
        $item['endpointAlternatives'] = array_values(array_filter(
            $this->resolver?->alternatives($item['class'], $item['action']) ?? [],
            fn (array $alt) => $alt['url'] !== $item['endpoint']['url']
        ));

        return $item;
    }

    /**
     * 搜索：匹配接口标题、说明、负责人、地址
     * @param string $keyword
     * @return array<int, array>
     */
    public function search(string $keyword): array
    {
        $this->build();

        $kw   = trim($keyword);
        $list = [];
        if ($kw === '') {
            return $list;
        }

        foreach ($this->items as $item) {
            $haystack = implode("\n", array_filter([
                $item['title'],
                $item['desc'],
                $item['author'],
                $item['endpoint']['url'],
            ]));
            if (mb_stripos($haystack, $kw) !== false) {
                $list[] = $this->toLeaf($item);
            }
        }

        return $list;
    }

    /**
     * 反射所有配置的控制器，装配 $this->items 与 $this->tree
     */
    private function build(): void
    {
        if ($this->built) {
            return;
        }
        $this->built = true;

        $filter = array_map('strtolower', (array) $this->config['filter_method']);
        $filter[] = '__construct';

        foreach ((array) $this->config['controller'] as $class) {
            if (!is_string($class) || !class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $classDoc   = $this->parseDoc($reflection->getDocComment());
            $classEndpoint = $this->endpointOf($classDoc);
            $group    = trim($classDoc['group'] ?? '');
            $classNode = $this->classNode($class, $reflection, $classDoc);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (in_array(strtolower($method->getName()), $filter, true)) {
                    continue;
                }
                // 父类方法不在本类下重复出文档，要文档化就把父类也写进 controller 配置
                if ($method->getDeclaringClass()->getName() !== $reflection->getName()) {
                    continue;
                }

                $doc      = $this->parseDoc($method->getDocComment());
                $title    = trim($doc['title'] ?? '');
                if ($title === '') {
                    continue;
                }

                $item = $this->item($class, $method, $doc, $classEndpoint);
                $this->items[$item['id']] = $item;
                $this->place($classNode, $item, $doc['module'] ?? '');
            }

            if ($classNode['children'] === []) {
                continue;
            }

            if ($group === '') {
                $this->tree[] = $classNode;
                continue;
            }

            $key = $this->indexOfGroup($group);
            if ($key === null) {
                $this->tree[] = ['type' => 'group', 'title' => $group, 'children' => [$classNode]];
            } else {
                $this->tree[$key]['children'][] = $classNode;
            }
        }
    }

    /**
     * 单个接口的文档数据
     */
    private function item(string $class, ReflectionMethod $method, array $doc, array $classEndpoint): array
    {
        $endpoint = $this->resolver !== null
            ? $this->resolver->resolve($class, $method->getName(), $this->endpointOf($doc), $classEndpoint)
            : $this->fallbackEndpoint($doc, $classEndpoint);

        $dataRows   = $this->normalizeFields($doc['data'] ?? [], false);
        $returnRows = $this->normalizeFields($doc['return'] ?? [], false);
        $returnType = $this->nativeReturnType($method);
        $warnings   = $doc['_warnings'];
        $legacyRows = [];

        foreach ($returnRows as $row) {
            if (!empty($row['php_type'])) {
                if ($returnType === '') {
                    $returnType = $row['raw'];
                }
                continue;
            }
            $legacyRows[] = $row;
        }

        if ($dataRows !== []) {
            $returns = $dataRows;
            foreach ($legacyRows as $row) {
                $warnings[] = '@return 只保留返回类型，该字段行已忽略：' . $row['raw'];
            }
        } else {
            // 老注释把字段写在 @return 里，继续渲染，同时提示迁到 @data
            $returns = $legacyRows;
            foreach ($legacyRows as $row) {
                $warnings[] = '返回字段请改用 @data：' . $row['raw'];
            }
        }

        return [
            'id'         => $class . '::' . $method->getName(),
            'class'      => $class,
            'action'     => $method->getName(),
            'title'      => trim($doc['title'] ?? ''),
            'desc'       => trim($doc['desc'] ?? ''),
            'author'     => trim($doc['author'] ?? ''),
            'version'    => trim($doc['version'] ?? ''),
            'endpoint'   => $endpoint,
            'params'     => $this->normalizeFields($doc['param'] ?? [], false),
            'headers'    => $this->normalizeFields($doc['header'] ?? [], true),
            'returns'    => array_values($returns),
            'returnType' => $returnType,
            'throws'     => array_values(array_filter(
                array_map(fn ($row) => trim((string) $row), (array) ($doc['throws'] ?? [])),
                fn ($row) => $row !== ''
            )),
            'warnings'   => $warnings,
        ];
    }

    /**
     * 方法声明的 PHP 返回类型，没写时返回空串
     */
    private function nativeReturnType(ReflectionMethod $method): string
    {
        $type = $method->getReturnType();

        return $type === null ? '' : (string) $type;
    }

    /**
     * 目录树上的接口叶子节点
     */
    private function toLeaf(array $item): array
    {
        return [
            'type'     => 'doc',
            'id'       => $item['id'],
            'title'    => $item['title'],
            'method'   => $item['endpoint']['method'],
            'url'      => $item['endpoint']['url'],
            'source'   => $item['endpoint']['source'],
            'desc'     => $item['desc'],
            'author'   => $item['author'],
        ];
    }

    private function classNode(string $class, ReflectionClass $reflection, array $classDoc): array
    {
        $title = trim($classDoc['title'] ?? '');
        if ($title === '') {
            $title = $reflection->getShortName();
        }

        return [
            'type'     => 'class',
            'title'    => $title,
            'desc'     => trim($classDoc['desc'] ?? ''),
            'class'    => $class,
            'warnings' => $classDoc['_warnings'],
            'children' => [],
        ];
    }

    /**
     * 把接口挂到类节点下，@module 先建一层小分组
     */
    private function place(array &$classNode, array $item, string $module): void
    {
        $module = trim($module);
        if ($module === '') {
            $classNode['children'][] = $this->toLeaf($item);
            return;
        }

        $key = null;
        foreach ($classNode['children'] as $i => $node) {
            if (($node['type'] ?? '') === 'module' && $node['title'] === $module) {
                $key = $i;
                break;
            }
        }

        if ($key === null) {
            $classNode['children'][] = ['type' => 'module', 'title' => $module, 'children' => [$this->toLeaf($item)]];
        } else {
            $classNode['children'][$key]['children'][] = $this->toLeaf($item);
        }
    }

    private function indexOfGroup(string $group): ?int
    {
        foreach ($this->tree as $i => $node) {
            if (($node['type'] ?? '') === 'group' && $node['title'] === $group) {
                return $i;
            }
        }

        return null;
    }

    /**
     * 解析注释并附上本次解析的告警
     */
    private function parseDoc(string|false $docComment): array
    {
        $parser = new DocParserLogic();
        $doc    = $parser->parse((string) $docComment);
        $doc['_warnings'] = $parser->getWarnings();

        return $doc;
    }

    /**
     * @endpoint GET /api/v1/ip，兼容老写法 @url + @method
     * @return array{method:string,url:string}
     */
    private function endpointOf(array $doc): array
    {
        $endpoint = $doc['endpoint'] ?? [];
        $url      = (string) ($endpoint['url'] ?? '');
        $method   = (string) ($endpoint['method'] ?? '');

        if ($url !== '' || $method !== '') {
            return ['url' => $url, 'method' => $method];
        }

        return [
            'url'    => trim((string) ($doc['url'] ?? '')),
            'method' => strtoupper((string) ($doc['method'] ?? '')),
        ];
    }

    /**
     * 没有框架（单元测试）时的地址推导：只认注释
     * @return array{url:string,method:string,source:string}
     */
    private function fallbackEndpoint(array $doc, array $classEndpoint): array
    {
        $endpoint = $this->endpointOf($doc);

        if ($endpoint['url'] !== '' || $endpoint['method'] !== '') {
            return $endpoint + ['source' => 'annotation'];
        }

        return ['url' => '', 'method' => '', 'source' => 'none'];
    }

    /**
     * 统一参数行结构：注释解析出来的数组、config 里手写的数组、裸字符串都能吃
     * @param array $rows
     * @param bool $isHeader 请求头没有类型
     * @return array<int, array{name:string,type:string,enum:array,require:string,default:string,desc:string,raw:string}>
     */
    private function normalizeFields(array $rows, bool $isHeader): array
    {
        $list = [];
        foreach ($rows as $row) {
            if (is_string($row)) {
                $row = $this->parseFieldLine($row);
            }
            if (!is_array($row)) {
                continue;
            }

            $type = $isHeader ? '' : (string) ($row['type'] ?? '');
            $list[] = [
                'name'     => ltrim((string) ($row['name'] ?? ''), '$'),
                'type'     => $type,
                'enum'     => $this->enumOf($type, (string) ($row['other'] ?? '')),
                'require'  => (string) ($row['require'] ?? '0'),
                'default'  => (string) ($row['default'] ?? ''),
                'desc'     => (string) ($row['desc'] ?? ''),
                'raw'      => (string) ($row['raw'] ?? ''),
                'php_type' => !empty($row['php_type']),
            ];
        }

        return $list;
    }

    /**
     * 把 config 里写的裸字符串参数行解析成结构
     */
    private function parseFieldLine(string $line): array
    {
        $parser = new DocParserLogic();
        $parsed = $parser->parse("/**\n * @param " . trim($line) . "\n */");

        return $parsed['param'][0] ?? ['name' => trim($line), 'type' => '', 'require' => '0', 'desc' => '', 'raw' => $line];
    }

    /**
     * 类型里的可选值：string(1|2|3) => ['1','2','3']；老 config 的 other 字段也当可选值读
     * @return string[]
     */
    private function enumOf(string $type, string $other = ''): array
    {
        $source = '';
        if (preg_match('/\(([^()]*)\)/', $type, $m)) {
            $source = $m[1];
        } elseif ($other !== '' && !in_array($other, ['-', '无'], true)) {
            $source = $other;
        }

        if ($source === '') {
            return [];
        }

        $parts = preg_split('/[|,、]/u', $source) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn($v) => $v !== '' && $v !== '-'));
    }

    /**
     * 同名参数只保留一份，后面的覆盖前面的（公共参数 -> 类注释 -> 方法注释）
     */
    private function mergeFields(array ...$groups): array
    {
        $merged = [];
        foreach ($groups as $rows) {
            foreach ($rows as $row) {
                if ($row['name'] === '') {
                    $merged[] = $row;
                    continue;
                }
                $merged[$row['name']] = $row;
            }
        }

        return array_values($merged);
    }

    /**
     * 返回字段按点号组装成嵌套树，data.list[].sku_id => data -> list[] -> sku_id
     * @return array<int, array>
     */
    private function buildReturnTree(array $returns): array
    {
        $tree = [];
        foreach ($returns as $row) {
            if ($row['name'] === '') {
                continue;
            }
            $segments = explode('.', $row['name']);
            $this->insertSegment($tree, $segments, $row);
        }

        return $tree;
    }

    /**
     * @param array<int, array> $tree
     * @param string[] $segments
     */
    private function insertSegment(array &$tree, array $segments, array $row): void
    {
        $current = array_shift($segments);
        $isArray = str_ends_with($current, '[]');
        $name    = $isArray ? substr($current, 0, -2) : $current;
        $isLeaf  = $segments === [];

        foreach ($tree as &$node) {
            if ($node['name'] !== $name) {
                continue;
            }
            $node['isArray'] = $node['isArray'] || $isArray;
            if ($isLeaf) {
                $node['type']   = $row['type'];
                $node['desc']   = $row['desc'];
                $node['source'] = $row['raw'];
            } else {
                $this->insertSegment($node['children'], $segments, $row);
            }
            unset($node);

            return;
        }
        unset($node);

        $node = [
            'name'     => $name,
            'type'     => $isLeaf ? $row['type'] : '',
            'desc'     => $isLeaf ? $row['desc'] : '',
            'isArray'  => $isArray,
            'source'   => $isLeaf ? $row['raw'] : '',
            'children' => [],
        ];
        if (!$isLeaf) {
            $this->insertSegment($node['children'], $segments, $row);
        }
        $tree[] = $node;
    }

    /**
     * 返回结构示例：按类型给占位值，前端 JsonViewer 直接展开
     * @param array<int, array> $tree
     */
    private function buildExample(array $tree): array
    {
        if ($tree === []) {
            return (array) $this->config['return_format'];
        }

        $example = [];
        foreach ($tree as $node) {
            $example[$node['name']] = $this->exampleValue($node);
        }

        return $example;
    }

    private function exampleValue(array $node): mixed
    {
        if ($node['children'] !== []) {
            $value = [];
            foreach ($node['children'] as $child) {
                $value[$child['name']] = $this->exampleValue($child);
            }
        } else {
            $value = $this->scalarOf($node);
        }

        return $node['isArray'] ? [$value] : $value;
    }

    /**
     * 叶子占位值：字符串给描述，数字给 0，布尔给 false，其它给描述字符串
     */
    private function scalarOf(array $node): mixed
    {
        $type = strtolower(strtok($node['type'], '(') ?: '');
        $text = $node['desc'] !== '' ? $node['desc'] : (string) $node['type'];

        return match ($type) {
            'int', 'integer', 'float', 'double', 'number' => 0,
            'bool', 'boolean'                             => false,
            'array', 'json'                               => [],
            'object'                                      => new \stdClass(),
            default                                       => $text,
        };
    }
}
