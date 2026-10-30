# think-apidoc

给 ThinkPHP 项目用的 API 文档扩展：反射读取控制器注释生成接口文档，自带 React 18 + Semi Design 的在线浏览与调试界面。装进 `vendor` 就能用，不用再把 `doc/` 目录拷到每个项目里。

- 文档地址：`http://项目域名/apidoc`
- 数据来源：`@title` / `@endpoint` / `@param` / `@header` / `@data` / `@return` 等注释标签，反射读取，不写注解类、不生成中间文件
- 返回类型优先读方法自身的 PHP 声明，其次读 `@return`；返回字段用 `@data`
- 接口地址自动推导：方法 `@endpoint` > 路由表 > 类 `@endpoint` + 方法名
- 可加访问密码，可在页面里直接调试接口

## 环境要求

| 依赖 | 要求 |
| --- | --- |
| PHP | >= 8.0，需要 `ext-curl`、`ext-json` |
| topthink/framework | `^6.0 \|\| ^8.0`（8.x 已实测，6.x 未实测，见「已知限制」） |
| Node.js（仅改前端时需要） | >= 20，包管理器用 pnpm |

## 安装

包还没发布到 Packagist，用 path 仓库或 VCS 仓库安装。

**同一台机器上的多个项目（path 仓库，推荐本地开发用）**

```bash
composer config repositories.apidoc path "D:/projects/api-doc"
composer require "zhaoyj/think-apidoc:@dev"
```

path 仓库是软链/junction，改包源码立刻在项目里生效，不用重新 `composer update`。

**跨机器（VCS 仓库）**

```bash
composer config repositories.apidoc vcs https://github.com/silveridc/api-doc.git
composer require "zhaoyj/think-apidoc:dev-master"
```

> 走 VCS 时需要先把包代码推到远端仓库；改了包代码要在项目里 `composer update zhaoyj/think-apidoc`。

**注册服务**

`composer.json` 里有 `extra.think.services`，think-installer 会自动把服务写进 `vendor/services.php`。如果没自动生效（比如手改了 `services.php`），在项目 `app/services.php` 里加一行即可：

```php
return [
    \zhaoyj\apidoc\Service::class,
];
```

## 发布前端资源并访问

```bash
php think apidoc:publish      # 把包内 frontend/dist 复制到 public/apidoc-static
php think apidoc:publish -f   # 已存在时覆盖
```

然后访问 `http://项目域名/apidoc`。

没执行这一步时 `/apidoc` 返回 404 并提示先运行 `apidoc:publish`。静态目录名固定是 `apidoc-static`，不能和路由前缀同名，原因见「已知限制」。

升级包版本后建议重新执行 `php think apidoc:publish -f`，否则页面还是旧的构建产物。

## 配置

项目里新建 `config/doc.php`，只写需要改的键，其余用包内默认值（`src/config.php`）。

```php
<?php
return [
    'enable'  => true,
    'title'   => '商城接口文档',
    'version' => '1.2.0',
    'password' => 'read-doc-pass',

    'controller' => [
        \app\controller\User::class,
        \app\controller\Order::class,
        \app\api\controller\Goods::class,
    ],

    // 每个接口详情都附加的公共参数/请求头
    'public_header' => [
        ['name' => 'token', 'require' => '1', 'default' => '-', 'desc' => '登录令牌'],
        'string x-client - 客户端标识 :require',
    ],
    'public_param' => [
        ['name' => 'lang', 'type' => 'string(zh|en)', 'require' => '0', 'default' => 'zh', 'desc' => '语言'],
        'int page - 页码',
    ],
];
```

| 键 | 默认值 | 说明 |
| --- | --- | --- |
| `enable` | `true` | 设为 `false` 时不注册任何文档路由，用来在生产环境下线文档 |
| `route_prefix` | `apidoc` | 文档路由前缀。前端构建产物里的接口路径是写死的，改这个键必须同步改前端并重新构建，见「前端二次开发」 |
| `title` | `API接口文档` | 页面标题、浏览器标题 |
| `version` | `1.0.0` | 文档版本号，只做展示，与包版本无关 |
| `copyright` | `''` | 页脚版权文案 |
| `password` | `''` | 访问密码。空字符串表示任何人可直接访问 |
| `controller` | `[]` | 要生成文档的控制器完整类名数组，不填就是空文档 |
| `filter_method` | `['_empty']` | 不生成文档的方法名数组；`__construct` 始终被过滤 |
| `return_format` | `status` / `message` | 接口没有任何 `@data` 返回字段时，返回示例用的基础字段 |
| `scan_route_files` | `true` | 注释没写 `@endpoint` 且当前请求的路由表里查不到时，是否静态扫描 `route/` 目录兜底。多应用大路由表可设为 `false` 提速 |
| `public_header` | `[]` | 所有接口详情都附加的请求头 |
| `public_param` | `[]` | 所有接口详情都附加的请求参数 |

`public_header` / `public_param` 的每一项可以写数组，也可以写一行字符串（格式与 `@param` / `@header` 相同）。字符串写法能表达名称、类型、说明、必填和可选值；**只有默认值要用数组写法**（数组里的 `other` 仍可写可选值，但推荐直接写进 `type`）。

数组合法键：`name`、`type`、`require`（`'0'`/`'1'`）、`default`、`desc`；`header` 没有类型，`type` 会被忽略。可选值写在 `type` 里：`'type' => 'string(zh|en)'`。老配置里的 `other` 字段仍会被当成可选值读。

合并顺序是「公共配置 → 类注释 → 方法注释」，同名参数/请求头后面的覆盖前面的。

## 注释写法

所有标签都是普通的 docblock 行，不需要注解类。解析结果在详情页直接可见；写法过时或解析不出名称时，详情页顶部会显示告警。

### 类注释

```php
/**
 * @title 用户模块
 * @group 演示分组
 * @description 用户相关接口演示
 * @endpoint /demo/user
 * @header string token - 登录令牌 :require
 * @param string lang(zh|en) - 语言
 */
class User
{
```

| 标签 | 作用 |
| --- | --- |
| `@title` | 控制器节点显示名，不写则用类名 |
| `@group` | 目录树最外层的分组名。多个控制器写同一个 `@group` 会归到同一分组下；不写则控制器类自己作为一个顶层节点 |
| `@description` / `@desc` | 控制器说明 |
| `@endpoint` | 类级地址前缀。方法既没写 `@endpoint`、也没命中路由表时，按「前缀 + 方法名」推导地址；写成 `@endpoint GET /demo/user` 时，请求方式也作为推导结果的默认值 |
| `@header` | 类级请求头，合并进该类所有方法的详情 |
| `@param` | 类级公共参数，合并进该类所有方法的详情 |

### 方法注释

```php
/**
 * @title 获取用户信息
 * @endpoint GET /demo/user/info
 * @description 按用户ID查询
 * @author zhaoyj
 * @version 1.0
 * @module 用户
 * @param int $id - 用户ID :require
 * @param string $name - 用户名
 * @header string x-trace - 链路标识
 * @return \think\Response
 * @data int status - 状态码
 * @data string message - 提示信息
 * @data object data - 用户数据
 * @data data.list[] - 明细数组
 * @data data.list[].sku_id - 商品ID
 * @throws \think\db\exception\DbException
 */
public function info()
{
```

| 标签 | 作用 |
| --- | --- |
| `@title` | **必填**，没有 `@title` 的方法不会进目录树 |
| `@endpoint` | 接口地址，写法见「接口地址推导优先级」 |
| `@description` / `@desc` | 接口说明 |
| `@param` | 请求参数，可多行 |
| `@header` | 请求头，可多行；与类上的 `@header` 合并 |
| `@return` | 返回类型，一行就够，会显示成「返回类型：…」 |
| `@data` | 返回字段，可多行，支持点号嵌套与 `[]` 数组 |
| `@throws` | 可能抛出的异常类，可多行，详情页「可能抛出」区块展示 |
| `@author` | 负责人 |
| `@version` | 版本号，详情页展示 |
| `@module` | 在控制器内部再切一个小分组，同级方法归到该节点下 |

标签之前、没有 `@` 的自然语言行会合并成接口说明；如果同时写了 `@description`，以标签为准。

搜索匹配 `@title`、`@description`、`@author` 和接口地址（推导后的 URL），**不匹配**参数名和参数说明。

### 接口地址推导优先级

详情页标题下方会标出地址来源：

| 来源标记 | 含义 |
| --- | --- |
| 接口注释 | 方法上写了 `@endpoint` |
| 路由表 | 从 ThinkPHP 路由规则里查到 |
| 类注解推导 | 类上写了 `@endpoint`，按「前缀 + 方法名」拼出来 |
| 未设置路由 | 三处都没有，页面提示；调试地址为空时发送按钮不可用 |

1. **方法 `@endpoint`**（最高优先级）
   - `@endpoint GET /demo/user/info`：完整写法，地址即 `/demo/user/info`，不会再拼类前缀。
   - `@endpoint /demo/user/info`：只写地址，页面上请求方式显示 `—`，调试默认按 `GET` 发送。
   - `@endpoint user/info`：相对路径，会拼在类上的 `@endpoint` 后面。
   - 请求方式支持 `GET` / `POST` / `PUT` / `DELETE` / `PATCH` / `HEAD` / `OPTIONS`，大小写不敏感。
2. **路由表**
   - 同时查当前请求已加载的规则，以及静态扫描 `route/*.php`、`app/*/route/*.php` 得到的规则，多应用会自动带上应用名。
   - URL 里的 `<id>` 这类变量会显示成 `:id`，可选段 `[...]` 会被去掉。
   - 同一个方法注册了多个地址时，取第一条规则的地址；同一个地址注册了多个请求方式时合并成 `GET/POST`（按字母排序）；其余地址在调试面板里作为「其他可用路由」快捷切换。
   - 注册成 `any` 的规则不产生具体请求方式，显示为空。
   - 静态扫描只认常见的 `Route::get('path', 'Controller/method')`、`Route::rule` / `Route::match` 和字符串前缀的 `Route::group`。`Route::resource`、循环生成、数组回调等写法扫不到，这类接口请直接写 `@endpoint`。
3. **类 `@endpoint` + 方法名**
   - 类上 `@endpoint /demo/shop`，方法 `detail` 推导为 `/demo/shop/detail`；类上写了请求方式就直接沿用。
4. **未设置路由**
   - 目录树里地址显示「未设置路由」，详情页给出提示；调试面板的地址可以手工填，填完才能发送。

### 参数行格式

`@param` / `@header` 的每一行都是普通文本：

```
类型 名称 -说明文字
```

- 类型是自由字符串，`int` `string` `float` `bool` `boolean` `array` `object` `json` `mixed` 这些常见类型会影响返回示例的占位值，其它类型按原样展示。
- 名称前的 `$` 可写可不写，解析时会去掉；名称里的反斜杠也会被去掉。
- 结构段和说明之间的分隔符是「空白 + 一个或多个短横线 + 空白」。说明里可以随便写冒号、竖线、空格，不会影响解析。
- 不写短横线时，`@param string $kw 关键词` 也会把后面的内容当说明；不写类型时只留一个 token（`@param page - 页码`），写两个 token 会把第二个当成名称。
- 请求头没有类型，`@header` 行里的第一个 token 仍按类型占位处理，最终展示时会丢弃类型。

### 必填标记

- `:require` 或 `:required`，大小写不敏感，写在行内任意位置都行，解析时会从正文里摘掉：`@param int $id - 用户ID :require`。
- 说明里出现「必填」或 `required` 也算必填，兼容老注释。
- `@return` / `@data` 没有必填概念。

### 可选值

写在类型后面的括号里，用 `|`、`,` 或 `、` 分隔：

```php
@param string status(pending|paid|closed) - 订单状态
```

解析后详情页会在「类型」列里把可选值显示成标签，调试面板渲染成下拉框。

不要把可选值写在名称后面（`@param string status(pending|paid)`）。解析器会把它纠正到类型上，同时给一条告警。

### 返回类型与返回字段

**返回类型**按下面的顺序取，页面显示成「返回类型：…」：

1. 方法自己的 PHP 返回类型声明，比如 `public function info(): \think\Response`。有原生声明时不再看 PHPDoc 的 `@return`。
2. 方法没写原生类型时，读 `@return`：`@return \think\Response`、`@return array`、`@return json`。
3. 都没有则留空。

**返回字段**全部写在 `@data` 里，格式与参数行一致：

```
类型 名称 -说明
```

- 用点号表达嵌套，`[]` 结尾表示数组：`data.list[].sku_id` 会渲染成 `data` → `list[]` → `sku_id` 的树。
- 可以先声明父字段再写子字段，例如 `@data object data - 用户数据` 与 `@data data.id - 用户ID` 能合并到同一个 `data` 节点。
- 没有 `@data` 时返回字段为空，但返回示例仍会生成；一条 `@data` 都没有且也没有 `@return` 时，示例退化成 `return_format` 配置里的基础字段。
- 返回示例按类型生成占位值：数字 `0`、布尔 `false`、数组/JSON `[]`、对象 `{}`，其它类型用说明文字（没有说明则用类型名）。

老注释把字段写在 `@return` 里也能继续显示：没有 `@data` 时会回退使用这些行，同时在详情页提示「返回字段请改用 @data」；如果已经写了 `@data`，`@return` 里的字段行会被忽略并给出提示。新注释请统一用 `@data`。

### 解析告警

详情页顶部会列出一行一条的告警，常见的有：

- 单值标签重复（`@title`、`@endpoint` 等），保留第一个；
- 老写法 `名字:类型`，仍能解析，但建议改成 `类型 名字`；
- 老写法把返回字段写在 `@return` 里，建议迁到 `@data`；
- 可选值写在了名称后面，已自动纠正；
- 字段行没解析出名称，原样返回。

`@use`、`@see` 等解析器不认识的标签会被直接忽略，既不展示也不告警；标准 PHPDoc 的 `@throws` 会收集起来，在详情页「可能抛出」区块展示。

## 访问密码

`password` 为空时任何访客可直接打开。设置密码后：

1. `/apidoc` 页面照常加载，但前端请求 `/apidoc/api/list` 会拿到 401，页面切换到密码卡片；
2. 密码通过 `POST /apidoc/api/login`（字段 `pass`）校验，服务端记录登录状态；
3. 之后 `/apidoc/api/list`、`/api/info`、`/api/search`、`/api/debug` 才放行，未登录一律 401。

登录状态存在服务端 cache 里，不是按访客区分的，见「已知限制」。

## 接口调试

详情页的「在线调试」区块由服务端用 curl 代发起请求，可以避开浏览器跨域限制。

- 地址默认取接口推导出的路径。相对路径会先拼成当前站点 origin（开发模式下拼 `VITE_API_TARGET`），也可以直接填完整 URL 调试别的服务。
- 请求头按行填写；Cookie 有单独输入框；参数按注释里的默认值预填，可选值渲染成下拉框。
- 支持 GET / POST / PUT / DELETE，参数与请求头按下面规则发送：

| 方式 | 参数如何发送 |
| --- | --- |
| GET | 拼到 URL query，空值和字符串 `0` 会被过滤（历史行为） |
| POST | 作为表单字段提交 |
| PUT | 作为表单字段提交（multipart） |
| DELETE | **参数不会发送**（既不拼 query 也不带 body），这是历史实现保留的行为 |

- 返回结果按文本渲染，是 JSON 时自动展开成树；连不上目标地址或超时时返回 `status: "404"` 和 `接口地址无法访问！`。
- 服务端 curl 有硬超时：连接 5 秒、总耗时 25 秒。超过 25 秒的慢接口会被切断并按「地址无法访问」返回，这不是目标挂了，而是超时上限；25 秒刻意小于 PHP 默认的 `max_execution_time=30`，否则会先 fatal，前端只能看到 500 而拿不到可读提示。
- 页面里的 `curl_code` 只是给人复制看的命令拼接，不会真的执行；请求方式是 `GET/POST` 这种多方法时，命令里取第一个。

## 前端二次开发

前端源码在 `frontend/`（React 18 + TypeScript + Vite 6 + Semi Design），运行时读取的是包内的 `frontend/dist`，**改完前端必须重新构建并把 `dist` 提交进包仓库**，否则各项目拿到的还是旧页面。

```bash
cd frontend
pnpm install
pnpm run build     # tsc --noEmit 类型检查 + vite build
```

产物输出到 `frontend/dist`，再到项目里 `php think apidoc:publish -f`。

本地联调可以单独起 vite：`pnpm run dev`（默认 5199），`vite.config.ts` 里已把 `/apidoc` 代理到 `http://127.0.0.1:8018`，用环境变量 `VITE_API_TARGET` 换后端地址。开发模式下调试面板也会把相对路径拼到 `VITE_API_TARGET`，避免请求打到 vite 自己身上。

要整体换访问前缀，需要同时改这几处并重新构建：

1. `config/doc.php` 的 `route_prefix`；
2. `frontend/src/api.ts` 的 `BASE`。

`frontend/vite.config.ts` 的 `base` 是静态资源前缀（`/apidoc-static/`），与路由前缀无关，只有改静态目录名时才需要一起改。

源码结构：

| 文件 | 作用 |
| --- | --- |
| `src/App.tsx` | 页面状态机（加载/密码/就绪/错误）、搜索、标签页、详情缓存 |
| `src/api.ts` | 后端接口封装与 401 处理 |
| `src/ui.tsx` | 请求方式标签、地址来源标签、调试地址拼接、复制 |
| `src/components/DocTree.tsx` | 目录树与搜索结果 |
| `src/components/InfoPanel.tsx` | 接口详情、返回字段树、返回示例、curl |
| `src/components/DebugPanel.tsx` | 在线调试表单与响应展示 |
| `src/components/PassView.tsx` | 密码页 |
| `src/styles.css` | Semi 设计变量覆盖与页面样式 |

## 已知限制

- **静态目录不能与路由前缀同名。** 曾经把产物发布到 `public/apidoc/`，PHP 内置服务器会把 `/apidoc/api/config` 解析成 `SCRIPT_NAME=/apidoc/index.html` + `PATH_INFO=/api/config`，全部请求落到路由 miss，接口返回的是 SPA 的 HTML。所以静态目录固定叫 `apidoc-static`。
- **`public_path()` 末尾带目录分隔符。** 包内取文件一律写成 `public_path('apidoc-static') . 'index.html'`；写成 `public_path('apidoc-static/index.html')` 会拼成 `index.html\`，`is_file()` 恒为 false。
- **登录态是全局 cache，不是按访客隔离。** `checkLogin()` 判断的是 `cache('apidoc-pass') === sha1($password)`，任何一个人登录成功后，在 cache 过期前所有访客都算已登录。这是原模块的行为，改成包时原样保留。多个同事共用一套文档、或希望按人鉴权时，应改造成 session；生产环境更建议直接把 `enable` 设为 `false`。
- **调试请求由服务端发出。** 目标地址必须是运行 PHP 的那台机器能访问到的地址，填 `127.0.0.1` 调试只有浏览器侧可达的内网服务会失败。`CURLOPT_SSL_VERIFYPEER` / `VERIFYHOST` 被关闭，自签证书能调通。
- **`php think run` 下调试不通本项目的接口。** 内置服务器是单进程的，服务端等自己响应属于自我死锁：实测会占住唯一的 worker 直到 25 秒超时，期间整个站无响应，超时后返回 `接口地址无法访问！` 并自动恢复。用 nginx / php-fpm 部署没有这个问题；本地想用 `php think run` 调试自己的接口，请另开一个端口把项目再起一份，把地址填成那个端口。
- **路由表推导依赖静态扫描。** 当前请求没加载的路由只能靠正则扫文件兜底，`Route::resource`、循环注册、数组回调等动态写法扫不到；这类接口请显式写 `@endpoint`。把 `scan_route_files` 设为 `false` 后只认当前请求已加载的规则。
- **`class Service extends \think\Service` 不能写成 `use think\Service`。** 类名与导入名同名，PHP 会报 `Cannot redeclare class zhaoyj\apidoc\Service (previously declared as local import)`。
- **路由 miss 用字符串回调目标。** `->miss('\zhaoyj\apidoc\controller\DocController@index')`，不能用数组，TP8 里 miss 的参数类型是 `string|Closure`。
- **ThinkPHP 6 未实测。** `composer.json` 声明兼容 `^6.0`，全部验证都在 TP 8.1.4 / PHP 8.5 上完成。TP6 的路由 miss、`public_path()` 尾分隔符行为建议在自己的 TP6 项目里跑一遍再接入。

## 目录结构

```
composer.json          包定义，extra.think.services 自动注册服务
src/Service.php        合并默认配置、注册命令与路由
src/config.php         包内默认配置
src/routes.php         apidoc 路由组
src/console/PublishCommand.php   apidoc:publish 命令
src/controller/DocController.php 文档接口、登录、在线调试
src/logic/DocLogic.php           目录树/详情/搜索/返回结构组装
src/logic/DocParserLogic.php     注释解析
src/logic/EndpointResolver.php   接口地址推导（注释 / 路由表 / 类前缀）
frontend/              React 源码
frontend/dist/         构建产物，随包发布
tests/run.php          注释解析护栏测试
```

解析相关的改动跑一遍护栏测试（不依赖框架）：

```bash
php tests/run.php
```

## 许可

Apache-2.0
