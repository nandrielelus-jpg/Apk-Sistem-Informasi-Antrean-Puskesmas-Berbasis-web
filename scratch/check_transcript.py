import json

with open(r'C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.system_generated\logs\transcript.jsonl', 'r', encoding='utf-8') as f:
    lines = f.readlines()

for line in reversed(lines):
    data = json.loads(line)
    if data.get('type') == 'USER_INPUT':
        print('STEP INDEX:', data.get('step_index'))
        print('CONTENT:', data.get('content'))
        print('MEDIA:', data.get('media'))
        break

