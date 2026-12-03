import json

steps = [126, 190, 264, 314, 539, 791]
with open(r'C:\Users\THIN A15\.gemini\antigravity\brain\6646c110-8848-4bb4-802b-0c31ea532741\.system_generated\logs\transcript_full.jsonl', 'r', encoding='utf-8') as f:
    for line in f:
        data = json.loads(line)
        si = data.get('step_index')
        if si in [s + 1 for s in steps] or si in [s + 2 for s in steps]:
            if data.get('thinking'):
                print(f"=== Step {si} Thinking ===")
                print(data.get('thinking')[:500])

