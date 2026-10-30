<?php
use think\facade\Route;
use zhaoyj\apidoc\controller\DocController;

$entry = '\zhaoyj\apidoc\controller\DocController@index';

Route::group(config('doc.route_prefix', 'apidoc'), function () use ($entry) {
    // 文档 JSON API
    Route::get('api/config', [DocController::class, 'apiConfig']);
    Route::get('api/list', [DocController::class, 'apiList']);
    Route::get('api/search', [DocController::class, 'apiSearch']);
    Route::get('api/info', [DocController::class, 'apiInfo']);
    Route::post('api/login', [DocController::class, 'apiLogin']);
    Route::post('api/debug', [DocController::class, 'apiDebug']);

    // SPA 入口（/apidoc 及 history 路由刷新时由组级 miss 兜底返回挂载页）
})->miss($entry);
