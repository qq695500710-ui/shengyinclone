<?php
/**
 * 阿里云 CosyVoice PHP 简易示例
 * 功能：克隆声音（create voice）与文本转语音（TTS）
 * 说明：
 *   - 为演示方便，所有配置写死在本文件顶部（不走环境变量）
 *   - 请确认下方的 API_KEY、AUDIO_URL、VOICE_ID 是否已按你自己的信息填写
 *   - 若接口路径有变动，请参考阿里云最新文档调整 ENROLL_URL / TTS_URL
 */

// 自动加载 Composer 依赖（workerman 等）
$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}
if (!file_exists($autoloadPath)) {
    fwrite(STDERR, "未找到 vendor/autoload.php，请先运行: php install.php\n");
}
// Workerman 事件循环适配（无扩展时使用 Select）
if (class_exists(\Workerman\Worker::class)) {
    \Workerman\Worker::$eventLoopClass = '\Workerman\Events\Select';
}

// ========== 固定配置（请根据你自己的实际情况修改） ==========
const API_KEY     = 'YOUR_API_KEY'; // 你的 DashScope 控制台 API Key
const TARGET_MODEL = 'cosyvoice-v3-plus';                   // 创建与合成时保持一致
const AUDIO_URL    = 'https://your-site.example.com/voice.m4a';    // 你的公网可访问音频，用于克隆
const VOICE_PREFIX = 'wodevoice';                                // 克隆声音前缀
const VOICE_ID     = 'cosyvoice-v3-plus-wodevoice-7e4f39c46a6d4d46ace9d820493d1e26';                                    // 已有 voice_id 可填这里，空则需要先调用 create

// 根据官方文档确认最终路径，若有更新请改这里
// 声音复刻 REST 接口（文档提供的地址）
const ENROLL_URL = 'https://dashscope.aliyuncs.com/api/v1/services/audio/tts/customization';
// 语音合成接口：如需改为新版 Sambert/CosyVoice TTS WebSocket 或 REST，请按官方文档更新此 URL
const TTS_URL    = 'https://dashscope.aliyuncs.com/api/v1/voices/tts';

// 开关：打印调试信息（建议排查 404/401/403 时先开着）
const DEBUG_HTTP = true;

// Workerman WebSocket 依赖说明（如需 tts-ws 命令）：
// composer require workerman/workerman

// ========== 公共 HTTP 请求函数 ==========
function http_post_json(string $url, array $payload, bool $returnBinary = false)
{
    $ch = curl_init($url);
    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . API_KEY,
    ];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($ch);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if (DEBUG_HTTP) {
        fwrite(STDERR, "== HTTP 调试 ==\n");
        fwrite(STDERR, "URL: {$url}\n");
        fwrite(STDERR, "Payload: " . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n");
        fwrite(STDERR, "HTTP Code: {$httpCode}\n");
        fwrite(STDERR, "Content-Type: {$contentType}\n");
        fwrite(STDERR, "Resp: " . (is_string($resp) ? $resp : '[binary]') . "\n");
        fwrite(STDERR, "==============\n");
    }
    curl_close($ch);

    if ($err) {
        throw new RuntimeException("cURL 错误: {$err}");
    }
    if ($httpCode >= 400) {
        throw new RuntimeException("HTTP {$httpCode} 响应: {$resp}");
    }

    if ($returnBinary) {
        return ['content_type' => $contentType, 'body' => $resp];
    }
    return json_decode($resp, true);
}

// ========== 创建克隆声音 ==========
function create_voice(string $audioUrl = AUDIO_URL, string $prefix = VOICE_PREFIX, string $model = TARGET_MODEL, array $languageHints = ['zh']): string
{
    // 按文档要求的嵌套结构
    $payload = [
        'model' => 'voice-enrollment',
        'input' => [
            'action'       => 'create_voice',
            'target_model' => $model,
            'prefix'       => $prefix,
            'url'          => $audioUrl,
            'language_hints' => $languageHints, // 可选，当前仅取第一个元素
        ],
    ];
    $data = http_post_json(ENROLL_URL, $payload, false);
    $voiceId = $data['voice_id'] ?? ($data['output']['voice_id'] ?? null);
    if ($voiceId) {
        echo "声音创建成功，voice_id: {$voiceId}\n";
        return $voiceId;
    }
    throw new RuntimeException('创建声音失败，响应: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
}

// 查询音色列表
function list_voices(string $prefix = null, int $pageIndex = 0, int $pageSize = 10): array
{
    $input = [
        'action'     => 'list_voice',
        'page_index' => $pageIndex,
        'page_size'  => $pageSize,
    ];
    if ($prefix !== null && $prefix !== '') {
        $input['prefix'] = $prefix;
    }
    $payload = [
        'model' => 'voice-enrollment',
        'input' => $input,
    ];
    return http_post_json(ENROLL_URL, $payload, false);
}

// 查询指定音色
function query_voice_api(string $voiceId): array
{
    $payload = [
        'model' => 'voice-enrollment',
        'input' => [
            'action'   => 'query_voice',
            'voice_id' => $voiceId,
        ],
    ];
    return http_post_json(ENROLL_URL, $payload, false);
}

// 更新音色
function update_voice_api(string $voiceId, string $audioUrl): array
{
    $payload = [
        'model' => 'voice-enrollment',
        'input' => [
            'action'   => 'update_voice',
            'voice_id' => $voiceId,
            'url'      => $audioUrl,
        ],
    ];
    return http_post_json(ENROLL_URL, $payload, false);
}

// 删除音色
function delete_voice_api(string $voiceId): array
{
    $payload = [
        'model' => 'voice-enrollment',
        'input' => [
            'action'   => 'delete_voice',
            'voice_id' => $voiceId,
        ],
    ];
    return http_post_json(ENROLL_URL, $payload, false);
}

// ========== 文本转语音（一次性合成） ==========
function synthesize_speech(
    string $text,
    string $voiceId,
    string $model = TARGET_MODEL,
    string $format = 'mp3',
    string $outputFile = 'output.mp3'
): void {
    $payload = [
        'model'  => $model,
        'voice'  => $voiceId,
        'text'   => $text,
        'format' => $format,
    ];
    $resp = http_post_json(TTS_URL, $payload, true);

    // 如果返回二进制音频，直接落盘
    if (isset($resp['body']) && $resp['body'] !== '') {
        file_put_contents($outputFile, $resp['body']);
        echo "合成完成，已保存到 {$outputFile}\n";
        return;
    }

    // 如果返回 JSON（可能含 base64 或下载地址），按需处理
    if (isset($resp['body'])) {
        $json = json_decode($resp['body'], true);
        echo "收到 JSON 响应，请按文档解析: " . json_encode($json, JSON_UNESCAPED_UNICODE) . "\n";
        return;
    }

    echo "未知响应，请检查接口或参数。\n";
}

// ========== WebSocket 方式合成（基于 Ratchet/Pawl） ==========
// 依赖：composer require ratchet/pawl
function synthesize_speech_ws(
    string $text,
    string $voiceId,
    string $model = TARGET_MODEL,
    string $format = 'mp3',
    int $sampleRate = 22050,
    string $outputFile = 'ws_output.mp3'
): void {
    if (!class_exists(\Ratchet\Client\Connector::class)) {
        throw new RuntimeException("未找到 ratchet/pawl 依赖，请执行：composer require ratchet/pawl");
    }

    $taskId = bin2hex(random_bytes(16));
    $wsUrl = 'wss://dashscope.aliyuncs.com/api-ws/v1/inference';

    // 清空输出文件
    file_put_contents($outputFile, '');

    $runTask = [
        "header" => [
            "action" => "run-task",
            "task_id" => $taskId,
            "streaming" => "duplex"
        ],
        "payload" => [
            "task_group" => "audio",
            "task" => "tts",
            "function" => "SpeechSynthesizer",
            "model" => $model,
            "parameters" => [
                "text_type" => "PlainText",
                "voice" => $voiceId,
                "format" => $format,
                "sample_rate" => $sampleRate,
                "volume" => 50,
                "rate" => 1,
                "pitch" => 1,
                "enable_ssml" => false
            ],
            "input" => (object)[]
        ]
    ];

    $continueTask = [
        "header" => [
            "action" => "continue-task",
            "task_id" => $taskId,
            "streaming" => "duplex"
        ],
        "payload" => [
            "input" => [
                "text" => $text
            ]
        ]
    ];

    $finishTask = [
        "header" => [
            "action" => "finish-task",
            "task_id" => $taskId,
            "streaming" => "duplex"
        ],
        "payload" => [
            "input" => (object)[]
        ]
    ];

    $loop = \React\EventLoop\Loop::get();
    $connector = new \Ratchet\Client\Connector($loop);
    $headers = [
        'Authorization' => 'bearer ' . API_KEY,
        'X-DashScope-DataInspection' => 'enable'
    ];

    $connector($wsUrl, [], $headers)->then(
        function (\Ratchet\Client\WebSocket $conn) use ($runTask, $continueTask, $finishTask, $outputFile, $loop) {
            echo "WebSocket 已连接，发送 run-task...\n";
            $conn->send(json_encode($runTask, JSON_UNESCAPED_UNICODE));

            $conn->on('message', function($msg) use ($conn, $continueTask, $finishTask, $outputFile, $loop) {
                if ($msg instanceof \Ratchet\RFC6455\Messaging\MessageInterface) {
                    if ($msg->isBinary()) {
                        file_put_contents($outputFile, $msg->getPayload(), FILE_APPEND);
                        return;
                    }
                    $data = json_decode($msg, true);
                } else {
                    $data = json_decode((string)$msg, true);
                }

                if (!$data) {
                    echo "收到非预期消息：$msg\n";
                    return;
                }
                $event = $data['header']['event'] ?? null;
                if ($event === 'task-started') {
                    echo "任务开始，发送文本...\n";
                    $conn->send(json_encode($continueTask, JSON_UNESCAPED_UNICODE));
                    $conn->send(json_encode($finishTask, JSON_UNESCAPED_UNICODE));
                } elseif ($event === 'taYOUR_API_KEY') {
                    echo "任务完成，音频已写入 {$outputFile}\n";
                    $conn->close();
                    $loop->stop();
                } elseif ($event === 'task-failed') {
                    $code = $data['header']['error_code'] ?? '';
                    $msgText = $data['header']['error_message'] ?? '';
                    echo "任务失败：{$code} {$msgText}\n";
                    $conn->close();
                    $loop->stop();
                }
            });

            $conn->on('close', function($code = null, $reason = null) use ($loop) {
                echo "连接关闭\n";
                $loop->stop();
            });
        },
        function($e) use ($loop) {
            echo "无法连接：{$e->getMessage()}\n";
            $loop->stop();
        }
    );

    $loop->run();
}

// ========== CLI 入口 ==========
// 用法：
//   php kelong.php create        # 创建声音，返回 voice_id
//   php kelong.php tts "内容"    # 用 VOICE_ID 合成（需先填写 VOICE_ID 或先 create）
//   php kelong.php tts "内容" your_voice_id mp3 out.mp3
//   php kelong.php tts-ws "内容" [voice_id] [output_file]
//   php kelong.php list [prefix] [page_index] [page_size]
//   php kelong.php query voice_id
//   php kelong.php update voice_id new_audio_url
//   php kelong.php delete voice_id

$argv = $_SERVER['argv'];
$cmd = $argv[1] ?? '';

try {
    if ($cmd === 'create') {
        create_voice();
        exit(0);
    } elseif ($cmd === 'tts') {
        $text   = $argv[2] ?? '你好，这是 PHP 调用 CosyVoice 的示例。';
        $voice  = $argv[3] ?? (VOICE_ID ?: '');
        $format = $argv[4] ?? 'mp3';
        $file   = $argv[5] ?? 'output.mp3';
        if (!$voice) {
            throw new InvalidArgumentException('请先填写 VOICE_ID（或在参数中提供 voice_id）');
        }
        synthesize_speech($text, $voice, TARGET_MODEL, $format, $file);
        exit(0);
    } elseif ($cmd === 'tts-ws') {
        $text   = $argv[2] ?? '你好，这是 WebSocket 合成示例。';
        $voice  = $argv[3] ?? (VOICE_ID ?: '');
        $file   = $argv[4] ?? 'ws_output.mp3';
        if (!$voice) {
            throw new InvalidArgumentException('请先填写 VOICE_ID（或在参数中提供 voice_id）');
        }
        synthesize_speech_ws($text, $voice, TARGET_MODEL, 'mp3', 22050, $file);
        exit(0);
    } elseif ($cmd === 'list') {
        $prefix = $argv[2] ?? null;
        $pageIndex = isset($argv[3]) ? (int)$argv[3] : 0;
        $pageSize  = isset($argv[4]) ? (int)$argv[4] : 10;
        $res = list_voices($prefix, $pageIndex, $pageSize);
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        exit(0);
    } elseif ($cmd === 'query') {
        $voice = $argv[2] ?? '';
        if (!$voice) {
            throw new InvalidArgumentException('请提供 voice_id');
        }
        $res = query_voice_api($voice);
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        exit(0);
    } elseif ($cmd === 'update') {
        $voice = $argv[2] ?? '';
        $url   = $argv[3] ?? '';
        if (!$voice || !$url) {
            throw new InvalidArgumentException('用法: php kelong.php update voice_id new_audio_url');
        }
        $res = update_voice_api($voice, $url);
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        exit(0);
    } elseif ($cmd === 'delete') {
        $voice = $argv[2] ?? '';
        if (!$voice) {
            throw new InvalidArgumentException('请提供 voice_id');
        }
        $res = delete_voice_api($voice);
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        exit(0);
    } else {
        echo "用法:\n";
        echo "  php kelong.php create               # 创建克隆声音，返回 voice_id\n";
        echo "  php kelong.php tts \"文本\" [voice_id] [format] [output_file]\n";
        echo "  php kelong.php tts-ws \"文本\" [voice_id] [output_file]  # WebSocket 合成\n";
        echo "  php kelong.php list [prefix] [page_index] [page_size]   # 分页列出音色\n";
        echo "  php kelong.php query voice_id                            # 查询音色详情\n";
        echo "  php kelong.php update voice_id new_audio_url             # 更新音色音频\n";
        echo "  php kelong.php delete voice_id                           # 删除音色\n";
        echo "示例:\n";
        echo "  php kelong.php create\n";
        echo "  php kelong.php tts \"你好\" your_voice_id mp3 demo.mp3\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id ws_demo.mp3\n";
        echo "  php kelong.php list wodevoice 0 10\n";
        echo "  php kelong.php query cosyvoice-v3-plus-xxx\n";
        echo "  php kelong.php update cosyvoice-v3-plus-xxx https://your-new-url\n";
        echo "  php kelong.php delete cosyvoice-v3-plus-xxx\n";
        exit(0);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "错误: " . $e->getMessage() . "\n");
    exit(1);
}



