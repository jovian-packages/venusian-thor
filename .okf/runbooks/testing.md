---
type: Runbook
title: Testing
description: Pixels read at points well inside and outside each shape, each capability both ways, each kind of change a LAST_DRAW request brings read against NOTHING, lists from the recorder the application gives; a workbench with path repositories to topside and the framework; zhp and CI.
resource: tests/
tags: [thorvg, pest]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-01T17:18:39Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: support
    resource: tests/Support/
    title: tests/Support
  - id: ci
    resource: .github/workflows/tests.yml
    title: tests.yml
---

# Steps

* The suite needs ext-thorvg and stops loudly without it; it checks for no other extension. Each test gets a framework core with topside's providers and this package's, reaches the engine through topside's engine manager, and reads lists from the recorder the application gives.[^pest]
* A pixel is checked at a point well inside or well outside a shape, where the answer is the paint or the background, read from the address the frame's `PixelMemory` hands over, one pixel a call: ThorVG loads that pixel as a 1 × 1 raw picture in the memory's format and draws it onto a cleared 1 × 1 canvas in that format, whose four bytes are read (`pixelAt()` in `tests/Support`). Where a test claims a byte order, `bytesAt()` loads the pixel and draws it onto the 1 × 1 canvas both in `ARGB8888`, so ThorVG copies the four bytes as they lie in memory, whatever the memory's format. Every expected value is written in the test; no engine's output is one. A gradient is read at a quarter or three quarters of its way, and a hard stop at the two pixels either side of it.[^support]
* An expected value holds on every build of ThorVG: where a blend's rounding depends on how ThorVG was built (its NEON path rounds by alpha, its scalar and AVX paths by alpha + 1), the test uses values both roundings give alike, such as alpha 51.
* `LastDrawTest` draws each kind of change the kept scene compares twice: into the frame that held the last request, as `LAST_DRAW`, and into a new frame, as `NOTHING`. Each point is read in both. No point lies on the edge of a region a request changed, and no test compares two buffers.
* A frame on a surface that lends its memory is checked in memory of another ThorVG canvas (`lentMemory()` and `lending()` in `tests/Support`): a target ext-thorvg allocates for that canvas (`tvg_swcanvas_alloc_target`), so the tests make no PHP string of pixels either; the one string is the 4 bytes `pixelAt()` or `bytesAt()` reads a single pixel into.
* Workbench, never the repo root: copy the package without `vendor/`, `.git` and lock files to `<scratch>/jovian/venusian-thor` beside `<scratch>/venusian/topside` (a `git archive` of a committed topside) and a link `<scratch>/venusian/framework`; there add each as a path repository (`composer config repositories.topside '{"type": "path", "url": "../../venusian/topside", "options": {"versions": {"venusian/topside": "0.11.99"}}}'`, and the framework the same way) and run `composer update`.
* Mac: `php84 -d memory_limit=128M vendor/bin/pest`, then `zhp -d memory_limit=128M -d pcov.enabled=0 vendor/bin/pest`.
* After: delete the workbench. The repo keeps no `vendor/` and no lock file.
* CI: `tests.yml` builds ext-thorvg from `php-io-extensions` (branch `0.11.x`), clones `VenusianPHP/topside` beside the checkout as a path repository, and runs the suite on PHP 8.4 and 8.5, Ubuntu 24.04.[^ci]
* A test names the behavior it protects. Break that logic once before trusting the test.

[^pest]: tests/Pest.php
[^support]: tests/Support
[^ci]: tests.yml
