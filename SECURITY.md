# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- Pixels and paths are handled by ThorVG, in C, through ext-thorvg. This package parses nothing.
- A path goes to ThorVG from the memory its outline gives, read by ext-thorvg at the outline's addresses.
- Memory a surface lends is drawn into only when its format equals `FormatSpec::bgra8Premultiplied()` or `FormatSpec::rgba8Premultiplied()` at the surface's size, with rows at a stride of whole pixels no shorter than the width, at a non-zero, 4-byte aligned address; any other is refused before ThorVG is handed it. The address itself is trusted, and the `PixelMemory`, with its owner, is kept for the frame's life.
- A frame's own memory is ext-thorvg's: allocated for the frame's canvas, zeroed, outside PHP's `memory_limit`, freed with that canvas. No pixel memory is a PHP string.
- A frame gives `PixelMemory` with the address of its pixels; a caller holding it can write anywhere in the frame. A request that says the frame holds its last draw is the asker's statement that nothing else wrote there.
