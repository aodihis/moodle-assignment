---
name: feature-video
description: Use when a PR changes a user flow that takes several steps, such as signing in, a multi-step form, or a form that leads to another page, and the evidence should be a video instead of screenshots. Covers recording the flow with the Playwright end-to-end tests, converting it to mp4 with ffmpeg, checking it, and adding it to the PR. Use feature-screenshots for a single state.
---

# Feature Video

A video is evidence that a flow works from start to end. `README.md` takes precedence over anything here.

## When to use

- A PR changes a flow of several steps in `apps/frontend`, and a reviewer needs to see it in order.
- The user asks for a video, a recording, or a walkthrough of a change.

Use `feature-screenshots` when one state proves the change. Do not record a video for a change with no visible effect. Say that no video applies.

## 1) Record from the end-to-end tests

Videos come from the Playwright tests in `tests/e2e/`, never from browser tools. If the tests cannot run, because Docker or Playwright's Chromium is missing, skip the video and say so.

## 2) Extend the test

- Cover the flow with `record()`, and assert each step the video shows. Do not record a broken flow. Fix it first.
- Pause long enough on each step to follow it, and keep the viewport the tests set.
- Use neutral, invented data. The video shows every text that is typed.

## 3) Run it

`moon run tests:test` leaves one `.webm` per recorded flow in `tests/e2e/output/`.

## 4) Convert and check

Convert to mp4, which plays inline on GitHub, beside the recording:

```bash
ffmpeg -y -i tests/e2e/output/<flow-name>.webm \
  -c:v libx264 -pix_fmt yuv420p -movflags +faststart tests/e2e/output/<flow-name>.mp4
```

- Name the file for the flow, in lowercase with hyphens, such as `goal-first-turn.mp4`.
- Cut a blank start with `-ss 0.5` before `-i` when the first frames are empty.
- Keep it under 10 MB and under about 30 seconds. Split a long flow into several tests rather than one long video.
- Check it before sharing. Build a contact sheet and read it as an image:

```bash
ffmpeg -y -i <flow-name>.mp4 -vf "fps=2,scale=480:-1,tile=4x3" -frames:v 1 contact.png
```

Retake the video if a step is missing, the data is wrong, or private data is visible.

Never commit videos. Git ignores `tests/e2e/output/`.

## 5) Add it to the PR

The rules from `feature-screenshots` apply: every file in a PR must be a `https://github.com/user-attachments/assets/…` URL from GitHub's own upload, and editing the PR needs the user's approval.

- Try `gh pr edit <n> -R owner/repo --body-file body.md --attach ./<flow-name>.mp4`, as `feature-screenshots` describes for images. `gh` replaces a `![…](./<flow-name>.mp4)` reference in the body with the uploaded URL. Check the result with `gh pr view <n> --json body` and report what happened.
- If that fails, use the browser upload fallback from `feature-screenshots`, or leave the video out and tell the user where the file is.
- In the PR body, write one line per video saying what it shows, and list the steps it covers.

## 6) Report

State which test records each video, its length, the steps it shows, and anything not recorded and why.
