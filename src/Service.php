<?php
declare(strict_types=1);

namespace zhaoyj\apidoc;

use zhaoyj\apidoc\console\PublishCommand;

/**
 * ThinkPHP 扩展服务：通过 composer.json extra.think.services 自动发现，
 * 也可手动注册到项目 app/services.php
 */
class Service extends \think\Service
{
    public function boot()
    {
        // 合并包内默认配置，项目 config/doc.php 中已定义的键优先
        $defaults = (array) include __DIR__ . '/config.php';
        $config = array_merge($defaults, (array) $this->app->config->get('doc', []));
        $this->app->config->set($config, 'doc');

        $this->commands([PublishCommand::class]);

        if (!$config['enable']) {
            return;
        }
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
    }
}
