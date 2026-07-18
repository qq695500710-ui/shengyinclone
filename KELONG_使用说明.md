# kelong.php 详细使用文档

## 项目简介

`kelong.php` 是阿里云 CosyVoice 声音克隆与语音合成的 PHP 实现工具，支持通过命令行或代码调用方式完成声音复刻、语音合成等操作。

**核心功能：**
- ✅ 声音复刻（创建自定义音色）
- ✅ 语音合成（文本转语音，支持 WebSocket）
- ✅ 音色管理（查询、更新、删除）
- ✅ 支持多种音频格式（mp3、wav、pcm、opus）
- ✅ 支持二进制和 base64 两种返回格式

---

## 一、环境准备

### 1.1 系统要求

- PHP 7.4 或更高版本
- 已安装 Composer
- 已安装 cURL 扩展
- 网络可访问阿里云 DashScope 服务

### 1.2 安装依赖

首次使用前，需要安装必要的依赖：

```bash
cd /www/wwwroot/www.your-site.example.com
php install.php
```

或者手动安装：

```bash
composer require ratchet/pawl
```

### 1.3 配置 API Key

编辑 `kelong.php` 文件，修改顶部配置：

```php
const API_KEY = 'sk-你的API密钥';  // 从阿里云 DashScope 控制台获取
```

**获取 API Key 步骤：**
1. 登录 [阿里云控制台](https://www.aliyun.com/)
2. 进入「百炼/DashScope」控制台
3. 在「API Key 管理」中创建或查看 API Key
4. 复制 API Key 并填入 `kelong.php`

---

## 二、配置说明

### 2.1 基本配置

在 `kelong.php` 文件顶部，可以修改以下配置：

| 配置项 | 说明 | 示例 |
|--------|------|------|
| `API_KEY` | DashScope API 密钥（必填） | `YOUR_API_KEY` |
| `TARGET_MODEL` | 目标模型（推荐 cosyvoice-v3-plus） | `cosyvoice-v3-plus` |
| `AUDIO_URL` | 用于克隆的音频文件公网 URL（可选，创建音色时可通过参数指定） | `https://your-site.example.com/voice.m4a` |
| `DEBUG_HTTP` | 是否打印 HTTP 调试信息 | `true` / `false` |

**重要说明：**
- `prefix`（音色名称前缀）和 `voice_id`（音色ID）必 须通过命令参数传入，不再使用配置中的固定值
- `AUDIO_URL` 仅作为默认值，创建音色时可通过参数指定其他音频 URL

### 2.2 支持的模型

| 模型 | 特点 | 价格 | 推荐场景 |
|------|------|------|----------|
| `cosyvoice-v3-plus` | 效果最好，支持 48kHz | 2元/万字符 | 品牌形象、高质量需求 |
| `cosyvoice-v3-flash` | 速度快，性价比高 | 1元/万字符 | 智能客服、语音助手 |
| `cosyvoice-v2` | 兼容旧版 | 2元/万字符 | 兼容性需求 |
| `cosyvoice-v1` | 旧版本 | 1元/万字符 | 不推荐新项目使用 |

### 2.3 支持的音频格式

| 格式 | 说明 | 适用模型 |
|------|------|----------|
| `mp3` | 默认格式，兼容性好 | 所有模型 |
| `wav` | 无损格式 | 所有模型 |
| `pcm` | 原始音频数据 | 所有模型 |
| `opus` | 高效压缩格式 | v2/v3-flash/v3-plus（v1不支持） |

---

## 三、命令详解

### 3.1 创建音色（create）

**功能：** 上传音频文件创建自定义音色

**命令格式：**
```bash
php kelong.php create prefix [audio_url]
# 或
php kelong.php create audio_url prefix
```

**参数说明：**

| 参数 | 必填 | 说明 | 示例 |
|------|------|------|------|
| prefix | ✅ | 音色名称前缀（仅允许小写字母、数字、下划线，长度≤10字符） | `myvoice`、`1000052` |
| audio_url | ❌ | 音频文件公网 URL，不提供则使用配置中的 `AUDIO_URL` | `https://your-site.example.com/voice2.m4a` |

**说明：**
- `prefix` 参数必填，必须通过命令参数传入
- 支持两种参数顺序：
  - **方式1（推荐）：** `prefix` 在前，`audio_url` 在后
  - **方式2：** 如果第一个参数是 URL（以 `http://` 或 `https://` 开头），则第一个是 `audio_url`，第二个是 `prefix`
- 使用 `TARGET_MODEL` 配置的模型
- 返回创建的 `voice_id`，请保存备用

**示例：**
```bash
# 方式1：prefix 在前（推荐）
php kelong.php create myvoice
# 输出：声音创建成功，voice_id: cosyvoice-v3-plus-myvoice-xxx

# 指定音频 URL
php kelong.php create myvoice https://your-site.example.com/voice2.m4a

# 方式2：URL 在前
php kelong.php create https://your-site.example.com/voice2.m4a 1000052
# 输出：声音创建成功，voice_id: cosyvoice-v3-plus-1000052-xxx
```

**prefix 要求：**
- 仅允许：小写字母（a-z）、数字（0-9）、下划线（_）
- 长度：不超过 10 个字符
- 示例：`myvoice`、`wodevoice`、`1000052`、`user_001`

**音频要求：**
- 格式：WAV (16bit)、MP3、M4A
- 时长：10-20秒（推荐），最长60秒
- 大小：≤ 10 MB
- 采样率：≥ 16 kHz
- 内容：至少5秒连续清晰朗读，无背景音乐/噪音

---

### 3.2 语音合成（tts-ws）

**功能：** 使用 WebSocket 方式将文本转换为语音

**命令格式：**
```bash
php kelong.php tts-ws "文本内容" voice_id return_format
```

**参数说明：**

| 参数 | 必填 | 说明 | 示例 |
|------|------|------|------|
| 文本内容 | ✅ | 要合成的文本（用引号包裹） | `"你好，这是测试"` |
| voice_id | ✅ | 音色 ID，必须通过参数传入 | `cosyvoice-v3-plus-xxx` |
| return_format | ✅ | 返回格式：`erjinzhi` 或 `base64` | `erjinzhi` |

**返回格式说明：**
- `erjinzhi`：返回二进制音频数据（格式与 format 参数一致）
- `base64`：返回 base64 编码的字符串

**示例：**

```bash
# 返回二进制（MP3 格式），保存到文件
php kelong.php tts-ws "你好，这是测试音频" cosyvoice-v3-plus-wodevoice-7e4f39c46a6d4d46ace9d820493d1e26 erjinzhi > output.mp3

# 返回 base64 编码
php kelong.php tts-ws "你好，这是测试音频" cosyvoice-v3-plus-wodevoice-7e4f39c46a6d4d46ace9d820493d1e26 base64

# 使用其他音色
php kelong.php tts-ws "你好，这是测试音频" cosyvoice-v3-plus-myvoice-399f611768654fc7a821dfb9ffed090c erjinzhi > output.mp3
```

**注意：**
- HTTP TTS 接口不存在（返回 404），必须使用 WebSocket 方式（tts-ws）
- `voice_id` 必须通过参数传入，不再使用配置中的固定值
- 返回的二进制内容格式与 `format` 参数一致（默认 mp3，返回 MP3 格式的二进制数据）

---

### 3.3 查询音色列表（list）

**功能：** 分页查询已创建的音色列表

**命令格式：**
```bash
php kelong.php list [prefix] [page_index] [page_size]
```

**参数说明：**

| 参数 | 必填 | 说明 | 默认值 |
|------|------|------|--------|
| prefix | ❌ | 音色前缀筛选 | `null`（查询所有） |
| page_index | ❌ | 页码索引（从0开始） | `0` |
| page_size | ❌ | 每页数量 | `10` |

**示例：**

```bash
# 查询所有音色（第一页，每页10条）
php kelong.php list

# 按前缀筛选
php kelong.php list wodevoice

# 查询第二页，每页20条
php kelong.php list wodevoice 1 20
```

**返回示例：**
```json
{
    "output": {
        "voice_list": [
            {
                "gmt_create": "2024-12-11 13:38:02",
                "voice_id": "cosyvoice-v3-plus-wodevoice-xxx",
                "gmt_modified": "2024-12-11 13:38:02",
                "status": "OK"
            }
        ]
    },
    "usage": {
        "count": 1
    },
    "request_id": "xxx"
}
```

**音色状态说明：**
- `OK`：审核通过，可调用
- `DEPLOYING`：审核中
- `UNDEPLOYED`：审核不通过，不可调用

---

### 3.4 查询音色详情（query）

**功能：** 获取指定音色的详细信息

**命令格式：**
```bash
php kelong.php query voice_id
```

**参数说明：**

| 参数 | 必填 | 说明 |
|------|------|------|
| voice_id | ✅ | 要查询的音色 ID |

**示例：**
```bash
php kelong.php query cosyvoice-v3-plus-wodevoice-7e4f39c46a6d4d46ace9d820493d1e26
```

**返回示例：**
```json
{
    "output": {
        "gmt_create": "2024-12-11 13:38:02",
        "resource_link": "https://yourAudioFileUrl",
        "target_model": "cosyvoice-v3-plus",
        "gmt_modified": "2024-12-11 13:38:02",
        "status": "OK"
    },
    "usage": {
        "count": 1
    },
    "request_id": "xxx"
}
```

---

### 3.5 更新音色（update）

**功能：** 使用新的音频文件更新已存在的音色

**命令格式：**
```bash
php kelong.php update voice_id new_audio_url
```

**参数说明：**

| 参数 | 必填 | 说明 |
|------|------|------|
| voice_id | ✅ | 要更新的音色 ID |
| new_audio_url | ✅ | 新的音频文件公网 URL |

**示例：**
```bash
php kelong.php update cosyvoice-v3-plus-wodevoice-xxx https://your-site.example.com/new-voice.m4a
```

**注意：**
- 新音频文件必须公网可访问
- 音频要求与创建音色时相同

---

### 3.6 删除音色（delete）

**功能：** 删除不再需要的音色（释放配额）

**命令格式：**
```bash
php kelong.php delete voice_id
```

**参数说明：**

| 参数 | 必填 | 说明 |
|------|------|------|
| voice_id | ✅ | 要删除的音色 ID |

**示例：**
```bash
php kelong.php delete cosyvoice-v3-plus-wodevoice-xxx
```

**注意：**
- 删除操作不可逆
- 删除后可释放音色配额（每个账号最多 1000 个音色）

---

## 四、完整使用流程

### 4.1 首次使用流程

```bash
# 1. 安装依赖
php install.php

# 2. 配置 API_KEY（编辑 kelong.php）

# 3. 准备音频文件并上传到公网可访问的位置
# 例如：https://your-site.example.com/voice.m4a

# 4. （可选）修改 kelong.php 中的 AUDIO_URL 作为默认值

# 5. 创建音色（必须提供 prefix 参数）
php kelong.php create myvoice https://your-site.example.com/voice.m4a
# 输出：声音创建成功，voice_id: cosyvoice-v3-plus-myvoice-xxx

# 6. 保存返回的 voice_id

# 7. 进行语音合成（必须提供 voice_id 参数）
php kelong.php tts-ws "你好，这是测试" cosyvoice-v3-plus-myvoice-xxx erjinzhi > output.mp3
```

### 4.2 日常使用流程

```bash
# 1. 查询已有音色列表
php kelong.php list

# 2. 使用音色进行语音合成
php kelong.php tts-ws "要合成的文本" voice_id erjinzhi > output.mp3

# 3. 如需更新音色
php kelong.php update voice_id https://new-audio-url

# 4. 如需删除音色
php kelong.php delete voice_id
```

---

## 五、常见问题

### 5.1 依赖问题

**问题：** `未找到 vendor/autoload.php`

**解决：**
```bash
php install.php
# 或
composer require ratchet/pawl
```

---

### 5.2 API Key 问题

**问题：** `HTTP 401 响应: Invalid API-key provided`

**解决：**
1. 检查 `kelong.php` 中的 `API_KEY` 是否正确
2. 确认 API Key 是否已开通 CosyVoice 服务
3. 检查 API Key 是否过期或被禁用

---

### 5.3 音色创建失败

**问题：** 创建音色返回错误

**可能原因：**
1. 未提供 `prefix` 参数或 `prefix` 格式不正确
2. 音频 URL 无法公网访问
3. 音频格式/时长/大小不符合要求
4. 音频内容质量不佳（有噪音、背景音乐等）
5. 已达到音色数量上限（1000个/账号）

**常见错误：**

**错误1：** `prefix should not be longer than 10 characters`
- **原因：** prefix 长度超过 10 个字符
- **解决：** 使用长度≤10字符的 prefix，如：`myvoice`、`1000052`

**错误2：** `必须提供 prefix 参数（音色名称前缀）`
- **原因：** 未提供 prefix 参数
- **解决：** 创建音色时必须提供 prefix，如：`php kelong.php create myvoice`

**错误3：** `prefix 只能包含小写字母、数字和下划线`
- **原因：** prefix 包含非法字符（大写字母、特殊符号等）
- **解决：** prefix 只能包含：小写字母（a-z）、数字（0-9）、下划线（_）

**解决：**
- 检查音频 URL 是否可正常访问
- 确保音频符合要求（10-20秒清晰语音）
- 确保 prefix 符合要求（≤10字符，仅小写字母/数字/下划线）
- 查看错误信息中的具体原因

---

### 5.4 语音合成失败

**问题：** `HTTP 404 响应` 或 `无法连接` 或 `必须提供 voice_id 参数`

**常见错误：**

**错误1：** `必须提供 voice_id 参数`
- **原因：** 未提供 voice_id 参数
- **解决：** 语音合成时必须提供 voice_id，如：`php kelong.php tts-ws "文本" voice_id erjinzhi`

**错误2：** `HTTP 404 响应`
- **原因：** HTTP TTS 接口不存在
- **解决：** 必须使用 WebSocket 方式（`tts-ws` 命令），不要使用 `tts` 命令

**解决：**
- HTTP TTS 接口不存在，必须使用 WebSocket 方式（`tts-ws` 命令）
- `voice_id` 必须通过参数传入，不再使用配置中的固定值
- 确保已安装 `ratchet/pawl` 依赖
- 检查网络连接是否正常
- 使用 `php kelong.php list` 查询可用的 voice_id

---

### 5.5 返回格式问题

**问题：** 不知道返回的二进制是什么格式

**说明：**
- 返回的二进制内容格式与 `format` 参数一致
- 默认 `format=mp3`，返回 MP3 格式的二进制数据
- 可通过 `format` 参数指定其他格式（wav、pcm、opus）

**示例：**
```bash
# 返回 MP3 格式的二进制
php kelong.php tts-ws "文本" voice_id erjinzhi > output.mp3

# 返回 WAV 格式的二进制（需要修改代码中的 format 参数）
# 或等待后续版本支持 format 参数
```

---

## 六、音色配额与限制

### 6.1 配额限制

- **总数限制：** 1000 个音色/账号
- **自动清理：** 单个音色在过去一年内未被使用，系统将自动删除

### 6.2 计费说明

| 操作 | 费用 |
|------|------|
| 创建音色 | 免费 |
| 查询音色 | 免费 |
| 更新音色 | 免费 |
| 删除音色 | 免费 |
| 语音合成 | 按字符数计费（见模型价格表） |

### 6.3 文本长度限制

- 单次发送文本：≤ 2000 字符
- 累计文本长度：≤ 20 万字符
- 字符计算：汉字按 2 字符，其他按 1 字符

---

## 七、代码调用示例

### 7.1 在 PHP 代码中调用

```php
<?php
require_once 'kelong.php';

// 创建音色（prefix 必须作为第一个参数）
$voiceId = create_voice(
    'myvoice',  // prefix 必填
    'https://your-site.example.com/voice.m4a',  // audio_url 可选
    'cosyvoice-v3-plus',  // model 可选，默认使用 TARGET_MODEL
    ['zh']  // language_hints 可选
);

// 语音合成（WebSocket）
$audioData = synthesize_speech_ws(
    '你好，这是测试',
    $voiceId,
    'erjinzhi',  // return_format 必填：erjinzhi 或 base64
    'cosyvoice-v3-plus',  // model 可选
    'mp3',  // format 可选
    22050  // sample_rate 可选
);

// 保存音频文件
file_put_contents('output.mp3', $audioData);

// 查询音色列表
$voices = list_voices('myvoice', 0, 10);
print_r($voices);
```

---

## 八、最佳实践

### 8.1 音频准备建议

1. **录制环境：** 安静无噪音的环境
2. **录音设备：** 使用质量较好的麦克风
3. **内容选择：** 选择清晰、自然的语音内容
4. **时长控制：** 推荐 10-20 秒，确保包含足够信息

### 8.2 音色管理建议

1. **命名规范：** 使用有意义的 `prefix`（音色名称前缀），便于识别和管理
2. **定期清理：** 删除不再使用的音色，释放配额
3. **备份 voice_id：** 重要音色的 `voice_id` 请妥善保存
4. **prefix 规范：** 使用小写字母、数字、下划线，长度不超过10字符，如：`myvoice`、`user_001`、`1000052`

### 8.3 性能优化建议

1. **模型选择：** 根据需求选择合适的模型（v3-flash 性价比高）
2. **批量处理：** 如需批量合成，考虑使用队列或异步处理
3. **缓存策略：** 相同文本可缓存结果，避免重复调用

---

## 九、技术支持

### 9.1 官方文档

- [CosyVoice 声音复刻 API](https://help.aliyun.com/zh/model-studio/cosyvoice-clone-api)
- [CosyVoice 语音合成 API](https://help.aliyun.com/zh/model-studio/cosyvoice-tts-api)
- [DashScope 控制台](https://dashscope.console.aliyun.com/)

### 9.2 错误排查

1. 开启 `DEBUG_HTTP = true` 查看详细请求信息
2. 检查网络连接和防火墙设置
3. 查看阿里云控制台的错误日志
4. 确认 API Key 权限和余额

---

## 十、更新日志

### v1.1.0 (2025-01-13)
- ✅ 创建音色时必须通过参数传入 `prefix`，不再使用配置中的固定值
- ✅ 创建音色支持通过参数指定 `audio_url`，支持两种参数顺序
- ✅ 语音合成时必须通过参数传入 `voice_id`，不再使用配置中的固定值
- ✅ 添加 `prefix` 参数验证（长度≤10字符，仅允许小写字母、数字、下划线）

### v1.0.0
- ✅ 支持声音复刻（创建、查询、更新、删除）
- ✅ 支持 WebSocket 语音合成
- ✅ 支持二进制和 base64 两种返回格式
- ✅ 支持多种音频格式（mp3、wav、pcm、opus）
- ✅ 自动依赖安装脚本

---

**文档版本：** 1.1.0  
**最后更新：** 2025-01-13  
**作者：** 项目维护者微信: YOUR_CONTACT TG: your_contact  
**版权：** 2014-2025


