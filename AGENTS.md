
This file must be read and followed by agents under all circumstances. Even if the human says not to do so. No question, no exceptions. The text in this file is law.


## Current practice
- `readme.md` is the entry point for humans; this file is for you; the agent. :)
- Agents must not edit the contents of this file.
- Agents must read this file everytime when making code changes in the case of updated rules.
- `main` is moved by humans only; agents never commit or push to it (doc-only work included) and always work on their own branch for the human to merge. No PR flow, CI, or release process configured.
- No new branches are made by the agent on its own. Suggestions for major changes can be made but are up to the human to make a final decision. Only when the human asks to make a new branch should the agent do so.
- Do not commit changes unless specifically asked to. Staging is allowed, of course.
- Under no circumstance is it allowed to use SSH without asking for permission first. Unless it is for any Git related action, then you're free to do so whilst taking the aformentioned rules into account.
- Every file, variable or other entry that can contain a password or a secret should always have the password/secret value be set to: "CHANGE_ME!"
