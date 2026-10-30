<?php
// 包内默认配置。项目里新建 config/doc.php 可按需覆盖同名键。
return [
    // 是否注册文档路由（生产环境如需下线文档，可设为 false）
    'enable'        => true,

    // 路由前缀：SPA 入口为 http://项目域名/apidoc
    // 注意：前端构建产物固定请求 /apidoc/*，修改前缀需同步重新构建 frontend
    'route_prefix'  => 'apidoc',

    // 站点信息
    'title'         => 'API接口文档',
    'version'       => '1.0.0',
    'copyright'     => '',

    // 访问密码，为空则任何人可直接访问
    'password'      => '',

    // 需要生成文档的控制器类名（完整命名空间）
    'controller'    => [
        // \app\controller\User::class,
    ],

    // 过滤掉不生成文档的方法名
    'filter_method' => ['_empty'],

    // 返回结构示例的基础字段（接口没写任何 @return 时才用得上）
    'return_format' => [
        'status'  => '200/300/301/302',
        'message' => '提示信息',
    ],

    // 接口地址推导：注释没写 @endpoint 时先查当前请求的路由表，查不到再静态扫描 route 目录
    // 关掉后只认当前请求已加载的路由（多项目大路由表时可提速）
    'scan_route_files' => true,

    // 所有接口详情都附加的公共请求头 / 公共参数
    'public_header' => [
        // ['name' => 'token', 'require' => '1', 'default' => '-', 'desc' => '登录令牌'],
    ],
    'public_param' => [
        // ['name' => 'lang', 'type' => 'string(zh|en)', 'require' => '0', 'default' => 'zh', 'desc' => '语言'],
    ],
];
