"""
阿里云 CosyVoice 声音克隆模块
用于创建自定义声音，需要提供10-20秒的音频样本
"""
import os
from pathlib import Path

# 自动加载 .env 文件
env_file = Path(__file__).parent / ".env"
if env_file.exists():
    for line in env_file.read_text().strip().split("\n"):
        if "=" in line and not line.startswith("#"):
            key, value = line.split("=", 1)
            os.environ.setdefault(key.strip(), value.strip())

import dashscope
from dashscope.audio.tts_v2 import VoiceEnrollmentService


def create_voice(
    audio_url: str,
    voice_prefix: str = "myvoice",
    target_model: str = "cosyvoice-v3-plus"
) -> str:
    """
    创建克隆声音

    Args:
        audio_url: 音频文件的公网可访问URL（需要10-20秒清晰语音）
        voice_prefix: 声音名称前缀（字母数字，<10字符）
        target_model: 目标合成模型，可选:
            - cosyvoice-v3-plus (推荐，效果最好)
            - cosyvoice-v3-flash (速度快)
            - cosyvoice-v2
            - cosyvoice-v1

    Returns:
        voice_id: 创建的声音ID，用于后续语音合成

    注意：
        1. 创建声音时选择的 target_model 必须与后续合成时使用的模型一致
        2. 音频要求：WAV/MP3/M4A格式，时长10-20秒，采样率≥16kHz
        3. 音频内容需清晰，无背景噪音
    """
    # 确保设置了 API Key
    if not os.environ.get("DASHSCOPE_API_KEY"):
        raise ValueError(
            "请设置环境变量 DASHSCOPE_API_KEY\n"
            "export DASHSCOPE_API_KEY='your-api-key'"
        )

    service = VoiceEnrollmentService()

    print(f"正在创建声音...")
    print(f"  音频URL: {audio_url}")
    print(f"  声音前缀: {voice_prefix}")
    print(f"  目标模型: {target_model}")

    voice_id = service.create_voice(
        target_model=target_model,
        prefix=voice_prefix,
        url=audio_url
    )

    print(f"\n声音创建成功!")
    print(f"  Voice ID: {voice_id}")
    print(f"\n请保存此 voice_id，用于语音合成时使用")

    return voice_id


def query_voice(voice_id: str) -> dict:
    """
    查询声音状态

    Args:
        voice_id: 声音ID

    Returns:
        包含声音状态的字典，status可能为：
        - OK: 可用
        - DEPLOYING: 部署中
        - UNDEPLOYED: 未部署
    """
    service = VoiceEnrollmentService()
    result = service.query_voice(voice_id=voice_id)

    print(f"声音状态: {result}")
    return result


def list_voices(
    target_model: str = "cosyvoice-v3-plus",
    page_index: int = 0,
    page_size: int = 10
) -> list:
    """
    列出已创建的声音

    Args:
        target_model: 目标模型
        page_index: 页码
        page_size: 每页数量

    Returns:
        声音列表
    """
    service = VoiceEnrollmentService()
    voices = service.list_voices(
        target_model=target_model,
        page_index=page_index,
        page_size=page_size
    )

    print(f"已创建的声音列表:")
    for voice in voices:
        print(f"  - {voice}")

    return voices


def delete_voice(voice_id: str) -> bool:
    """
    删除声音

    Args:
        voice_id: 要删除的声音ID

    Returns:
        是否删除成功
    """
    service = VoiceEnrollmentService()
    result = service.delete_voice(voice_id=voice_id)

    print(f"声音 {voice_id} 删除{'成功' if result else '失败'}")
    return result


if __name__ == "__main__":
    # 示例：创建声音
    # 请将下面的 URL 替换为你的音频文件公网地址
    # 音频要求：10-20秒清晰语音，WAV/MP3/M4A格式，采样率≥16kHz

    AUDIO_URL = "https://your-oss-bucket.oss-cn-hangzhou.aliyuncs.com/your-voice-sample.mp3"

    # 创建声音
    voice_id = create_voice(
        audio_url=AUDIO_URL,
        voice_prefix="demo",
        target_model="cosyvoice-v3-plus"  # 推荐使用v3-plus，效果最好
    )

    # 查询状态
    query_voice(voice_id)
