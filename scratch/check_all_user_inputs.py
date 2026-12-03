import json

with open(r'C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.system_generated\logs\transcript.jsonl', 'r', encoding='utf-8') as f:
    lines = f.readlines()

for line in lines:
    data = json.loads(line)
    if data.get('type') == 'USER_INPUT':
        print(f"Step {data.get('step_index')}: {data.get('content')[:100]} | Media: {data.get('media')}")

