import json

with open(r'C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.system_generated\logs\transcript.jsonl', 'r', encoding='utf-8') as f:
    for line in f:
        data = json.loads(line)
        si = data.get('step_index')
        if si in [539, 540, 541]:
            print(f"Step {si} ({data.get('type')}):")
            c = data.get('content') or ''
            print(c[:400])
            print("---")

