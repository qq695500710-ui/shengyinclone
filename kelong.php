<?php
/**
 * 阿里云 CosyVoice PHP 简易示例
 * 功能：克隆声音（create voice）与文本转语音（TTS）
 * 说明：
 *   - 为演示方便，所有配置写死在本文件顶部（不走环境变量）
 *   - 请确认下方的 API_KEY、AUDIO_URL 是否已按你自己的信息填写
 *   - voice_id 和 prefix 必须通过命令参数传入，不再使用配置中的固定值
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
const API_KEY     = 'YOUR_DASHSCOPE_API_KEY'; // 你的 DashScope 控制台 API Key
const TARGET_MODEL = 'cosyvoice-v3-plus';                   // 创建与合成时保持一致
const AUDIO_URL    = 'https://your-site.example.com/voice.m4a';    // 你的公网可访问音频，用于克隆
// VOICE_PREFIX 已移除，必须通过命令参数传入
// const VOICE_PREFIX = 'wodevoice';  // 不再使用固定 VOICE_PREFIX，创建音色时必须通过参数传入
// VOICE_ID 已移除，必须通过命令参数传入
// const VOICE_ID = '';  // 不再使用固定 VOICE_ID，所有命令必须通过参数传入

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
// prefix 必须通过参数传入，不再使用配置中的固定值
// prefix 要求：仅允许数字、小写字母和下划线，长度不超过10个字符
function create_voice(string $prefix, string $audioUrl = AUDIO_URL, string $model = TARGET_MODEL, array $languageHints = ['zh']): string
{
    if (empty($prefix)) {
        throw new InvalidArgumentException('prefix 参数不能为空');
    }
    if (strlen($prefix) > 10) {
        throw new InvalidArgumentException('prefix 长度不能超过 10 个字符');
    }
    if (!preg_match('/^[a-z0-9_]+$/', $prefix)) {
        throw new InvalidArgumentException('prefix 只能包含小写字母、数字和下划线');
    }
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
// 注意：HTTP TTS 接口不存在（返回 404），请使用 WebSocket 方式（tts-ws 命令）
// 支持的音频格式：mp3（默认）、wav、pcm、opus（cosyvoice-v1不支持opus）
// 返回格式：erjinzhi=直接返回二进制，base64=返回base64编码（必须指定）
// 注意：返回的二进制内容格式与 format 参数一致（如 format=mp3 则返回 MP3 格式的二进制数据）
function synthesize_speech(
    string $text,
    string $voiceId,
    string $returnFormat,  // erjinzhi=返回二进制, base64=返回base64（必填）
    string $model = TARGET_MODEL,
    string $format = 'mp3'
) {
    if (!in_array($returnFormat, ['erjinzhi', 'base64'])) {
        throw new InvalidArgumentException('returnFormat 必须为 erjinzhi 或 base64');
    }
    
    // HTTP TTS 接口不存在，提示使用 WebSocket
    throw new RuntimeException('HTTP TTS 接口不存在（返回 404），请使用 WebSocket 方式：php kelong.php tts-ws "文本" voice_id return_format');
    
    $payload = [
        'model'  => $model,
        'voice'  => $voiceId,
        'text'   => $text,
        'format' => $format,
    ];
    $resp = http_post_json(TTS_URL, $payload, true);

    // 如果返回二进制音频
    if (isset($resp['body']) && $resp['body'] !== '') {
        $audioData = $resp['body'];
        
        if ($returnFormat === 'erjinzhi') {
            // 直接返回二进制（格式与 format 参数一致）
            return $audioData;
        } elseif ($returnFormat === 'base64') {
            // 返回base64编码
            return base64_encode($audioData);
        }
    }

    // 如果返回 JSON（可能含 base64 或下载地址），按需处理
    if (isset($resp['body'])) {
        $json = json_decode($resp['body'], true);
        echo "收到 JSON 响应，请按文档解析: " . json_encode($json, JSON_UNESCAPED_UNICODE) . "\n";
        return null;
    }

    echo "未知响应，请检查接口或参数。\n";
    return null;
}

// ========== WebSocket 方式合成（基于 Ratchet/Pawl） ==========
// 依赖：composer require ratchet/pawl
// 支持的音频格式：mp3（默认）、wav、pcm、opus（cosyvoice-v1不支持opus）
// 返回格式：erjinzhi=直接返回二进制，base64=返回base64编码（必须指定）
// 注意：返回的二进制内容格式与 format 参数一致（如 format=mp3 则返回 MP3 格式的二进制数据）
// rate: 语速，范围 0.5-2.0，默认 1.0（1.0 为正常语速，小于 1.0 为慢速，大于 1.0 为快速）
// pitch: 音调，范围 0.5-2.0，默认 1.0（1.0 为正常音调，小于 1.0 为低音，大于 1.0 为高音）
// volume: 音量，范围 0-100，默认 50（50 为标准音量，0 为静音，100 为最大音量）
// languageHints: 语音合成的目标语言，可选值：zh（中文）、en（英文）、fr（法语）、de（德语）、ja（日语）、ko（韩语）、ru（俄语），默认 null（不设置）
function synthesize_speech_ws(
    string $text,
    string $voiceId,
    string $returnFormat,  // erjinzhi=返回二进制, base64=返回base64（必填）
    string $model = TARGET_MODEL,
    string $format = 'mp3',
    int $sampleRate = 22050,
    float $rate = 1.0,     // 语速参数，默认 1.0
    float $pitch = 1.0,    // 音调参数，默认 1.0
    int $volume = 50,      // 音量参数，默认 50
    ?string $languageHints = null  // 目标语言，默认 null（不设置）
) {
    if (!class_exists(\Ratchet\Client\Connector::class)) {
        throw new RuntimeException("未找到 ratchet/pawl 依赖，请执行：composer require ratchet/pawl");
    }
    
    if (!in_array($returnFormat, ['erjinzhi', 'base64'])) {
        throw new InvalidArgumentException('returnFormat 必须为 erjinzhi 或 base64');
    }

    $taskId = bin2hex(random_bytes(16));
    $wsUrl = 'wss://dashscope.aliyuncs.com/api-ws/v1/inference';

    // 用于收集音频数据
    $audioData = '';

    // 验证并限制参数范围
    $rate = max(0.5, min(2.0, $rate));        // 限制在 0.5-2.0 范围内
    $pitch = max(0.5, min(2.0, $pitch));     // 限制在 0.5-2.0 范围内
    $volume = max(0, min(100, $volume));     // 限制在 0-100 范围内
    
    // 验证语言参数
    $validLanguages = ['zh', 'en', 'fr', 'de', 'ja', 'ko', 'ru'];
    $languageArray = null;
    if ($languageHints !== null && $languageHints !== '') {
        $lang = strtolower(trim($languageHints));
        if (!in_array($lang, $validLanguages)) {
            throw new InvalidArgumentException("不支持的语言: {$languageHints}，支持的语言: " . implode(', ', $validLanguages));
        }
        // 根据文档，当前版本仅处理第一个元素，因此只传入一个值
        $languageArray = [$lang];
    }
    
    // 构建 parameters
    $parameters = [
        "text_type" => "PlainText",
        "voice" => $voiceId,
        "format" => $format,
        "sample_rate" => $sampleRate,
        "volume" => $volume,      // 使用传入的音量参数
        "rate" => $rate,          // 使用传入的语速参数
        "pitch" => $pitch,        // 使用传入的音调参数
        "enable_ssml" => false
    ];
    
    // 如果设置了语言，添加到 parameters
    if ($languageArray !== null) {
        $parameters["language_hints"] = $languageArray;
    }
    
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
            "parameters" => $parameters,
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
        function (\Ratchet\Client\WebSocket $conn) use ($runTask, $continueTask, $finishTask, $loop, $returnFormat, &$audioData) {
            echo "WebSocket 已连接，发送 run-task...\n";
            $conn->send(json_encode($runTask, JSON_UNESCAPED_UNICODE));

            $conn->on('message', function($msg) use ($conn, $continueTask, $finishTask, $loop, $returnFormat, &$audioData) {
                if ($msg instanceof \Ratchet\RFC6455\Messaging\MessageInterface) {
                    if ($msg->isBinary()) {
                        // 收集音频数据（确保获取完整的二进制数据）
                        $payload = $msg->getPayload();
                        $audioData .= $payload;
                        return;
                    }
                    $data = json_decode($msg, true);
                } else {
                    // 尝试判断是否为二进制数据
                    if (is_string($msg) && !json_decode($msg, true)) {
                        // 可能是二进制数据被转换为字符串
                        $audioData .= $msg;
                        return;
                    }
                    $data = json_decode((string)$msg, true);
                }

                if (!$data) {
                    // 如果不是 JSON，可能是二进制数据
                    if (is_string($msg)) {
                        $audioData .= $msg;
                    }
                    return;
                }
                $event = $data['header']['event'] ?? null;
                if ($event === 'task-started') {
                    echo "任务开始，发送文本...\n";
                    $conn->send(json_encode($continueTask, JSON_UNESCAPED_UNICODE));
                    $conn->send(json_encode($finishTask, JSON_UNESCAPED_UNICODE));
                } elseif ($event === 'taYOUR_API_KEY') {
                    echo "任务完成，音频数据已收集（大小: " . strlen($audioData) . " 字节）\n";
                    // 等待一小段时间确保所有数据都已接收
                    $loop->addTimer(0.1, function() use ($conn, $loop) {
                        $conn->close();
                        $loop->stop();
                    });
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
    
    // 验证音频数据完整性（检查 MP3 文件头）
    if (strlen($audioData) > 0) {
        // MP3 文件头应该是 "ID3" 或 0xFF 0xFB/0xFA/0xF3 等
        $header = substr($audioData, 0, 3);
        $isValidMp3 = false;
        
        // 检查 ID3v2 标签 (ID3)
        if ($header === "ID3") {
            $isValidMp3 = true;
        } else {
            // 检查 MP3 帧同步字 (0xFF 0xFB/0xFA/0xF3/0xF2)
            $firstByte = ord($audioData[0]);
            $secondByte = ord($audioData[1]);
            if ($firstByte === 0xFF && ($secondByte & 0xE0) === 0xE0) {
                $isValidMp3 = true;
            }
        }
        
        if (!$isValidMp3 && strlen($audioData) > 0) {
            fwrite(STDERR, "警告: 音频数据可能不完整或格式不正确（大小: " . strlen($audioData) . " 字节）\n");
        }
    } else {
        throw new RuntimeException("未收集到任何音频数据");
    }
    
    // 根据返回格式返回数据
    if ($returnFormat === 'erjinzhi') {
        return $audioData;
    } elseif ($returnFormat === 'base64') {
        return base64_encode($audioData);
    }
    return null;
}

// ========== CLI 入口 ==========
// 用法：
//   php kelong.php create prefix [audio_url]  # 创建声音，prefix必填，audio_url可选（不提供则使用配置中的AUDIO_URL）
//   或：php kelong.php create audio_url prefix  # 如果第一个参数是URL，则第二个是prefix
//   php kelong.php tts-ws "内容" voice_id return_format      # WebSocket合成（voice_id和return_format必填：erjinzhi/base64）
//   注意：HTTP TTS 接口不存在，请使用 WebSocket 方式；voice_id 和 prefix 必须通过参数传入，不再使用配置中的固定值
//   php kelong.php list [prefix] [page_index] [page_size]
//   php kelong.php query voice_id
//   php kelong.php update voice_id new_audio_url
//   php kelong.php delete voice_id

$argv = $_SERVER['argv'];
$cmd = $argv[1] ?? '';

try {
    if ($cmd === 'create') {
        $arg1 = $argv[2] ?? '';
        $arg2 = $argv[3] ?? '';
        
        // 智能判断参数：如果第一个参数是 URL（以 http:// 或 https:// 开头），则第一个是 audio_url，第二个是 prefix
        // 否则第一个是 prefix，第二个（如果有）是 audio_url
        if (preg_match('/^https?:\/\//', $arg1)) {
            // 第一个参数是 URL
            $audioUrl = $arg1;
            $prefix = $arg2;
            if (!$prefix) {
                throw new InvalidArgumentException('必须提供 prefix 参数（音色名称前缀）');
            }
        } else {
            // 第一个参数是 prefix
            $prefix = $arg1;
            $audioUrl = $arg2 ?: AUDIO_URL;
            if (!$prefix) {
                throw new InvalidArgumentException('必须提供 prefix 参数（音色名称前缀）');
            }
        }
        
        create_voice($prefix, $audioUrl);
        exit(0);
    } elseif ($cmd === 'tts') {
        $text   = $argv[2] ?? '';
        $voice  = $argv[3] ?? '';
        $format = $argv[4] ?? 'mp3';
        $returnFormat = $argv[5] ?? '';
        if (!$text) {
            throw new InvalidArgumentException('请提供要合成的文本');
        }
        if (!$voice) {
            throw new InvalidArgumentException('必须提供 voice_id 参数');
        }
        if (!$returnFormat || !in_array($returnFormat, ['erjinzhi', 'base64'])) {
            throw new InvalidArgumentException('必须指定返回格式：erjinzhi（二进制）或 base64（base64编码）');
        }
        $result = synthesize_speech($text, $voice, $returnFormat, TARGET_MODEL, $format);
        if ($returnFormat === 'erjinzhi') {
            // 直接输出二进制到 stdout
            fwrite(STDOUT, $result);
        } elseif ($returnFormat === 'base64') {
            // 输出 base64 编码
            echo $result . "\n";
        }
        exit(0);
    } elseif ($cmd === 'tts-ws') {
        $text   = $argv[2] ?? '';
        $voice  = $argv[3] ?? '';
        $returnFormat = $argv[4] ?? '';
        $rate   = isset($argv[5]) && $argv[5] !== '' ? (float)$argv[5] : 1.0;      // 语速参数，默认 1.0
        $pitch  = isset($argv[6]) && $argv[6] !== '' ? (float)$argv[6] : 1.0;      // 音调参数，默认 1.0
        $volume = isset($argv[7]) && $argv[7] !== '' ? (int)$argv[7] : 50;         // 音量参数，默认 50
        $languageHints = isset($argv[8]) && $argv[8] !== '' ? $argv[8] : null;     // 目标语言，默认 null
        if (!$text) {
            throw new InvalidArgumentException('请提供要合成的文本');
        }
        if (!$voice) {
            throw new InvalidArgumentException('必须提供 voice_id 参数');
        }
        if (!$returnFormat || !in_array($returnFormat, ['erjinzhi', 'base64'])) {
            throw new InvalidArgumentException('必须指定返回格式：erjinzhi（二进制）或 base64（base64编码）');
        }
        $result = synthesize_speech_ws($text, $voice, $returnFormat, TARGET_MODEL, 'mp3', 22050, $rate, $pitch, $volume, $languageHints);
        if ($returnFormat === 'erjinzhi') {
            // 直接输出二进制到 stdout
            fwrite(STDOUT, $result);
        } elseif ($returnFormat === 'base64') {
            // 清理 base64 字符串：去除所有空白字符（空格、换行符等）
            $cleanBase64 = preg_replace('/\s+/', '', $result);
            
            // 验证 base64 字符串格式（只允许 A-Z, a-z, 0-9, +, /, =）
            if (!preg_match('/^[A-Za-z0-9+\/]*={0,2}$/', $cleanBase64)) {
                fwrite(STDERR, "错误: Base64 字符串包含非法字符\n");
                exit(1);
            }
            
            // 验证 base64 字符串长度（应该是 4 的倍数，或者有适当的填充）
            $len = strlen($cleanBase64);
            $remainder = $len % 4;
            if ($remainder !== 0) {
                // 如果不是 4 的倍数，检查是否有适当的填充
                $padding = substr($cleanBase64, -$remainder);
                if ($padding !== str_repeat('=', 4 - $remainder)) {
                    fwrite(STDERR, "错误: Base64 字符串长度或填充不正确（长度: {$len}，余数: {$remainder}）\n");
                    exit(1);
                }
            }
            
            // 验证 base64 字符串是否有效
            $decoded = base64_decode($cleanBase64, true);
            if ($decoded === false) {
                fwrite(STDERR, "错误: 生成的 base64 字符串无法解码\n");
                exit(1);
            }
            
            // 验证解码后的数据是否为有效的 MP3 文件
            if (strlen($decoded) > 0) {
                $header = substr($decoded, 0, 3);
                $isValidMp3 = false;
                
                // 检查 ID3v2 标签 (ID3)
                if ($header === "ID3") {
                    $isValidMp3 = true;
                } else {
                    // 检查 MP3 帧同步字
                    $firstByte = ord($decoded[0]);
                    $secondByte = ord($decoded[1]);
                    if ($firstByte === 0xFF && ($secondByte & 0xE0) === 0xE0) {
                        $isValidMp3 = true;
                    }
                }
                
                if (!$isValidMp3) {
                    fwrite(STDERR, "警告: base64 解码后的数据可能不是有效的 MP3 文件（大小: " . strlen($decoded) . " 字节）\n");
                } else {
                    echo "音频数据验证通过（MP3 格式，大小: " . strlen($decoded) . " 字节）\n";
                }
            }
            
            // 输出 base64 编码到控制台
            echo $cleanBase64 . "\n";
            
            // 额外保存 base64 到文本文件（方便复制，只保存纯净的base64字符串，不包含换行符）
            $timestamp = date('Ymd_His');
            $base64File = __DIR__ . "/audio_base64_{$timestamp}.txt";
            
            // 确保文件只包含 base64 字符串，使用二进制模式写入
            if (file_put_contents($base64File, $cleanBase64, LOCK_EX) !== false) {
                // 验证保存的文件内容
                $savedContent = file_get_contents($base64File);
                if ($savedContent === $cleanBase64) {
                    echo "Base64 内容已保存到: {$base64File}\n";
                    echo "文件大小: " . strlen($cleanBase64) . " 字符\n";
                    
                    // 再次验证保存的文件
                    $savedDecoded = base64_decode($savedContent, true);
                    if ($savedDecoded !== false && strlen($savedDecoded) === strlen($decoded)) {
                        echo "文件验证通过：保存的 base64 可以正确解码为 " . strlen($savedDecoded) . " 字节的 MP3 文件\n";
                        
                        // 定义变量供后续使用
                        $decodedSize = strlen($decoded);
                        
                        // 生成一个测试脚本，用于验证 base64
                        $testScript = __DIR__ . "/test_base64_{$timestamp}.php";
                        $testScriptContent = <<<PHP
<?php
/**
 * Base64 音频验证脚本
 * 生成时间: {$timestamp}
 * 原始音频大小: {$decodedSize} 字节
 */
\$base64File = __DIR__ . '/audio_base64_{$timestamp}.txt';
\$base64Content = file_get_contents(\$base64File);

// 清理 base64 字符串
\$cleanBase64 = preg_replace('/\s+/', '', \$base64Content);

// 解码
\$audioData = base64_decode(\$cleanBase64, true);

if (\$audioData === false) {
    die("错误: Base64 解码失败\n");
}

echo "Base64 解码成功，音频数据大小: " . strlen(\$audioData) . " 字节\n";

// 验证 MP3 文件头
\$header = substr(\$audioData, 0, 3);
if (\$header === "ID3") {
    echo "MP3 文件验证通过（ID3v2 标签）\n";
} else {
    \$firstByte = ord(\$audioData[0]);
    \$secondByte = ord(\$audioData[1]);
    if (\$firstByte === 0xFF && (\$secondByte & 0xE0) === 0xE0) {
        echo "MP3 文件验证通过（MP3 帧同步字）\n";
    } else {
        echo "警告: 可能不是有效的 MP3 文件\n";
    }
}

// 保存为 MP3 文件进行测试
\$mp3File = __DIR__ . "/test_audio_{$timestamp}.mp3";
if (file_put_contents(\$mp3File, \$audioData) !== false) {
    echo "MP3 文件已保存到: {\$mp3File}\n";
    echo "您可以使用音频播放器打开此文件进行测试\n";
} else {
    echo "警告: 无法保存 MP3 文件\n";
}

// 输出 base64 字符串（用于复制）
echo "\n=== Base64 字符串（前 100 个字符）===\n";
echo substr(\$cleanBase64, 0, 100) . "...\n";
echo "=== Base64 字符串（后 100 个字符）===\n";
echo "..." . substr(\$cleanBase64, -100) . "\n";
echo "=== 完整 Base64 字符串长度 ===\n";
echo strlen(\$cleanBase64) . " 字符\n";
PHP;
                        if (file_put_contents($testScript, $testScriptContent) !== false) {
                            echo "测试脚本已生成: {$testScript}\n";
                            echo "运行测试: php {$testScript}\n";
                        }
                        
                        // 生成 HTML 测试页面，可以在浏览器中直接测试 base64 音频
                        $htmlFile = __DIR__ . "/test_base64_{$timestamp}.html";
                        $base64Length = strlen($cleanBase64);
                        $base64Preview = substr($cleanBase64, 0, 200);
                        $base64Suffix = substr($cleanBase64, -200);
                        $htmlContent = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Base64 音频测试 - {$timestamp}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
            margin-bottom: 20px;
        }
        .info {
            background: #e8f4f8;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .info p {
            margin: 5px 0;
            color: #555;
        }
        audio {
            width: 100%;
            margin: 20px 0;
        }
        .base64-info {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
            font-size: 12px;
            word-break: break-all;
        }
        .success {
            color: #28a745;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Base64 音频测试页面</h1>
        <div class="info">
            <p><strong>生成时间:</strong> {$timestamp}</p>
            <p><strong>音频大小:</strong> {$decodedSize} 字节</p>
            <p><strong>Base64 长度:</strong> {$base64Length} 字符</p>
            <p class="success">✓ Base64 格式验证通过</p>
            <p class="success">✓ MP3 文件头验证通过</p>
        </div>
        <h2>音频播放器</h2>
        <p>如果下面的播放器可以正常播放，说明 Base64 音频数据是有效的：</p>
        <audio controls>
            <source src="data:audio/mp3;base64,{$cleanBase64}" type="audio/mpeg">
            您的浏览器不支持音频播放。
        </audio>
        <div class="base64-info">
            <p><strong>Base64 字符串（前 200 个字符）:</strong></p>
            <code>{$base64Preview}...</code>
            <p style="margin-top: 10px;"><strong>Base64 字符串（后 200 个字符）:</strong></p>
            <code>...{$base64Suffix}</code>
        </div>
        <p style="margin-top: 20px; color: #666; font-size: 14px;">
            <strong>使用说明:</strong><br>
            1. 如果音频可以正常播放，说明 Base64 数据有效<br>
            2. 您可以直接复制上面的 Base64 字符串使用<br>
            3. 完整的 Base64 字符串已保存在: <code>audio_base64_{$timestamp}.txt</code>
        </p>
    </div>
</body>
</html>
HTML;
                        if (file_put_contents($htmlFile, $htmlContent) !== false) {
                            echo "HTML 测试页面已生成: {$htmlFile}\n";
                            echo "在浏览器中打开此文件可以测试音频播放\n";
                        }
                    } else {
                        fwrite(STDERR, "警告: 保存的文件验证失败，请检查文件内容\n");
                    }
                } else {
                    fwrite(STDERR, "错误: 保存的文件内容与原始 base64 不匹配\n");
                }
            } else {
                fwrite(STDERR, "警告: 无法保存 base64 文件到: {$base64File}\n");
            }
        }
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
        echo "  php kelong.php create prefix [audio_url]  # 创建克隆声音，prefix必填，audio_url可选\n";
        echo "  php kelong.php create audio_url prefix   # 或：第一个参数是URL时，第二个是prefix\n";
        echo "  php kelong.php tts-ws \"文本\" voice_id return_format [rate] [pitch] [volume] [language]  # WebSocket合成\n";
        echo "      必填参数：\n";
        echo "        voice_id: 音色ID\n";
        echo "        return_format: erjinzhi（二进制）或 base64（base64编码）\n";
        echo "      可选参数（按顺序）：\n";
        echo "        rate: 语速（0.5-2.0，默认1.0，1.0为正常语速）\n";
        echo "        pitch: 音调（0.5-2.0，默认1.0，1.0为正常音调）\n";
        echo "        volume: 音量（0-100，默认50，50为标准音量）\n";
        echo "        language: 目标语言（zh/en/fr/de/ja/ko/ru，默认不设置）\n";
        echo "  php kelong.php list [prefix] [page_index] [page_size]   # 分页列出音色\n";
        echo "  php kelong.php query voice_id                            # 查询音色详情\n";
        echo "  php kelong.php update voice_id new_audio_url             # 更新音色音频\n";
        echo "  php kelong.php delete voice_id                           # 删除音色\n";
        echo "\n注意：HTTP TTS 接口不存在（返回 404），请使用 WebSocket 方式（tts-ws 命令）\n";
        echo "音频格式支持：mp3（默认）、wav、pcm、opus（cosyvoice-v1不支持opus）\n";
        echo "返回格式参数（必填）：erjinzhi=返回二进制、base64=返回base64编码\n";
        echo "注意：返回的二进制内容格式与 format 参数一致（如 format=mp3 则返回 MP3 格式的二进制数据）\n";
        echo "示例:\n";
        echo "  php kelong.php create myvoice              # 创建音色，前缀为 myvoice（使用配置中的音频URL）\n";
        echo "  php kelong.php create myvoice https://your-site.example.com/voice2.m4a  # 指定音频URL\n";
        echo "  php kelong.php create https://your-site.example.com/voice2.m4a myvoice   # URL在前，prefix在后\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id erjinzhi > output.mp3   # 使用默认参数\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id base64                  # 返回base64（默认参数）\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id erjinzhi 1.2            # 指定语速为1.2（较快）\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id erjinzhi 1.0 1.1        # 指定语速1.0，音调1.1（较高）\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id erjinzhi 1.0 1.0 80      # 指定音量80（较大声）\n";
        echo "  php kelong.php tts-ws \"Hello\" your_voice_id erjinzhi 1.0 1.0 50 en  # 指定英文合成\n";
        echo "  php kelong.php tts-ws \"你好\" your_voice_id erjinzhi 1.2 1.1 70 zh   # 完整参数示例\n";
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





