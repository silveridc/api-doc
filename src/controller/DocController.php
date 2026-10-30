<?php
namespace zhaoyj\apidoc\controller;

use think\App;
use think\Response;
use think\facade\Config;
use zhaoyj\apidoc\logic\DocLogic as Doc;
use zhaoyj\apidoc\logic\EndpointResolver;

class DocController
{
    /**
     * @var App 应用实例
     */
    protected $app;

    /**
     * @var \think\Request Request实例
     */
    protected $request;

    /**
     * @var Doc
     */
    protected $doc;

    public function __construct(App $app)
    {
        $this->app = $app;
        $this->request = $app->request;
        $this->initialize();
    }

    protected function initialize()
    {
        $config = (array) Config::get('doc');
        $this->doc = new Doc($config, new EndpointResolver($this->app, $config));
    }

    /**
     * 文档入口：返回前端 SPA 挂载页（先执行 php think apidoc:publish 发布到 public/apidoc-static）
     * @return Response
     */
    public function index()
    {
        // public_path() 返回带尾部分隔符的目录路径
        $path = public_path('apidoc-static') . 'index.html';
        if (!is_file($path)) {
            return json(['status' => 404, 'message' => '文档前端资源未发布，请先执行 php think apidoc:publish'], 404);
        }
        return response((string) file_get_contents($path), 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * 站点配置：标题/版本/版权/是否需要密码
     */
    public function apiConfig()
    {
        return json([
            'title'     => Config::get('doc.title'),
            'version'   => Config::get('doc.version'),
            'copyright' => Config::get('doc.copyright'),
            'needPass'  => (string) Config::get('doc.password', '') !== '',
        ]);
    }

    /**
     * 接口列表（目录树数据）
     */
    public function apiList()
    {
        if (!$this->checkLogin()) {
            return json(['status' => 401, 'message' => '未登录'], 401);
        }
        return json(['list' => $this->doc->tree()]);
    }

    /**
     * 接口搜索
     */
    public function apiSearch()
    {
        if (!$this->checkLogin()) {
            return json(['status' => 401, 'message' => '未登录'], 401);
        }
        return json(['list' => $this->doc->search((string) $this->request->get('query', ''))]);
    }

    /**
     * 接口详情
     */
    public function apiInfo()
    {
        if (!$this->checkLogin()) {
            return json(['status' => 401, 'message' => '未登录'], 401);
        }
        $name = $this->request->get('name');
        if (!is_string($name) || !str_contains($name, '::')) {
            return json(['status' => 400, 'message' => '参数错误'], 400);
        }
        $info = $this->doc->detail($name);
        if ($info === null) {
            return json(['status' => 404, 'message' => '接口不存在'], 404);
        }
        $info['curl_code'] = $this->buildCurlCode($info);
        return json($info);
    }

    /**
     * 登录（SPA 版）
     */
    public function apiLogin()
    {
        return $this->login();
    }

    /**
     * 接口调试（SPA 版）
     */
    public function apiDebug()
    {
        if (!$this->checkLogin()) {
            return json(['status' => 401, 'message' => '未登录'], 401);
        }
        return $this->debug();
    }

    /**
     * 生成 curl 命令（供前端复制，不执行）
     * @param array $info
     * @return string
     */
    protected function buildCurlCode(array $info)
    {
        $url = $info['endpoint']['url'];
        // GET/POST 这种多方法注释生成的 curl 只能取第一个，否则命令本身不合法
        $method = $info['endpoint']['method'] !== '' ? explode('/', $info['endpoint']['method'])[0] : 'GET';
        $params = [];
        foreach ($info['params'] as $param) {
            if ($param['default'] !== '') {
                $params[$param['name']] = $param['default'];
            }
        }
        $query = count($params) > 0 ? '?' . http_build_query($params) : '';

        $curl = 'curl --location --request ' . $method . " '" . $this->request->domain() . $url . $query . "'";
        foreach ($info['headers'] as $header) {
            $curl .= " \\\n  --header '" . $header['name'] . ":'";
        }

        return $curl;
    }

    /**
     * 验证密码
     * @return bool
     */
    protected function checkLogin()
    {
        $pass = (string) Config::get('doc.password', '');
        if ($pass === '') {
            return true;
        }
        return cache('apidoc-pass') === sha1($pass);
    }

    /**
     * 登录
     * @return string
     */
    public function login()
    {
        $pass = (string) Config::get('doc.password', '');
        if ($pass === '') {
            $data = ['status' => '200', 'message' => '登录成功'];
        } elseif ($this->request->param('pass') === $pass) {
            cache('apidoc-pass', sha1($pass));
            $data = ['status' => '200', 'message' => '登录成功'];
        } else {
            $data = ['status' => '401', 'message' => '密码错误'];
        }
        return json($data);
    }

    /**
     * 接口访问测试
     * @return \think\Response
     */
    public function debug()
    {
        $data = $this->request->param();
        $api_url = (string) $this->request->param('url', '');
        $res['status'] = '404';
        $res['message'] = '接口地址无法访问！';
        $method = (string) $this->request->param('method_type', 'GET');
        $cookie = (string) $this->request->param('cookie', '');
        $headers = (array) $this->request->param('header', []);
        unset($data['method_type']);
        unset($data['url']);
        unset($data['cookie']);
        unset($data['header']);
        $res['result'] = $this->http_request($api_url, $cookie, $data, $method, $headers);
        if ($res['result']) {
            $res['status'] = '200';
            $res['message'] = 'success';
        }
        return json($res);
    }

    /**
     * curl模拟请求方法
     * @param string $url
     * @param string $cookie
     * @param array $data
     * @param string $method
     * @param array $headers
     * @return mixed
     */
    private function http_request(string $url, string $cookie = '', array $data = [], string $method = 'GET', array $headers = [])
    {
        $curl = curl_init();
        if (count($data) && $method == 'GET') {
            $data = array_filter($data);
            $url .= '?' . http_build_query($data);
            $url = str_replace(['%5B0%5D'], ['[]'], $url);
        }
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        if (count($headers)) {
            $head = [];
            foreach ($headers as $name => $value) {
                $head[] = $name . ':' . $value;
            }
            curl_setopt($curl, CURLOPT_HTTPHEADER, $head);
        }
        $method = strtoupper($method);
        switch ($method) {
            case 'GET':
                break;
            case 'POST':
                curl_setopt($curl, CURLOPT_POST, true);
                curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
                break;
            case 'PUT':
                curl_setopt($curl, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
                break;
            case 'DELETE':
                curl_setopt($curl, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
        }
        if (!empty($cookie)) {
            curl_setopt($curl, CURLOPT_COOKIE, $cookie);
        }
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        // 超时是硬需求：php think run 单进程下调试本项目接口时，服务端会等自己响应，
        // 没有超时会把唯一的 worker 永久占住，整站无响应。
        // 25s 必须小于 PHP 默认的 max_execution_time=30，否则超时前先 fatal，前端拿不到干净提示
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($curl, CURLOPT_TIMEOUT, 25);
        $output = curl_exec($curl);
        return $output;
    }
}
