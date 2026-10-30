<?php
namespace zhaoyj\apidoc\logic;

/**
 * 注释解析器：把 docblock 解析成结构化数组
 *
 * 列定义（唯一分隔符是「空白 + 短横线」，描述里的冒号、竖线、空格都不影响解析）：
 *   @param  类型 名称 -描述 :require
 *   @header 类型 名称 -描述 :require
 *   @return 类型 名称 -描述
 */
class DocParserLogic
{
    /** 值可重复、需要收集成数组的标签 */
    private const LIST_TAGS = ['param', 'header', 'return', 'data'];

    /** 解析器认识的标签，其余标准 PHPDoc 标签（@use、@see 等）直接忽略，不进结果也不告警 */
    private const KNOWN_TAGS = [
        'param', 'header', 'return', 'data', 'throws',
        'title', 'endpoint', 'desc', 'description', 'group', 'module',
        'author', 'version', 'url', 'method',
    ];

    /** 必填标记（:require / :required，大小写不敏感） */
    private const REQUIRE_MARK = '/\s*:requi(?:re|red)\b/i';

    /** 老写法里「名字:类型」的键值对，冒号左边必须是 ASCII 字符 */
    private const LEGACY_PAIR = '/^([A-Za-z_][A-Za-z0-9_]*):(.*)$/';

    /** 小写也判定为 PHP 类型声明的内置关键字 */
    private const TYPE_WORDS = [
        'void', 'mixed', 'array', 'object', 'string', 'int', 'integer',
        'float', 'double', 'bool', 'boolean', 'null', 'true', 'false',
        'self', 'static', 'json', 'number', 'never',
    ];

    /** 解析结果 */
    private array $params = [];

    /** @var string[] 解析过程中的告警，随文档接口返回给前端展示 */
    private array $warnings = [];

    /**
     * 解析注释
     * @param string $doc docblock 原文
     * @return array
     */
    public function parse(string $doc = ''): array
    {
        $this->params   = [];
        $this->warnings = [];

        if ($doc === '') {
            return $this->params;
        }
        if (preg_match('#^/\*\*(.*)\*/#s', $doc, $comment) === false) {
            return $this->params;
        }
        if (preg_match_all('#^\s*\*(.*)#m', trim($comment[1]), $lines) === false) {
            return $this->params;
        }
        $this->parseLines($lines[1]);

        return $this->params;
    }

    /**
     * 解析过程中的告警（重复标签、无法识别的写法等）
     * @return string[]
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param string[] $lines
     */
    private function parseLines(array $lines): void
    {
        $text = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }
            if ($line[0] === '@' && preg_match('/^@(\w+)(?:\s+(.*))?$/s', $line, $m)) {
                $tag = strtolower($m[1]);
                if (in_array($tag, self::KNOWN_TAGS, true)) {
                    $this->setParam($tag, trim((string) ($m[2] ?? '')));
                }
                continue;
            }
            // 标签之前的自然语言行作为摘要
            $text[] = $line;
        }

        if ($text !== [] && !isset($this->params['desc'])) {
            $this->params['desc'] = trim(implode(' ', $text));
        }
    }

    /**
     * @param string $tag
     * @param string $value
     */
    private function setParam(string $tag, string $value): void
    {
        // 异常类名带命名空间，原样收集，不走参数行的结构解析
        if ($tag === 'throws') {
            $this->params['throws'][] = $value;
            return;
        }

        if (in_array($tag, self::LIST_TAGS, true)) {
            $this->params[$tag][] = $this->parseFieldLine($tag, $value);
            return;
        }

        if ($tag === 'description') {
            $tag = 'desc';
        }

        if (isset($this->params[$tag]) && $this->params[$tag] !== '') {
            $this->warnings[] = "标签 @$tag 重复出现，保留第一个：$value";
            return;
        }

        $this->params[$tag] = $tag === 'endpoint' ? $this->parseEndpoint($value) : $value;
    }

    /**
     * 解析一行参数/请求头/返回字段
     * @param string $tag param|header|return
     * @param string $line
     * @return array{name:string,type:string,require:string,desc:string,raw:string}
     */
    private function parseFieldLine(string $tag, string $line): array
    {
        $raw = $line;

        // :require 可以写在行内任意位置（描述里也行），先摘掉再解析结构
        $require = '0';
        $allowRequire = !in_array($tag, ['return', 'data'], true);
        if ($allowRequire && preg_match(self::REQUIRE_MARK, $line)) {
            $require = '1';
            $line    = (string) preg_replace(self::REQUIRE_MARK, '', $line);
        }

        $parts  = preg_split('/\s*-{1,}\s+/u', $line, 2);
        $struct = trim((string) $parts[0]);
        $desc   = trim((string) ($parts[1] ?? ''));

        // 老写法把「必填」写在描述里，继续认，但不是唯一途径
        if ($allowRequire && $require === '0'
            && (str_contains($desc, '必填') || preg_match('/\brequired\b/i', $desc))) {
            $require = '1';
        }

        [$type, $name, $tail] = $this->splitStruct($struct);

        // 可选值常被写成 名称(值)，挪到类型上并提示正确写法，免得参数名带括号
        if ($name !== '' && preg_match('/^(.*?)\(([^()]*)\)$/u', $name, $m)) {
            $this->warnings[] = "可选值请写在类型后面：$raw";
            $name             = $this->cleanName($m[1]);
            $type             = $type === '' ? $m[2] : $type . '(' . $m[2] . ')';
        }

        if ($tail !== '') {
            $desc = $desc === '' ? $tail : $tail . ' ' . $desc;
        }

        if ($name === '') {
            $this->warnings[] = "@$tag 没解析出参数名，原样输出：$raw";
        }

        $item = [
            'name'    => $name,
            'type'    => $type,
            'require' => $require,
            'desc'    => $desc,
            'raw'     => $raw,
        ];

        // `@return Response`、`@return \think\Response` 是 PHP 的返回类型声明，不是返回字段
        if ($tag === 'return' && $desc === '' && $this->isPhpTypeWord($struct)) {
            $item['php_type'] = true;
        }

        return $item;
    }

    /**
     * 单个 token 是否是 PHP 类型声明的写法：类名首字母大写、带命名空间、或是内置类型关键字
     */
    private function isPhpTypeWord(string $struct): bool
    {
        if ($struct === '' || str_contains($struct, ' ') || str_contains($struct, '.') || str_ends_with($struct, '[]')) {
            return false;
        }
        if (str_contains($struct, '\\')) {
            return true;
        }
        if (ctype_upper($struct[0])) {
            return true;
        }

        return in_array(strtolower($struct), self::TYPE_WORDS, true);
    }

    /**
     * 结构段拆成 类型 / 名称 / 尾巴
     * 规则：第一个 token 是类型，第二个是名称，多出来的并入描述；单个 token 时它只是名称
     * 老写法 name:type 识别成 名称+类型
     *
     * @return array{0:string,1:string,2:string}
     */
    private function splitStruct(string $struct): array
    {
        if ($struct === '') {
            return ['', '', ''];
        }

        $tokens = array_values(array_filter(preg_split('/\s+/u', $struct) ?: [], fn($t) => $t !== ''));

        // 老写法：形如 name:type 的键值对，名字取冒号左边，类型取右边
        foreach ($tokens as $i => $token) {
            if (preg_match(self::LEGACY_PAIR, $token, $m)) {
                unset($tokens[$i]);
                $rest = array_values(array_filter($tokens, fn($t) => $t !== ''));
                $this->warnings[] = '老写法 "名字:类型" 请改成 "类型 名字"：' . $token;

                return [$this->humanType($m[2]), $m[1], implode(' ', $rest)];
            }
        }

        if (count($tokens) === 1) {
            return ['', $this->cleanName($tokens[0]), ''];
        }

        $type = (string) array_shift($tokens);
        $name = (string) array_shift($tokens);

        return [$type, $this->cleanName($name), implode(' ', $tokens)];
    }

    /**
     * 去掉参数名上的 $ 与命名空间反斜杠
     */
    private function cleanName(string $name): string
    {
        return ltrim(str_replace('\\', '', $name), '$');
    }

    /**
     * 老写法的类型简写转成可读名
     */
    private function humanType(string $type): string
    {
        $map = [
            'string'  => 'string',
            'int'     => 'int',
            'float'   => 'float',
            'boolean' => 'bool',
            'bool'    => 'bool',
            'date'    => 'date',
            'array'   => 'array',
            'object'  => 'object',
        ];
        $key = strtolower(trim($type));

        return $map[$key] ?? trim($type);
    }

    /**
     * 解析 @endpoint：`GET /api/v1/ip`、`/api/v1/ip`、`GET`
     * @return array{method:string,url:string}
     */
    private function parseEndpoint(string $value): array
    {
        $value = trim($value);
        $method = '';
        $url    = '';

        if (preg_match('/^(GET|POST|PUT|DELETE|PATCH|HEAD|OPTIONS)\b\s*(.*)$/i', $value, $m)) {
            $method = strtoupper($m[1]);
            $url    = trim($m[2]);
        } else {
            $url = $value;
        }

        return ['method' => $method, 'url' => $url];
    }
}
