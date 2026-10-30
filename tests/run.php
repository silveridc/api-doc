<?php
/**
 * 解析护栏测试：php tests/run.php
 *
 * 无依赖、无框架，直接 require src/logic 下的两个纯 PHP 类。
 * fixture 里的注释行是从 D:/projects/api1 真实控制器抄的，
 * 每加一条解析规则就补一个断言，防止「描述里有个冒号就把参数吞掉」这类回归。
 */

require __DIR__ . '/../src/logic/DocParserLogic.php';
require __DIR__ . '/../src/logic/DocLogic.php';

use zhaoyj\apidoc\logic\DocLogic;
use zhaoyj\apidoc\logic\DocParserLogic;

$passed = 0;
$failed = 0;

function check(string $name, mixed $expected, mixed $actual): void
{
    global $passed, $failed;
    if ($expected == $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL  $name\n";
    echo "      expected: " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n";
    echo "      actual:   " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
}

function section(string $title): void
{
    echo "\n== $title\n";
}

/** 只取关心的键，免得断言被 raw 这类附带字段干扰 */
function only(array $row, string ...$keys): array
{
    return array_intersect_key($row, array_flip($keys));
}

/** 按行拼出 docblock 再解析，告警一起返回 */
function parse(string ...$lines): array
{
    $comment = "/**\n";
    foreach ($lines as $line) {
        $comment .= ' * ' . $line . "\n";
    }
    $comment .= ' */';

    $parser = new DocParserLogic();

    return ['doc' => $parser->parse($comment), 'warnings' => $parser->getWarnings()];
}

// ---------------------------------------------------------------- fixtures

class BaseFixtureController
{
    /**
     * @title 父类方法不该出现在子类文档里
     */
    public function parentOnly()
    {
    }
}

/**
 * @title 用户模块
 * @group 演示分组
 * @description 用户相关接口演示
 * @header string token - 登录令牌 :require
 * @param string lang(zh|en) - 语言
 */
class FixtureUserController extends BaseFixtureController
{
    /**
     * 获取用户信息
     * 标签前的自然语言行会并进 desc
     *
     * @title 获取用户信息
     * @endpoint GET /demo/info
     * @author zhaoyj
     * @param int $id - 用户ID :require
     * @param string $name - 用户名
     * @param string $kw 关键词
     * @param bool|int legacy - 旧版输出
     * @param string $b - 说明 default:zh
     * @param string $c - 说明 例如 H:i:s
     * @param string $a - 说明 默认:中文值
     * @param order_id:int - 老写法订单ID
     * @param string $times - 重试次数
     * @header string x-trace - 链路标识
     * @return Response
     * @data int code - 状态码
     * @data string message - 提示信息
     * @data object data - 用户数据
     * @data data.id - 用户ID
     * @data data.list[] - 明细数组
     * @data data.list[].sku_id - 商品ID
     * @data data.list[].num - 数量
     * @throws \think\db\exception\DbException
     * @throws \RuntimeException
     */
    public function info()
    {
    }

    /**
     * @title 老写法接口
     * @url /demo/legacy
     * @method post
     * @param string $sn - 序列号 必填
     * @return json
     * @return int status - 状态码
     */
    public function legacy()
    {
    }

    /**
     * @title 原生返回类型优先
     * @return json
     * @data int code - 状态码
     * @data string message - 提示信息
     */
    public function nativeTyped(): \stdClass
    {
        return new \stdClass();
    }

    /**
     * @title 只写原生返回类型
     */
    public function nativeOnly(): string|array
    {
        return [];
    }

    /**
     * @title 重复标签
     * @title 第二次出现的标题
     * @module 内部小组
     */
    public function duplicated()
    {
    }

    /**
     * 没有 @title 的方法不进目录树
     */
    public function notDocumented()
    {
    }
}

$fixtures = [FixtureUserController::class];

// ---------------------------------------------------------------- 解析器语法

section('DocParserLogic：参数行');

check(
    '新语法 :require',
    ['name' => 'id', 'type' => 'int', 'require' => '1', 'desc' => '用户ID'],
    only(parse('@param int $id - 用户ID :require')['doc']['param'][0], 'name', 'type', 'require', 'desc')
);
check(
    ':require 可以不带描述',
    ['name' => 'sign', 'type' => 'string', 'require' => '1', 'desc' => ''],
    only(parse('@param string $sign :require')['doc']['param'][0], 'name', 'type', 'require', 'desc')
);
check(
    '描述里的冒号不吞参数',
    ['name' => 'b', 'type' => 'string', 'require' => '0', 'desc' => '说明 default:zh'],
    only(parse('@param string $b - 说明 default:zh')['doc']['param'][0], 'name', 'type', 'require', 'desc')
);
check('时间格式冒号不误判', '说明 例如 H:i:s', parse('@param string $c - 说明 例如 H:i:s')['doc']['param'][0]['desc']);
check('中文冒号不误判', '说明 默认:中文值', parse('@param string $a - 说明 默认:中文值')['doc']['param'][0]['desc']);

$legacyLine = parse('@param order_id:int - 老写法订单ID');
check(
    '老写法 name:type 仍可解析',
    ['name' => 'order_id', 'type' => 'int', 'desc' => '老写法订单ID'],
    only($legacyLine['doc']['param'][0], 'name', 'type', 'desc')
);
check('老写法会产生告警', true, $legacyLine['warnings'] !== []);

check(
    '不写短横线也能取描述',
    ['name' => 'kw', 'type' => 'string', 'desc' => '关键词'],
    only(parse('@param string $kw 关键词')['doc']['param'][0], 'name', 'type', 'desc')
);
check(
    '联合类型',
    ['name' => 'legacy', 'type' => 'bool|int'],
    only(parse('@param bool|int legacy - 旧版输出')['doc']['param'][0], 'name', 'type')
);
check(
    '类型里的竖线枚举',
    ['name' => 'kind', 'type' => 'int(1|2|3)'],
    only(parse('@param int(1|2|3) kind - 类别')['doc']['param'][0], 'name', 'type')
);
check('老写法「必填」字样仍认', '1', parse('@param string $sn - 序列号 必填')['doc']['param'][0]['require']);
check('可选值写在名称后面也会被纠正', ['name' => 'lang', 'type' => 'string(zh|en)'], only(parse('@param string lang(zh|en) - 语言')['doc']['param'][0], 'name', 'type'));
check('纠正写法要告警', true, parse('@param string lang(zh|en) - 语言')['warnings'] !== []);
check('空 @param 解析不出名字', '', parse('@param')['doc']['param'][0]['name']);
check('空 @param 要告警', true, parse('@param')['warnings'] !== []);
check('请求头名里的短横线不当分隔符', 'x-request-id', parse('@header string x-request-id - 请求ID')['doc']['header'][0]['name']);

section('DocParserLogic：@endpoint / 重复标签 / 摘要');

check('@endpoint 方法+路径', ['method' => 'GET', 'url' => '/api/v1/ip'], parse('@endpoint GET /api/v1/ip')['doc']['endpoint']);
check('@endpoint 只写路径', ['method' => '', 'url' => '/api/v1/ip'], parse('@endpoint /api/v1/ip')['doc']['endpoint']);
check('@endpoint 方法小写也转大写', ['method' => 'POST', 'url' => '/a/b'], parse('@endpoint post /a/b')['doc']['endpoint']);
check('重复单值标签保留第一个', '一', parse('@title 一', '@title 二')['doc']['title']);
check('重复单值标签要告警', 1, count(parse('@title 一', '@title 二')['warnings']));
check('标签前的自然语言合成 desc', '摘要第一行 摘要第二行', parse('摘要第一行', '摘要第二行', '@title 标题')['doc']['desc']);
check('@description 归一为 desc', '说明文字', parse('@description 说明文字')['doc']['desc']);
check('@desc 原样可用', '说明文字', parse('@desc 说明文字')['doc']['desc']);

$standard = parse(
    '@title 标准标签',
    '@use \\app\\api\\controller\\ApiController',
    '@throws \\think\\db\\exception\\DbException',
    '@throws \\think\\db\\exception\\ModelNotFoundException'
);
check('@use 等无关标签不进解析结果', false, isset($standard['doc']['use']));
check('标准 PHPDoc 标签不产生告警', [], $standard['warnings']);

$throws = parse('@throws \\App\\Exception\\NotFound', '@throws \\RuntimeException');
check('@throws 收集成数组', ['\\App\\Exception\\NotFound', '\\RuntimeException'], $throws['doc']['throws']);
check('@throws 可重复且不告警', [], $throws['warnings']);

section('DocParserLogic：@return');

$p = parse(
    '@return Response',
    '@return \\think\\Response',
    '@return json',
    '@return int status - 状态码',
    '@return data.list[].sku_id - 商品ID',
    '@return count'
);
check(
    'PHP 返回类型被标记',
    [true, true, true, false, false, false],
    array_values(array_map(fn($r) => !empty($r['php_type']), $p['doc']['return']))
);
check('名为 count 的字段不被误判', 'count', $p['doc']['return'][5]['name']);
check('嵌套字段名保留', 'data.list[].sku_id', $p['doc']['return'][4]['name']);

section('DocParserLogic：@data');

$data = parse('@data int status - 状态码', '@data string message - 提示信息');
check('@data 收集字段', ['status', 'message'], array_column($data['doc']['data'], 'name'));
check('@data 不识别必填标记', '0', parse('@data string sign :require')['doc']['data'][0]['require']);
check('@data 单 token 不当返回类型', false, isset(parse('@data Response')['doc']['data'][0]['php_type']));

// ---------------------------------------------------------------- DocLogic

$doc = new DocLogic(['controller' => $fixtures]);

section('DocLogic：目录树');

$tree = $doc->tree();
check('按 @group 归组', '演示分组', $tree[0]['title']);
check('分组下是控制器', '用户模块', $tree[0]['children'][0]['title']);
check('控制器 desc 取 @description', '用户相关接口演示', $tree[0]['children'][0]['desc']);

$children = $tree[0]['children'][0]['children'];
check('@module 单独成节点', ['获取用户信息', '老写法接口', '原生返回类型优先', '只写原生返回类型', '内部小组'], array_column($children, 'title'));
check('没有 @title 的方法不进树', false, str_contains(implode(',', array_column($children, 'id')), 'notDocumented'));
check('父类方法不重复出文档', false, str_contains(implode(',', array_column($children, 'id')), 'parentOnly'));
check('@module 下挂着对应接口', 1, count($children[4]['children']));
check('叶子带可跳转 id', FixtureUserController::class . '::info', $children[0]['id']);
check('叶子带注释里的地址', '/demo/info', $children[0]['url']);
check('叶子带注释里的请求方式', 'GET', $children[0]['method']);
check('老写法 @url + @method 仍可用', ['/demo/legacy', 'POST'], [$children[1]['url'], $children[1]['method']]);

section('DocLogic：接口详情');

$info   = $doc->detail(FixtureUserController::class . '::info');
$params = array_column($info['params'], null, 'name');

check('参数条数（含类级 1 条）', 10, count($info['params']));
check(':require 生效', '1', $params['id']['require']);
check('描述里的冒号不丢参数', true, isset($params['b']));
check('冒号描述内容完整', '说明 default:zh', $params['b']['desc']);
check('类型括号里的可选值', ['zh', 'en'], $params['lang']['enum']);
check('类上的 @param 并进详情', true, isset($params['lang']));
check('没写短横线也能取到描述', '关键词', $params['kw']['desc']);
check('老写法参数也在', 'int', $params['order_id']['type']);
check('自然语言行进 desc', '获取用户信息 标签前的自然语言行会并进 desc', $info['desc']);
check('标题取 @title', '获取用户信息', $info['title']);
check('负责人取 @author', 'zhaoyj', $info['author']);
check('原始注释行随数据返回', true, in_array('int $id - 用户ID :require', array_column($info['params'], 'raw'), true));

$headers = array_column($info['headers'], null, 'name');
check('请求头条数（类级 1 + 方法级 1）', 2, count($info['headers']));
check('类上的 @header 并进详情', true, isset($headers['token']));
check('请求头必填', '1', $headers['token']['require']);
check('请求头没有类型', '', $headers['token']['type']);
check('方法上的 @header', '链路标识', $headers['x-trace']['desc']);

check('PHP 返回类型不混进返回字段', false, isset(array_column($info['returns'], 'name')['Response']));
check('PHP 返回类型单独给出', 'Response', $info['returnType']);
check('返回字段条数', 7, count($info['returns']));
check('@throws 随详情返回', ['\\think\\db\\exception\\DbException', '\\RuntimeException'], $info['throws']);

$rows = $info['returnTree'];
check('返回结构按点号嵌套', ['code', 'message', 'data'], array_column($rows, 'name'));
check('data 的子节点', ['id', 'list'], array_column($rows[2]['children'], 'name'));
check('list 是数组', true, $rows[2]['children'][1]['isArray']);
check('list 的子字段', ['sku_id', 'num'], array_column($rows[2]['children'][1]['children'], 'name'));
check('父节点自己也是字段时保留类型', 'object', $rows[2]['type']);
check(
    '示例 JSON 结构（没写类型的叶子用描述占位）',
    [
        'code'    => 0,
        'message' => '提示信息',
        'data'    => [
            'id'   => '用户ID',
            'list' => [['sku_id' => '商品ID', 'num' => '数量']],
        ],
    ],
    $info['returnExample']
);

$legacyInfo = $doc->detail(FixtureUserController::class . '::legacy');
check('老写法的 @return json 不当字段', 1, count($legacyInfo['returns']));
check('老写法的返回类型', 'json', $legacyInfo['returnType']);
check('老写法 @return 字段提示改用 @data', true, (bool) array_filter($legacyInfo['warnings'], fn($w) => str_contains($w, '@data')));

$native = $doc->detail(FixtureUserController::class . '::nativeTyped');
check('原生返回类型优先于 @return', 'stdClass', $native['returnType']);
check('原生返回类型时 @data 仍提供字段', ['code', 'message'], array_column($native['returns'], 'name'));

$nativeOnly = $doc->detail(FixtureUserController::class . '::nativeOnly');
check('只写原生返回类型', 'array|string', $nativeOnly['returnType']);
check('原生返回类型不产生返回字段', [], $nativeOnly['returns']);
check('原生返回类型不产生告警', [], $nativeOnly['warnings']);

$dup = $doc->detail(FixtureUserController::class . '::duplicated');
check('重复 @title 的告警随详情返回', true, $dup['warnings'] !== []);
check('没有 @return 时给出基础返回结构', ['status' => '200/300/301/302', 'message' => '提示信息'], $dup['returnExample']);

section('DocLogic：搜索与边界');

$hit = $doc->search('老写法');
check('按标题搜索', 1, count($hit));
check('搜索结果给出可跳转 id', FixtureUserController::class . '::legacy', $hit[0]['id']);
check('搜索不匹配参数描述', 0, count($doc->search('序列号')));
check('按地址搜索', 1, count($doc->search('/demo/info')));
check('按负责人搜索', 1, count($doc->search('zhaoyj')));
check('空关键词不返回全部', [], $doc->search(''));
check('未知 id 返回 null', null, $doc->detail('不存在的类::方法'));
check('未配置控制器时是空树', [], (new DocLogic(['controller' => []]))->tree());
check('类里没有接口时不给空节点', [], (new DocLogic(['controller' => [stdClass::class]]))->tree());

section('DocLogic：公共参数覆盖');

$overridden = new DocLogic([
    'controller'   => $fixtures,
    'public_param' => [
        ['name' => 'lang', 'type' => 'string', 'require' => '1', 'default' => 'en', 'desc' => '公共语言'],
        ['name' => 'trace', 'type' => 'string', 'desc' => '链路开关', 'other' => 'on|off'],
        'string sign - 公共签名 :require',
    ],
    'public_header' => [
        ['name' => 'token', 'require' => '0', 'desc' => '公共令牌'],
    ],
]);
$info2   = $overridden->detail(FixtureUserController::class . '::info');
$params2 = array_column($info2['params'], null, 'name');
check('同名参数方法级优先', '语言', $params2['lang']['desc']);
check('公共参数补进详情', true, isset($params2['trace']));
check('config 的 other 当可选值', ['on', 'off'], $params2['trace']['enum']);
check('字符串写法的公共参数也能解析', '公共签名', $params2['sign']['desc']);
check('字符串写法的公共参数带必填', '1', $params2['sign']['require']);
$headers2 = array_column($info2['headers'], null, 'name');
check('同名请求头类级优先', '登录令牌', $headers2['token']['desc']);

echo "\n" . str_repeat('-', 48) . "\n";
echo "通过 $passed 条，失败 $failed 条\n";

exit($failed === 0 ? 0 : 1);
