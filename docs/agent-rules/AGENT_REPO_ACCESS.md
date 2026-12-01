# Agent Repository Access and Change Boundaries

- Canonical repository: `https://github.com/mehmetekinci21/shared-web-template.git`.
- Read [AGENTS.md](../../AGENTS.md) and [AGENT_PLAYBOOK.md](../../AGENT_PLAYBOOK.md) before making changes.
- Keep source changes in the current repository worktree and follow the accepted layout decision in [docs/decisions/0001-canonical-source-layout.md](../decisions/0001-canonical-source-layout.md).
- Use only credentials provided through the user's approved Git credential helper or SSH agent. Never ask for, print, commit, or persist a token or private key.
- Verify the target branch and working-tree state before editing. Do not overwrite or discard changes that are not part of the task.
- Commit, push, create branches, or deploy only when the user explicitly authorizes that operation.
