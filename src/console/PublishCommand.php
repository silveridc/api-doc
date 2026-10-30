<?php
declare(strict_types=1);

namespace zhaoyj\apidoc\console;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 将包内前端构建产物复制到项目 public/apidoc，供 Web 直接访问静态资源
 */
class PublishCommand extends Command
{
    protected function configure()
    {
        $this->setName('apidoc:publish')
            ->addOption('force', 'f', Option::VALUE_NONE, '覆盖已发布的资源')
            ->setDescription('发布 API 文档前端资源到 public/apidoc-static');
    }

    protected function execute(Input $input, Output $output)
    {
        $src = realpath(__DIR__ . '/../../frontend/dist');
        if (!$src || !is_file($src . '/index.html')) {
            $output->writeln('<error>包内未找到前端构建产物 frontend/dist/index.html</error>');
            return 1;
        }

        $dest = public_path('apidoc-static');
        if (is_file($dest . 'index.html') && !$input->getOption('force')) {
            $output->writeln('已存在 public/apidoc-static，跳过发布（覆盖请加 --force）');
            return 0;
        }

        $this->copyDir($src, $dest);
        $output->writeln('<info>API 文档前端资源已发布到 public/apidoc-static，访问地址：http://项目域名/apidoc</info>');
        return 0;
    }

    private function copyDir(string $src, string $dest): void
    {
        if (!is_dir($dest)) {
            mkdir($dest, 0755, true);
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($items as $item) {
            $target = $dest . DIRECTORY_SEPARATOR . $items->getSubPathName();
            if ($item->isDir()) {
                is_dir($target) || mkdir($target, 0755, true);
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }
}
