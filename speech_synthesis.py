"""
阿里云 CosyVoice 语音合成模块
使用克隆的声音进行文本转语音
"""
import os
import sys
from pathlib import Path

# 自动加载 .env 文件
env_file = Path(__file__).parent / ".env"
if env_file.exists():
    for line in env_file.read_text().strip().split("\n"):
        if "=" in line and not line.startswith("#"):
            key, value = line.split("=", 1)
            os.environ.setdefault(key.strip(), value.strip())

from dashscope.audio.tts_v2 import SpeechSynthesizer, ResultCallback, AudioFormat


class StreamCallback(ResultCallback):
    """流式回调处理器"""

    def __init__(self, output_file: str = None):
        self.output_file = output_file
        self._file = None
        if output_file:
            self._file = open(output_file, "wb")

    def on_open(self):
        print("连接已建立...")

    def on_data(self, data: bytes):
        """接收音频数据"""
        if self._file:
            self._file.write(data)
        # 可以在这里实时播放音频

    def on_complete(self):
        print("合成完成!")
        if self._file:
            self._file.close()

    def on_error(self, message: str):
        print(f"错误: {message}")
        if self._file:
            self._file.close()

    def on_close(self):
        if self._file and not self._file.closed:
            self._file.close()


def synthesize_speech(
    text: str,
    voice: str,
    model: str = "cosyvoice-v3-plus",
    output_file: str = "output.mp3",
    audio_format: str = "mp3",
    speech_rate: float = 1.0,
    pitch_rate: float = 1.0,
    volume: int = 50
) -> bytes:
    """
    非流式语音合成（一次性返回完整音频）

    Args:
        text: 要合成的文本（单次最多2000字符，汉字按2字符计）
        voice: 声音ID（克隆声音的voice_id）或系统预置音色名
        model: 合成模型，需与创建声音时使用的模型一致
        output_file: 输出文件路径
        audio_format: 音频格式 (mp3/wav/pcm/opus等)
        speech_rate: 语速 [0.5-2.0]，默认1.0
        pitch_rate: 音高 [0.5-2.0]，默认1.0
        volume: 音量 [0-100]，默认50

    Returns:
        音频数据bytes
    """
    if not os.environ.get("DASHSCOPE_API_KEY"):
        raise ValueError("请设置环境变量 DASHSCOPE_API_KEY")

    # 设置音频格式
    format_map = {
        "mp3": AudioFormat.MP3_22050HZ_MONO_256KBPS,
        "wav": AudioFormat.WAV_22050HZ_MONO_16BIT,
        "pcm": AudioFormat.PCM_22050HZ_MONO_16BIT,
    }
    fmt = format_map.get(audio_format.lower(), AudioFormat.MP3_22050HZ_MONO_256KBPS)

    synthesizer = SpeechSynthesizer(
        model=model,
        voice=voice,
        format=fmt,
        speech_rate=speech_rate,
        pitch_rate=pitch_rate,
        volume=volume
    )

    print(f"正在合成语音...")
    print(f"  文本: {text[:50]}{'...' if len(text) > 50 else ''}")
    print(f"  声音: {voice}")
    print(f"  模型: {model}")

    audio = synthesizer.call(text)

    if output_file:
        with open(output_file, "wb") as f:
            f.write(audio)
        print(f"  已保存到: {output_file}")

    return audio


def synthesize_speech_streaming(
    text: str,
    voice: str,
    model: str = "cosyvoice-v3-plus",
    output_file: str = "output.mp3",
    audio_format: str = "mp3",
    speech_rate: float = 1.0,
    pitch_rate: float = 1.0,
    volume: int = 50
):
    """
    流式语音合成（边合成边输出，适合长文本和实时场景）

    Args:
        text: 要合成的文本
        voice: 声音ID或系统预置音色名
        model: 合成模型
        output_file: 输出文件路径
        audio_format: 音频格式
        speech_rate: 语速 [0.5-2.0]
        pitch_rate: 音高 [0.5-2.0]
        volume: 音量 [0-100]
    """
    if not os.environ.get("DASHSCOPE_API_KEY"):
        raise ValueError("请设置环境变量 DASHSCOPE_API_KEY")

    format_map = {
        "mp3": AudioFormat.MP3_22050HZ_MONO_256KBPS,
        "wav": AudioFormat.WAV_22050HZ_MONO_16BIT,
        "pcm": AudioFormat.PCM_22050HZ_MONO_16BIT,
    }
    fmt = format_map.get(audio_format.lower(), AudioFormat.MP3_22050HZ_MONO_256KBPS)

    callback = StreamCallback(output_file)

    synthesizer = SpeechSynthesizer(
        model=model,
        voice=voice,
        format=fmt,
        speech_rate=speech_rate,
        pitch_rate=pitch_rate,
        volume=volume,
        callback=callback
    )

    print(f"正在流式合成语音...")
    synthesizer.call(text)


def synthesize_speech_bidirectional(
    text_list: list,
    voice: str,
    model: str = "cosyvoice-v3-plus",
    output_file: str = "output.mp3"
):
    """
    双向流式语音合成（适合实时对话场景，可以多次发送文本片段）

    Args:
        text_list: 文本片段列表
        voice: 声音ID或系统预置音色名
        model: 合成模型
        output_file: 输出文件路径
    """
    if not os.environ.get("DASHSCOPE_API_KEY"):
        raise ValueError("请设置环境变量 DASHSCOPE_API_KEY")

    callback = StreamCallback(output_file)

    synthesizer = SpeechSynthesizer(
        model=model,
        voice=voice,
        callback=callback
    )

    print(f"正在双向流式合成语音...")

    # 逐个发送文本片段
    for text in text_list:
        print(f"  发送: {text}")
        synthesizer.streaming_call(text)

    # 完成发送
    synthesizer.streaming_complete()


def synthesize_ssml(
    ssml: str,
    voice: str,
    model: str = "cosyvoice-v3-plus",
    output_file: str = "output.mp3",
    audio_format: str = "mp3"
) -> bytes:
    """
    使用SSML标记语言进行精细化语音合成

    Args:
        ssml: SSML格式的文本，必须用<speak>标签包裹
        voice: 声音ID或系统预置音色名
        model: 合成模型
        output_file: 输出文件路径
        audio_format: 音频格式

    SSML支持的标签:
        <speak>: 根节点，可设置 rate/pitch/volume 属性
        <break time="500ms"/>: 停顿，支持 ms 或 s
        <phoneme alphabet="py" ph="pin1 yin1">: 指定拼音发音
        <sub alias="替换文本">: 文本替换
        <say-as interpret-as="类型">: 指定读法
            - cardinal: 数字
            - digits: 逐字读数字
            - telephone: 电话号码
            - date: 日期
            - time: 时间
            - currency: 金额
        <soundEvent src="音效URL"/>: 插入音效

    Returns:
        音频数据bytes

    示例:
        ssml = '''<speak>
            你好<break time="500ms"/>
            我的电话是<say-as interpret-as="telephone">13812345678</say-as>
            今天是<say-as interpret-as="date">2024-01-15</say-as>
        </speak>'''
    """
    if not os.environ.get("DASHSCOPE_API_KEY"):
        raise ValueError("请设置环境变量 DASHSCOPE_API_KEY")

    format_map = {
        "mp3": AudioFormat.MP3_22050HZ_MONO_256KBPS,
        "wav": AudioFormat.WAV_22050HZ_MONO_16BIT,
        "pcm": AudioFormat.PCM_22050HZ_MONO_16BIT,
    }
    fmt = format_map.get(audio_format.lower(), AudioFormat.MP3_22050HZ_MONO_256KBPS)

    synthesizer = SpeechSynthesizer(
        model=model,
        voice=voice,
        format=fmt
    )

    print(f"正在合成SSML语音...")
    print(f"  声音: {voice}")
    print(f"  模型: {model}")

    audio = synthesizer.call(ssml)

    if output_file:
        with open(output_file, "wb") as f:
            f.write(audio)
        print(f"  已保存到: {output_file}")

    return audio


# ============================================
# SSML 辅助函数
# ============================================

def ssml_break(time: str = "500ms") -> str:
    """生成停顿标签"""
    return f'<break time="{time}"/>'


def ssml_phoneme(text: str, pinyin: str) -> str:
    """生成拼音发音标签"""
    return f'<phoneme alphabet="py" ph="{pinyin}">{text}</phoneme>'


def ssml_say_as(text: str, interpret_as: str) -> str:
    """
    生成特定读法标签

    interpret_as 可选值:
        cardinal - 数字
        digits - 逐字读
        telephone - 电话
        date - 日期
        time - 时间
        currency - 金额
    """
    return f'<say-as interpret-as="{interpret_as}">{text}</say-as>'


def ssml_sub(text: str, alias: str) -> str:
    """生成替换文本标签"""
    return f'<sub alias="{alias}">{text}</sub>'


def build_ssml(
    content: str,
    rate: float = None,
    pitch: float = None,
    volume: int = None
) -> str:
    """
    构建SSML文本

    Args:
        content: 内容（可包含SSML标签）
        rate: 语速 [0.5-2.0]
        pitch: 音高 [0.5-2.0]
        volume: 音量 [0-100]
    """
    attrs = []
    if rate is not None:
        attrs.append(f'rate="{rate}"')
    if pitch is not None:
        attrs.append(f'pitch="{pitch}"')
    if volume is not None:
        attrs.append(f'volume="{volume}"')

    attr_str = " " + " ".join(attrs) if attrs else ""
    return f"<speak{attr_str}>{content}</speak>"


if __name__ == "__main__":
    import os
    VOICE_ID = os.environ.get("VOICE_ID", "your-voice-id-here")

    # ============================================
    # SSML 示例
    # ============================================

    # 示例1: 带停顿的语音
    ssml1 = build_ssml(
        f'你好{ssml_break("800ms")}欢迎使用语音合成服务。'
    )

    # 示例2: 电话号码和日期
    ssml2 = build_ssml(
        f'我的电话是{ssml_say_as("13812345678", "telephone")}，'
        f'今天是{ssml_say_as("2024-01-15", "date")}。'
    )

    # 示例3: 控制语速和音高
    ssml3 = build_ssml(
        '这段话会说得比较慢，音调也会低一些。',
        rate=0.8,
        pitch=0.9
    )

    # 示例4: 指定拼音发音
    ssml4 = build_ssml(
        f'这个字读{ssml_phoneme("行", "hang2")}，不是{ssml_phoneme("行", "xing2")}。'
    )

    print("SSML示例:")
    print(f"  示例1: {ssml1}")
    print(f"  示例2: {ssml2}")
    print(f"  示例3: {ssml3}")
    print(f"  示例4: {ssml4}")
