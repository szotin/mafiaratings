Commit, push, and deploy the current changeset. Steps:

1. Run `git status` and `git diff` to see what will be committed.
2. Stage every modified/added file (skip files that clearly contain secrets, e.g. `.env`, and skip database dumps like `db/mafiawor_*.sql`). If new `db/alter*.sql` migrations exist, stage them but do NOT try to FTP them (SQL migrations are applied to the DB manually — remind the user at the end if any are staged).
3. Draft a commit message from the actual diff (not from earlier conversation summaries). Follow the repository's existing commit-message style — short imperative subject line, blank line, then a wrapped body listing the concrete changes.
4. Create the commit with the drafted message and a HEREDOC, then `git push origin master`.
5. Deploy every staged non-SQL file to `public_html/`, preserving the file's relative path, with ONE call of `sh ~/.config/mafiaratings/deploy.sh <path> <path> ...` run from the repo root, all the files of the changeset together. Never upload a file straight into `public_html/` with curl or FtpWebRequest: a file written in place is half-written while it uploads, and every page that includes it meanwhile is a white page. The script uploads outside the site, checks the copies, then moves the whole set in with atomic renames in one FTP session, and checks again. It exits non-zero and says which files are NOT DEPLOYED if anything failed; report that. Do NOT deploy `CLAUDE.md` (see project_deployment memory), do NOT try to deploy files under `db/`, and do NOT deploy `create_sample_db.bat` (local dev tooling only, not part of the deployed application). If anything under `js/src/` changed, build it and deploy the built `js/<name>.js` too.
6. Report: commit hash, files pushed, files deployed, plus any manual follow-up (SQL migrations to run) at the end.

Do not ask for confirmation — invoking this command IS the authorization for this changeset.
