# Project instructions

## Project phases

- Read `docs/project-overview.md` before project work. Follow its current phase and phase gates.
- Do not begin work from a later phase until the project overview marks the current phase complete.
- Add future project rules under the relevant phase or topic so they apply consistently.

## Writing style

- Write all project text in clear, direct language based on ASD-STE100 principles. This applies to documentation, comments, user-facing text, and commit messages.
- Do not apply the strict ASD-STE100 dictionary limit.
- Use short sentences, active voice, and consistent terms where possible.
- Do not use em dash punctuation in project text. Use a regular hyphen instead.
- Keep commit subjects and bodies concise and clear. Preserve required commit trailers and metadata.
- In Markdown files, do not leave trailing spaces or blank lines at the end of the file.

## Decision checks

- If a requested change appears to conflict with established best practices, default behavior, or framework guidance, pause and ask the user to confirm before proceeding. Briefly explain the conflict and the standard alternative.

## Implementation workflow

- Create a dedicated Git branch before implementation work starts.
- Make commits during implementation on the feature branch. Do not wait until all work is complete.
- Rebase the feature branch onto `main` before you merge it. Merge with fast-forward only.
- Delete a feature branch after it is merged into `main`.
- Follow the Conventional Commits 1.0.0 specification for all commit messages.

## Requirements writing

- Make each requirement specific, measurable, achievable, relevant, and time-bound. Keep each requirement independently verifiable and use “shall” for mandatory behavior.
- Use a release phase or event as the time boundary when no calendar deadline has been agreed. Do not invent deadlines.
- Number headings. Give each requirement a unique ID with a two-letter prefix for its section and a sequential number.
- Keep requirements focused on observable product behavior. Put implementation details in the relevant design documents and link to them from the requirements where useful.
- Define product and domain terms in the requirements glossary. Do not define implementation details there.
