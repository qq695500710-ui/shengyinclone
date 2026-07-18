<?php
/**
 * install.php
 * 自动检测并安装 kelong.php 所需的 Composer 依赖，并写入安装锁。
 *
 * 使用：
 *   php install.php
 *
 * 逻辑：
 * 1) 检查 composer 是否可用；
 * 2) 若 vendor/autoload.php 不存在则执行 composer install（若 composer.json 已包含依赖）；
 *    若仍无依赖，则执行 composer require ratchet/pawl；
 * 3) 成功后写入 install.lock；
 * 4) 已安装则直接提示并退出。
 */

$baseDir = __DIR__;
$autoload = $baseDir . '/vendor/autoload.php';
$lockFile = $baseDir . '/install.lock';

function runCmd(string $cmd): bool {
    echo "执行: {$cmd}\n";
    passthru($cmd, $code);
    return $code === 0;
}

// 已有锁且 autoload 存在，直接退出
if (file_exists($lockFile) && file_exists($autoload)) {
    echo "依赖已安装，无需重复安装。\n";
    exit(0);
}

// 检查 composer
$composerOk = false;
foreach (['composer', '/usr/local/bin/composer', '/usr/bin/composer'] as $bin) {
    $where = trim(shell_exec("which {$bin}") ?? '');
    if ($where !== '') {
        $composerOk = true;
        $composerBin = $bin;
        break;
    }
}
if (!$composerOk) {
    fwrite(STDERR, "未找到 composer，请先安装 composer 再运行。\n");
    exit(1);
}
// 如果 which 没找到但命令在 PATH 中，直接用 composer
$composerBin = $composerBin ?? 'composer';

// 优先尝试 composer install（若 composer.json 已存在依赖）
if (!file_exists($autoload)) {
    if (file_exists($baseDir . '/composer.json')) {
        runCmd("cd {$baseDir} && {$composerBin} install -q");
    }
}

// 若仍缺少 autoload，再显式拉取必需依赖
if (!file_exists($autoload)) {
    $ok = runCmd("cd {$baseDir} && {$composerBin} require -q ratchet/pawl");
    if (!$ok || !file_exists($autoload)) {
        fwrite(STDERR, "依赖安装失败，请检查网络/仓库或手动执行 composer require ratchet/pawl\n");
        exit(1);
    }
}

// 写入安装锁
file_put_contents($lockFile, date('c') . " installed\n");
echo "依赖安装完成，生成 {$lockFile}\n";
exit(0);

