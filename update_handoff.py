import re

with open('docs/AI_HANDOFF.md', 'r') as f:
    content = f.read()

# Update Outcome
new_outcome = """## Current Outcome

The Laravel polling API and Node.js Playwright renderer scaffold have been implemented.
The review surface UI was refactored to closely match the Pastel interaction model:
- Removed the large right sidebar.
- Added floating thread pins over the iframe preview.
- Clicking a thread pin opens a compact absolute popover card next to it.
- A new bottom-left drawer houses the thread list and filters.
- Implemented frontend broadcast listeners for `CommentThreadStatusUpdated` and `CommentThreadTriageUpdated`.
"""

content = re.sub(r'## Current Outcome.*?## Workspace Rules', new_outcome + '\n## Workspace Rules', content, flags=re.DOTALL)

with open('docs/AI_HANDOFF.md', 'w') as f:
    f.write(content)

