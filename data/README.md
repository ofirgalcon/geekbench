# Geekbench `data/` files

This folder holds JSON used to match Macs to Geekbench scores. **CPU/GPU scores will not appear until the three official Browser dumps are installed** (see below).

## Shipped with this module

| File | Purpose |
| --- | --- |
| `geekbench_placeholder_mac_devices.json` | Extra Mac configs not yet on Geekbench’s Mac chart (e.g. new chip/core counts). Safe to keep; prune rows once they appear in `mac-benchmarks.json`. |
| `geekbench_ai_neural_engine.json` | Geekbench AI Core ML Neural Engine **Quantized** averages by Apple chip (chip name only). Optional for AI scores. |

These two are **derived summaries**, not a full mirror of Geekbench Browser dumps.

## Required — download yourself (not redistributed)

Primate Labs claims ownership of Geekbench Browser benchmark data. This module does **not** ship the official dumps. You must save them locally.

| Save as (exact name) | Open in a browser |
| --- | --- |
| `mac-benchmarks.json` | https://browser.geekbench.com/mac-benchmarks.json |
| `metal-benchmarks.json` | https://browser.geekbench.com/metal-benchmarks.json |
| `opencl-benchmarks.json` | https://browser.geekbench.com/opencl-benchmarks.json |

### Why not `curl` / server “Refresh”?

`browser.geekbench.com` sits behind a **Cloudflare JavaScript challenge**. Plain `curl`, PHP `file_get_contents`, and **Admin → Geekbench → Refresh Cached JSON Files** (when it tries the live URLs) typically get an HTML “Just a moment…” page instead of JSON. That fails validation.

### How to download (browser)

1. On any Mac or PC, open **each** URL above in **Safari or Chrome** (a real browser).
2. If Cloudflare asks, complete the check and wait until the page shows JSON.
3. Confirm the body starts with `{"devices": [` — not `<!DOCTYPE html>` or a challenge page.
4. Save the page with the **exact** filename from the table (`File → Save Page As…`, or copy all text into a file with that name). Do **not** leave `.html` / `.txt` on the name.
5. Put all three files in this `data/` directory next to this README.

### Install on the MunkiReport server

1. Copy the three files into the module `data/` folder:
   - Composer: `vendor/ofirgalcon/geekbench/data/` (or `vendor/tuxudo/geekbench/data/`)
   - Local module: `local/modules/geekbench/data/`
2. Ensure the web server user can **read** them.
3. In MunkiReport: **Admin → Geekbench → Refresh Cached JSON Files**.  
   Cache Data Source should show **Local fallback files** (not Failed).
4. **Update Clients** (or wait for check-ins) so machines pick up scores.

### Refresh later

Re-download the three URLs in a browser when you want newer models/scores, replace the files in `data/`, then **Refresh Cached JSON Files** again.

### Quick check

```bash
# Good: starts with {"devices":
head -c 20 mac-benchmarks.json

# Bad: HTML challenge
head -c 80 mac-benchmarks.json
```
