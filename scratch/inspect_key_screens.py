import os
from PIL import Image

folder = r"C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.user_uploaded"
check_list = [
    'media_1794096873571_cb429220.jpg',
    'media_1794144649627_16ff75d7.jpg',
    'media_1793880043871_e13afa49.png',
    'media_1793880738680_e7eb3ff2.png',
    'media_1793881801408_40b2d639.jpg',
    'media_1793882393084_dd3107f1.jpg'
]

# Let's inspect where in the user prompts they were sent
import json
with open(r'C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.system_generated\logs\transcript.jsonl', 'r', encoding='utf-8') as f:
    for line in f:
        data = json.loads(line)
        if data.get('type') == 'USER_INPUT' and data.get('media'):
            for m in data['media']:
                base = m.get('uri', '').split('/')[-1]
                if base in check_list:
                    print(f"=== {base} ===")
                    print(data.get('content', '')[:300])

