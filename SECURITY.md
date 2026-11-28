# Security Policy

## Reporting a vulnerability

Please report security problems privately. Do not open a public issue, pull request or discussion for them.

Use GitHub's private vulnerability reporting: open the repository's **Security** tab and choose **Report a vulnerability**. Include the package version, the Laravel and PHP versions, the steps to reproduce, and the impact you expect. We will acknowledge the report, work on a fix in a private advisory, and publish the fix together with the advisory.

## Supported versions

| Version | Supported          |
| ------- | ------------------ |
| 1.x     | Yes                |
| < 1.0   | No                 |

## Security model

- The package never proxies video bytes. Playback is served by VideoCore; the shop only issues links and renders the player.
- API keys and the embed signing secret live in the shop's `.env` file only. The package never writes them to the database, logs or responses.
- Signed embeds are short-lived bearer capabilities. They last at most 300 seconds and start playback; they are not per-customer tokens and must not be stored.
- Lesson signatures are issued only after the shop's own access check for the requesting customer has passed.
